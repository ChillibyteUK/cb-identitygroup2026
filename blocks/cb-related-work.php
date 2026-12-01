<?php
/**
 * Block template for CB Related Work.
 *
 * Shows related case studies by the current page's service. If the
 * "Theme Filter" field is set, results are always additionally filtered to
 * that theme term - this replaces what used to be separate
 * cb-related-work-expo/cb-related-work-sports blocks, each hardcoding a
 * different theme term with otherwise near-identical query logic.
 *
 * @package cb-identitygroup2026
 */

defined( 'ABSPATH' ) || exit;

// Block ID.
$block_id = $block['id'] ?? '';

$theme_filter = get_field( 'theme_filter' );

// Max number of case studies to show (default 2).
$limit = (int) get_field( 'limit' );
if ( $limit < 1 ) {
	$limit = 2;
}

// Get service terms from current post. The "service" taxonomy is
// identity-specific and may not be registered on every site this block is
// now available on, so treat a WP_Error (invalid taxonomy) the same as "none".
$services = wp_get_post_terms( get_the_ID(), 'service' );
if ( is_wp_error( $services ) ) {
	$services = array();
}

$pretitle         = 'Related';
$pretitle_padding = 'pt-4 pb-3';

// If no service terms, try to derive from page slug (for service description pages).
if ( empty( $services ) && is_page() ) {
	$page_slug          = get_post_field( 'post_name', get_the_ID() );
	$maybe_service_term = get_term_by( 'slug', $page_slug, 'service' );
	$pretitle           = get_the_title( get_the_ID() );
	$pretitle_padding   = 'pt-2 pb-1';
	if ( ! $maybe_service_term || is_wp_error( $maybe_service_term ) ) {
		$all_terms = get_terms( array( 'taxonomy' => 'service', 'hide_empty' => false ) );
		if ( ! is_wp_error( $all_terms ) ) {
			foreach ( $all_terms as $term ) {
				if ( $term->slug === $page_slug ) {
					$maybe_service_term = $term;
					break;
				}
			}
		}
	}
}

// Dynamically determine the service term for this page.
$service_id = null;
if ( ! empty( $services ) ) {
	$yoast_primary_id = get_post_meta( get_the_ID(), '_yoast_wpseo_primary_service', true );
	if ( $yoast_primary_id ) {
		foreach ( $services as $service ) {
			if ( intval( $service->term_id ) === intval( $yoast_primary_id ) ) {
				$service_id = intval( $yoast_primary_id );
				break;
			}
		}
	}
	if ( ! $service_id ) {
		$service_id = intval( $services[0]->term_id );
	}
} elseif ( is_page() ) {
	$page_slug          = get_post_field( 'post_name', get_the_ID() );
	$maybe_service_term = get_term_by( 'slug', $page_slug, 'service' );
	if ( ! $maybe_service_term || is_wp_error( $maybe_service_term ) ) {
		$all_terms = get_terms( array( 'taxonomy' => 'service', 'hide_empty' => false ) );
		if ( ! is_wp_error( $all_terms ) ) {
			foreach ( $all_terms as $term ) {
				if ( $term->slug === $page_slug ) {
					$maybe_service_term = $term;
					break;
				}
			}
		}
	}
	if ( $maybe_service_term && ! is_wp_error( $maybe_service_term ) ) {
		$service_id = intval( $maybe_service_term->term_id );
	}
}

// Without a theme filter, this block requires a service to run at all
// (its original behaviour). With one, the theme filter alone is enough.
if ( ! $theme_filter && ! $service_id ) {
	return;
}

$posts = array();

// 1. Get up to $limit posts where Yoast primary service matches (only if service exists),
// additionally filtered to the theme if one is set.
if ( $service_id ) {
	$yoast_query_args = array(
		'post_type'      => 'case_study',
		'posts_per_page' => $limit,
		'orderby'        => 'date',
		'order'          => 'DESC',
		'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			array(
				'key'     => '_yoast_wpseo_primary_service',
				'value'   => $service_id,
				'compare' => '=',
			),
		),
		'post__not_in'   => array( get_the_ID() ),
	);
	if ( $theme_filter ) {
		$yoast_query_args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			array(
				'taxonomy' => 'theme',
				'field'    => 'term_id',
				'terms'    => $theme_filter,
			),
		);
	}
	$yoast_query = new WP_Query( $yoast_query_args );
	if ( $yoast_query->have_posts() ) {
		while ( $yoast_query->have_posts() ) {
			$yoast_query->the_post();
			$posts[] = get_the_ID();
		}
		wp_reset_postdata();
	}
}

// 2. If less than the limit, fill with posts assigned to the service and/or theme via taxonomy.
if ( count( $posts ) < $limit && ( $service_id || $theme_filter ) ) {
	$remaining = $limit - count( $posts );
	$tax_query = array();
	if ( $theme_filter ) {
		$tax_query[] = array(
			'taxonomy' => 'theme',
			'field'    => 'term_id',
			'terms'    => $theme_filter,
		);
	}
	if ( $service_id ) {
		$tax_query[] = array(
			'taxonomy' => 'service',
			'field'    => 'term_id',
			'terms'    => $service_id,
		);
	}
	$fill_query = new WP_Query(
		array(
			'post_type'      => 'case_study',
			'posts_per_page' => $remaining,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'tax_query'      => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			'post__not_in'   => array_merge( array( get_the_ID() ), $posts ),
		)
	);
	if ( $fill_query->have_posts() ) {
		while ( $fill_query->have_posts() ) {
			$fill_query->the_post();
			$posts[] = get_the_ID();
		}
		wp_reset_postdata();
	}
}

// 3. If still less than the limit, top up with the most recent case studies
// (any service/theme), excluding the current post and anything already picked.
if ( count( $posts ) < $limit ) {
	$recent_query = new WP_Query(
		array(
			'post_type'      => 'case_study',
			'posts_per_page' => $limit - count( $posts ),
			'orderby'        => 'date',
			'order'          => 'DESC',
			'post__not_in'   => array_merge( array( get_the_ID() ), $posts ),
			'fields'         => 'ids',
		)
	);
	$posts        = array_merge( $posts, $recent_query->posts );
}

if ( ! empty( $posts ) ) {
	?>
<section id="<?php echo esc_attr( $block_id ); ?>" class="cb-related-work">
	<div class="cb-related-work__pre-title">
		<div class="id-container <?= esc_attr( $pretitle_padding ); ?> px-4 px-md-5">
			<?= esc_html( $pretitle ); ?> Work
		</div>
	</div>
	<div class="id-container">
		<div class="row g-2">
	<?php
	foreach ( $posts as $post_id ) {
		setup_postdata( get_post( $post_id ) );
		?>
			<div class="col-md-6">
				<a href="<?= esc_url( get_the_permalink( $post_id ) ); ?>" class="cb-related-work__card">
					<?= get_work_image( $post_id, 'cb-related-work__image' ); ?>
					<div class="cb-related-work__content px-4 px-md-5">
						<div class="cb-related-work__title">
							<?php
							echo esc_html( get_the_title( $post_id ) );
							// currentColor-based - inherits __title's own
							// white colour (same visual result as arrow-wh.svg).
							echo cb_sanitise_svg( get_stylesheet_directory() . '/img/arrow-n600.svg', 'cb-featured-work__arrow', 23, 21 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							?>
						</div>
						<div class="cb-related-work__desc">
							<?php
							$subtitle = cb_get_case_study_subtitle( $post_id );
							if ( $subtitle ) {
								echo esc_html( $subtitle );
							} else {
								echo wp_kses_post( wp_trim_words( get_the_excerpt( $post_id ), 18, '...' ) );
							}
							?>
						</div>
					</div>
				</a>
			</div>
		<?php
	}
	wp_reset_postdata();
	?>
		</div>
	</div>
</section>
	<?php
}
