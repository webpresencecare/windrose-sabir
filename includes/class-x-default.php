<?php
/**
 * The hreflang `x-default` link follows the language group, through Multisite Language Switcher's (MSLS) documented
 * filters only.
 *
 * MSLS (3.2.0 and later) prints an `x-default` alternate link on a page with several languages. Left on automatic,
 * it points to the translation on the network's main site, else to the first site. In a language group with a main
 * site, the default language is that site's: `x-default` then points to the translation on the group's main site.
 *
 * | Who decides                                                    | Windrose Sabir            |
 * |----------------------------------------------------------------|---------------------------|
 * | Code on `msls_output_get_alternate_links_default`              | Changes nothing           |
 * | MSLS's setting "hreflang x-default": None, or a site           | Changes nothing           |
 * | Another `x-default` link added to the list by other code       | Changes nothing           |
 * | MSLS's setting on automatic, the group has a main site         | The group's main site     |
 * | The group's main site has no translation of the page           | Changes nothing           |
 * | The site is in no group, or its group has no main site         | Changes nothing           |
 *
 * | Filter                                 | Use                                                               |
 * |----------------------------------------|-------------------------------------------------------------------|
 * | `msls_output_get_alternate_links`      | Notes each site's address of the page as MSLS prints it           |
 * | `msls_output_get_alternate_links_arr`  | Puts the main site's address in MSLS's `x-default` link           |
 *
 * `msls_output_get_alternate_links_default` is not used: as MSLS 3.2.0 documents it (`Output::get_alternate_links()`),
 * a callback on that filter takes the place of MSLS's own "hreflang x-default" setting, on every site.
 *
 * @package Windrose\Sabir
 */

declare( strict_types=1 );

namespace Windrose\Sabir;

use lloc\Msls\Blog\Blog;
use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The `x-default` alternate link of a language group.
 */
final class X_Default {

	/**
	 * The page's address on each site, as MSLS prints its alternate links (site ID => address, empty for none).
	 *
	 * @var array<int, string>
	 */
	private static array $urls = array();

	/**
	 * Hooks the MSLS filters, last: after every other change to the addresses and to the list of links.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'msls_output_get_alternate_links', array( __CLASS__, 'note' ), PHP_INT_MAX, 2 );
		add_filter( 'msls_output_get_alternate_links_arr', array( __CLASS__, 'links' ), PHP_INT_MAX );
	}

	/**
	 * Notes the address MSLS is about to print for a site (`msls_output_get_alternate_links`).
	 *
	 * @param mixed $url  The page's address on that site, empty when it has no translation there.
	 * @param mixed $blog MSLS's site object.
	 * @return mixed The address, unchanged.
	 */
	public static function note( $url, $blog = null ) {
		if ( $blog instanceof Blog ) {
			self::$urls[ (int) $blog->userblog_id ] = is_string( $url ) ? $url : '';
		}
		return $url;
	}

	/**
	 * Points MSLS's `x-default` link to the group's main site (`msls_output_get_alternate_links_arr`).
	 *
	 * @param mixed $tags The alternate links of the page, one `<link>` tag each.
	 * @return mixed The same list; only the address of the `x-default` link may change.
	 */
	public static function links( $tags ) {
		$urls       = self::$urls;
		self::$urls = array();
		if ( ! is_array( $tags ) ) {
			return $tags;
		}
		// MSLS prints x-default for a page with several languages only: asked first, so a page in one language
		// costs no look at the group.
		if ( count( array_filter( $urls ) ) < 2 || self::decided_elsewhere() ) {
			return $tags;
		}
		$main = Groups::main_site( get_current_blog_id() );
		$url  = esc_url_raw( $urls[ $main ] ?? '' );
		if ( 0 === $main || '' === $url ) {
			return $tags;
		}

		$found = array();
		foreach ( $tags as $index => $tag ) {
			if ( ! is_string( $tag ) ) {
				continue;
			}
			$processor = new WP_HTML_Tag_Processor( $tag );
			$hreflang  = $processor->next_tag( 'link' ) ? $processor->get_attribute( 'hreflang' ) : null;
			if ( is_string( $hreflang ) && 'x-default' === strtolower( $hreflang ) ) {
				$found[ $index ] = $processor;
			}
		}
		// None: MSLS printed none. Several: other code added its own, and MSLS then drops its own.
		if ( 1 !== count( $found ) ) {
			return $tags;
		}
		$index     = array_key_first( $found );
		$processor = $found[ $index ];
		if ( $processor->get_attribute( 'href' ) !== $url ) {
			$processor->set_attribute( 'href', $url );
			$tags[ $index ] = $processor->get_updated_html();
		}
		return $tags;
	}

	/**
	 * Whether the site owner already decided x-default: with code on MSLS's filter for it, or in MSLS's setting
	 * "hreflang x-default" (None or a site; empty is automatic).
	 *
	 * @return bool
	 */
	private static function decided_elsewhere(): bool {
		if ( false !== has_filter( 'msls_output_get_alternate_links_default' ) ) {
			return true;
		}
		return '' !== (string) ( msls_options()->x_default ?? '' );
	}
}
