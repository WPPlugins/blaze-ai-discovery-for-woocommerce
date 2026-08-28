<?php
/**
 * Sanitises a cloud display payload before it is cached or rendered.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Whitelists the display-payload contract (docs/api/visibility.md): only known
 * keys survive, unknown block types are dropped, plain strings are reduced to
 * text (tags stripped, entities decoded — React escapes them on render), the
 * html of a text block goes through wp_kses with a tiny allowlist, URLs must
 * be https and numbers are cast.
 */
final class PayloadSanitizer {

	public const ALLOWED_HTML = [
		'a'      => [
			'href'   => true,
			'rel'    => true,
			'target' => true,
		],
		'strong' => [],
		'em'     => [],
		'p'      => [],
		'br'     => [],
	];

	private const NOTICE_LEVELS = [ 'info', 'warning', 'error' ];

	/**
	 * @param array $payload Decoded response body.
	 * @return array Sanitised payload with exactly the contract's top-level keys.
	 */
	public static function sanitize( array $payload ): array {
		return [
			'version'      => (int) ( $payload['version'] ?? 1 ),
			'ttl'          => max( 0, (int) ( $payload['ttl'] ?? 0 ) ),
			'generated_at' => self::text( $payload['generated_at'] ?? '' ),
			'period'       => self::period( $payload['period'] ?? null ),
			'notices'      => self::notices( $payload['notices'] ?? [] ),
			'sections'     => self::sections( $payload['sections'] ?? [] ),
		];
	}

	/**
	 * @param array $notices Raw notices list.
	 * @return array<int, array{level: string, text: string, link?: array{label: string, url: string}}>
	 */
	public static function notices( $notices ): array {
		if ( ! is_array( $notices ) ) {
			return [];
		}

		$out = [];
		foreach ( $notices as $notice ) {
			if ( ! is_array( $notice ) ) {
				continue;
			}

			$level = isset( $notice['level'] ) && is_string( $notice['level'] ) ? strtolower( $notice['level'] ) : 'info';
			$clean = [
				'level' => in_array( $level, self::NOTICE_LEVELS, true ) ? $level : 'info',
				'text'  => self::text( $notice['text'] ?? '' ),
			];

			if ( isset( $notice['link'] ) && is_array( $notice['link'] ) ) {
				$url = self::url( $notice['link']['url'] ?? null );
				if ( null !== $url ) {
					$clean['link'] = [
						'label' => self::text( $notice['link']['label'] ?? '' ),
						'url'   => $url,
					];
				}
			}

			$out[] = $clean;
		}

		return $out;
	}

	/**
	 * @param mixed $period Raw period object.
	 */
	private static function period( $period ): ?array {
		if ( ! is_array( $period ) ) {
			return null;
		}

		return [
			'label' => self::text( $period['label'] ?? '' ),
			'start' => self::text( $period['start'] ?? '' ),
			'end'   => self::text( $period['end'] ?? '' ),
		];
	}

	/**
	 * @param mixed $sections Raw sections list.
	 */
	private static function sections( $sections ): array {
		if ( ! is_array( $sections ) ) {
			return [];
		}

		$out = [];
		foreach ( $sections as $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}

			$blocks = [];
			foreach ( ( isset( $section['blocks'] ) && is_array( $section['blocks'] ) ) ? $section['blocks'] : [] as $block ) {
				$clean = self::block( $block );
				if ( null !== $clean ) {
					$blocks[] = $clean;
				}
			}

			$out[] = [
				'id'     => self::text( $section['id'] ?? '' ),
				'title'  => self::text( $section['title'] ?? '' ),
				'blocks' => $blocks,
			];
		}

		return $out;
	}

	/**
	 * @param mixed $block Raw block.
	 * @return array|null Null when the block type is unknown.
	 */
	private static function block( $block ): ?array {
		if ( ! is_array( $block ) || ! isset( $block['type'] ) || ! is_string( $block['type'] ) ) {
			return null;
		}

		switch ( $block['type'] ) {
			case 'stat':
				return [
					'type'        => 'stat',
					'label'       => self::text( $block['label'] ?? '' ),
					'value'       => self::number( $block['value'] ?? 0 ) ?? 0,
					'delta'       => self::number( $block['delta'] ?? null ),
					'delta_label' => self::text( $block['delta_label'] ?? '' ),
				];

			case 'table':
				$columns = [];
				foreach ( self::list_of( $block['columns'] ?? [] ) as $column ) {
					$columns[] = self::text( $column );
				}
				$rows = [];
				foreach ( self::list_of( $block['rows'] ?? [] ) as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$rows[] = array_map( [ self::class, 'cell' ], array_values( $row ) );
				}
				return [
					'type'    => 'table',
					'columns' => $columns,
					'rows'    => $rows,
				];

			case 'list':
				$items = [];
				foreach ( self::list_of( $block['items'] ?? [] ) as $item ) {
					if ( ! is_array( $item ) ) {
						continue;
					}
					$clean = [ 'text' => self::text( $item['text'] ?? '' ) ];
					$url   = self::url( $item['url'] ?? null );
					if ( null !== $url ) {
						$clean['url'] = $url;
					}
					$items[] = $clean;
				}
				return [
					'type'  => 'list',
					'items' => $items,
				];

			case 'chips':
				$items = [];
				foreach ( self::list_of( $block['items'] ?? [] ) as $item ) {
					if ( ! is_array( $item ) ) {
						continue;
					}
					$items[] = [
						'label'  => self::text( $item['label'] ?? '' ),
						'status' => self::text( $item['status'] ?? '' ),
					];
				}
				return [
					'type'  => 'chips',
					'items' => $items,
				];

			case 'text':
				return [
					'type' => 'text',
					'html' => self::html( $block['html'] ?? '' ),
				];
		}

		return null;
	}

	/**
	 * Plain string fields (labels, cells, list text, chip labels, notice text,
	 * section titles, period label). Tags are stripped and entities decoded
	 * so the value is the literal text; the admin app renders it as a React
	 * text node, which escapes on output. Running wp_kses here instead would
	 * normalise "&" to "&amp;" and React would re-escape it, showing
	 * "Home &amp; Garden".
	 *
	 * @param mixed $value Raw value.
	 */
	private static function text( $value ): string {
		if ( is_int( $value ) || is_float( $value ) ) {
			$value = (string) $value;
		}
		if ( ! is_string( $value ) ) {
			return '';
		}
		return html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * The html field of a text block, the one string rendered as markup:
	 * wp_kses with the contract allowlist, then every surviving anchor is
	 * normalised to the contract's https-only, rel=noopener rendering rule.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function html( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = wp_kses( $value, self::ALLOWED_HTML, [ 'https' ] );
		return self::sanitize_anchors( $value );
	}

	/**
	 * Links are opened with rel=noopener per the contract's rendering rules:
	 * an anchor with no https href collapses to its inner text (both its
	 * opening and closing tag are dropped), otherwise it is rewritten to
	 * carry only the canonical href/target/rel attributes. Any anchor tag
	 * left without a partner is removed so no orphaned <a> or </a> survives.
	 * wp_kses has already removed NUL bytes, so "\0" is free for placeholders.
	 *
	 * @param string $html Kses-sanitised HTML.
	 */
	private static function sanitize_anchors( string $html ): string {
		$kept = [];
		$html = str_replace( "\0", '', $html );

		// Matched <a>…</a> pairs: https ones become placeholders (restored
		// below, so the orphan sweep cannot touch them), the rest collapse to
		// their inner text. The inner text never holds a complete pair (the
		// match stops at the first </a>), so any <a …> inside it is an orphan.
		$html = (string) preg_replace_callback(
			'#<a\b[^>]*>(.*?)</a>#is',
			static function ( array $m ) use ( &$kept ): string {
				$inner = (string) preg_replace( '#<a\b[^>]*>#i', '', $m[1] );
				if ( preg_match( '#\bhref\s*=\s*(["\'])(https://[^"\']*)\1#i', $m[0], $hm ) ) {
					$kept[] = '<a href="' . $hm[2] . '" target="_blank" rel="noopener noreferrer">' . $inner . '</a>';
					return "\0" . ( count( $kept ) - 1 ) . "\0";
				}
				return $inner;
			},
			$html
		);

		// Whatever <a …> or </a> is still here has no partner.
		$html = (string) preg_replace( '#<a\b[^>]*>|</a>#i', '', $html );

		return (string) preg_replace_callback(
			'#\0(\d+)\0#',
			static function ( array $m ) use ( $kept ): string {
				return $kept[ (int) $m[1] ] ?? '';
			},
			$html
		);
	}

	/**
	 * Table cells keep numbers as numbers; everything else becomes sanitised text.
	 *
	 * @param mixed $value Raw cell.
	 * @return int|float|string
	 */
	private static function cell( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) && is_numeric( $value ) ) {
			return $value + 0;
		}
		return self::text( $value );
	}

	/**
	 * @param mixed $value Raw number.
	 * @return int|float|null Null when not numeric.
	 */
	private static function number( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) && is_numeric( $value ) ) {
			return $value + 0;
		}
		return null;
	}

	/**
	 * @param mixed $value Raw URL.
	 * @return string|null Null unless a well-formed https URL.
	 */
	private static function url( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$url = esc_url_raw( trim( $value ) );
		if ( '' === $url || 0 !== stripos( $url, 'https://' ) ) {
			return null;
		}
		return $url;
	}

	/**
	 * @param mixed $value Raw list.
	 */
	private static function list_of( $value ): array {
		return is_array( $value ) ? array_values( $value ) : [];
	}
}
