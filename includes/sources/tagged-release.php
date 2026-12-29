<?php
/**
 * Opt-in GitHub releases for installable WordPress packages.
 *
 * @package Tufte_Projects
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Try the original repository filenames first. A plugin may ship under
 * its main PHP filename instead. Themes never get a generic style.zip.
 *
 * @param string $repo    Repository name.
 * @param string $version Version without a leading v.
 * @param string $header  Validated WordPress header filename.
 * @return string[]
 */
function tufte_projects_release_filenames( string $repo, string $version, string $header ): array {
	$names = array( "$repo-$version.zip", "$repo.zip" );
	if ( str_ends_with( strtolower( $header ), '.php' ) ) {
		$slug = substr( $header, 0, -4 );
		if ( $slug !== $repo ) {
			$names[] = "$slug-$version.zip";
			$names[] = "$slug.zip";
		}
	}
	return array_values( array_unique( $names ) );
}

/**
 * Pick only a complete ZIP uploaded to this release, in filename order.
 *
 * @param array    $assets Release assets.
 * @param string   $base   Repository URL followed by /releases/download/{tag}/.
 * @param string[] $names  Allowed ZIP filenames in preference order.
 * @return array|null
 */
function tufte_projects_release_zip( array $assets, string $base, array $names ): ?array {
	foreach ( $names as $filename ) {
		foreach ( $assets as $asset ) {
			if ( $filename === ( $asset['name'] ?? null )
				&& 'uploaded' === ( $asset['state'] ?? null )
				&& is_int( $asset['size'] ?? null ) && $asset['size'] > 0
				&& $base . $filename === ( $asset['browser_download_url'] ?? null )
			) {
				return $asset;
			}
		}
	}
	return null;
}

/**
 * A shared host may get a 403 or 429 from the unauthenticated API.
 * The public latest URL redirects to the release GitHub marks as latest.
 * Require that exact repository, its Latest link, and one unambiguous date.
 *
 * @param string $path Validated owner/repository.
 * @return array|WP_Error
 */
function tufte_projects_latest_release_page( string $path ) {
	$base     = "https://github.com/$path/releases";
	$response = wp_remote_get(
		"$base/latest",
		array(
			'timeout'    => 10,
			'user-agent' => tufte_projects_user_agent(),
		)
	);
	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$http = $response['http_response'] ?? null;
	$url  = is_callable( array( $http, 'get_response_object' ) ) ? $http->get_response_object()->url : '';
	if ( 200 !== wp_remote_retrieve_response_code( $response ) || ! is_string( $url ) || ! str_starts_with( $url, "$base/tag/" ) ) {
		return new WP_Error( 'tufte_release_redirect', __( 'GitHub did not return a public release for this repository.', 'tufte-projects' ) );
	}

	$html   = new WP_HTML_Tag_Processor( wp_remote_retrieve_body( $response ) );
	$latest = false;
	$dates  = array();
	while ( $html->next_tag() ) {
		if ( 'A' === $html->get_tag() && "/$path/releases/latest" === $html->get_attribute( 'href' ) ) {
			$latest = true;
		}
		if ( 'RELATIVE-TIME' === $html->get_tag() ) {
			$dates[] = $html->get_attribute( 'datetime' );
		}
	}
	if ( ! $latest || 1 !== count( $dates ) ) {
		return new WP_Error( 'tufte_release_page', __( 'Could not verify the latest release date on GitHub.', 'tufte-projects' ) );
	}
	return array(
		'tag_name'     => substr( $url, strlen( "$base/tag/" ) ),
		'published_at' => $dates[0],
	);
}

/**
 * Verify an actual download without fetching the package. Keep the permanent
 * GitHub URL, never the temporary storage URL GitHub redirects to.
 *
 * @param string   $base  Release-specific download URL.
 * @param string[] $names Allowed ZIP filenames in preference order.
 * @return array|null
 */
function tufte_projects_public_release_zip( string $base, array $names ): ?array {
	foreach ( $names as $filename ) {
		$response = wp_safe_remote_head(
			$base . $filename,
			array(
				'timeout'     => 10,
				'redirection' => 3,
				'user-agent'  => tufte_projects_user_agent(),
			)
		);
		$code = wp_remote_retrieve_response_code( $response );
		if ( 404 === $code ) {
			continue;
		}
		$type = wp_remote_retrieve_header( $response, 'content-type' );
		if ( 200 === $code && (int) wp_remote_retrieve_header( $response, 'content-length' ) > 0
			&& in_array( $type, array( 'application/zip', 'application/octet-stream', 'application/x-zip-compressed' ), true )
		) {
			return array( 'browser_download_url' => $base . $filename );
		}
		break;
	}
	return null;
}

/**
 * Take the version, requirements, date and ZIP from one stable release.
 * Returning an error keeps the last complete release during an upload or
 * outage. A release without an installable package isn't ready to publish.
 *
 * @param string $owner    GitHub owner.
 * @param string $repo     Repository name.
 * @param string $filename WordPress header file in the repository root.
 * @return array|WP_Error
 */
function tufte_projects_fetch_tagged_release( string $owner, string $repo, string $filename ) {
	if ( ! preg_match( '/^[a-z0-9-]+$/iD', $owner ) || ! preg_match( '/^[a-z0-9_-][a-z0-9_.-]*$/iD', $repo ) ) {
		return new WP_Error( 'tufte_release_url', __( 'Check the GitHub owner and repository name.', 'tufte-projects' ) );
	}
	if ( 'style.css' !== $filename && ! preg_match( '/^[a-z0-9_-][a-z0-9_.-]*\.php$/iD', $filename ) ) {
		return new WP_Error( 'tufte_release_header', __( 'Enter style.css or the main plugin filename in the repository root.', 'tufte-projects' ) );
	}

	$path = "$owner/$repo";
	$body = tufte_projects_http_get( "https://api.github.com/repos/$path/releases/latest", array( 'Accept' => 'application/vnd.github+json' ) );
	$use_page = is_wp_error( $body ) && in_array( $body->get_error_code(), array( 'tufte_http_403', 'tufte_http_429' ), true );
	if ( $use_page ) {
		$release = tufte_projects_latest_release_page( $path );
		if ( is_wp_error( $release ) ) {
			return $release;
		}
	} elseif ( is_wp_error( $body ) ) {
		return $body;
	} else {
		$release = json_decode( $body, true );
		if ( false !== ( $release['draft'] ?? null ) || false !== ( $release['prerelease'] ?? null ) || ! is_array( $release['assets'] ?? null ) ) {
			return new WP_Error( 'tufte_release_unpublished', __( 'GitHub did not return a published release.', 'tufte-projects' ) );
		}
	}

	$tag     = $release['tag_name'] ?? null;
	$date    = $release['published_at'] ?? null;
	$format  = 'Y-m-d\TH:i:s\Z';
	$time    = is_string( $date ) && preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $date )
		? DateTimeImmutable::createFromFormat( $format, $date, new DateTimeZone( 'UTC' ) )
		: false;
	if ( ! is_string( $tag ) || ! preg_match( '/^v?(\d+(?:\.\d+)*)$/D', $tag, $matches )
		|| ! $time || $time->format( $format ) !== $date
	) {
		return new WP_Error( 'tufte_release_invalid', __( 'GitHub did not return a published release with a numeric version.', 'tufte-projects' ) );
	}

	$url     = "https://github.com/$path";
	$version = $matches[1];
	$base    = "$url/releases/download/$tag/";
	$names   = tufte_projects_release_filenames( $repo, $version, $filename );
	$zip     = $use_page ? tufte_projects_public_release_zip( $base, $names ) : tufte_projects_release_zip( $release['assets'], $base, $names );
	if ( null === $zip ) {
		/* translators: %s: Comma-separated list of acceptable ZIP filenames. */
		return new WP_Error( 'tufte_release_zip', sprintf( __( 'The release needs a ZIP matching one of these filenames (%s).', 'tufte-projects' ), implode( ', ', $names ) ) );
	}

	$raw = tufte_projects_http_get( "https://raw.githubusercontent.com/$path/refs/tags/$tag/$filename" );
	if ( is_wp_error( $raw ) ) {
		return $raw;
	}
	$header = tufte_projects_parse_file_header( $raw );
	if ( '' === $header['name'] || $version !== $header['version'] ) {
		/* translators: 1: WordPress file. 2: GitHub release tag. */
		return new WP_Error( 'tufte_release_mismatch', sprintf( __( 'Check the WordPress name and version in %1$s for tag %2$s.', 'tufte-projects' ), $filename, $tag ) );
	}

	$release['assets']         = array( $zip );
	$mapped                    = tufte_projects_map_github( array( 'html_url' => $url ), $header, $release );
	$mapped['_release_source'] = "$path/$filename";
	return $mapped;
}
