<?php
/**
 * Mignuti GEO – TYPO3 extension mignuti_geo.
 *
 * GENERATED copy of plugins/mignuti-geo/includes/core/class-mignuti-geo-markdown.php (platform-neutral GEO core, shared with the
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
 * HTML → Markdown.
 */
final class Mignuti_Geo_Markdown {

	/**
	 * Placeholder for <br> (Unicode private use character U+E000). convert() turns it into a Markdown hard
	 * break (backslash + newline), so inline() and the whitespace clean-up keep it; headings, link texts and
	 * table cells get a space instead.
	 */
	private const BR = "\u{E000}";

	private const DROP = array( 'script', 'style', 'noscript', 'template', 'form', 'input', 'select', 'textarea', 'button', 'iframe', 'object', 'embed', 'svg', 'canvas', 'nav', 'video', 'audio', 'source', 'track', 'map', 'dialog' );

	/**
	 * Base URL for relative links.
	 *
	 * @var string
	 */
	private string $base;

	/**
	 * Classes whose elements are skipped.
	 *
	 * @var string[]
	 */
	private array $skip_classes;

	/**
	 * Include images as ![alt](src).
	 *
	 * @var bool
	 */
	private bool $images;

	/**
	 * Constructor.
	 *
	 * @param string   $base_url     Absolute base URL (scheme + host) for relative links.
	 * @param string[] $skip_classes Class names to skip.
	 * @param bool     $images       Keep images.
	 */
	public function __construct( string $base_url = '', array $skip_classes = array(), bool $images = true ) {
		$this->base         = rtrim( $base_url, '/' );
		$this->skip_classes = $skip_classes;
		$this->images       = $images;
	}

	/**
	 * Converts an HTML fragment.
	 *
	 * @param string $html HTML.
	 * @return string Markdown.
	 */
	public function convert( string $html ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}
		list( , $root ) = Mignuti_Geo_Text::dom( $html );
		$md             = $this->children( $root, 0 );
		// Line breaks (<br>): none at the start or end of a block, several in a row count once.
		$md = (string) preg_replace( '/[ \t]*' . self::BR . '[ \t]*/u', self::BR, $md );
		$md = (string) preg_replace( '/' . self::BR . '+(?=\n|$)/u', '', $md );
		$md = (string) preg_replace( '/(^|\n)' . self::BR . '+/u', '$1', $md );
		$md = (string) preg_replace( '/' . self::BR . '+/u', "\\\n", $md );
		$md             = (string) preg_replace( "/[ \t]+\n/", "\n", $md );
		$md             = (string) preg_replace( "/\n{3,}/", "\n\n", $md );
		return trim( $md ) . "\n";
	}

	/**
	 * Converts all children of a node.
	 *
	 * @param DOMNode $node  Node.
	 * @param int     $depth List depth.
	 * @return string
	 */
	private function children( DOMNode $node, int $depth ): string {
		$out = '';
		foreach ( $node->childNodes as $child ) {
			$out .= $this->node( $child, $depth );
		}
		return $out;
	}

	/**
	 * Inline content of a node on one line.
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private function inline( DOMNode $node ): string {
		$text = $this->children( $node, 0 );
		$text = str_replace( "\n\n", "\n", $text );
		return trim( (string) preg_replace( '/[ \t]*\n[ \t]*/', ' ', $text ) );
	}

	/**
	 * Inline content without line breaks (headings, link texts, table cells).
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private function flat( DOMNode $node ): string {
		return trim( (string) preg_replace( '/\s*' . self::BR . '+\s*/u', ' ', $this->inline( $node ) ) );
	}

	/**
	 * Converts one node.
	 *
	 * @param DOMNode $node  Node.
	 * @param int     $depth List depth.
	 * @return string
	 */
	private function node( DOMNode $node, int $depth ): string {
		if ( XML_TEXT_NODE === $node->nodeType ) {
			$text = (string) preg_replace( '/\s+/u', ' ', str_replace( "\xC2\xA0", ' ', (string) $node->nodeValue ) );
			return $this->escape( $text );
		}
		if ( ! $node instanceof DOMElement ) {
			return '';
		}
		$tag = strtolower( $node->tagName );
		if ( in_array( $tag, self::DROP, true ) || $this->skipped( $node ) ) {
			return '';
		}
		switch ( $tag ) {
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				$text = $this->flat( $node );
				return '' === $text ? '' : "\n\n" . str_repeat( '#', (int) $tag[1] ) . ' ' . $text . "\n\n";
			case 'p':
				$text = $this->inline( $node );
				return '' === $text ? '' : "\n\n" . $text . "\n\n";
			case 'br':
				return self::BR;
			case 'hr':
				return "\n\n---\n\n";
			case 'strong':
			case 'b':
				$text = $this->inline( $node );
				return '' === $text ? '' : '**' . $text . '**';
			case 'em':
			case 'i':
				$text = $this->inline( $node );
				return '' === $text ? '' : '*' . $text . '*';
			case 'code':
				if ( $node->parentNode instanceof DOMElement && 'pre' === strtolower( $node->parentNode->tagName ) ) {
					return (string) $node->textContent;
				}
				return '`' . str_replace( '`', '', (string) $node->textContent ) . '`';
			case 'pre':
				return "\n\n```\n" . rtrim( (string) $node->textContent ) . "\n```\n\n";
			case 'blockquote':
				$inner = trim( $this->children( $node, $depth ) );
				if ( '' === $inner ) {
					return '';
				}
				$lines = explode( "\n", $inner );
				return "\n\n" . implode(
					"\n",
					array_map(
						static function ( string $l ): string {
							return rtrim( '> ' . $l );
						},
						$lines
					)
				) . "\n\n";
			case 'ul':
			case 'ol':
				return $this->lst( $node, $depth, 'ol' === $tag );
			case 'a':
				$text = $this->flat( $node );
				$href = $this->url( (string) $node->getAttribute( 'href' ) );
				if ( '' === $text ) {
					return '';
				}
				if ( '' === $href || str_starts_with( $href, '#' ) || str_starts_with( strtolower( $href ), 'javascript:' ) ) {
					return $text;
				}
				return '[' . $text . '](' . $href . ')';
			case 'img':
				if ( ! $this->images ) {
					return '';
				}
				$alt = Mignuti_Geo_Text::squish( (string) $node->getAttribute( 'alt' ) );
				$src = $this->url( (string) $node->getAttribute( 'src' ) );
				if ( '' === $alt || '' === $src || str_starts_with( $src, 'data:' ) ) {
					return '';
				}
				return '![' . $this->escape( $alt ) . '](' . $src . ')';
			case 'figcaption':
				$text = $this->inline( $node );
				return '' === $text ? '' : "\n\n*" . $text . "*\n\n";
			case 'table':
				return $this->table( $node );
			case 'dt':
				$text = $this->inline( $node );
				return '' === $text ? '' : "\n\n**" . $text . "**\n";
			case 'dd':
				$text = $this->inline( $node );
				return '' === $text ? '' : ': ' . $text . "\n";
			case 'div':
			case 'section':
			case 'article':
			case 'main':
			case 'header':
			case 'footer':
			case 'aside':
			case 'figure':
			case 'details':
			case 'summary':
			case 'dl':
				return "\n\n" . $this->children( $node, $depth ) . "\n\n";
			default:
				return $this->children( $node, $depth );
		}
	}

	/**
	 * List.
	 *
	 * @param DOMElement $node    List element.
	 * @param int        $depth   Depth.
	 * @param bool       $ordered Ordered list.
	 * @return string
	 */
	private function lst( DOMElement $node, int $depth, bool $ordered ): string {
		$out    = '';
		$number = 1;
		$indent = str_repeat( '  ', $depth );
		foreach ( $node->childNodes as $item ) {
			if ( ! $item instanceof DOMElement || 'li' !== strtolower( $item->tagName ) ) {
				continue;
			}
			$own    = '';
			$nested = '';
			foreach ( $item->childNodes as $child ) {
				if ( $child instanceof DOMElement && in_array( strtolower( $child->tagName ), array( 'ul', 'ol' ), true ) ) {
					$nested .= $this->lst( $child, $depth + 1, 'ol' === strtolower( $child->tagName ) );
				} else {
					$own .= $this->node( $child, $depth + 1 );
				}
			}
			$own = trim( (string) preg_replace( '/\s*\n\s*/', ' ', $own ) );
			if ( '' === $own && '' === $nested ) {
				continue;
			}
			$marker = $ordered ? ( $number++ ) . '.' : '-';
			$out   .= $indent . $marker . ' ' . $own . "\n" . $nested;
		}
		return 0 === $depth ? "\n\n" . $out . "\n" : $out;
	}

	/**
	 * Table as GitHub-flavoured Markdown.
	 *
	 * @param DOMElement $table Table.
	 * @return string
	 */
	private function table( DOMElement $table ): string {
		$rows = array();
		foreach ( $table->getElementsByTagName( 'tr' ) as $tr ) {
			$cells = array();
			foreach ( $tr->childNodes as $cell ) {
				if ( $cell instanceof DOMElement && in_array( strtolower( $cell->tagName ), array( 'td', 'th' ), true ) ) {
					$cells[] = str_replace( '|', '\|', $this->flat( $cell ) );
				}
			}
			if ( $cells ) {
				$rows[] = $cells;
			}
		}
		if ( ! $rows ) {
			return '';
		}
		$cols = max( array_map( 'count', $rows ) );
		$out  = "\n\n";
		foreach ( $rows as $i => $cells ) {
			$cells = array_pad( $cells, $cols, '' );
			$out  .= '| ' . implode( ' | ', $cells ) . " |\n";
			if ( 0 === $i ) {
				$out .= '|' . str_repeat( ' --- |', $cols ) . "\n";
			}
		}
		$caption = $table->getElementsByTagName( 'caption' )->item( 0 );
		if ( $caption ) {
			$out = "\n\n*" . Mignuti_Geo_Text::squish( (string) $caption->textContent ) . '*' . $out;
		}
		return $out . "\n";
	}

	/**
	 * Whether an element is skipped.
	 *
	 * @param DOMElement $node Element.
	 * @return bool
	 */
	private function skipped( DOMElement $node ): bool {
		if ( $node->hasAttribute( 'data-geo-skip' ) || $node->hasAttribute( 'hidden' ) || 'true' === $node->getAttribute( 'aria-hidden' ) ) {
			return true;
		}
		if ( ! $this->skip_classes || ! $node->hasAttribute( 'class' ) ) {
			return false;
		}
		$classes = preg_split( '/\s+/', (string) $node->getAttribute( 'class' ) ) ?: array();
		return (bool) array_intersect( $classes, $this->skip_classes );
	}

	/**
	 * Absolute URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url || preg_match( '#^[a-z][a-z0-9+.-]*:#i', $url ) || str_starts_with( $url, '#' ) ) {
			return str_replace( array( ' ', ')' ), array( '%20', '%29' ), $url );
		}
		if ( str_starts_with( $url, '//' ) ) {
			return 'https:' . $url;
		}
		if ( '' !== $this->base && str_starts_with( $url, '/' ) ) {
			$url = $this->base . $url;
		}
		return str_replace( array( ' ', ')' ), array( '%20', '%29' ), $url );
	}

	/**
	 * Escapes Markdown control characters in text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function escape( string $text ): string {
		return (string) preg_replace( '/([\\\\`*_\[\]])/', '\\\\$1', $text );
	}
}
