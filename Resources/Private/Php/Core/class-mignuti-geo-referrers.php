<?php
/**
 * Mignuti GEO – TYPO3 extension mignuti_geo.
 *
 * GENERATED copy of plugins/mignuti-geo/includes/core/class-mignuti-geo-referrers.php (platform-neutral GEO core, shared with the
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
 * AI referrer registry.
 */
final class Mignuti_Geo_Referrers {

	/**
	 * Host (without "www.") => assistant name.
	 *
	 * @return array<string,string>
	 */
	public static function hosts(): array {
		return array(
			'chatgpt.com'           => 'ChatGPT',
			'chat.openai.com'       => 'ChatGPT',
			'perplexity.ai'         => 'Perplexity',
			'gemini.google.com'     => 'Gemini',
			'bard.google.com'       => 'Gemini',
			'aistudio.google.com'   => 'Gemini',
			'copilot.microsoft.com' => 'Copilot',
			'copilot.cloud.microsoft' => 'Copilot',
			'claude.ai'             => 'Claude',
			'chat.mistral.ai'       => 'Le Chat',
			'you.com'               => 'You.com',
			'poe.com'               => 'Poe',
			'meta.ai'               => 'Meta AI',
			'chat.deepseek.com'     => 'DeepSeek',
			'grok.com'              => 'Grok',
			'phind.com'             => 'Phind',
			'duck.ai'               => 'Duck.ai',
			'kagi.com'              => 'Kagi Assistant',
		);
	}

	/**
	 * Identifies the assistant.
	 *
	 * @param string $referrer   Referer header ('' if none).
	 * @param string $utm_source Value of utm_source ('' if none).
	 * @param string $own_host   Host of the own site (own pages never count).
	 * @return string|null Assistant name.
	 */
	public static function classify( string $referrer, string $utm_source = '', string $own_host = '' ): ?string {
		$hosts = self::hosts();
		if ( '' !== $referrer ) {
			$host = strtolower( (string) parse_url( $referrer, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- platform-neutral core.
			$host = (string) preg_replace( '/^www\./', '', $host );
			if ( '' !== $host && $host !== $own_host ) {
				if ( isset( $hosts[ $host ] ) ) {
					return $hosts[ $host ];
				}
				// Subdomains such as "de.perplexity.ai".
				foreach ( $hosts as $known => $name ) {
					if ( str_ends_with( $host, '.' . $known ) ) {
						return $name;
					}
				}
			}
		}
		if ( '' !== $utm_source ) {
			$src = strtolower( trim( $utm_source ) );
			$src = (string) preg_replace( '/^www\./', '', $src );
			if ( isset( $hosts[ $src ] ) ) {
				return $hosts[ $src ];
			}
			$aliases = array(
				'chatgpt'    => 'ChatGPT',
				'openai'     => 'ChatGPT',
				'perplexity' => 'Perplexity',
				'gemini'     => 'Gemini',
				'copilot'    => 'Copilot',
				'claude'     => 'Claude',
			);
			if ( isset( $aliases[ $src ] ) ) {
				return $aliases[ $src ];
			}
		}
		return null;
	}
}
