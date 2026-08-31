<?php
/**
 * Where the feed files live and how they are written.
 *
 * The feed goes into wp-content/uploads/blazeaid. WP_Filesystem is used
 * only when it initialises with the "direct" method; on hosts that need
 * FTP/SSH credentials (FS_METHOD != direct) it never initialises inside a
 * REST or cron request, so native file functions on the uploads directory
 * (writable by definition wherever media uploads work) are the fallback.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Feed;

defined( 'ABSPATH' ) || exit;

class FeedStorage {

	public const CSV_FILE  = 'chatgpt-product-feed.csv';
	public const JSON_FILE = 'chatgpt-product-feed.json';

	/**
	 * The feed directory, created and checked for writability.
	 *
	 * @return string|\WP_Error Absolute path without trailing slash.
	 */
	public static function dir() {
		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['error'] ) ) {
			return new \WP_Error( 'blazeaid_feed_uploads', (string) $upload_dir['error'] );
		}

		$dir = self::base_dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new \WP_Error(
				'blazeaid_feed_mkdir',
				sprintf(
					/* translators: %s: directory path */
					__( 'Could not create the feed directory %s.', 'blaze-ai-discovery-for-woocommerce' ),
					$dir
				)
			);
		}
		if ( ! wp_is_writable( $dir ) ) {
			return new \WP_Error(
				'blazeaid_feed_unwritable',
				sprintf(
					/* translators: %s: directory path */
					__( 'The feed directory %s is not writable.', 'blaze-ai-discovery-for-woocommerce' ),
					$dir
				)
			);
		}

		return $dir;
	}

	/**
	 * Feed directory path without creating it.
	 */
	public static function base_dir(): string {
		$upload_dir = wp_upload_dir();
		return rtrim( (string) ( $upload_dir['basedir'] ?? '' ), '/\\' ) . '/blazeaid';
	}

	public static function csv_path(): string {
		return self::base_dir() . '/' . self::CSV_FILE;
	}

	public static function json_path(): string {
		return self::base_dir() . '/' . self::JSON_FILE;
	}

	/**
	 * Public URL of the CSV feed (the format OpenAI ingests).
	 */
	public static function csv_url(): string {
		$upload_dir = wp_upload_dir();
		return rtrim( (string) ( $upload_dir['baseurl'] ?? '' ), '/' ) . '/blazeaid/' . self::CSV_FILE;
	}

	/**
	 * Public URL of the JSON feed (human-readable mirror of the CSV).
	 */
	public static function json_url(): string {
		$upload_dir = wp_upload_dir();
		return rtrim( (string) ( $upload_dir['baseurl'] ?? '' ), '/' ) . '/blazeaid/' . self::JSON_FILE;
	}

	/**
	 * File mode for feed files. FS_CHMOD_FILE only exists once WP_Filesystem()
	 * has initialised, which it never does when the method is not direct.
	 */
	public static function chmod_mode(): int {
		return defined( 'FS_CHMOD_FILE' ) ? (int) FS_CHMOD_FILE : 0644;
	}

	/**
	 * The WordPress filesystem when it is usable in this request: the method
	 * is "direct" and WP_Filesystem() returned true. Null otherwise, in which
	 * case callers use native file functions.
	 *
	 * @return object|null WP_Filesystem_Base instance or null.
	 */
	public static function filesystem() {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			$file = ABSPATH . 'wp-admin/includes/file.php';
			if ( ! file_exists( $file ) ) {
				return null;
			}
			require_once $file;
		}
		if ( ! function_exists( 'get_filesystem_method' ) || 'direct' !== get_filesystem_method() ) {
			return null;
		}
		if ( true !== WP_Filesystem() ) {
			return null;
		}

		return is_object( $wp_filesystem ) && method_exists( $wp_filesystem, 'put_contents' ) ? $wp_filesystem : null;
	}

	/**
	 * Drop an "Options -Indexes" .htaccess into the feed directory once.
	 */
	public static function protect_dir( string $dir ): void {
		$htaccess = $dir . '/.htaccess';
		if ( file_exists( $htaccess ) ) {
			return;
		}

		$fs = self::filesystem();
		if ( $fs ) {
			$fs->put_contents( $htaccess, "Options -Indexes\n", self::chmod_mode() );
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- WP_Filesystem is unavailable here (non-direct FS_METHOD); the uploads dir is PHP-writable.
		file_put_contents( $htaccess, "Options -Indexes\n" );
	}
}
