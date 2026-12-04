<?php
/**
 * The RSVP form for free Event Dates. No form plugin needed.
 *
 * Three fields: name, email, party size. A signed-in guest finds their name
 * and email filled in from their account, so RSVPing is one button.
 *
 * Event Date pages are usually served from a page cache, so the form carries
 * no nonce (one would go stale for every cached visitor). Instead:
 *
 *   honeypot   a hidden "website" field people never see. Filled means a bot.
 *   timing     a signed timestamp. Sent back in under three seconds, or
 *              more than a week later, means a bot or a stale page.
 *   rate       at most five RSVPs per visitor per ten minutes.
 *   Turnstile  optional. When both keys are saved in Events > Settings, the
 *              form shows the widget and the server verifies it.
 *
 * Each RSVP lands straight in the attendance table, one row per person per
 * date, where the door list, the RSVP list email and My Events read it. A
 * second RSVP from the same email for the same date updates that row.
 *
 * The form posts back to the Event Date page and redirects after saving, so a
 * refresh never sends it twice.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Largest party one RSVP can hold.
 *
 * @return int
 */
function cce_events_rsvp_max_party() {
	return max( 1, (int) apply_filters( 'cce_events_rsvp_max_party', 6 ) );
}

/**
 * Does this Event Date take RSVPs right now?
 *
 * Free, scheduled, with a venue set, not yet over, and the Event has RSVPs
 * turned on (its own switch, or the site default in Events > Settings).
 *
 * @param array $d Event Date data.
 * @return bool
 */
function cce_events_rsvp_enabled( array $d ) {
	// An Event's saved switch wins; an Event never saved with one follows Events > Settings.
	$flag      = (string) get_post_meta( $d['series_id'], 'cce_series_rsvp', true );
	$series_on = '' === $flag ? cce_events_rsvp_default() : '0' !== $flag;
	$on        = 'paid' !== $d['admission']
		&& 'scheduled' === $d['status']
		&& empty( $d['save_the_date'] )
		&& $series_on
		&& ! cce_events_has_ended( $d['date'], $d['start'], $d['end'], time() );
	return (bool) apply_filters( 'cce_events_rsvp_enabled', $on, $d );
}

/**
 * Signed timing token: "time.signature".
 *
 * @param int $time Unix time.
 * @return string
 */
function cce_events_rsvp_token( $time ) {
	$time = (int) $time;
	return $time . '.' . substr( hash_hmac( 'sha256', 'cce-rsvp-form|' . $time, wp_salt( 'nonce' ) ), 0, 20 );
}

/**
 * Is the timing token genuine, and was the form open a plausible length of time?
 *
 * @param string $token Token from the form.
 * @return bool
 */
function cce_events_rsvp_token_ok( $token ) {
	$parts = explode( '.', (string) $token );
	if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
		return false;
	}
	if ( ! hash_equals( cce_events_rsvp_token( (int) $parts[0] ), (string) $token ) ) {
		return false;
	}
	$age = time() - (int) $parts[0];
	return $age >= 3 && $age <= WEEK_IN_SECONDS; // A week covers long page-cache lifetimes.
}

/**
 * A short, salted fingerprint of the visitor's IP, for rate limiting. The IP
 * itself is never stored.
 *
 * @return string
 */
function cce_events_rsvp_visitor() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	return substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 16 );
}

/**
 * Count one attempt and say whether the visitor is over the limit.
 *
 * @return bool True when over.
 */
function cce_events_rsvp_rate_limited() {
	$key   = 'cce_rsvp_rate_' . cce_events_rsvp_visitor();
	$count = (int) get_transient( $key );
	if ( $count >= (int) apply_filters( 'cce_events_rsvp_rate_limit', 5 ) ) {
		return true;
	}
	set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );
	return false;
}

/**
 * Turnstile keys, when both are set.
 *
 * @return array site, secret. Empty strings when Turnstile is off.
 */
function cce_events_turnstile_keys() {
	$site   = defined( 'CCE_TURNSTILE_SITE_KEY' ) ? (string) CCE_TURNSTILE_SITE_KEY : (string) get_option( 'cce_events_turnstile_site', '' );
	$secret = cce_events_turnstile_secret();
	if ( '' === $site || '' === $secret ) {
		return array(
			'site'   => '',
			'secret' => '',
		);
	}
	return array(
		'site'   => $site,
		'secret' => $secret,
	);
}

/**
 * Verify a Turnstile response with Cloudflare. Fails closed.
 *
 * @param string $token  Widget response.
 * @param string $secret Secret key.
 * @return bool
 */
function cce_events_turnstile_verify( $token, $secret ) {
	if ( '' === $token ) {
		return false;
	}
	$ip       = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$response = wp_remote_post(
		'https://challenges.cloudflare.com/turnstile/v0/siteverify',
		array(
			'timeout' => 10,
			'body'    => array(
				'secret'   => $secret,
				'response' => $token,
				'remoteip' => $ip,
			),
		)
	);
	if ( is_wp_error( $response ) ) {
		return false;
	}
	$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	return is_array( $body ) && ! empty( $body['success'] );
}

/**
 * The RSVP section for an Event Date page.
 *
 * @param array $d Event Date data.
 * @return string
 */
function cce_events_rsvp_box( array $d ) {
	if ( ! cce_events_rsvp_enabled( $d ) ) {
		return '';
	}

	$user   = wp_get_current_user();
	$name   = $user->exists() ? trim( $user->first_name . ' ' . $user->last_name ) : '';
	$name   = '' !== $name ? $name : ( $user->exists() ? $user->display_name : '' );
	$email  = $user->exists() ? $user->user_email : '';
	$notice = isset( $_GET['rsvp'] ) ? sanitize_key( wp_unslash( $_GET['rsvp'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$uid    = 'cce-rsvp-' . (int) $d['id'];
	$ts     = cce_events_turnstile_keys();
	$host   = $d['host'];
	$who    = $host && $host['people'] ? cce_events_join_names( $host['people'] ) : __( 'we', 'club-connection-events' );

	$notes = array(
		'done'    => __( "You're on the list. A confirmation is on its way to your inbox.", 'club-connection-events' ),
		'invalid' => __( 'Please add your name and a working email address.', 'club-connection-events' ),
		'check'   => __( 'We could not confirm that came from a person. Please try again.', 'club-connection-events' ),
		'slow'    => __( 'Too many tries in a row. Please wait a few minutes and try again.', 'club-connection-events' ),
		'closed'  => __( 'RSVPs for this date are closed.', 'club-connection-events' ),
	);

	if ( $ts['site'] ) {
		wp_enqueue_script( 'cce-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Cloudflare serves one current version.
	}

	ob_start();
	?>
	<section id="rsvp" class="cce-ed-rsvp">
		<div class="cce-ed-rsvp-intro">
			<h2 class="cce-ed-h2"><?php esc_html_e( 'RSVP', 'club-connection-events' ); ?></h2>
			<p>
				<?php
				/* translators: %s: host names, or "we". */
				echo esc_html( sprintf( __( 'Free to attend. RSVP so %s know how many to expect.', 'club-connection-events' ), $who ) );
				?>
			</p>
			<p class="cce-ed-rsvp-for">
				<?php
				/* translators: %s: date. */
				echo esc_html( sprintf( __( 'Your RSVP is for %s.', 'club-connection-events' ), cce_events_format_date( $d['date'] ) ) );
				?>
			</p>
		</div>
		<div class="cce-ed-rsvp-form">
			<?php if ( isset( $notes[ $notice ] ) ) : ?>
				<p class="cce-rsvp-note cce-rsvp-note--<?php echo esc_attr( $notice ); ?>" role="status"><?php echo esc_html( $notes[ $notice ] ); ?></p>
			<?php endif; ?>
			<?php if ( 'done' !== $notice ) : ?>
				<form class="cce-rsvp-form" method="post" action="<?php echo esc_url( $d['url'] ); ?>#rsvp">
					<input type="hidden" name="cce_rsvp_event" value="<?php echo (int) $d['id']; ?>">
					<input type="hidden" name="cce_rsvp_t" value="<?php echo esc_attr( cce_events_rsvp_token( time() ) ); ?>">
					<p class="cce-rsvp-hp" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;">
						<label><?php esc_html_e( 'Leave this empty', 'club-connection-events' ); ?> <input type="text" name="cce_website" value="" tabindex="-1" autocomplete="off"></label>
					</p>
					<p>
						<label for="<?php echo esc_attr( $uid ); ?>-name"><?php esc_html_e( 'Name', 'club-connection-events' ); ?></label>
						<input id="<?php echo esc_attr( $uid ); ?>-name" type="text" name="cce_rsvp_name" value="<?php echo esc_attr( $name ); ?>" autocomplete="name" maxlength="120" required>
					</p>
					<p>
						<label for="<?php echo esc_attr( $uid ); ?>-email"><?php esc_html_e( 'Email', 'club-connection-events' ); ?></label>
						<input id="<?php echo esc_attr( $uid ); ?>-email" type="email" name="cce_rsvp_email" value="<?php echo esc_attr( $email ); ?>" autocomplete="email" maxlength="190" required>
					</p>
					<p>
						<label for="<?php echo esc_attr( $uid ); ?>-party"><?php esc_html_e( 'How many people, counting you?', 'club-connection-events' ); ?></label>
						<select id="<?php echo esc_attr( $uid ); ?>-party" name="cce_rsvp_party">
							<?php for ( $i = 1, $max = cce_events_rsvp_max_party(); $i <= $max; $i++ ) : ?>
								<option value="<?php echo (int) $i; ?>"><?php echo (int) $i; ?></option>
							<?php endfor; ?>
						</select>
					</p>
					<?php if ( $ts['site'] ) : ?>
						<div class="cf-turnstile" data-sitekey="<?php echo esc_attr( $ts['site'] ); ?>"></div>
					<?php endif; ?>
					<p><button type="submit" class="cce-btn"><?php esc_html_e( 'RSVP', 'club-connection-events' ); ?></button></p>
				</form>
			<?php endif; ?>
		</div>
	</section>
	<?php
	return (string) ob_get_clean();
}

/**
 * Handle a submitted RSVP, then redirect back to the form.
 */
function cce_events_rsvp_handle() {
	if ( empty( $_POST['cce_rsvp_event'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- cached public form; see the file header for the checks used instead.
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing
	$occ_id = absint( $_POST['cce_rsvp_event'] );
	$d      = cce_events_occurrence_data( $occ_id );
	if ( ! $d ) {
		return;
	}
	$back = function ( $state ) use ( $d ) {
		wp_safe_redirect( add_query_arg( 'rsvp', $state, $d['url'] ) . '#rsvp' );
		exit;
	};

	if ( ! cce_events_rsvp_enabled( $d ) ) {
		$back( 'closed' );
	}
	if ( ! empty( $_POST['cce_website'] ) || ! cce_events_rsvp_token_ok( isset( $_POST['cce_rsvp_t'] ) ? sanitize_text_field( wp_unslash( $_POST['cce_rsvp_t'] ) ) : '' ) ) {
		$back( 'check' );
	}
	if ( cce_events_rsvp_rate_limited() ) {
		$back( 'slow' );
	}
	$ts = cce_events_turnstile_keys();
	if ( $ts['secret'] && ! cce_events_turnstile_verify( isset( $_POST['cf-turnstile-response'] ) ? sanitize_text_field( wp_unslash( $_POST['cf-turnstile-response'] ) ) : '', $ts['secret'] ) ) {
		$back( 'check' );
	}

	$name  = isset( $_POST['cce_rsvp_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['cce_rsvp_name'] ) ) ) : '';
	$email = isset( $_POST['cce_rsvp_email'] ) ? strtolower( sanitize_email( wp_unslash( $_POST['cce_rsvp_email'] ) ) ) : '';
	$party = isset( $_POST['cce_rsvp_party'] ) ? min( cce_events_rsvp_max_party(), max( 1, absint( $_POST['cce_rsvp_party'] ) ) ) : 1;
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	if ( '' === $name || ! is_email( $email ) ) {
		$back( 'invalid' );
	}

	// Tie the row to the signed-in account only when the RSVP uses its email.
	// Otherwise the attendance table matches the email to an account itself.
	$user    = wp_get_current_user();
	$user_id = ( $user->exists() && strtolower( $user->user_email ) === $email ) ? (int) $user->ID : 0;

	$row_id = cce_events_attendance_record(
		$occ_id,
		array(
			'type'    => 'rsvp',
			'email'   => $email,
			'name'    => $name,
			'user_id' => $user_id,
			'party'   => $party,
			'source'  => 'form',
		)
	);
	if ( ! $row_id ) {
		$back( 'invalid' );
	}

	cce_events_rsvp_send_confirmation( $row_id );
	cce_events_rsvp_notify_admin( $row_id );

	/**
	 * After an RSVP is saved and the emails have gone.
	 *
	 * @param int   $row_id Attendance row ID.
	 * @param array $d      Event Date data.
	 */
	do_action( 'cce_events_rsvp_saved', $row_id, $d );

	$back( 'done' );
}
add_action( 'wp_loaded', 'cce_events_rsvp_handle', 25 );
