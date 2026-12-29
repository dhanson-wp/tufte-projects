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
 * Pick only a complete ZIP uploaded to this release. Prefer a versioned
 * filename over a stable one, regardless of the order of the assets.
 *
 * @param array  $assets  Release assets.
 * @param string $base    Repository URL followed by /releases/download/{tag}/.
 * @param string $repo    Repository name.
 * @param string $version Version without a leading v.
 * @return array|null
 */
function tufte_projects_release_zip( array $assets, string $base, string $repo, string $version ): ?array {
	foreach ( array( "$repo-$version.zip", "$repo.zip" ) as $filename ) {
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
	if ( is_wp_error( $body ) ) {
		return $body;
	}

	$release = json_decode( $body, true );
	$tag     = $release['tag_name'] ?? null;
	$date    = $release['published_at'] ?? null;
	$format  = 'Y-m-d\TH:i:s\Z';
	$time    = is_string( $date ) && preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $date )
		? DateTimeImmutable::createFromFormat( $format, $date, new DateTimeZone( 'UTC' ) )
		: false;
	if ( false !== ( $release['draft'] ?? null ) || false !== ( $release['prerelease'] ?? null )
		|| ! is_string( $tag ) || ! preg_match( '/^v?(\d+(?:\.\d+)*)$/D', $tag, $matches )
		|| ! $time || $time->format( $format ) !== $date || ! is_array( $release['assets'] ?? null )
	) {
		return new WP_Error( 'tufte_release_invalid', __( 'GitHub did not return a published release with a numeric version.', 'tufte-projects' ) );
	}

	$url     = "https://github.com/$path";
	$version = $matches[1];
	$zip     = tufte_projects_release_zip( $release['assets'], "$url/releases/download/$tag/", $repo, $version );
	if ( null === $zip ) {
		/* translators: 1: Versioned ZIP filename. 2: Stable ZIP filename. */
		return new WP_Error( 'tufte_release_zip', sprintf( __( 'The release needs an uploaded %1$s or %2$s.', 'tufte-projects' ), "$repo-$version.zip", "$repo.zip" ) );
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
