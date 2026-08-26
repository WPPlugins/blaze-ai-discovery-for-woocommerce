<?php
/**
 * Main plugin bootstrap.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	private static ?Plugin $instance = null;

	private Container $container;

	private ModuleRegistry $registry;

	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->container = new Container();
		$this->registry  = new ModuleRegistry( $this->container );
	}

	public function init(): void {
		$this->register_services();
		$this->registry->register_modules();
		$this->registry->boot_modules();

	}

	private function register_services(): void {
		$this->container->set( 'db.migrator', static function () {
			return new Database\Migrator();
		} );

		$this->container->set( 'db.tables', static function () {
			return new Database\Tables();
		} );

		$this->container->set( 'license', static function () {
			return new LicenseManager();
		} );
	}

	public function container(): Container {
		return $this->container;
	}

	public function registry(): ModuleRegistry {
		return $this->registry;
	}

	private function __clone() {}
	public function __wakeup() {
		throw new \RuntimeException( 'Cannot unserialize singleton.' );
	}
}
