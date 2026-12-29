<?php
/**
 * Project archive navigation and shared Query Loop.
 *
 * @package Tufte_Projects
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep the original 50-card page size while letting WordPress filter the
 * main query by term and handle canonical pagination.
 *
 * @param WP_Query $query Query about to run.
 */
function tufte_projects_archive_page_size( WP_Query $query ): void {
	if ( ! is_admin() && $query->is_main_query() && ! $query->is_feed()
		&& ( $query->is_post_type_archive( 'project' ) || $query->is_tax( 'project_type' ) )
	) {
		$query->set( 'posts_per_page', 50 );
	}
}
add_action( 'pre_get_posts', 'tufte_projects_archive_page_size' );

/**
 * Keep custom term labels as entered. Use plurals for the common singular
 * labels without changing the taxonomy or the eyebrow on each card.
 *
 * @param string $name Project type name.
 * @return string
 */
function tufte_projects_archive_label( string $name ): string {
	$labels = array(
		'Theme'  => __( 'Themes', 'tufte-projects' ),
		'Plugin' => __( 'Plugins', 'tufte-projects' ),
		'App'    => __( 'Apps', 'tufte-projects' ),
	);
	return $labels[ $name ] ?? $name;
}

/**
 * Render ordinary archive links, usable with a keyboard or without JS.
 *
 * @param array $links  Keyed by term ID, with zero for all projects.
 * @param int   $active Current term ID, or zero.
 * @return string
 */
function tufte_projects_archive_links( array $links, int $active ): string {
	if ( count( $links ) < 2 ) {
		return '';
	}
	$html = '<nav class="alignwide tufte-project-filters" aria-label="' . esc_attr__( 'Project types', 'tufte-projects' ) . '">';
	foreach ( $links as $id => $item ) {
		$html .= sprintf(
			'<a href="%1$s"%2$s>%3$s <span>%4$s</span></a>',
			esc_url( $item['url'] ),
			$id === $active ? ' aria-current="page"' : '',
			esc_html( $item['label'] ),
			esc_html( number_format_i18n( $item['count'] ) )
		);
	}
	return $html . '</nav>';
}

/**
 * Scope the navigation to the shared archive loop. Term links come from
 * WordPress, so changing a slug or adding a type needs no template edit.
 *
 * @param string $content Rendered Query Loop.
 * @param array  $block   Parsed block.
 * @return string
 */
function tufte_projects_filter_archive_query( string $content, array $block ): string {
	$classes = explode( ' ', $block['attrs']['className'] ?? '' );
	if ( ! in_array( 'tufte-project-query', $classes, true ) || ! ( is_post_type_archive( 'project' ) || is_tax( 'project_type' ) ) ) {
		return $content;
	}

	$terms = get_terms(
		array(
			'taxonomy'   => 'project_type',
			'hide_empty' => true,
			'orderby'    => 'count',
			'order'      => 'DESC',
		)
	);
	$all   = get_post_type_archive_link( 'project' );
	if ( ! $all || is_wp_error( $terms ) || ! $terms ) {
		return $content;
	}

	$links = array(
		0 => array(
			'url'   => $all,
			'label' => __( 'All', 'tufte-projects' ),
			'count' => (int) wp_count_posts( 'project' )->publish,
		),
	);
	foreach ( $terms as $term ) {
		$url = get_term_link( $term );
		if ( ! is_wp_error( $url ) ) {
			$links[ $term->term_id ] = array(
				'url'   => $url,
				'label' => tufte_projects_archive_label( $term->name ),
				'count' => (int) $term->count,
			);
		}
	}

	return tufte_projects_archive_links( $links, is_tax( 'project_type' ) ? get_queried_object_id() : 0 ) . $content;
}
add_filter( 'render_block_core/query', 'tufte_projects_filter_archive_query', 10, 2 );

/**
 * Load the filters and card image styles only on the two archive views.
 */
function tufte_projects_archive_styles(): void {
	if ( is_post_type_archive( 'project' ) || is_tax( 'project_type' ) ) {
		wp_enqueue_style( 'tufte-projects-archive', plugins_url( 'assets/css/archive.css', TUFTE_PROJECTS_PLUGIN_FILE ), array(), TUFTE_PROJECTS_VERSION );
	}
}
add_action( 'wp_enqueue_scripts', 'tufte_projects_archive_styles' );
