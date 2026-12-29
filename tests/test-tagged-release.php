<?php
declare(strict_types=1);

// Only serve the latest release and the exact tagged header. A request for
// the default branch, or a guessed pressshot-plugin.php, fails the test.
( static function (): void {
	$repo   = 'pressshot-plugin';
	$file   = 'pressshot.php';
	$tag    = 'v1.1.7';
	$header = "Plugin Name: PressShot\nVersion: 1.1.7\nRequires PHP: 7.4";
	$asset  = static function ( string $name ) use ( &$repo, &$tag ): array {
		return array(
			'name'                 => $name,
			'state'                => 'uploaded',
			'size'                 => 1024,
			'content_type'         => 'application/zip',
			'browser_download_url' => "https://github.com/dhanson-wp/{$repo}/releases/download/{$tag}/{$name}",
		);
	};
	$zip     = $asset( 'pressshot-plugin-1.1.7.zip' );
	$release = array(
		'tag_name'     => $tag,
		'published_at' => '2026-12-16T15:06:03Z',
		'draft'        => false,
		'prerelease'   => false,
		'assets'       => array( $asset( 'checksums.txt' ), $asset( 'source.zip' ), $asset( 'pressshot-plugin.zip' ), $zip ),
	);
	$body    = wp_json_encode( $release );
	$code    = 200;
	$http    = static function ( $pre, $args, $url ) use ( &$repo, &$file, &$tag, &$header, &$body, &$code ) {
		if ( "https://api.github.com/repos/dhanson-wp/{$repo}/releases/latest" === $url ) {
			return array( 'response' => array( 'code' => $code ), 'body' => $body );
		}
		if ( "https://raw.githubusercontent.com/dhanson-wp/{$repo}/refs/tags/{$tag}/{$file}" === $url ) {
			return array( 'response' => array( 'code' => 200 ), 'body' => $header );
		}
		return new WP_Error( 'tufte_test_unexpected', 'Unexpected request: ' . $url );
	};
	$fetch   = static function ( ?array $previous = null ) use ( &$repo, &$file ) {
		return tufte_projects_fetch_github( "https://github.com/dhanson-wp/{$repo}", $previous, $file );
	};

	add_filter( 'pre_http_request', $http, 10, 3 );
	try {
		$first = $fetch();
		tufte_projects_assert_same( true, is_array( $first ), 'tagged release: plugin uses pressshot.php' );
		if ( ! is_array( $first ) ) {
			return;
		}
		tufte_projects_assert_same( '1.1.7', $first['version'], 'tagged release: plugin version' );
		tufte_projects_assert_same( '7.4', $first['requires_php'], 'tagged release: requirements from tag' );
		tufte_projects_assert_same( $zip['browser_download_url'], $first['link_download'], 'tagged release: versioned ZIP wins regardless of asset order' );

		foreach ( array(
			'draft'          => array( 'draft' => true ),
			'prerelease'     => array( 'prerelease' => true ),
			'missing date'   => array( 'published_at' => null ),
			'invalid date'   => array( 'published_at' => '2026-02-30T12:00:00Z' ),
			'bad tag'        => array( 'tag_name' => '../main' ),
			'no assets'      => array( 'assets' => array() ),
			'wrong version'  => array( 'assets' => array( $asset( 'pressshot-plugin-1.1.6.zip' ) ) ),
			'incomplete ZIP' => array( 'assets' => array( array( 'state' => 'starter' ) + $zip ) ),
			'empty ZIP'      => array( 'assets' => array( array( 'size' => 0 ) + $zip ) ),
			'wrong repo'     => array( 'assets' => array( array( 'browser_download_url' => str_replace( 'dhanson-wp/', 'other/', $zip['browser_download_url'] ) ) + $zip ) ),
		) as $case => $changes ) {
			$body = wp_json_encode( $changes + $release );
			tufte_projects_assert_same( true, is_wp_error( $fetch( $first ) ), "tagged release: reject {$case}" );
		}
		$body = '{';
		foreach ( array( 200, 404, 403, 502 ) as $code ) {
			tufte_projects_assert_same( true, is_wp_error( $fetch( $first ) ), "tagged release: reject malformed response or HTTP error ({$code})" );
		}

		$code = 200;
		$tag  = 'v1.1.8';
		$next = $asset( 'pressshot-plugin-1.1.8.zip' );
		$date = '2027-01-03T12:00:00Z';
		$body = wp_json_encode( array( 'tag_name' => $tag, 'published_at' => $date, 'assets' => array( $next ) ) + $release );
		tufte_projects_assert_same( true, is_wp_error( $fetch( $first ) ), 'tagged release: header and tag must agree' );
		$header = "Plugin Name: PressShot\nVersion: 1.1.8";
		$fresh  = $fetch( $first );
		tufte_projects_assert_same( '1.1.8', is_array( $fresh ) ? $fresh['version'] : null, 'tagged release: next version' );
		tufte_projects_assert_same( $date, is_array( $fresh ) ? $fresh['release_date'] : null, 'tagged release: next date' );
		tufte_projects_assert_same( $next['browser_download_url'], is_array( $fresh ) ? $fresh['link_download'] : null, 'tagged release: next ZIP' );

		// The editor must validate and seed the new source before it saves.
		$id      = 987654323;
		$request = new WP_REST_Request( 'POST', "/wp/v2/project/$id" );
		$request->set_param( 'meta', array(
			'project_github_url'     => "https://github.com/dhanson-wp/$repo",
			'project_release_header' => $file,
		) );
		$code = 403;
		$save = tufte_projects_prepare_release_source( (object) array( 'ID' => $id ), $request );
		tufte_projects_assert_same( true, is_wp_error( $save ), 'editor: refuse a source that cannot be verified' );
		$code = 200;
		$save = tufte_projects_prepare_release_source( (object) array( 'ID' => $id ), $request );
		tufte_projects_assert_same( $fresh, $save->meta_input['_project_source_cache']['github'] ?? null, 'editor: seed verified release for the first save' );

		// Simulate post meta without writing a post to the database.
		$meta = array(
			'project_github_url'     => array( "https://github.com/dhanson-wp/$repo" ),
			'project_release_header' => array( $file ),
			'_project_source_cache'  => array( serialize( array( 'github' => $fresh ) ) ),
		);
		wp_cache_set( $id, $meta, 'post_meta' );
		$code  = 503;
		$cache = tufte_projects_merge_source( tufte_projects_get_cache( $id ), 'github', $fetch( $fresh ) );
		tufte_projects_assert_same( $fresh, $cache['github'], 'sync: keep the complete previous release on failure' );
		$save = tufte_projects_prepare_release_source( (object) array( 'ID' => $id ), $request );
		tufte_projects_assert_same( false, is_wp_error( $save ), 'editor: ordinary saves work when GitHub is down' );
		$meta['project_release_header'] = array( '' );
		wp_cache_set( $id, $meta, 'post_meta' );
		tufte_projects_assert_same( $fresh, tufte_projects_get_cache( $id )['github'], 'sync: opt-out keeps the same repository snapshot until refreshed' );
		$meta['project_github_url'] = array( 'https://github.com/dhanson-wp/pressshot-theme' );
		wp_cache_set( $id, $meta, 'post_meta' );
		tufte_projects_assert_same( null, tufte_projects_get_cache( $id )['github'], 'sync: never reuse a package from another repository' );
		wp_cache_delete( $id, 'post_meta' );

		$code   = 200;
		$repo   = 'pressshot-theme';
		$file   = 'style.css';
		$tag    = 'v1.0.0';
		$header = "Theme Name: PressShot\nVersion: 1.0.0";
		foreach ( array( 'pressshot-theme-1.0.0.zip', 'pressshot-theme.zip' ) as $name ) {
			$theme_zip = $asset( $name );
			$body      = wp_json_encode( array( 'tag_name' => $tag, 'published_at' => '2026-11-16T05:14:34Z', 'assets' => array( $theme_zip ) ) + $release );
			$theme     = $fetch();
			tufte_projects_assert_same( $theme_zip['browser_download_url'], is_array( $theme ) ? $theme['link_download'] : null, "tagged release: theme style.css and {$name}" );
		}
	} finally {
		remove_filter( 'pre_http_request', $http, 10 );
	}
} )();
