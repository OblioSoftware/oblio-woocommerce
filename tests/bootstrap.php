<?php
/**
 * Loads a local WordPress install with WooCommerce and this plugin active.
 *
 * Tests run against that site's database: every test runs inside a database
 * transaction that is rolled back afterwards, so nothing is left behind.
 * No request is sent to Oblio; the API call is stopped before it happens.
 *
 * WordPress root: the WP_ROOT environment variable, or the folder four levels
 * up (wp-content/plugins/woocommerce-oblio/tests).
 */

// never runnable from the web: the plugin folder is public
if (PHP_SAPI !== 'cli') {
    exit;
}

define('OBLIO_TESTS', true);
// wc_transaction_query() would COMMIT the test transaction
define('WC_USE_TRANSACTIONS', false);

$wpRoot = getenv('WP_ROOT') ?: dirname(__DIR__, 4);
$wpLoad = rtrim($wpRoot, '/\\') . '/wp-load.php';
if (!is_file($wpLoad)) {
    fwrite(STDERR, "wp-load.php not found in {$wpRoot}. Set WP_ROOT to the WordPress folder.\n");
    exit(1);
}

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';
require $wpLoad;

if (!class_exists('WooCommerce') || !function_exists('_wp_oblio_generate_invoice')) {
    fwrite(STDERR, "WooCommerce and WooCommerce Oblio must be active on the site in {$wpRoot}.\n");
    exit(1);
}

// the tests load this plugin's copy of the code, not another install's
$loaded = (new ReflectionFunction('_wp_oblio_generate_invoice'))->getFileName();
if (realpath(dirname($loaded)) !== realpath(dirname(__DIR__))) {
    fwrite(STDERR, "The active WooCommerce Oblio is {$loaded}, not this checkout.\n");
    exit(1);
}

require __DIR__ . '/TestCase.php';
