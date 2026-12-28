<?php
/**
 * PHPUnit bootstrap: the WordPress test library (multisite), with Multisite Language Switcher (MSLS) and Windrose
 * Sabir loaded as network plugins.
 *
 * Environment:
 * - WP_TESTS_DIR: the test library (tests/phpunit of wordpress-develop), as bin/install-wp-tests.sh installs it.
 * - WP_TESTS_CONFIG_FILE_PATH: its wp-tests-config.php (optional; default next to the test library).
 * - WINDROSE_MSLS_DIR: MSLS's folder. Default: the folder `msls` next to the test library (where
 *   bin/install-wp-tests.sh puts it), else `.msls` in this plugin's folder (the copy PHPStan reads: made by
 *   `bash bin/get-msls.sh .msls`, or a symbolic link to an MSLS folder you already have).
 * - WINDROSE_ANCHORS_FILE: the main file of Windrose Anchors (https://github.com/webpresencecare/windrose-anchors),
 *   loaded too when it exists, for Copy's network media tests; they are skipped without it, as on GitHub. Default:
 *   `windrose-anchors/windrose-anchors.php` beside this plugin's folder (a checkout next to this one). "none" leaves
 *   it out.
 *
 * The tests use their own core copy and test database, never real data. On GitHub (ci.yml), bin/install-wp-tests.sh
 * installs them.
 *
 * @package Windrose\Sabir
 */

$windrose_tests_dir = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : '/tmp/wp-tests/develop/tests/phpunit';

$windrose_msls_dir = getenv( 'WINDROSE_MSLS_DIR' );
if ( ! $windrose_msls_dir ) {
	$windrose_msls_dir = dirname( $windrose_tests_dir, 3 ) . '/msls';
	if ( ! is_file( $windrose_msls_dir . '/MultisiteLanguageSwitcher.php' ) ) {
		// A symbolic link is followed: MSLS names itself by its real folder.
		$windrose_msls_link = dirname( __DIR__, 2 ) . '/.msls';
		$windrose_msls_real = realpath( $windrose_msls_link );
		$windrose_msls_dir  = false !== $windrose_msls_real ? $windrose_msls_real : $windrose_msls_link;
	}
}
define( 'WINDROSE_TESTS_MSLS_FILE', $windrose_msls_dir . '/MultisiteLanguageSwitcher.php' );

$windrose_anchors_file = getenv( 'WINDROSE_ANCHORS_FILE' );
if ( ! $windrose_anchors_file ) {
	$windrose_anchors_file = dirname( __DIR__, 3 ) . '/windrose-anchors/windrose-anchors.php';
}
define( 'WINDROSE_TESTS_ANCHORS_FILE', is_file( $windrose_anchors_file ) ? $windrose_anchors_file : '' );

if ( getenv( 'WP_TESTS_CONFIG_FILE_PATH' ) ) {
	define( 'WP_TESTS_CONFIG_FILE_PATH', getenv( 'WP_TESTS_CONFIG_FILE_PATH' ) );
}
foreach ( array( dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills', (string) getenv( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) as $windrose_polyfills ) {
	if ( '' !== $windrose_polyfills && is_dir( $windrose_polyfills ) ) {
		define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $windrose_polyfills );
		break;
	}
}

require_once $windrose_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require WINDROSE_TESTS_MSLS_FILE;
		if ( '' !== WINDROSE_TESTS_ANCHORS_FILE ) {
			require WINDROSE_TESTS_ANCHORS_FILE;
		}
		require dirname( __DIR__, 2 ) . '/windrose-sabir.php';
	}
);

// MSLS only links sites where it is active: make it network-active, as on a real network.
tests_add_filter(
	'site_option_active_sitewide_plugins',
	static function ( $plugins ) {
		$plugins = is_array( $plugins ) ? $plugins : array();
		$plugins[ plugin_basename( WINDROSE_TESTS_MSLS_FILE ) ] = time();
		return $plugins;
	}
);

require $windrose_tests_dir . '/includes/bootstrap.php';

// MSLS 3.2.0's REST class has a constant named NAMESPACE, which PHP 8.6 reports as deprecated when it reads the file.
// Read here, before the tests: the notice is printed, but does not fail the first Sabir test that uses the REST API.
// Remove when MSLS has renamed the constant.
class_exists( \lloc\Msls\RestApi\RestApi::class );

require_once __DIR__ . '/includes/class-sabir-testcase.php';
require_once __DIR__ . '/includes/class-sabir-fake-service.php';
