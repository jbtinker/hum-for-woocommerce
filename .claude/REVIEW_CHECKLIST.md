# Review checklist: Hum for WooCommerce

Read by the reviewer on every review, together with `CLAUDE.md`. Each rule carries the severity to use when it is broken.

Base branch: `main`

Stack: a WordPress plugin (PHP 7.4 or later, WordPress 7.0 or later, WooCommerce 11.0 or later), in a **public** GitHub repository. Each story reaches `main` through its own branch and pull request; the required check is the CI job `Plugin check`. Shops install the zip that CI builds (`bin/build-zip.sh`).

## Commands

None. The reviewer only reads the code, with read-only git, as for Hum's own reviews. It runs no tests or linters, and that is never a finding.

The author runs `vendor/bin/phpcs`, PHPUnit and `bash bin/check-versions.sh` before pushing, and CI runs them all again with WordPress's Plugin Check. New logic comes with a PHPUnit test [MINOR when missing].

## Deployment-sensitive files

Any change to these is a `deployment` finding, and `deployment_risk` is at least `low`:

- `.github/workflows/**` (what is checked, what is required, what is released)
- `.gitattributes` and `bin/build-zip.sh` (what goes into the public zip)
- `bin/check-versions.sh`, the plugin header in `hum-for-woocommerce.php`, `readme.txt` (versions and what WordPress.org shows)
- `uninstall.php` (what deleting the plugin removes)
- `CLAUDE.md` and this file (how work is done and checked). A change JB has asked for in the story is expected; say so rather than asking again.

## Public repository

- [BLOCK] No secrets: API keys, signing secrets, passwords, tokens, `.env` or key files. Test values are made up and say so.
- [BLOCK] No real shops, shoppers, orders, addresses, emails or phone numbers in code, tests or fixtures.
- [MAJOR] No internal details: server names or addresses, deploy steps, people's account IDs or emails.

## Nothing sent before Connect

- [BLOCK] Every outside call goes through `HumForWooCommerce\Hum_Client`. Any `wp_remote_*`, `wp_safe_remote_*`, `WP_Http`, cURL or `file_get_contents` on a URL elsewhere is a finding.
- [BLOCK] `Hum_Client` refuses to send while the shop isn't connected. A change that loosens this, or a test change that stops `tests/test-no-outside-calls.php` covering a hook, is a finding.
- [MAJOR] Order data only goes to an https address (`Options::hum_url()`), never quietly to the live app when a test shop's setting is wrong.

## WordPress and WooCommerce

- [BLOCK] Output is escaped (`esc_html`, `esc_attr`, `esc_url`, `wp_kses`). Input is sanitised and unslashed. State-changing requests check a nonce and a capability.
- [MAJOR] Orders are read and written only through WooCommerce's order functions (`wc_get_order()`, `WC_Order`), never the posts tables or post meta, so new order storage (HPOS) keeps working.
- [MAJOR] No syntax newer than PHP 7.4. The main plugin file and `src/class-requirements.php` / `src/class-plugin.php` stay readable by any PHP, so an old PHP shows the notice instead of a parse error.
- [MAJOR] Below the minimum versions the plugin shows one notice and loads nothing else.
- [MAJOR] Every option the plugin saves is in `Options::all()`, so uninstalling removes it.
- [MAJOR] Nothing calls `__()` or other translation functions before `init`.
- [MAJOR] Background work uses Action Scheduler with the group `hum-for-woocommerce`, so deactivation can clear it.
- [MINOR] Every global name is prefixed `hum_for_woocommerce`, `HumForWooCommerce` or `HUM_FOR_WOOCOMMERCE`.
- [MINOR] Addresses the plugin gives out are built with `rest_url()`, so "Plain" permalinks work.

## WordPress.org rules

- [BLOCK] GPL-compatible code only; no obfuscated or minified-only PHP or JavaScript.
- [MAJOR] No self-updater, no locked features, no tracking without consent. The readme's External services section says what goes to Hum and links the terms and privacy policy.

## The zip

- [BLOCK] The release zip never holds tests, CI files, tools (the test payment plugin), docs, `vendor/` or development files.
- [MAJOR] The tag, the header `Version`, `HUM_FOR_WOOCOMMERCE_VERSION` and `Stable tag` agree.

## The test payment plugin (`tools/hum-test-payment/`)

- [BLOCK] It never registers unless the shop's `wp-config.php` defines `HUM_TEST_PAYMENT_ALLOWED` as `true`.
