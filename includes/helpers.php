<?php
/**
 * Shared helpers for the series / occurrence / host model.
 *
 * Every field read goes through cce_events_get(), so the plugin keeps working
 * (read-only, with raw meta) if ACF is ever deactivated.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read a field value. Prefers ACF's formatted value, falls back to raw meta.
 *
 * @param string $key     Field name.
 * @param int    $post_id Post ID.
 * @return mixed
 */
function cce_events_get( $key, $post_id ) {
	$post_id = absint( $post_id );
	if ( ! $post_id ) {
		return '';
	}
	if ( function_exists( 'get_field' ) ) {
		return get_field( $key, $post_id );
	}
	return get_post_meta( $post_id, $key, true );
}

/**
 * Normalize any stored date (Ymd, Y-m-d, d/m/Y from older ACF configs) to Y-m-d.
 *
 * @param string $value Raw date.
 * @return string Y-m-d, or '' when it cannot be read.
 */
function cce_events_normalize_date( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}
	if ( preg_match( '/^\d{8}$/', $value ) ) {
		return substr( $value, 0, 4 ) . '-' . substr( $value, 4, 2 ) . '-' . substr( $value, 6, 2 );
	}
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
		return $value;
	}
	$ts = strtotime( $value );
	return $ts ? gmdate( 'Y-m-d', $ts ) : '';
}

/**
 * Normalize a stored time (H:i:s, H:i, g:i a) to H:i.
 *
 * @param string $value Raw time.
 * @return string H:i, or ''.
 */
function cce_events_normalize_time( $value ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}
	if ( ! preg_match( '/[ap]\.?m/i', $value ) && preg_match( '/^(\d{1,2}):(\d{2})/', $value, $m ) && (int) $m[1] < 24 ) {
		return sprintf( '%02d:%s', (int) $m[1], $m[2] );
	}
	$ts = strtotime( '2000-01-01 ' . $value );
	return $ts ? gmdate( 'H:i', $ts ) : '';
}

/**
 * "Tuesday, November 10, 2026"
 *
 * @param string $date Y-m-d.
 * @return string
 */
function cce_events_format_date( $date ) {
	$ts = $date ? strtotime( $date . ' 12:00:00' ) : false;
	return $ts ? date_i18n( 'l, F j, Y', $ts ) : '';
}

/**
 * "5:30 PM to 7:30 PM", "5:30 PM", or ''.
 *
 * @param string $start H:i.
 * @param string $end   H:i.
 * @return string
 */
function cce_events_format_time_range( $start, $end ) {
	$fmt = function ( $t ) {
		$ts = $t ? strtotime( '2000-01-01 ' . $t ) : false;
		return $ts ? date_i18n( 'g:i A', $ts ) : '';
	};
	$s   = $fmt( $start );
	$e   = $fmt( $end );
	if ( $s && $e ) {
		/* translators: 1: start time, 2: end time. */
		return sprintf( __( '%1$s to %2$s', 'club-connection-events' ), $s, $e );
	}
	return $s ? $s : $e;
}

/**
 * Is this post an Event (the parent of Event Dates)? Every Event is: a
 * one-time event is an Event with a single date.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function cce_events_is_series( $post_id ) {
	return 'cce_event' === get_post_type( absint( $post_id ) );
}

/**
 * Resolve a post-object field that may come back as a WP_Post, an ID, or an array of either.
 *
 * @param mixed $value Field value.
 * @return int Post ID or 0.
 */
function cce_events_post_id( $value ) {
	if ( is_array( $value ) ) {
		$value = reset( $value );
	}
	if ( $value instanceof WP_Post ) {
		return (int) $value->ID;
	}
	return absint( $value );
}

/**
 * Everything a template needs about a host, or null when none is set.
 *
 * @param int $host_id cce_host post ID.
 * @return array|null
 */
function cce_events_host_data( $host_id ) {
	$host_id = absint( $host_id );
	if ( ! $host_id || 'cce_host' !== get_post_type( $host_id ) || 'publish' !== get_post_status( $host_id ) ) {
		return null;
	}

	$image_id = cce_events_post_id( get_post_meta( $host_id, 'cce_host_image', true ) );

	$people   = array();
	$user_ids = get_post_meta( $host_id, 'cce_host_people', true );
	foreach ( (array) $user_ids as $uid ) {
		$user = get_userdata( absint( is_array( $uid ) ? ( isset( $uid['ID'] ) ? $uid['ID'] : 0 ) : $uid ) );
		if ( $user ) {
			$people[] = $user->display_name;
		}
	}

	$names = (string) get_post_meta( $host_id, 'cce_host_people_names', true );
	foreach ( preg_split( '/\s*(?:,|&|\band\b)\s*/i', $names ) as $name ) {
		$name = trim( $name );
		if ( '' !== $name && ! in_array( $name, $people, true ) ) {
			$people[] = $name;
		}
	}

	return array(
		'id'        => $host_id,
		'name'      => get_post_field( 'post_title', $host_id ),
		'people'    => $people,
		'blurb'     => (string) get_post_meta( $host_id, 'cce_host_blurb', true ),
		'url'       => (string) get_post_meta( $host_id, 'cce_host_url', true ),
		'instagram' => ltrim( (string) get_post_meta( $host_id, 'cce_host_instagram', true ), '@ ' ),
		'address'   => (string) get_post_meta( $host_id, 'cce_host_address', true ),
		'city'      => (string) get_post_meta( $host_id, 'cce_host_city', true ),
		'map_url'   => (string) get_post_meta( $host_id, 'cce_host_map_url', true ),
		'access'    => (string) get_post_meta( $host_id, 'cce_host_access_notes', true ),
		'image_id'  => $image_id,
	);
}

/**
 * "Hosted by Alexis and Rena" from a list of names.
 *
 * @param array $names Display names.
 * @return string
 */
function cce_events_join_names( array $names ) {
	$names = array_values( array_filter( $names ) );
	$count = count( $names );
	if ( 0 === $count ) {
		return '';
	}
	if ( 1 === $count ) {
		return $names[0];
	}
	$last = array_pop( $names );
	/* translators: 1: comma-separated names, 2: final name. */
	return sprintf( __( '%1$s and %2$s', 'club-connection-events' ), implode( ', ', $names ), $last );
}

/**
 * The page that is the public face of an Event, if one is linked.
 *
 * @param int $series_id Series `event` ID.
 * @return int Page ID or 0.
 */
function cce_events_series_page_id( $series_id ) {
	$page_id = cce_events_post_id( get_post_meta( absint( $series_id ), 'cce_series_page', true ) );
	return ( $page_id && 'page' === get_post_type( $page_id ) && 'publish' === get_post_status( $page_id ) ) ? $page_id : 0;
}

/**
 * The public URL path of a series, no slashes at either end: "events/harvest-party"
 * when a page is linked, else "event/harvest-party".
 *
 * @param int $series_id Series ID.
 * @return string
 */
function cce_events_series_path( $series_id ) {
	$page_id = cce_events_series_page_id( $series_id );
	if ( $page_id ) {
		return trim( get_page_uri( $page_id ), '/' );
	}
	return cce_events_event_slug() . '/' . get_post_field( 'post_name', absint( $series_id ) );
}

/**
 * The Event post type's public slug.
 *
 * @return string
 */
function cce_events_event_slug() {
	return trim( (string) apply_filters( 'cce_events_event_slug', 'event' ), '/' );
}

/**
 * The short key used in occurrence slugs: the last part of the series path.
 *
 * @param int $series_id Series ID.
 * @return string
 */
function cce_events_series_key( $series_id ) {
	$parts = explode( '/', cce_events_series_path( $series_id ) );
	return (string) end( $parts );
}

/**
 * Where "More about Harvest Party" points: the linked page, else the series post.
 *
 * @param int $series_id Series ID.
 * @return string
 */
function cce_events_series_url( $series_id ) {
	$page_id = cce_events_series_page_id( $series_id );
	return $page_id ? get_permalink( $page_id ) : get_permalink( $series_id );
}

/**
 * Find a series by its key or post slug ("harvest-party").
 *
 * @param string $key Slug.
 * @return int Series ID or 0.
 */
function cce_events_find_series( $key ) {
	$key = sanitize_title( $key );
	if ( '' === $key ) {
		return 0;
	}
	foreach ( cce_events_series_ids() as $series_id ) {
		if ( cce_events_series_key( $series_id ) === $key || get_post_field( 'post_name', $series_id ) === $key ) {
			return $series_id;
		}
	}
	return 0;
}

/**
 * IDs of every published series.
 *
 * @return int[]
 */
function cce_events_series_ids() {
	return array_map(
		'intval',
		get_posts(
			array(
				'post_type'          => 'cce_event',
				'post_status'        => 'publish',
				'posts_per_page'     => -1,
				'fields'             => 'ids',
				'ignore_custom_sort' => true, // Ignored by Post Types Order, which would reorder the result.
			)
		)
	);
}

/**
 * The site as a schema.org Organization, shared by Event and venue schema.
 *
 * @return array
 */
function cce_events_schema_organization() {
	$org = array(
		'@type' => 'Organization',
		'name'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		'url'   => home_url( '/' ),
	);
	return apply_filters( 'cce_events_schema_organization', $org );
}

/**
 * Plain text for schema from stored HTML: tags stripped, whitespace collapsed,
 * trimmed to a sentence boundary under $max characters.
 *
 * @param string $html Stored rich text.
 * @param int    $max  Character ceiling.
 * @return string
 */
function cce_events_schema_text( $html, $max = 300 ) {
	$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' ) ) );
	if ( mb_strlen( $text ) <= $max ) {
		return $text;
	}
	$cut  = mb_substr( $text, 0, $max );
	$stop = mb_strrpos( $cut, '. ' );
	return $stop ? mb_substr( $cut, 0, $stop + 1 ) : rtrim( $cut ) . '…';
}

/**
 * The public page that lists events. Set it with the cce_events_listing_url
 * filter; the default is /events/.
 *
 * @return string
 */
function cce_events_listing_url() {
	return (string) apply_filters( 'cce_events_listing_url', home_url( '/events/' ) );
}

/**
 * The store's logo: WooCommerce's email header image, else the theme's
 * custom logo. Empty when neither is set.
 *
 * @return string
 */
function cce_events_logo_url() {
	$url = (string) get_option( 'woocommerce_email_header_image', '' );
	if ( '' === $url ) {
		$logo_id = (int) get_theme_mod( 'custom_logo' );
		$url     = $logo_id ? (string) wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
	}
	return (string) apply_filters( 'cce_events_logo_url', $url );
}
