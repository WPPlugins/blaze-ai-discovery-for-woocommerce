<?php
/**
 * AI Readiness meta box on the WooCommerce product edit screen.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Admin;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Scoring\ScoreStore;

class ProductMetaBox {

	public function register(): void {
		add_action( 'add_meta_boxes', [ $this, 'add_meta_box' ] );
	}

	public function add_meta_box(): void {
		add_meta_box(
			'blazeaid-readiness',
			__( 'AI Readiness', 'blaze-ai-discovery-for-woocommerce' ),
			[ $this, 'render' ],
			'product',
			'side',
			'default'
		);
	}

	/**
	 * Render the meta box content.
	 *
	 * @param \WP_Post $post The post object.
	 */
	public function render( \WP_Post $post ): void {
		$score = ScoreStore::get( $post->ID );

		if ( ! $score ) {
			echo '<p style="color:#757575;margin:0;">';
			echo esc_html__( 'Not yet scored. Save the product to generate a score.', 'blaze-ai-discovery-for-woocommerce' );
			echo '</p>';
			return;
		}

		$total  = (int) $score->total_score;
		$issues = json_decode( $score->issues ?? '[]', true ) ?: [];

		// Score color.
		if ( $total >= 70 ) {
			$color = '#00a32a';
			$bg    = '#d4edda';
		} elseif ( $total >= 40 ) {
			$color = '#856404';
			$bg    = '#fff3cd';
		} else {
			$color = '#721c24';
			$bg    = '#f8d7da';
		}

		// Score display.
		printf(
			'<div style="text-align:center;margin-bottom:12px;">
				<div style="display:inline-flex;align-items:center;justify-content:center;width:64px;height:64px;border-radius:50%%;background:%s;color:%s;font-size:28px;font-weight:700;">%d</div>
				<p style="margin:6px 0 0;color:#757575;font-size:12px;">%s</p>
			</div>',
			esc_attr( $bg ),
			esc_attr( $color ),
			absint( $total ),
			esc_html__( 'out of 100', 'blaze-ai-discovery-for-woocommerce' )
		);

		// Criterion breakdown.
		$criteria = [
			'title_score'       => [ 'Title', 15 ],
			'description_score' => [ 'Description', 15 ],
			'image_score'       => [ 'Images', 10 ],
			'brand_score'       => [ 'Brand', 10 ],
			'category_score'    => [ 'Category', 10 ],
			'attributes_score'  => [ 'Attributes', 15 ],
			'price_score'       => [ 'Price', 5 ],
			'identifier_score'  => [ 'Identifiers', 10 ],
			'rating_score'      => [ 'Reviews', 5 ],
			'policy_score'      => [ 'Policies', 5 ],
		];

		echo '<div style="display:flex;flex-wrap:wrap;gap:4px;margin-bottom:12px;">';
		foreach ( $criteria as $key => $info ) {
			$val = (int) ( $score->$key ?? 0 );
			$max = $info[1];
			$pct = $max > 0 ? round( ( $val / $max ) * 100 ) : 0;

			if ( $pct >= 80 ) {
				$chip_bg    = '#d4edda';
				$chip_color = '#155724';
			} elseif ( $pct >= 40 ) {
				$chip_bg    = '#fff3cd';
				$chip_color = '#856404';
			} else {
				$chip_bg    = '#f8d7da';
				$chip_color = '#721c24';
			}

			printf(
				'<span style="font-size:11px;padding:2px 6px;border-radius:3px;background:%s;color:%s;">%s %d/%d</span>',
				esc_attr( $chip_bg ),
				esc_attr( $chip_color ),
				esc_html( $info[0] ),
				absint( $val ),
				absint( $max )
			);
		}
		echo '</div>';

		// Issues list.
		$warnings_errors = array_filter( $issues, static function ( $i ) {
			return in_array( $i['severity'] ?? '', [ 'error', 'warning' ], true );
		} );

		if ( ! empty( $warnings_errors ) ) {
			echo '<div style="border-top:1px solid #eee;padding-top:10px;">';
			printf(
				'<p style="font-weight:600;font-size:12px;margin:0 0 8px;">%s</p>',
				esc_html__( 'Issues to fix:', 'blaze-ai-discovery-for-woocommerce' )
			);

			foreach ( $warnings_errors as $issue ) {
				$is_error  = 'error' === ( $issue['severity'] ?? '' );
				$sev_color = $is_error ? '#721c24' : '#856404';

				echo '<div style="display:flex;gap:6px;align-items:flex-start;margin-bottom:6px;font-size:12px;">';
				printf( '<span style="color:%s;flex-shrink:0;">', esc_attr( $sev_color ) );
				echo $is_error ? '&#10007;' : '&#9888;';
				echo '</span>';
				printf( '<span style="color:#333;">%s</span>', esc_html( $issue['message'] ?? '' ) );
				echo '</div>';
			}

			echo '</div>';
		}

		// Info-level suggestions (collapsed).
		$infos = array_filter( $issues, static function ( $i ) {
			return 'info' === ( $i['severity'] ?? '' );
		} );

		if ( ! empty( $infos ) ) {
			echo '<details style="border-top:1px solid #eee;padding-top:10px;margin-top:8px;">';
			printf(
				'<summary style="font-size:12px;color:#757575;cursor:pointer;">%s (%d)</summary>',
				esc_html__( 'Suggestions', 'blaze-ai-discovery-for-woocommerce' ),
				count( $infos )
			);
			echo '<div style="margin-top:6px;">';

			foreach ( $infos as $issue ) {
				printf(
					'<div style="display:flex;gap:6px;align-items:flex-start;margin-bottom:6px;font-size:12px;">
						<span style="color:#004085;flex-shrink:0;">&#8505;</span>
						<span style="color:#555;">%s</span>
					</div>',
					esc_html( $issue['message'] ?? '' )
				);
			}

			echo '</div></details>';
		}

		// Last calculated.
		printf(
			'<p style="margin:10px 0 0;font-size:11px;color:#999;">%s %s</p>',
			esc_html__( 'Last scored:', 'blaze-ai-discovery-for-woocommerce' ),
			esc_html( $score->calculated_at ?? '' )
		);
	}
}
