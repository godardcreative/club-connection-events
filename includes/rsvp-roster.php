<?php
/**
 * RSVP list email: 12 hours before each Event Date starts, send the list of
 * everyone coming (RSVPs and ticket holders) to the notice address in
 * Events > Settings.
 *
 * A WP-Cron task runs every 15 minutes. It looks at Event Dates happening
 * today or tomorrow that have a venue and are scheduled, and sends once per
 * date (the "cce_roster_sent" meta records it). A date whose start has
 * already passed is never sent late. Save-the-dates are skipped, since their
 * RSVPs are not open.
 *
 * The list is read from the attendance table, the same rows the door list
 * shows.
 *
 * Preview without sending: Events > Settings > "Preview the RSVP list".
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every-15-minutes schedule.
 *
 * @param array $schedules Schedules.
 * @return array
 */
function cce_events_roster_schedule( $schedules ) {
	$schedules['cce_fifteen_minutes'] = array(
		'interval' => 15 * MINUTE_IN_SECONDS,
		'display'  => __( 'Every 15 minutes (Club Connection Events)', 'club-connection-events' ),
	);
	return $schedules;
}
add_filter( 'cron_schedules', 'cce_events_roster_schedule' );

/**
 * Keep the task scheduled.
 */
function cce_events_roster_ensure_cron() {
	if ( ! wp_next_scheduled( 'cce_events_roster_tick' ) ) {
		wp_schedule_event( time() + 60, 'cce_fifteen_minutes', 'cce_events_roster_tick' );
	}
}
add_action( 'init', 'cce_events_roster_ensure_cron' );

/**
 * Hours before the start that the list goes out.
 *
 * @return int
 */
function cce_events_roster_lead_hours() {
	return (int) apply_filters( 'cce_events_roster_lead_hours', 12 );
}

/**
 * Start of an Event Date as a timestamp, or 0 when it has no start time.
 *
 * @param array $d Event Date data.
 * @return int
 */
function cce_events_roster_start_ts( array $d ) {
	if ( ! $d['start'] ) {
		return 0;
	}
	try {
		$dt = new DateTime( $d['date'] . ' ' . $d['start'], wp_timezone() );
		return $dt->getTimestamp();
	} catch ( Exception $e ) {
		return 0;
	}
}

/**
 * The cron task.
 */
function cce_events_roster_tick() {
	$tz    = wp_timezone();
	$today = new DateTime( 'now', $tz );
	$days  = array( $today->format( 'Ymd' ), ( clone $today )->modify( '+1 day' )->format( 'Ymd' ) );

	$ids = get_posts(
		array(
			'post_type'          => 'cce_event_date',
			'post_status'        => 'publish',
			'posts_per_page'     => 20,
			'fields'             => 'ids',
			'ignore_custom_sort' => true,
			'meta_query'         => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => 'cce_occ_date',
					'value'   => $days,
					'compare' => 'IN',
				),
			),
		)
	);

	$now  = time();
	$lead = cce_events_roster_lead_hours() * HOUR_IN_SECONDS;

	foreach ( $ids as $id ) {
		if ( get_post_meta( $id, 'cce_roster_sent', true ) ) {
			continue;
		}
		$d = cce_events_occurrence_data( $id );
		if ( ! $d || ! $d['host'] || 'scheduled' !== $d['status'] ) {
			continue;
		}
		$start = cce_events_roster_start_ts( $d );
		if ( ! $start || $now < $start - $lead || $now >= $start ) {
			continue;
		}
		if ( cce_events_roster_send( $d ) ) {
			update_post_meta( $id, 'cce_roster_sent', gmdate( 'c' ) );
		}
	}
}
add_action( 'cce_events_roster_tick', 'cce_events_roster_tick' );

/**
 * Everyone coming to one Event Date: RSVPs and ticket holders, by name.
 *
 * @param array $d Event Date data.
 * @return array[] Each: name, email, party, club, ticket.
 */
function cce_events_roster_rsvps( array $d ) {
	$list = array();
	foreach ( cce_events_attendance_for_event( $d['id'] ) as $row ) {
		if ( null === $row->rsvp_at ) {
			continue;
		}
		$club  = cce_events_club_member( (int) $row->user_id );
		$label = $row->name ? $row->name : $row->email;
		if ( $row->guest_names ) {
			$label .= ' (' . $row->guest_names . ')';
		}
		$list[] = array(
			'name'   => $label,
			'email'  => (string) $row->email,
			'party'  => max( 1, (int) $row->party ),
			'club'   => 'none' === $club['status'] ? '' : $club['tier_name'] . ( 'paused' === $club['status'] ? ' (' . __( 'paused', 'club-connection-events' ) . ')' : '' ),
			'ticket' => (int) $row->order_id > 0,
		);
	}

	/**
	 * Everyone on the RSVP list for one Event Date.
	 *
	 * @param array[] $list Rows.
	 * @param array   $d    Event Date data.
	 */
	return (array) apply_filters( 'cce_events_roster_rsvps', $list, $d );
}

/**
 * Send the list for one Event Date.
 *
 * @param array $d Event Date data.
 * @return bool
 */
function cce_events_roster_send( array $d ) {
	$rsvps   = cce_events_roster_rsvps( $d );
	$people  = array_sum( wp_list_pluck( $rsvps, 'party' ) );
	$title   = wp_specialchars_decode( html_entity_decode( $d['series_title'], ENT_QUOTES, 'UTF-8' ), ENT_QUOTES );
	$subject = sprintf(
		/* translators: 1: event, 2: date, 3: people count. */
		__( 'RSVP list: %1$s, %2$s (%3$s)', 'club-connection-events' ),
		$title,
		date_i18n( 'M j', strtotime( $d['date'] . ' 12:00:00' ) ),
		/* translators: %d: people. */
		sprintf( _n( '%d person', '%d people', $people, 'club-connection-events' ), $people )
	);
	$to = apply_filters( 'cce_events_roster_to', cce_events_notify_email(), $d );
	return cce_events_rsvp_send( $to, $subject, __( 'RSVP list', 'club-connection-events' ), cce_events_roster_body( $d, $rsvps ) );
}

/**
 * The list email body.
 *
 * @param array   $d     Event Date data.
 * @param array[] $rsvps Rows.
 * @return string Escaped HTML.
 */
function cce_events_roster_body( array $d, array $rsvps ) {
	$c      = cce_events_email_colors();
	$title  = wp_specialchars_decode( html_entity_decode( $d['series_title'], ENT_QUOTES, 'UTF-8' ), ENT_QUOTES );
	$host   = $d['host'];
	$time   = $d['start'] ? date_i18n( 'g:i A', strtotime( '2000-01-01 ' . $d['start'] ) ) : '';
	$when   = cce_events_format_date( $d['date'] ) . ( $time ? ' · ' . $time : '' );
	$where  = $host ? trim( $host['name'] . ( $host['city'] ? ', ' . $host['city'] : '' ) ) : '';
	$people = array_sum( wp_list_pluck( $rsvps, 'party' ) );
	$count  = count( $rsvps );
	$p      = 'margin:0 0 12px;font-size:15px;line-height:1.6;color:' . $c['text'] . ';';
	$th     = 'padding:8px 10px;border-bottom:2px solid ' . $c['base'] . ';font-size:11px;letter-spacing:1px;text-transform:uppercase;color:' . $c['muted'] . ';text-align:left;';
	$td     = 'padding:8px 10px;border-bottom:1px solid ' . $c['line'] . ';font-size:14px;color:' . $c['text'] . ';vertical-align:top;';

	$summary = $count
		/* translators: 1: people, 2: RSVPs. */
		? sprintf( __( '%1$s from %2$s', 'club-connection-events' ), sprintf( _n( '%d person', '%d people', $people, 'club-connection-events' ), $people ), sprintf( _n( '%d RSVP', '%d RSVPs', $count, 'club-connection-events' ), $count ) ) // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment -- counts only.
		: __( 'No RSVPs yet', 'club-connection-events' );

	$html  = '<p style="' . $p . '"><strong>' . esc_html( $title . ( $d['theme'] ? ' · ' . $d['theme'] : '' ) ) . '</strong><br>' . esc_html( $when ) . ( $where ? '<br>' . esc_html( $where ) : '' ) . '</p>';
	$html .= '<p style="' . $p . 'font-size:18px;">' . esc_html( $summary ) . '</p>';

	if ( $rsvps ) {
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 0 16px;">';
		$html .= '<tr><th style="' . $th . '">' . esc_html__( 'Name', 'club-connection-events' ) . '</th><th style="' . $th . '">' . esc_html__( 'Club', 'club-connection-events' ) . '</th><th style="' . $th . 'text-align:center;">' . esc_html__( 'Party', 'club-connection-events' ) . '</th><th style="' . $th . '">' . esc_html__( 'Email', 'club-connection-events' ) . '</th></tr>';
		foreach ( $rsvps as $r ) {
			$html .= '<tr>'
				. '<td style="' . $td . '">' . esc_html( $r['name'] ) . ( ! empty( $r['ticket'] ) ? ' <span style="color:' . $c['muted'] . ';font-size:12px;">' . esc_html__( 'ticket', 'club-connection-events' ) . '</span>' : '' ) . '</td>'
				. '<td style="' . $td . '">' . esc_html( $r['club'] ) . '</td>'
				. '<td style="' . $td . 'text-align:center;">' . (int) $r['party'] . '</td>'
				. '<td style="' . $td . '">' . ( $r['email'] ? '<a href="mailto:' . esc_attr( $r['email'] ) . '" style="color:' . $c['base'] . ';">' . esc_html( $r['email'] ) . '</a>' : '' ) . '</td>'
				. '</tr>';
		}
		$html .= '</table>';
	} else {
		$html .= '<p style="' . $p . '">' . esc_html__( 'Nobody has RSVPed for this date yet. RSVPs stay open until it starts.', 'club-connection-events' ) . '</p>';
	}

	$html .= '<p style="' . $p . 'font-size:13px;color:' . $c['muted'] . ';">'
		. esc_html( 'paid' === $d['admission'] ? __( 'Ticket sales stay open until the event ends, so a few more may come in.', 'club-connection-events' ) : __( 'RSVPs stay open until the event starts, so a few more may come in.', 'club-connection-events' ) )
		. ' <a href="' . esc_url( cce_events_door_list_url( (int) $d['id'] ) ) . '" style="color:' . $c['base'] . ';">' . esc_html__( 'Open the door list', 'club-connection-events' ) . '</a></p>';
	return $html;
}

/**
 * Admin preview: the list for the next Event Date with a venue. Sends nothing.
 */
function cce_events_roster_preview() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'club-connection-events' ) );
	}
	check_admin_referer( 'cce_events_roster_preview' );
	foreach ( cce_events_upcoming() as $d ) {
		if ( $d['host'] ) {
			$body = cce_events_roster_body( $d, cce_events_roster_rsvps( $d ) );
			if ( function_exists( 'WC' ) && WC()->mailer() ) {
				$email = new WC_Email();
				echo $email->style_inline( WC()->mailer()->wrap_message( __( 'RSVP list', 'club-connection-events' ), $body ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			} else {
				echo cce_events_email_plain_wrap( __( 'RSVP list', 'club-connection-events' ), $body ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			exit;
		}
	}
	wp_die( esc_html__( 'No upcoming Event Date has a venue yet.', 'club-connection-events' ) );
}
add_action( 'admin_post_cce_events_roster_preview', 'cce_events_roster_preview' );

/**
 * URL of the preview.
 *
 * @return string
 */
function cce_events_roster_preview_url() {
	return wp_nonce_url( admin_url( 'admin-post.php?action=cce_events_roster_preview' ), 'cce_events_roster_preview' );
}
