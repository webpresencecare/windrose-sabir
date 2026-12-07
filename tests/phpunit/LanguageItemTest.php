<?php
/**
 * The language item block: MSLS's links for the current page, names in their own language, lang and
 * hreflang, the current language as plain text, inside and outside a Navigation block; the network setting
 * (Windrose Sabir's or each site's MSLS settings) and the block's overrides; the dropdown form.
 *
 * @package Windrose\Sabir
 */

use lloc\Msls\Registry\Registry;
use Windrose\Sabir\Language_Item;
use Windrose\Sabir\Modules;

/**
 * @covers \Windrose\Sabir\Language_Item
 */
class LanguageItemTest extends Sabir_TestCase {

	private int $en      = 0;
	private int $fr_post = 0;

	public function set_up(): void {
		parent::set_up();
		$this->group( 'Windrose', array( self::$main, self::$fr ) );
		$this->en = self::factory()->post->create( array( 'post_title' => 'Fields' ) );
		switch_to_blog( self::$fr );
		$this->fr_post = self::factory()->post->create( array( 'post_title' => 'Champs' ) );
		update_option( 'msls_' . $this->fr_post, array( 'en_US' => $this->en ) );
		restore_current_blog();
		update_option( 'msls_' . $this->en, array( 'fr_FR' => $this->fr_post ) );
	}

	/**
	 * Renders the block for the page of a post.
	 *
	 * @param int                  $post    Post ID on the main site.
	 * @param array<string, mixed> $attrs   Attributes.
	 * @param array<string, mixed> $context Block context (a Navigation block gives maxNestingLevel).
	 * @return string
	 */
	private function render_for( int $post, array $attrs = array(), array $context = array() ): string {
		$this->go_to( get_permalink( $post ) );
		Registry::clear();
		$block = new WP_Block(
			array(
				'blockName'    => Language_Item::NAME,
				'attrs'        => $attrs,
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			),
			$context
		);
		return $block->render();
	}

	/**
	 * Renders the block on the French site, for the French post.
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @return string
	 */
	private function render_in_french( array $attrs = array() ): string {
		switch_to_blog( self::$fr );
		$html = $this->render_for( $this->fr_post, $attrs );
		restore_current_blog();
		return $html;
	}

	/**
	 * The opening tags of rendered HTML, in order, read with the HTML API: tag name, class and the attributes the
	 * tests look at.
	 *
	 * @param string $html Rendered block.
	 * @return list<array<string, string|true|null>>
	 */
	private function tags( string $html ): array {
		$tags      = array();
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag() ) {
			$tag = array( 'tag' => $processor->get_tag() );
			foreach ( array( 'class', 'lang', 'hreflang', 'href', 'aria-current', 'aria-hidden', 'aria-label' ) as $name ) {
				$value = $processor->get_attribute( $name );
				if ( null !== $value ) {
					$tag[ $name ] = $value;
				}
			}
			$tags[] = $tag;
		}
		return $tags;
	}

	/**
	 * The tags with a class.
	 *
	 * @param string $html Rendered block.
	 * @param string $name Class name.
	 * @return list<array<string, string|true|null>>
	 */
	private function with_class( string $html, string $name ): array {
		return array_values(
			array_filter(
				$this->tags( $html ),
				static fn( array $tag ): bool => is_string( $tag['class'] ?? null ) && in_array( $name, explode( ' ', $tag['class'] ), true )
			)
		);
	}

	public function test_links_to_the_translation_with_lang_and_hreflang(): void {
		$html = $this->render_for( $this->en );
		$fr   = get_blog_permalink( self::$fr, $this->fr_post );

		$this->assertStringStartsWith( '<ul class="windrose-language-item wp-block-windrose-language-item">', $html );
		$this->assertStringContainsString( '<li class="windrose-language-item__item is-current"><span class="windrose-language-item__current" lang="en" aria-current="true"><span translate="no">English</span></span></li>', $html, 'The current language is plain text.' );
		$this->assertStringNotContainsString( 'href="' . esc_url( get_permalink( $this->en ) ) . '"', $html );
		$this->assertStringContainsString( 'href="' . esc_url( $fr ) . '" hreflang="fr" lang="fr"><span translate="no">Français</span>', $html );
	}

	public function test_inside_a_navigation_block_each_language_is_an_item(): void {
		$html = $this->render_for( $this->en, array(), array( 'maxNestingLevel' => 5 ) );
		$this->assertStringStartsWith( '<li class="wp-block-navigation-item windrose-language-item__item is-current"><span class="wp-block-navigation-item__content" lang="en" aria-current="true"><span class="wp-block-navigation-item__label"><span translate="no">English</span></span></span></li>', $html );
		$this->assertSame( 1, substr_count( $html, '<a ' ), 'Only the other language is a link.' );
		$this->assertSame( 2, substr_count( $html, '<li class="wp-block-navigation-item' ) );
		$this->assertStringContainsString( '<span class="wp-block-navigation-item__label">', $html );
		$this->assertStringNotContainsString( '<ul', $html );
	}

	public function test_codes_labels_and_options(): void {
		$html = $this->render_for( $this->en, array( 'display' => 'code' ) );
		$this->assertStringContainsString( '<span translate="no">FR</span><span class="windrose-language-item__name"> (Français)</span>', $html );

		$html = $this->render_for( $this->en, array( 'display' => 'label' ) );
		$this->assertStringContainsString( '>Français</a>', $html, 'MSLS\'s label of the site.' );

		$html = $this->render_for( $this->en, array( 'showCurrent' => false ) );
		$this->assertStringNotContainsString( 'aria-current', $html );
		$this->assertStringContainsString( 'hreflang="fr"', $html );

		$alone = self::factory()->post->create();
		$this->assertStringContainsString( 'href="' . esc_url( get_home_url( self::$fr, '/' ) ) . '" hreflang="fr"', $this->render_for( $alone ), 'Without a translation: the site\'s home page.' );
		$this->assertStringNotContainsString( 'hreflang="fr"', $this->render_for( $alone, array( 'hideMissing' => true ) ) );
	}

	public function test_nothing_on_a_site_in_no_group(): void {
		switch_to_blog( self::$social );
		$post = self::factory()->post->create();
		$html = $this->render_for( $post );
		restore_current_blog();
		$this->assertSame( '', $html );
	}

	public function test_codes_and_names(): void {
		$html = $this->render_for( $this->en, array( 'display' => 'code_name' ) );
		$this->assertStringContainsString( '<span translate="no">FR</span> <span translate="no">Français</span></a>', $html );
	}

	public function test_unset_attributes_follow_the_network_setting(): void {
		Language_Item::save_network(
			array(
				'display'      => 'code',
				'show_current' => false,
			)
		);
		$html = $this->render_for( $this->en );
		$this->assertStringContainsString( '<span translate="no">FR</span>', $html, 'Codes, from the network setting.' );
		$this->assertStringNotContainsString( 'aria-current', $html, 'The current language hidden, from the network setting.' );

		$html = $this->render_for(
			$this->en,
			array(
				'display'     => 'name',
				'showCurrent' => true,
			)
		);
		$this->assertStringContainsString( '<span translate="no">Français</span>', $html, 'The block overrides the setting.' );
		$this->assertStringContainsString( 'aria-current="true"', $html );

		Language_Item::save_network( array( 'display' => 'label' ) );
		$this->assertStringContainsString( '<span translate="no">FR</span>', $this->render_for( $this->en, array( 'display' => 'code' ) ), 'A block saved with {"display":"code"} keeps codes.' );

		Language_Item::save_network( array( 'hide_missing' => true ) );
		$alone = self::factory()->post->create();
		$this->assertStringNotContainsString( 'hreflang="fr"', $this->render_for( $alone ), 'Missing translations hidden by the setting.' );
		$this->assertStringContainsString( 'hreflang="fr"', $this->render_for( $alone, array( 'hideMissing' => false ) ), 'The block keeps them.' );
	}

	public function test_separator_and_order(): void {
		Language_Item::save_network(
			array(
				'separator' => '|',
				'order'     => 'current_first',
			)
		);
		$html  = $this->render_in_french();
		$items = $this->with_class( $html, 'windrose-language-item__item' );
		$this->assertCount( 2, $items );
		$this->assertStringContainsString( 'is-current', (string) $items[0]['class'], 'The current language first.' );
		$separators = $this->with_class( $html, 'windrose-language-item__separator' );
		$this->assertCount( 1, $separators, 'Between the items only.' );
		$this->assertSame( 'true', $separators[0]['aria-hidden'] );
		$this->assertStringContainsString( '<span class="windrose-language-item__separator" aria-hidden="true">|</span><a ', $html );

		Language_Item::save_network( array( 'order' => 'fixed' ) );
		$items = $this->with_class( $this->render_in_french(), 'windrose-language-item__item' );
		$this->assertStringNotContainsString( 'is-current', (string) $items[0]['class'], 'The group\'s order: English first.' );
	}

	public function test_following_msls_settings(): void {
		Language_Item::save_network( array( 'follows' => 'msls' ) );
		update_option(
			'msls',
			array(
				'description'           => 'EN',
				'output_current_blog'   => 1,
				'only_with_translation' => 1,
				'before_item'           => '<li>',
				'after_item'            => ' /</li>',
			)
		);
		update_blog_option( self::$fr, 'msls', array( 'description' => 'FR' ) );
		$html = $this->render_for( $this->en );
		$this->assertStringContainsString( 'lang="en" aria-current="true">EN</span>', $html, 'MSLS\'s description as the label; the current blog shown.' );
		$this->assertStringContainsString( 'hreflang="fr" lang="fr">FR</a>', $html );
		$this->assertStringContainsString( '<span class="windrose-language-item__separator" aria-hidden="true">/</span>', $html, 'The text of the item wrappers.' );
		update_option( 'msls', array_merge( get_option( 'msls' ), array( 'after_item' => '&nbsp;|&nbsp;</li>' ) ) );
		$this->assertStringContainsString( '<span class="windrose-language-item__separator" aria-hidden="true">|</span>', $this->render_for( $this->en ), 'Entities decoded, never cut in half.' );
		$alone = self::factory()->post->create();
		$this->assertStringNotContainsString( 'hreflang="fr"', $this->render_for( $alone ), 'Only with translation.' );

		update_option( 'msls', array( 'display' => 2 ) );
		Modules::save_display( 'flags' );
		$this->assertStringNotContainsString( 'aria-current', $this->render_for( $this->en ), 'The current blog not shown.' );
		$this->assertStringContainsString( '<span translate="no">FR</span>', $this->render_for( $this->en ), 'MSLS shows flags only (and the language display allows flags): codes.' );
		Modules::save_display( 'names' );
		$this->assertStringContainsString( '>FR</a>', $this->render_for( $this->en ), 'The language display "names": MSLS\'s labels, no flag.' );
		Modules::save_display( 'codes' );
		update_option( 'msls', array( 'display' => 1 ) );
		$this->assertStringContainsString( '<span translate="no">FR</span><span class="windrose-language-item__name">', $this->render_for( $this->en ), 'The language display "codes": codes.' );
	}

	public function test_a_label_falls_back_to_the_name(): void {
		update_blog_option( self::$fr, 'msls', array() );
		$html = $this->render_for( $this->en, array( 'display' => 'label' ) );
		$this->assertStringContainsString( '>Français</a>', $html, 'No description: the name, not fr_FR.' );
	}

	public function test_dropdown_in_a_navigation_block(): void {
		$html = $this->render_for(
			$this->en,
			array(
				'layout'      => 'dropdown',
				'showCurrent' => false,
			),
			array(
				'maxNestingLevel' => 5,
				'showSubmenuIcon' => true,
			)
		);
		$tags = $this->tags( $html );
		$this->assertSame( array( 'LI', 'DETAILS', 'SUMMARY', 'SPAN', 'SPAN', 'SPAN', 'SPAN', 'SVG', 'PATH', 'UL', 'LI', 'A', 'SPAN', 'SPAN' ), array_column( $tags, 'tag' ) );
		$this->assertSame( 'wp-block-navigation-item has-child open-on-click windrose-language-item__dropdown', $tags[0]['class'] );
		$this->assertSame( 'wp-block-navigation-item__content windrose-language-item__toggle', $tags[2]['class'] );
		$this->assertSame( 'Language: English', $tags[2]['aria-label'], 'The current language is the toggle, even when the block hides it from lists.' );
		$this->assertSame( 'en', $tags[4]['lang'] );
		$this->assertSame( 'true', $tags[6]['aria-hidden'], 'The arrow is decoration.' );
		$this->assertSame( 'wp-block-navigation__submenu-container windrose-language-item__submenu', $tags[9]['class'] );
		$this->assertSame( 'wp-block-navigation-item windrose-language-item__item', $tags[10]['class'] );
		$this->assertSame( 'fr', $tags[11]['hreflang'] );
		$this->assertSame( esc_url( get_blog_permalink( self::$fr, $this->fr_post ) ), esc_url( (string) $tags[11]['href'] ) );
		$this->assertCount( 0, $this->with_class( $html, 'windrose-language-item__separator' ) );

		$html = $this->render_for(
			$this->en,
			array( 'layout' => 'dropdown' ),
			array(
				'maxNestingLevel' => 5,
				'showSubmenuIcon' => false,
			)
		);
		$this->assertCount( 0, $this->with_class( $html, 'windrose-language-item__icon' ), 'The Navigation hides submenu icons.' );
		$processor = new WP_HTML_Tag_Processor( $html );
		$processor->next_tag( 'details' );
		$this->assertNull( $processor->get_attribute( 'open' ), 'Closed until clicked.' );

		$html      = $this->render_for(
			$this->en,
			array( 'layout' => 'dropdown' ),
			array(
				'maxNestingLevel'   => 5,
				'submenuVisibility' => 'always',
			)
		);
		$processor = new WP_HTML_Tag_Processor( $html );
		$processor->next_tag( 'li' );
		$this->assertTrue( $processor->has_class( 'open-always' ), 'Core\'s class for submenus always open.' );
		$this->assertFalse( $processor->has_class( 'open-on-click' ) );
		$processor->next_tag( 'details' );
		$this->assertTrue( $processor->get_attribute( 'open' ), 'A Navigation with submenus always open: the dropdown starts open.' );
	}

	public function test_dropdown_outside_a_navigation_block(): void {
		Language_Item::save_network( array( 'display' => 'code' ) );
		$html = $this->render_in_french( array( 'layout' => 'dropdown' ) );
		$tags = $this->tags( $html );
		$this->assertSame( 'DIV', $tags[0]['tag'] );
		$this->assertSame( 'windrose-language-item windrose-language-item--dropdown wp-block-windrose-language-item', $tags[0]['class'] );
		$this->assertSame( 'DETAILS', $tags[1]['tag'] );
		$this->assertSame( 'Language: FR (Français)', $tags[2]['aria-label'] );
		$links = array_values( array_filter( $tags, static fn( array $tag ): bool => 'A' === $tag['tag'] ) );
		$this->assertCount( 1, $links );
		$this->assertSame( 'en', $links[0]['hreflang'] );
	}

	public function test_a_dropdown_with_no_other_language_is_a_list(): void {
		$alone = self::factory()->post->create();
		$html  = $this->render_for(
			$alone,
			array(
				'layout'      => 'dropdown',
				'hideMissing' => true,
			)
		);
		$this->assertStringNotContainsString( '<details', $html );
		$this->assertStringContainsString( 'aria-current="true"', $html );
	}

	public function test_a_dropdown_with_nothing_to_open_follows_show_current(): void {
		$alone = self::factory()->post->create();
		$html  = $this->render_for(
			$alone,
			array(
				'layout'      => 'dropdown',
				'hideMissing' => true,
				'showCurrent' => false,
			)
		);
		$this->assertSame( '', $html, 'As the list form: no lone current language.' );
	}

	public function test_names_and_tags(): void {
		$this->assertSame( 'Français', Language_Item::name( 'fr_FR', array( 'en_US', 'fr_FR' ) ) );
		$this->assertSame( 'العربية', Language_Item::name( 'ar', array( 'ar', 'en_US' ) ) );
		$this->assertStringContainsString( 'United Kingdom', Language_Item::name( 'en_GB', array( 'en_US', 'en_GB' ) ), 'Two Englishes: with the region.' );
		$this->assertSame( 'fr', Language_Item::tag( 'fr_FR', array( 'en_US', 'fr_FR' ) ) );
		$this->assertSame( 'en-GB', Language_Item::tag( 'en_GB', array( 'en_US', 'en_GB' ) ) );
		$this->assertSame( 'de-CH', Language_Item::tag( 'de_CH_informal', array( 'de_DE', 'de_CH_informal' ) ) );
	}

	public function test_core_navigation_accepts_the_block(): void {
		$navigation = WP_Block_Type_Registry::get_instance()->get_registered( 'core/navigation' );
		$this->assertContains( Language_Item::NAME, $navigation->allowed_blocks );
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( Language_Item::NAME ) );
	}
}
