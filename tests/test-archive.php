<?php
declare(strict_types=1);

( static function (): void {
	$registry = WP_Block_Templates_Registry::get_instance();
	$archive  = $registry->get_registered( 'tufte-projects//archive-project' );
	$type     = $registry->get_registered( 'tufte-projects//taxonomy-project_type' );
	tufte_projects_assert_same( true, $type && $archive && $archive->content === $type->content, 'archive: one template for every type' );
	tufte_projects_assert_same( true, str_contains( $archive->content, '"inherit":true' ), 'archive: respect the queried term' );
	tufte_projects_assert_same( false, str_contains( $archive->content, 'aspectRatio' ), 'archive: leave featured image proportions intact' );
	tufte_projects_assert_same( true, str_contains( $archive->content, 'wp:query-pagination' ), 'archive: include pagination' );
	tufte_projects_assert_same( 'Themes', tufte_projects_archive_label( 'Theme' ), 'archive: plural filter name' );
	tufte_projects_assert_same( 'Custom', tufte_projects_archive_label( 'Custom' ), 'archive: keep new term names' );

	$links = array(
		0 => array( 'url' => '/projects/', 'label' => 'All', 'count' => 14 ),
		5 => array( 'url' => '/project-type/app/', 'label' => 'Apps', 'count' => 2 ),
		9 => array( 'url' => '/project-type/art/', 'label' => 'Art & <code>', 'count' => 3 ),
	);
	$html = tufte_projects_archive_links( $links, 5 );
	tufte_projects_assert_same( 1, substr_count( $html, 'aria-current="page"' ), 'archive: only one active tab' );
	tufte_projects_assert_same( true, str_contains( $html, 'href="/project-type/app/" aria-current="page">Apps <span>2</span>' ), 'archive: selected term and count' );
	tufte_projects_assert_same( true, str_contains( $html, 'href="/projects/"' ), 'archive: return to All' );
	tufte_projects_assert_same( false, str_contains( $html, '<code>' ), 'archive: escape term labels' );
	tufte_projects_assert_same( true, str_contains( tufte_projects_archive_links( $links, 0 ), 'href="/projects/" aria-current="page"' ), 'archive: All selected on main archive' );
	tufte_projects_assert_same( '', tufte_projects_archive_links( array( $links[0] ), 0 ), 'archive: no tabs without terms' );
	tufte_projects_assert_same( 'Other loop', tufte_projects_filter_archive_query( 'Other loop', array() ), 'archive: leave unrelated queries alone' );
} )();
