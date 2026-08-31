<?php
/**
 * Streams a feed file to disk one chunk at a time.
 *
 * Rows are appended to a temporary file as the catalogue is paged, so the
 * whole feed never sits in memory, and the temp file replaces the previous
 * feed only once every row has been written — a run that dies halfway
 * leaves the last good feed in place.
 *
 * WP_Filesystem has no streaming API, so writes are native; the final move
 * and chmod go through WP_Filesystem when it is usable (direct method).
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Feed;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- streaming writes have no WP_Filesystem equivalent; see class docblock.

class FeedWriter {

	private string $path;
	private string $tmp;
	/** @var resource|null */
	private $handle;
	private bool $failed = false;

	/**
	 * @param resource $handle Open file handle for the temp file.
	 */
	private function __construct( string $path, string $tmp, $handle ) {
		$this->path   = $path;
		$this->tmp    = $tmp;
		$this->handle = $handle;
	}

	/**
	 * Open a writer for $path (written via a sibling temp file).
	 *
	 * @return self|\WP_Error
	 */
	public static function open( string $path ) {
		$tmp    = $path . '.tmp';
		$handle = fopen( $tmp, 'wb' );
		if ( false === $handle ) {
			return new \WP_Error(
				'blazeaid_feed_open',
				sprintf(
					/* translators: %s: file path */
					__( 'Could not open %s for writing.', 'blaze-ai-discovery-for-woocommerce' ),
					$tmp
				)
			);
		}
		return new self( $path, $tmp, $handle );
	}

	/**
	 * Append a chunk. Once a write fails the writer stays failed and
	 * commit() reports it.
	 */
	public function write( string $chunk ): bool {
		if ( $this->failed || ! $this->handle ) {
			return false;
		}
		if ( '' === $chunk ) {
			return true;
		}
		$written = fwrite( $this->handle, $chunk );
		if ( false === $written || strlen( $chunk ) !== $written ) {
			$this->failed = true;
			return false;
		}
		return true;
	}

	/**
	 * Close the temp file and move it over the destination.
	 *
	 * @return true|\WP_Error
	 */
	public function commit() {
		if ( ! $this->handle ) {
			return new \WP_Error( 'blazeaid_feed_closed', __( 'The feed writer is already closed.', 'blaze-ai-discovery-for-woocommerce' ) );
		}

		$closed       = fclose( $this->handle );
		$this->handle = null;

		if ( $this->failed || ! $closed ) {
			$this->discard_tmp();
			return new \WP_Error(
				'blazeaid_feed_write',
				sprintf(
					/* translators: %s: file name */
					__( 'Could not write %s (disk full or permissions?).', 'blaze-ai-discovery-for-woocommerce' ),
					basename( $this->path )
				)
			);
		}

		$fs    = FeedStorage::filesystem();
		$moved = $fs ? $fs->move( $this->tmp, $this->path, true ) : rename( $this->tmp, $this->path );
		if ( ! $moved ) {
			$this->discard_tmp();
			return new \WP_Error(
				'blazeaid_feed_move',
				sprintf(
					/* translators: %s: file name */
					__( 'Could not replace %s with the new feed.', 'blaze-ai-discovery-for-woocommerce' ),
					basename( $this->path )
				)
			);
		}

		if ( $fs ) {
			$fs->chmod( $this->path, FeedStorage::chmod_mode() );
		} else {
			chmod( $this->path, FeedStorage::chmod_mode() );
		}

		return true;
	}

	/**
	 * Close and delete the temp file, leaving the previous feed untouched.
	 */
	public function abort(): void {
		if ( $this->handle ) {
			fclose( $this->handle );
			$this->handle = null;
		}
		$this->discard_tmp();
	}

	public function path(): string {
		return $this->path;
	}

	private function discard_tmp(): void {
		if ( file_exists( $this->tmp ) ) {
			unlink( $this->tmp );
		}
	}
}

// phpcs:enable WordPress.WP.AlternativeFunctions
