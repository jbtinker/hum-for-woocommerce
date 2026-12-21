# Hum for WooCommerce: project instructions

The WordPress plugin that connects a WooCommerce shop to Hum (slug `hum-for-woocommerce`).
The epic is **HN-601** in the Hum - Node Jira project; its stories with the label
`woo-plugin` are built here. Hum's own side of the connection is built in Hum-Node.

**This repository is public.** Read "Never in this repo" below before every commit.

## What's here

| Path | What it is |
| --- | --- |
| `hum-for-woocommerce.php` | The plugin header and hooks. Kept to old PHP syntax, so an old PHP shows the notice instead of a parse error. |
| `src/` | The plugin's classes, one per file (`class-*.php`, namespace `HumForWooCommerce`). |
| `uninstall.php` | Deletes every option in `Options::all()`. A new option must be added there. |
| `readme.txt` | The WordPress.org readme. Its `Stable tag` must match the header. |
| `tests/` | PHPUnit, run inside real WordPress and WooCommerce. |
| `tools/hum-test-payment/` | A separate plugin for test shops that marks orders paid. Never in the release zip. It stays off unless the shop's `wp-config.php` has `define( 'HUM_TEST_PAYMENT_ALLOWED', true );`. |
| `.claude/REVIEW_CHECKLIST.md` | What the reviewer checks, with severities. |
| `bin/` | `install-wp-tests.sh`, `build-zip.sh`, `check-versions.sh`. |
| `.github/workflows/` | `ci.yml` (every pull request, main and tags) and the weekly WooCommerce release-candidate run. |

## Rules the code keeps

- **Minimum versions:** WordPress 7.0, WooCommerce 11.0, PHP 7.4 (`src/class-requirements.php`).
  Below them the plugin shows one notice and loads nothing else. Don't use syntax newer than
  PHP 7.4 (no `match`, `?->`, union types, `enum`, `readonly`): this PC runs PHP 8.5, so it's
  easy to slip. `phpcs` (PHPCompatibilityWP, `testVersion 7.4-`) catches it.
- **Orders:** only through WooCommerce's order functions (`wc_get_order()`, `WC_Order`), never
  the posts tables or `get_post_meta()`. The plugin declares new order storage (HPOS) and block
  checkout compatibility.
- **Nothing is sent to Hum before Connect.** Every outside call goes through
  `HumForWooCommerce\Hum_Client`, which refuses while the shop isn't connected.
  `tests/test-no-outside-calls.php` watches every outside call from the moment the plugin loads,
  and calls every callback the plugin puts on a hook, so a new hook is covered by itself. A
  callback that needs arguments makes that test fail until it is given sample ones there.
  Never call `wp_remote_*` anywhere else.
- **Which Hum:** `https://app.simplyhum.com`, or `HUM_FOR_WOOCOMMERCE_URL` in the shop's
  `wp-config.php` (the test shop points it at Stage). It must be https (http only on a shop whose
  environment type is `local`). A wrong value makes the client refuse; it never falls back to
  the live app.
- **Addresses** the plugin gives out are built with `rest_url()`, so "Plain" permalinks work.
- **WordPress.org rules:** GPL, readable code (nothing minified-only), no self-updater, no
  locked features, and the readme's External services section says what goes to Hum.
- Escape all output (`esc_html`, `esc_attr`, `esc_url`), check capabilities and nonces, and keep
  every global name prefixed `hum_for_woocommerce` / `HumForWooCommerce` / `HUM_FOR_WOOCOMMERCE`.

## The shared contract with Hum

How the plugin and Hum talk (signing, every call, its fields, errors and retries) is written
down in Hum-Node's `docs/integrations/woocommerce-api.md`, with example bodies in
`docs/integrations/woocommerce-examples/` (story HN-863). When those exist, keep a copy of the
examples in `tests/fixtures/contract/` and test against the same files, so both sides agree.
Change the contract in Hum-Node first, then copy it here.

## Running it on this PC

PHP 8.5, Node 24, Composer (`C:\php\composer.bat`) and MySQL 8 are here; Docker isn't.
Run everything before pushing, so CI only confirms it.

- **The local test shop:** WordPress with WooCommerce at http://127.0.0.1:9410, in
  `E:\www\hum-woo-local` (outside this repo). Start it with `preview_start {name: "local-shop"}`
  (`.claude/launch.json`, PHP's built-in server) and leave it running. This repo and
  `tools/hum-test-payment` are linked into its `wp-content/plugins`, so edits show straight away.
  Its database login and the test admin login are in `E:\www\hum-woo-local\.db-credentials`:
  never print them or commit them.
- **PHPUnit:** the test copy of WordPress is in the same folder, with its own database
  `hum_woo_test`. From Git Bash:

  ```
  export WP_TESTS_DIR=E:/www/hum-woo-local/tests-lib
  cp -r hum-for-woocommerce.php uninstall.php readme.txt src E:/www/hum-woo-local/tests-wordpress/wp-content/plugins/hum-for-woocommerce/
  vendor/bin/phpunit
  ```

  To reinstall it at other versions: `bin/install-wp-tests.sh hum_woo_test <db user> <db password> 127.0.0.1 <wp version> <wc version>`
  with `WP_CORE_DIR=E:/www/hum-woo-local/tests-wordpress WP_TESTS_DIR=E:/www/hum-woo-local/tests-lib TMPDIR=E:/www/hum-woo-local/tmp`.
- **Coding standards:** `composer install`, then `vendor/bin/phpcs` (fix with `vendor/bin/phpcbf`).
- **Syntax:** `php -l <file>`.
- **Build the zip:** `bash bin/build-zip.sh` (from Git Bash). It builds from the last commit, so
  commit first. It writes `build/hum-for-woocommerce.zip` and `build/hum-test-payment.zip`, and
  fails if anything not on its allow-list is inside.
- **Versions:** `bash bin/check-versions.sh`.
- **The lowest versions (WordPress 7.0, PHP 7.4, WooCommerce 11.0):** WordPress Playground,
  which installs the built zips. Folder mounts fail on Windows drives, so don't use `--mount-dir`.
  Build the zip first; it copies the blueprints next to the zips:

  ```
  npx @wp-playground/cli@latest server --port=9400 --wp=7.0 --php=7.4 --login --blueprint=build/lowest.json --blueprint-may-read-adjacent-files
  ```

  Run it from PowerShell, not Git Bash (Git Bash rewrites `/wordpress/...` paths). Open
  http://127.0.0.1:9400/ first, so its automatic sign-in works. Stop it when done.

## Branches and pull requests

As in Hum-Node: each story on its own branch, `HN-123-short-name`, never straight to `main`.
Push it, open a pull request into `main` (`gh pr create`), and let it merge once the
**Plugin check** job passes. `main` requires that check. If it fails, fix it on the branch.

CI runs on GitHub's hosted runners only (`runs-on: ubuntu-latest`), never on a self-hosted runner.
"Plugin check" is one job that passes only when the versions check, coding standards, PHPUnit
(lowest and current versions), the zip check and WordPress's Plugin Check all pass. A new check
job must be added to its `needs:`.

Each merge to `main` builds the zip as a download on the run (artifact `hum-for-woocommerce`,
plus `hum-test-payment`). A version tag `v0.1.0` also puts it on a GitHub release; the tag, the
header `Version`, the `HUM_FOR_WOOCOMMERCE_VERSION` constant and `Stable tag` must all match.
Only tag a release when JB asks.

## The board, for plugin stories

Hum's nightly Stage update doesn't look at this repo. So once a plugin story is merged and its
zip is built, the chat that built it:

1. writes a Jira comment: what changed, the commit, how it was checked and what wasn't, a link
   to the zip, and a `## How to review` section (numbered steps on the test shop, with **Good:**
   and **Bad:** for each);
2. moves the story from Local Tests to **Stage (Human Review)** itself.

**Ready for Prod is JB's only.** Never move a story there.

## Never in this repo

It's public, and anything pushed is copied and cached.

- No secrets: no API keys, signing secrets, passwords, tokens or `.env` files. Test secrets are
  made up and say so (`made-up-secret`).
- No real shops, shoppers, orders, addresses, emails or phone numbers. Sample data is made up.
- No internal details: server names and addresses, deploy steps, people's account IDs or emails,
  or anything from Hum-Node that isn't already public.
