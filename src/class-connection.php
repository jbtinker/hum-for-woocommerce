<?php
/**
 * Connecting this shop to Hum, and disconnecting it.
 *
 * @package HumForWooCommerce
 */

namespace HumForWooCommerce;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The connection's state, and the steps of connecting (Hum-Node's
 * docs/integrations/woocommerce-api.md, "Connecting"): the button makes a
 * state and a challenge and opens Hum; on return the state is checked and the
 * one-time code is swapped, server to server, for the key and secret.
 */
class Connection {

	const NOT_CONNECTED = 'not_connected';
	const CONNECTED     = 'connected';
	const MOVED         = 'moved';
	const CONNECT_AGAIN = 'connect_again';

	/**
	 * How long a started connection waits for the owner to come back from Hum.
	 */
	const PENDING_SECONDS = 600;

	/**
	 * How long swapping the code may take, from the owner's return: at most
	 * three tries of connect/exchange, each waiting up to 10 seconds.
	 */
	const EXCHANGE_SECONDS = 120;

	/**
	 * The shop's address, as sent to Hum: home_url(), in the scheme the site is
	 * set up with (not the scheme of the page being looked at).
	 *
	 * @return string
	 */
	public static function site_url(): string {
		return untrailingslashit( home_url( '', self::scheme() ) );
	}

	/**
	 * Where Hum calls the plugin, ending in "/". Built with rest_url() so
	 * "Plain" permalinks (?rest_route=) work.
	 *
	 * @return string
	 */
	public static function rest_url(): string {
		return get_rest_url( null, 'hum/v1/', self::scheme() );
	}

	/**
	 * The scheme of the site's own address setting.
	 *
	 * @return string
	 */
	private static function scheme(): string {
		$scheme = wp_parse_url( (string) get_option( 'home' ), PHP_URL_SCHEME );

		return 'http' === $scheme ? 'http' : 'https';
	}

	/**
	 * What was saved when the shop connected: key, organisation, connected_at,
	 * verified, site_url and rest_url. Never the secret.
	 *
	 * @return array|null
	 */
	public static function details() {
		$details = get_option( Options::CONNECTION );

		return is_array( $details ) && ! empty( $details['key'] ) ? $details : null;
	}

	/**
	 * The secret, decrypted. Only read when it's needed, never on every page.
	 *
	 * @return string|null Null when not connected, or it can't be read any more.
	 */
	public static function secret() {
		$sealed = get_option( Options::SECRET, '' );

		return '' === $sealed ? null : Secret_Box::open( $sealed );
	}

	/**
	 * Where the connection stands.
	 *
	 * - not_connected: nothing is sent.
	 * - moved: the shop's address isn't the one it connected with (such as a
	 *   staging copy). Nothing is sent until the owner says which shop this is.
	 * - connect_again: the secret can't be read (the salts changed). Nothing is sent.
	 * - connected: calls are signed and sent.
	 *
	 * @return string
	 */
	public static function status(): string {
		$details = self::details();
		if ( ! $details || ! Options::is_connected() ) {
			return self::NOT_CONNECTED;
		}

		if ( self::has_moved( $details ) ) {
			return self::MOVED;
		}

		if ( null === self::secret() ) {
			return self::CONNECT_AGAIN;
		}

		return self::CONNECTED;
	}

	/**
	 * What the owner must look at, worked out without reading the secret, so it
	 * can be checked on every admin page: moved, connect_again, or null.
	 *
	 * @return string|null
	 */
	public static function needs_attention() {
		$details = self::details();
		if ( ! $details ) {
			return null;
		}

		if ( self::has_moved( $details ) ) {
			return self::MOVED;
		}

		if ( isset( $details['key_check'] ) && ! hash_equals( (string) $details['key_check'], Secret_Box::key_check() ) ) {
			return self::CONNECT_AGAIN;
		}

		return null;
	}

	/**
	 * Whether the shop's address has changed since it connected (a copied site).
	 *
	 * @param array $details From details().
	 * @return bool
	 */
	private static function has_moved( array $details ): bool {
		return self::normalise( $details['site_url'] ?? '' ) !== self::normalise( self::site_url() );
	}

	/**
	 * Whether only the address Hum calls the shop at has changed, such as after
	 * a change of permalinks. The shop is the same, so sending carries on, but
	 * Hum stops calling it until the owner connects again.
	 *
	 * @return bool
	 */
	public static function rest_url_changed(): bool {
		$details = self::details();

		return null !== $details && self::normalise( $details['rest_url'] ?? '' ) !== self::normalise( self::rest_url() );
	}

	/**
	 * An address made comparable: lower-case scheme and host, no trailing slash.
	 *
	 * @param mixed $url An address.
	 * @return string
	 */
	private static function normalise( $url ): string {
		$url   = untrailingslashit( trim( (string) $url ) );
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return $url;
		}

		$prefix = strtolower( $parts['scheme'] . '://' . $parts['host'] );

		return $prefix . substr( $url, strlen( $prefix ) );
	}

	/**
	 * Saves a new connection, replacing any earlier one.
	 *
	 * @param array  $details Key, organisation, connected_at, verified, site_url, rest_url.
	 * @param string $secret  The secret as Hum issued it. Saved encrypted, and not loaded on every page.
	 * @return void
	 */
	public static function save( array $details, string $secret ) {
		$details['key_check'] = Secret_Box::key_check();
		update_option( Options::SECRET, Secret_Box::seal( $secret ), false );
		update_option( Options::CONNECTION, $details, false );
	}

	/**
	 * Forgets the connection here: the secret, the details and any started
	 * connection, and stops every background job. Tells nobody.
	 *
	 * @return void
	 */
	public static function clear() {
		delete_option( Options::SECRET );
		delete_option( Options::CONNECTION );
		delete_option( Options::PENDING );
		Plugin::stop_background_work();
	}

	/**
	 * Disconnect: tells Hum (once, no retry), then forgets the connection here
	 * whatever Hum answered.
	 *
	 * @return string What happened, for Admin_Page::notice(): disconnected (Hum
	 *                confirmed), disconnected_here (no answer from Hum),
	 *                disconnected_refused (Hum answered without confirming), or
	 *                already_disconnected (there was nothing to tell Hum).
	 */
	public static function disconnect(): string {
		$outcome = self::CONNECTED === self::status() ? 'disconnected_here' : 'already_disconnected';

		if ( 'disconnected_here' === $outcome ) {
			$answer = Hum_Client::read_answer( Hum_Client::post( 'disconnect', array( 'reason' => 'disconnected_in_shop' ) ) );
			if ( $answer ) {
				$outcome = $answer['success'] && ! empty( $answer['data']['disconnected'] ) ? 'disconnected' : 'disconnected_refused';
			}
		}

		self::clear();

		return $outcome;
	}

	/**
	 * Step 1: makes the state and challenge for this user and gives the address of Hum's Connect page.
	 * Nothing is sent to Hum: the owner's browser goes there.
	 *
	 * @param int $user_id The WordPress user who clicked Connect to Hum.
	 * @return string|WP_Error
	 */
	public static function start( int $user_id ) {
		$hum_url = Options::hum_url();
		if ( '' === $hum_url ) {
			return new WP_Error( 'hum_for_woocommerce_bad_hum_url', __( 'HUM_FOR_WOOCOMMERCE_URL in wp-config.php must be an https address.', 'hum-for-woocommerce' ) );
		}

		$state    = self::random_token();
		$verifier = self::random_token();

		$pending             = self::pending();
		$pending[ $user_id ] = array(
			'state'     => hash( 'sha256', $state ),
			'verifier'  => $verifier,
			'challenge' => self::challenge( $verifier ),
			'expires'   => time() + self::PENDING_SECONDS,
		);
		self::save_pending( $pending );

		return $hum_url . '/integrations/woocommerce/connect/?' . http_build_query(
			array(
				'site_url'              => self::site_url(),
				'return_url'            => Admin_Page::url(),
				'state'                 => $state,
				'code_challenge'        => $pending[ $user_id ]['challenge'],
				'code_challenge_method' => 'S256',
				'plugin_version'        => HUM_FOR_WOOCOMMERCE_VERSION,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/**
	 * Steps 6, 7 and 10: the owner is back from Hum. Checks the state, swaps
	 * the code for the key and secret, saves them and checks in.
	 * A wrong or expired state, a cancel or a refusal saves nothing.
	 *
	 * A second return while the first is still swapping the code (a refresh, a
	 * second tab) leaves it alone and says it's still finishing.
	 *
	 * @param int   $user_id The WordPress user who came back.
	 * @param array $query   The return address's query: code and state, or error and state.
	 * @return string What happened, for Admin_Page::notice().
	 */
	public static function finish( int $user_id, array $query ): string {
		$pending = self::pending();
		$entry   = $pending[ $user_id ] ?? null;
		$state   = isset( $query['state'] ) && is_string( $query['state'] ) ? $query['state'] : '';

		if ( is_array( $entry ) && '' === $entry['state'] ) {
			return 'in_progress';
		}

		$state_ok = is_array( $entry )
			&& '' !== $entry['state']
			&& $entry['expires'] > time()
			&& '' !== $state
			&& hash_equals( $entry['state'], hash( 'sha256', $state ) );

		if ( ! $state_ok || ! empty( $query['error'] ) || empty( $query['code'] ) || ! is_string( $query['code'] ) ) {
			// The state is used up either way.
			self::forget_pending( $user_id );

			if ( $state_ok && 'cancelled' === ( $query['error'] ?? '' ) ) {
				return 'cancelled';
			}

			return $state_ok ? 'hum_error' : 'state_failed';
		}

		// Use the state up now, so the same return can't run twice. The
		// verifier stays until Hum answers: Hum's connect/verify needs it, so it
		// gets long enough for the whole exchange, however late the owner came back.
		$pending[ $user_id ]['state']   = '';
		$pending[ $user_id ]['expires'] = time() + self::EXCHANGE_SECONDS;
		self::save_pending( $pending );

		$before = self::fresh( Options::CONNECTION );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( self::EXCHANGE_SECONDS );
		}

		$answer = Hum_Client::exchange(
			array(
				'code'           => $query['code'],
				'code_verifier'  => $entry['verifier'],
				'site_url'       => self::site_url(),
				'rest_url'       => self::rest_url(),
				'plugin_version' => HUM_FOR_WOOCOMMERCE_VERSION,
				'versions'       => self::versions(),
				'shop'           => array(
					'name'               => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
					'currency'           => get_woocommerce_currency(),
					'prices_include_tax' => wc_prices_include_tax(),
					'timezone'           => wp_timezone_string(),
				),
			)
		);

		// Disconnect (here or from Hum) while the code was being swapped wins:
		// it cleared the connection under way, so nothing is saved.
		// Read from the database: the change, if any, was made by another request.
		$interrupted = ! isset( self::pending()[ $user_id ] );
		self::forget_pending( $user_id );

		if ( ! is_wp_error( $answer ) && $answer['success'] && $interrupted ) {
			return 'interrupted';
		}

		if ( is_wp_error( $answer ) || ! $answer['success'] ) {
			// Two returns at the same moment can both swap the code: one saves,
			// the other is refused. Say what really happened.
			// Read from the database: the other return ran in another request.
			self::fresh( Options::SECRET );
			if ( self::fresh( Options::CONNECTION ) !== $before && self::CONNECTED === self::status() ) {
				return 'connected';
			}

			if ( is_wp_error( $answer ) ) {
				return 'hum_for_woocommerce_bad_hum_url' === $answer->get_error_code() ? 'bad_hum_url' : 'no_answer';
			}

			$code  = $answer['data']['code'] ?? '';
			$known = array( 'invalid_code', 'challenge_failed', 'bad_rest_url', 'not_your_shop', 'already_connected', 'currency_mismatch', 'rate_limited' );

			return in_array( $code, $known, true ) ? $code : 'hum_error';
		}

		$data = $answer['data'];
		if ( empty( $data['key'] ) || ! is_string( $data['key'] ) || empty( $data['secret'] ) || ! is_string( $data['secret'] ) ) {
			return 'hum_error';
		}

		self::save(
			array(
				'key'          => $data['key'],
				'organisation' => isset( $data['organisation']['name'] ) && is_string( $data['organisation']['name'] ) ? $data['organisation']['name'] : '',
				'connected_at' => isset( $data['connected_at'] ) && is_string( $data['connected_at'] ) ? $data['connected_at'] : gmdate( 'Y-m-d\TH:i:s\Z' ),
				'verified'     => ! empty( $data['verified'] ),
				'site_url'     => self::site_url(),
				'rest_url'     => self::rest_url(),
			),
			$data['secret']
		);

		$check_in = Hum_Client::read_answer( self::check_in() );
		if ( $check_in && ! $check_in['success'] ) {
			return 'check_in_refused';
		}

		return empty( $data['verified'] ) ? 'connected_unverified' : 'connected';
	}

	/**
	 * Step 10: the first signed call, straight after connecting. It proves the
	 * secret works, and Hum then pings the shop to see whether it can reach it.
	 * The full check-in every 5 minutes, which also collects updates, is HN-899's.
	 *
	 * @return array|\WP_Error Hum's response, from Hum_Client::post().
	 */
	public static function check_in() {
		return Hum_Client::post(
			'updates',
			array(
				'confirm'  => array(),
				'versions' => self::versions(),
				'shop'     => array(
					'site_url'           => self::site_url(),
					'rest_url'           => self::rest_url(),
					'currency'           => get_woocommerce_currency(),
					'prices_include_tax' => wc_prices_include_tax(),
					'order_storage'      => self::order_storage(),
				),
			)
		);
	}

	/**
	 * Step 9: the verifier for a connection this shop started, found by its challenge.
	 *
	 * @param string $challenge The code_challenge Hum sent to connect/verify.
	 * @return string|null Null when the shop isn't waiting for that connection.
	 */
	public static function verifier_for( string $challenge ) {
		foreach ( self::pending() as $entry ) {
			// Only while its code is being swapped: that's when Hum asks.
			if ( is_array( $entry ) && '' === $entry['state'] && $entry['expires'] > time() && hash_equals( $entry['challenge'], $challenge ) ) {
				return $entry['verifier'];
			}
		}

		return null;
	}

	/**
	 * Whether this user has a connection under way whose state has been checked,
	 * so its code may be swapped. Hum_Client::exchange() refuses without one.
	 *
	 * @param int $user_id A WordPress user.
	 * @return bool
	 */
	public static function is_exchanging( int $user_id ): bool {
		$entry = self::pending()[ $user_id ] ?? null;

		return is_array( $entry ) && '' === $entry['state'] && $entry['expires'] > time();
	}

	/**
	 * The S256 challenge for a verifier: base64url, without padding, of its SHA-256.
	 *
	 * @param string $verifier The code_verifier.
	 * @return string
	 */
	public static function challenge( string $verifier ): string {
		return self::base64url( hash( 'sha256', $verifier, true ) );
	}

	/**
	 * The versions Hum is told about.
	 *
	 * @return array
	 */
	public static function versions(): array {
		return array(
			'plugin'      => HUM_FOR_WOOCOMMERCE_VERSION,
			'woocommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : '',
			'wordpress'   => (string) get_bloginfo( 'version' ),
			'php'         => PHP_VERSION,
		);
	}

	/**
	 * Which order storage WooCommerce uses.
	 *
	 * @return string hpos or posts.
	 */
	private static function order_storage(): string {
		$util = '\Automattic\WooCommerce\Utilities\OrderUtil';

		return class_exists( $util ) && $util::custom_orders_table_usage_is_enabled() ? 'hpos' : 'posts';
	}

	/**
	 * An option as the database has it now, not as this request cached it.
	 * Connecting takes several seconds, and another request (a second tab, a
	 * Disconnect, Hum's own disconnect) can change these options meanwhile.
	 *
	 * @param string $name An option of the plugin's.
	 * @return mixed
	 */
	private static function fresh( string $name ) {
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		return get_option( $name );
	}

	/**
	 * Connections under way, by WordPress user, without the expired ones.
	 * Always read from the database, so one request doesn't write back another's
	 * stale copy.
	 *
	 * @return array[]
	 */
	private static function pending(): array {
		$pending = self::fresh( Options::PENDING );
		if ( ! is_array( $pending ) ) {
			return array();
		}

		return array_filter(
			$pending,
			function ( $entry ) {
				return is_array( $entry ) && isset( $entry['state'], $entry['verifier'], $entry['challenge'], $entry['expires'] ) && $entry['expires'] > time();
			}
		);
	}

	/**
	 * Saves the connections under way, or deletes the option when there are none.
	 *
	 * @param array[] $pending By WordPress user.
	 * @return void
	 */
	private static function save_pending( array $pending ) {
		if ( empty( $pending ) ) {
			delete_option( Options::PENDING );
			return;
		}

		update_option( Options::PENDING, $pending, false );
	}

	/**
	 * Forgets this user's connection under way.
	 *
	 * @param int $user_id A WordPress user.
	 * @return void
	 */
	private static function forget_pending( int $user_id ) {
		$pending = self::pending();
		unset( $pending[ $user_id ] );
		self::save_pending( $pending );
	}

	/**
	 * 32 random bytes, base64url (43 characters).
	 *
	 * @return string
	 */
	private static function random_token(): string {
		return self::base64url( random_bytes( 32 ) );
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $bytes Raw bytes.
	 * @return string
	 */
	private static function base64url( string $bytes ): string {
		return sodium_bin2base64( $bytes, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING );
	}
}
