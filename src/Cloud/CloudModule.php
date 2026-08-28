<?php
/**
 * Cloud module — consent UI and REST registration.
 *
 * @package BlazeAiDiscovery
 */

namespace BlazeAiDiscovery\Cloud;

defined( 'ABSPATH' ) || exit;

use BlazeAiDiscovery\Container;
use BlazeAiDiscovery\ModuleInterface;

class CloudModule implements ModuleInterface {

	private const ACTION = 'blazeaid_cloud_consent';

	private Container $container;

	public function __construct( Container $container ) {
		$this->container = $container;
	}

	public function get_tier(): string {
		return 'free';
	}

	public function register(): void {
		$controller = new \BlazeAiDiscovery\Rest\CloudController();
		$controller->register();

		$ping = new \BlazeAiDiscovery\Rest\PingController();
		$ping->register();

		if ( is_admin() ) {
			add_action( 'admin_notices', [ $this, 'render_notice' ] );
			add_action( 'admin_post_' . self::ACTION, [ $this, 'handle_form' ] );
		}
	}

	public function boot(): void {}

	/**
	 * First-run notice until the owner decides. Shown on WP dashboard,
	 * plugins screen and our own pages only.
	 */
	public function render_notice(): void {
		if ( Consent::decided() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = $screen ? $screen->id : '';
		if ( 'dashboard' !== $id && 'plugins' !== $id && false === strpos( $id, 'blazeaid' ) ) {
			return;
		}

		$action_url = admin_url( 'admin-post.php' );
		?>
		<div class="notice notice-info">
			<p><strong><?php esc_html_e( 'Blaze AI Discovery: enable cloud checks?', 'blaze-ai-discovery-for-woocommerce' ); ?></strong></p>
			<p>
				<?php
				esc_html_e( "Cloud checks send your store's public URL (and one public product URL) to Blaze Commerce for the Google PageSpeed Insights check and the AI crawler access probe; no customer, order or user data is sent, and all other features run locally.", 'blaze-ai-discovery-for-woocommerce' );
				?>
				<a href="https://blazecommerce.io/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'blaze-ai-discovery-for-woocommerce' ); ?></a>
			</p>
			<form method="post" action="<?php echo esc_url( $action_url ); ?>" style="display:flex;gap:8px;margin:8px 0">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<button type="submit" name="granted" value="1" class="button button-primary"><?php esc_html_e( 'Enable cloud checks (recommended)', 'blaze-ai-discovery-for-woocommerce' ); ?></button>
				<button type="submit" name="granted" value="0" class="button"><?php esc_html_e( 'Keep everything local', 'blaze-ai-discovery-for-woocommerce' ); ?></button>
			</form>
		</div>
		<?php
	}

	public function handle_form(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'blaze-ai-discovery-for-woocommerce' ) );
		}
		check_admin_referer( self::ACTION );

		$granted = isset( $_POST['granted'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['granted'] ) );
		if ( $granted ) {
			Consent::grant( get_current_user_id() );
		} else {
			Consent::revoke( get_current_user_id() );
		}

		wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=blazeaid-audit' ) );
		exit;
	}
}
