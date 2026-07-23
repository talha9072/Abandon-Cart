<?php
/**
 * Main plugin container. Wires up every subsystem.
 *
 * @package CartRescue
 */

namespace CartRescue;

defined( 'ABSPATH' ) || exit;

/**
 * Singleton service container.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Instantiated services keyed by short name.
	 *
	 * @var array
	 */
	private $services = array();

	/**
	 * Get the singleton.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {}

	/**
	 * Boot all subsystems.
	 *
	 * @return void
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		// Run migrations if the DB version changed.
		$this->maybe_upgrade();

		// Load global helper functions.
		require_once CR_PATH . 'includes/functions.php';

		// Core services that must always run.
		$this->register(
			array(
				new Compat\Hpos(),
				new Compat\Multilingual(),
				new Cron\Jobs(),
				new Frontend\Capture(),
				new Frontend\CartSync(),
				new Frontend\BlocksSupport(),
				new Frontend\ConsentField(),
				new Frontend\Recovery(),
				new Frontend\Endpoints(),
				new Frontend\Assets(),
				new Frontend\ExitIntent(),
				new Orders\Attribution(),
				new Orders\OrderColumns(),
				new Emails\Dispatcher(),
				new Emails\AdminNotification(),
				new Integrations\Webhooks(),
				new Privacy(),
			)
		);

		// Admin-only services.
		if ( is_admin() ) {
			$this->register(
				array(
					new Admin\Menu(),
					new Admin\Assets(),
					new Admin\Ajax(),
					new Admin\Notices(),
				)
			);
		}

		do_action( 'cr_booted', $this );
	}

	/**
	 * Register a batch of services (calls register() on each).
	 *
	 * @param object[] $services Service objects with a register() method.
	 * @return void
	 */
	private function register( array $services ) {
		foreach ( $services as $service ) {
			$key = strtolower( ( new \ReflectionClass( $service ) )->getShortName() );
			$this->services[ $key ] = $service;
			if ( method_exists( $service, 'register' ) ) {
				$service->register();
			}
		}
	}

	/**
	 * Fetch a registered service by short class name (lowercased).
	 *
	 * @param string $key Short name.
	 * @return object|null
	 */
	public function get( $key ) {
		return isset( $this->services[ $key ] ) ? $this->services[ $key ] : null;
	}

	/**
	 * Run schema upgrades when the stored DB version is behind.
	 *
	 * @return void
	 */
	private function maybe_upgrade() {
		$stored = get_option( 'cr_db_version', '0' );
		if ( version_compare( $stored, CR_DB_VERSION, '<' ) ) {
			Install::run();
		}
	}
}
