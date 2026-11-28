<?php
/**
 * The "Dates" box on the Event edit screen.
 *
 * An Event shows on the Events page only through its dates, and dates live
 * on their own screen. This box lists the Event's dates and offers "Add a
 * date", which opens a new Event Date with this Event already chosen. A
 * published Event with no dates also gets a notice saying why it is not
 * listed yet.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Event Dates belonging to one Event, soonest first.
 *
 * @param int $event_id Event ID.
 * @return WP_Post[]
 */
function cce_events_dates_for_event( $event_id ) {
	return get_posts(
		array(
			'post_type'          => 'cce_event_date',
			'post_status'        => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'posts_per_page'     => 100,
			'ignore_custom_sort' => true,
			'meta_key'           => 'cce_occ_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'orderby'            => 'meta_value',
			'order'              => 'ASC',
			'meta_query'         => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => 'cce_occ_series',
					'value' => (string) absint( $event_id ),
				),
			),
		)
	);
}

/**
 * URL that opens a new Event Date for this Event.
 *
 * @param int $event_id Event ID.
 * @return string
 */
function cce_events_add_date_url( $event_id ) {
	return add_query_arg(
		array(
			'post_type' => 'cce_event_date',
			'cce_event' => absint( $event_id ),
		),
		admin_url( 'post-new.php' )
	);
}

/**
 * Register the box.
 */
function cce_events_dates_box_register() {
	add_meta_box( 'cce-event-dates', __( 'Dates', 'club-connection-events' ), 'cce_events_dates_box', 'cce_event', 'side', 'high' );
}
add_action( 'add_meta_boxes_cce_event', 'cce_events_dates_box_register' );

/**
 * Render the box.
 *
 * @param WP_Post $post The Event.
 */
function cce_events_dates_box( $post ) {
	if ( 'auto-draft' === $post->post_status ) {
		echo '<p>' . esc_html__( 'Publish the Event first, then add its dates here. It shows on the Events page once it has a date.', 'club-connection-events' ) . '</p>';
		return;
	}
	$dates = cce_events_dates_for_event( $post->ID );
	if ( $dates ) {
		echo '<ul style="margin:0 0 12px;">';
		foreach ( $dates as $date ) {
			$ymd   = cce_events_normalize_date( get_post_meta( $date->ID, 'cce_occ_date', true ) );
			$label = $ymd ? date_i18n( 'D, M j, Y', strtotime( $ymd . ' 12:00:00' ) ) : __( 'No date set', 'club-connection-events' );
			$paid  = 'paid' === get_post_meta( $date->ID, 'cce_occ_admission', true );
			$note  = array( $paid ? __( 'tickets', 'club-connection-events' ) : __( 'free', 'club-connection-events' ) );
			if ( 'publish' !== $date->post_status ) {
				$note[] = __( 'draft', 'club-connection-events' );
			}
			echo '<li><a href="' . esc_url( (string) get_edit_post_link( $date->ID ) ) . '">' . esc_html( $label ) . '</a> <span style="color:#646970">(' . esc_html( implode( ', ', $note ) ) . ')</span></li>';
		}
		echo '</ul>';
	} else {
		echo '<p style="color:#b32d2e"><strong>' . esc_html__( 'No dates yet.', 'club-connection-events' ) . '</strong> ' . esc_html__( 'This Event shows on the Events page once it has a published date.', 'club-connection-events' ) . '</p>';
	}
	echo '<p><a class="button button-primary" href="' . esc_url( cce_events_add_date_url( $post->ID ) ) . '">' . esc_html__( 'Add a date', 'club-connection-events' ) . '</a></p>';
}

/**
 * Notice on a published Event that has no published dates.
 */
function cce_events_no_dates_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'cce_event' !== $screen->post_type || 'post' !== $screen->base ) {
		return;
	}
	$post = get_post();
	if ( ! $post || 'publish' !== $post->post_status ) {
		return;
	}
	foreach ( cce_events_dates_for_event( $post->ID ) as $date ) {
		if ( 'publish' === $date->post_status ) {
			return;
		}
	}
	echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'This Event is not on the Events page yet.', 'club-connection-events' ) . '</strong> ' .
		esc_html__( 'It shows there once it has a published date.', 'club-connection-events' ) .
		' <a href="' . esc_url( cce_events_add_date_url( $post->ID ) ) . '">' . esc_html__( 'Add a date', 'club-connection-events' ) . '</a></p></div>';
}
add_action( 'admin_notices', 'cce_events_no_dates_notice' );

/**
 * Preselect the Event on a new Event Date opened from "Add a date".
 *
 * Runs on prepare_field, the last step before ACF draws the field, so it
 * sets what the dropdown shows regardless of how the value was loaded.
 *
 * @param array $field Field.
 * @return array
 */
function cce_events_prefill_date_event( $field ) {
	if ( ! empty( $field['value'] ) || empty( $_GET['cce_event'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only prefill of a form field.
		return $field;
	}
	$event_id = absint( $_GET['cce_event'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only prefill of a form field.
	if ( 'cce_event' === get_post_type( $event_id ) ) {
		$field['value'] = $event_id;
	}
	return $field;
}
add_filter( 'acf/prepare_field/name=cce_occ_series', 'cce_events_prefill_date_event' );
