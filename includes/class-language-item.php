<?php
/**
 * The language item block `windrose/language-item` (Site Editor module): links to the current page in
 * the other languages of the site's group, through Multisite Language Switcher's own links (the same addresses as
 * its switcher and hreflang).
 *
 * - Inside a Navigation block, one navigation item per language (`<li class="wp-block-navigation-item">`, styled like
 *   the other items); elsewhere a list. Core's Navigation accepts it through its `allowedBlocks` (server: the block
 *   metadata filter; editor: the `blocks.registerBlockType` filter in src/language-item).
 * - Or a dropdown (`layout` "dropdown"): the current language opens the others, with a native `<details>` element (no
 *   script; styled as a submenu of core's Navigation inside one).
 * - Text: the language's name in its own language (with the region when two sites share a language), its code (FR,
 *   with the name for screen readers), code and name, or the label set in MSLS's settings.
 * - Each link has `lang` and `hreflang` (the language's BCP 47 tag, short when it is unique, as MSLS's hreflang). The
 *   current language is plain text, not a link (`lang`, `aria-current="true"`). Language names carry `translate="no"`.
 *
 * What the block shows follows a network setting (`windrose_sabir_language_item`): Windrose Sabir's own settings
 * (display, current language, languages without a translation, separator, order), or each site's Multisite Language
 * Switcher settings (its display, description, "show current blog", "only with translation" and the text of its item
 * wrappers as the separator; with the network language display "codes", codes). Each block attribute left unset
 * follows the setting; a value set on the block overrides it.
 *
 * | Network option                 | Value                                                                              |
 * |--------------------------------|------------------------------------------------------------------------------------|
 * | `windrose_sabir_language_item` | `{ follows, display, show_current, hide_missing, separator, order }`, follows `sabir` or `msls` |
 *
 * @package Windrose\Sabir
 */

declare( strict_types=1 );

namespace Windrose\Sabir;

use WP_Block;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Language item block.
 *
 * @phpstan-type Item array{locale: string, name: string, code: string, label: string, tag: string, current: bool, url: string}
 * @phpstan-type Network array{follows: string, display: string, show_current: bool, hide_missing: bool, separator: string, order: string}
 * @phpstan-type Effective array{display: string, showCurrent: bool, hideMissing: bool, separator: string, order: string, layout: string}
 */
final class Language_Item {

	public const NAME   = 'windrose/language-item';
	public const HANDLE = 'windrose-sabir-language-item';
	public const OPTION = 'windrose_sabir_language_item';

	/** What the block follows: Windrose Sabir's settings or each site's MSLS settings. */
	public const FOLLOWS = array( 'sabir', 'msls' );

	/** Text of each language. */
	public const DISPLAYS = array( 'name', 'code', 'label', 'code_name' );

	/** Order of the languages: the group's order (MSLS's), or the current language first. */
	public const ORDERS = array( 'fixed', 'current_first' );

	/** Forms of the block. */
	public const LAYOUTS = array( 'list', 'dropdown' );

	/** Longest separator, in characters. */
	public const SEPARATOR_MAX = 8;

	/** MSLS's "Flag only" display type (its link types are numbered from 0). */
	private const MSLS_FLAG_ONLY = 2;

	/**
	 * Hooks the block when the Site Editor module is on.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( ! Modules::on( 'site_editor' ) ) {
			return;
		}
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'block_type_metadata', array( __CLASS__, 'navigation_metadata' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_data' ) );
	}

	/**
	 * Registers the scripts, the style and the block.
	 *
	 * @return void
	 */
	public static function register(): void {
		$asset_file = WINDROSE_SABIR_DIR . '/build/language-item.asset.php';
		$asset      = is_readable( $asset_file ) ? require $asset_file : array();
		$deps       = is_array( $asset ) && is_array( $asset['dependencies'] ?? null ) ? $asset['dependencies'] : array();
		$ver        = is_array( $asset ) && is_string( $asset['version'] ?? null ) ? $asset['version'] : WINDROSE_SABIR_VERSION;
		$src        = plugins_url( 'build/language-item.js', WINDROSE_SABIR_FILE );
		wp_register_script( self::HANDLE, '' === $src ? false : $src, $deps, $ver, array( 'in_footer' => false ) );
		wp_set_script_translations( self::HANDLE, 'windrose-sabir', WINDROSE_SABIR_DIR . '/languages' );
		wp_register_style( self::HANDLE, plugins_url( 'blocks/language-item/style.css', WINDROSE_SABIR_FILE ), array(), WINDROSE_SABIR_VERSION );
		wp_register_style( self::HANDLE . '-editor', plugins_url( 'build/language-item.css', WINDROSE_SABIR_FILE ), array(), $ver );
		register_block_type(
			WINDROSE_SABIR_DIR . '/blocks/language-item',
			array( 'render_callback' => array( __CLASS__, 'render' ) )
		);
	}

	/**
	 * Lets core's Navigation block hold the language item.
	 *
	 * @param mixed $metadata Block metadata.
	 * @return mixed
	 */
	public static function navigation_metadata( $metadata ) {
		if ( ! is_array( $metadata ) || 'core/navigation' !== ( $metadata['name'] ?? '' ) ) {
			return $metadata;
		}
		$allowed = is_array( $metadata['allowedBlocks'] ?? null ) ? $metadata['allowedBlocks'] : array();
		if ( ! in_array( self::NAME, $allowed, true ) ) {
			$allowed[] = self::NAME;
		}
		$metadata['allowedBlocks'] = $allowed;
		return $metadata;
	}

	/**
	 * The languages of the current site's group for the editor preview (names, codes, labels; no links), and what
	 * the block shows on this site when its attributes are unset.
	 *
	 * @return void
	 */
	public static function editor_data(): void {
		$items = array();
		foreach ( self::items( false ) as $item ) {
			unset( $item['url'] );
			$items[] = $item;
		}
		wp_add_inline_script(
			self::HANDLE,
			'window.windroseSabirLanguages = ' . wp_json_encode( $items ) . '; window.windroseSabirLanguageItem = ' . wp_json_encode(
				array(
					'defaults' => self::defaults(),
					'follows'  => self::network()['follows'],
				)
			) . ';',
			'before'
		);
	}

	/**
	 * The network setting, completed with its defaults (the same result as before the setting existed).
	 *
	 * @return Network
	 */
	public static function network(): array {
		$stored = get_site_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return self::clean( $stored );
	}

	/**
	 * Saves the network setting (unknown keys and values ignored, missing keys kept).
	 *
	 * @param array<string, mixed> $values New values.
	 * @return Network The setting afterwards.
	 */
	public static function save_network( array $values ): array {
		$settings = self::clean( array_merge( self::network(), $values ) );
		update_site_option( self::OPTION, $settings );
		return $settings;
	}

	/**
	 * A valid network setting from any array.
	 *
	 * @param array<mixed> $values Values.
	 * @return Network
	 */
	private static function clean( array $values ): array {
		$pick = static fn( string $key, array $allowed ): string => is_string( $values[ $key ] ?? null ) && in_array( $values[ $key ], $allowed, true ) ? $values[ $key ] : $allowed[0];
		return array(
			'follows'      => $pick( 'follows', self::FOLLOWS ),
			'display'      => $pick( 'display', self::DISPLAYS ),
			'show_current' => ! array_key_exists( 'show_current', $values ) || (bool) $values['show_current'],
			'hide_missing' => (bool) ( $values['hide_missing'] ?? false ),
			'separator'    => self::separator( $values['separator'] ?? '' ),
			'order'        => $pick( 'order', self::ORDERS ),
		);
	}

	/**
	 * A separator: short plain text, or nothing.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function separator( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		// Decoded before cutting, so an entity (&nbsp;) is never cut in half; every output escapes it. Plain text from
		// here: spaces around it (no-break ones too) go, the item's margin spaces it.
		$text = html_entity_decode( sanitize_text_field( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return mb_substr( (string) preg_replace( '/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $text ), 0, self::SEPARATOR_MAX );
	}

	/**
	 * What the block shows on the current site when its attributes are unset: Windrose Sabir's network setting, or this
	 * site's Multisite Language Switcher settings.
	 *
	 * @return array{display: string, showCurrent: bool, hideMissing: bool, separator: string, order: string}
	 */
	public static function defaults(): array {
		$network = self::network();
		if ( 'msls' === $network['follows'] && Plugin::msls_active() ) {
			return self::from_msls();
		}
		return array(
			'display'     => $network['display'],
			'showCurrent' => $network['show_current'],
			'hideMissing' => $network['hide_missing'],
			'separator'   => $network['separator'],
			'order'       => $network['order'],
		);
	}

	/**
	 * The current site's MSLS settings, as the block's settings: MSLS's switcher shows each site's description (its
	 * label), or codes when Windrose Sabir's network language display says codes, or when MSLS shows flags only (a
	 * flag stands for a country: the code is its flag-free equivalent). The text of MSLS's item wrappers, when they
	 * hold any (" | "), separates the items; its list wrappers have no place in a menu.
	 *
	 * @return array{display: string, showCurrent: bool, hideMissing: bool, separator: string, order: string}
	 */
	public static function from_msls(): array {
		$options = msls_options();
		$display = 'label';
		if ( 'codes' === Modules::display() || ( 'flags' === Modules::display() && self::MSLS_FLAG_ONLY === (int) $options->display ) ) {
			$display = 'code';
		}
		$separator = self::separator( wp_strip_all_tags( (string) $options->after_item ) );
		if ( '' === $separator ) {
			$separator = self::separator( wp_strip_all_tags( (string) $options->before_item ) );
		}
		return array(
			'display'     => $display,
			'showCurrent' => (bool) $options->output_current_blog,
			'hideMissing' => (bool) $options->only_with_translation,
			'separator'   => $separator,
			'order'       => 'fixed',
		);
	}

	/**
	 * The settings a block renders with: each attribute it sets, else the default of the site.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @return Effective
	 */
	public static function resolve( array $attrs ): array {
		$defaults = self::defaults();
		return array(
			'display'     => is_string( $attrs['display'] ?? null ) && in_array( $attrs['display'], self::DISPLAYS, true ) ? $attrs['display'] : $defaults['display'],
			'showCurrent' => is_bool( $attrs['showCurrent'] ?? null ) ? $attrs['showCurrent'] : $defaults['showCurrent'],
			'hideMissing' => is_bool( $attrs['hideMissing'] ?? null ) ? $attrs['hideMissing'] : $defaults['hideMissing'],
			'separator'   => $defaults['separator'],
			'order'       => $defaults['order'],
			'layout'      => is_string( $attrs['layout'] ?? null ) && in_array( $attrs['layout'], self::LAYOUTS, true ) ? $attrs['layout'] : 'list',
		);
	}

	/**
	 * The languages of the current site's MSLS collection, with links to the current page when $links is true.
	 *
	 * @param bool                 $links    Compute the links (front end).
	 * @param array<string, mixed> $settings Effective settings (showCurrent, hideMissing, order).
	 * @return list<Item>
	 */
	public static function items( bool $links, array $settings = array() ): array {
		if ( ! Plugin::msls_active() ) {
			return array();
		}
		$collection = msls_blog_collection();
		$blogs      = $collection->get_objects();
		$locales    = array();
		foreach ( $blogs as $blog ) {
			$locales[] = $blog->get_language();
		}
		$hide    = true === ( $settings['hideMissing'] ?? false );
		$options = $links ? \lloc\Msls\Options\Options::create() : null;
		$items   = array();
		foreach ( $blogs as $blog ) {
			$locale  = $blog->get_language();
			$current = $collection->is_current_blog( $blog );
			$url     = '';
			if ( null !== $options ) {
				if ( $current && false === ( $settings['showCurrent'] ?? true ) ) {
					continue;
				}
				$plain = \lloc\Msls\Options\Options::class === get_class( $options );
				if ( ! $current && $hide && ! $plain && ! $options->has_value( $locale ) ) {
					continue;
				}
				// The current language is plain text: no address needed.
				$url = $current ? '' : (string) $blog->get_url( $options );
				if ( '' === $url && ! $current ) {
					// MSLS gives no address for a page without translation there: its home page, unless hidden.
					if ( $hide ) {
						continue;
					}
					$url = (string) get_home_url( (int) $blog->userblog_id, '/' );
				}
			}
			// MSLS's description falls back to the locale when none is set: no label then.
			$label   = (string) $blog->get_description();
			$items[] = array(
				'locale'  => $locale,
				'name'    => self::name( $locale, $locales ),
				'code'    => strtoupper( self::tag( $locale, $locales ) ),
				'label'   => $label === $locale ? '' : $label,
				'tag'     => self::tag( $locale, $locales ),
				'current' => $current,
				'url'     => $url,
			);
		}//end foreach
		if ( 'current_first' === ( $settings['order'] ?? 'fixed' ) ) {
			usort( $items, static fn( array $a, array $b ): int => (int) $b['current'] <=> (int) $a['current'] );
		}
		return $items;
	}

	/**
	 * A language's name in its own language: the language alone, or with its region when another site of the list
	 * uses the same language.
	 *
	 * @param string   $locale  Locale.
	 * @param string[] $locales Every locale of the list.
	 * @return string
	 */
	public static function name( string $locale, array $locales ): string {
		$language = strtok( $locale, '_' );
		$shared   = count( array_filter( $locales, static fn( string $other ): bool => strtok( $other, '_' ) === $language ) ) > 1;
		if ( $shared || ! class_exists( \Locale::class ) ) {
			return Languages::name( $locale );
		}
		$name = \Locale::getDisplayLanguage( (string) $language, (string) $language );
		return is_string( $name ) && '' !== $name && $name !== $language ? mb_ucfirst( $name ) : Languages::name( $locale );
	}

	/**
	 * A language's BCP 47 tag: the language alone when unique in the list (fr), else with its region (en-GB).
	 *
	 * @param string   $locale  Locale.
	 * @param string[] $locales Every locale of the list.
	 * @return string
	 */
	public static function tag( string $locale, array $locales ): string {
		$parts    = explode( '_', $locale );
		$language = strtolower( $parts[0] );
		$shared   = count( array_filter( $locales, static fn( string $other ): bool => strtolower( explode( '_', $other )[0] ) === $language ) ) > 1;
		if ( ! $shared || ! isset( $parts[1] ) ) {
			return $language;
		}
		return $language . '-' . strtoupper( $parts[1] );
	}

	/**
	 * The text of one language (HTML).
	 *
	 * @param array  $item    Language.
	 * @param string $display name, code, label or code_name.
	 * @phpstan-param Item $item
	 * @return string
	 */
	private static function text( array $item, string $display ): string {
		return match ( $display ) {
			'code'      => sprintf( '<span translate="no">%1$s</span><span class="windrose-language-item__name"> (%2$s)</span>', esc_html( $item['code'] ), esc_html( $item['name'] ) ),
			'code_name' => sprintf( '<span translate="no">%1$s</span> <span translate="no">%2$s</span>', esc_html( $item['code'] ), esc_html( $item['name'] ) ),
			'label'     => esc_html( '' !== $item['label'] ? $item['label'] : $item['name'] ),
			default     => sprintf( '<span translate="no">%s</span>', esc_html( $item['name'] ) ),
		};
	}

	/**
	 * The text of one language as screen readers read it (plain text).
	 *
	 * @param array  $item    Language.
	 * @param string $display name, code, label or code_name.
	 * @phpstan-param Item $item
	 * @return string
	 */
	private static function plain( array $item, string $display ): string {
		return html_entity_decode( wp_strip_all_tags( self::text( $item, $display ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * One language: a link, or plain text for the current one.
	 *
	 * @param array  $item    Language.
	 * @param string $display Text of the language.
	 * @param bool   $in_nav  Inside a Navigation block.
	 * @phpstan-param Item $item
	 * @return string
	 */
	private static function entry( array $item, string $display, bool $in_nav ): string {
		$text = self::text( $item, $display );
		$text = $in_nav ? '<span class="wp-block-navigation-item__label">' . $text . '</span>' : $text;
		$tag  = esc_attr( $item['tag'] );
		if ( $item['current'] ) {
			return sprintf( '<span class="%1$s" lang="%2$s" aria-current="true">%3$s</span>', $in_nav ? 'wp-block-navigation-item__content' : 'windrose-language-item__current', $tag, $text );
		}
		return sprintf( '<a class="%1$s" href="%2$s" hreflang="%3$s" lang="%3$s">%4$s</a>', $in_nav ? 'wp-block-navigation-item__content' : 'windrose-language-item__link', esc_url( $item['url'] ), $tag, $text );
	}

	/**
	 * The `<li>` of each language, with the separator before every item but the first.
	 *
	 * @param array  $items    Languages.
	 * @param array  $settings Settings.
	 * @param bool   $in_nav   Inside a Navigation block.
	 * @param string $extra    Extra classes for each item (inside a Navigation block).
	 * @phpstan-param list<Item> $items
	 * @phpstan-param Effective $settings
	 * @return string
	 */
	private static function list_items( array $items, array $settings, bool $in_nav, string $extra ): string {
		$html = '';
		foreach ( $items as $index => $item ) {
			$separator = $index > 0 && '' !== $settings['separator']
				? '<span class="windrose-language-item__separator" aria-hidden="true">' . esc_html( $settings['separator'] ) . '</span>'
				: '';
			$class     = ( $in_nav ? 'wp-block-navigation-item ' : '' ) . 'windrose-language-item__item' . ( $item['current'] ? ' is-current' : '' );
			$html     .= sprintf( '<li class="%1$s">%2$s%3$s</li>', esc_attr( $class . $extra ), $separator, self::entry( $item, $settings['display'], $in_nav ) );
		}
		return $html;
	}

	/**
	 * Renders the block.
	 *
	 * @param array<string, mixed> $attrs   Attributes.
	 * @param string               $content Saved content (none).
	 * @param WP_Block|null        $block   Block instance.
	 * @return string
	 */
	public static function render( $attrs, $content = '', $block = null ): string {
		unset( $content );
		$attrs    = is_array( $attrs ) ? $attrs : array();
		$settings = self::resolve( $attrs );
		$dropdown = 'dropdown' === $settings['layout'];
		// A dropdown always needs the current language: it is the toggle.
		$items  = self::items( true, $dropdown ? array_merge( $settings, array( 'showCurrent' => true ) ) : $settings );
		$in_nav = $block instanceof WP_Block && array_key_exists( 'maxNestingLevel', $block->context );
		$extra  = $in_nav && is_string( $attrs['className'] ?? null ) ? ' ' . $attrs['className'] : '';
		if ( array() === $items ) {
			return '';
		}
		if ( $dropdown ) {
			$current = array_values( array_filter( $items, static fn( array $item ): bool => $item['current'] ) );
			$others  = array_values( array_filter( $items, static fn( array $item ): bool => ! $item['current'] ) );
			if ( array() !== $others ) {
				$context = $block instanceof WP_Block ? $block->context : array();
				$icon    = ! $in_nav || false !== ( $context['showSubmenuIcon'] ?? true );
				// A Navigation whose submenus are always open (its overlay, for example): the dropdown starts open too.
				$open = $in_nav && 'always' === ( $context['submenuVisibility'] ?? '' );
				return self::dropdown( $current[0] ?? null, $others, $settings, $in_nav, $extra, $icon, $open );
			}
			// Nothing to open: the list, which shows the current language only when the settings say so.
			if ( ! $settings['showCurrent'] ) {
				return '';
			}
		}
		$html = self::list_items( $items, $settings, $in_nav, $extra );
		if ( $in_nav ) {
			return $html;
		}
		return sprintf( '<ul %1$s>%2$s</ul>', get_block_wrapper_attributes( array( 'class' => 'windrose-language-item' ) ), $html );
	}

	/**
	 * The dropdown: a `<details>` element whose summary is the current language, the other languages in its list.
	 *
	 * @param array|null $current  Current language (none when this site is not in the list).
	 * @param array      $others   Other languages.
	 * @param array      $settings Settings.
	 * @param bool       $in_nav   Inside a Navigation block.
	 * @param string     $extra    Extra classes (inside a Navigation block).
	 * @param bool       $icon     Show the submenu arrow.
	 * @param bool       $open     Open from the start (core's "always" submenus).
	 * @phpstan-param Item|null $current
	 * @phpstan-param list<Item> $others
	 * @phpstan-param Effective $settings
	 * @return string
	 */
	private static function dropdown( ?array $current, array $others, array $settings, bool $in_nav, string $extra, bool $icon, bool $open ): string {
		$label = null === $current
			? esc_html__( 'Languages', 'windrose-sabir' )
			: sprintf( '<span lang="%1$s">%2$s</span>', esc_attr( $current['tag'] ), self::text( $current, $settings['display'] ) );
		if ( null === $current ) {
			$name = __( 'Languages', 'windrose-sabir' );
		} else {
			/* translators: %s: the current language, as the language item shows it (Français, FR (Français)). */
			$name = sprintf( __( 'Language: %s', 'windrose-sabir' ), self::plain( $current, $settings['display'] ) );
		}
		$arrow = $icon
			? '<span class="wp-block-navigation__submenu-icon windrose-language-item__icon" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true" focusable="false"><path d="M1.50002 4L6.00002 8L10.5 4" stroke-width="1.5"></path></svg></span>'
			: '';
		$list  = self::list_items( $others, array_merge( $settings, array( 'separator' => '' ) ), $in_nav, '' );
		if ( $in_nav ) {
			return sprintf(
				'<li class="%1$s"><details class="windrose-language-item__details"%6$s><summary class="wp-block-navigation-item__content windrose-language-item__toggle" aria-label="%2$s"><span class="wp-block-navigation-item__label">%3$s</span>%4$s</summary><ul class="wp-block-navigation__submenu-container windrose-language-item__submenu">%5$s</ul></details></li>',
				esc_attr( 'wp-block-navigation-item has-child ' . ( $open ? 'open-always' : 'open-on-click' ) . ' windrose-language-item__dropdown' . $extra ),
				esc_attr( $name ),
				$label,
				$arrow,
				$list,
				$open ? ' open' : ''
			);
		}
		return sprintf(
			'<div %1$s><details class="windrose-language-item__details"><summary class="windrose-language-item__toggle" aria-label="%2$s">%3$s%4$s</summary><ul class="windrose-language-item__submenu">%5$s</ul></details></div>',
			get_block_wrapper_attributes( array( 'class' => 'windrose-language-item windrose-language-item--dropdown' ) ),
			esc_attr( $name ),
			$label,
			$arrow,
			$list
		);
	}
}
