<?php
/**
 * Mignuti GEO – TYPO3 extension mignuti_geo.
 *
 * GENERATED copy of plugins/mignuti-geo/includes/core/class-mignuti-geo-robots.php (platform-neutral GEO core, shared with the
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
 * robots.txt helper.
 */
final class Mignuti_Geo_Robots {

	/**
	 * Decides per agent whether it is blocked.
	 *
	 * @param array<string,string> $purpose_policy training|search|user => allow|block.
	 * @param array<string,string> $overrides      token => allow|block (anything else = follow purpose).
	 * @return array<string,bool> token => blocked.
	 */
	public static function decisions( array $purpose_policy, array $overrides = array() ): array {
		$out = array();
		foreach ( Mignuti_Geo_Bots::all() as $token => $bot ) {
			$blocked = 'block' === ( $purpose_policy[ $bot['purpose'] ] ?? 'allow' );
			$over    = $overrides[ $token ] ?? '';
			if ( 'allow' === $over ) {
				$blocked = false;
			} elseif ( 'block' === $over ) {
				$blocked = true;
			}
			$out[ $token ] = $blocked;
		}
		return $out;
	}

	/**
	 * robots.txt lines for the blocked agents.
	 *
	 * @param array<string,bool> $decisions From decisions().
	 * @param string             $llms_url  Absolute URL of llms.txt ('' = no hint).
	 * @return string Block (may be empty), ends with a newline when not empty.
	 */
	public static function block( array $decisions, string $llms_url = '' ): string {
		$blocked = array_keys( array_filter( $decisions ) );
		$lines   = array();
		if ( $blocked ) {
			$lines[] = '# Mignuti GEO: AI crawlers (list ' . Mignuti_Geo_Bots::LIST_VERSION . ')';
			foreach ( $blocked as $token ) {
				$lines[] = 'User-agent: ' . $token;
			}
			$lines[] = 'Disallow: /';
		}
		if ( '' !== $llms_url ) {
			// Not part of the robots.txt standard; crawlers ignore unknown comments safely.
			$lines[] = '# llms.txt: ' . $llms_url;
		}
		return $lines ? implode( "\n", $lines ) . "\n" : '';
	}

	/**
	 * Which known agents an existing robots.txt blocks completely ("Disallow: /").
	 *
	 * Simplified parser: groups of consecutive User-agent lines share the rules that follow.
	 *
	 * @param string $robots robots.txt content.
	 * @return array{blocked:string[],all_blocked:bool} Tokens blocked by name, and whether "*" is blocked.
	 */
	public static function parse_blocked( string $robots ): array {
		$groups  = array();
		$current = array();
		$agents  = true;
		foreach ( preg_split( '/\r\n|\r|\n/', $robots ) ?: array() as $line ) {
			$line = trim( (string) preg_replace( '/#.*/', '', $line ) );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $key, $value ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$key                 = strtolower( $key );
			if ( 'user-agent' === $key ) {
				if ( ! $agents ) {
					$current = array();
				}
				$current[] = strtolower( $value );
				$agents    = true;
				continue;
			}
			$agents = false;
			if ( 'disallow' === $key && '/' === $value ) {
				foreach ( $current as $agent ) {
					$groups[ $agent ] = true;
				}
			}
			if ( 'allow' === $key && '/' === $value ) {
				foreach ( $current as $agent ) {
					$groups[ $agent ] = false;
				}
			}
		}
		$blocked = array();
		foreach ( array_keys( Mignuti_Geo_Bots::all() ) as $token ) {
			if ( ! empty( $groups[ strtolower( $token ) ] ) ) {
				$blocked[] = $token;
			}
		}
		return array(
			'blocked'     => $blocked,
			'all_blocked' => ! empty( $groups['*'] ),
		);
	}
}
