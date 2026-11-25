<?php
/**
 * Cancel an RSVP.
 *
 * One function does the cancelling, and three doors lead to it:
 *
 *   1. The "Cancel your RSVP" link in the confirmation email. The link carries
 *      a signed key tied to the Fluent Forms entry, so guests need no login.
 *      Opening it shows a confirm page; only the button press cancels, so mail
 *      scanners that follow links can't cancel anyone.
 *   2. "Can't make it?" under each card in My Events > You're going.
 *   3. Trashing the entry in Fluent Forms (wp-admin). That is the admin cancel
 *      button: it now also clears the attendance row. Restoring the entry from
 *      the trash puts the RSVP back.
 *
 * Cancelling trashes the Fluent Forms entry (the RSVP list to hello@ skips
 * trashed entries), clears rsvp_at on the attendance row and stamps
 * cancelled_at, so the history stays. RSVPing again brings the row back.
 *
 * Paid tickets are out of scope: a WooCommerce refund releases the seat.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signed key for one entry.
 *
 * @param int    $entry_id Fluent Forms entry ID.
 * @param string $email    Email on the entry.
 * @return string
 */
function cce_events_cancel_key( $entry_id, $email ) {
	return substr( hash_hmac( 'sha256', 'cce-rsvp-cancel|' . absint( $entry_id ) . '|' . strtolower( trim( (string) $email ) ), wp_salt( 'auth' ) ), 0, 32 );
}

/**
 * Cancel link for one entry.
 *
 * @param int    $entry_id Fluent Forms entry ID.
 * @param string $email    Email on the entry.
 * @return string
 */
function cce_events_cancel_url( $entry_id, $email ) {
	return add_query_arg(
		array(
			'cce_rsvp_cancel' => absint( $entry_id ),
			'k'               => cce_events_cancel_key( $entry_id, $email ),
		),
		home_url( '/' )
	);
}

/**
 * One RSVP entry, with the fields this file needs.
 *
 * @param int $entry_id Fluent Forms entry ID.
 * @return array|null id, form_id, status, email, name, first, occ_id, source_url, created_at.
 */
function cce_events_cancel_entry( $entry_id ) {
	global $wpdb;
	$table = $wpdb->prefix . 'fluentform_submissions';
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT id, form_id, status, response, source_url, created_at FROM {$table} WHERE id = %d", absint( $entry_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $row || ! in_array( (int) $row->form_id, cce_events_rsvp_form_ids(), true ) ) {
		return null;
	}

	$r     = json_decode( (string) $row->response, true );
	$r     = is_array( $r ) ? $r : array();
	$first = isset( $r['names']['first_name'] ) ? sanitize_text_field( $r['names']['first_name'] ) : '';
	$last  = isset( $r['names']['last_name'] ) ? sanitize_text_field( $r['names']['last_name'] ) : '';
	$embed = isset( $r['__fluent_form_embded_post_id'] ) ? absint( $r['__fluent_form_embded_post_id'] ) : 0;

	$occ_id = ( $embed && 'cce_event_date' === get_post_type( $embed ) ) ? $embed : 0;
	if ( ! $occ_id ) {
		// RSVPs sent from a series page were matched to a date when recorded.
		$table_a = cce_events_attendance_table();
		$occ_id  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$table_a} WHERE rsvp_entry_id = %d LIMIT 1", (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	return array(
		'id'         => (int) $row->id,
		'form_id'    => (int) $row->form_id,
		'status'     => (string) $row->status,
		'email'      => strtolower( isset( $r['email'] ) ? sanitize_email( $r['email'] ) : '' ),
		'first'      => $first,
		'name'       => trim( $first . ' ' . $last ),
		'occ_id'     => $occ_id,
		'source_url' => (string) $row->source_url,
		'created_at' => (string) $row->created_at,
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
 * Cancel an RSVP.
 *
 * @param int   $entry_id Fluent Forms entry ID.
 * @param array $args     by ('link'|'member'|'admin'), trash (bool, trash the entry).
 * @return array|WP_Error The entry, on success.
 */
function cce_events_cancel_rsvp( $entry_id, array $args = array() ) {
	global $wpdb;

	$args  = wp_parse_args( $args, array( 'by' => 'link', 'trash' => true ) );
	$entry = cce_events_cancel_entry( $entry_id );
	if ( ! $entry ) {
		return new WP_Error( 'cce_cancel_missing', __( 'RSVP not found.', 'club-connection-events' ) );
	}

	$ids = array( $entry['id'] );

	if ( $args['trash'] ) {
		// The same person may have sent the form twice for one date. Trash
		// every live entry from her for that date, so the list drops her.
		$table = $wpdb->prefix . 'fluentform_submissions';
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, response, source_url FROM {$table} WHERE form_id = %d AND status <> 'trashed' AND response LIKE %s", $entry['form_id'], '%' . $wpdb->esc_like( $entry['email'] ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $rows as $row ) {
			$r     = json_decode( (string) $row->response, true );
			$email = is_array( $r ) && isset( $r['email'] ) ? strtolower( sanitize_email( $r['email'] ) ) : '';
			$embed = is_array( $r ) && isset( $r['__fluent_form_embded_post_id'] ) ? absint( $r['__fluent_form_embded_post_id'] ) : 0;
			$same  = ( $entry['occ_id'] && $embed === $entry['occ_id'] ) || $row->source_url === $entry['source_url'];
			if ( $email === $entry['email'] && $same ) {
				$ids[] = (int) $row->id;
			}
		}
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		$in  = implode( ',', $ids );
		$wpdb->query( "UPDATE {$table} SET status = 'trashed', updated_at = '" . esc_sql( current_time( 'mysql' ) ) . "' WHERE id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- integers only.
	}

	// Attendance: clear the RSVP, keep the row. Check-ins and paid tickets stay.
	$table_a = cce_events_attendance_table();
	$in      = implode( ',', array_map( 'intval', $ids ) );
	$where   = $entry['occ_id']
		? $wpdb->prepare( "( rsvp_entry_id IN ({$in}) OR ( event_id = %d AND email = %s ) )", $entry['occ_id'], $entry['email'] ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		: "rsvp_entry_id IN ({$in})";
	$wpdb->query( $wpdb->prepare( "UPDATE {$table_a} SET rsvp_at = NULL, cancelled_at = %s, updated_at = %s WHERE {$where} AND checked_in_at IS NULL AND order_id = 0", current_time( 'mysql', true ), current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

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
 * Tell hello@ when someone cancels herself (an admin cancel needs no notice).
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
	$to   = apply_filters( 'cce_events_cancel_notify_to', 'hello@tlcsoco.com', $entry );

	$subject = wp_specialchars_decode( html_entity_decode( sprintf( /* translators: 1: name, 2: event. */ __( 'RSVP cancelled: %1$s, %2$s', 'club-connection-events' ), $who, $what ), ENT_QUOTES, 'UTF-8' ), ENT_QUOTES );
	$html    = '<p style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#2A2A01;">'
		. sprintf( /* translators: 1: name, 2: email, 3: event. */ esc_html__( '%1$s (%2$s) cancelled her RSVP for %3$s from the link on the site. She is off the RSVP list.', 'club-connection-events' ), esc_html( $who ), esc_html( $entry['email'] ), esc_html( $what ) )
		. '</p>';
	cce_events_rsvp_send( $to, $subject, $html );
}
add_action( 'cce_events_rsvp_cancelled', 'cce_events_cancel_notify', 10, 2 );

/**
 * Fluent Forms admin: trashing an RSVP entry cancels it; restoring puts it back.
 *
 * @param int    $entry_id Entry ID.
 * @param string $status   New status.
 */
function cce_events_cancel_on_status( $entry_id, $status ) {
	global $wpdb;
	if ( 'trashed' === $status ) {
		cce_events_cancel_rsvp( $entry_id, array( 'by' => 'admin', 'trash' => false ) );
		return;
	}
	if ( ! in_array( $status, array( 'read', 'unread', 'restore', 'restored' ), true ) ) {
		return;
	}
	$entry = cce_events_cancel_entry( $entry_id );
	if ( ! $entry ) {
		return;
	}
	$table_a = cce_events_attendance_table();
	$wpdb->query( $wpdb->prepare( "UPDATE {$table_a} SET rsvp_at = %s, cancelled_at = NULL, updated_at = %s WHERE rsvp_entry_id = %d AND cancelled_at IS NOT NULL", get_gmt_from_date( $entry['created_at'] ), current_time( 'mysql', true ), $entry['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}
add_action( 'fluentform/after_submission_status_update', 'cce_events_cancel_on_status', 10, 2 );

/**
 * Fluent Forms admin: deleting RSVP entries cancels them too.
 *
 * @param int[] $ids     Entry IDs.
 * @param int   $form_id Form ID.
 */
function cce_events_cancel_on_delete( $ids, $form_id ) {
	if ( ! in_array( absint( $form_id ), cce_events_rsvp_form_ids(), true ) ) {
		return;
	}
	foreach ( (array) $ids as $id ) {
		cce_events_cancel_rsvp( $id, array( 'by' => 'admin', 'trash' => false ) );
	}
}
add_action( 'fluentform/before_deleting_entries', 'cce_events_cancel_on_delete', 10, 2 );

/**
 * The cancel page: ?cce_rsvp_cancel=<entry>&k=<key>.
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
	if ( 'trashed' === $entry['status'] ) {
		cce_events_cancel_page( 'already', $entry, $d );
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

	$events_url = home_url( '/events/' );
	$event_url  = $d ? $d['url'] : $events_url;

	switch ( $state ) {
		case 'confirm':
			$eyebrow = __( "Can't make it?", 'club-connection-events' );
			$heading = $first ? sprintf( /* translators: %s: first name. */ __( 'Cancel your RSVP, %s?', 'club-connection-events' ), $first ) : __( 'Cancel your RSVP?', 'club-connection-events' );
			$body    = $when
				? sprintf( /* translators: 1: event, 2: date. */ __( 'This takes you off the list for %1$s on %2$s, and our hosts will know to expect one fewer.', 'club-connection-events' ), $event, $when )
				: sprintf( /* translators: %s: event. */ __( 'This takes you off the list for %s, and our hosts will know to expect one fewer.', 'club-connection-events' ), $event );
			break;
		case 'done':
			$eyebrow = __( "You're off the list", 'club-connection-events' );
			$heading = __( 'Thanks for letting us know.', 'club-connection-events' );
			$body    = __( "We'll miss you this time. There's a seat for you at the next one.", 'club-connection-events' );
			break;
		case 'already':
			$eyebrow = __( 'All set', 'club-connection-events' );
			$heading = __( 'Your RSVP is already cancelled.', 'club-connection-events' );
			$body    = __( 'Changed your mind? You can RSVP again from the event page.', 'club-connection-events' );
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

	$blue  = '#005E8C';
	$gold  = '#F9BE4A';
	$ink   = '#2A2A01';
	$serif = "'DM Serif Display',Georgia,'Times New Roman',serif";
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
<title><?php echo esc_html( wp_strip_all_tags( $heading ) . ' | The Launch Collective' ); ?></title>
<style>
body{margin:0;background:#f3efe6;color:<?php echo esc_attr( $ink ); ?>;font-family:<?php echo esc_attr( $sans ); ?>}
.cce-c{max-width:560px;margin:0 auto;padding:40px 16px}
.cce-c-card{background:#fff;padding:36px 32px 40px}
.cce-c-logo{display:block;width:180px;max-width:100%;height:auto;margin:0 auto 24px}
.cce-c-bar{height:8px;background:<?php echo esc_attr( $gold ); ?>;margin:0 -32px 32px}
.cce-c-eyebrow{margin:0 0 10px;font-size:12px;letter-spacing:3px;text-transform:uppercase;color:#9a5a38}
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
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><img class="cce-c-logo" src="<?php echo esc_url( cce_events_email_logo_url() ); ?>" alt="The Launch Collective Sonoma County"></a>
		<div class="cce-c-bar"></div>
		<p class="cce-c-eyebrow"><?php echo esc_html( $eyebrow ); ?></p>
		<h1><?php echo esc_html( $heading ); ?></h1>
		<p><?php echo esc_html( $body ); ?></p>
		<div class="cce-c-actions">
		<?php if ( 'confirm' === $state ) : ?>
			<form method="post" action="<?php echo esc_url( cce_events_cancel_url( $entry['id'], $entry['email'] ) ); ?>">
				<input type="hidden" name="k" value="<?php echo esc_attr( $key ); ?>">
				<button type="submit" name="cce_confirm_cancel" value="1" style="<?php echo esc_attr( $btn . 'background:' . $gold . ';color:' . $ink . ';' ); ?>"><?php esc_html_e( 'Cancel my RSVP', 'club-connection-events' ); ?></button>
			</form>
			<a class="cce-c-secondary" href="<?php echo esc_url( $event_url ); ?>"><?php esc_html_e( 'Keep my spot', 'club-connection-events' ); ?></a>
		<?php elseif ( 'already' === $state ) : ?>
			<a href="<?php echo esc_url( $event_url ); ?>" style="<?php echo esc_attr( $btn . 'background:' . $gold . ';color:' . $ink . ';' ); ?>"><?php esc_html_e( 'Back to the event', 'club-connection-events' ); ?></a>
		<?php else : ?>
			<a href="<?php echo esc_url( $events_url ); ?>" style="<?php echo esc_attr( $btn . 'background:' . $gold . ';color:' . $ink . ';' ); ?>"><?php esc_html_e( 'See upcoming events', 'club-connection-events' ); ?></a>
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
