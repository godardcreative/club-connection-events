<?php
/**
 * Cancel an RSVP.
 *
 * One function does the cancelling, and three doors lead to it:
 *
 *   1. The "Cancel your RSVP" link in the confirmation email. The link carries
 *      a signed key tied to the attendance row, so guests need no login.
 *      Opening it shows a confirm page; only the button press cancels, so mail
 *      scanners that follow links can't cancel anyone.
 *   2. "Can't make it?" under each card in My Events.
 *   3. The Cancel button on the door list (wp-admin).
 *
 * Cancelling clears rsvp_at on the row and stamps cancelled_at, so the history
 * stays. RSVPing again brings the row back.
 *
 * Paid tickets are out of scope: a WooCommerce refund releases the seat.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signed key for one attendance row.
 *
 * @param int    $row_id Attendance row ID.
 * @param string $email  Email on the row.
 * @return string
 */
function cce_events_cancel_key( $row_id, $email ) {
	return substr( hash_hmac( 'sha256', 'cce-rsvp-cancel|' . absint( $row_id ) . '|' . strtolower( trim( (string) $email ) ), wp_salt( 'auth' ) ), 0, 32 );
}

/**
 * Cancel link for one attendance row.
 *
 * @param int    $row_id Attendance row ID.
 * @param string $email  Email on the row.
 * @return string
 */
function cce_events_cancel_url( $row_id, $email ) {
	return add_query_arg(
		array(
			'cce_rsvp_cancel' => absint( $row_id ),
			'k'               => cce_events_cancel_key( $row_id, $email ),
		),
		home_url( '/' )
	);
}

/**
 * One RSVP, with the fields this file needs.
 *
 * @param int $row_id Attendance row ID.
 * @return array|null id, status (live|cancelled|ticket), email, name, first, occ_id.
 */
function cce_events_cancel_entry( $row_id ) {
	$row = cce_events_attendance_get( $row_id );
	if ( ! $row ) {
		return null;
	}
	$parts  = preg_split( '/\s+/', trim( (string) $row->name ) );
	$status = 'live';
	if ( (int) $row->order_id ) {
		$status = 'ticket';
	} elseif ( null === $row->rsvp_at ) {
		$status = 'cancelled';
	}
	return array(
		'id'     => (int) $row->id,
		'status' => $status,
		'email'  => strtolower( (string) $row->email ),
		'first'  => $parts ? (string) $parts[0] : '',
		'name'   => (string) $row->name,
		'occ_id' => (int) $row->event_id,
	);
}

/**
 * Whether an Event Date is still ahead (today counts).
 *
 * @param int $occ_id Event Date ID.
 * @return bool
 */
function cce_events_cancel_is_upcoming( $occ_id ) {
	$d = $occ_id ? cce_events_occurrence_data( $occ_id ) : null;
	return $d && $d['date'] >= current_time( 'Y-m-d' );
}

/**
 * Cancel an RSVP. Rows from a paid order, or already checked in, stay.
 *
 * @param int   $row_id Attendance row ID.
 * @param array $args   by ('link'|'member'|'admin').
 * @return array|WP_Error The entry, on success.
 */
function cce_events_cancel_rsvp( $row_id, array $args = array() ) {
	global $wpdb;

	$args  = wp_parse_args( $args, array( 'by' => 'link' ) );
	$entry = cce_events_cancel_entry( $row_id );
	if ( ! $entry ) {
		return new WP_Error( 'cce_cancel_missing', __( 'RSVP not found.', 'club-connection-events' ) );
	}
	if ( 'ticket' === $entry['status'] ) {
		return new WP_Error( 'cce_cancel_ticket', __( 'This is a paid ticket. Refund the order in WooCommerce to release it.', 'club-connection-events' ) );
	}

	$table = cce_events_attendance_table();
	$now   = current_time( 'mysql', true );
	$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET rsvp_at = NULL, cancelled_at = %s, updated_at = %s WHERE id = %d AND checked_in_at IS NULL AND order_id = 0", $now, $now, $entry['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	/**
	 * After an RSVP is cancelled.
	 *
	 * @param array  $entry The entry (id, email, name, occ_id, ...).
	 * @param string $by    link, member or admin.
	 */
	do_action( 'cce_events_rsvp_cancelled', $entry, $args['by'] );

	return $entry;
}

/**
 * Tell the winery when guests cancel for themselves (an admin cancel needs no notice).
 *
 * @param array  $entry The entry.
 * @param string $by    Who cancelled.
 */
function cce_events_cancel_notify( $entry, $by ) {
	if ( 'admin' === $by || ! apply_filters( 'cce_events_cancel_notify', true, $entry ) ) {
		return;
	}
	$d    = $entry['occ_id'] ? cce_events_occurrence_data( $entry['occ_id'] ) : null;
	$what = $d ? $d['series_title'] . ', ' . date_i18n( 'M j', strtotime( $d['date'] . ' 12:00:00' ) ) : __( 'an event', 'club-connection-events' );
	$who  = $entry['name'] ? $entry['name'] : $entry['email'];

	/* translators: 1: name, 2: event. */
	$subject = sprintf( __( 'RSVP cancelled: %1$s, %2$s', 'club-connection-events' ), $who, $what );
	$body    = '<p>' . sprintf( /* translators: 1: name, 2: email, 3: event. */ esc_html__( '%1$s (%2$s) cancelled the RSVP for %3$s. The door list is up to date.', 'club-connection-events' ), esc_html( $who ), esc_html( $entry['email'] ), esc_html( $what ) ) . '</p>';
	cce_events_rsvp_send( cce_events_notify_email(), $subject, __( 'RSVP cancelled', 'club-connection-events' ), $body );
}
add_action( 'cce_events_rsvp_cancelled', 'cce_events_cancel_notify', 10, 2 );

/**
 * The cancel page: ?cce_rsvp_cancel=<row>&k=<key>.
 */
function cce_events_cancel_route() {
	if ( ! isset( $_GET['cce_rsvp_cancel'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed key below.
		return;
	}
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );

	$entry_id = absint( wp_unslash( $_GET['cce_rsvp_cancel'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$key      = isset( $_REQUEST['k'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['k'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$entry    = cce_events_cancel_entry( $entry_id );
	$d        = $entry && $entry['occ_id'] ? cce_events_occurrence_data( $entry['occ_id'] ) : null;

	if ( ! $entry || '' === $key || ! hash_equals( cce_events_cancel_key( $entry['id'], $entry['email'] ), $key ) ) {
		cce_events_cancel_page( 'invalid', null, null );
	}
	if ( ! cce_events_cancel_is_upcoming( $entry['occ_id'] ) ) {
		cce_events_cancel_page( 'past', $entry, $d );
	}
	if ( 'cancelled' === $entry['status'] ) {
		cce_events_cancel_page( 'already', $entry, $d );
	}
	if ( 'ticket' === $entry['status'] ) {
		cce_events_cancel_page( 'ticket', $entry, $d );
	}

	if ( 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) && isset( $_POST['cce_confirm_cancel'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput,WordPress.Security.NonceVerification.Missing -- the signed key is the check; it works for guests, a nonce would not.
		$by     = ( is_user_logged_in() && strtolower( wp_get_current_user()->user_email ) === $entry['email'] ) ? 'member' : 'link';
		$result = cce_events_cancel_rsvp( $entry['id'], array( 'by' => $by ) );
		cce_events_cancel_page( is_wp_error( $result ) ? 'invalid' : 'done', $entry, $d );
	}

	cce_events_cancel_page( 'confirm', $entry, $d, $key );
}
add_action( 'template_redirect', 'cce_events_cancel_route', 1 );

/**
 * Render the cancel page and stop.
 *
 * @param string     $state confirm, done, already, past or invalid.
 * @param array|null $entry The entry.
 * @param array|null $d     Event Date data.
 * @param string     $key   Signed key (confirm state).
 */
function cce_events_cancel_page( $state, $entry, $d, $key = '' ) {
	$event = $d ? $d['series_title'] : __( 'this event', 'club-connection-events' );
	$when  = $d ? date_i18n( 'l, F j', strtotime( $d['date'] . ' 12:00:00' ) ) : '';
	$first = $entry && $entry['first'] ? $entry['first'] : '';

	$events_url = cce_events_listing_url();
	$event_url  = $d ? $d['url'] : $events_url;

	switch ( $state ) {
		case 'confirm':
			$eyebrow = __( "Can't make it?", 'club-connection-events' );
			$heading = $first ? sprintf( /* translators: %s: first name. */ __( 'Cancel your RSVP, %s?', 'club-connection-events' ), $first ) : __( 'Cancel your RSVP?', 'club-connection-events' );
			$body    = $when
				? sprintf( /* translators: 1: event, 2: date. */ __( 'This takes you off the list for %1$s on %2$s, so we can plan for one fewer.', 'club-connection-events' ), $event, $when )
				: sprintf( /* translators: %s: event. */ __( 'This takes you off the list for %s, so we can plan for one fewer.', 'club-connection-events' ), $event );
			break;
		case 'done':
			$eyebrow = __( "You're off the list", 'club-connection-events' );
			$heading = __( 'Thanks for letting us know.', 'club-connection-events' );
			$body    = __( "We'll miss you this time. There's a place for you at the next one.", 'club-connection-events' );
			break;
		case 'already':
			$eyebrow = __( 'All set', 'club-connection-events' );
			$heading = __( 'Your RSVP is already cancelled.', 'club-connection-events' );
			$body    = __( 'Changed your mind? You can RSVP again from the event page.', 'club-connection-events' );
			break;
		case 'ticket':
			$eyebrow = __( 'Paid ticket', 'club-connection-events' );
			$heading = __( 'This spot is a paid ticket.', 'club-connection-events' );
			$body    = __( 'Reply to your order email and we will take care of it.', 'club-connection-events' );
			break;
		case 'past':
			$eyebrow = __( 'This one has passed', 'club-connection-events' );
			$heading = $when ? sprintf( /* translators: 1: event, 2: date. */ __( '%1$s on %2$s has already happened.', 'club-connection-events' ), $event, $when ) : __( 'This event has already happened.', 'club-connection-events' );
			$body    = __( "Here's what's coming up next.", 'club-connection-events' );
			break;
		default:
			$eyebrow = __( 'Link not working', 'club-connection-events' );
			$heading = __( "We couldn't find that RSVP.", 'club-connection-events' );
			$body    = __( "Reply to your confirmation email and we'll take care of it.", 'club-connection-events' );
	}

	$c     = cce_events_email_colors();
	$blue  = $c['base'];
	$gold  = $c['base'];
	$ink   = '#2A2A01';
	$serif = "Georgia,'Times New Roman',serif";
	$sans  = 'Arial,Helvetica,sans-serif';
	$btn   = 'display:inline-block;padding:14px 26px;font-family:' . $sans . ';font-size:13px;font-weight:700;letter-spacing:2px;text-transform:uppercase;text-decoration:none;border-radius:2px;cursor:pointer;';

	status_header( 'invalid' === $state ? 404 : 200 );
	header( 'Content-Type: text/html; charset=utf-8' );
	?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?php echo esc_html( wp_strip_all_tags( $heading ) . ' | ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?></title>
<style>
body{margin:0;background:#f5f2ee;color:<?php echo esc_attr( $ink ); ?>;font-family:<?php echo esc_attr( $sans ); ?>}
.cce-c{max-width:560px;margin:0 auto;padding:40px 16px}
.cce-c-card{background:#fff;padding:36px 32px 40px}
.cce-c-logo{display:block;width:180px;max-width:100%;height:auto;margin:0 auto 24px}
.cce-c-site{display:block;text-align:center;margin:0 0 24px;font-family:<?php echo esc_attr( $serif ); ?>;font-size:24px;color:<?php echo esc_attr( $ink ); ?>;text-decoration:none}
.cce-c-bar{height:4px;background:<?php echo esc_attr( $gold ); ?>;margin:0 -32px 32px}
.cce-c-eyebrow{margin:0 0 10px;font-size:12px;letter-spacing:3px;text-transform:uppercase;color:#6b625a}
h1{margin:0 0 16px;font-family:<?php echo esc_attr( $serif ); ?>;font-weight:normal;font-size:30px;line-height:1.2;color:<?php echo esc_attr( $blue ); ?>}
p{font-size:16px;line-height:1.6}
.cce-c-actions{display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin-top:28px}
.cce-c-actions form{margin:0}
.cce-c-actions button{border:0}
.cce-c-secondary{font-size:15px;color:<?php echo esc_attr( $blue ); ?>}
</style>
</head>
<body>
<main class="cce-c">
	<div class="cce-c-card">
		<?php $logo = cce_events_logo_url(); ?>
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>">
			<?php if ( $logo ) : ?>
				<img class="cce-c-logo" src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?>">
			<?php else : ?>
				<span class="cce-c-site"><?php echo esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?></span>
			<?php endif; ?>
		</a>
		<div class="cce-c-bar"></div>
		<p class="cce-c-eyebrow"><?php echo esc_html( $eyebrow ); ?></p>
		<h1><?php echo esc_html( $heading ); ?></h1>
		<p><?php echo esc_html( $body ); ?></p>
		<div class="cce-c-actions">
		<?php if ( 'confirm' === $state ) : ?>
			<form method="post" action="<?php echo esc_url( cce_events_cancel_url( $entry['id'], $entry['email'] ) ); ?>">
				<input type="hidden" name="k" value="<?php echo esc_attr( $key ); ?>">
				<button type="submit" name="cce_confirm_cancel" value="1" style="<?php echo esc_attr( $btn . 'background:' . $gold . ';color:#ffffff;' ); ?>"><?php esc_html_e( 'Cancel my RSVP', 'club-connection-events' ); ?></button>
			</form>
			<a class="cce-c-secondary" href="<?php echo esc_url( $event_url ); ?>"><?php esc_html_e( 'Keep my spot', 'club-connection-events' ); ?></a>
		<?php elseif ( 'already' === $state ) : ?>
			<a href="<?php echo esc_url( $event_url ); ?>" style="<?php echo esc_attr( $btn . 'background:' . $gold . ';color:#ffffff;' ); ?>"><?php esc_html_e( 'Back to the event', 'club-connection-events' ); ?></a>
		<?php else : ?>
			<a href="<?php echo esc_url( $events_url ); ?>" style="<?php echo esc_attr( $btn . 'background:' . $gold . ';color:#ffffff;' ); ?>"><?php esc_html_e( 'See upcoming events', 'club-connection-events' ); ?></a>
			<?php if ( 'done' === $state ) : ?>
				<a class="cce-c-secondary" href="<?php echo esc_url( $event_url ); ?>"><?php esc_html_e( 'Changed your mind? RSVP again', 'club-connection-events' ); ?></a>
			<?php endif; ?>
		<?php endif; ?>
		</div>
	</div>
</main>
</body>
</html>
	<?php
	exit;
}
