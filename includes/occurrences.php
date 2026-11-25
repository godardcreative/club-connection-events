<?php
/**
 * Occurrences — one dated gathering of a series.
 *
 * A series is an existing `event` post with "This is a recurring series"
 * ticked (Sip & Mingle, Coffee & Convo). Each occurrence belongs to one series
 * and lives at /event/{series-slug}/{Y-m-d}/, under the series page, so the
 * series keeps its SEO weight and every date gets a page a host can share.
 *
 * Host and details are optional. With only a date, an occurrence reads as a
 * save-the-date ("Location announced soon"); add a host and it becomes a full
 * listing. Nobody sets that state by hand.
 *
 * Times and host fall back to the series defaults at render time, so a blank
 * field on an occurrence means "same as usual".
 *
 * @package TLC_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/occurrence-page.php';

/**
 * Register the tlc_occurrence post type, filed under the Events menu.
 */
function tlc_events_register_occurrence_cpt() {
	$labels = array(
		'name'               => __( 'Event Dates', 'tlc-events' ),
		'singular_name'      => __( 'Event Date', 'tlc-events' ),
		'menu_name'          => __( 'Event Dates', 'tlc-events' ),
		'all_items'          => __( 'Event Dates', 'tlc-events' ),
		'add_new_item'       => __( 'Add New Event Date', 'tlc-events' ),
		'edit_item'          => __( 'Edit Event Date', 'tlc-events' ),
		'new_item'           => __( 'New Event Date', 'tlc-events' ),
		'view_item'          => __( 'View Event Date', 'tlc-events' ),
		'search_items'       => __( 'Search Event Dates', 'tlc-events' ),
		'not_found'          => __( 'No event dates yet', 'tlc-events' ),
		'not_found_in_trash' => __( 'No event dates in the trash', 'tlc-events' ),
	);

	register_post_type(
		'tlc_occurrence',
		array(
			'labels'              => $labels,
			'public'              => true,
			'publicly_queryable'  => true,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_menu'        => 'edit.php?post_type=event',
			'show_in_rest'        => false,
			'has_archive'         => false,
			'supports'            => array( 'title', 'thumbnail' ),
			'capability_type'     => 'post',
			'query_var'           => true,
			// URLs are built by tlc_events_occurrence_permalink() and the rule below.
			'rewrite'             => false,
		)
	);

	// One rule per series with a linked page: /events/sip-mingle/2026-10-13/.
	// Paths come from an option refreshed when a series or page is saved, so
	// normal page loads run no extra query.
	foreach ( (array) get_option( 'tlc_events_series_paths', array() ) as $key => $path ) {
		if ( 0 === strpos( $path, 'event/' ) ) {
			continue; // Covered by the general rule below.
		}
		add_rewrite_rule(
			'^' . preg_quote( $path, '#' ) . '/([0-9]{4}-[0-9]{2}-[0-9]{2})/?$',
			'index.php?post_type=tlc_occurrence&name=' . $key . '-$matches[1]',
			'top'
		);
	}

	// Fallback for a series with no linked page: /event/{slug}/{date}/.
	add_rewrite_rule(
		'^event/([^/]+)/([0-9]{4}-[0-9]{2}-[0-9]{2})/?$',
		'index.php?post_type=tlc_occurrence&name=$matches[1]-$matches[2]',
		'top'
	);
}

/**
 * Rebuild the series path map and the rewrite rules when it changes.
 */
function tlc_events_refresh_series_paths() {
	$paths = array();
	foreach ( tlc_events_series_ids() as $series_id ) {
		$paths[ tlc_events_series_key( $series_id ) ] = tlc_events_series_path( $series_id );
	}
	if ( get_option( 'tlc_events_series_paths' ) === $paths ) {
		return;
	}
	update_option( 'tlc_events_series_paths', $paths, false );
	tlc_events_register_occurrence_cpt();
	flush_rewrite_rules( false );

	// Keep occurrence slugs in step with a renamed series or page.
	foreach ( get_posts(
		array(
			'post_type'          => 'tlc_occurrence',
			'post_status'        => 'any',
			'posts_per_page'     => -1,
			'fields'             => 'ids',
			'ignore_custom_sort' => true,
		)
	) as $occ_id ) {
		tlc_events_occurrence_autotitle( $occ_id );
	}
}

/**
 * Refresh paths after a series is saved through ACF.
 *
 * @param int|string $post_id Post ID.
 */
function tlc_events_maybe_refresh_after_series_save( $post_id ) {
	if ( is_numeric( $post_id ) && 'event' === get_post_type( $post_id ) ) {
		tlc_events_refresh_series_paths();
	}
}
add_action( 'acf/save_post', 'tlc_events_maybe_refresh_after_series_save', 30 );

/**
 * Refresh paths when a page linked to a series changes its slug or parent.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $after   Post after the update.
 * @param WP_Post $before  Post before the update.
 */
function tlc_events_maybe_refresh_after_page_save( $post_id, $after, $before ) {
	if ( 'page' !== $after->post_type ) {
		return;
	}
	if ( $after->post_name !== $before->post_name || $after->post_parent !== $before->post_parent || $after->post_status !== $before->post_status ) {
		tlc_events_refresh_series_paths();
	}
}
add_action( 'post_updated', 'tlc_events_maybe_refresh_after_page_save', 10, 3 );

/**
 * A series with a linked page sends its old /event/ address to that page (301),
 * so the page keeps its rank and the duplicate disappears. Series without a
 * linked page, and every one-off event, are untouched.
 */
function tlc_events_series_redirect() {
	if ( ! is_singular( 'event' ) ) {
		return;
	}
	$series_id = get_queried_object_id();
	if ( ! tlc_events_is_series( $series_id ) ) {
		return;
	}
	$page_id = tlc_events_series_page_id( $series_id );
	if ( $page_id ) {
		wp_safe_redirect( get_permalink( $page_id ), 301 );
		exit;
	}
}
add_action( 'template_redirect', 'tlc_events_series_redirect' );

/**
 * One address per date: a date reached through the /event/ fallback after its
 * series gained a page forwards (301) to the address under that page.
 */
function tlc_events_occurrence_canonical_redirect() {
	if ( ! is_singular( 'tlc_occurrence' ) ) {
		return;
	}
	$canonical = get_permalink( get_queried_object_id() );
	$requested = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
	$want      = (string) wp_parse_url( $canonical, PHP_URL_PATH );
	if ( $requested && $want && untrailingslashit( $requested ) !== untrailingslashit( $want ) ) {
		wp_safe_redirect( $canonical, 301 );
		exit;
	}
}
add_action( 'template_redirect', 'tlc_events_occurrence_canonical_redirect' );
add_action( 'init', 'tlc_events_register_occurrence_cpt' );

/**
 * /event/sip-mingle/2026-11-10/
 *
 * @param string  $url  Default link.
 * @param WP_Post $post Post.
 * @return string
 */
function tlc_events_occurrence_permalink( $url, $post ) {
	if ( 'tlc_occurrence' !== $post->post_type ) {
		return $url;
	}
	$series_id = tlc_events_post_id( get_post_meta( $post->ID, 'tlc_occ_series', true ) );
	$date      = tlc_events_normalize_date( get_post_meta( $post->ID, 'tlc_occ_date', true ) );
	if ( ! $series_id || ! $date ) {
		return $url;
	}
	return home_url( user_trailingslashit( tlc_events_series_path( $series_id ) . '/' . $date ) );
}
add_filter( 'post_type_link', 'tlc_events_occurrence_permalink', 10, 2 );

/**
 * After ACF saves, set the title and slug from series + date so nobody types them.
 * Title: "Sip & Mingle, Nov 10, 2026". Slug: "sip-mingle-2026-11-10".
 *
 * @param int|string $post_id Post being saved.
 */
function tlc_events_occurrence_autotitle( $post_id ) {
	if ( ! is_numeric( $post_id ) || 'tlc_occurrence' !== get_post_type( $post_id ) ) {
		return;
	}
	$post_id   = absint( $post_id );
	$series_id = tlc_events_post_id( get_post_meta( $post_id, 'tlc_occ_series', true ) );
	$date      = tlc_events_normalize_date( get_post_meta( $post_id, 'tlc_occ_date', true ) );
	if ( ! $series_id || ! $date ) {
		return;
	}

	$series_title = get_post_field( 'post_title', $series_id );
	$title        = sprintf( '%s, %s', $series_title, date_i18n( 'M j, Y', strtotime( $date . ' 12:00:00' ) ) );
	$slug         = tlc_events_series_key( $series_id ) . '-' . $date;

	$post = get_post( $post_id );
	if ( $post->post_title === $title && $post->post_name === $slug ) {
		return;
	}

	remove_action( 'acf/save_post', 'tlc_events_occurrence_autotitle', 20 );
	wp_update_post(
		array(
			'ID'         => $post_id,
			'post_title' => $title,
			'post_name'  => $slug,
		)
	);
	add_action( 'acf/save_post', 'tlc_events_occurrence_autotitle', 20 );

	// Two dates for one series on the same day would collide on the URL.
	$saved = get_post_field( 'post_name', $post_id );
	if ( $saved !== $slug ) {
		set_transient( 'tlc_events_slug_clash_' . get_current_user_id(), $title, 60 );
	}
}
add_action( 'acf/save_post', 'tlc_events_occurrence_autotitle', 20 );

/**
 * Warn when a second occurrence of the same series lands on the same date.
 */
function tlc_events_slug_clash_notice() {
	$key   = 'tlc_events_slug_clash_' . get_current_user_id();
	$title = get_transient( $key );
	if ( ! $title ) {
		return;
	}
	delete_transient( $key );
	echo '<div class="notice notice-warning"><p>';
	/* translators: %s: occurrence title. */
	echo esc_html( sprintf( __( '%s already exists for this series. This copy got a different web address. Delete one so people land on the right page.', 'tlc-events' ), $title ) );
	echo '</p></div>';
}
add_action( 'admin_notices', 'tlc_events_slug_clash_notice' );

/**
 * Hide the title box on occurrences; the title writes itself.
 */
function tlc_events_occurrence_hide_title() {
	$screen = get_current_screen();
	if ( $screen && 'tlc_occurrence' === $screen->post_type && 'post' === $screen->base ) {
		echo '<style>#titlediv{display:none;}</style>';
	}
}
add_action( 'admin_head', 'tlc_events_occurrence_hide_title' );

/**
 * Everything a template needs about one occurrence, with series fallbacks applied.
 *
 * @param int $post_id Occurrence ID.
 * @return array|null
 */
function tlc_events_occurrence_data( $post_id ) {
	$post_id = absint( $post_id );
	if ( 'tlc_occurrence' !== get_post_type( $post_id ) ) {
		return null;
	}

	$series_id = tlc_events_post_id( get_post_meta( $post_id, 'tlc_occ_series', true ) );
	$date      = tlc_events_normalize_date( get_post_meta( $post_id, 'tlc_occ_date', true ) );
	if ( ! $series_id || ! $date ) {
		return null;
	}

	$start = tlc_events_normalize_time( get_post_meta( $post_id, 'tlc_occ_start', true ) );
	$end   = tlc_events_normalize_time( get_post_meta( $post_id, 'tlc_occ_end', true ) );
	if ( ! $start ) {
		$start = tlc_events_normalize_time( get_post_meta( $series_id, 'tlc_series_start', true ) );
	}
	if ( ! $end ) {
		$end = tlc_events_normalize_time( get_post_meta( $series_id, 'tlc_series_end', true ) );
	}

	$host_id = tlc_events_post_id( get_post_meta( $post_id, 'tlc_occ_host', true ) );
	if ( ! $host_id ) {
		$host_id = tlc_events_post_id( get_post_meta( $series_id, 'tlc_series_host', true ) );
	}
	$host = tlc_events_host_data( $host_id );

	$status = (string) get_post_meta( $post_id, 'tlc_occ_status', true );
	if ( ! in_array( $status, array( 'scheduled', 'cancelled', 'postponed' ), true ) ) {
		$status = 'scheduled';
	}

	// Photo, first match wins: this date's own featured image, the host's
	// photo, the series page's featured image, the series event's.
	$image_id = (int) get_post_thumbnail_id( $post_id );
	if ( ! $image_id && $host && $host['image_id'] ) {
		$image_id = (int) $host['image_id'];
	}
	if ( ! $image_id ) {
		$page_id  = tlc_events_series_page_id( $series_id );
		$image_id = $page_id ? (int) get_post_thumbnail_id( $page_id ) : 0;
	}
	if ( ! $image_id ) {
		$image_id = (int) get_post_thumbnail_id( $series_id );
	}

	$excerpt = (string) get_post_meta( $series_id, 'tlc_series_summary', true );

	return array(
		'type'          => 'occurrence',
		'id'            => $post_id,
		'series_id'     => $series_id,
		'series_title'  => get_post_field( 'post_title', $series_id ),
		'series_url'    => tlc_events_series_url( $series_id ),
		'title'         => get_post_field( 'post_title', $series_id ),
		'url'           => get_permalink( $post_id ),
		'date'          => $date,
		'start'         => $start,
		'end'           => $end,
		'host'          => $host,
		'save_the_date' => null === $host,
		'venue_note'    => (string) get_post_meta( $post_id, 'tlc_occ_venue_note', true ),
		'theme'         => (string) get_post_meta( $post_id, 'tlc_occ_theme', true ),
		'details'       => (string) get_post_meta( $post_id, 'tlc_occ_details', true ),
		'summary'       => $excerpt,
		'status'        => $status,
		'admission'     => 'paid' === get_post_meta( $post_id, 'tlc_occ_admission', true ) ? 'paid' : 'free',
		'ticket_url'    => (string) get_post_meta( $post_id, 'tlc_occ_ticket_url', true ),
		'image_id'      => $image_id,
		'community'     => false,
	);
}

/**
 * Admin list: date, series, host, status. Sorted by event date, soonest first.
 *
 * @param array $columns Columns.
 * @return array
 */
function tlc_events_occurrence_columns( $columns ) {
	return array(
		'cb'         => $columns['cb'],
		'title'      => __( 'Event date', 'tlc-events' ),
		'tlc_date'   => __( 'Date', 'tlc-events' ),
		'tlc_series' => __( 'Series', 'tlc-events' ),
		'tlc_host'   => __( 'Host', 'tlc-events' ),
		'tlc_status' => __( 'Status', 'tlc-events' ),
	);
}
add_filter( 'manage_tlc_occurrence_posts_columns', 'tlc_events_occurrence_columns' );

/**
 * Render the occurrence columns.
 *
 * @param string $column  Column key.
 * @param int    $post_id Occurrence ID.
 */
function tlc_events_occurrence_column_content( $column, $post_id ) {
	$data = tlc_events_occurrence_data( $post_id );
	if ( ! $data ) {
		if ( 'tlc_date' === $column ) {
			esc_html_e( 'Needs a series and a date', 'tlc-events' );
		}
		return;
	}
	switch ( $column ) {
		case 'tlc_date':
			echo esc_html( tlc_events_format_date( $data['date'] ) );
			break;
		case 'tlc_series':
			echo esc_html( $data['series_title'] );
			break;
		case 'tlc_host':
			echo $data['host'] ? esc_html( $data['host']['name'] ) : '<em>' . esc_html__( 'Save the date', 'tlc-events' ) . '</em>';
			break;
		case 'tlc_status':
			echo esc_html( ucfirst( $data['status'] ) );
			break;
	}
}
add_action( 'manage_tlc_occurrence_posts_custom_column', 'tlc_events_occurrence_column_content', 10, 2 );

/**
 * Make the Date column sortable.
 *
 * @param array $columns Sortable columns.
 * @return array
 */
function tlc_events_occurrence_sortable( $columns ) {
	$columns['tlc_date'] = 'tlc_date';
	return $columns;
}
add_filter( 'manage_edit-tlc_occurrence_sortable_columns', 'tlc_events_occurrence_sortable' );

/**
 * Default the admin list to event date, soonest first.
 *
 * @param WP_Query $query Query.
 */
function tlc_events_occurrence_admin_order( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || 'tlc_occurrence' !== $query->get( 'post_type' ) ) {
		return;
	}
	$orderby = $query->get( 'orderby' );
	if ( ! $orderby || 'tlc_date' === $orderby ) {
		$query->set( 'ignore_custom_sort', true ); // Post Types Order is active on this site.
		$query->set( 'meta_key', 'tlc_occ_date' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$query->set( 'orderby', 'meta_value' );
		if ( ! $query->get( 'order' ) || ! $orderby ) {
			$query->set( 'order', 'ASC' );
		}
	}
}
add_action( 'pre_get_posts', 'tlc_events_occurrence_admin_order' );

/**
 * The occurrence page body. Divi renders the title; this fills the content.
 *
 * @param string $content Post content.
 * @return string
 */
function tlc_events_occurrence_content( $content ) {
	if ( ! is_singular( 'tlc_occurrence' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	$data = tlc_events_occurrence_data( get_the_ID() );
	if ( ! $data ) {
		return $content;
	}
	wp_enqueue_style( 'tlc-events-listing' );
	return tlc_events_render_occurrence_full( $data ) . $content;
}
add_filter( 'the_content', 'tlc_events_occurrence_content' );

/**
 * Markup for a single occurrence page.
 *
 * @param array $d                Occurrence data.
 * @param bool  $show_series_link Show the "More about" button.
 * @return string
 */
function tlc_events_render_occurrence_page( array $d, $show_series_link = true ) {
	$time = tlc_events_format_time_range( $d['start'], $d['end'] );
	ob_start();
	?>
	<div class="tlc-occ">
		<?php if ( 'scheduled' !== $d['status'] ) : ?>
			<p class="tlc-occ-status tlc-occ-status--<?php echo esc_attr( $d['status'] ); ?>">
				<?php echo 'cancelled' === $d['status'] ? esc_html__( 'This gathering is cancelled.', 'tlc-events' ) : esc_html__( 'This gathering is postponed. A new date is coming.', 'tlc-events' ); ?>
			</p>
		<?php endif; ?>

		<p class="tlc-occ-when">
			<?php echo esc_html( tlc_events_format_date( $d['date'] ) ); ?>
			<?php if ( $time ) : ?>
				<span class="tlc-occ-sep">&middot;</span> <?php echo esc_html( $time ); ?>
			<?php endif; ?>
		</p>

		<?php if ( $d['theme'] ) : ?>
			<p class="tlc-occ-theme"><?php echo esc_html( $d['theme'] ); ?></p>
		<?php endif; ?>

		<?php if ( $d['host'] ) : ?>
			<div class="tlc-occ-host">
				<?php if ( $d['host']['image_id'] ) : ?>
					<div class="tlc-occ-host-image"><?php echo wp_get_attachment_image( $d['host']['image_id'], 'medium', false, array( 'alt' => esc_attr( $d['host']['name'] ) ) ); ?></div>
				<?php endif; ?>
				<div class="tlc-occ-host-body">
					<p class="tlc-occ-host-label"><?php esc_html_e( 'Hosted at', 'tlc-events' ); ?></p>
					<h3 class="tlc-occ-host-name">
						<?php if ( $d['host']['url'] ) : ?>
							<a href="<?php echo esc_url( $d['host']['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $d['host']['name'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $d['host']['name'] ); ?>
						<?php endif; ?>
					</h3>
					<?php if ( $d['host']['people'] ) : ?>
						<p class="tlc-occ-host-people">
							<?php
							/* translators: %s: host names. */
							echo esc_html( sprintf( __( 'Hosted by %s', 'tlc-events' ), tlc_events_join_names( $d['host']['people'] ) ) );
							?>
						</p>
					<?php endif; ?>
					<?php if ( $d['host']['blurb'] ) : ?>
						<p class="tlc-occ-host-blurb"><?php echo esc_html( $d['host']['blurb'] ); ?></p>
					<?php endif; ?>
					<p class="tlc-occ-address">
						<?php echo esc_html( trim( $d['host']['address'] . ', ' . $d['host']['city'], ', ' ) ); ?>
						<?php if ( $d['venue_note'] ) : ?>
							<br><?php echo esc_html( $d['venue_note'] ); ?>
						<?php endif; ?>
						<?php if ( $d['host']['map_url'] ) : ?>
							<br><a href="<?php echo esc_url( $d['host']['map_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Map and directions', 'tlc-events' ); ?></a>
						<?php endif; ?>
					</p>
					<?php if ( $d['host']['access'] ) : ?>
						<p class="tlc-occ-access"><strong><?php esc_html_e( 'Getting there:', 'tlc-events' ); ?></strong> <?php echo esc_html( $d['host']['access'] ); ?></p>
					<?php endif; ?>
				</div>
			</div>
		<?php else : ?>
			<p class="tlc-occ-tba"><?php esc_html_e( 'Location announced soon. Save the date and check back for the details.', 'tlc-events' ); ?></p>
		<?php endif; ?>

		<?php if ( $d['details'] ) : ?>
			<div class="tlc-occ-details"><?php echo wp_kses_post( wpautop( $d['details'] ) ); ?></div>
		<?php endif; ?>

		<p class="tlc-occ-actions">
			<?php $tix = function_exists( 'tlc_events_ticket_state' ) ? tlc_events_ticket_state( $d ) : 'none'; ?>
			<?php if ( 'external' === $tix && 'scheduled' === $d['status'] ) : ?>
				<a class="tlc-btn" href="<?php echo esc_url( $d['ticket_url'] ); ?>"><?php esc_html_e( 'Get tickets', 'tlc-events' ); ?></a>
			<?php elseif ( 'on_sale' === $tix ) : ?>
				<a class="tlc-btn" href="<?php echo esc_url( $d['url'] . '#tickets' ); ?>"><?php esc_html_e( 'Get tickets', 'tlc-events' ); ?></a>
			<?php endif; ?>
			<?php if ( $show_series_link ) : ?>
			<a class="tlc-btn tlc-btn--quiet" href="<?php echo esc_url( $d['series_url'] ); ?>">
				<?php
				/* translators: %s: series name. */
				echo esc_html( sprintf( __( 'More about %s', 'tlc-events' ), $d['series_title'] ) );
				?>
			</a>
			<?php endif; ?>
		</p>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Event schema on each occurrence page.
 */
function tlc_events_occurrence_schema() {
	if ( ! is_singular( 'tlc_occurrence' ) ) {
		return;
	}
	$d = tlc_events_occurrence_data( get_queried_object_id() );
	if ( ! $d ) {
		return;
	}

	$tz    = wp_timezone();
	$start = new DateTime( $d['date'] . ' ' . ( $d['start'] ? $d['start'] : '00:00' ), $tz );

	$schema = array(
		'@context'            => 'https://schema.org',
		'@type'               => 'Event',
		'name'                => html_entity_decode( $d['theme'] ? $d['series_title'] . ': ' . $d['theme'] : $d['series_title'], ENT_QUOTES, 'UTF-8' ),
		'url'                 => $d['url'],
		'startDate'           => $d['start'] ? $start->format( 'c' ) : $d['date'],
		'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
		'eventStatus'         => 'cancelled' === $d['status'] ? 'https://schema.org/EventCancelled' : ( 'postponed' === $d['status'] ? 'https://schema.org/EventPostponed' : 'https://schema.org/EventScheduled' ),
		'isAccessibleForFree' => 'free' === $d['admission'],
		'organizer'           => tlc_events_schema_organization(),
	);

	$description = tlc_events_schema_text( $d['details'] );
	if ( '' === $description && $d['theme'] ) {
		$description = $d['theme'];
	}
	if ( '' === $description ) {
		$description = $d['host']
			/* translators: 1: series name, 2: venue, 3: city. */
			? sprintf( __( '%1$s at %2$s, %3$s: a gathering of women founders and business owners in Sonoma County.', 'tlc-events' ), $d['series_title'], $d['host']['name'], $d['host']['city'] )
			/* translators: %s: series name. */
			: sprintf( __( '%s: a gathering of women founders and business owners in Sonoma County.', 'tlc-events' ), $d['series_title'] );
	}
	$schema['description'] = html_entity_decode( $description, ENT_QUOTES, 'UTF-8' );

	// Performer: the host people when named, otherwise the collective itself.
	$performers = array();
	if ( $d['host'] && ! empty( $d['host']['people'] ) ) {
		foreach ( $d['host']['people'] as $person ) {
			$performers[] = array(
				'@type' => 'Person',
				'name'  => $person,
			);
		}
	}
	$schema['performer'] = $performers ? $performers : tlc_events_schema_organization();

	// Offer: free RSVP, or the ticket price.
	$tix   = function_exists( 'tlc_events_ticket_state' ) ? tlc_events_ticket_state( $d ) : 'none';
	$offer = array(
		'@type'         => 'Offer',
		'url'           => 'external' === $tix && $d['ticket_url'] ? $d['ticket_url'] : $d['url'],
		'priceCurrency' => 'USD',
		'availability'  => 'sold_out' === $tix ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock',
		'validFrom'     => get_post_time( 'c', false, $d['id'] ),
	);
	if ( 'paid' === $d['admission'] && function_exists( 'tlc_events_ticket_price' ) ) {
		$price          = tlc_events_ticket_price( $d['id'] );
		if ( null !== $price ) {
			$offer['price'] = number_format( (float) $price, 2, '.', '' );
		}
	} else {
		$offer['price'] = '0';
	}
	$schema['offers'] = $offer;
	if ( $d['start'] && $d['end'] ) {
		$end               = new DateTime( $d['date'] . ' ' . $d['end'], $tz );
		$schema['endDate'] = $end->format( 'c' );
	}
	if ( $d['host'] ) {
		$schema['location'] = array(
			'@type'   => 'Place',
			'name'    => html_entity_decode( $d['host']['name'], ENT_QUOTES, 'UTF-8' ),
			'url'     => get_permalink( $d['host']['id'] ),
			'address' => array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => $d['host']['address'],
				'addressLocality' => $d['host']['city'],
				'addressRegion'   => 'CA',
				'addressCountry'  => 'US',
			),
		);
	}
	if ( $d['image_id'] ) {
		$img = wp_get_attachment_image_url( $d['image_id'], 'large' );
		if ( $img ) {
			$schema['image'] = $img;
		}
	}

	echo '<script type="application/ld+json">' . wp_json_encode( apply_filters( 'tlc_events_occurrence_schema', $schema, $d ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
}
add_action( 'wp_head', 'tlc_events_occurrence_schema' );
