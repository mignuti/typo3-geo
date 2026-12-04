<?php
/**
 * Mignuti GEO – TYPO3 extension mignuti_geo.
 *
 * GENERATED copy of plugins/mignuti-geo/includes/core/class-mignuti-geo-analyzer.php (platform-neutral GEO core, shared with the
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
 * Answer-readiness analyzer.
 */
final class Mignuti_Geo_Analyzer {

	public const GOOD = 'good';
	public const OK   = 'ok';
	public const BAD  = 'bad';
	public const INFO = 'info';

	private const DROP = array( 'script', 'style', 'noscript', 'template', 'form', 'button', 'iframe', 'object', 'embed', 'svg', 'canvas', 'nav', 'dialog' );

	/**
	 * Default thresholds.
	 *
	 * @return array<string,int>
	 */
	public static function defaults(): array {
		return array(
			'min_words'          => 300,  // Below: little substance to quote.
			'min_words_bad'      => 120,
			'lead_max_words'     => 80,   // Summary paragraph at the start.
			'lead_min_words'     => 12,
			'answer_max_words'   => 70,   // Direct answer right after a question heading.
			'paragraph_max_avg'  => 90,
			'paragraph_max'      => 160,
			'words_per_fact'     => 150,  // At least one number/date/figure per x words.
			'fresh_months'       => 12,
			'stale_months'       => 24,
			'green'              => 75,
			'yellow'             => 45,
		);
	}

	/**
	 * Runs the analysis.
	 *
	 * @param array<string,mixed> $in html (content HTML), site_host, is_article (bool), noindex (bool),
	 *                                search_blocked (int: number of blocked AI search agents), search_total (int),
	 *                                modified (unix time|0), now (unix time), author (string),
	 *                                schema_types (string[] incl. the plugin's own output), skip_classes (string[]).
	 * @param array<string,int>   $thresholds Overrides of defaults().
	 * @return array{score:int,light:string,words:int,checks:array<int,array{id:string,group:string,status:string,params:array<string,int|string>}>}
	 */
	public static function analyze( array $in, array $thresholds = array() ): array {
		$t        = array_merge( self::defaults(), $thresholds );
		$html     = (string) ( $in['html'] ?? '' );
		$sections = self::sections( $html, (array) ( $in['skip_classes'] ?? array() ) );
		$stats    = self::stats( $html, (string) ( $in['site_host'] ?? '' ), (array) ( $in['skip_classes'] ?? array() ) );
		$words    = $stats['words'];
		$checks   = array();

		// --- Access -------------------------------------------------------
		$checks[] = self::check( 'indexable', 'access', empty( $in['noindex'] ) ? self::GOOD : self::BAD );

		$blocked = (int) ( $in['search_blocked'] ?? 0 );
		$total   = max( 1, (int) ( $in['search_total'] ?? 1 ) );
		$checks[] = self::check( 'crawlers', 'access', 0 === $blocked ? self::GOOD : ( $blocked >= $total ? self::BAD : self::OK ), array( 'blocked' => $blocked ) );

		// --- Answers --------------------------------------------------------
		$lead_words = 0;
		foreach ( $sections as $section ) {
			if ( $section['paragraphs'] ) {
				$lead_words = Mignuti_Geo_Text::word_count( $section['paragraphs'][0] );
				break;
			}
		}
		if ( 0 === $words ) {
			$lead = self::BAD;
		} elseif ( $lead_words >= $t['lead_min_words'] && $lead_words <= $t['lead_max_words'] ) {
			$lead = self::GOOD;
		} else {
			$lead = self::OK;
		}
		$checks[] = self::check( 'lead', 'answers', $lead, array( 'words' => $lead_words, 'max' => $t['lead_max_words'] ) );

		$subheadings = 0;
		$questions   = 0;
		$answered    = 0;
		foreach ( $sections as $section ) {
			if ( $section['level'] < 2 ) {
				continue;
			}
			++$subheadings;
			if ( self::is_question( $section['heading'] ) ) {
				++$questions;
				$first = $section['first'];
				if ( '' !== $first && Mignuti_Geo_Text::word_count( $first ) <= $t['answer_max_words'] ) {
					++$answered;
				}
			}
		}
		if ( $questions > 0 ) {
			$qh = self::GOOD;
		} elseif ( $subheadings > 0 || $words < $t['min_words'] ) {
			$qh = self::OK;
		} else {
			$qh = self::BAD;
		}
		$checks[] = self::check( 'question_headings', 'answers', $qh, array( 'questions' => $questions, 'headings' => $subheadings ) );

		if ( 0 === $questions ) {
			$checks[] = self::check( 'direct_answers', 'answers', self::INFO );
		} else {
			$share    = (int) round( 100 * $answered / $questions );
			$checks[] = self::check( 'direct_answers', 'answers', $share >= 70 ? self::GOOD : ( $share >= 40 ? self::OK : self::BAD ), array( 'answered' => $answered, 'questions' => $questions, 'max' => $t['answer_max_words'] ) );
		}

		// --- Content --------------------------------------------------------
		$checks[] = self::check( 'length', 'content', $words >= $t['min_words'] ? self::GOOD : ( $words >= $t['min_words_bad'] ? self::OK : self::BAD ), array( 'words' => $words, 'min' => $t['min_words'] ) );

		if ( $words < 250 ) {
			$checks[] = self::check( 'structure', 'content', self::INFO );
		} else {
			$checks[] = self::check( 'structure', 'content', ( $stats['lists'] + $stats['tables'] ) > 0 ? self::GOOD : self::OK, array( 'lists' => $stats['lists'], 'tables' => $stats['tables'] ) );
		}

		if ( ! $stats['paragraph_words'] ) {
			$checks[] = self::check( 'paragraphs', 'content', self::INFO );
		} else {
			$avg      = (int) round( array_sum( $stats['paragraph_words'] ) / count( $stats['paragraph_words'] ) );
			$max      = max( $stats['paragraph_words'] );
			$status   = ( $avg <= $t['paragraph_max_avg'] && $max <= $t['paragraph_max'] ) ? self::GOOD : ( $avg <= $t['paragraph_max_avg'] * 1.5 ? self::OK : self::BAD );
			$checks[] = self::check( 'paragraphs', 'content', $status, array( 'avg' => $avg, 'max' => $max ) );
		}

		// --- Trust ----------------------------------------------------------
		if ( $words < 120 ) {
			$checks[] = self::check( 'facts', 'trust', self::INFO );
		} else {
			$needed   = max( 1, (int) floor( $words / $t['words_per_fact'] ) );
			$facts    = $stats['facts'];
			$checks[] = self::check( 'facts', 'trust', $facts >= $needed ? self::GOOD : ( $facts > 0 ? self::OK : self::BAD ), array( 'facts' => $facts, 'needed' => $needed ) );
		}

		$checks[] = self::check( 'sources', 'trust', ( $stats['external_links'] + $stats['quotes'] ) > 0 ? self::GOOD : self::OK, array( 'links' => $stats['external_links'], 'quotes' => $stats['quotes'] ) );

		$modified = (int) ( $in['modified'] ?? 0 );
		$now      = (int) ( $in['now'] ?? time() );
		if ( $modified <= 0 ) {
			$checks[] = self::check( 'freshness', 'trust', self::INFO );
		} else {
			$months   = (int) floor( max( 0, $now - $modified ) / ( 30 * 86400 ) );
			$checks[] = self::check( 'freshness', 'trust', $months < $t['fresh_months'] ? self::GOOD : ( $months < $t['stale_months'] ? self::OK : self::BAD ), array( 'months' => $months ) );
		}

		if ( ! empty( $in['is_article'] ) ) {
			$checks[] = self::check( 'author', 'trust', '' !== trim( (string) ( $in['author'] ?? '' ) ) ? self::GOOD : self::OK );
		}

		// --- Machine-readable -----------------------------------------------
		$types   = array_map( 'strval', (array) ( $in['schema_types'] ?? array() ) );
		$missing = array();
		if ( ! empty( $in['is_article'] ) && ! array_intersect( $types, array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' ) ) ) {
			$missing[] = 'Article';
		}
		if ( $questions >= 2 && ! in_array( 'FAQPage', $types, true ) ) {
			$missing[] = 'FAQPage';
		}
		if ( ! $types ) {
			$checks[] = self::check( 'schema', 'access', self::OK, array( 'missing' => implode( ', ', $missing ) ) );
		} else {
			$checks[] = self::check( 'schema', 'access', $missing ? self::OK : self::GOOD, array( 'missing' => implode( ', ', $missing ), 'types' => implode( ', ', array_slice( $types, 0, 6 ) ) ) );
		}

		// --- Score ----------------------------------------------------------
		$weights = array(
			'indexable'         => 3,
			'crawlers'          => 3,
			'lead'              => 2,
			'question_headings' => 1,
			'direct_answers'    => 2,
			'length'            => 2,
			'structure'         => 1,
			'paragraphs'        => 1,
			'facts'             => 2,
			'sources'           => 1,
			'freshness'         => 1,
			'author'            => 1,
			'schema'            => 1,
		);
		$sum = 0.0;
		$max = 0.0;
		foreach ( $checks as $check ) {
			if ( self::INFO === $check['status'] ) {
				continue;
			}
			$w    = $weights[ $check['id'] ] ?? 1;
			$max += $w;
			$sum += $w * ( self::GOOD === $check['status'] ? 1 : ( self::OK === $check['status'] ? 0.5 : 0 ) );
		}
		$score = $max > 0 ? (int) round( 100 * $sum / $max ) : 0;
		// A page that is not indexable or locked out cannot be used, whatever the content.
		// The same applies to a page with hardly any text: there is nothing to quote.
		if ( ! empty( $in['noindex'] ) || ( $blocked > 0 && $blocked >= $total ) || $words < $t['min_words_bad'] ) {
			$score = min( $score, $t['yellow'] - 1 );
		}
		$light = $score >= $t['green'] ? 'green' : ( $score >= $t['yellow'] ? 'yellow' : 'red' );

		return array(
			'score'  => $score,
			'light'  => $light,
			'words'  => $words,
			'checks' => $checks,
		);
	}

	/**
	 * Whether a heading is phrased as a question.
	 *
	 * @param string $heading Heading text.
	 * @return bool
	 */
	public static function is_question( string $heading ): bool {
		$heading = trim( $heading );
		if ( '' === $heading ) {
			return false;
		}
		if ( str_ends_with( $heading, '?' ) ) {
			return true;
		}
		// German and English question words at the start ("Wie funktioniert …", "How to …").
		return 1 === preg_match( '/^(wie|was|warum|weshalb|wieso|wann|wo|woher|wohin|wer|wen|wem|welche[rsmn]?|wieviel|wie viel|how|what|why|when|where|who|which)\b/iu', $heading );
	}

	/**
	 * Splits content into sections by headings.
	 *
	 * @param string   $html         HTML.
	 * @param string[] $skip_classes Classes to ignore.
	 * @return array<int,array{level:int,heading:string,paragraphs:string[],first:string,blocks:string[]}>
	 */
	public static function sections( string $html, array $skip_classes = array() ): array {
		list( , $root ) = Mignuti_Geo_Text::dom( $html );
		self::clean( $root, $skip_classes );
		$sections = array(
			array(
				'level'      => 0,
				'heading'    => '',
				'paragraphs' => array(),
				'first'      => '',
				'blocks'     => array(),
			),
		);
		self::walk( $root, $sections );
		return array_values(
			array_filter(
				$sections,
				static function ( array $s ): bool {
					return $s['level'] > 0 || $s['paragraphs'] || '' !== $s['first'];
				}
			)
		);
	}

	/**
	 * Walks the tree in document order and fills sections.
	 *
	 * Section shape: see sections(). Typed loosely here: PHPStan cannot follow the shape through the by-reference
	 * updates (Shopware Store validator, WORD-158).
	 *
	 * @param DOMNode                        $node     Node.
	 * @param array<int,array<string,mixed>> $sections Sections (by reference).
	 * @return void
	 */
	private static function walk( DOMNode $node, array &$sections ): void {
		foreach ( $node->childNodes as $child ) {
			if ( ! $child instanceof DOMElement ) {
				continue;
			}
			$tag = strtolower( $child->tagName );
			if ( preg_match( '/^h([1-6])$/', $tag, $m ) ) {
				$sections[] = array(
					'level'      => (int) $m[1],
					'heading'    => Mignuti_Geo_Text::squish( (string) $child->textContent ),
					'paragraphs' => array(),
					'first'      => '',
					'blocks'     => array(),
				);
				continue;
			}
			$last = count( $sections ) - 1;
			if ( 'p' === $tag ) {
				$text = Mignuti_Geo_Text::squish( (string) $child->textContent );
				if ( '' !== $text ) {
					$sections[ $last ]['paragraphs'][] = $text;
					$sections[ $last ]['blocks'][]     = $text;
					if ( '' === $sections[ $last ]['first'] ) {
						$sections[ $last ]['first'] = $text;
					}
				}
				continue;
			}
			if ( in_array( $tag, array( 'ul', 'ol', 'dl', 'table' ), true ) ) {
				$items = array();
				foreach ( $child->getElementsByTagName( 'table' === $tag ? 'tr' : ( 'dl' === $tag ? 'dt' : 'li' ) ) as $item ) {
					$line = Mignuti_Geo_Text::squish( (string) $item->textContent );
					if ( '' !== $line ) {
						$items[] = $line;
					}
				}
				$text = implode( '; ', $items );
				if ( '' === $text ) {
					continue;
				}
				$sections[ $last ]['blocks'][] = $text;
				// A list or table directly under a question counts as a (structured) direct answer.
				if ( '' === $sections[ $last ]['first'] ) {
					$sections[ $last ]['first'] = Mignuti_Geo_Text::shorten( $text, 400 );
				}
				continue;
			}
			self::walk( $child, $sections );
		}
	}

	/**
	 * Counts words, paragraphs, lists, tables, facts, links and quotes.
	 *
	 * @param string   $html         HTML.
	 * @param string   $site_host    Own host (links there are internal).
	 * @param string[] $skip_classes Classes to ignore.
	 * @return array{words:int,paragraph_words:int[],lists:int,tables:int,facts:int,external_links:int,quotes:int}
	 */
	public static function stats( string $html, string $site_host, array $skip_classes = array() ): array {
		list( , $root ) = Mignuti_Geo_Text::dom( $html );
		self::clean( $root, $skip_classes );
		$text = Mignuti_Geo_Text::squish( (string) $root->textContent );

		$paragraph_words = array();
		foreach ( $root->getElementsByTagName( 'p' ) as $p ) {
			$n = Mignuti_Geo_Text::word_count( (string) $p->textContent );
			if ( $n > 0 ) {
				$paragraph_words[] = $n;
			}
		}
		$lists = 0;
		foreach ( array( 'ul', 'ol', 'dl' ) as $tag ) {
			foreach ( $root->getElementsByTagName( $tag ) as $list ) {
				if ( $list->getElementsByTagName( 'li' )->length >= 2 || 'dl' === $tag ) {
					++$lists;
				}
			}
		}
		$external  = 0;
		$site_host = strtolower( (string) preg_replace( '/^www\./', '', $site_host ) );
		foreach ( $root->getElementsByTagName( 'a' ) as $a ) {
			$href = (string) $a->getAttribute( 'href' );
			if ( ! preg_match( '#^https?://#i', $href ) ) {
				continue;
			}
			$host = strtolower( (string) preg_replace( '/^www\./', '', (string) parse_url( $href, PHP_URL_HOST ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- platform-neutral core.
			if ( '' !== $host && $host !== $site_host && ! str_ends_with( $host, '.' . $site_host ) ) {
				++$external;
			}
		}
		// Facts: numbers, percentages, amounts, dates (tokens containing a digit).
		$facts = preg_match_all( '/(?<![\p{L}\d])\d+(?:[.,:\/]\d+)*\s?(?:%|€|\$|£)?/u', $text );

		return array(
			'words'           => Mignuti_Geo_Text::word_count( $text ),
			'paragraph_words' => $paragraph_words,
			'lists'           => $lists,
			'tables'          => $root->getElementsByTagName( 'table' )->length,
			'facts'           => (int) $facts,
			'external_links'  => $external,
			'quotes'          => $root->getElementsByTagName( 'blockquote' )->length + $root->getElementsByTagName( 'cite' )->length,
		);
	}

	/**
	 * Removes elements that are not content.
	 *
	 * @param DOMElement $root         Root.
	 * @param string[]   $skip_classes Classes.
	 * @return void
	 */
	private static function clean( DOMElement $root, array $skip_classes ): void {
		$remove = array();
		foreach ( $root->getElementsByTagName( '*' ) as $el ) {
			$tag = strtolower( $el->tagName );
			if ( in_array( $tag, self::DROP, true ) || $el->hasAttribute( 'data-geo-skip' ) || $el->hasAttribute( 'hidden' ) ) {
				$remove[] = $el;
				continue;
			}
			if ( $skip_classes && $el->hasAttribute( 'class' ) ) {
				$classes = preg_split( '/\s+/', (string) $el->getAttribute( 'class' ) ) ?: array();
				if ( array_intersect( $classes, $skip_classes ) ) {
					$remove[] = $el;
				}
			}
		}
		foreach ( $remove as $el ) {
			if ( $el->parentNode ) {
				$el->parentNode->removeChild( $el );
			}
		}
	}

	/**
	 * One check result.
	 *
	 * @param string                    $id     Check ID.
	 * @param string                    $group  Group.
	 * @param string                    $status Status.
	 * @param array<string,int|string>  $params Numbers for the message.
	 * @return array{id:string,group:string,status:string,params:array<string,int|string>}
	 */
	private static function check( string $id, string $group, string $status, array $params = array() ): array {
		return array(
			'id'     => $id,
			'group'  => $group,
			'status' => $status,
			'params' => $params,
		);
	}
}
