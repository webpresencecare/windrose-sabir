<?php
/**
 * Translate from the person's own AI app: the abilities are there only while Copy and Translate are on and the site has
 * another language, follow Copy's rights, and make a draft only from complete translations that kept their HTML.
 *
 * @package Windrose\Sabir
 */

use Windrose\Sabir\Links;
use Windrose\Sabir\Modules;
use Windrose\Sabir\Translate\Abilities;

/**
 * @covers \Windrose\Sabir\Translate\Abilities
 * @covers \Windrose\Sabir\Translate\Translator
 */
class AbilitiesTest extends Sabir_TestCase {

	private const ALL = array( Abilities::FIND, Abilities::READ, Abilities::CREATE );

	public function set_up(): void {
		parent::set_up();
		add_filter( 'windrose_sabir_copy_network_media', '__return_false' );
		$this->group( 'Windrose', array( self::$main, self::$fr, self::$ar ) );
		$this->super_admin();
		Modules::save( array( 'translate' => true ) );
	}

	public function tear_down(): void {
		$this->forget();
		parent::tear_down();
	}

	/** Unregisters the abilities. */
	private function forget(): void {
		foreach ( self::ALL as $name ) {
			if ( wp_has_ability( $name ) ) {
				wp_unregister_ability( $name );
			}
		}
		if ( wp_has_ability_category( Abilities::CATEGORY ) ) {
			wp_unregister_ability_category( Abilities::CATEGORY );
		}
	}

	/** Registers them again, as a new request does. Only this plugin's own: core's are there already. */
	private function register(): void {
		wp_get_abilities();
		$this->forget();
		foreach ( array(
			'wp_abilities_api_categories_init' => 'register_category',
			'wp_abilities_api_init'            => 'register',
		) as $hook => $method ) {
			remove_all_actions( $hook );
			add_action( $hook, array( Abilities::class, $method ) );
			do_action( $hook );
		}
	}

	/**
	 * Runs an ability.
	 *
	 * @param string               $name  Name.
	 * @param array<string, mixed> $input Input.
	 * @return mixed
	 */
	private function ability( string $name, array $input ) {
		return wp_get_ability( $name )->execute( $input );
	}

	/**
	 * Translations as an app sends them.
	 *
	 * @param list<array{id: string, text: string}> $texts Texts.
	 * @return list<array{id: string, translation: string}>
	 */
	private function translated( array $texts ): array {
		return array_map(
			static fn( array $text ): array => array(
				'id'          => $text['id'],
				'translation' => 'XX ' . $text['text'],
			),
			$texts
		);
	}

	public function test_registered_only_while_there_is_something_to_translate_to(): void {
		$this->register();
		foreach ( self::ALL as $name ) {
			$this->assertTrue( wp_has_ability( $name ), $name );
			$this->assertTrue( wp_get_ability( $name )->get_meta_item( 'public' ), 'MCP plugins may offer it.' );
		}
		$this->assertSame( array( 'fr_FR', 'ar' ), wp_get_ability( Abilities::READ )->get_input_schema()['properties']['language']['enum'] );
		$this->assertFalse( wp_get_ability( Abilities::CREATE )->get_meta_item( 'annotations' )['readonly'] );

		foreach ( array( 'translate', 'copy' ) as $module ) {
			Modules::save( array( $module => false ) );
			$this->register();
			$this->assertFalse( wp_has_ability( Abilities::FIND ), $module . ' off' );
			Modules::save( array( $module => true ) );
		}
		update_site_option( 'windrose_sabir_groups', array() );
		delete_metadata( 'blog', 0, 'windrose_sabir_group', '', true );
		$this->register();
		$this->assertFalse( wp_has_ability( Abilities::FIND ), 'No language group.' );
	}

	public function test_find_read_and_create(): void {
		$this->register();
		$post  = self::factory()->post->create(
			array(
				'post_title'   => 'Spring fields',
				'post_content' => "<!-- wp:paragraph -->\n<p>See <a href=\"https://example.org/\">more</a>.</p>\n<!-- /wp:paragraph -->",
				'post_excerpt' => 'About fields',
			)
		);
		$other = self::factory()->post->create( array( 'post_title' => 'Winter' ) );

		$found = $this->ability( Abilities::FIND, array( 'search' => 'Spring' ) );
		$this->assertSame( array( $post ), array_column( $found['posts'], 'post' ) );
		$this->assertSame(
			array(
				'fr_FR' => 'none',
				'ar'    => 'none',
			),
			$found['posts'][0]['translations']
		);
		$this->assertSame( 'Français', $found['languages']['fr_FR'] );
		$this->assertFalse( $found['more'] );

		$about = array(
			'post'     => $post,
			'language' => 'fr_FR',
		);
		$read  = $this->ability( Abilities::READ, $about );
		$this->assertSame( array( 'Spring fields', 'About fields', 'See <a href="https://example.org/">more</a>.' ), array_column( $read['texts'], 'text' ) );
		$this->assertSame( 0, $read['next'] );
		$this->assertStringContainsString( 'fr_FR', $read['to'] );
		$this->assertStringContainsString( 'HTML', $read['rules'] );

		$made = $this->ability( Abilities::CREATE, $about + array( 'translations' => $this->translated( $read['texts'] ) ) );
		$this->assertIsArray( $made, is_wp_error( $made ) ? $made->get_error_message() : '' );
		$this->assertSame( $made['post'], Links::read( self::$main, Links::POST, $post )['fr_FR'] );
		switch_to_blog( self::$fr );
		$draft = get_post( $made['post'] );
		$this->assertSame( array( 'draft', 'XX Spring fields' ), array( $draft->post_status, $draft->post_title ) );
		$this->assertStringContainsString( '<p>XX See <a href="https://example.org/">more</a>.</p>', $draft->post_content );
		restore_current_blog();

		$ids = static fn( array $answer ): array => array_column( $answer['posts'], 'post' );
		$this->assertSame( array( $other ), $ids( $this->ability( Abilities::FIND, array( 'missing_in' => 'fr_FR' ) ) ) );
		$this->assertContains( $post, $ids( $this->ability( Abilities::FIND, array( 'missing_in' => 'ar' ) ) ) );
		$this->assertCount( 2, $this->ability( Abilities::FIND, array() )['posts'] );
		switch_to_blog( self::$fr );
		wp_trash_post( $made['post'] );
		restore_current_blog();
		$this->assertContains( $post, $ids( $this->ability( Abilities::FIND, array( 'missing_in' => 'fr_FR' ) ) ), 'Its translation is in the trash.' );
		switch_to_blog( self::$fr );
		wp_untrash_post( $made['post'] );
		restore_current_blog();
		$this->assertWPError( $this->ability( Abilities::READ, $about ), 'Translated already.' );
	}

	public function test_wrong_translations_make_nothing_and_name_the_texts(): void {
		$this->register();
		$post  = self::factory()->post->create(
			array(
				'post_title'   => 'Fields',
				'post_content' => "<!-- wp:paragraph -->\n<p>See <a href=\"https://example.org/\">more</a>.</p>\n<!-- /wp:paragraph -->",
				'post_excerpt' => '',
			)
		);
		$about = array(
			'post'     => $post,
			'language' => 'fr_FR',
		);
		$texts = $this->ability( Abilities::READ, $about )['texts'];
		$this->assertCount( 2, $texts );
		$given = $this->translated( $texts );

		$missing = $this->ability( Abilities::CREATE, $about + array( 'translations' => array( $given[0] ) ) );
		$this->assertWPError( $missing );
		$this->assertSame( 'windrose_sabir_translate_missing', $missing->get_error_code() );
		$this->assertStringContainsString( $texts[1]['id'], $missing->get_error_message() );

		$given[1]['translation'] = 'Voir <a href="https://evil.example/">plus</a>.<script>x()</script>';
		$changed                 = $this->ability( Abilities::CREATE, $about + array( 'translations' => $given ) );
		$this->assertWPError( $changed );
		$this->assertSame( 'windrose_sabir_translate_markup', $changed->get_error_code() );
		$this->assertStringContainsString( $texts[1]['id'], $changed->get_error_message() );
		$this->assertArrayNotHasKey( 'fr_FR', Links::read( self::$main, Links::POST, $post ) );
		$this->assertWPError( $this->ability( Abilities::READ, array( 'language' => 'de_DE' ) + $about ), 'A language the network does not have.' );
	}

	public function test_rights_on_both_sites(): void {
		$this->register();
		$admin = get_current_user_id();
		$draft = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_title'  => 'Secret',
				'post_author' => $admin,
			)
		);
		$post  = self::factory()->post->create( array( 'post_author' => $admin ) );
		$about = static fn( int $id ): array => array(
			'post'     => $id,
			'language' => 'fr_FR',
		);

		$this->user_with( array( self::$main => 'author' ) );
		$this->assertWPError( $this->ability( Abilities::READ, $about( $draft ) ) );
		$this->assertNotContains( $draft, array_column( $this->ability( Abilities::FIND, array() )['posts'], 'post' ) );
		$this->assertWPError( $this->ability( Abilities::READ, $about( $post ) ), 'No rights on the French site.' );

		wp_set_current_user( 0 );
		$this->assertWPError( $this->ability( Abilities::FIND, array() ) );
		$this->assertWPError( $this->ability( Abilities::READ, $about( $post ) ) );
		$this->assertWPError(
			$this->ability(
				Abilities::CREATE,
				$about( $post ) + array(
					'translations' => array(
						array(
							'id'          => 'x',
							'translation' => 'y',
						),
					),
				)
			)
		);
	}

	public function test_a_post_without_words_can_be_copied(): void {
		$this->register();
		$about = array(
			'post'     => self::factory()->post->create(
				array(
					'post_title'   => '2026',
					'post_content' => '',
					'post_excerpt' => '',
				)
			),
			'language' => 'fr_FR',
		);
		$this->assertSame( array(), $this->ability( Abilities::READ, $about )['texts'] );
		$this->assertIsArray( $this->ability( Abilities::CREATE, $about + array( 'translations' => array() ) ) );
	}

	public function test_long_posts_are_read_in_parts(): void {
		$this->register();
		$content = '';
		for ( $i = 0; $i < 12; $i++ ) {
			$content .= "<!-- wp:paragraph -->\n<p>" . $i . ' ' . trim( str_repeat( 'words ', 600 ) ) . "</p>\n<!-- /wp:paragraph -->\n\n";
		}
		$about = array(
			'post'     => self::factory()->post->create( array( 'post_content' => $content ) ),
			'language' => 'fr_FR',
		);
		$first = $this->ability( Abilities::READ, $about );
		$this->assertGreaterThan( 0, $first['next'] );
		$second = $this->ability( Abilities::READ, $about + array( 'offset' => $first['next'] ) );
		$this->assertSame( 0, $second['next'] );
		$made = $this->ability( Abilities::CREATE, $about + array( 'translations' => $this->translated( array_merge( $first['texts'], $second['texts'] ) ) ) );
		$this->assertIsArray( $made, is_wp_error( $made ) ? $made->get_error_message() : '' );
	}
}
