<?php

namespace Tainacan;

defined( 'ABSPATH' ) or die( 'No script kiddies please!' );

/**
 * Renders, inside the "Help content and tutorials" card of the Tainacan dashboard,
 * a notice warning that the active theme does not provide Tainacan templates, with
 * shortcuts to fix it. Each user can turn the notice off and on again.
 */
class Dashboard_Theme_Notice {
	use Traits\Singleton_Instance;

	const NONCE_ACTION    = 'tainacan_dashboard_theme_notice_nonce';
	const USER_META_KEY   = 'tainacan_theme_support_notice_dismissed';
	const ADMIN_UI_OPTION = 'hideDashboardThemeSupportNotice';

	protected function init() {
		add_action( 'wp_ajax_tainacan_dismiss_theme_support_notice', array( $this, 'ajax_dismiss' ) );
	}

	/**
	 * Whether the current user may see (and dismiss) the notice.
	 *
	 * @return bool
	 */
	public function user_can_act(): bool {
		return current_user_can( 'switch_themes' ) || current_user_can( 'install_themes' );
	}

	/**
	 * Whether there is something to warn the current user about, even if they turned the notice off.
	 *
	 * @return bool
	 */
	public function is_applicable(): bool {
		if ( Dashboard::get_instance()->has_admin_ui_option( self::ADMIN_UI_OPTION ) ) {
			return false;
		}

		if ( ! $this->user_can_act() ) {
			return false;
		}

		return ! Theme_Support::get_instance()->is_supported();
	}

	/**
	 * Whether the current user turned the notice off for the active stylesheet.
	 *
	 * @return bool
	 */
	public function is_dismissed(): bool {
		return get_user_meta( get_current_user_id(), self::USER_META_KEY, true ) === get_stylesheet();
	}

	/**
	 * @return bool
	 */
	public function should_display(): bool {
		return $this->is_applicable() && ! $this->is_dismissed();
	}

	/**
	 * Marks the notice as dismissed for the current user and the active stylesheet.
	 *
	 * Switching to another theme shows the notice again.
	 */
	public function dismiss() {
		update_user_meta( get_current_user_id(), self::USER_META_KEY, get_stylesheet() );
	}

	/**
	 * Shows the notice again for the current user.
	 */
	public function restore() {
		delete_user_meta( get_current_user_id(), self::USER_META_KEY );
	}

	/**
	 * AJAX handler for the buttons that turn the notice off and on.
	 */
	public function ajax_dismiss() {
		check_ajax_referer( self::NONCE_ACTION, '_nonce' );

		if ( ! $this->user_can_act() ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'tainacan' ) ), 403 );
		}

		$restore = isset( $_POST['restore'] ) && rest_sanitize_boolean( sanitize_key( wp_unslash( $_POST['restore'] ) ) );

		if ( $restore ) {
			$this->restore();
		} else {
			$this->dismiss();
		}

		wp_send_json_success();
	}

	/**
	 * Prints the notice and the button that brings it back. Only one of them is visible at a time.
	 */
	public function render() {
		if ( ! $this->is_applicable() ) {
			return;
		}

		$actions      = Theme_Support::get_instance()->get_missing_support_actions();
		$is_dismissed = $this->is_dismissed();
		?>
		<div id="tainacan-theme-support-notice" class="tainacan-theme-support-notice" data-nonce="<?php echo esc_attr( wp_create_nonce( self::NONCE_ACTION ) ); ?>">
			<div class="tainacan-theme-support-notice__content" role="note" <?php echo $is_dismissed ? 'hidden' : ''; ?>>
				<h3 class="tainacan-theme-support-notice__title"><?php esc_html_e( 'Your theme does not include Tainacan templates', 'tainacan' ); ?></h3>
				<p><?php esc_html_e( 'Collection, term and repository item pages will look like a regular blog list, without faceted search and filters. Use the Tainacan Interface theme, a block theme such as Tainá, or Blocksy with the Tainacan Support for Blocksy plugin.', 'tainacan' ); ?></p>
				<p class="tainacan-theme-support-notice__actions">
					<?php if ( in_array( 'install_theme', $actions, true ) ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( self_admin_url( 'theme-install.php?theme=tainacan-interface' ) ); ?>"><?php esc_html_e( 'Install Tainacan Interface', 'tainacan' ); ?></a>
					<?php endif; ?>
					<?php if ( in_array( 'activate_theme', $actions, true ) ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( self_admin_url( 'themes.php?action=activate&stylesheet=tainacan-interface&template=tainacan-interface' ), 'switch-theme_tainacan-interface' ) ); ?>"><?php esc_html_e( 'Activate Tainacan Interface', 'tainacan' ); ?></a>
					<?php endif; ?>
					<?php if ( in_array( 'install_blocksy_plugin', $actions, true ) ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( self_admin_url( 'plugin-install.php?s=tainacan-blocksy&tab=search&type=term' ) ); ?>"><?php esc_html_e( 'Install Tainacan Support for Blocksy', 'tainacan' ); ?></a>
					<?php endif; ?>
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=tainacan_settings' ) ); ?>"><?php esc_html_e( 'Use basic templates instead', 'tainacan' ); ?></a>
					<?php endif; ?>
					<a target="_blank" rel="noopener noreferrer" href="
					<?php
						/* translators: URL of the wiki page about compatible themes. Replace with the page for this language if available. */
						echo esc_url( __( 'https://tainacan.github.io/tainacan-wiki/#/theme', 'tainacan' ) );
					?>
					"><?php esc_html_e( 'Learn more', 'tainacan' ); ?></a>
				</p>
				<button type="button" class="button-link tainacan-theme-support-notice__dismiss"><?php esc_html_e( 'Turn off this notice', 'tainacan' ); ?></button>
			</div>
			<button type="button" class="button-link tainacan-theme-support-notice__restore" <?php echo $is_dismissed ? '' : 'hidden'; ?>><?php esc_html_e( 'Show the notice about the theme', 'tainacan' ); ?></button>
		</div>
		<?php
	}
}
