<?php
/**
 * The hreflang x-default link of Multisite Language Switcher (MSLS) in a language group: the translation on the
 * group's main site, unless the owner decided otherwise in MSLS's setting or with code on MSLS's filter.
 *
 * @package Windrose\Sabir
 */

use lloc\Msls\Frontend\Output;
use lloc\Msls\Registry\Registry;
use Windrose\Sabir\Groups;

/**
 * @covers \Windrose\Sabir\X_Default
 */
class XDefaultTest extends Sabir_TestCase {

	/**
	 * One post per site, translations of each other (site ID => post ID).
	 *
	 * @var array<int, int>
	 */
	private array $posts = array();

	public function set_up(): void {
		parent::set_up();
		$this->posts = $this->translations( array( self::$main, self::$fr, self::$ar ) );
	}

	/**
	 * Creates one post on each site and links them in MSLS.
	 *
	 * @param list<int> $sites Site IDs.
	 * @return array<int, int> Site ID => post ID.
	 */
	private function translations( array $sites ): array {
		$posts = array();
		foreach ( $sites as $site ) {
			switch_to_blog( $site );
			$posts[ $site ] = self::factory()->post->create( array( 'post_title' => 'Fields ' . $site ) );
			restore_current_blog();
		}
		foreach ( $posts as $site => $post ) {
			$links = array();
			foreach ( $posts as $other => $translation ) {
				if ( $other !== $site ) {
					$links[ Groups::locale( $other ) ] = $translation;
				}
			}
			update_blog_option( $site, 'msls_' . $post, $links );
		}
		return $posts;
	}

	/**
	 * A group with a main site.
	 *
	 * @param list<int> $sites Site IDs.
	 * @param int       $main  Main site ID, 0 for none.
	 * @return void
	 */
	private function group_with_main( array $sites, int $main ): void {
		$saved = Groups::save( 0, 'Windrose', $sites, $main );
		$this->assertIsInt( $saved, $saved instanceof WP_Error ? $saved->get_error_message() : '' );
	}

	/**
	 * The post's address on its site.
	 *
	 * @param int $site Site ID.
	 * @return string
	 */
	private function url( int $site ): string {
		switch_to_blog( $site );
		$url = (string) get_permalink( $this->posts[ $site ] );
		restore_current_blog();
		return $url;
	}

	/**
	 * The alternate links MSLS prints in the head of the post's page on a site, read with the HTML API.
	 *
	 * @param int $site Site ID.
	 * @return list<array{hreflang: string, href: string}>
	 */
	private function alternates( int $site ): array {
		switch_to_blog( $site );
		$this->go_to( get_permalink( $this->posts[ $site ] ) );
		Registry::clear();
		$html = Output::create()->get_alternate_links();
		Registry::clear();
		restore_current_blog();

		$links     = array();
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag( 'link' ) ) {
			$links[] = array(
				'hreflang' => (string) $processor->get_attribute( 'hreflang' ),
				'href'     => (string) $processor->get_attribute( 'href' ),
			);
		}
		return $links;
	}

	/**
	 * The addresses of the x-default links among alternate links (one at most is right).
	 *
	 * @param list<array{hreflang: string, href: string}> $links Alternate links.
	 * @return list<string>
	 */
	private function x_default( array $links ): array {
		return array_column( array_filter( $links, static fn( array $link ): bool => 'x-default' === $link['hreflang'] ), 'href' );
	}

	/**
	 * Sets MSLS's setting "hreflang x-default" on a site.
	 *
	 * @param int    $site  Site ID.
	 * @param string $value Empty (automatic), "none" or a site ID.
	 * @return void
	 */
	private function msls_setting( int $site, string $value ): void {
		$options              = (array) get_blog_option( $site, 'msls', array() );
		$options['x_default'] = $value;
		update_blog_option( $site, 'msls', $options );
		Registry::clear();
	}

	public function test_x_default_is_the_group_main_site_not_the_network_main_site(): void {
		$this->group_with_main( array( self::$main, self::$fr, self::$ar ), self::$fr );

		foreach ( array( self::$main, self::$fr, self::$ar ) as $site ) {
			$links = $this->alternates( $site );
			$this->assertSame( array( $this->url( self::$fr ) ), $this->x_default( $links ), 'On site ' . $site );
			$this->assertSame( array( 'ar', 'en', 'fr', 'x-default' ), $this->sorted_codes( $links ) );
		}
	}

	public function test_x_default_is_the_group_main_site_in_a_group_without_the_network_main_site(): void {
		// Left alone, MSLS takes the first site of its list here (Arabic).
		$this->group_with_main( array( self::$fr, self::$ar ), self::$fr );

		$this->assertSame( array( $this->url( self::$fr ) ), $this->x_default( $this->alternates( self::$fr ) ) );
		$this->assertSame( array( $this->url( self::$fr ) ), $this->x_default( $this->alternates( self::$ar ) ) );
	}

	public function test_only_the_address_of_x_default_changes(): void {
		$this->group_with_main( array( self::$main, self::$fr, self::$ar ), self::$fr );

		$links = $this->alternates( self::$ar );
		$this->assertCount( 4, $links );
		$this->assertSame(
			array(
				'en'        => $this->url( self::$main ),
				'fr'        => $this->url( self::$fr ),
				'ar'        => $this->url( self::$ar ),
				'x-default' => $this->url( self::$fr ),
			),
			array_replace(
				array(
					'en'        => '',
					'fr'        => '',
					'ar'        => '',
					'x-default' => '',
				),
				array_column( $links, 'href', 'hreflang' )
			)
		);
		$this->assertSame( 'x-default', $links[3]['hreflang'], 'x-default stays last, where MSLS prints it.' );
	}

	public function test_a_main_site_without_a_translation_leaves_msls_its_choice(): void {
		$this->group_with_main( array( self::$main, self::$fr, self::$ar ), self::$ar );
		// The page exists in English and French only.
		$this->posts = $this->translations( array( self::$main, self::$fr ) );

		$links = $this->alternates( self::$fr );
		$this->assertSame( array( 'en', 'fr', 'x-default' ), $this->sorted_codes( $links ) );
		$this->assertSame( array( $this->url( self::$main ) ), $this->x_default( $links ), 'MSLS: the network\'s main site.' );
	}

	public function test_a_group_without_a_main_site_leaves_msls_its_choice(): void {
		$this->group_with_main( array( self::$main, self::$fr, self::$ar ), 0 );

		$this->assertSame( array( $this->url( self::$main ) ), $this->x_default( $this->alternates( self::$fr ) ) );
	}

	public function test_without_a_group_msls_is_unchanged(): void {
		$this->assertSame( array( $this->url( self::$main ) ), $this->x_default( $this->alternates( self::$fr ) ) );
	}

	public function test_a_group_whose_main_site_is_the_network_main_site_prints_what_msls_prints(): void {
		$this->group_with_main( array( self::$main, self::$fr ), self::$main );
		$this->posts = $this->translations( array( self::$main, self::$fr ) );

		$links = $this->alternates( self::$fr );
		$this->assertSame( array( 'en', 'fr', 'x-default' ), $this->sorted_codes( $links ) );
		$this->assertSame( array( $this->url( self::$main ) ), $this->x_default( $links ) );
	}

	public function test_msls_setting_none_wins(): void {
		$this->group_with_main( array( self::$main, self::$fr, self::$ar ), self::$fr );
		$this->msls_setting( self::$ar, 'none' );

		$links = $this->alternates( self::$ar );
		$this->assertSame( array( 'ar', 'en', 'fr' ), $this->sorted_codes( $links ), 'No x-default on the site that switched it off.' );
		$this->assertSame( array( $this->url( self::$fr ) ), $this->x_default( $this->alternates( self::$main ) ), 'The setting is per site.' );
	}

	public function test_msls_setting_of_a_site_wins(): void {
		$this->group_with_main( array( self::$main, self::$fr, self::$ar ), self::$fr );
		$this->msls_setting( self::$main, (string) self::$ar );

		$this->assertSame( array( $this->url( self::$ar ) ), $this->x_default( $this->alternates( self::$main ) ) );
	}

	public function test_code_on_msls_x_default_filter_wins(): void {
		$this->group_with_main( array( self::$main, self::$fr, self::$ar ), self::$fr );

		add_filter( 'msls_output_get_alternate_links_default', '__return_empty_string' );
		$this->assertSame( array(), $this->x_default( $this->alternates( self::$main ) ) );
		remove_filter( 'msls_output_get_alternate_links_default', '__return_empty_string' );

		$custom = static fn(): string => '<link rel="alternate" href="https://example.org/choose/" hreflang="x-default" />';
		add_filter( 'msls_output_get_alternate_links_default', $custom );
		$this->assertSame( array( 'https://example.org/choose/' ), $this->x_default( $this->alternates( self::$main ) ) );
		remove_filter( 'msls_output_get_alternate_links_default', $custom );

		$this->assertSame( array( $this->url( self::$fr ) ), $this->x_default( $this->alternates( self::$main ) ), 'Without the code: the group\'s main site again.' );
	}

	public function test_an_x_default_added_by_other_code_stays_the_only_one(): void {
		$this->group_with_main( array( self::$main, self::$fr, self::$ar ), self::$fr );

		$own = static function ( array $tags ): array {
			$tags[] = '<link rel="alternate" href="https://example.org/own/" hreflang="x-default" />';
			return $tags;
		};
		add_filter( 'msls_output_get_alternate_links_arr', $own );
		$found = $this->x_default( $this->alternates( self::$main ) );
		remove_filter( 'msls_output_get_alternate_links_arr', $own );

		$this->assertSame( array( 'https://example.org/own/' ), $found );
	}

	public function test_addresses_of_one_page_are_not_used_for_the_next(): void {
		$this->group_with_main( array( self::$main, self::$fr, self::$ar ), self::$ar );
		$this->assertSame( array( $this->url( self::$ar ) ), $this->x_default( $this->alternates( self::$main ) ) );

		// Another page, without an Arabic translation: nothing of the first page is left.
		$this->posts = $this->translations( array( self::$main, self::$fr ) );
		$this->assertSame( array( $this->url( self::$main ) ), $this->x_default( $this->alternates( self::$main ) ) );
	}

	/**
	 * The hreflang codes of alternate links, sorted.
	 *
	 * @param list<array{hreflang: string, href: string}> $links Alternate links.
	 * @return list<string>
	 */
	private function sorted_codes( array $links ): array {
		$codes = array_column( $links, 'hreflang' );
		sort( $codes );
		return $codes;
	}
}
