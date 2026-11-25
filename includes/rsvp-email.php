<?php
/**
 * Email: the RSVP confirmation, and how every email from this plugin is sent.
 *
 * Emails render inside WooCommerce's own email template, so they carry the
 * store's header image, colors and footer from WooCommerce > Settings >
 * Emails, and go out from the store's From address. Club Connection Pro's
 * welcome and cutoff emails use the same template, so a member sees one look.
 * Without WooCommerce, a plain wrapper stands in.
 *
 * Preview without sending: Events > Settings > "Preview the RSVP email".
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where notices to the winery go: the RSVP list, new RSVPs, cancellations.
 *
 * @return string
 */
function cce_events_notify_email() {
	$saved = sanitize_email( (string) get_option( 'cce_events_notify_email', '' ) );
	$email = is_email( $saved ) ? $saved : (string) get_option( 'admin_email' );
	return (string) apply_filters( 'cce_events_notify_email', $email );
}

/**
 * Colors for the event card, taken from WooCommerce's email settings.
 *
 * @return array base, text, muted, line.
 */
function cce_events_email_colors() {
	$base = sanitize_hex_color( (string) get_option( 'woocommerce_email_base_color', '' ) );
	$text = sanitize_hex_color( (string) get_option( 'woocommerce_email_text_color', '' ) );
	return array(
		'base'  => $base ? $base : '#3b2f28',
		'text'  => $text ? $text : '#3c3c3c',
		'muted' => '#6b625a',
		'line'  => '#e4ddd4',
	);
}

/**
 * Send one email through WooCommerce's template, or a plain wrapper.
 *
 * @param string $to      Recipient.
 * @param string $subject Subject, plain text.
 * @param string $heading Heading inside the email, plain text.
 * @param string $body    Escaped HTML body.
 * @return bool
 */
function cce_events_rsvp_send( $to, $subject, $heading, $body ) {
	$subject = wp_specialchars_decode( html_entity_decode( (string) $subject, ENT_QUOTES, 'UTF-8' ), ENT_QUOTES );
	if ( function_exists( 'WC' ) && WC()->mailer() ) {
		$mailer  = WC()->mailer();
		$message = $mailer->wrap_message( $heading, $body );
		return (bool) $mailer->send( $to, $subject, $message, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
	return wp_mail( $to, $subject, cce_events_email_plain_wrap( $heading, $body ), array( 'Content-Type: text/html; charset=UTF-8' ) );
}

/**
 * Fallback wrapper when WooCommerce is not active.
 *
 * @param string $heading Heading.
 * @param string $body    Escaped HTML body.
 * @return string
 */
function cce_events_email_plain_wrap( $heading, $body ) {
	$c = cce_events_email_colors();
	return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
		. '<body style="margin:0;padding:24px 12px;background:#f5f2ee;font-family:Helvetica,Arial,sans-serif;color:' . $c['text'] . ';">'
		. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" align="center" style="width:100%;max-width:600px;background:#ffffff;">'
		. '<tr><td style="background:' . $c['base'] . ';padding:28px 32px;font-size:24px;color:#ffffff;">' . esc_html( $heading ) . '</td></tr>'
		. '<tr><td style="padding:28px 32px;font-size:15px;line-height:1.6;">' . $body . '</td></tr>'
		. '<tr><td style="padding:0 32px 28px;font-size:12px;color:' . $c['muted'] . ';">' . esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</td></tr>'
		. '</table></body></html>';
}

/**
 * One label/value block inside the event card.
 *
 * @param string $label Label.
 * @param string $html  Escaped value HTML.
 * @return string
 */
function cce_events_email_fact( $label, $html ) {
	$c = cce_events_email_colors();
	return '<p style="margin:0 0 2px;font-size:11px;letter-spacing:1.5px;text-transform:uppercase;color:' . $c['muted'] . ';">' . esc_html( $label ) . '</p>'
		. '<p style="margin:0 0 14px;font-size:15px;line-height:1.5;color:' . $c['text'] . ';">' . $html . '</p>';
}

/**
 * The event card: date block beside when, where, hosts and party size.
 *
 * @param array $d     Event Date data.
 * @param int   $party People on the RSVP.
 * @return string
 */
function cce_events_email_card( array $d, $party = 0 ) {
	$c     = cce_events_email_colors();
	$ts    = strtotime( $d['date'] . ' 12:00:00' );
	$host  = $d['host'];
	$sched = (string) get_post_meta( $d['series_id'], 'cce_series_schedule_note', true );
	$time  = cce_events_format_time_range( $d['start'], $d['end'] );
	$when  = esc_html( $time ? $time : __( 'Time to come', 'club-connection-events' ) ) . ( $sched ? '<br>' . esc_html( $sched ) : '' );

	$facts = '';
	if ( $d['theme'] ) {
		$facts .= cce_events_email_fact( __( 'This time', 'club-connection-events' ), esc_html( $d['theme'] ) );
	}
	$facts .= cce_events_email_fact( __( 'When', 'club-connection-events' ), $when );
	if ( $host ) {
		$addr   = trim( $host['address'] . ( $host['address'] && $host['city'] ? ', ' : '' ) . $host['city'] );
		$where  = '<strong>' . esc_html( $host['name'] ) . '</strong>' . ( $addr ? '<br>' . esc_html( $addr ) : '' );
		$where .= $d['venue_note'] ? '<br>' . esc_html( $d['venue_note'] ) : '';
		$facts .= cce_events_email_fact( __( 'Where', 'club-connection-events' ), $where );
		if ( $host['people'] ) {
			$facts .= cce_events_email_fact( __( 'Hosted by', 'club-connection-events' ), esc_html( cce_events_join_names( $host['people'] ) ) );
		}
	} else {
		$facts .= cce_events_email_fact( __( 'Where', 'club-connection-events' ), esc_html__( 'Location announced soon', 'club-connection-events' ) );
	}
	if ( $party > 0 ) {
		/* translators: %d: number of people. */
		$facts .= cce_events_email_fact( __( 'Your RSVP', 'club-connection-events' ), esc_html( sprintf( _n( '%d person', '%d people', $party, 'club-connection-events' ), $party ) ) );
	}

	return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid ' . $c['line'] . ';border-collapse:collapse;margin:0 0 20px;"><tr>'
		. '<td width="96" valign="middle" style="width:96px;background:' . $c['base'] . ';padding:18px 12px;text-align:center;">'
		. '<p style="margin:0;font-size:11px;letter-spacing:2px;color:#ffffff;">' . esc_html( strtoupper( date_i18n( 'M', $ts ) ) ) . '</p>'
		. '<p style="margin:4px 0;font-family:Georgia,serif;font-size:40px;line-height:1;color:#ffffff;">' . esc_html( date_i18n( 'j', $ts ) ) . '</p>'
		. '<p style="margin:0;font-size:12px;color:#ffffff;">' . esc_html( date_i18n( 'l', $ts ) ) . '</p>'
		. '</td><td valign="top" style="padding:18px 20px 4px;">' . $facts . '</td></tr></table>';
}

/**
 * Calendar and map buttons.
 *
 * @param array $d Event Date data.
 * @return string
 */
function cce_events_email_buttons( array $d ) {
	$c       = cce_events_email_colors();
	$host    = $d['host'];
	$map_url = '';
	if ( $host ) {
		$map_url = $host['map_url'] ? $host['map_url'] : ( $host['address'] ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $host['name'] . ', ' . $host['address'] . ', ' . $host['city'] ) : '' );
	}
	$btn = 'display:inline-block;padding:11px 18px;margin:0 8px 8px 0;font-size:13px;font-weight:bold;text-decoration:none;';
	return '<p style="margin:0 0 20px;">'
		. '<a href="' . esc_url( cce_events_ics_url( '', $d['id'] ) ) . '" style="' . $btn . 'background:' . $c['base'] . ';color:#ffffff;border:1px solid ' . $c['base'] . ';">' . esc_html__( 'Add to calendar', 'club-connection-events' ) . '</a>'
		. ( $map_url ? '<a href="' . esc_url( $map_url ) . '" style="' . $btn . 'color:' . $c['base'] . ';border:1px solid ' . $c['base'] . ';">' . esc_html__( 'Map and directions', 'club-connection-events' ) . '</a>' : '' )
		. '</p>';
}

/**
 * The confirmation body.
 *
 * @param array|null $d          Event Date data, or null when unknown.
 * @param string     $first      First name.
 * @param int        $party      People on the RSVP.
 * @param string     $cancel_url Cancel link.
 * @return string Escaped HTML.
 */
function cce_events_rsvp_email_body( $d, $first, $party, $cancel_url = '' ) {
	$c    = cce_events_email_colors();
	$p    = 'margin:0 0 14px;font-size:15px;line-height:1.6;color:' . $c['text'] . ';';
	$body = '<p style="' . $p . '">' . esc_html(
		$first
			/* translators: %s: first name. */
			? sprintf( __( 'Thanks, %s. Your RSVP is in, and we have you on the list. Here is everything you need.', 'club-connection-events' ), $first )
			: __( 'Your RSVP is in, and we have you on the list. Here is everything you need.', 'club-connection-events' )
	) . '</p>';

	if ( $d ) {
		$body .= cce_events_email_card( $d, $party );
		$body .= cce_events_email_buttons( $d );
		if ( $d['host'] && $d['host']['access'] ) {
			$body .= '<p style="' . $p . '"><strong>' . esc_html__( 'Getting there:', 'club-connection-events' ) . '</strong> ' . esc_html( $d['host']['access'] ) . '</p>';
		}
	}

	if ( $cancel_url ) {
		$body .= '<p style="' . $p . '">' . esc_html__( 'Plans changed?', 'club-connection-events' ) . ' <a href="' . esc_url( $cancel_url ) . '" style="color:' . $c['base'] . ';">' . esc_html__( 'Cancel your RSVP', 'club-connection-events' ) . '</a> ' . esc_html__( 'so we can plan for one fewer.', 'club-connection-events' ) . '</p>';
	} else {
		$body .= '<p style="' . $p . '">' . esc_html__( 'Plans changed? Reply to this email and we will update the list.', 'club-connection-events' ) . '</p>';
	}

	if ( $d ) {
		$body .= '<p style="' . $p . 'font-size:14px;color:' . $c['muted'] . ';">' . esc_html__( 'Bringing a friend? Share the event page:', 'club-connection-events' ) . ' <a href="' . esc_url( $d['url'] ) . '" style="color:' . $c['base'] . ';">' . esc_html( preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $d['url'] ) ) ) . '</a></p>';
	}
	return $body;
}

/**
 * Subject and heading for a confirmation.
 *
 * @param array|null $d Event Date data.
 * @return array subject, heading.
 */
function cce_events_rsvp_email_titles( $d ) {
	$title = $d ? wp_specialchars_decode( html_entity_decode( $d['series_title'], ENT_QUOTES, 'UTF-8' ), ENT_QUOTES ) : '';
	return array(
		'subject' => $d
			/* translators: 1: event, 2: short date. */
			? sprintf( __( "You're on the list for %1\$s, %2\$s", 'club-connection-events' ), $title, date_i18n( 'M j', strtotime( $d['date'] . ' 12:00:00' ) ) )
			: __( "You're on the list", 'club-connection-events' ),
		'heading' => $d
			/* translators: %s: event. */
			? sprintf( __( 'See you at %s', 'club-connection-events' ), $title )
			: __( 'See you there', 'club-connection-events' ),
	);
}

/**
 * Send the confirmation for one attendance row.
 *
 * @param int $row_id Attendance row ID.
 * @return bool
 */
function cce_events_rsvp_send_confirmation( $row_id ) {
	$row = cce_events_attendance_get( $row_id );
	if ( ! $row || ! is_email( $row->email ) ) {
		return false;
	}
	$d      = cce_events_occurrence_data( (int) $row->event_id );
	$parts  = preg_split( '/\s+/', trim( (string) $row->name ) );
	$first  = $parts ? (string) $parts[0] : '';
	$cancel = $d ? cce_events_cancel_url( (int) $row->id, $row->email ) : '';
	$t      = cce_events_rsvp_email_titles( $d );
	return cce_events_rsvp_send( $row->email, $t['subject'], $t['heading'], cce_events_rsvp_email_body( $d, $first, (int) $row->party, $cancel ) );
}

/**
 * Tell the winery about a new RSVP.
 *
 * @param int $row_id Attendance row ID.
 * @return bool
 */
function cce_events_rsvp_notify_admin( $row_id ) {
	if ( ! apply_filters( 'cce_events_rsvp_notify_admin', true, $row_id ) ) {
		return false;
	}
	$row = cce_events_attendance_get( $row_id );
	$d   = $row ? cce_events_occurrence_data( (int) $row->event_id ) : null;
	if ( ! $row || ! $d ) {
		return false;
	}
	$club  = cce_events_club_member( (int) $row->user_id );
	$title = wp_specialchars_decode( html_entity_decode( $d['series_title'], ENT_QUOTES, 'UTF-8' ), ENT_QUOTES );
	$when  = date_i18n( 'M j', strtotime( $d['date'] . ' 12:00:00' ) );
	$who   = $row->name ? $row->name : $row->email;
	$c     = cce_events_email_colors();
	$p     = 'margin:0 0 12px;font-size:15px;line-height:1.6;color:' . $c['text'] . ';';

	$body  = '<p style="' . $p . '">' . sprintf(
		/* translators: 1: name, 2: email, 3: party size, 4: event and date. */
		esc_html__( '%1$s (%2$s) RSVPed for %3$s on %4$s.', 'club-connection-events' ),
		esc_html( $who ),
		esc_html( $row->email ),
		esc_html( sprintf( _n( '%d person', '%d people', (int) $row->party, 'club-connection-events' ), (int) $row->party ) ), // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment -- count only.
		esc_html( $title . ', ' . $when )
	) . '</p>';
	if ( 'none' !== $club['status'] ) {
		$body .= '<p style="' . $p . '">' . esc_html( sprintf( /* translators: 1: tier, 2: active or paused. */ __( 'Club member: %1$s (%2$s).', 'club-connection-events' ), $club['tier_name'], 'paused' === $club['status'] ? __( 'paused', 'club-connection-events' ) : __( 'active', 'club-connection-events' ) ) ) . '</p>';
	}
	$body .= '<p style="' . $p . '"><a href="' . esc_url( cce_events_door_list_url( (int) $d['id'] ) ) . '" style="color:' . $c['base'] . ';">' . esc_html__( 'Open the door list', 'club-connection-events' ) . '</a></p>';

	/* translators: 1: name, 2: event, 3: short date. */
	$subject = sprintf( __( 'New RSVP: %1$s, %2$s %3$s', 'club-connection-events' ), $who, $title, $when );
	return cce_events_rsvp_send( cce_events_notify_email(), $subject, __( 'New RSVP', 'club-connection-events' ), $body );
}

/**
 * Admin preview: Events > Settings links here. Renders the confirmation for
 * the next free Event Date, as a guest would see it. Sends nothing.
 */
function cce_events_rsvp_preview() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'club-connection-events' ) );
	}
	check_admin_referer( 'cce_events_rsvp_preview' );
	$d = null;
	foreach ( cce_events_upcoming() as $item ) {
		if ( 'free' === $item['admission'] ) {
			$d = $item;
			break;
		}
	}
	$user  = wp_get_current_user();
	$first = $user->first_name ? $user->first_name : $user->display_name;
	$t     = cce_events_rsvp_email_titles( $d );
	$body  = cce_events_rsvp_email_body( $d, $first, 2, '#' );
	if ( function_exists( 'WC' ) && WC()->mailer() ) {
		$email = new WC_Email();
		echo $email->style_inline( WC()->mailer()->wrap_message( $t['heading'], $body ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	} else {
		echo cce_events_email_plain_wrap( $t['heading'], $body ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
	}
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
