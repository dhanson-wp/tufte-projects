<?php
declare(strict_types=1);

( static function (): void {
	$repo   = 'https://github.com/dhanson-wp/pressshot-plugin';
	$base   = "$repo/releases/download/v1.1.7/pressshot-plugin";
	$latest = '<a href="/dhanson-wp/pressshot-plugin/releases/latest">Latest</a>';
	$date   = '<relative-time datetime="2026-12-16T15:06:03Z"></relative-time>';
	$good   = array(
		'api'      => 403,
		'redirect' => "$repo/releases/tag/v1.1.7",
		'html'     => $latest . $date,
		'status'   => 200,
		'type'     => 'application/octet-stream',
		'size'     => 1200,
		'version'  => '1.1.7',
	);
	$case   = $good;
	$http   = static function ( $pre, $args, $url ) use ( $repo, $base, &$case ) {
		if ( 'https://api.github.com/repos/dhanson-wp/pressshot-plugin/releases/latest' === $url ) {
			return array( 'response' => array( 'code' => $case['api'] ), 'body' => '' );
		}
		if ( "$repo/releases/latest" === $url ) {
			$http      = new class() {
				public $url;
				public function get_response_object() {
					return $this;
				}
			};
			$http->url = $case['redirect'];
			return array(
				'response'      => array( 'code' => 200 ),
				'http_response' => $http,
				'body'          => $case['html'],
			);
		}
		if ( 'HEAD' === $args['method'] && in_array( $url, array( "$base-1.1.7.zip", "$base.zip" ), true ) ) {
			return array(
				'response' => array( 'code' => "$base.zip" === $url ? 200 : $case['status'] ),
				'headers'  => array( 'content-type' => $case['type'], 'content-length' => $case['size'] ),
			);
		}
		if ( 'https://raw.githubusercontent.com/dhanson-wp/pressshot-plugin/refs/tags/v1.1.7/pressshot.php' === $url ) {
			return array( 'response' => array( 'code' => 200 ), 'body' => "Plugin Name: PressShot\nVersion: " . $case['version'] );
		}
		return new WP_Error( 'unexpected', 'Unexpected request' );
	};
	$fetch = static fn() => tufte_projects_fetch_github( $repo, null, 'pressshot.php' );
	add_filter( 'pre_http_request', $http, 10, 3 );
	try {
		$release = $fetch();
		tufte_projects_assert_same( "$base-1.1.7.zip", is_array( $release ) ? $release['link_download'] : null, 'public release: API 403, verified package' );
		tufte_projects_assert_same( '2026-12-16T15:06:03Z', is_array( $release ) ? $release['release_date'] : null, 'public release: publication date' );
		$case    = array( 'api' => 429, 'status' => 404 ) + $good;
		$release = $fetch();
		tufte_projects_assert_same( "$base.zip", is_array( $release ) ? $release['link_download'] : null, 'public release: API 429, stable filename after 404' );

		foreach ( array(
			'other repository' => array( 'redirect' => 'https://github.com/other/plugin/releases/tag/v1.1.7' ),
			'no latest badge'  => array( 'html' => $date ),
			'ambiguous time'   => array( 'html' => $latest . $date . $date ),
			'missing time'     => array( 'html' => $latest ),
			'prerelease tag'   => array( 'redirect' => "$repo/releases/tag/v1.1.7-rc1" ),
			'HTML response'    => array( 'type' => 'text/html' ),
			'empty package'    => array( 'size' => 0 ),
			'package outage'   => array( 'status' => 503 ),
			'header mismatch'  => array( 'version' => '1.1.8' ),
			'no API release'   => array( 'api' => 404 ),
		) as $name => $changes ) {
			$case = $changes + $good;
			tufte_projects_assert_same( true, is_wp_error( $fetch() ), "public release: reject $name" );
		}
	} finally {
		remove_filter( 'pre_http_request', $http, 10 );
	}
} )();
