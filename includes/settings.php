<?php
/**
 * Events > Settings: where the Turnstile secret key lives when it is not in
 * wp-config.php.
 *
 * Order of precedence: the TLC_TURNSTILE_SECRET_KEY constant (wp-config.php)
 * wins; otherwise the key saved on this screen. The saved key is stored in
 * the database (not autoloaded) and never printed back into the page: the
 * field shows only whether a key is saved. Leaving the field blank keeps the
 * saved key; the "Remove" box clears it.
 *
 * @package TLC_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Turnstile secret in use, or '' when none is set.
 *
 * @return string
 */
function tlc_events_turnstile_secret() {
	if ( defined( 'TLC_TURNSTILE_SECRET_KEY' ) && TLC_TURNSTILE_SECRET_KEY ) {
		return (string) TLC_TURNSTILE_SECRET_KEY;
	}
	return (string) get_option( 'tlc_events_turnstile_secret', '' );
}

/**
 * Where the secret is coming from: 'config', 'settings', or ''.
 *
 * @return string
 */
function tlc_events_turnstile_secret_source() {
	if ( defined( 'TLC_TURNSTILE_SECRET_KEY' ) && TLC_TURNSTILE_SECRET_KEY ) {
		return 'config';
	}
	return get_option( 'tlc_events_turnstile_secret', '' ) ? 'settings' : '';
}

/**
 * URL of the settings screen.
 *
 * @return string
 */
function tlc_events_settings_url() {
	return admin_url( 'edit.php?post_type=event&page=tlc-events-settings' );
}

/**
 * Add Events > Settings.
 */
function tlc_events_settings_menu() {
	add_submenu_page(
		'edit.php?post_type=event',
		__( 'TLC Events Settings', 'tlc-events' ),
		__( 'Settings', 'tlc-events' ),
		'manage_options',
		'tlc-events-settings',
		'tlc_events_settings_page'
	);
}
add_action( 'admin_menu', 'tlc_events_settings_menu' );

/**
 * Save handler. Runs on admin-post with a nonce and a capability check.
 */
function tlc_events_settings_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'tlc-events' ) );
	}
	check_admin_referer( 'tlc_events_settings', 'tlc_events_settings_nonce' );

	$status = 'unchanged';

	if ( ! empty( $_POST['tlc_events_turnstile_remove'] ) ) {
		delete_option( 'tlc_events_turnstile_secret' );
		$status = 'removed';
	} else {
		// A key is opaque: trim it, keep it as typed. Never logged, never echoed.
		$secret = isset( $_POST['tlc_events_turnstile_secret'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['tlc_events_turnstile_secret'] ) ) ) : '';
		if ( '' !== $secret ) {
			if ( false === get_option( 'tlc_events_turnstile_secret', false ) ) {
				add_option( 'tlc_events_turnstile_secret', $secret, '', false );
			} else {
				update_option( 'tlc_events_turnstile_secret', $secret, false );
			}
			$status = 'saved';
		}
	}

	wp_safe_redirect( add_query_arg( 'tlc_settings', $status, tlc_events_settings_url() ) );
	exit;
}
add_action( 'admin_post_tlc_events_save_settings', 'tlc_events_settings_save' );

/**
 * Render the settings screen.
 */
function tlc_events_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$source = tlc_events_turnstile_secret_source();
	$notice = isset( $_GET['tlc_settings'] ) ? sanitize_key( wp_unslash( $_GET['tlc_settings'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$notes  = array(
		'saved'     => __( 'Turnstile secret key saved. Event submissions are verified again.', 'tlc-events' ),
		'removed'   => __( 'Turnstile secret key removed. Event submissions will be rejected until a key is set.', 'tlc-events' ),
		'unchanged' => __( 'Nothing changed. The saved key, if any, is still in place.', 'tlc-events' ),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'TLC Events Settings', 'tlc-events' ); ?></h1>

		<?php if ( isset( $notes[ $notice ] ) ) : ?>
			<div class="notice notice-<?php echo 'saved' === $notice ? 'success' : 'info'; ?>"><p><?php echo esc_html( $notes[ $notice ] ); ?></p></div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Cloudflare Turnstile', 'tlc-events' ); ?></h2>
		<p><?php esc_html_e( 'The secret key lets the community calendar check that event submissions come from people, not bots. Without it, every submission is rejected.', 'tlc-events' ); ?></p>

		<?php if ( 'config' === $source ) : ?>
			<p><strong><?php esc_html_e( 'In use: the key defined in wp-config.php.', 'tlc-events' ); ?></strong> <?php esc_html_e( 'It overrides anything saved here.', 'tlc-events' ); ?></p>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="tlc_events_save_settings">
				<?php wp_nonce_field( 'tlc_events_settings', 'tlc_events_settings_nonce' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="tlc_events_turnstile_secret"><?php esc_html_e( 'Secret key', 'tlc-events' ); ?></label></th>
						<td>
							<input type="password" id="tlc_events_turnstile_secret" name="tlc_events_turnstile_secret" class="regular-text" autocomplete="new-password" spellcheck="false" placeholder="<?php echo 'settings' === $source ? esc_attr__( 'A key is saved. Paste a new one to replace it.', 'tlc-events' ) : esc_attr__( 'Paste the secret key', 'tlc-events' ); ?>">
							<p class="description">
								<?php if ( 'settings' === $source ) : ?>
									<?php esc_html_e( 'Status: a key is saved. Leave blank to keep it.', 'tlc-events' ); ?>
								<?php else : ?>
									<?php esc_html_e( 'Status: no key saved. Submissions are being rejected.', 'tlc-events' ); ?>
								<?php endif; ?>
							</p>
						</td>
					</tr>
					<?php if ( 'settings' === $source ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Remove', 'tlc-events' ); ?></th>
							<td><label><input type="checkbox" name="tlc_events_turnstile_remove" value="1"> <?php esc_html_e( 'Remove the saved key', 'tlc-events' ); ?></label></td>
						</tr>
					<?php endif; ?>
				</table>
				<?php submit_button( __( 'Save', 'tlc-events' ) ); ?>
			</form>
		<?php endif; ?>

		<h2><?php esc_html_e( 'RSVP confirmation email', 'tlc-events' ); ?></h2>
		<p><?php esc_html_e( 'Guests who RSVP on an Event Date page get a branded confirmation with the date, venue, hosts, and calendar and map links.', 'tlc-events' ); ?></p>
		<p><a class="button" href="<?php echo esc_url( tlc_events_rsvp_preview_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview the RSVP email', 'tlc-events' ); ?></a></p>

		<h2><?php esc_html_e( 'RSVP list', 'tlc-events' ); ?></h2>
		<p><?php esc_html_e( 'Twelve hours before each Event Date with a host, the list of everyone who RSVPed goes to hello@tlcsoco.com.', 'tlc-events' ); ?></p>
		<p><a class="button" href="<?php echo esc_url( tlc_events_roster_preview_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview the RSVP list', 'tlc-events' ); ?></a></p>
	</div>
	<?php
}
