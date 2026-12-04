<?php
/**
 * Mignuti GEO – TYPO3 extension mignuti_geo.
 *
 * GENERATED copy of plugins/mignuti-geo/includes/core/class-mignuti-geo-schema.php (platform-neutral GEO core, shared with the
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
 * Schema helper.
 */
final class Mignuti_Geo_Schema {

	public const ORG_TYPES = array( 'Organization', 'LocalBusiness', 'Store', 'Restaurant', 'ProfessionalService', 'MedicalBusiness', 'LegalService', 'EducationalOrganization', 'NGO', 'Person' );

	/**
	 * Organization / LocalBusiness / Person.
	 *
	 * @param array<string,mixed> $d name, url, type, logo, description, email, phone, street, zip, city, region, country, same_as (string[]), id.
	 * @return array<string,mixed>
	 */
	public static function organization( array $d ): array {
		$type = in_array( $d['type'] ?? '', self::ORG_TYPES, true ) ? (string) $d['type'] : 'Organization';
		$out  = array(
			'@type' => $type,
			'@id'   => (string) ( $d['id'] ?? ( rtrim( (string) ( $d['url'] ?? '' ), '/' ) . '/#organization' ) ),
			'name'  => (string) ( $d['name'] ?? '' ),
			'url'   => (string) ( $d['url'] ?? '' ),
		);
		if ( ! empty( $d['description'] ) ) {
			$out['description'] = (string) $d['description'];
		}
		if ( ! empty( $d['logo'] ) ) {
			$out['Person' === $type ? 'image' : 'logo'] = (string) $d['logo'];
		}
		if ( ! empty( $d['email'] ) ) {
			$out['email'] = (string) $d['email'];
		}
		if ( ! empty( $d['phone'] ) ) {
			$out['telephone'] = (string) $d['phone'];
		}
		if ( ! empty( $d['street'] ) || ! empty( $d['city'] ) ) {
			$address = array( '@type' => 'PostalAddress' );
			foreach ( array(
				'street'  => 'streetAddress',
				'zip'     => 'postalCode',
				'city'    => 'addressLocality',
				'region'  => 'addressRegion',
				'country' => 'addressCountry',
			) as $key => $prop ) {
				if ( ! empty( $d[ $key ] ) ) {
					$address[ $prop ] = (string) $d[ $key ];
				}
			}
			$out['address'] = $address;
		}
		$same = array_values( array_filter( array_map( 'trim', (array) ( $d['same_as'] ?? array() ) ) ) );
		if ( $same ) {
			$out['sameAs'] = $same;
		}
		return $out;
	}

	/**
	 * WebSite.
	 *
	 * @param string $name     Name.
	 * @param string $url      URL.
	 * @param string $language BCP 47 language.
	 * @param string $org_id   @id of the publisher.
	 * @return array<string,mixed>
	 */
	public static function website( string $name, string $url, string $language, string $org_id ): array {
		return array(
			'@type'      => 'WebSite',
			'@id'        => rtrim( $url, '/' ) . '/#website',
			'name'       => $name,
			'url'        => $url,
			'inLanguage' => $language,
			'publisher'  => array( '@id' => $org_id ),
		);
	}

	/**
	 * Article / BlogPosting.
	 *
	 * @param array<string,mixed> $d url, headline, description, published (ISO 8601), modified, author_name, author_url, image, org_id, language, type, section, words.
	 * @return array<string,mixed>
	 */
	public static function article( array $d ): array {
		$out = array(
			'@type'            => in_array( $d['type'] ?? '', array( 'Article', 'BlogPosting', 'NewsArticle', 'TechArticle' ), true ) ? $d['type'] : 'Article',
			'@id'              => (string) $d['url'] . '#article',
			'mainEntityOfPage' => (string) $d['url'],
			'headline'         => Mignuti_Geo_Text::shorten( (string) ( $d['headline'] ?? '' ), 110 ),
		);
		foreach ( array(
			'description' => 'description',
			'published'   => 'datePublished',
			'modified'    => 'dateModified',
			'language'    => 'inLanguage',
			'section'     => 'articleSection',
		) as $key => $prop ) {
			if ( ! empty( $d[ $key ] ) ) {
				$out[ $prop ] = (string) $d[ $key ];
			}
		}
		if ( ! empty( $d['words'] ) ) {
			$out['wordCount'] = (int) $d['words'];
		}
		if ( ! empty( $d['image'] ) ) {
			$out['image'] = (string) $d['image'];
		}
		if ( ! empty( $d['author_name'] ) ) {
			$author = array(
				'@type' => 'Person',
				'name'  => (string) $d['author_name'],
			);
			if ( ! empty( $d['author_url'] ) ) {
				$author['url'] = (string) $d['author_url'];
			}
			$out['author'] = $author;
		}
		if ( ! empty( $d['org_id'] ) ) {
			$out['publisher'] = array( '@id' => (string) $d['org_id'] );
		}
		return $out;
	}

	/**
	 * FAQPage.
	 *
	 * @param array<int,array{q:string,a:string}> $qas Questions and answers.
	 * @param string                              $url Page URL.
	 * @return array<string,mixed>|null
	 */
	public static function faq_page( array $qas, string $url ): ?array {
		$entities = array();
		foreach ( $qas as $qa ) {
			if ( '' === trim( $qa['q'] ) || '' === trim( $qa['a'] ) ) {
				continue;
			}
			$entities[] = array(
				'@type'          => 'Question',
				'name'           => Mignuti_Geo_Text::squish( $qa['q'] ),
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => Mignuti_Geo_Text::squish( $qa['a'] ),
				),
			);
		}
		if ( ! $entities ) {
			return null;
		}
		return array(
			'@type'      => 'FAQPage',
			'@id'        => $url . '#faq',
			'mainEntity' => $entities,
		);
	}

	/**
	 * BreadcrumbList.
	 *
	 * @param array<int,array{name:string,url:string}> $items From home to the current page.
	 * @param string                                   $url   Page URL.
	 * @return array<string,mixed>|null
	 */
	public static function breadcrumb( array $items, string $url ): ?array {
		if ( count( $items ) < 2 ) {
			return null;
		}
		$list = array();
		foreach ( array_values( $items ) as $i => $item ) {
			$list[] = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => Mignuti_Geo_Text::squish( $item['name'] ),
				'item'     => $item['url'],
			);
		}
		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $url . '#breadcrumb',
			'itemListElement' => $list,
		);
	}

	/**
	 * Wraps nodes into one @graph document.
	 *
	 * @param array<int,array<string,mixed>|null> $nodes Nodes.
	 * @return array<string,mixed>|null
	 */
	public static function graph( array $nodes ): ?array {
		$nodes = array_values( array_filter( $nodes ) );
		if ( ! $nodes ) {
			return null;
		}
		return array(
			'@context' => 'https://schema.org',
			'@graph'   => $nodes,
		);
	}

	/**
	 * schema.org types already present in an HTML document (JSON-LD and microdata).
	 *
	 * @param string $html HTML.
	 * @return string[] Unique type names.
	 */
	public static function detect_types( string $html ): array {
		$types = array();
		if ( preg_match_all( '#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $m ) ) {
			foreach ( $m[1] as $json ) {
				$data = json_decode( html_entity_decode( trim( $json ), ENT_QUOTES, 'UTF-8' ), true );
				if ( is_array( $data ) ) {
					self::collect_types( $data, $types );
				}
			}
		}
		if ( preg_match_all( '#itemtype=["\']https?://schema\.org/([A-Za-z]+)["\']#i', $html, $m ) ) {
			foreach ( $m[1] as $type ) {
				$types[ $type ] = true;
			}
		}
		return array_keys( $types );
	}

	/**
	 * Collects @type values recursively.
	 *
	 * @param array<mixed>        $data  JSON data.
	 * @param array<string,bool>  $types Collected types (by reference).
	 * @return void
	 */
	private static function collect_types( array $data, array &$types ): void {
		foreach ( $data as $key => $value ) {
			if ( '@type' === $key ) {
				foreach ( (array) $value as $type ) {
					if ( is_string( $type ) ) {
						$types[ $type ] = true;
					}
				}
			} elseif ( is_array( $value ) ) {
				self::collect_types( $value, $types );
			}
		}
	}

	/**
	 * Questions with answers from question headings (h2–h4 ending in "?").
	 *
	 * The answer is the text up to the next heading, shortened to $max_chars.
	 *
	 * @param string $html      Content HTML.
	 * @param int    $max_chars Maximum answer length.
	 * @return array<int,array{q:string,a:string}>
	 */
	public static function extract_faq( string $html, int $max_chars = 600 ): array {
		$out = array();
		foreach ( Mignuti_Geo_Analyzer::sections( $html ) as $section ) {
			if ( $section['level'] < 2 || $section['level'] > 4 || ! Mignuti_Geo_Analyzer::is_question( $section['heading'] ) ) {
				continue;
			}
			$answer = Mignuti_Geo_Text::squish( implode( ' ', $section['blocks'] ) );
			if ( '' === $answer ) {
				continue;
			}
			$out[] = array(
				'q' => $section['heading'],
				'a' => Mignuti_Geo_Text::shorten( $answer, $max_chars ),
			);
		}
		return $out;
	}
}
