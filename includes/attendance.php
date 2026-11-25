<?php
/**
 * Attendance: one row per person per event.
 *
 * RSVPs (the RSVP form), ticket buyers (paid orders) and check-ins (the door
 * list) all land here, matched to an Event Date. A person is matched by
 * WordPress account when known, else by email, so an RSVP and a later
 * check-in by the same person share one row.
 *
 * Guests count too. When a guest later creates an account with the same
 * email, user_register links their past rows to it.
 *
 * Times are stored in UTC.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CCE_EVENTS_ATTENDANCE_DB', '1' );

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
 * @param int   $event_id Event Date (cce_event_date) ID.
 * @param array $a        type ('rsvp'|'checkin'), email, name, user_id, party,
 *                        at (UTC mysql datetime), source.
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
		$data['rsvp_at']      = $at;
		$data['party']        = isset( $a['party'] ) ? max( 1, absint( $a['party'] ) ) : 1;
		$data['cancelled_at'] = null; // A new RSVP undoes an earlier cancel.
	} else {
		$data['checked_in_at'] = $at;
		if ( ! $row && isset( $a['party'] ) ) {
			$data['party'] = max( 1, absint( $a['party'] ) ); // A walk-in.
		}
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

/**
 * Check a row in at the door, or undo it.
 *
 * @param int  $id Row ID.
 * @param bool $on True to check in, false to undo.
 * @return bool
 */
function cce_events_attendance_set_checked_in( $id, $on ) {
	global $wpdb;
	$now = current_time( 'mysql', true );
	return false !== $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		cce_events_attendance_table(),
		array(
			'checked_in_at' => $on ? $now : null,
			'updated_at'    => $now,
		),
		array( 'id' => absint( $id ) )
	);
}
