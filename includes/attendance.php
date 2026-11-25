<?php
/**
 * Attendance: one row per person per event.
 *
 * RSVPs (the series RSVP forms) and check-ins (the one check-in form behind the
 * printed QR code) both land here, matched to an Event Date. A person is
 * matched by WordPress account when they are logged in, else by email, so an
 * RSVP and a later check-in by the same person share one row.
 *
 * Guests count too. When a guest later joins the community with the same
 * email, user_register links their past rows to the new account.
 *
 * Times are stored in UTC.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CCE_EVENTS_ATTENDANCE_DB', '3' );

/**
 * Table name.
 *
 * @return string
 */
function cce_events_attendance_table() {
	global $wpdb;
	return $wpdb->prefix . 'cce_attendance';
}

/**
 * Create or update the table.
 */
function cce_events_attendance_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table   = cce_events_attendance_table();
	$charset = $wpdb->get_charset_collate();

	dbDelta(
		"CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		event_id bigint(20) unsigned NOT NULL,
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		email varchar(190) NOT NULL DEFAULT '',
		name varchar(190) NOT NULL DEFAULT '',
		party smallint(5) unsigned NOT NULL DEFAULT 1,
		rsvp_at datetime NULL DEFAULT NULL,
		checked_in_at datetime NULL DEFAULT NULL,
		cancelled_at datetime NULL DEFAULT NULL,
		ask_offer text NULL,
		shared_ask tinyint(1) NOT NULL DEFAULT 0,
		ask_feed_id bigint(20) unsigned NOT NULL DEFAULT 0,
		rsvp_entry_id bigint(20) unsigned NOT NULL DEFAULT 0,
		checkin_entry_id bigint(20) unsigned NOT NULL DEFAULT 0,
		order_id bigint(20) unsigned NOT NULL DEFAULT 0,
		guest_names text NULL,
		source varchar(20) NOT NULL DEFAULT '',
		created_at datetime NOT NULL,
		updated_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY event_email (event_id,email),
		KEY user_id (user_id),
		KEY event_id (event_id)
		) {$charset};"
	);

	update_option( 'cce_events_attendance_db', CCE_EVENTS_ATTENDANCE_DB, false );
}

/**
 * Install on first load after an update (plugin uploads skip activation).
 */
function cce_events_attendance_maybe_install() {
	if ( get_option( 'cce_events_attendance_db' ) !== CCE_EVENTS_ATTENDANCE_DB ) {
		cce_events_attendance_install();
	}
}
add_action( 'init', 'cce_events_attendance_maybe_install', 5 );

/**
 * Record an RSVP or a check-in.
 *
 * @param int   $event_id Event Date (cce_event_date) or one-off event ID.
 * @param array $a        type ('rsvp'|'checkin'), email, name, user_id, party,
 *                        at (UTC mysql datetime), entry_id, ask_offer, shared, source.
 * @return int Row ID, 0 when nothing was recorded.
 */
function cce_events_attendance_record( $event_id, array $a ) {
	global $wpdb;

	$event_id = absint( $event_id );
	$email    = strtolower( sanitize_email( isset( $a['email'] ) ? $a['email'] : '' ) );
	if ( ! $event_id || ! is_email( $email ) ) {
		return 0;
	}

	$table   = cce_events_attendance_table();
	$type    = isset( $a['type'] ) && 'checkin' === $a['type'] ? 'checkin' : 'rsvp';
	$user_id = isset( $a['user_id'] ) ? absint( $a['user_id'] ) : 0;
	if ( ! $user_id ) {
		$user    = get_user_by( 'email', $email );
		$user_id = $user ? (int) $user->ID : 0;
	}

	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND email = %s", $event_id, $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! $row && $user_id ) {
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND user_id = %d", $event_id, $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	$now  = current_time( 'mysql', true );
	$at   = ! empty( $a['at'] ) ? $a['at'] : $now;
	$name = isset( $a['name'] ) ? trim( sanitize_text_field( $a['name'] ) ) : '';

	$data = array( 'updated_at' => $now );
	if ( $user_id ) {
		$data['user_id'] = $user_id;
	}
	if ( '' !== $name ) {
		$data['name'] = $name;
	}

	if ( 'rsvp' === $type ) {
		$data['rsvp_at']       = $at;
		$data['party']         = isset( $a['party'] ) ? max( 1, absint( $a['party'] ) ) : 1;
		$data['rsvp_entry_id'] = isset( $a['entry_id'] ) ? absint( $a['entry_id'] ) : 0;
		$data['cancelled_at']  = null; // A new RSVP undoes an earlier cancel.
	} else {
		$data['checked_in_at']    = $at;
		$data['checkin_entry_id'] = isset( $a['entry_id'] ) ? absint( $a['entry_id'] ) : 0;
		$ask                      = isset( $a['ask_offer'] ) ? trim( sanitize_textarea_field( $a['ask_offer'] ) ) : '';
		if ( '' !== $ask ) {
			$data['ask_offer'] = $ask;
		}
		$data['shared_ask'] = ! empty( $a['shared'] ) ? 1 : 0;
	}

	if ( $row ) {
		$wpdb->update( $table, $data, array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $row->id;
	}

	$data['event_id']   = $event_id;
	$data['email']      = $email;
	$data['source']     = isset( $a['source'] ) ? sanitize_key( $a['source'] ) : $type;
	$data['created_at'] = $now;
	$wpdb->insert( $table, $data ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return (int) $wpdb->insert_id;
}

/**
 * One row by ID.
 *
 * @param int $id Row ID.
 * @return object|null
 */
function cce_events_attendance_get( $id ) {
	global $wpdb;
	$table = cce_events_attendance_table();
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Rows for one member, newest event first.
 *
 * @param int $user_id User ID.
 * @return object[]
 */
function cce_events_attendance_for_user( $user_id ) {
	global $wpdb;
	$table = cce_events_attendance_table();
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY COALESCE(checked_in_at, rsvp_at) DESC", absint( $user_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Rows for one event, by name.
 *
 * @param int $event_id Event ID.
 * @return object[]
 */
function cce_events_attendance_for_event( $event_id ) {
	global $wpdb;
	$table = cce_events_attendance_table();
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d ORDER BY name ASC", absint( $event_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * A guest who joins later: link their past rows to the new account.
 *
 * @param int $user_id New user ID.
 */
function cce_events_attendance_link_new_user( $user_id ) {
	global $wpdb;
	$user = get_userdata( $user_id );
	if ( ! $user || ! $user->user_email ) {
		return;
	}
	$table = cce_events_attendance_table();
	$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET user_id = %d WHERE user_id = 0 AND email = %s", (int) $user_id, strtolower( $user->user_email ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}
add_action( 'user_register', 'cce_events_attendance_link_new_user', 20 );

/*
 * Matching a form entry to an event.
 */

/**
 * Check-in form ID (the form behind the printed QR code).
 *
 * @return int
 */
function cce_events_checkin_form_id() {
	return (int) apply_filters( 'cce_events_checkin_form_id', 7 );
}

/**
 * The Event Date (or one-off event) a check-in at this moment belongs to:
 * whatever is scheduled that day, closest start time wins.
 *
 * @param int $timestamp Unix time of the check-in.
 * @return int Event ID, 0 when nothing was on.
 */
function cce_events_checkin_event_for( $timestamp ) {
	$tz   = wp_timezone();
	$day  = ( new DateTime( '@' . (int) $timestamp ) )->setTimezone( $tz );
	$keys = array( $day->format( 'Ymd' ), $day->format( 'Y-m-d' ) );

	$candidates = array();

	$occ_ids = get_posts(
		array(
			'post_type'          => 'cce_event_date',
			'post_status'        => 'publish',
			'posts_per_page'     => 10,
			'fields'             => 'ids',
			'ignore_custom_sort' => true,
			'meta_query'         => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => 'cce_occ_date',
					'value'   => $keys,
					'compare' => 'IN',
				),
			),
		)
	);
	foreach ( $occ_ids as $id ) {
		$d = cce_events_occurrence_data( $id );
		if ( $d && 'cancelled' !== $d['status'] ) {
			$candidates[ $id ] = $d['start'] ? $d['start'] : '12:00';
		}
	}

	if ( ! $candidates ) {
		$event_ids = get_posts(
			array(
				'post_type'          => 'cce_event',
				'post_status'        => 'publish',
				'posts_per_page'     => 10,
				'fields'             => 'ids',
				'ignore_custom_sort' => true,
				'meta_query'         => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => 'event_date',
						'value'   => $keys,
						'compare' => 'IN',
					),
				),
			)
		);
		foreach ( $event_ids as $id ) {
			if ( ! cce_events_is_series( $id ) ) {
				$time               = cce_events_normalize_time( get_post_meta( $id, 'event_time', true ) );
				$candidates[ $id ] = $time ? $time : '12:00';
			}
		}
	}

	$best      = 0;
	$best_diff = PHP_INT_MAX;
	foreach ( $candidates as $id => $start ) {
		try {
			$start_ts = ( new DateTime( $day->format( 'Y-m-d' ) . ' ' . $start, $tz ) )->getTimestamp();
		} catch ( Exception $e ) {
			$start_ts = (int) $timestamp;
		}
		$diff = abs( (int) $timestamp - $start_ts );
		if ( $diff < $best_diff ) {
			$best      = (int) $id;
			$best_diff = $diff;
		}
	}

	return (int) apply_filters( 'cce_events_checkin_event', $best, $timestamp );
}

/**
 * The Event Date an RSVP belongs to: the Event Date page it was sent from,
 * else (sent from a series page) that series' next date on or after it.
 *
 * @param int    $form_id   RSVP form ID.
 * @param int    $embed_id  Page the form was embedded on.
 * @param int    $timestamp Unix time of the RSVP.
 * @return int Event Date ID, 0 when none.
 */
function cce_events_rsvp_event_for( $form_id, $embed_id, $timestamp ) {
	if ( $embed_id && 'cce_event_date' === get_post_type( $embed_id ) ) {
		return (int) $embed_id;
	}

	$day = ( new DateTime( '@' . (int) $timestamp ) )->setTimezone( wp_timezone() )->format( 'Ymd' );
	foreach ( cce_events_series_ids() as $series_id ) {
		if ( absint( get_post_meta( $series_id, 'cce_series_rsvp_form', true ) ) !== (int) $form_id ) {
			continue;
		}
		$next = get_posts(
			array(
				'post_type'          => 'cce_event_date',
				'post_status'        => 'publish',
				'posts_per_page'     => 1,
				'fields'             => 'ids',
				'ignore_custom_sort' => true,
				'meta_key'           => 'cce_occ_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'            => 'meta_value',
				'order'              => 'ASC',
				'meta_query'         => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => 'cce_occ_series',
						'value' => (string) $series_id,
					),
					array(
						'key'     => 'cce_occ_date',
						'value'   => $day,
						'compare' => '>=',
					),
				),
			)
		);
		if ( $next ) {
			// Only the coming date counts. A series-page RSVP from months before
			// the first Event Date existed belongs to a gathering with no record.
			$next_day = cce_events_normalize_date( get_post_meta( $next[0], 'cce_occ_date', true ) );
			$window   = (int) apply_filters( 'cce_events_rsvp_window_days', 35 );
			if ( $next_day && strtotime( $next_day . ' 23:59:59' ) - (int) $timestamp <= $window * DAY_IN_SECONDS ) {
				return (int) $next[0];
			}
		}
	}
	return 0;
}

/**
 * Pull the shared fields out of a Fluent Forms response.
 *
 * @param array $r Response data.
 * @return array email, name, party.
 */
function cce_events_attendance_person( array $r ) {
	$first = isset( $r['names']['first_name'] ) ? $r['names']['first_name'] : '';
	$last  = isset( $r['names']['last_name'] ) ? $r['names']['last_name'] : '';
	return array(
		'email' => isset( $r['email'] ) ? (string) $r['email'] : '',
		'name'  => trim( $first . ' ' . $last ),
		'party' => isset( $r['numeric_field'] ) ? absint( $r['numeric_field'] ) : 1,
	);
}

/**
 * Turn one Fluent Forms entry into an attendance row.
 *
 * @param int    $entry_id  Entry ID.
 * @param int    $form_id   Form ID.
 * @param array  $r         Response data.
 * @param int    $user_id   Submitting user (0 for a guest).
 * @param int    $timestamp Unix time of the entry.
 * @param string $source    'form' live, 'backfill' from history.
 * @return int Row ID, 0 when the entry is not an RSVP or check-in, or matched no event.
 */
function cce_events_attendance_from_entry( $entry_id, $form_id, array $r, $user_id, $timestamp, $source ) {
	$form_id = (int) $form_id;
	$person  = cce_events_attendance_person( $r );
	$at      = gmdate( 'Y-m-d H:i:s', (int) $timestamp );

	if ( cce_events_checkin_form_id() === $form_id ) {
		$event_id = cce_events_checkin_event_for( $timestamp );
		$fields   = cce_events_checkin_fields();
		$ask      = isset( $r[ $fields['ask_offer'] ] ) ? (string) $r[ $fields['ask_offer'] ] : '';
		$shared   = ! empty( $r[ $fields['share'] ] );
		return cce_events_attendance_record(
			$event_id,
			array(
				'type'      => 'checkin',
				'email'     => $person['email'],
				'name'      => $person['name'],
				'user_id'   => $user_id,
				'at'        => $at,
				'entry_id'  => $entry_id,
				'ask_offer' => $ask,
				'shared'    => $shared,
				'source'    => $source,
			)
		);
	}

	if ( in_array( $form_id, cce_events_rsvp_form_ids(), true ) ) {
		$embed    = isset( $r['__fluent_form_embded_post_id'] ) ? absint( $r['__fluent_form_embded_post_id'] ) : 0;
		$event_id = cce_events_rsvp_event_for( $form_id, $embed, $timestamp );
		return cce_events_attendance_record(
			$event_id,
			array(
				'type'     => 'rsvp',
				'email'    => $person['email'],
				'name'     => $person['name'],
				'user_id'  => $user_id,
				'party'    => $person['party'],
				'at'       => $at,
				'entry_id' => $entry_id,
				'source'   => $source,
			)
		);
	}

	return 0;
}

/**
 * Live entries.
 *
 * @param int   $entry_id  Entry ID.
 * @param array $form_data Submitted data.
 * @param mixed $form      Form object.
 */
function cce_events_attendance_on_submission( $entry_id, $form_data, $form ) {
	$form_id = is_object( $form ) && isset( $form->id ) ? absint( $form->id ) : 0;
	if ( ! $form_id || ! is_array( $form_data ) ) {
		return;
	}
	$row_id = cce_events_attendance_from_entry( $entry_id, $form_id, $form_data, get_current_user_id(), time(), 'form' );

	if ( $row_id && cce_events_checkin_form_id() === $form_id ) {
		/**
		 * A check-in was recorded.
		 *
		 * @param int   $row_id    Attendance row ID.
		 * @param array $form_data Submitted data.
		 * @param int   $user_id   Submitting user, 0 for a guest.
		 */
		do_action( 'cce_events/checked_in', $row_id, $form_data, get_current_user_id() );
	}
}
add_action( 'fluentform/submission_inserted', 'cce_events_attendance_on_submission', 30, 3 );

/**
 * One-time backfill from past Fluent Forms entries, in batches, on admin loads.
 */
function cce_events_attendance_backfill() {
	if ( get_option( 'cce_events_attendance_backfilled' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	global $wpdb;

	$forms = array_merge( array( cce_events_checkin_form_id() ), cce_events_rsvp_form_ids() );
	$forms = array_values( array_filter( array_unique( array_map( 'absint', $forms ) ) ) );
	if ( ! $forms ) {
		return;
	}

	$table   = $wpdb->prefix . 'fluentform_submissions';
	$after   = absint( get_option( 'cce_events_attendance_backfill_cursor', 0 ) );
	$holders = implode( ',', array_fill( 0, count( $forms ), '%d' ) );
	$rows    = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->prepare(
			"SELECT id, form_id, response, user_id, created_at FROM {$table} WHERE id > %d AND form_id IN ({$holders}) AND status <> 'trashed' ORDER BY id ASC LIMIT 300", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			array_merge( array( $after ), $forms )
		)
	);

	if ( ! $rows ) {
		update_option( 'cce_events_attendance_backfilled', gmdate( 'c' ), false );
		return;
	}

	$tz = wp_timezone();
	foreach ( $rows as $row ) {
		$r = json_decode( (string) $row->response, true );
		if ( is_array( $r ) ) {
			try {
				$ts = ( new DateTime( $row->created_at, $tz ) )->getTimestamp(); // Fluent Forms stores site-local time.
			} catch ( Exception $e ) {
				$ts = strtotime( $row->created_at );
			}
			cce_events_attendance_from_entry( (int) $row->id, (int) $row->form_id, $r, (int) $row->user_id, $ts, 'backfill' );
		}
		$after = (int) $row->id;
	}
	update_option( 'cce_events_attendance_backfill_cursor', $after, false );
}
add_action( 'admin_init', 'cce_events_attendance_backfill' );
