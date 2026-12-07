<?php
/**
 * The HTML API's tag processor with what Copy needs: the attachment IDs a tag references (class `wp-image-<ID>`), those
 * references moved to other IDs (classes and `data-id`), and file addresses moved in every attribute.
 *
 * @package Windrose\Sabir
 */

declare( strict_types=1 );

namespace Windrose\Sabir\Copy;

use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tag processor for Copy.
 */
final class Tags extends WP_HTML_Tag_Processor {

	/** Class of a picture that is a media item. */
	private const PREFIX = 'wp-image-';

	/**
	 * Attachment IDs the current tag references through its `wp-image-<ID>` classes.
	 *
	 * @return list<int>
	 */
	public function media_ids(): array {
		$ids = array();
		foreach ( $this->class_list() as $class ) {
			$id = self::media_id( $class );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Moves the current tag's references: `wp-image-<ID>` classes and `data-id`. A reference mapped to 0 is taken away
	 * (core's tag processor removes a class attribute left empty).
	 *
	 * @param array<int, int> $map Source attachment ID => target attachment ID.
	 * @return void
	 */
	public function move_ids( array $map ): void {
		foreach ( iterator_to_array( $this->class_list(), false ) as $class ) {
			$id = self::media_id( $class );
			if ( $id > 0 && isset( $map[ $id ] ) ) {
				$this->remove_class( $class );
				if ( $map[ $id ] > 0 ) {
					$this->add_class( self::PREFIX . $map[ $id ] );
				}
			}
		}

		$data = $this->get_attribute( 'data-id' );
		if ( is_string( $data ) && ctype_digit( trim( $data ) ) && isset( $map[ (int) $data ] ) ) {
			$target = $map[ (int) $data ];
			if ( $target > 0 ) {
				$this->set_attribute( 'data-id', (string) $target );
			} else {
				$this->remove_attribute( 'data-id' );
			}
		}
	}

	/**
	 * Moves file addresses in every attribute of the current tag (`src`, `srcset`, `href`, `style`...), changing only
	 * the attributes that hold one.
	 *
	 * @param array<string, string> $file_map Source file name => target URL.
	 * @return void
	 */
	public function move_urls( array $file_map ): void {
		if ( array() === $file_map ) {
			return;
		}
		foreach ( $this->get_attribute_names_with_prefix( '' ) ?? array() as $name ) {
			$value = $this->get_attribute( $name );
			if ( ! is_string( $value ) ) {
				continue;
			}
			$new = Content::replace_urls( $value, $file_map );
			if ( $new !== $value ) {
				$this->set_attribute( $name, $new );
			}
		}
	}

	/**
	 * The attachment ID of a `wp-image-<ID>` class, or 0.
	 *
	 * @param string $class_name Class.
	 * @return int
	 */
	private static function media_id( string $class_name ): int {
		if ( ! str_starts_with( $class_name, self::PREFIX ) ) {
			return 0;
		}
		$id = substr( $class_name, strlen( self::PREFIX ) );
		return ctype_digit( $id ) ? (int) $id : 0;
	}
}
