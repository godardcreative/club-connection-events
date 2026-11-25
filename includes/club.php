<?php
/**
 * Club Connection Pro: who is a club member, read-only.
 *
 * Everything this plugin knows about membership comes through this file, and
 * this file only reads. It never writes user meta, never touches the levels
 * table, and never calls billing code.
 *
 * What counts, matching Club Connection Pro's own Square and Mailchimp sync:
 *
 *   tier    The wineClubMembershipLevel user meta. It is a plain id for a
 *           member who never changed clubs and a serialized array of every
 *           tier ever held once the member renews or switches, so the current
 *           tier is the last entry. 0 means cancelled.
 *   active  A tier that still exists in the levels table.
 *   paused  wineClubProcesManully is set (Pro's "Skip Shipment"). A paused
 *           member is still a member, but pays the general price.
 *
 * Square custom attributes are never read here. They mirror this data, and
 * reading them would make a ticket price depend on a network call.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Is Club Connection Pro active?
 *
 * @return bool
 */
function cce_events_club_ready() {
	return function_exists( 'wine_club_member_name' );
}

/**
 * Tier names by id, read once per request.
 *
 * @return array id => name
 */
function cce_events_club_tiers() {
	static $tiers = null;
	if ( null !== $tiers ) {
		return $tiers;
	}
	$tiers = array();
	if ( ! cce_events_club_ready() ) {
		return $tiers;
	}
	global $wpdb;
	$table = $wpdb->prefix . 'wineClubMembershipLevels';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $tiers;
	}
	foreach ( (array) $wpdb->get_results( "SELECT id, name FROM {$table}" ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$tiers[ (int) $row->id ] = (string) $row->name;
	}
	return $tiers;
}

/**
 * A user's current tier id. 0 when there is none.
 *
 * @param int $user_id User ID.
 * @return int
 */
function cce_events_club_tier_id( $user_id ) {
	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return 0;
	}
	$value = maybe_unserialize( get_user_meta( $user_id, 'wineClubMembershipLevel', true ) );
	if ( is_array( $value ) ) {
		$value = end( $value ); // Never $value[0]: on a scalar that is the first character.
	}
	return absint( $value );
}

/**
 * Club standing for one user.
 *
 * @param int $user_id User ID.
 * @return array status (active|paused|none), tier_id, tier_name.
 */
function cce_events_club_member( $user_id ) {
	$none = array(
		'status'    => 'none',
		'tier_id'   => 0,
		'tier_name' => '',
	);
	if ( ! cce_events_club_ready() ) {
		return $none;
	}
	$tier_id = cce_events_club_tier_id( $user_id );
	$tiers   = cce_events_club_tiers();
	if ( ! $tier_id || ! isset( $tiers[ $tier_id ] ) ) {
		return $none;
	}
	$paused = (bool) get_user_meta( absint( $user_id ), 'wineClubProcesManully', true );
	$member = array(
		'status'    => $paused ? 'paused' : 'active',
		'tier_id'   => $tier_id,
		'tier_name' => $tiers[ $tier_id ],
	);

	/**
	 * Club standing for one user.
	 *
	 * @param array $member  status, tier_id, tier_name.
	 * @param int   $user_id User ID.
	 */
	return (array) apply_filters( 'cce_events_club_member', $member, $user_id );
}

/**
 * Does this user get member pricing right now?
 *
 * @param int $user_id User ID.
 * @return bool
 */
function cce_events_club_is_active( $user_id ) {
	$m = cce_events_club_member( $user_id );
	return 'active' === $m['status'];
}

/**
 * Tell an admin when Club Connection Pro is missing. Events still work, and
 * everyone pays the general price.
 */
function cce_events_club_missing_notice() {
	if ( cce_events_club_ready() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Club Connection Events:', 'club-connection-events' ) . '</strong> ' .
		esc_html__( 'Club Connection Pro is not active, so nobody is recognized as a club member. Events and tickets still work, at the general price.', 'club-connection-events' ) .
		'</p></div>';
}
add_action( 'admin_notices', 'cce_events_club_missing_notice' );
