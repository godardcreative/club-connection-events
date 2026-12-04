<?php
/**
 * Events > Settings: where notices go, optional Turnstile keys, and previews.
 *
 * Turnstile is optional. The RSVP form already has a honeypot, a signed
 * timing check and a rate limit. Saving both Turnstile keys adds Cloudflare's
 * check on top. A CCE_TURNSTILE_SECRET_KEY constant in wp-config.php wins over
 * a saved secret, and a saved secret is never printed back into the page.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Turnstile secret in use, or '' when none is set.
 *
 * @return string
 */
function cce_events_turnstile_secret() {
	if ( defined( 'CCE_TURNSTILE_SECRET_KEY' ) && CCE_TURNSTILE_SECRET_KEY ) {
		return (string) CCE_TURNSTILE_SECRET_KEY;
	}
	return (string) get_option( 'cce_events_turnstile_secret', '' );
}

/**
 * Where the secret is coming from: 'config', 'settings', or ''.
 *
 * @return string
 */
function cce_events_turnstile_secret_source() {
	if ( defined( 'CCE_TURNSTILE_SECRET_KEY' ) && CCE_TURNSTILE_SECRET_KEY ) {
		return 'config';
	}
	return get_option( 'cce_events_turnstile_secret', '' ) ? 'settings' : '';
}

/**
 * The venue every Event and date uses unless it names its own. 0 for none.
 *
 * @return int Venue (cce_host) ID.
 */
function cce_events_default_venue() {
	$id = absint( get_option( 'cce_events_default_venue', 0 ) );
	return ( $id && 'cce_host' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ) ? $id : 0;
}

/**
 * Do Events take RSVPs unless they say otherwise? On unless an admin turned
 * it off in Events > Settings. Each Event's own "Take RSVPs" switch still wins
 * once it has been saved.
 *
 * @return bool
 */
function cce_events_rsvp_default() {
	return '0' !== (string) get_option( 'cce_events_rsvp_default', '1' );
}

/**
 * New Events open with "Take RSVPs" set to the site default.
 *
 * @param array $field ACF field.
 * @return array
 */
function cce_events_rsvp_field_default( $field ) {
	$field['default_value'] = cce_events_rsvp_default() ? 1 : 0;
	return $field;
}
add_filter( 'acf/load_field/key=field_cce_series_rsvp', 'cce_events_rsvp_field_default' );

/**
 * URL of the settings screen.
 *
 * @return string
 */
function cce_events_settings_url() {
	return admin_url( 'edit.php?post_type=cce_event&page=cce-events-settings' );
}

/**
 * Add Events > Settings.
 */
function cce_events_settings_menu() {
	add_submenu_page(
		'edit.php?post_type=cce_event',
		__( 'Event Settings', 'club-connection-events' ),
		__( 'Settings', 'club-connection-events' ),
		'manage_options',
		'cce-events-settings',
		'cce_events_settings_page'
	);
}
add_action( 'admin_menu', 'cce_events_settings_menu' );

/**
 * Save handler. Runs on admin-post with a nonce and a capability check.
 */
function cce_events_settings_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'club-connection-events' ) );
	}
	check_admin_referer( 'cce_events_settings', 'cce_events_settings_nonce' );

	$venue = isset( $_POST['cce_events_default_venue'] ) ? absint( $_POST['cce_events_default_venue'] ) : 0;
	update_option( 'cce_events_default_venue', ( $venue && 'cce_host' === get_post_type( $venue ) ) ? $venue : 0, false );

	foreach ( array( 'cce_events_brand_main', 'cce_events_brand_accent' ) as $key ) {
		$color = isset( $_POST[ $key ] ) ? sanitize_hex_color( wp_unslash( $_POST[ $key ] ) ) : '';
		update_option( $key, $color ? $color : '', false );
	}
	$font = isset( $_POST['cce_events_brand_heading_font'] ) ? sanitize_text_field( wp_unslash( $_POST['cce_events_brand_heading_font'] ) ) : '';
	update_option( 'cce_events_brand_heading_font', preg_replace( '/[^A-Za-z0-9 \-]/', '', $font ), false );

	update_option( 'cce_events_rsvp_default', empty( $_POST['cce_events_rsvp_default'] ) ? '0' : '1', false );

	$notify = isset( $_POST['cce_events_notify_email'] ) ? sanitize_email( wp_unslash( $_POST['cce_events_notify_email'] ) ) : '';
	update_option( 'cce_events_notify_email', is_email( $notify ) ? $notify : '', false );

	$site = isset( $_POST['cce_events_turnstile_site'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['cce_events_turnstile_site'] ) ) ) : '';
	update_option( 'cce_events_turnstile_site', $site, false );

	if ( ! empty( $_POST['cce_events_turnstile_remove'] ) ) {
		delete_option( 'cce_events_turnstile_secret' );
	} else {
		// A key is opaque: trim it, keep it as typed. Never logged, never echoed.
		$secret = isset( $_POST['cce_events_turnstile_secret'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['cce_events_turnstile_secret'] ) ) ) : '';
		if ( '' !== $secret ) {
			if ( false === get_option( 'cce_events_turnstile_secret', false ) ) {
				add_option( 'cce_events_turnstile_secret', $secret, '', false );
			} else {
				update_option( 'cce_events_turnstile_secret', $secret, false );
			}
		}
	}

	wp_safe_redirect( add_query_arg( 'cce_settings', 'saved', cce_events_settings_url() ) );
	exit;
}
add_action( 'admin_post_cce_events_save_settings', 'cce_events_settings_save' );

/**
 * Render the settings screen.
 */
function cce_events_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$source = cce_events_turnstile_secret_source();
	$saved  = isset( $_GET['cce_settings'] ) && 'saved' === sanitize_key( wp_unslash( $_GET['cce_settings'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$ts     = cce_events_turnstile_keys();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Event Settings', 'club-connection-events' ); ?></h1>

		<?php if ( $saved ) : ?>
			<div class="notice notice-success"><p><?php esc_html_e( 'Settings saved.', 'club-connection-events' ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="cce_events_save_settings">
			<?php wp_nonce_field( 'cce_events_settings', 'cce_events_settings_nonce' ); ?>

			<h2><?php esc_html_e( 'Brand', 'club-connection-events' ); ?></h2>
			<p><?php esc_html_e( 'Colors and heading font for event pages, the events listing and the ticket box. Leave blank for the defaults.', 'club-connection-events' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="cce_events_brand_main"><?php esc_html_e( 'Main color', 'club-connection-events' ); ?></label></th>
					<td><input type="text" id="cce_events_brand_main" name="cce_events_brand_main" class="small-text" style="width:8em" value="<?php echo esc_attr( (string) get_option( 'cce_events_brand_main', '' ) ); ?>" placeholder="#3b2f28">
					<p class="description"><?php esc_html_e( 'Banners without a photo, the ticket and RSVP box.', 'club-connection-events' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="cce_events_brand_accent"><?php esc_html_e( 'Accent color', 'club-connection-events' ); ?></label></th>
					<td><input type="text" id="cce_events_brand_accent" name="cce_events_brand_accent" class="small-text" style="width:8em" value="<?php echo esc_attr( (string) get_option( 'cce_events_brand_accent', '' ) ); ?>" placeholder="#b08d57">
					<p class="description"><?php esc_html_e( 'Buttons, labels and links.', 'club-connection-events' ); ?></p></td>
				</tr>
				<tr>
					<th scope="row"><label for="cce_events_brand_heading_font"><?php esc_html_e( 'Heading font', 'club-connection-events' ); ?></label></th>
					<td><input type="text" id="cce_events_brand_heading_font" name="cce_events_brand_heading_font" class="regular-text" value="<?php echo esc_attr( (string) get_option( 'cce_events_brand_heading_font', '' ) ); ?>" placeholder="<?php esc_attr_e( 'Same as the theme', 'club-connection-events' ); ?>">
					<p class="description"><?php esc_html_e( 'A font the theme already loads, by name, for example Spectral.', 'club-connection-events' ); ?></p></td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Venue', 'club-connection-events' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="cce_events_default_venue"><?php esc_html_e( 'Default venue', 'club-connection-events' ); ?></label></th>
					<td>
						<?php
						$venues = get_posts(
							array(
								'post_type'      => 'cce_host',
								'post_status'    => 'publish',
								'posts_per_page' => 200,
								'orderby'        => 'title',
								'order'          => 'ASC',
							)
						);
						?>
						<select id="cce_events_default_venue" name="cce_events_default_venue">
							<option value="0"><?php esc_html_e( 'None', 'club-connection-events' ); ?></option>
							<?php foreach ( $venues as $v ) : ?>
								<option value="<?php echo (int) $v->ID; ?>"<?php selected( cce_events_default_venue(), $v->ID ); ?>><?php echo esc_html( get_the_title( $v ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Used for every Event and date that does not name a venue of its own. Pick a venue on an Event or date only when it happens somewhere else.', 'club-connection-events' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'RSVPs', 'club-connection-events' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Take RSVPs', 'club-connection-events' ); ?></th>
					<td>
						<label><input type="checkbox" id="cce_events_rsvp_default" name="cce_events_rsvp_default" value="1"<?php checked( cce_events_rsvp_default() ); ?>> <?php esc_html_e( 'Free events take RSVPs', 'club-connection-events' ); ?></label>
						<p class="description"><?php esc_html_e( 'Turn off to list events for promotion only: event pages show the details with no RSVP form, and buttons read Details. One Event can still take RSVPs with its own Take RSVPs switch.', 'club-connection-events' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Notices', 'club-connection-events' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="cce_events_notify_email"><?php esc_html_e( 'Send notices to', 'club-connection-events' ); ?></label></th>
					<td>
						<input type="email" id="cce_events_notify_email" name="cce_events_notify_email" class="regular-text" value="<?php echo esc_attr( (string) get_option( 'cce_events_notify_email', '' ) ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>">
						<p class="description"><?php esc_html_e( 'New RSVPs, cancellations, and the RSVP list before each date. Blank uses the site admin email.', 'club-connection-events' ); ?></p>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Cloudflare Turnstile (optional)', 'club-connection-events' ); ?></h2>
			<p><?php esc_html_e( 'The RSVP form already turns away most bots on its own. Add both keys to put a Turnstile check on it too.', 'club-connection-events' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="cce_events_turnstile_site"><?php esc_html_e( 'Site key', 'club-connection-events' ); ?></label></th>
					<td>
						<?php if ( defined( 'CCE_TURNSTILE_SITE_KEY' ) ) : ?>
							<p><?php esc_html_e( 'Set in wp-config.php.', 'club-connection-events' ); ?></p>
						<?php else : ?>
							<input type="text" id="cce_events_turnstile_site" name="cce_events_turnstile_site" class="regular-text" value="<?php echo esc_attr( (string) get_option( 'cce_events_turnstile_site', '' ) ); ?>" spellcheck="false">
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="cce_events_turnstile_secret"><?php esc_html_e( 'Secret key', 'club-connection-events' ); ?></label></th>
					<td>
						<?php if ( 'config' === $source ) : ?>
							<p><?php esc_html_e( 'Set in wp-config.php, which overrides anything saved here.', 'club-connection-events' ); ?></p>
						<?php else : ?>
							<input type="password" id="cce_events_turnstile_secret" name="cce_events_turnstile_secret" class="regular-text" autocomplete="new-password" spellcheck="false" placeholder="<?php echo 'settings' === $source ? esc_attr__( 'A key is saved. Paste a new one to replace it.', 'club-connection-events' ) : esc_attr__( 'Paste the secret key', 'club-connection-events' ); ?>">
							<?php if ( 'settings' === $source ) : ?>
								<p><label><input type="checkbox" name="cce_events_turnstile_remove" value="1"> <?php esc_html_e( 'Remove the saved key', 'club-connection-events' ); ?></label></p>
							<?php endif; ?>
						<?php endif; ?>
						<p class="description"><?php echo $ts['site'] ? esc_html__( 'Status: on. The RSVP form shows the Turnstile check.', 'club-connection-events' ) : esc_html__( 'Status: off.', 'club-connection-events' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save settings', 'club-connection-events' ) ); ?>
		</form>

		<h2><?php esc_html_e( 'RSVP confirmation email', 'club-connection-events' ); ?></h2>
		<p><?php esc_html_e( 'Guests who RSVP get a confirmation with the date, venue, calendar and map links, and a link to cancel. It uses your WooCommerce email look.', 'club-connection-events' ); ?></p>
		<p><a class="button" href="<?php echo esc_url( cce_events_rsvp_preview_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview the RSVP email', 'club-connection-events' ); ?></a></p>

		<h2><?php esc_html_e( 'RSVP list', 'club-connection-events' ); ?></h2>
		<p>
			<?php
			/* translators: %s: email address. */
			echo esc_html( sprintf( __( 'Twelve hours before each date, the list of everyone coming goes to %s.', 'club-connection-events' ), cce_events_notify_email() ) );
			?>
		</p>
		<p><a class="button" href="<?php echo esc_url( cce_events_roster_preview_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview the RSVP list', 'club-connection-events' ); ?></a></p>
	</div>
	<?php
}

/**
 * Brand settings as CSS custom properties, printed right after the plugin's
 * stylesheet so they win over its defaults.
 */
function cce_events_brand_css() {
	$vars = array();
	$main = sanitize_hex_color( (string) get_option( 'cce_events_brand_main', '' ) );
	$acc  = sanitize_hex_color( (string) get_option( 'cce_events_brand_accent', '' ) );
	$font = preg_replace( '/[^A-Za-z0-9 \-]/', '', (string) get_option( 'cce_events_brand_heading_font', '' ) );
	if ( $main ) {
		$vars[] = '--cce-blue:' . $main;
		$vars[] = '--cce-blue-dark:' . $main;
	}
	if ( $acc ) {
		$vars[] = '--cce-gold:' . $acc;
		$vars[] = '--cce-copper:' . $acc;
	}
	if ( $font ) {
		$vars[] = '--cce-heading-font:"' . $font . '",Georgia,serif';
	}
	if ( $vars ) {
		wp_add_inline_style( 'cce-events-listing', '.cce-evlist,.cce-evrot,.cce-venue,.cce-edp,.cce-occ,.cce-ed,.cce-evsub,.cce-hub-next,.cce-hub-coming,.cce-hub-empty,.cce-me{' . implode( ';', $vars ) . '}' );
	}
}
add_action( 'wp_enqueue_scripts', 'cce_events_brand_css', 15 );
