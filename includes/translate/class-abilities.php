<?php
/**
 * Translate from the person's own AI app (Claude, ChatGPT and others): three abilities of core's Abilities API. An MCP
 * plugin on the site makes them available to the app; Windrose Sabir knows none of these plugins by name and calls no
 * AI. The app translates, so it is the app's plan that pays.
 *
 * | Ability                                   | Does                                                             |
 * |-------------------------------------------|------------------------------------------------------------------|
 * | windrose-sabir/find-posts                 | Posts of this site with their translations, also "without a translation in …" |
 * | windrose-sabir/read-texts                 | The texts of a post to translate, each with an ID, and how to    |
 * | windrose-sabir/create-translated-draft    | The linked draft on the other site, from a translation per ID    |
 *
 * They are registered only while the Copy and Translate modules are on and the site is in a language group. Rights are
 * those of Copy, checked on both sites for the person the app is connected as. A draft is made only when every text has
 * a translation that kept its HTML: otherwise the answer names the texts to correct, and nothing is made.
 *
 * @package Windrose\Sabir
 */

declare( strict_types=1 );

namespace Windrose\Sabir\Translate;

use Windrose\Sabir\Copy\Copier;
use Windrose\Sabir\Copy\Job;
use Windrose\Sabir\Groups;
use Windrose\Sabir\Links;
use Windrose\Sabir\Site_Settings;
use WP_Error;
use WP_Post;
use WP_Query;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The abilities.
 */
final class Abilities {

	public const CATEGORY = 'windrose-sabir';
	public const FIND     = 'windrose-sabir/find-posts';
	public const READ     = 'windrose-sabir/read-texts';
	public const CREATE   = 'windrose-sabir/create-translated-draft';

	/** Posts per page of find-posts. */
	private const PER_PAGE = 20;

	/** Characters of texts in one answer of read-texts: AI apps cut long answers off. */
	private const MAX_CHARACTERS = 30000;

	/**
	 * Hooks the registration.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the category.
	 *
	 * @return void
	 */
	public static function register_category(): void {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Windrose Sabir', 'windrose-sabir' ),
				'description' => __( 'Translate posts to the other languages of the network.', 'windrose-sabir' ),
			)
		);
	}

	/**
	 * Registers the abilities, when there is another language to translate to.
	 *
	 * @return void
	 */
	public static function register(): void {
		$languages = Translator::on() ? array_keys( self::languages() ) : array();
		if ( array() === $languages ) {
			return;
		}
		$post     = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'Post ID on this site.', 'windrose-sabir' ),
		);
		$language = array(
			'type'        => 'string',
			'enum'        => $languages,
			'description' => __( 'Language to translate to (WordPress locale).', 'windrose-sabir' ),
		);
		$images   = array(
			'type'        => 'string',
			'enum'        => array( 'network', 'copy' ),
			'default'     => 'network',
			'description' => __( 'Images: “network” uses network items where possible, “copy” copies the files. The same value for reading the texts and for creating the draft.', 'windrose-sabir' ),
		);

		wp_register_ability(
			self::FIND,
			array(
				'label'                 => __( 'Find posts and their translations', 'windrose-sabir' ),
				'description'           => __( 'Lists posts and pages of this site, newest first, with the languages they are translated to. Search by words in the title or content, or list the posts without a translation in one language: after creating drafts, read page 1 of that list again, since it has moved up.', 'windrose-sabir' ),
				'category'              => self::CATEGORY,
				'required_capabilities' => array( 'edit_posts' ),
				'execute_callback'      => array( __CLASS__, 'find' ),
				'input_schema'          => array(
					'type'                 => 'object',
					'default'              => array(),
					'properties'           => array(
						'search'     => array(
							'type'        => 'string',
							'description' => __( 'Words to look for.', 'windrose-sabir' ),
						),
						'missing_in' => array( 'description' => __( 'Only posts without a translation in this language (WordPress locale).', 'windrose-sabir' ) ) + $language,
						'page'       => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'         => array(
					'type'       => 'object',
					'properties' => array(
						'languages' => array(
							'type'        => 'object',
							'description' => __( 'The languages this site can be translated to: locale and name.', 'windrose-sabir' ),
						),
						'posts'     => array(
							'type'  => 'array',
							'items' => array( 'type' => 'object' ),
						),
						'more'      => array( 'type' => 'boolean' ),
					),
				),
				'meta'                  => self::meta( true ),
			)
		);

		wp_register_ability(
			self::READ,
			array(
				'label'               => __( 'Read the texts of a post to translate', 'windrose-sabir' ),
				'description'         => __( 'Gives every text of a post that needs a translation, each with an ID, and the rules for translating them. Translate them yourself, then create the draft with a translation for every ID. When “next” is not 0, read again with that offset: all texts are needed before the draft can be created.', 'windrose-sabir' ),
				'category'            => self::CATEGORY,
				'permission_callback' => array( __CLASS__, 'can_read' ),
				'execute_callback'    => array( __CLASS__, 'read' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post'     => $post,
						'language' => $language,
						'images'   => $images,
						'offset'   => array(
							'type'    => 'integer',
							'minimum' => 0,
							'default' => 0,
						),
					),
					'required'             => array( 'post', 'language' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'from'  => array( 'type' => 'string' ),
						'to'    => array( 'type' => 'string' ),
						'rules' => array( 'type' => 'string' ),
						'texts' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'id'   => array( 'type' => 'string' ),
									'text' => array( 'type' => 'string' ),
								),
							),
						),
						'next'  => array( 'type' => 'integer' ),
					),
				),
				'meta'                => self::meta( true ),
			)
		);

		wp_register_ability(
			self::CREATE,
			array(
				'label'               => __( 'Create a translated draft', 'windrose-sabir' ),
				'description'         => __( 'Copies a post to the site of another language as a draft with your translations, linked as its translation, with its blocks, images and categories. Read the texts first. Nothing is published: a person reviews the draft. When a translation is missing or changed the HTML, no draft is made and the answer names the IDs to correct.', 'windrose-sabir' ),
				'category'            => self::CATEGORY,
				'permission_callback' => array( __CLASS__, 'can_read' ),
				'execute_callback'    => array( __CLASS__, 'create' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post'         => $post,
						'language'     => $language,
						'images'       => $images,
						'translations' => array(
							'type'        => 'array',
							'description' => __( 'A translation for every text.', 'windrose-sabir' ),
							'items'       => array(
								'type'                 => 'object',
								'properties'           => array(
									'id'          => array( 'type' => 'string' ),
									'translation' => array( 'type' => 'string' ),
								),
								'required'             => array( 'id', 'translation' ),
								'additionalProperties' => false,
							),
						),
					),
					'required'             => array( 'post', 'language', 'translations' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post'  => array( 'type' => 'integer' ),
						'site'  => array( 'type' => 'string' ),
						'title' => array( 'type' => 'string' ),
						'edit'  => array( 'type' => 'string' ),
						'notes' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
				),
				'meta'                => self::meta( false ),
			)
		);
	}

	/**
	 * What clients are told about an ability.
	 *
	 * @param bool $reads It only reads.
	 * @return array<string, mixed>
	 */
	private static function meta( bool $reads ): array {
		return array(
			'public'      => true,
			'annotations' => array(
				'readonly'    => $reads,
				'destructive' => false,
				'idempotent'  => $reads,
			),
		);
	}

	/**
	 * The other languages of this site's group.
	 *
	 * @return array<string, array{site: int, name: string}> By locale.
	 */
	private static function languages(): array {
		$languages = array();
		foreach ( Copier::targets( null ) as $target ) {
			$languages[ $target['locale'] ] = array(
				'site' => $target['id'],
				'name' => $target['language'],
			);
		}
		return $languages;
	}

	/**
	 * Whether the person may read the post. The rights on the other site are asked by Copier::check(), which says what
	 * is missing.
	 *
	 * @param mixed $input Input.
	 * @return bool
	 */
	public static function can_read( $input ): bool {
		$post = get_post( is_array( $input ) && is_int( $input['post'] ?? null ) ? $input['post'] : 0 );
		return $post instanceof WP_Post && current_user_can( 'read_post', $post->ID );
	}

	/**
	 * Runs find-posts.
	 *
	 * @param mixed $input Input, validated by core.
	 * @return array<string, mixed>
	 */
	public static function find( $input ): array {
		$input     = is_array( $input ) ? $input : array();
		$missing   = is_string( $input['missing_in'] ?? null ) ? $input['missing_in'] : '';
		$languages = self::languages();
		$args      = array(
			'post_type'           => Site_Settings::copy_post_types(),
			'post_status'         => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'posts_per_page'      => self::PER_PAGE,
			'paged'               => is_int( $input['page'] ?? null ) ? $input['page'] : 1,
			'ignore_sticky_posts' => true,
			'orderby'             => array(
				'date' => 'DESC',
				'ID'   => 'DESC',
			),
		);
		if ( is_string( $input['search'] ?? null ) && '' !== trim( $input['search'] ) ) {
			$args['s'] = trim( $input['search'] );
		}
		if ( '' !== $missing ) {
			$linked = array();
			foreach ( Links::links_of( get_current_blog_id() ) as list( $kind, $id, $links ) ) {
				if ( Links::POST === $kind && isset( $links[ $missing ] ) ) {
					$linked[ $id ] = $links[ $missing ];
				}
			}
			$args['post__not_in'] = array_keys( array_intersect( $linked, self::existing( $languages[ $missing ]['site'] ?? 0, $linked ) ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- The links are options, not something a query can ask for.
		}
		// No content type copied from this site: nothing to list (an empty list would mean every type).
		$query = array() === $args['post_type'] ? null : new WP_Query( $args );
		$posts = array();
		foreach ( $query->posts ?? array() as $post ) {
			if ( ! $post instanceof WP_Post || ! current_user_can( 'read_post', $post->ID ) ) {
				continue;
			}
			$translations = array();
			foreach ( $languages as $locale => $language ) {
				$translation             = Copier::translation( $post, $language['site'] );
				$translations[ $locale ] = null === $translation ? 'none' : ( '' === $translation['status'] ? 'exists' : $translation['status'] );
			}
			$posts[] = array(
				'post'         => $post->ID,
				'title'        => $post->post_title,
				'type'         => $post->post_type,
				'status'       => $post->post_status,
				'address'      => (string) get_permalink( $post ),
				'translations' => $translations,
			);
		}
		return array(
			'languages' => array_map( static fn( array $language ): string => $language['name'], $languages ),
			'posts'     => $posts,
			'more'      => null !== $query && $query->max_num_pages > $args['paged'],
		);
	}

	/**
	 * Which posts exist on a site, those in the trash left out: Copy makes a new draft for them.
	 *
	 * @param int        $site Site ID.
	 * @param array<int> $ids  Post IDs.
	 * @return array<int>
	 */
	private static function existing( int $site, array $ids ): array {
		if ( 0 === $site || array() === $ids ) {
			return array();
		}
		return Job::on_site(
			$site,
			static fn(): array => array_map(
				'intval',
				get_posts(
					array(
						'post_type'        => get_post_types(),
						'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
						'post__in'         => $ids,
						'posts_per_page'   => -1,
						'fields'           => 'ids',
						'suppress_filters' => false,
					)
				)
			)
		);
	}

	/**
	 * Runs read-texts.
	 *
	 * @param mixed $input Input, validated by core.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function read( $input ): array|WP_Error {
		list( $post, $site, $images, $locale ) = self::request( $input );
		$texts                                 = Copier::texts( $post, $site, $images );
		if ( $texts instanceof WP_Error ) {
			return $texts;
		}
		$offset     = is_array( $input ) && is_int( $input['offset'] ?? null ) ? $input['offset'] : 0;
		$page       = array();
		$characters = 0;
		foreach ( array_slice( $texts, $offset ) as $text ) {
			$characters += mb_strlen( $text['text'] );
			if ( array() !== $page && $characters > self::MAX_CHARACTERS ) {
				break;
			}
			$page[] = $text;
		}
		$next = $offset + count( $page );
		return array(
			'from'  => Service::language( Groups::locale( get_current_blog_id() ) ),
			'to'    => Service::language( $locale ),
			'rules' => Service::RULES,
			'texts' => $page,
			'next'  => $next < count( $texts ) ? $next : 0,
		);
	}

	/**
	 * Runs create-translated-draft.
	 *
	 * @param mixed $input Input, validated by core.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function create( $input ): array|WP_Error {
		list( $post, $site, $images ) = self::request( $input );
		$translations                 = array();
		foreach ( is_array( $input ) && is_array( $input['translations'] ?? null ) ? $input['translations'] : array() as $row ) {
			if ( is_array( $row ) && is_string( $row['id'] ?? null ) && is_string( $row['translation'] ?? null ) ) {
				$translations[ $row['id'] ] = $row['translation'];
			}
		}
		$texts = Copier::texts( $post, $site, $images );
		if ( $texts instanceof WP_Error ) {
			return $texts;
		}
		$right = Translator::verify( $texts, $translations );
		if ( $right instanceof WP_Error ) {
			return $right;
		}
		$result = Copier::copy( $post, $site, $images, $translations );
		if ( $result instanceof WP_Error ) {
			return $result;
		}
		return array(
			'post'  => $result['post'],
			'site'  => Groups::site_label( $site ),
			'title' => $result['title'],
			'edit'  => $result['edit'],
			'notes' => $result['notes'],
		);
	}

	/**
	 * What read-texts and create-translated-draft are about.
	 *
	 * @param mixed $input Input, validated by core.
	 * @return array{0: int, 1: int, 2: string, 3: string} Post, target site, images, locale.
	 */
	private static function request( $input ): array {
		$input  = is_array( $input ) ? $input : array();
		$locale = is_string( $input['language'] ?? null ) ? $input['language'] : '';
		$images = $input['images'] ?? 'network';
		return array(
			is_int( $input['post'] ?? null ) ? $input['post'] : 0,
			self::languages()[ $locale ]['site'] ?? 0,
			'copy' === $images ? 'copy' : 'network',
			$locale,
		);
	}
}
