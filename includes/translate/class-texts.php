<?php
/**
 * The texts of a post's content: map() goes through its blocks and lets a callback change each text, leaving the rest
 * as it is. The same walk collects the texts (the callback returns them unchanged) and puts the translations in.
 *
 * | Block                                   | Texts                                                      |
 * |-----------------------------------------|------------------------------------------------------------|
 * | Paragraph, Heading, Verse, Preformatted | The text                                                   |
 * | List item (and lists of older versions) | The item                                                   |
 * | Quote, Pullquote                        | The quote (paragraphs) and the citation                    |
 * | Button                                  | The label                                                  |
 * | Table                                   | Each cell and the caption                                  |
 * | Image, Gallery, Media & Text, Cover     | Alternative text and caption                               |
 * | Video, Audio, Embed                     | Caption                                                    |
 * | File                                    | The download button (the file's name stays)                |
 * | Details, Accordion heading              | The summary, the title                                     |
 * | Classic content                         | Each part between blank lines                              |
 *
 * Every other block stays as it is, for example Custom HTML, Code, Shortcode and the blocks of other plugins (their
 * inner blocks are read). Cover also keeps its alternative text in the block's attributes: both change together,
 * otherwise the editor would call the block invalid.
 *
 * @package Windrose\Sabir
 */

declare( strict_types=1 );

namespace Windrose\Sabir\Translate;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Texts in blocks.
 */
final class Texts {

	/** Elements whose inside is a text, by block. */
	private const ELEMENTS = array(
		'core/paragraph'         => array( 'P' ),
		'core/heading'           => array( 'H1', 'H2', 'H3', 'H4', 'H5', 'H6' ),
		'core/verse'             => array( 'PRE' ),
		'core/preformatted'      => array( 'PRE' ),
		'core/list'              => array( 'LI' ),
		'core/list-item'         => array( 'LI' ),
		'core/quote'             => array( 'P', 'CITE' ),
		'core/pullquote'         => array( 'P', 'CITE' ),
		'core/button'            => array( 'A', 'BUTTON' ),
		'core/table'             => array( 'TD', 'TH', 'FIGCAPTION' ),
		'core/image'             => array( 'FIGCAPTION' ),
		'core/gallery'           => array( 'FIGCAPTION' ),
		'core/video'             => array( 'FIGCAPTION' ),
		'core/audio'             => array( 'FIGCAPTION' ),
		'core/embed'             => array( 'FIGCAPTION' ),
		'core/file'              => array( 'A' ),
		'core/details'           => array( 'SUMMARY' ),
		'core/accordion-heading' => array( 'SPAN' ),
	);

	/** Blocks whose pictures have an alternative text. */
	private const PICTURES = array( 'core/image', 'core/gallery', 'core/media-text', 'core/cover' );

	/**
	 * The content with each of its texts changed.
	 *
	 * @param string                   $content Post content.
	 * @param callable(string): string $change  Gets a text (HTML inside an element, or an alternative text), returns the new one.
	 * @return string
	 */
	public static function map( string $content, callable $change ): string {
		$blocks = parse_blocks( $content );
		foreach ( $blocks as $index => $block ) {
			$blocks[ $index ] = self::block( $block, $change );
		}
		/**
		 * Parsed blocks, changed (same shape as parse_blocks() gives).
		 *
		 * @var array<array{blockName: string|null, attrs: array<mixed>, innerBlocks: array<array<mixed>>, innerHTML: string, innerContent: array<mixed>}> $blocks
		 */
		return serialize_blocks( $blocks );
	}

	/**
	 * One block and its inner blocks.
	 *
	 * @param array<string, mixed>     $block  Parsed block.
	 * @param callable(string): string $change Changes a text.
	 * @return array<string, mixed>
	 */
	private static function block( array $block, callable $change ): array {
		$name  = is_string( $block['blockName'] ?? null ) ? $block['blockName'] : '';
		$parts = is_array( $block['innerContent'] ?? null ) ? $block['innerContent'] : array();
		if ( is_array( $block['attrs'] ?? null ) && 'core/cover' === $name && is_string( $block['attrs']['alt'] ?? null ) && '' !== trim( $block['attrs']['alt'] ) ) {
			$block['attrs']['alt'] = $change( $block['attrs']['alt'] );
		}
		// serialize_blocks() writes innerContent only: pieces of HTML, with null where an inner block stands.
		foreach ( $parts as $index => $part ) {
			if ( is_string( $part ) && '' !== trim( $part ) ) {
				$parts[ $index ] = '' === $name || 'core/freeform' === $name ? self::classic( $part, $change ) : self::html( $name, $part, $change );
			}
		}
		$block['innerContent'] = $parts;
		$inner                 = array();
		foreach ( is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : array() as $index => $child ) {
			$inner[ $index ] = self::block( $child, $change );
		}
		$block['innerBlocks'] = $inner;
		return $block;
	}

	/**
	 * The texts in a block's own HTML.
	 *
	 * @param string                   $name   Block name.
	 * @param string                   $html   HTML.
	 * @param callable(string): string $change Changes a text.
	 * @return string
	 */
	private static function html( string $name, string $html, callable $change ): string {
		$elements = self::ELEMENTS[ $name ] ?? array();
		$pictures = in_array( $name, self::PICTURES, true );
		if ( array() === $elements && ! $pictures ) {
			return $html;
		}
		$tags = new Html( $html );
		while ( $tags->next_tag() ) {
			if ( in_array( $tags->get_tag(), $elements, true ) ) {
				if ( self::is_text( $name, $tags ) ) {
					$tags->change_inner( $change );
				}
				continue;
			}
			// A fixed or repeated Cover background is a DIV: its alternative text is an aria-label.
			$attribute = 'IMG' === $tags->get_tag() ? 'alt' : ( 'core/cover' === $name && $tags->has_class( 'wp-block-cover__image-background' ) ? 'aria-label' : '' );
			$value     = $pictures && '' !== $attribute ? $tags->get_attribute( $attribute ) : null;
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$new = $change( $value );
				if ( $new !== $value ) {
					$tags->set_attribute( $attribute, $new );
				}
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Whether an element of the table above is the text it stands for, where the tag name does not say enough.
	 *
	 * @param string $name Block name.
	 * @param Html   $tags Processor on the element.
	 * @return bool
	 */
	private static function is_text( string $name, Html $tags ): bool {
		return match ( $name ) {
			'core/file'              => null !== $tags->get_attribute( 'download' ),
			'core/accordion-heading' => true === $tags->has_class( 'wp-block-accordion-heading__toggle-title' ),
			default                  => true,
		};
	}

	/**
	 * Classic content: each part between blank lines (WordPress makes the paragraphs from them), and a part too long for
	 * one request cut after its paragraphs.
	 *
	 * @param string                   $html   HTML.
	 * @param callable(string): string $change Changes a text.
	 * @return string
	 */
	private static function classic( string $html, callable $change ): string {
		$result = '';
		foreach ( self::pieces( $html, str_contains( $html, "\r\n" ) ? "\r\n\r\n" : "\n\n" ) as $part ) {
			foreach ( strlen( $part ) > Translator::MAX_CHARACTERS ? self::pieces( $part, '</p>' ) : array( $part ) as $piece ) {
				$text    = trim( $piece );
				$result .= '' === $text ? $piece : substr( $piece, 0, strlen( $piece ) - strlen( ltrim( $piece ) ) ) . $change( $text ) . substr( $piece, strlen( rtrim( $piece ) ) );
			}
		}
		return $result;
	}

	/**
	 * HTML cut after each mark, but never inside a tag, a comment or a script: such a piece goes on to a later mark.
	 *
	 * @param string $html HTML.
	 * @param string $mark Where to cut.
	 * @phpstan-param non-empty-string $mark
	 * @return list<string> Pieces: joined, the same HTML.
	 */
	private static function pieces( string $html, string $mark ): array {
		$pieces = array();
		$piece  = '';
		$parts  = explode( $mark, $html );
		$last   = count( $parts ) - 1;
		foreach ( $parts as $index => $part ) {
			$part  .= $index < $last ? $mark : '';
			$going  = '' !== $piece;
			$piece .= $part;
			// A tag, comment or script that is still open can only end where a ">" is.
			if ( ( ! $going || str_contains( $part, '>' ) ) && Html::complete( $piece ) ) {
				$pieces[] = $piece;
				$piece    = '';
			}
		}
		if ( '' !== $piece ) {
			$pieces[] = $piece;
		}
		return $pieces;
	}
}
