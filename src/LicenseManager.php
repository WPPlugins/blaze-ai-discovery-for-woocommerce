<?php
/**
 * License key validation and status.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery;

defined( 'ABSPATH' ) || exit;

class LicenseManager {

	private const OPTION_KEY    = 'blazeaid_license_key';
	private const STATUS_OPTION = 'blazeaid_license_status';

	public function is_active(): bool {
		return 'active' === get_option( self::STATUS_OPTION, '' );
	}

	public function get_key(): string {
		return (string) get_option( self::OPTION_KEY, '' );
	}

	public function activate( string $key ): bool {
		// TODO: Validate against external license API.
		update_option( self::OPTION_KEY, sanitize_text_field( $key ) );
		update_option( self::STATUS_OPTION, 'active' );
		return true;
	}

	public function deactivate(): void {
		update_option( self::STATUS_OPTION, '' );
	}
}
