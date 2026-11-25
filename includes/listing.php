<?php
/**
 * The events listing: one date-ordered list of everything coming up.
 *
 *   [tlc_events_list]       every upcoming date, soonest first
 *   [tlc_events_rotator]    the next few as cards, for the homepage
 *   [tlc_events_subscribe]  "Add TLC events to your calendar" links
 *   [tlc_next_date]         the next date of one series, for its Divi page
 *
 * Both listings merge series occurrences (Sip & Mingle, Coffee & Convo) with
 * one-off `event` posts (member submissions, workshops), so everything lists
 * the same way. [tlc_event_calendar] is untouched and still works.
 *
 * Shared attributes:
 *   series="sip-mingle,coffee-convo"  limit to these series (slugs)
 *   include="all|series|community"    "series" drops one-off events;
 *                                     "community" shows only one-off events
 *   limit="6"                         [tlc_events_list] only; 0 = no limit
 *   count="4"                         [tlc_events_rotator] only
 *
 * @package TLC_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the stylesheet; templates enqueue it when they render.
 */
function tlc_events_register_listing_assets() {
	wp_register_style( 'tlc-events-listing', TLC_EVENTS_URL . 'assets/css/listing.css', array(), TLC_EVENTS_VERSION );
}
add_action( 'wp_enqueue_scripts', 'tlc_events_register_listing_assets' );

/**
 * Has this item already ended? Uses end time, then start time, then end of day.
 *
 * @param string $date  Y-m-d.
 * @param string $start H:i.
 * @param string $end   H:i.
 * @param int    $now   Site-local timestamp.
 * @return bool
 */
function tlc_events_has_ended( $date, $start, $end, $now ) {
	$cutoff = $end ? $end : ( $start ? $start : '23:59' );
	$ts     = strtotime( $date . ' ' . $cutoff );
	return $ts && $ts < $now;
}

/**
 * Upcoming items, normalized and sorted soonest first.
 *
 * @param array $args Keys: include ('all' or 'series'), series (slugs), limit (0 for all).
 * @return array[]
 */
function tlc_events_upcoming( array $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'include' => 'all',
			'series'  => array(),
			'limit'   => 0,
		)
	);

	$now   = strtotime( current_time( 'Y-m-d H:i:s' ) );
	$items = array();

	// ---- Series occurrences. ------------------------------------------------
	$meta_query = array(
		'tlc_date' => array(
			'key'     => 'tlc_occ_date',
			'value'   => current_time( 'Ymd' ),
			'compare' => '>=',
		),
	);

	$series_ids = array();
	foreach ( (array) $args['series'] as $slug ) {
		$found = tlc_events_find_series( $slug );
		if ( $found ) {
			$series_ids[] = (string) $found;
		}
	}
	if ( $args['series'] && ! $series_ids ) {
		return array(); // Asked for series that do not exist.
	}
	if ( $series_ids ) {
		$meta_query[] = array(
			'key'     => 'tlc_occ_series',
			'value'   => $series_ids,
			'compare' => 'IN',
		);
	}

	$occurrences = 'community' === $args['include'] ? array() : get_posts(
		array(
			'post_type'          => 'tlc_occurrence',
			'post_status'        => 'publish',
			'posts_per_page'     => -1,
			'fields'             => 'ids',
			'ignore_custom_sort' => true,
			'meta_query'         => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		)
	);
	foreach ( $occurrences as $occ_id ) {
		$data = tlc_events_occurrence_data( $occ_id );
		if ( $data && ! tlc_events_has_ended( $data['date'], $data['start'], $data['end'], $now ) ) {
			$items[] = $data;
		}
	}

	// ---- One-off events (not series). ---------------------------------------
	if ( 'series' !== $args['include'] && ! $series_ids ) {
		$events = get_posts(
			array(
				'post_type'          => 'event',
				'post_status'        => 'publish',
				'posts_per_page'     => -1,
				'fields'             => 'ids',
				'ignore_custom_sort' => true,
				'meta_query'         => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => 'event_date',
						'value'   => current_time( 'Y-m-d' ),
						'compare' => '>=',
						'type'    => 'DATE',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => 'tlc_is_series',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => 'tlc_is_series',
							'value'   => '1',
							'compare' => '!=',
						),
					),
				),
			)
		);
		foreach ( $events as $event_id ) {
			$item = tlc_events_event_data( $event_id );
			if ( $item && ! tlc_events_has_ended( $item['date'], $item['start'], $item['end'], $now ) ) {
				$items[] = $item;
			}
		}
	}

	usort(
		$items,
		function ( $a, $b ) {
			$ka = $a['date'] . ' ' . ( $a['start'] ? $a['start'] : '99:99' );
			$kb = $b['date'] . ' ' . ( $b['start'] ? $b['start'] : '99:99' );
			return strcmp( $ka, $kb );
		}
	);

	$limit = absint( $args['limit'] );
	return $limit ? array_slice( $items, 0, $limit ) : $items;
}

/**
 * A one-off `event` post in the same shape as an occurrence.
 *
 * @param int $event_id Event ID.
 * @return array|null
 */
function tlc_events_event_data( $event_id ) {
	$date = tlc_events_normalize_date( tlc_events_get( 'event_date', $event_id ) );
	if ( ! $date ) {
		return null;
	}
	$ticket = (string) tlc_events_get( 'ticket_link', $event_id );
	$desc   = (string) tlc_events_get( 'event_description', $event_id );
	if ( ! $desc ) {
		$desc = (string) get_post_field( 'post_content', $event_id );
	}

	return array(
		'type'          => 'event',
		'id'            => absint( $event_id ),
		'series_id'     => 0,
		'series_title'  => '',
		'series_url'    => '',
		'title'         => get_post_field( 'post_title', $event_id ),
		'url'           => $ticket ? $ticket : get_permalink( $event_id ),
		'external'      => (bool) $ticket,
		'date'          => $date,
		'start'         => tlc_events_normalize_time( tlc_events_get( 'event_time', $event_id ) ),
		'end'           => tlc_events_normalize_time( tlc_events_get( 'event_end_time', $event_id ) ),
		'host'          => null,
		'save_the_date' => false,
		'venue_note'    => '',
		'theme'         => '',
		'details'       => '',
		'summary'       => wp_trim_words( wp_strip_all_tags( $desc ), 28 ),
		'status'        => 'scheduled',
		'admission'     => 'free',
		'ticket_url'    => '',
		'image_id'      => (int) get_post_thumbnail_id( $event_id ),
		'community'     => (bool) get_post_meta( $event_id, 'tlc_edit_key', true ),
	);
}

/**
 * Parse the shared shortcode attributes.
 *
 * @param array $atts Raw attributes.
 * @return array
 */
function tlc_events_listing_args( array $atts ) {
	$series = array_filter( array_map( 'sanitize_title', explode( ',', (string) $atts['series'] ) ) );
	return array(
		'include' => in_array( $atts['include'], array( 'series', 'community' ), true ) ? $atts['include'] : 'all',
		'series'  => $series,
	);
}

/**
 * One card or row.
 *
 * @param array  $d      Item data.
 * @param string $layout 'row' or 'card'.
 * @return string
 */
function tlc_events_render_item( array $d, $layout ) {
	$ts       = strtotime( $d['date'] . ' 12:00:00' );
	$time     = tlc_events_format_time_range( $d['start'], $d['end'] );
	$external = ! empty( $d['external'] );
	$classes  = array( 'tlc-ev', 'tlc-ev--' . $layout );
	if ( $d['save_the_date'] ) {
		$classes[] = 'tlc-ev--std';
	}
	if ( 'scheduled' !== $d['status'] ) {
		$classes[] = 'tlc-ev--' . $d['status'];
	}
	$has_media = 'card' === $layout && $d['image_id'];
	if ( $has_media ) {
		$classes[] = 'tlc-ev--has-media';
	}

	if ( $d['host'] ) {
		$where = $d['host']['name'] . ( $d['host']['city'] ? ', ' . $d['host']['city'] : '' );
	} elseif ( $d['save_the_date'] && 'scheduled' === $d['status'] ) {
		$where = __( 'Location announced soon', 'tlc-events' );
	} else {
		$where = '';
	}

	$link_attrs = $external ? ' target="_blank" rel="noopener"' : '';

	ob_start();
	?>
	<article class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
		<?php if ( $has_media ) : ?>
			<a class="tlc-ev-media" href="<?php echo esc_url( $d['url'] ); ?>"<?php echo $link_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?> tabindex="-1" aria-hidden="true">
				<?php echo wp_get_attachment_image( $d['image_id'], 'medium', false, array( 'alt' => '' ) ); ?>
			</a>
		<?php endif; ?>

		<div class="tlc-ev-date" aria-hidden="true">
			<span class="tlc-ev-month"><?php echo esc_html( date_i18n( 'M', $ts ) ); ?></span>
			<span class="tlc-ev-day"><?php echo esc_html( date_i18n( 'j', $ts ) ); ?></span>
		</div>

		<div class="tlc-ev-body">
			<?php if ( 'card' === $layout && $d['save_the_date'] && 'scheduled' === $d['status'] ) : ?>
				<p class="tlc-ev-flag"><?php esc_html_e( 'Save the date', 'tlc-events' ); ?></p>
			<?php endif; ?>
			<p class="tlc-ev-when">
				<?php if ( 'card' === $layout ) : ?>
					<?php echo esc_html( date_i18n( 'l', $ts ) ); ?>
				<?php else : ?>
					<?php echo esc_html( tlc_events_format_date( $d['date'] ) ); ?>
				<?php endif; ?>
				<?php if ( $time ) : ?>
					&middot; <?php echo esc_html( $time ); ?>
				<?php endif; ?>
			</p>
			<h3 class="tlc-ev-title">
				<a href="<?php echo esc_url( $d['url'] ); ?>"<?php echo $link_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>><?php echo esc_html( $d['title'] ); ?></a>
			</h3>
			<?php if ( $d['theme'] ) : ?>
				<p class="tlc-ev-theme"><?php echo esc_html( $d['theme'] ); ?></p>
			<?php endif; ?>
			<?php if ( 'scheduled' !== $d['status'] ) : ?>
				<p class="tlc-ev-status"><?php echo 'cancelled' === $d['status'] ? esc_html__( 'Cancelled', 'tlc-events' ) : esc_html__( 'Postponed', 'tlc-events' ); ?></p>
			<?php endif; ?>
			<?php if ( $where ) : ?>
				<p class="tlc-ev-where"><?php echo esc_html( $where ); ?></p>
			<?php endif; ?>
			<?php if ( 'row' === $layout && $d['summary'] ) : ?>
				<p class="tlc-ev-summary"><?php echo esc_html( $d['summary'] ); ?></p>
			<?php endif; ?>
			<?php if ( $d['community'] ) : ?>
				<p class="tlc-ev-tag"><?php esc_html_e( 'Community event', 'tlc-events' ); ?></p>
			<?php endif; ?>
		</div>
	</article>
	<?php
	return ob_get_clean();
}

/**
 * [tlc_events_list]
 *
 * @param array $atts Attributes.
 * @return string
 */
function tlc_events_list_shortcode( $atts = array() ) {
	$atts          = shortcode_atts(
		array(
			'series'  => '',
			'include' => 'all',
			'limit'   => 0,
		),
		$atts,
		'tlc_events_list'
	);
	$args          = tlc_events_listing_args( $atts );
	$args['limit'] = absint( $atts['limit'] );
	$items         = tlc_events_upcoming( $args );

	wp_enqueue_style( 'tlc-events-listing' );
	ob_start();
	?>
	<div class="tlc-evlist">
		<?php if ( ! $items ) : ?>
			<p class="tlc-evlist-empty"><?php esc_html_e( 'New dates are on the way. Check back soon.', 'tlc-events' ); ?></p>
		<?php else : ?>
			<?php
			foreach ( $items as $item ) {
				echo tlc_events_render_item( $item, 'row' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			?>
		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'tlc_events_list', 'tlc_events_list_shortcode' );

/**
 * [tlc_events_rotator] — the next few dates as horizontally scrolling cards. No JavaScript.
 *
 * @param array $atts Attributes.
 * @return string
 */
function tlc_events_rotator_shortcode( $atts = array() ) {
	$atts          = shortcode_atts(
		array(
			'series'  => '',
			'include' => 'all',
			'count'   => 4,
		),
		$atts,
		'tlc_events_rotator'
	);
	$args          = tlc_events_listing_args( $atts );
	$args['limit'] = max( 1, absint( $atts['count'] ) );
	$items         = tlc_events_upcoming( $args );

	if ( ! $items ) {
		return '';
	}

	wp_enqueue_style( 'tlc-events-listing' );
	ob_start();
	?>
	<div class="tlc-evrot" role="region" aria-label="<?php esc_attr_e( 'Upcoming TLC events', 'tlc-events' ); ?>" tabindex="0">
		<?php
		foreach ( $items as $item ) {
			echo tlc_events_render_item( $item, 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		}
		?>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'tlc_events_rotator', 'tlc_events_rotator_shortcode' );

/**
 * [tlc_next_date series="sip-mingle"] — the next date of one series, with
 * host, address, and access notes, for the series' own page. Replaces the
 * hand-edited "Next Meetup" block: add an Event Date and the page updates.
 *
 * @param array $atts Attributes: series (slug), empty (text when nothing is scheduled).
 * @return string
 */
function tlc_events_next_date_shortcode( $atts = array() ) {
	$atts = shortcode_atts(
		array(
			'series' => '',
			'empty'  => __( 'The next date is on its way.', 'tlc-events' ),
		),
		$atts,
		'tlc_next_date'
	);

	if ( '' === $atts['series'] ) {
		return '';
	}

	$items = tlc_events_upcoming(
		array(
			'include' => 'series',
			'series'  => array( sanitize_title( $atts['series'] ) ),
			'limit'   => 1,
		)
	);

	wp_enqueue_style( 'tlc-events-listing' );
	if ( ! $items ) {
		return '<p class="tlc-occ-tba">' . esc_html( $atts['empty'] ) . '</p>';
	}
	return tlc_events_render_occurrence_page( $items[0], false );
}
add_shortcode( 'tlc_next_date', 'tlc_events_next_date_shortcode' );

