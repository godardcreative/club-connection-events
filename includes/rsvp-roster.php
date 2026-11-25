<?php
/**
 * RSVP list email: 12 hours before each Event Date starts, send the list of
 * everyone who RSVPed for that date to hello@tlcsoco.com.
 *
 * A WP-Cron task runs every 15 minutes. It looks at Event Dates happening
 * today or tomorrow that have a host and are scheduled, and sends once per
 * date (the "cce_roster_sent" meta records it). A date whose start has
 * already passed is never sent late. Save-the-dates are skipped, since their
 * RSVPs are not open.
 *
 * RSVPs are read from Fluent Forms entries for the series RSVP form, matched
 * to the date by the page they were submitted from.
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
		'display'  => __( 'Every 15 minutes (TLC Events)', 'club-connection-events' ),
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
 * RSVPs for one Event Date, newest entry per email.
 *
 * @param array $d Event Date data.
 * @return array[] Each: name, email, party, updates.
 */
function cce_events_roster_rsvps( array $d ) {
	/**
	 * RSVPs for one Event Date, after ticket holders and anything else join.
	 *
	 * @param array[] $list RSVPs from the series form.
	 * @param array   $d    Event Date data.
	 */
	return (array) apply_filters( 'cce_events_roster_rsvps', cce_events_roster_form_rsvps( $d ), $d );
}

/**
 * RSVPs sent through the series RSVP form, newest entry per email.
 *
 * @param array $d Event Date data.
 * @return array[] Each: name, email, party, updates.
 */
function cce_events_roster_form_rsvps( array $d ) {
	global $wpdb;

	$form_id = absint( get_post_meta( $d['series_id'], 'cce_series_rsvp_form', true ) );
	if ( ! $form_id ) {
		return array();
	}

	$table = $wpdb->prefix . 'fluentform_submissions';
	$since = gmdate( 'Y-m-d H:i:s', time() - 180 * DAY_IN_SECONDS );
	$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"SELECT id, response, source_url, created_at FROM {$table} WHERE form_id = %d AND status <> 'trashed' AND created_at >= %s ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$form_id,
			$since
		)
	);

	$path = untrailingslashit( (string) wp_parse_url( $d['url'], PHP_URL_PATH ) );
	$out  = array();

	// RSVPs made on the series page itself (before Event Date pages existed, or
	// from an old link) count toward the next date: anything sent there after
	// the previous date of the series.
	$series_path = untrailingslashit( (string) wp_parse_url( cce_events_series_url( $d['series_id'] ), PHP_URL_PATH ) );
	$prev        = get_posts(
		array(
			'post_type'          => 'cce_event_date',
			'post_status'        => 'publish',
			'posts_per_page'     => 1,
			'fields'             => 'ids',
			'ignore_custom_sort' => true,
			'meta_key'           => 'cce_occ_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'orderby'            => 'meta_value',
			'order'              => 'DESC',
			'meta_query'         => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => 'cce_occ_series',
					'value' => (string) $d['series_id'],
				),
				array(
					'key'     => 'cce_occ_date',
					'value'   => gmdate( 'Ymd', strtotime( $d['date'] ) ),
					'compare' => '<',
				),
			),
		)
	);
	$prev_date    = $prev ? cce_events_normalize_date( get_post_meta( $prev[0], 'cce_occ_date', true ) ) : '';
	$series_since = $prev_date ? strtotime( $prev_date . ' 23:59:59' ) : strtotime( $d['date'] . ' 23:59:59' ) - 28 * DAY_IN_SECONDS; // No earlier date on file: the monthly series met about four weeks before.

	foreach ( (array) $rows as $row ) {
		$r = json_decode( (string) $row->response, true );
		if ( ! is_array( $r ) ) {
			continue;
		}
		$embed = isset( $r['__fluent_form_embded_post_id'] ) ? absint( $r['__fluent_form_embded_post_id'] ) : 0;
		$src   = untrailingslashit( (string) wp_parse_url( (string) $row->source_url, PHP_URL_PATH ) );
		$for_date   = $embed === (int) $d['id'] || ( '' !== $path && $src === $path );
		$for_series = ! $for_date && '' !== $series_path && $src === $series_path && strtotime( $row->created_at . ' UTC' ) > $series_since;
		if ( ! $for_date && ! $for_series ) {
			continue;
		}

		$email = isset( $r['email'] ) ? sanitize_email( $r['email'] ) : '';
		$first = isset( $r['names']['first_name'] ) ? $r['names']['first_name'] : '';
		$last  = isset( $r['names']['last_name'] ) ? $r['names']['last_name'] : '';
		$name  = trim( sanitize_text_field( $first . ' ' . $last ) );
		$party = isset( $r['numeric_field'] ) ? max( 1, absint( $r['numeric_field'] ) ) : 1;
		$opt   = ! empty( $r['checkbox'] );

		$key         = $email ? strtolower( $email ) : 'entry-' . $row->id;
		$out[ $key ] = array(
			'name'    => $name ? $name : __( '(no name given)', 'club-connection-events' ),
			'email'   => $email,
			'party'   => $party,
			'updates' => $opt,
		);
	}

	$list = array_values( $out );
	usort(
		$list,
		function ( $a, $b ) {
			return strcasecmp( $a['name'], $b['name'] );
		}
	);
	return $list;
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
		/* translators: 1: series, 2: date, 3: people count. */
		__( 'RSVP list: %1$s, %2$s (%3$s)', 'club-connection-events' ),
		$title,
		date_i18n( 'M j', strtotime( $d['date'] . ' 12:00:00' ) ),
		/* translators: %d: people. */
		sprintf( _n( '%d person', '%d people', $people, 'club-connection-events' ), $people )
	);
	$to = apply_filters( 'cce_events_roster_to', 'hello@tlcsoco.com', $d );
	return cce_events_rsvp_send( $to, $subject, cce_events_roster_html( $d, $rsvps ) );
}

/**
 * The list email.
 *
 * @param array   $d     Event Date data.
 * @param array[] $rsvps RSVPs.
 * @return string
 */
function cce_events_roster_html( array $d, array $rsvps ) {
	$blue  = '#005E8C';
	$gold  = '#F9BE4A';
	$sand  = '#EDD5BB';
	$ink   = '#2A2A01';
	$muted = '#5c5c4a';
	$serif = "Georgia,'Times New Roman',serif";
	$sans  = 'Arial,Helvetica,sans-serif';

	$title  = wp_specialchars_decode( html_entity_decode( $d['series_title'], ENT_QUOTES, 'UTF-8' ), ENT_QUOTES );
	$host   = $d['host'];
	$time   = $d['start'] ? date_i18n( 'g:i A', strtotime( '2000-01-01 ' . $d['start'] ) ) : '';
	$when   = cce_events_format_date( $d['date'] ) . ( $time ? ' · ' . $time : '' );
	$where  = $host ? trim( $host['name'] . ( $host['city'] ? ', ' . $host['city'] : '' ) ) : '';
	$people = array_sum( wp_list_pluck( $rsvps, 'party' ) );
	$count  = count( $rsvps );

	$summary = $count
		/* translators: 1: people, 2: RSVPs. */
		? sprintf( __( '%1$s from %2$s', 'club-connection-events' ), sprintf( _n( '%d person', '%d people', $people, 'club-connection-events' ), $people ), sprintf( _n( '%d RSVP', '%d RSVPs', $count, 'club-connection-events' ), $count ) )
		: __( 'No RSVPs yet', 'club-connection-events' );

	$th = 'padding:10px 12px;border-bottom:2px solid ' . $gold . ';font-family:' . $sans . ';font-size:11px;letter-spacing:2px;text-transform:uppercase;color:' . $muted . ';text-align:left;';
	$td = 'padding:10px 12px;border-bottom:1px solid #e7e3d6;font-family:' . $sans . ';font-size:14px;color:' . $ink . ';vertical-align:top;';

	$rows = '';
	foreach ( $rsvps as $r ) {
		$rows .= '<tr>'
			. '<td style="' . $td . '">' . esc_html( $r['name'] ) . '</td>'
			. '<td style="' . $td . '">' . ( $r['email'] ? '<a href="mailto:' . esc_attr( $r['email'] ) . '" style="color:' . $blue . ';">' . esc_html( $r['email'] ) . '</a>' : '' ) . '</td>'
			. '<td style="' . $td . 'text-align:center;">' . esc_html( (string) $r['party'] ) . '</td>'
			. '<td style="' . $td . 'text-align:center;">' . ( $r['updates'] ? esc_html__( 'Yes', 'club-connection-events' ) : '' ) . '</td>'
			. '</tr>';
	}

	$html  = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $title ) . '</title></head>';
	$html .= '<body style="margin:0;padding:0;background:#f3efe6;">';
	$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3efe6;"><tr><td align="center" style="padding:32px 12px;">';
	$html .= '<table role="presentation" width="640" cellpadding="0" cellspacing="0" style="width:100%;max-width:640px;background:#ffffff;">';
	$html .= '<tr><td align="center" style="padding:24px 32px 18px;"><img src="' . esc_url( cce_events_email_logo_url() ) . '" width="140" alt="The Launch Collective Sonoma County" style="display:block;width:140px;max-width:100%;height:auto;border:0;"></td></tr>';
	$html .= '<tr><td style="height:8px;line-height:8px;font-size:0;background:' . $gold . ';">&nbsp;</td></tr>';
	$html .= '<tr><td style="height:6px;line-height:6px;font-size:0;background:' . $sand . ';">&nbsp;</td></tr>';

	$html .= '<tr><td style="padding:32px 32px 8px;">';
	$html .= '<p style="margin:0 0 8px;font-family:' . $sans . ';font-size:12px;letter-spacing:3px;text-transform:uppercase;color:#9a5a38;">' . esc_html__( 'RSVP list', 'club-connection-events' ) . '</p>';
	$html .= '<h1 style="margin:0 0 8px;font-family:' . $serif . ';font-weight:normal;font-size:28px;line-height:1.2;color:' . $blue . ';">' . esc_html( $title . ( $d['theme'] ? ' · ' . $d['theme'] : '' ) ) . '</h1>';
	$html .= '<p style="margin:0;font-family:' . $sans . ';font-size:15px;line-height:1.6;color:' . $ink . ';">' . esc_html( $when ) . ( $where ? '<br>' . esc_html( $where ) : '' ) . '</p>';
	$html .= '</td></tr>';

	$html .= '<tr><td style="padding:20px 32px 0;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td style="background:' . $blue . ';padding:16px 20px;font-family:' . $serif . ';font-size:22px;color:#ffffff;">' . esc_html( $summary ) . '</td></tr></table></td></tr>';

	$html .= '<tr><td style="padding:20px 32px 0;">';
	if ( $rsvps ) {
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">';
		$html .= '<tr><th style="' . $th . '">' . esc_html__( 'Name', 'club-connection-events' ) . '</th><th style="' . $th . '">' . esc_html__( 'Email', 'club-connection-events' ) . '</th><th style="' . $th . 'text-align:center;">' . esc_html__( 'Party', 'club-connection-events' ) . '</th><th style="' . $th . 'text-align:center;">' . esc_html__( 'Wants updates', 'club-connection-events' ) . '</th></tr>';
		$html .= $rows . '</table>';
	} else {
		$html .= '<p style="margin:0;font-family:' . $sans . ';font-size:15px;line-height:1.6;color:' . $ink . ';">' . esc_html__( 'Nobody has RSVPed for this date yet. RSVPs stay open until it starts.', 'club-connection-events' ) . '</p>';
	}
	$html .= '</td></tr>';

	$html .= '<tr><td style="padding:24px 32px 32px;font-family:' . $sans . ';font-size:13px;line-height:1.6;color:' . $muted . ';">'
		. ( 'paid' === $d['admission'] ? esc_html__( 'Ticket sales stay open until the event starts, so a few more may come in. Orders are in WooCommerce.', 'club-connection-events' ) : esc_html__( 'RSVPs stay open until the event starts, so a few more may come in. The full list is in Fluent Forms.', 'club-connection-events' ) )
		. ' <a href="' . esc_url( $d['url'] ) . '" style="color:' . $blue . ';">' . esc_html__( 'Event page', 'club-connection-events' ) . '</a></td></tr>';

	$html .= '</table></td></tr></table></body></html>';
	return $html;
}

/**
 * Admin preview: the list for the next Event Date with a host. Sends nothing.
 */
function cce_events_roster_preview() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'club-connection-events' ) );
	}
	check_admin_referer( 'cce_events_roster_preview' );
	foreach ( cce_events_upcoming( array( 'include' => 'series' ) ) as $d ) {
		if ( $d['host'] ) {
			echo cce_events_roster_html( $d, cce_events_roster_rsvps( $d ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			exit;
		}
	}
	wp_die( esc_html__( 'No upcoming Event Date has a host yet.', 'club-connection-events' ) );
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

/**
 * Clear the task on deactivation.
 */
function cce_events_roster_clear_cron() {
	wp_clear_scheduled_hook( 'cce_events_roster_tick' );
}
register_deactivation_hook( CCE_EVENTS_PATH . 'cce-events.php', 'cce_events_roster_clear_cron' );
