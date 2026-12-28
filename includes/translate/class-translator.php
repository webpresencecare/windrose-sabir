<?php
/**
 * Translate: "Copy and translate". A copy (Copy\Copier) whose title, excerpt, texts in blocks, footnotes, and
 * alternative texts and captions are translated, in one of two ways:
 *
 * - by the service connected in WordPress (Service): this site sends the texts;
 * - by someone else, who gives the translations: the person's own browser (src/editor/browser.js) or their own AI app
 *   (Abilities). They first read the texts (Copier::texts()), each with an ID, and give a translation per ID.
 *
 * Off by default: nothing is offered unless the Translate and Copy modules are on; nothing is sent to the service
 * unless someone chooses to copy and translate with it, after the screen has named it.
 *
 * The post's texts are translated **before** the draft is made, so a service that fails leaves nothing behind. The
 * alternative texts and captions of media items the copy adds to the other site follow once these exist; if that
 * fails, the draft stays and the report says so.
 *
 * Each text is sent once, in batches. A translation that does not keep the HTML of its source (Html::same_markup())
 * is not used: that text stays in the source language and is counted in $kept.
 *
 * @package Windrose\Sabir
 */

declare( strict_types=1 );

namespace Windrose\Sabir\Translate;

use Windrose\Sabir\Copy\Job;
use Windrose\Sabir\Modules;
use WP_Error;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Translates one copy.
 */
final class Translator {

	/** Texts in one request. */
	private const MAX_TEXTS = 20;

	/** Characters in one request (a longer text goes alone): the answer stays well inside a model's limit and the time allowed. */
	public const MAX_CHARACTERS = 4000;

	/**
	 * Source text => translation.
	 *
	 * @var array<string, string>
	 */
	private array $done = array();

	/**
	 * Texts whose translation was not used, as keys.
	 *
	 * @var array<string, true>
	 */
	private array $kept = array();

	/**
	 * Translator of one copy.
	 *
	 * @param string|array<string> $by     Service ID, or the translations by text ID.
	 * @phpstan-param string|array<string, string> $by
	 * @param string               $source Source language (WordPress locale).
	 * @param string               $target Target language (WordPress locale).
	 */
	private function __construct( private readonly string|array $by, private readonly string $source, private readonly string $target ) {}

	/**
	 * Whether "Copy and translate" is there at all: both modules are on.
	 *
	 * @return bool
	 */
	public static function on(): bool {
		return Modules::on( 'copy' ) && Modules::on( 'translate' );
	}

	/**
	 * The ID of a text: the same text always has the same one, and a text changed meanwhile another one. "&" and
	 * "&amp;", one space or several count as the same: saving a caption on another site can change these.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function id( string $text ): string {
		$text = html_entity_decode( trim( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return substr( hash( 'sha256', trim( preg_replace( '/\s+/u', ' ', $text ) ?? $text ) ), 0, 12 );
	}

	/**
	 * The service "Copy and translate" can use on the current site, or null when there is none.
	 *
	 * @param bool $fresh Ask core again instead of using the kept answer.
	 * @return array{id: string, name: string}|null
	 */
	public static function service( bool $fresh = false ): ?array {
		return self::on() ? Service::current( $fresh ) : null;
	}

	/**
	 * Starts a translation with the service the person was shown (when the site uses another one by now, nothing is
	 * sent), or with translations made elsewhere.
	 *
	 * @param string|array<string> $by     Service ID, or the translations by text ID.
	 * @phpstan-param string|array<string, string> $by
	 * @param string               $source Source language.
	 * @param string               $target Target language.
	 * @return self|WP_Error
	 */
	public static function start( string|array $by, string $source, string $target ): self|WP_Error {
		if ( ! self::on() ) {
			return new WP_Error( 'windrose_sabir_translate_off', __( 'Translate is switched off on this network.', 'windrose-sabir' ), array( 'status' => 403 ) );
		}
		if ( is_string( $by ) && ( self::service( true )['id'] ?? '' ) !== $by ) {
			return new WP_Error( 'windrose_sabir_translate_service', __( 'The translation service shown is no longer the one connected on this site. Nothing was sent: reload the page and try again.', 'windrose-sabir' ), array( 'status' => 409 ) );
		}
		return new self( $by, $source, $target );
	}

	/**
	 * The texts to translate in a post of the current site, each once.
	 *
	 * @param WP_Post       $post  Post.
	 * @param array<string> $media Alternative texts and captions of its media items.
	 * @return list<array{id: string, text: string}>
	 */
	public static function texts( WP_Post $post, array $media ): array {
		$list = array();
		foreach ( self::to_translate( array_merge( self::collect( $post ), $media ) ) as $text ) {
			$id            = self::id( $text );
			$list[ $id ] ??= array(
				'id'   => $id,
				'text' => $text,
			);
		}
		return array_values( $list );
	}

	/**
	 * What is wrong with translations made elsewhere, so that whoever made them can correct them first.
	 *
	 * @param array<array<string>>  $texts        Texts, as texts() gave them.
	 * @phpstan-param list<array{id: string, text: string}> $texts
	 * @param array<string, string> $translations Translations by text ID.
	 * @return true|WP_Error
	 */
	public static function verify( array $texts, array $translations ): bool|WP_Error {
		$missing = array();
		$changed = array();
		foreach ( $texts as $text ) {
			$translation = trim( $translations[ $text['id'] ] ?? '' );
			if ( '' === $translation ) {
				$missing[] = $text['id'];
			} elseif ( ! Html::same_markup( $text['text'], $translation ) ) {
				$changed[] = $text['id'];
			}
		}
		if ( array() !== $missing ) {
			/* translators: %s: list of text IDs. */
			return new WP_Error( 'windrose_sabir_translate_missing', sprintf( __( 'No draft was made. These texts have no translation (the post may have changed since its texts were read): %s', 'windrose-sabir' ), implode( ', ', $missing ) ), array( 'status' => 409 ) );
		}
		if ( array() !== $changed ) {
			/* translators: %s: list of text IDs. */
			return new WP_Error( 'windrose_sabir_translate_markup', sprintf( __( 'No draft was made. The translations of these texts do not have the same HTML tags, attributes and shortcodes as the text: %s', 'windrose-sabir' ), implode( ', ', $changed ) ), array( 'status' => 400 ) );
		}
		return true;
	}

	/**
	 * Every text of a post, in order.
	 *
	 * @param WP_Post $post Post.
	 * @return list<string>
	 */
	private static function collect( WP_Post $post ): array {
		$texts   = array( $post->post_title, $post->post_excerpt );
		$collect = static function ( string $text ) use ( &$texts ): string {
			$texts[] = $text;
			return $text;
		};
		Texts::map( $post->post_content, $collect );
		self::map_footnotes( self::footnotes( $post ), $collect );
		return $texts;
	}

	/**
	 * The footnotes of a post, as core keeps them.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function footnotes( WP_Post $post ): string {
		$footnotes = get_post_meta( $post->ID, 'footnotes', true );
		return is_string( $footnotes ) ? $footnotes : '';
	}

	/**
	 * The texts that have something to translate, trimmed, each once.
	 *
	 * @param array<string> $texts Texts.
	 * @return list<string>
	 */
	private static function to_translate( array $texts ): array {
		return array_values( array_filter( array_unique( array_map( 'trim', $texts ) ), static fn( string $text ): bool => '' !== $text && Html::translatable( $text ) ) );
	}

	/**
	 * The translated fields of a post of the current site.
	 *
	 * @param WP_Post $post Post.
	 * @return array{post_title: string, post_content: string, post_excerpt: string, footnotes: string}|WP_Error
	 */
	public function post( WP_Post $post ): array|WP_Error {
		$asked = $this->translate( self::collect( $post ) );
		if ( $asked instanceof WP_Error ) {
			return $asked;
		}
		return array(
			'post_title'   => $this->get( $post->post_title ),
			'post_content' => Texts::map( $post->post_content, array( $this, 'get' ) ),
			'post_excerpt' => $this->get( $post->post_excerpt ),
			'footnotes'    => self::map_footnotes( self::footnotes( $post ), array( $this, 'get' ) ),
		);
	}

	/**
	 * Translates the alternative text and caption of the media items a copy added to the target site. Items that
	 * were there before keep theirs.
	 *
	 * @param Job $job The copy, its media made.
	 * @return true|WP_Error
	 */
	public function media( Job $job ): bool|WP_Error {
		$items = $job->on_target(
			static function () use ( $job ): array {
				$items = array();
				foreach ( $job->media->added as $id ) {
					$items[ $id ] = array(
						'alt'     => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
						'caption' => (string) get_post_field( 'post_excerpt', $id, 'raw' ),
					);
				}
				return $items;
			}
		);
		$asked = $this->translate( array_merge( array_column( $items, 'alt' ), array_column( $items, 'caption' ) ) );
		// What has a translation gets it, also when others have none.
		$job->on_target(
			function () use ( $items ): void {
				foreach ( $items as $id => $item ) {
					$alt     = $this->get( $item['alt'] );
					$caption = $this->get( $item['caption'] );
					if ( $alt !== $item['alt'] ) {
						update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( wp_strip_all_tags( $alt, true ) ) );
					}
					if ( $caption !== $item['caption'] ) {
						wp_update_post(
							wp_slash(
								array(
									'ID'           => $id,
									'post_excerpt' => $caption,
								)
							)
						);
					}
				}
			}
		);
		if ( $asked instanceof WP_Error && is_array( $this->by ) ) {
			return new WP_Error( 'windrose_sabir_translate_missing', __( 'Translate the rest by hand in the media library.', 'windrose-sabir' ) );
		}
		return $asked;
	}

	/**
	 * A text's translation, or the text itself when it has none.
	 *
	 * @param string $text Text, with or without spaces around it.
	 * @return string
	 */
	public function get( string $text ): string {
		return $this->done[ trim( $text ) ] ?? $text;
	}

	/**
	 * How many texts stayed in the source language because their translation changed the HTML.
	 *
	 * @return int
	 */
	public function kept(): int {
		return count( $this->kept );
	}

	/**
	 * Finds the translation of the texts that have none yet: the given one, or the service's.
	 *
	 * @param array<string> $texts Texts.
	 * @return true|WP_Error
	 */
	private function translate( array $texts ): bool|WP_Error {
		$texts = array_filter( self::to_translate( $texts ), fn( string $text ): bool => ! isset( $this->done[ $text ] ) && ! isset( $this->kept[ $text ] ) );
		if ( is_array( $this->by ) ) {
			$missing = false;
			foreach ( $texts as $text ) {
				$given = trim( $this->by[ self::id( $text ) ] ?? '' );
				if ( '' === $given ) {
					$missing = true;
				} else {
					$this->take( $text, $given );
				}
			}
			return $missing ? new WP_Error( 'windrose_sabir_translate_missing', __( 'Some texts have no translation: the post was changed while it was translated. Try again.', 'windrose-sabir' ), array( 'status' => 409 ) ) : true;
		}
		$batches    = array( array() );
		$characters = 0;
		foreach ( $texts as $text ) {
			$length = mb_strlen( $text );
			$last   = count( $batches ) - 1;
			if ( array() !== $batches[ $last ] && ( count( $batches[ $last ] ) >= self::MAX_TEXTS || $characters + $length > self::MAX_CHARACTERS ) ) {
				$batches[ ++$last ] = array();
				$characters         = 0;
			}
			$batches[ $last ][] = $text;
			$characters        += $length;
		}
		foreach ( array_filter( $batches ) as $batch ) {
			$answer = Service::ask( $this->by, $batch, $this->source, $this->target );
			if ( $answer instanceof WP_Error ) {
				return $answer;
			}
			foreach ( $batch as $index => $text ) {
				$this->take( $text, $answer[ $index ] );
			}
		}
		return true;
	}

	/**
	 * Uses a translation, if it kept the HTML of its text.
	 *
	 * @param string $text        Text.
	 * @param string $translation Its translation.
	 * @return void
	 */
	private function take( string $text, string $translation ): void {
		if ( Html::same_markup( $text, $translation ) ) {
			$this->done[ $text ] = $translation;
		} else {
			$this->kept[ $text ] = true;
		}
	}

	/**
	 * The texts of core's footnotes (post meta: a JSON list of `id` and `content`).
	 *
	 * @param string                   $json   Meta value.
	 * @param callable(string): string $change Changes a text.
	 * @return string The meta value, unchanged when it is not such a list.
	 */
	private static function map_footnotes( string $json, callable $change ): string {
		$notes = json_decode( $json, true );
		if ( ! is_array( $notes ) ) {
			return $json;
		}
		foreach ( $notes as $index => $note ) {
			if ( is_array( $note ) && is_string( $note['content'] ?? null ) ) {
				$notes[ $index ]['content'] = $change( $note['content'] );
			}
		}
		return (string) wp_json_encode( $notes );
	}
}
