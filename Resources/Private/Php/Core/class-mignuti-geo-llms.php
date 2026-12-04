<?php
/**
 * Mignuti GEO – TYPO3 extension mignuti_geo.
 *
 * GENERATED copy of plugins/mignuti-geo/includes/core/class-mignuti-geo-llms.php (platform-neutral GEO core, shared with the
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
 * llms.txt builder.
 */
final class Mignuti_Geo_Llms {

	/**
	 * llms.txt.
	 *
	 * @param array{name:string,summary?:string,details?:string} $site     Site data.
	 * @param array<int,array{title:string,optional?:bool,links:array<int,array{title:string,url:string,description?:string}>}> $sections Sections.
	 * @return string
	 */
	public static function build( array $site, array $sections ): string {
		$out = '# ' . self::line( $site['name'] ) . "\n";
		if ( ! empty( $site['summary'] ) ) {
			$out .= "\n> " . self::line( (string) $site['summary'] ) . "\n";
		}
		if ( ! empty( $site['details'] ) ) {
			$out .= "\n" . trim( self::block( (string) $site['details'] ) ) . "\n";
		}
		$optional = array();
		foreach ( $sections as $section ) {
			if ( ! empty( $section['optional'] ) ) {
				$optional[] = $section;
				continue;
			}
			$out .= self::section( $section['title'], $section['links'] );
		}
		// The spec reserves the heading "Optional" for links an agent may skip.
		foreach ( $optional as $section ) {
			$out .= self::section( 'Optional', $section['links'] );
		}
		return $out;
	}

	/**
	 * llms-full.txt: all documents in one file.
	 *
	 * @param array{name:string,summary?:string} $site      Site data.
	 * @param array<int,array{title:string,url:string,markdown:string,updated?:string}> $documents Documents.
	 * @param int                                $max_bytes Size limit (0 = none).
	 * @return string
	 */
	public static function build_full( array $site, array $documents, int $max_bytes = 0 ): string {
		$out = '# ' . self::line( $site['name'] ) . "\n";
		if ( ! empty( $site['summary'] ) ) {
			$out .= "\n> " . self::line( (string) $site['summary'] ) . "\n";
		}
		foreach ( $documents as $doc ) {
			$part  = "\n---\n\n## " . self::line( $doc['title'] ) . "\n\n";
			$part .= 'Source: ' . $doc['url'] . "\n";
			if ( ! empty( $doc['updated'] ) ) {
				$part .= 'Updated: ' . $doc['updated'] . "\n";
			}
			// Demote headings by one level so the document headings stay below "##".
			$md    = (string) preg_replace( '/^(#{1,5}) /m', '#$1 ', trim( $doc['markdown'] ) );
			$part .= "\n" . $md . "\n";
			if ( $max_bytes > 0 && strlen( $out ) + strlen( $part ) > $max_bytes ) {
				$out .= "\n---\n\n(Truncated: size limit reached.)\n";
				break;
			}
			$out .= $part;
		}
		return $out;
	}

	/**
	 * One section.
	 *
	 * @param string $title Heading.
	 * @param array<int,array{title:string,url:string,description?:string}> $links Links.
	 * @return string
	 */
	private static function section( string $title, array $links ): string {
		if ( ! $links ) {
			return '';
		}
		$out = "\n## " . self::line( $title ) . "\n\n";
		foreach ( $links as $link ) {
			$out .= '- [' . str_replace( array( '[', ']' ), array( '(', ')' ), self::line( $link['title'] ) ) . '](' . str_replace( array( ' ', ')' ), array( '%20', '%29' ), $link['url'] ) . ')';
			if ( ! empty( $link['description'] ) ) {
				$out .= ': ' . self::line( (string) $link['description'] );
			}
			$out .= "\n";
		}
		return $out;
	}

	/**
	 * Single line without Markdown structure characters at the start.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function line( string $text ): string {
		$text = Mignuti_Geo_Text::squish( $text );
		return ltrim( $text, '#> ' );
	}

	/**
	 * Free text block: normalised line breaks, no headings that would break the structure.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function block( string $text ): string {
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		return (string) preg_replace( '/^#+\s*/m', '', $text );
	}
}
