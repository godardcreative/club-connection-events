<?php
/**
 * The events listing: one date-ordered list of everything coming up.
 *
 *   [cce_events_list]       every upcoming date, soonest first
 *   [cce_events_rotator]    the next few as cards, for the homepage
 *   [cce_events_subscribe]  "Add our events to your calendar" links
 *   [cce_next_date]         the next date of one event, for its own page
 *
 * Shared attributes:
 *   series="harvest-party,library-tasting"  limit to these events (slugs)
 *   limit="6"                               [cce_events_list] only; 0 = no limit
 *   count="4"                               [cce_events_rotator] only
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the stylesheet; templates enqueue it when they render.
 */
function cce_events_register_listing_assets() {
	wp_register_style( 'cce-events-listing', CCE_EVENTS_URL . 'assets/css/listing.css', array(), CCE_EVENTS_VERSION );
}
add_action( 'wp_enqueue_scripts', 'cce_events_register_listing_assets' );

/**
 * Has this item already ended? Uses end time, then start time, then end of day.
 *
 * @param string $date  Y-m-d.
 * @param string $start H:i.
 * @param string $end   H:i.
 * @param int    $now   Site-local timestamp.
 * @return bool
 */
function cce_events_has_ended( $date, $start, $end, $now ) {
	$cutoff = $end ? $end : ( $start ? $start : '23:59' );
	$ts     = strtotime( $date . ' ' . $cutoff );
	return $ts && $ts < $now;
}

/**
 * Upcoming items, normalized and sorted soonest first.
 *
 * @param array $args Keys: series (slugs), limit (0 for all). include is accepted and ignored.
 * @return array[]
 */
function cce_events_upcoming( array $args = array() ) {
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

	$meta_query = array(
		'cce_date' => array(
			'key'     => 'cce_occ_date',
			'value'   => current_time( 'Ymd' ),
			'compare' => '>=',
		),
	);

	$series_ids = array();
	foreach ( (array) $args['series'] as $slug ) {
		$found = cce_events_find_series( $slug );
		if ( $found ) {
			$series_ids[] = (string) $found;
		}
	}
	if ( $args['series'] && ! $series_ids ) {
		return array(); // Asked for series that do not exist.
	}
	if ( $series_ids ) {
		$meta_query[] = array(
			'key'     => 'cce_occ_series',
			'value'   => $series_ids,
			'compare' => 'IN',
		);
	}

	$occurrences = get_posts(
		array(
			'post_type'          => 'cce_event_date',
			'post_status'        => 'publish',
			'posts_per_page'     => -1,
			'fields'             => 'ids',
			'ignore_custom_sort' => true,
			'meta_query'         => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		)
	);
	foreach ( $occurrences as $occ_id ) {
		$data = cce_events_occurrence_data( $occ_id );
		if ( $data && ! cce_events_has_ended( $data['date'], $data['start'], $data['end'], $now ) ) {
			$items[] = $data;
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
 * Parse the shared shortcode attributes.
 *
 * @param array $atts Raw attributes.
 * @return array
 */
function cce_events_listing_args( array $atts ) {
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
function cce_events_render_item( array $d, $layout ) {
	$ts       = strtotime( $d['date'] . ' 12:00:00' );
	$time     = cce_events_format_time_range( $d['start'], $d['end'] );
	$external = ! empty( $d['external'] );
	$classes  = array( 'cce-ev', 'cce-ev--' . $layout );
	if ( $d['save_the_date'] ) {
		$classes[] = 'cce-ev--std';
	}
	if ( 'scheduled' !== $d['status'] ) {
		$classes[] = 'cce-ev--' . $d['status'];
	}
	$has_media = 'card' === $layout && $d['image_id'];
	if ( $has_media ) {
		$classes[] = 'cce-ev--has-media';
	}

	if ( $d['host'] ) {
		$where = $d['host']['name'] . ( $d['host']['city'] ? ', ' . $d['host']['city'] : '' );
	} elseif ( $d['save_the_date'] && 'scheduled' === $d['status'] ) {
		$where = __( 'Location announced soon', 'club-connection-events' );
	} else {
		$where = '';
	}

	$link_attrs = $external ? ' target="_blank" rel="noopener"' : '';

	ob_start();
	?>
	<article class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
		<?php if ( $has_media ) : ?>
			<a class="cce-ev-media" href="<?php echo esc_url( $d['url'] ); ?>"<?php echo $link_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?> tabindex="-1" aria-hidden="true">
				<?php echo wp_get_attachment_image( $d['image_id'], 'medium', false, array( 'alt' => '' ) ); ?>
			</a>
		<?php endif; ?>

		<div class="cce-ev-date" aria-hidden="true">
			<span class="cce-ev-month"><?php echo esc_html( date_i18n( 'M', $ts ) ); ?></span>
			<span class="cce-ev-day"><?php echo esc_html( date_i18n( 'j', $ts ) ); ?></span>
		</div>

		<div class="cce-ev-body">
			<?php if ( 'card' === $layout && $d['save_the_date'] && 'scheduled' === $d['status'] ) : ?>
				<p class="cce-ev-flag"><?php esc_html_e( 'Save the date', 'club-connection-events' ); ?></p>
			<?php endif; ?>
			<p class="cce-ev-when">
				<?php if ( 'card' === $layout ) : ?>
					<?php echo esc_html( date_i18n( 'l', $ts ) ); ?>
				<?php else : ?>
					<?php echo esc_html( cce_events_format_date( $d['date'] ) ); ?>
				<?php endif; ?>
				<?php if ( $time ) : ?>
					&middot; <?php echo esc_html( $time ); ?>
				<?php endif; ?>
			</p>
			<h3 class="cce-ev-title">
				<a href="<?php echo esc_url( $d['url'] ); ?>"<?php echo $link_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>><?php echo esc_html( $d['title'] ); ?></a>
			</h3>
			<?php if ( $d['theme'] ) : ?>
				<p class="cce-ev-theme"><?php echo esc_html( $d['theme'] ); ?></p>
			<?php endif; ?>
			<?php if ( 'scheduled' !== $d['status'] ) : ?>
				<p class="cce-ev-status"><?php echo 'cancelled' === $d['status'] ? esc_html__( 'Cancelled', 'club-connection-events' ) : esc_html__( 'Postponed', 'club-connection-events' ); ?></p>
			<?php endif; ?>
			<?php if ( $where ) : ?>
				<p class="cce-ev-where"><?php echo esc_html( $where ); ?></p>
			<?php endif; ?>
			<?php if ( 'row' === $layout && $d['summary'] ) : ?>
				<p class="cce-ev-summary"><?php echo esc_html( $d['summary'] ); ?></p>
			<?php endif; ?>
		</div>
	</article>
	<?php
	return ob_get_clean();
}

/**
 * [cce_events_list]
 *
 * @param array $atts Attributes.
 * @return string
 */
function cce_events_list_shortcode( $atts = array() ) {
	$atts          = shortcode_atts(
		array(
			'series'  => '',
			'include' => 'all',
			'limit'   => 0,
		),
		$atts,
		'cce_events_list'
	);
	$args          = cce_events_listing_args( $atts );
	$args['limit'] = absint( $atts['limit'] );
	$items         = cce_events_upcoming( $args );

	wp_enqueue_style( 'cce-events-listing' );
	ob_start();
	?>
	<div class="cce-evlist">
		<?php if ( ! $items ) : ?>
			<p class="cce-evlist-empty"><?php esc_html_e( 'New dates are on the way. Check back soon.', 'club-connection-events' ); ?></p>
		<?php else : ?>
			<?php
			foreach ( $items as $item ) {
				echo cce_events_render_item( $item, 'row' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			?>
		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'cce_events_list', 'cce_events_list_shortcode' );

/**
 * [cce_events_rotator] — the next few dates as horizontally scrolling cards. No JavaScript.
 *
 * @param array $atts Attributes.
 * @return string
 */
function cce_events_rotator_shortcode( $atts = array() ) {
	$atts          = shortcode_atts(
		array(
			'series'  => '',
			'include' => 'all',
			'count'   => 4,
		),
		$atts,
		'cce_events_rotator'
	);
	$args          = cce_events_listing_args( $atts );
	$args['limit'] = max( 1, absint( $atts['count'] ) );
	$items         = cce_events_upcoming( $args );

	if ( ! $items ) {
		return '';
	}

	wp_enqueue_style( 'cce-events-listing' );
	ob_start();
	?>
	<div class="cce-evrot" role="region" aria-label="<?php esc_attr_e( 'Upcoming events', 'club-connection-events' ); ?>" tabindex="0">
		<?php
		foreach ( $items as $item ) {
			echo cce_events_render_item( $item, 'card' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		}
		?>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'cce_events_rotator', 'cce_events_rotator_shortcode' );

/**
 * [cce_next_date series="sip-mingle"] — the next date of one series, with
 * host, address, and access notes, for the series' own page. Replaces the
 * hand-edited "Next Meetup" block: add an Event Date and the page updates.
 *
 * @param array $atts Attributes: series (slug), empty (text when nothing is scheduled).
 * @return string
 */
function cce_events_next_date_shortcode( $atts = array() ) {
	$atts = shortcode_atts(
		array(
			'series' => '',
			'empty'  => __( 'The next date is on its way.', 'club-connection-events' ),
		),
		$atts,
		'cce_next_date'
	);

	if ( '' === $atts['series'] ) {
		return '';
	}

	$items = cce_events_upcoming(
		array(
			'include' => 'series',
			'series'  => array( sanitize_title( $atts['series'] ) ),
			'limit'   => 1,
		)
	);

	wp_enqueue_style( 'cce-events-listing' );
	if ( ! $items ) {
		return '<p class="cce-occ-tba">' . esc_html( $atts['empty'] ) . '</p>';
	}
	return cce_events_render_occurrence_page( $items[0], false );
}
add_shortcode( 'cce_next_date', 'cce_events_next_date_shortcode' );

