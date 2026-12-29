<?php
declare(strict_types=1);

( static function (): void {
	$repo   = 'cover-block-parallax';
	$plugin = 'cover-parallax-style';
	$base   = "https://github.com/dhanson-wp/$repo/releases/download/v1.2.0/";
	$names  = tufte_projects_release_filenames( $repo, '1.2.0', "$plugin.php" );
	$normal = array( "$repo-1.2.0.zip", "$repo.zip" );
	tufte_projects_assert_same( array_merge( $normal, array( "$plugin-1.2.0.zip", "$plugin.zip" ) ), $names, 'release filenames: repository first, then main PHP basename' );
	tufte_projects_assert_same( $normal, tufte_projects_release_filenames( $repo, '1.2.0', "$repo.php" ), 'release filenames: no duplicate requests' );
	tufte_projects_assert_same( $normal, tufte_projects_release_filenames( $repo, '1.2.0', 'style.css' ), 'release filenames: no style.zip for themes' );

	$asset = static fn( string $name ): array => array(
		'name'                 => $name,
		'state'                => 'uploaded',
		'size'                 => 15881,
		'browser_download_url' => $base . $name,
	);
	$stable    = $asset( "$plugin.zip" );
	$versioned = $asset( "$plugin-1.2.0.zip" );
	$original  = $asset( "$repo.zip" );
	tufte_projects_assert_same( $stable, tufte_projects_release_zip( array( $stable ), $base, $names ), 'release ZIP: plugin basename' );
	tufte_projects_assert_same( $versioned, tufte_projects_release_zip( array( $stable, $versioned ), $base, $names ), 'release ZIP: prefer versioned plugin package' );
	tufte_projects_assert_same( $original, tufte_projects_release_zip( array( $versioned, $original ), $base, $names ), 'release ZIP: retain repository filename priority' );
	$wrong = array( 'browser_download_url' => $base . 'another.zip' ) + $stable;
	tufte_projects_assert_same( null, tufte_projects_release_zip( array( $wrong, $asset( 'another.zip' ), $asset( "$plugin-1.1.0.zip" ) ), $base, $names ), 'release ZIP: reject mismatched URLs and unrelated packages' );

	$seen   = array();
	$code   = 404;
	$target = $base . "$plugin.zip";
	$http   = static function ( $pre, $args, $url ) use ( &$seen, &$code, $target ) {
		$seen[] = $url;
		return array(
			'response' => array( 'code' => $url === $target && 'HEAD' === $args['method'] ? 200 : $code ),
			'headers'  => array( 'content-type' => 'application/zip', 'content-length' => 15881 ),
		);
	};
	add_filter( 'pre_http_request', $http, 10, 3 );
	try {
		$zip = tufte_projects_public_release_zip( $base, $names );
		tufte_projects_assert_same( $target, $zip['browser_download_url'] ?? null, 'public ZIP: find plugin package after missing repository ZIPs' );
		tufte_projects_assert_same( array_map( static fn( $name ) => $base . $name, $names ), $seen, 'public ZIP: request exact URLs in order' );
		$seen = array();
		$code = 503;
		tufte_projects_assert_same( null, tufte_projects_public_release_zip( $base, $names ), 'public ZIP: failure does not select another package' );
		tufte_projects_assert_same( array( $base . $names[0] ), $seen, 'public ZIP: only retry on 404' );
	} finally {
		remove_filter( 'pre_http_request', $http, 10 );
	}
} )();
