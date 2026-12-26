<?php
/**
 * Relations for Windrose Sabir's copies: MSLS's `Relations` without writing anything. Copy writes the translation
 * links itself (Links::link()) once the import ran, so the new draft joins the source post's whole set of translations.
 *
 * MSLS's own `Relations` cannot be used here: with MSLS 3.2.0, `Options::create()` takes the post ID it is given only
 * inside wp-admin (`is_admin()`); anywhere else it takes the page's queried object. The Languages panel copies in a
 * REST request, which has none, so the links of an import would be saved in the option `msls_0`.
 *
 * @package Windrose\Sabir
 */

declare( strict_types=1 );

namespace Windrose\Sabir\Copy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Relations that MSLS's content importer collects but does not write.
 */
final class Relations extends \lloc\Msls\ContentImport\Relations {

	/**
	 * Writes nothing: Copy links the posts itself.
	 *
	 * @return void
	 */
	public function create(): void {}
}
