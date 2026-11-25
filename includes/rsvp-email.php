<?php
/**
 * Branded RSVP confirmation email.
 *
 * When someone RSVPs with a series RSVP form (the form chosen on the series,
 * e.g. Fluent Form 4 for Sip & Mingle), this sends them a TLC-branded
 * confirmation with the date, time, venue, address, hosts, and calendar and
 * map links, all read from the Event Date page they RSVPed on. Fluent Forms
 * passes that page's ID as __fluent_form_embded_post_id.
 *
 * The matching "send to the guest" notifications in Fluent Forms are turned
 * off so guests get one email, not two. The admin notifications stay on.
 *
 * Preview without sending: Events > Settings > "Preview the RSVP email".
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Form IDs used as series RSVP forms.
 *
 * @return int[]
 */
function cce_events_rsvp_form_ids() {
	$ids = array();
	foreach ( cce_events_series_ids() as $series_id ) {
		$form = absint( get_post_meta( $series_id, 'cce_series_rsvp_form', true ) );
		if ( $form ) {
			$ids[] = $form;
		}
	}
	return array_values( array_unique( $ids ) );
}

/**
 * After a Fluent Forms submission is saved, send the confirmation.
 *
 * @param int   $entry_id  Entry ID.
 * @param array $form_data Submitted data.
 * @param mixed $form      Form object.
 */
function cce_events_rsvp_submission( $entry_id, $form_data, $form ) {
	$form_id = is_object( $form ) && isset( $form->id ) ? absint( $form->id ) : 0;
	if ( ! $form_id || ! in_array( $form_id, cce_events_rsvp_form_ids(), true ) ) {
		return;
	}

	$email = isset( $form_data['email'] ) ? sanitize_email( $form_data['email'] ) : '';
	if ( ! is_email( $email ) ) {
		return;
	}

	$first  = isset( $form_data['names']['first_name'] ) ? sanitize_text_field( $form_data['names']['first_name'] ) : '';
	$guests = isset( $form_data['numeric_field'] ) ? absint( $form_data['numeric_field'] ) : 0;

	$occ_id = isset( $form_data['__fluent_form_embded_post_id'] ) ? absint( $form_data['__fluent_form_embded_post_id'] ) : 0;
	$d      = ( $occ_id && 'cce_event_date' === get_post_type( $occ_id ) ) ? cce_events_occurrence_data( $occ_id ) : null;

	$series_title = $d ? $d['series_title'] : ( is_object( $form ) && isset( $form->title ) ? $form->title : __( 'TLC', 'club-connection-events' ) );
	$subject      = $d
		? sprintf( /* translators: 1: series, 2: short date. */ __( "You're on the list for %1\$s, %2\$s", 'club-connection-events' ), $series_title, date_i18n( 'M j', strtotime( $d['date'] . ' 12:00:00' ) ) )
		: sprintf( /* translators: %s: series. */ __( "You're on the list for %s", 'club-connection-events' ), $series_title );

	$subject = wp_specialchars_decode( html_entity_decode( $subject, ENT_QUOTES, 'UTF-8' ), ENT_QUOTES );
	$cancel  = ( $d && function_exists( 'cce_events_cancel_url' ) ) ? cce_events_cancel_url( $entry_id, $email ) : '';
	$html    = cce_events_rsvp_email_html( $d, $first, $guests, wp_specialchars_decode( html_entity_decode( $series_title, ENT_QUOTES, 'UTF-8' ), ENT_QUOTES ), $cancel );
	cce_events_rsvp_send( $email, $subject, $html );
}
add_action( 'fluentform/submission_inserted', 'cce_events_rsvp_submission', 20, 3 );

/**
 * Send as The Launch Collective, replies to hello@.
 *
 * @param string $to      Recipient.
 * @param string $subject Subject.
 * @param string $html    HTML body.
 * @return bool
 */
function cce_events_rsvp_send( $to, $subject, $html ) {
	$from    = apply_filters( 'cce_events_rsvp_email_from', 'hello@tlcsoco.com' );
	$name    = apply_filters( 'cce_events_rsvp_email_from_name', 'The Launch Collective' );
	$headers = array(
		'Content-Type: text/html; charset=UTF-8',
		sprintf( 'From: %s <%s>', $name, $from ),
		sprintf( 'Reply-To: %s <%s>', $name, $from ),
	);
	return wp_mail( $to, $subject, $html, $headers );
}

/**
 * Logo used in the email header.
 *
 * @return string
 */
function cce_events_email_logo_url() {
	return (string) apply_filters( 'cce_events_email_logo_url', set_url_scheme( content_url( '/uploads/2026/10/cce-logo-email.png' ), 'https' ) );
}

/**
 * One label/value block inside the event card.
 *
 * @param string $label Label.
 * @param string $html  Escaped value HTML.
 * @return string
 */
function cce_events_email_fact( $label, $html ) {
	return '<p style="margin:0 0 3px;font-size:11px;letter-spacing:2px;text-transform:uppercase;color:#5c5c4a;font-family:Arial,Helvetica,sans-serif;">' . esc_html( $label ) . '</p>'
		. '<p style="margin:0 0 14px;font-size:15px;line-height:1.5;color:#2A2A01;font-family:Arial,Helvetica,sans-serif;">' . $html . '</p>';
}

/**
 * The email, as table-based HTML with inline styles for mail clients.
 *
 * @param array|null $d            Event Date data, or null when unknown.
 * @param string     $first        Guest first name.
 * @param int        $guests       Number of guests field.
 * @param string     $series_title Series name.
 * @return string
 */
function cce_events_rsvp_email_html( $d, $first, $guests, $series_title, $cancel_url = '' ) {
	$blue  = '#005E8C';
	$gold  = '#F9BE4A';
	$sand  = '#EDD5BB';
	$ink   = '#2A2A01';
	$green = '#26312C';
	$serif = "Georgia,'Times New Roman',serif";
	$sans  = 'Arial,Helvetica,sans-serif';

	$heading = $first
		? sprintf( /* translators: 1: series, 2: first name. */ __( 'See you at %1$s, %2$s.', 'club-connection-events' ), $series_title, $first )
		: sprintf( /* translators: %s: series. */ __( 'See you at %s.', 'club-connection-events' ), $series_title );

	$card     = '';
	$buttons  = '';
	$intro    = __( "Your RSVP is in, and our hosts know you're coming. Here's everything you need.", 'club-connection-events' );
	$share    = '';
	$schedule = '';

	if ( $d ) {
		$ts       = strtotime( $d['date'] . ' 12:00:00' );
		$host     = $d['host'];
		$sched    = (string) get_post_meta( $d['series_id'], 'cce_series_schedule_note', true );
		$time     = $d['start'] ? date_i18n( 'g:i A', strtotime( '2000-01-01 ' . $d['start'] ) ) : __( 'Time to come', 'club-connection-events' );
		$when     = esc_html( $time ) . ( $sched ? '<br>' . esc_html( $sched ) : '' );
		$schedule = $sched;

		$facts = cce_events_email_fact( __( 'When', 'club-connection-events' ), $when );
		if ( $host ) {
			$where  = '<strong style="font-weight:600;">' . esc_html( $host['name'] ) . '</strong>';
			$addr   = trim( $host['address'] . ( $host['address'] && $host['city'] ? ', ' : '' ) . $host['city'] );
			$where .= $addr ? '<br>' . esc_html( $addr ) : '';
			$facts .= cce_events_email_fact( __( 'Where', 'club-connection-events' ), $where );
			if ( $host['people'] ) {
				$facts .= cce_events_email_fact( __( 'Your hosts', 'club-connection-events' ), esc_html( cce_events_join_names( $host['people'] ) ) );
			}
		} else {
			$facts .= cce_events_email_fact( __( 'Where', 'club-connection-events' ), esc_html__( 'Location announced soon', 'club-connection-events' ) );
		}
		if ( $guests > 1 ) {
			/* translators: %d: number of people. */
			$facts .= cce_events_email_fact( __( 'Your RSVP', 'club-connection-events' ), esc_html( sprintf( _n( '%d person', '%d people', $guests, 'club-connection-events' ), $guests ) ) );
		}
		if ( $d['theme'] ) {
			$facts = cce_events_email_fact( __( 'Theme', 'club-connection-events' ), esc_html( $d['theme'] ) ) . $facts;
		}

		$card = '<tr><td style="padding:28px 40px 0;">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid ' . $gold . ';border-collapse:collapse;"><tr>'
			. '<td width="110" valign="middle" style="width:110px;background:' . $blue . ';padding:20px 16px;font-family:' . $sans . ';">'
			. '<p style="margin:0;font-size:11px;letter-spacing:3px;color:' . $gold . ';">' . esc_html( strtoupper( date_i18n( 'M', $ts ) ) ) . '</p>'
			. '<p style="margin:4px 0;font-family:' . $serif . ';font-size:44px;line-height:1;color:#ffffff;">' . esc_html( date_i18n( 'j', $ts ) ) . '</p>'
			. '<p style="margin:0;font-size:13px;color:#d6e6ef;">' . esc_html( date_i18n( 'l', $ts ) ) . '</p>'
			. '</td><td valign="top" style="padding:20px 22px 6px;">' . $facts . '</td></tr></table></td></tr>';

		$map_url = $host ? ( $host['map_url'] ? $host['map_url'] : ( $host['address'] ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $host['name'] . ', ' . $host['address'] . ', ' . $host['city'] ) : '' ) ) : '';
		$btn     = 'display:inline-block;padding:13px 22px;font-family:' . $sans . ';font-size:13px;letter-spacing:2px;text-transform:uppercase;text-decoration:none;';
		$buttons = '<tr><td style="padding:24px 40px 0;">'
			. '<a href="' . esc_url( cce_events_ics_url( '', $d['id'] ) ) . '" style="' . $btn . 'background:' . $blue . ';color:#ffffff;border:1px solid ' . $blue . ';">' . esc_html__( 'Add to calendar', 'club-connection-events' ) . '</a>'
			. ( $map_url ? ' &nbsp; <a href="' . esc_url( $map_url ) . '" style="' . $btn . 'color:' . $blue . ';border:1px solid ' . $blue . ';">' . esc_html__( 'Map and directions', 'club-connection-events' ) . '</a>' : '' )
			. '</td></tr>';

		$share = '<tr><td style="padding:32px 40px 0;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td style="background:#f7f4ec;padding:18px 20px;font-family:' . $sans . ';font-size:14px;line-height:1.6;color:' . $ink . ';">'
			. esc_html__( 'Bringing a friend? Share the event page:', 'club-connection-events' ) . ' <a href="' . esc_url( $d['url'] ) . '" style="color:' . $blue . ';">' . esc_html( preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $d['url'] ) ) ) . '</a>'
			. '</td></tr></table></td></tr>';
	}

	$before = __( 'Come as you are.', 'club-connection-events' );
	if ( $schedule && preg_match( '/(\d{1,2}:\d{2})/', $schedule, $m ) ) {
		/* translators: %s: time introductions start. */
		$before .= ' ' . sprintf( __( "At %s we go around the room, so have a sentence or two ready about what you're building.", 'club-connection-events' ), $m[1] );
	}

	$p = 'margin:0 0 12px;font-family:' . $sans . ';font-size:15px;line-height:1.7;color:' . $ink . ';';

	$html  = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $heading ) . '</title></head>';
	$html .= '<body style="margin:0;padding:0;background:#f3efe6;">';
	$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3efe6;"><tr><td align="center" style="padding:32px 12px;">';
	$html .= '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;">';

	// Header.
	$html .= '<tr><td align="center" style="padding:28px 40px 22px;"><a href="' . esc_url( home_url( '/' ) ) . '"><img src="' . esc_url( cce_events_email_logo_url() ) . '" width="180" alt="The Launch Collective Sonoma County" style="display:block;width:180px;max-width:100%;height:auto;border:0;"></a></td></tr>';
	$html .= '<tr><td style="height:8px;line-height:8px;font-size:0;background:' . $gold . ';">&nbsp;</td></tr>';
	$html .= '<tr><td style="height:6px;line-height:6px;font-size:0;background:' . $sand . ';">&nbsp;</td></tr>';

	// Greeting.
	$html .= '<tr><td style="padding:40px 40px 0;">';
	$html .= '<p style="margin:0 0 10px;font-family:' . $sans . ';font-size:12px;letter-spacing:3px;text-transform:uppercase;color:#9a5a38;">' . esc_html__( "You're on the list", 'club-connection-events' ) . '</p>';
	$html .= '<h1 style="margin:0 0 16px;font-family:' . $serif . ';font-weight:normal;font-size:32px;line-height:1.2;color:' . $blue . ';">' . esc_html( $heading ) . '</h1>';
	$html .= '<p style="' . $p . 'font-size:16px;">' . esc_html( $intro ) . '</p>';
	$html .= '</td></tr>';

	$html .= $card . $buttons;

	// Before you go.
	$html .= '<tr><td style="padding:32px 40px 0;">';
	$html .= '<h2 style="margin:0 0 8px;font-family:' . $serif . ';font-weight:normal;font-size:22px;color:' . $blue . ';">' . esc_html__( 'Before you go', 'club-connection-events' ) . '</h2>';
	$html .= '<p style="' . $p . '">' . esc_html( $before ) . '</p>';
	if ( $cancel_url ) {
		$html .= '<p style="' . $p . 'margin-bottom:0;">' . esc_html__( 'Plans changed?', 'club-connection-events' ) . ' <a href="' . esc_url( $cancel_url ) . '" style="color:' . $blue . ';text-decoration:underline;">' . esc_html__( 'Cancel your RSVP', 'club-connection-events' ) . '</a> ' . esc_html__( "and we'll let our hosts know.", 'club-connection-events' ) . '</p>';
	} else {
		$html .= '<p style="' . $p . 'margin-bottom:0;">' . esc_html__( "Plans changed? Reply to this email and we'll let our hosts know.", 'club-connection-events' ) . '</p>';
	}
	$html .= '</td></tr>';

	$html .= $share;

	// Footer.
	$link   = 'color:' . $gold . ';text-decoration:none;';
	$html  .= '<tr><td style="padding-top:40px;"></td></tr>';
	$html  .= '<tr><td align="center" style="background:' . $green . ';padding:28px 40px;font-family:' . $sans . ';">';
	$html  .= '<p style="margin:0 0 6px;font-family:' . $serif . ';font-size:18px;color:#ffffff;">The Launch Collective Sonoma County</p>';
	$html  .= '<p style="margin:0 0 12px;font-size:13px;color:#d8dfdb;">' . esc_html__( 'A support community for women founders across Sonoma County', 'club-connection-events' ) . '</p>';
	$html  .= '<p style="margin:0;font-size:13px;color:#d8dfdb;"><a href="' . esc_url( home_url( '/' ) ) . '" style="' . $link . '">tlcsoco.com</a> &middot; <a href="https://www.instagram.com/tlc.soco/" style="' . $link . '">Instagram</a> &middot; <a href="' . esc_url( home_url( '/events/' ) ) . '" style="' . $link . '">' . esc_html__( 'All events', 'club-connection-events' ) . '</a></p>';
	$html  .= '</td></tr>';

	$html .= '</table></td></tr></table></body></html>';
	return $html;
}

/**
 * Admin preview: Events > Settings links here. Renders the email for the next
 * Event Date with a host, as Andrea would see it. Sends nothing.
 */
function cce_events_rsvp_preview() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'club-connection-events' ) );
	}
	check_admin_referer( 'cce_events_rsvp_preview' );
	$d = null;
	foreach ( cce_events_upcoming( array( 'include' => 'series' ) ) as $item ) {
		if ( $item['host'] ) {
			$d = $item;
			break;
		}
	}
	$user = wp_get_current_user();
	echo cce_events_rsvp_email_html( $d, $user->first_name ? $user->first_name : $user->display_name, 1, $d ? $d['series_title'] : 'Sip & Mingle', '#' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	exit;
}
add_action( 'admin_post_cce_events_rsvp_preview', 'cce_events_rsvp_preview' );

/**
 * URL of the preview.
 *
 * @return string
 */
function cce_events_rsvp_preview_url() {
	return wp_nonce_url( admin_url( 'admin-post.php?action=cce_events_rsvp_preview' ), 'cce_events_rsvp_preview' );
}

/**
 * Fluent Forms admin notification subjects can say "[event]"; this swaps in
 * the Event Date the RSVP came from ("Sip & Mingle, Oct 13, 2026"), or the
 * form name when the RSVP came from somewhere else.
 *
 * @param string $subject        Parsed subject.
 * @param array  $notification   Notification settings.
 * @param array  $submitted_data Submitted data.
 * @param mixed  $form           Form object.
 * @return string
 */
function cce_events_rsvp_admin_subject( $subject, $notification = array(), $submitted_data = array(), $form = null ) {
	if ( false === strpos( (string) $subject, '[event]' ) ) {
		return $subject;
	}
	$occ_id = isset( $submitted_data['__fluent_form_embded_post_id'] ) ? absint( $submitted_data['__fluent_form_embded_post_id'] ) : 0;
	if ( $occ_id && 'cce_event_date' === get_post_type( $occ_id ) ) {
		$label = get_post_field( 'post_title', $occ_id );
	} elseif ( $occ_id ) {
		$label = get_post_field( 'post_title', $occ_id );
	} else {
		$label = is_object( $form ) && isset( $form->title ) ? $form->title : '';
	}
	$label = wp_specialchars_decode( html_entity_decode( (string) $label, ENT_QUOTES, 'UTF-8' ), ENT_QUOTES );
	return trim( str_replace( '[event]', $label, $subject ) );
}
add_filter( 'fluentform/email_subject', 'cce_events_rsvp_admin_subject', 20, 4 );
