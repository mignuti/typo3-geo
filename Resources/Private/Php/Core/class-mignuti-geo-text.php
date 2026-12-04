<?php
/**
 * Mignuti GEO – TYPO3 extension mignuti_geo.
 *
 * GENERATED copy of plugins/mignuti-geo/includes/core/class-mignuti-geo-text.php (platform-neutral GEO core, shared with the
 * WordPress plugin "Mignuti GEO"). Do not edit here – change the original and run
 * python typo3/tools/sync-geo-core.py
 *
 * @copyright 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany
 * @license   GPL-2.0-or-later
 */

// Inside WordPress ABSPATH is set; other platforms define MIG_GEO_CORE before loading the core.
if ( ! defined( 'ABSPATH' ) ) {
	defined( 'MIG_GEO_CORE' ) || exit;
}

/**
 * Text helpers.
 */
final class Mignuti_Geo_Text {

	/**
	 * Collapses whitespace (incl. non-breaking spaces) to single spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function squish( string $text ): string {
		$text = str_replace( "\xC2\xA0", ' ', $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Word tokens (anything containing a letter or digit).
	 *
	 * @param string $text Plain text.
	 * @return string[]
	 */
	public static function words( string $text ): array {
		$parts = preg_split( '/[\s\x{00A0}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) ) {
			return array();
		}
		return array_values(
			array_filter(
				$parts,
				static function ( string $w ): bool {
					return 1 === preg_match( '/[\p{L}\p{N}]/u', $w );
				}
			)
		);
	}

	/**
	 * Number of words.
	 *
	 * @param string $text Plain text.
	 * @return int
	 */
	public static function word_count( string $text ): int {
		return count( self::words( $text ) );
	}

	/**
	 * Shortens a text to a number of characters on a word boundary.
	 *
	 * @param string $text  Text.
	 * @param int    $chars Maximum characters.
	 * @return string
	 */
	public static function shorten( string $text, int $chars ): string {
		$text  = self::squish( $text );
		$chars = max( 1, $chars );
		// Character-safe without mbstring (not every host has it).
		$parts = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) || count( $parts ) <= $chars ) {
			return $text;
		}
		$cut   = implode( '', array_slice( $parts, 0, $chars ) );
		$space = strrpos( $cut, ' ' );
		if ( false !== $space && $space > strlen( $cut ) * 0.6 ) {
			$cut = substr( $cut, 0, $space );
		}
		return rtrim( $cut, ' ,;:-' ) . '…';
	}

	/**
	 * Number of characters (UTF-8), without mbstring.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function length( string $text ): int {
		return (int) preg_match_all( '/./us', $text );
	}

	/**
	 * Loads an HTML fragment into a DOMDocument (UTF-8 safe, errors suppressed).
	 *
	 * @param string $html HTML fragment.
	 * @return array{0:DOMDocument,1:DOMElement} Document and wrapper element.
	 */
	public static function dom( string $html ): array {
		$doc      = new DOMDocument( '1.0', 'UTF-8' );
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="UTF-8"?><html><body><div id="mig-geo-root">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$root = $doc->getElementById( 'mig-geo-root' );
		if ( ! $root instanceof DOMElement ) {
			$root = $doc->createElement( 'div' );
			$doc->appendChild( $root );
		}
		return array( $doc, $root );
	}
}
