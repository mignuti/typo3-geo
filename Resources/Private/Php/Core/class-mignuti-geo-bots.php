<?php
/**
 * Mignuti GEO – TYPO3 extension mignuti_geo.
 *
 * GENERATED copy of plugins/mignuti-geo/includes/core/class-mignuti-geo-bots.php (platform-neutral GEO core, shared with the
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
 * AI bot registry.
 */
final class Mignuti_Geo_Bots {

	public const LIST_VERSION = '2026-12';

	public const PURPOSES = array( 'training', 'search', 'user' );

	/**
	 * All known agents, keyed by robots.txt token.
	 *
	 * @return array<string,array{vendor:string,product:string,purpose:string,ua:?string,robots:bool}>
	 */
	public static function all(): array {
		return array(
			// OpenAI.
			'GPTBot'                         => array( 'vendor' => 'OpenAI', 'product' => 'ChatGPT', 'purpose' => 'training', 'ua' => 'GPTBot', 'robots' => true ),
			'OAI-SearchBot'                  => array( 'vendor' => 'OpenAI', 'product' => 'ChatGPT', 'purpose' => 'search', 'ua' => 'OAI-SearchBot', 'robots' => true ),
			'ChatGPT-User'                   => array( 'vendor' => 'OpenAI', 'product' => 'ChatGPT', 'purpose' => 'user', 'ua' => 'ChatGPT-User', 'robots' => false ),
			// Anthropic.
			'ClaudeBot'                      => array( 'vendor' => 'Anthropic', 'product' => 'Claude', 'purpose' => 'training', 'ua' => 'ClaudeBot', 'robots' => true ),
			'Claude-SearchBot'               => array( 'vendor' => 'Anthropic', 'product' => 'Claude', 'purpose' => 'search', 'ua' => 'Claude-SearchBot', 'robots' => true ),
			'Claude-User'                    => array( 'vendor' => 'Anthropic', 'product' => 'Claude', 'purpose' => 'user', 'ua' => 'Claude-User', 'robots' => true ),
			// Perplexity.
			'PerplexityBot'                  => array( 'vendor' => 'Perplexity', 'product' => 'Perplexity', 'purpose' => 'search', 'ua' => 'PerplexityBot', 'robots' => true ),
			'Perplexity-User'                => array( 'vendor' => 'Perplexity', 'product' => 'Perplexity', 'purpose' => 'user', 'ua' => 'Perplexity-User', 'robots' => false ),
			// Google (Gemini training/grounding; Search itself uses Googlebot and is not affected).
			'Google-Extended'                => array( 'vendor' => 'Google', 'product' => 'Gemini', 'purpose' => 'training', 'ua' => null, 'robots' => true ),
			// Apple (Apple Intelligence training; Applebot itself is the normal search crawler).
			'Applebot-Extended'              => array( 'vendor' => 'Apple', 'product' => 'Apple Intelligence', 'purpose' => 'training', 'ua' => null, 'robots' => true ),
			// Meta.
			'Meta-ExternalAgent'             => array( 'vendor' => 'Meta', 'product' => 'Meta AI', 'purpose' => 'training', 'ua' => 'meta-externalagent', 'robots' => true ),
			'Meta-ExternalFetcher'           => array( 'vendor' => 'Meta', 'product' => 'Meta AI', 'purpose' => 'user', 'ua' => 'meta-externalfetcher', 'robots' => false ),
			// Amazon.
			'Amazonbot'                      => array( 'vendor' => 'Amazon', 'product' => 'Alexa / Rufus', 'purpose' => 'search', 'ua' => 'Amazonbot', 'robots' => true ),
			// Microsoft Copilot uses Bingbot (normal search) – not listed on purpose.
			// Mistral.
			'MistralAI-User'                 => array( 'vendor' => 'Mistral AI', 'product' => 'Le Chat', 'purpose' => 'user', 'ua' => 'MistralAI-User', 'robots' => true ),
			// DuckDuckGo.
			'DuckAssistBot'                  => array( 'vendor' => 'DuckDuckGo', 'product' => 'Duck.ai', 'purpose' => 'search', 'ua' => 'DuckAssistBot', 'robots' => true ),
			// You.com.
			'YouBot'                         => array( 'vendor' => 'You.com', 'product' => 'You.com', 'purpose' => 'search', 'ua' => 'YouBot', 'robots' => true ),
			// Training-only crawlers and data brokers.
			'CCBot'                          => array( 'vendor' => 'Common Crawl', 'product' => 'Common Crawl', 'purpose' => 'training', 'ua' => 'CCBot', 'robots' => true ),
			'Bytespider'                     => array( 'vendor' => 'ByteDance', 'product' => 'Doubao', 'purpose' => 'training', 'ua' => 'Bytespider', 'robots' => true ),
			'cohere-training-data-crawler'   => array( 'vendor' => 'Cohere', 'product' => 'Cohere', 'purpose' => 'training', 'ua' => 'cohere-training-data-crawler', 'robots' => true ),
			'AI2Bot'                         => array( 'vendor' => 'Allen Institute', 'product' => 'Ai2', 'purpose' => 'training', 'ua' => 'AI2Bot', 'robots' => true ),
			'Diffbot'                        => array( 'vendor' => 'Diffbot', 'product' => 'Diffbot', 'purpose' => 'training', 'ua' => 'Diffbot', 'robots' => true ),
			'PanguBot'                       => array( 'vendor' => 'Huawei', 'product' => 'Pangu', 'purpose' => 'training', 'ua' => 'PanguBot', 'robots' => true ),
			'Timpibot'                       => array( 'vendor' => 'Timpi', 'product' => 'Timpi', 'purpose' => 'training', 'ua' => 'Timpibot', 'robots' => true ),
		);
	}

	/**
	 * Identifies an AI agent from a User-Agent header.
	 *
	 * @param string $user_agent User-Agent header.
	 * @return string|null robots.txt token or null.
	 */
	public static function classify( string $user_agent ): ?string {
		if ( '' === $user_agent ) {
			return null;
		}
		$ua = strtolower( $user_agent );
		// Longer patterns first, so "Claude-SearchBot" never counts as "ClaudeBot" by accident.
		$list = self::all();
		uasort(
			$list,
			static function ( array $a, array $b ): int {
				return strlen( (string) $b['ua'] ) <=> strlen( (string) $a['ua'] );
			}
		);
		foreach ( $list as $token => $bot ) {
			if ( null !== $bot['ua'] && false !== strpos( $ua, strtolower( $bot['ua'] ) ) ) {
				return $token;
			}
		}
		return null;
	}

	/**
	 * Agents of one purpose.
	 *
	 * @param string $purpose training|search|user.
	 * @return string[] Tokens.
	 */
	public static function by_purpose( string $purpose ): array {
		$out = array();
		foreach ( self::all() as $token => $bot ) {
			if ( $bot['purpose'] === $purpose ) {
				$out[] = $token;
			}
		}
		return $out;
	}

	/**
	 * Purpose of a token.
	 *
	 * @param string $token Token.
	 * @return string|null
	 */
	public static function purpose( string $token ): ?string {
		$all = self::all();
		return isset( $all[ $token ] ) ? $all[ $token ]['purpose'] : null;
	}
}
