<?php
/**
 * The HTML API's tag processor with what Translate needs: the text inside an element changed in place, and a
 * comparison that says whether a translation kept the HTML of its source.
 *
 * A translation comes from outside and is written with the rights of the person who copies, who may be allowed any
 * HTML. So it may hold the tags, attributes, comments and shortcodes of its source and nothing else: no new element,
 * attribute, address, script, shortcode or block comment, whatever the source text or the service says. Only the value of `alt` may differ.
 *
 * @package Windrose\Sabir
 */

declare( strict_types=1 );

namespace Windrose\Sabir\Translate;

use WP_HTML_Processor;
use WP_HTML_Tag_Processor;
use WP_HTML_Text_Replacement;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tag processor for Translate.
 */
final class Html extends WP_HTML_Tag_Processor {

	/** Elements the tag processor reads as one token, with their closing tag. */
	private const ATOMIC = array( 'SCRIPT', 'STYLE', 'TEXTAREA', 'TITLE', 'IFRAME', 'NOEMBED', 'NOFRAMES', 'XMP' );

	/**
	 * Changes the HTML inside the current element: up to its closing tag or, when the piece of HTML stops before it
	 * (an inner block follows), up to the end. Spaces around it stay. The cursor moves to the closing tag.
	 *
	 * Core has no public way to do this yet (its block bindings wait for `set_inner_html()` too), so the new text is
	 * put between two bookmarks, as core does.
	 *
	 * @param callable(string): string $change Gets the inner HTML, returns the new one.
	 * @return void
	 */
	public function change_inner( callable $change ): void {
		$tag = $this->get_tag();
		if ( null === $tag || '' === $tag ) {
			return;
		}
		$depth  = 1;
		$closed = false;
		$this->set_bookmark( 'opener' );
		while ( ! $closed && $this->next_tag(
			array(
				'tag_name'    => $tag,
				'tag_closers' => 'visit',
			)
		) ) {
			$depth += $this->is_tag_closer() ? -1 : 1;
			$closed = 0 === $depth;
		}
		$end = strlen( $this->html );
		if ( $closed ) {
			$this->set_bookmark( 'closer' );
			$end = $this->bookmarks['closer']->start;
			$this->release_bookmark( 'closer' );
		}
		$start = $this->bookmarks['opener']->start + $this->bookmarks['opener']->length;
		$this->release_bookmark( 'opener' );

		$inner = substr( $this->html, $start, $end - $start );
		$text  = trim( $inner );
		if ( '' === $text ) {
			return;
		}
		$new = $change( $text );
		if ( $new !== $text ) {
			$this->lexical_updates[] = new WP_HTML_Text_Replacement( $start + strlen( $inner ) - strlen( ltrim( $inner ) ), strlen( $text ), $new );
		}
	}

	/**
	 * Whether a text has anything to translate: a letter in its text or in an `alt`, in HTML that can be read to its
	 * end.
	 *
	 * @param string $html Text.
	 * @return bool
	 */
	public static function translatable( string $html ): bool {
		$read = self::read( $html );
		return null !== $read && 1 === preg_match( '/\p{L}/u', $read['text'] );
	}

	/**
	 * Whether a piece of HTML can be read to its end: it does not stop inside a tag, a comment or a script.
	 *
	 * @param string $html HTML.
	 * @return bool
	 */
	public static function complete( string $html ): bool {
		return null !== self::read( $html );
	}

	/**
	 * Whether a translation holds the same tags, attributes, comments, shortcodes and web addresses as its source (in any
	 * order: words move; WordPress makes a video or a preview of some addresses), properly nested when the source is.
	 *
	 * @param string $source      Source text.
	 * @param string $translation Its translation.
	 * @return bool
	 */
	public static function same_markup( string $source, string $translation ): bool {
		$before = self::read( $source );
		$after  = self::read( $translation );
		return null !== $before && null !== $after && $before['tokens'] === $after['tokens'] && ( $after['nested'] || ! $before['nested'] );
	}

	/**
	 * Reads a piece of HTML: its tokens other than text, its shortcodes and the web addresses in its text (sorted), whether its elements nest, and its
	 * text.
	 *
	 * @param string $html HTML.
	 * @return array{tokens: list<string>, nested: bool, text: string}|null Null when it stops or starts inside a tag, comment or script.
	 */
	private static function read( string $html ): ?array {
		$tags   = new self( $html );
		$tokens = array();
		$open   = array();
		$nested = true;
		$text   = '';
		while ( $tags->next_token() ) {
			$type = (string) $tags->get_token_type();
			if ( '#text' === $type ) {
				$words = $tags->get_modifiable_text();
				$text .= $words;
				if ( preg_match_all( '~https?://[!#-;=?-\~]+~i', $words, $addresses ) ) {
					foreach ( $addresses[0] as $address ) {
						// Without the punctuation of the sentence, which differs between languages.
						$tokens[] = 'address ' . rtrim( $address, '.,;:!?)\'/]}' );
					}
				}
				continue;
			}
			if ( '#tag' !== $type ) {
				$tokens[] = $type . ' ' . $tags->get_comment_type() . ' ' . $tags->get_modifiable_text();
				continue;
			}
			$name = (string) $tags->get_tag();
			if ( $tags->is_tag_closer() ) {
				if ( in_array( $name, self::ATOMIC, true ) ) {
					// The end of a script or style that starts elsewhere: what stands before it is no text.
					return null;
				}
				$tokens[] = '/' . $name;
				if ( array_pop( $open ) !== $name ) {
					$nested = false;
				}
				continue;
			}
			$attributes = array();
			foreach ( $tags->get_attribute_names_with_prefix( '' ) ?? array() as $attribute ) {
				$value = $tags->get_attribute( $attribute );
				if ( 'alt' === $attribute ) {
					$text .= ' ' . ( is_string( $value ) ? $value : '' );
					$value = true;
				}
				// `download` and `download=""` are the same attribute.
				$attributes[ $attribute ] = true === $value ? '' : $value;
			}
			ksort( $attributes );
			$tokens[] = $name . ' ' . wp_json_encode( $attributes ) . ' ' . $tags->get_modifiable_text();
			if ( ! WP_HTML_Processor::is_void( $name ) && ! in_array( $name, self::ATOMIC, true ) ) {
				$open[] = $name;
			}
		}//end while
		if ( $tags->paused_at_incomplete_token() ) {
			return null;
		}
		$shortcodes = self::shortcodes( $html );
		if ( null === $shortcodes ) {
			return null;
		}
		$tokens = array_merge( $tokens, $shortcodes );
		sort( $tokens );
		return array(
			'tokens' => $tokens,
			'nested' => $nested && array() === $open,
			'text'   => $text,
		);
	}

	/**
	 * The shortcodes in a piece of HTML, each with its attributes, those inside others too. Core reads shortcodes with
	 * this expression only.
	 *
	 * @param string $html HTML.
	 * @return list<string>|null Null when they cannot be read.
	 */
	private static function shortcodes( string $html ): ?array {
		if ( array() === get_shortcode_tags_in_content( $html ) ) {
			return array();
		}
		if ( false === preg_match_all( '/' . get_shortcode_regex() . '/', $html, $matches, PREG_SET_ORDER ) ) {
			return null;
		}
		$found = array();
		foreach ( $matches as $match ) {
			$inner = self::shortcodes( $match[5] ?? '' );
			if ( null === $inner ) {
				return null;
			}
			$closed = str_contains( $match[0], '[/' . $match[2] . ']' ) ? ' closed' : '';
			$found  = array_merge( $found, array( $match[1] . '[' . $match[2] . ' ' . trim( $match[3] ) . ']' . ( $match[6] ?? '' ) . $closed ), $inner );
		}
		return $found;
	}
}
