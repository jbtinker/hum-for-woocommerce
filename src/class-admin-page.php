<?php
/**
 * The WooCommerce > Hum page.
 *
 * @package HumForWooCommerce
 */

namespace HumForWooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Adds and draws the plugin's page under the WooCommerce menu, and handles
 * its buttons. Only people who can manage WooCommerce see it, and every
 * button carries a nonce.
 */
class Admin_Page {

	const SLUG = 'hum-for-woocommerce';

	const CONNECT    = 'hum_for_woocommerce_connect';
	const DISCONNECT = 'hum_for_woocommerce_disconnect';
	const FORGET     = 'hum_for_woocommerce_forget_copy';

	const TERMS_URL   = 'https://simplyhum.com/terms-of-use/';
	const PRIVACY_URL = 'https://simplyhum.com/privacy-policy/';

	/**
	 * Hooks the page and its buttons in.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'handle_return' ) );
		add_action( 'admin_notices', array( __CLASS__, 'attention_notice' ) );
		add_action( 'admin_post_' . self::CONNECT, array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_' . self::DISCONNECT, array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'admin_post_' . self::FORGET, array( __CLASS__, 'handle_forget_copy' ) );
	}

	/**
	 * Adds WooCommerce > Hum.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Hum', 'hum-for-woocommerce' ),
			__( 'Hum', 'hum-for-woocommerce' ),
			'manage_woocommerce',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * The page's address, with extra query arguments.
	 *
	 * @param array $args Query arguments to add.
	 * @return string
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::SLUG ) );
	}

	/**
	 * Connect to Hum: makes the state and challenge, then sends the browser to Hum.
	 *
	 * @return void
	 */
	public static function handle_connect() {
		self::check( self::CONNECT );

		$hum_url = Connection::start( get_current_user_id() );
		if ( is_wp_error( $hum_url ) ) {
			self::go( self::url( array( 'hum_notice' => 'bad_hum_url' ) ) );
			return;
		}

		// Hum's Connect page is on another host, so allow that one host for this redirect only.
		$host = wp_parse_url( $hum_url, PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			function ( $hosts = array() ) use ( $host ) {
				$hosts[] = $host;
				return $hosts;
			}
		);

		self::go( $hum_url );
	}

	/**
	 * The owner is back from Hum's Connect page with a code (or a cancel).
	 * Runs on admin_init for this page only, then sends the browser to the
	 * plain page, so the code never stays in the address bar.
	 *
	 * The state, checked against the one kept for this user, is what protects
	 * this request (as in OAuth); a nonce can't travel through Hum.
	 *
	 * @return void
	 */
	public static function handle_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the state is checked instead (see above).
		if ( ! isset( $_GET['page'], $_GET['state'] ) || self::SLUG !== $_GET['page'] || ( ! isset( $_GET['code'] ) && ! isset( $_GET['error'] ) ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$query = array(
			'state' => sanitize_text_field( wp_unslash( $_GET['state'] ) ),
			'code'  => isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '',
			'error' => isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		self::go( self::url( array( 'hum_notice' => Connection::finish( get_current_user_id(), $query ) ) ) );
	}

	/**
	 * Disconnect, after the owner confirmed it.
	 *
	 * @return void
	 */
	public static function handle_disconnect() {
		self::check( self::DISCONNECT );

		self::go( self::url( array( 'hum_notice' => Connection::disconnect() ) ) );
	}

	/**
	 * "This is a copy": forgets the connection here without telling Hum. Telling
	 * Hum would use the real shop's key and disconnect the real shop.
	 *
	 * @return void
	 */
	public static function handle_forget_copy() {
		self::check( self::FORGET );

		Connection::clear();

		self::go( self::url( array( 'hum_notice' => 'copy_forgotten' ) ) );
	}

	/**
	 * Stops unless the user can manage WooCommerce and the button's nonce is right.
	 *
	 * @param string $action The button's action.
	 * @return void
	 */
	private static function check( string $action ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you aren\'t allowed to do that.', 'hum-for-woocommerce' ), 403 );
		}

		check_admin_referer( $action );
	}

	/**
	 * Sends the browser on and stops.
	 *
	 * @param string $url Where to.
	 * @return void
	 */
	private static function go( string $url ) {
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * On every other admin page: a notice when nothing is going to Hum because
	 * the shop has moved (a copy?) or must connect again, so it never stops quietly.
	 *
	 * @return void
	 */
	public static function attention_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks which page this is.
		$on_this_page = isset( $_GET['page'] ) && self::SLUG === $_GET['page'];
		if ( $on_this_page || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$attention = Connection::needs_attention();
		if ( Connection::MOVED === $attention ) {
			$text = __( 'Hum for WooCommerce: this shop\'s address has changed since it connected, so nothing is being sent to Hum. Is this the real shop or a copy?', 'hum-for-woocommerce' );
		} elseif ( Connection::CONNECT_AGAIN === $attention ) {
			$text = __( 'Hum for WooCommerce: please connect again. Nothing is being sent to Hum until you do.', 'hum-for-woocommerce' );
		} else {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html( $text ),
			esc_url( self::url() ),
			esc_html__( 'Open WooCommerce > Hum', 'hum-for-woocommerce' )
		);
	}

	/**
	 * Draws the page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Hum', 'hum-for-woocommerce' ) . '</h1>';

		self::render_notice();

		$status = Connection::status();
		if ( Connection::CONNECTED === $status ) {
			self::render_connected();
		} elseif ( Connection::MOVED === $status ) {
			self::render_moved();
		} else {
			self::render_not_connected( Connection::CONNECT_AGAIN === $status );
		}

		echo '</div>';
	}

	/**
	 * The notice after a button or the return from Hum, from the hum_notice argument.
	 *
	 * @return void
	 */
	private static function render_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which fixed message to show.
		$code   = isset( $_GET['hum_notice'] ) ? sanitize_key( wp_unslash( $_GET['hum_notice'] ) ) : '';
		$notice = self::notice( $code );
		if ( ! $notice ) {
			return;
		}

		printf(
			'<div class="notice notice-%1$s"><p>%2$s</p></div>',
			esc_attr( $notice['type'] ),
			esc_html( $notice['text'] )
		);
	}

	/**
	 * The plain message for each outcome. The plugin's own words: nothing from
	 * the address bar or from Hum is shown.
	 *
	 * @param string $code From Connection::finish() or a button.
	 * @return array|null With type (success, warning, error) and text.
	 */
	public static function notice( string $code ) {
		$start_again = __( 'Nothing was saved. Click Connect to Hum to start again.', 'hum-for-woocommerce' );

		$notices = array(
			'connected'            => array( 'success', __( 'This shop is connected to Hum.', 'hum-for-woocommerce' ) ),
			'connected_unverified' => array( 'success', __( 'This shop is connected to Hum. Hum couldn\'t reach the shop to check it, which usually means its host is blocking Hum, so updates will arrive every few minutes instead of straight away.', 'hum-for-woocommerce' ) ),
			'cancelled'            => array( 'warning', __( 'You cancelled connecting in Hum.', 'hum-for-woocommerce' ) . ' ' . $start_again ),
			'state_failed'         => array( 'error', __( 'That connection couldn\'t be checked: it took longer than 10 minutes, or it was started somewhere else.', 'hum-for-woocommerce' ) . ' ' . $start_again ),
			'invalid_code'         => array( 'error', __( 'Hum didn\'t accept the connection: it had expired or was already used.', 'hum-for-woocommerce' ) . ' ' . $start_again ),
			'challenge_failed'     => array( 'error', __( 'Hum couldn\'t confirm the connection came from this shop.', 'hum-for-woocommerce' ) . ' ' . $start_again ),
			'not_your_shop'        => array( 'error', __( 'Hum couldn\'t confirm the connection came from this shop.', 'hum-for-woocommerce' ) . ' ' . $start_again ),
			'bad_rest_url'         => array( 'error', __( 'Hum can\'t reach this shop\'s address. It must be an https address on the internet, not a local or private one.', 'hum-for-woocommerce' ) . ' ' . __( 'Nothing was saved.', 'hum-for-woocommerce' ) ),
			'already_connected'    => array( 'error', __( 'This shop is connected to another Hum organisation, and Hum couldn\'t reach the shop to confirm it\'s yours. Let Hum reach your shop (ask your host to allow it), or contact Hum support.', 'hum-for-woocommerce' ) . ' ' . __( 'Nothing was saved.', 'hum-for-woocommerce' ) ),
			'currency_mismatch'    => array( 'error', __( 'This shop\'s currency isn\'t the one your Hum organisation uses.', 'hum-for-woocommerce' ) . ' ' . __( 'Nothing was saved.', 'hum-for-woocommerce' ) ),
			'rate_limited'         => array( 'error', __( 'Hum is busy. Please wait a minute.', 'hum-for-woocommerce' ) . ' ' . $start_again ),
			'no_answer'            => array( 'error', __( 'Hum didn\'t answer.', 'hum-for-woocommerce' ) . ' ' . $start_again ),
			'hum_error'            => array( 'error', __( 'Something went wrong in Hum.', 'hum-for-woocommerce' ) . ' ' . $start_again ),
			'bad_hum_url'          => array( 'error', __( 'HUM_FOR_WOOCOMMERCE_URL in wp-config.php must be an https address.', 'hum-for-woocommerce' ) . ' ' . __( 'Nothing was sent.', 'hum-for-woocommerce' ) ),
			'disconnected'         => array( 'success', __( 'This shop is disconnected from Hum, and Hum has been told. Orders already in Hum stay there.', 'hum-for-woocommerce' ) ),
			'disconnected_here'    => array( 'warning', __( 'This shop is disconnected here. Hum couldn\'t be reached, so it will find out the next time it calls the shop. Orders already in Hum stay there.', 'hum-for-woocommerce' ) ),
			'disconnected_refused' => array( 'warning', __( 'This shop is disconnected here. Hum didn\'t confirm it had disconnected too, so check the shop in Hum. Orders already in Hum stay there.', 'hum-for-woocommerce' ) ),
			'already_disconnected' => array( 'success', __( 'This shop is disconnected from Hum.', 'hum-for-woocommerce' ) ),
			'check_in_refused'     => array( 'warning', __( 'This shop is connected to Hum, but Hum refused its first check-in. If this stays, disconnect and connect again.', 'hum-for-woocommerce' ) ),
			'in_progress'          => array( 'warning', __( 'Connecting is still finishing. Refresh this page in a minute.', 'hum-for-woocommerce' ) ),
			'interrupted'          => array( 'warning', __( 'The shop was disconnected while it was connecting, so the connection wasn\'t saved. Click Connect to Hum to start again.', 'hum-for-woocommerce' ) ),
			'copy_forgotten'       => array( 'success', __( 'This copy has forgotten its connection to Hum and will send nothing. The real shop is still connected.', 'hum-for-woocommerce' ) ),
		);

		if ( ! isset( $notices[ $code ] ) ) {
			return null;
		}

		return array(
			'type' => $notices[ $code ][0],
			'text' => $notices[ $code ][1],
		);
	}

	/**
	 * Not connected (or the saved connection can't be read): what's shared, and Connect to Hum.
	 *
	 * @param bool $connect_again Whether the saved connection can't be read any more.
	 * @return void
	 */
	private static function render_not_connected( bool $connect_again ) {
		if ( $connect_again ) {
			echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'Please connect again.', 'hum-for-woocommerce' ) . '</strong> ';
			echo esc_html__( 'This shop\'s saved connection to Hum can\'t be read any more, usually because the security keys in wp-config.php changed. Nothing is sent to Hum until you connect again.', 'hum-for-woocommerce' );
			echo '</p></div>';
		} else {
			echo '<p>' . esc_html__( 'This shop isn\'t connected to Hum yet.', 'hum-for-woocommerce' ) . '</p>';
		}

		echo '<h2>' . esc_html__( 'What connecting shares', 'hum-for-woocommerce' ) . '</h2>';
		echo '<ul class="ul-disc">';
		echo '<li>' . esc_html__( 'To Hum: paid orders, with their items, prices, and the shopper\'s name, delivery address, email and phone, so Hum can pick, pack and dispatch them.', 'hum-for-woocommerce' ) . '</li>';
		echo '<li>' . esc_html__( 'From Hum: stock levels, and dispatch and tracking for each order.', 'hum-for-woocommerce' ) . '</li>';
		echo '</ul>';
		echo '<p>' . esc_html__( 'Nothing is sent to Hum until you click Connect to Hum. Card and payment details are never sent.', 'hum-for-woocommerce' ) . '</p>';
		echo '<p>';
		printf( '<a href="%1$s" target="_blank" rel="noopener">%2$s</a>', esc_url( self::TERMS_URL ), esc_html__( 'Hum\'s terms of use', 'hum-for-woocommerce' ) );
		echo ' &middot; ';
		printf( '<a href="%1$s" target="_blank" rel="noopener">%2$s</a>', esc_url( self::PRIVACY_URL ), esc_html__( 'Hum\'s privacy policy', 'hum-for-woocommerce' ) );
		echo '</p>';
		echo '<p><strong>' . esc_html__( 'You need a paid Hum account.', 'hum-for-woocommerce' ) . '</strong></p>';

		self::render_connect_button( __( 'Connect to Hum', 'hum-for-woocommerce' ) );
	}

	/**
	 * Connected: which organisation, since when, and Disconnect (which asks first).
	 *
	 * @return void
	 */
	private static function render_connected() {
		$details = Connection::details();
		$when    = strtotime( (string) ( $details['connected_at'] ?? '' ) );

		echo '<p>';
		if ( '' !== (string) ( $details['organisation'] ?? '' ) ) {
			/* translators: %s: the Hum organisation's name. */
			echo esc_html( sprintf( __( 'This shop is connected to Hum, to %s.', 'hum-for-woocommerce' ), $details['organisation'] ) );
		} else {
			echo esc_html__( 'This shop is connected to Hum.', 'hum-for-woocommerce' );
		}
		if ( $when ) {
			echo ' ';
			/* translators: %s: date and time. */
			echo esc_html( sprintf( __( 'Connected %s.', 'hum-for-woocommerce' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $when ) ) );
		}
		echo '</p>';

		if ( Connection::rest_url_changed() ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Please connect again.', 'hum-for-woocommerce' ) . '</strong> ';
			echo esc_html__( 'The address Hum uses to reach this shop has changed, usually because the permalink settings changed. Orders still go to Hum, but stock and dispatch updates from Hum stop until you connect again.', 'hum-for-woocommerce' ) . '</p>';
			self::render_connect_button( __( 'Connect to Hum again', 'hum-for-woocommerce' ) );
			echo '</div>';
		}

		if ( empty( $details['verified'] ) ) {
			echo '<p>' . esc_html__( 'Hum couldn\'t reach the shop when it connected, so updates from Hum arrive every few minutes instead of straight away.', 'hum-for-woocommerce' ) . '</p>';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows the confirmation; the Disconnect button has its own nonce.
		if ( isset( $_GET['hum_confirm'] ) && 'disconnect' === $_GET['hum_confirm'] ) {
			echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Disconnect this shop from Hum?', 'hum-for-woocommerce' ) . '</strong> ';
			echo esc_html__( 'Orders stop going to Hum, and Hum stops updating stock and dispatch here. Orders already in Hum stay there. You can connect again later.', 'hum-for-woocommerce' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::DISCONNECT ) . '">';
			wp_nonce_field( self::DISCONNECT );
			echo '<p>';
			submit_button( __( 'Yes, disconnect', 'hum-for-woocommerce' ), 'delete', 'submit', false );
			echo ' <a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Keep it connected', 'hum-for-woocommerce' ) . '</a>';
			echo '</p></form></div>';
			return;
		}

		echo '<p><a class="button" href="' . esc_url( self::url( array( 'hum_confirm' => 'disconnect' ) ) ) . '">' . esc_html__( 'Disconnect', 'hum-for-woocommerce' ) . '</a></p>';
	}

	/**
	 * The address changed (such as a staging copy): nothing is sent until the owner says which shop this is.
	 *
	 * @return void
	 */
	private static function render_moved() {
		$details = Connection::details();

		echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Is this the real shop?', 'hum-for-woocommerce' ) . '</strong></p>';
		echo '<p>';
		/* translators: 1: the address the shop connected with, 2: its address now. */
		echo esc_html( sprintf( __( 'This shop connected to Hum at %1$s, but its address is now %2$s. That happens when a site is copied, such as to a staging site. A copy must never send orders to Hum, so nothing is sent until you choose.', 'hum-for-woocommerce' ), (string) ( $details['site_url'] ?? '' ), Connection::site_url() ) );
		echo '</p></div>';

		echo '<h2>' . esc_html__( 'This is the real shop', 'hum-for-woocommerce' ) . '</h2>';
		echo '<p>' . esc_html__( 'Connect again, so Hum knows the shop\'s new address.', 'hum-for-woocommerce' ) . '</p>';
		self::render_connect_button( __( 'Connect to Hum again', 'hum-for-woocommerce' ) );

		echo '<h2>' . esc_html__( 'This is a copy', 'hum-for-woocommerce' ) . '</h2>';
		echo '<p>' . esc_html__( 'Forget the connection here. Hum isn\'t told, so the real shop stays connected.', 'hum-for-woocommerce' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::FORGET ) . '">';
		wp_nonce_field( self::FORGET );
		submit_button( __( 'This is a copy: forget the connection', 'hum-for-woocommerce' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * The Connect to Hum button.
	 *
	 * @param string $label The button's words.
	 * @return void
	 */
	private static function render_connect_button( string $label ) {
		if ( '' === Options::hum_url() ) {
			echo '<p>' . esc_html__( 'HUM_FOR_WOOCOMMERCE_URL in wp-config.php must be an https address.', 'hum-for-woocommerce' ) . '</p>';
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::CONNECT ) . '">';
		wp_nonce_field( self::CONNECT );
		submit_button( $label, 'primary', 'submit', false );
		echo '</form>';
	}
}
