<?php
/**
 * Event Dates: one dated time an Event happens.
 *
 * Internally an Event is still called a "series" and an Event Date an
 * "occurrence", the names the code was written with. Each Event Date belongs
 * to one Event and lives at /event/{event-slug}/{Y-m-d}/, under the Event's
 * page, so the Event keeps its search weight and every date gets a page to
 * share.
 *
 * Venue and details are optional. With only a date, an Event Date reads as a
 * save-the-date ("Location announced soon"); add a venue and it becomes a full
 * listing. Nobody sets that state by hand.
 *
 * Times, venue and prices fall back to the Event's at render time, so a blank
 * field on an Event Date means "same as usual".
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the cce_event_date post type, filed under the Events menu.
 */
function cce_events_register_occurrence_cpt() {
	$labels = array(
		'name'               => __( 'Event Dates', 'club-connection-events' ),
		'singular_name'      => __( 'Event Date', 'club-connection-events' ),
		'menu_name'          => __( 'Event Dates', 'club-connection-events' ),
		'all_items'          => __( 'Event Dates', 'club-connection-events' ),
		'add_new_item'       => __( 'Add New Event Date', 'club-connection-events' ),
		'edit_item'          => __( 'Edit Event Date', 'club-connection-events' ),
		'new_item'           => __( 'New Event Date', 'club-connection-events' ),
		'view_item'          => __( 'View Event Date', 'club-connection-events' ),
		'search_items'       => __( 'Search Event Dates', 'club-connection-events' ),
		'not_found'          => __( 'No event dates yet', 'club-connection-events' ),
		'not_found_in_trash' => __( 'No event dates in the trash', 'club-connection-events' ),
	);

	register_post_type(
		'cce_event_date',
		array(
			'labels'              => $labels,
			'public'              => true,
			'publicly_queryable'  => true,
			'exclude_from_search' => true,
			'show_ui'             => true,
			'show_in_menu'        => 'edit.php?post_type=cce_event',
			'show_in_rest'        => false,
			'has_archive'         => false,
			'supports'            => array( 'title', 'thumbnail' ),
			'capability_type'     => 'post',
			'query_var'           => true,
			// URLs are built by cce_events_occurrence_permalink() and the rule below.
			'rewrite'             => false,
		)
	);

	// One rule per Event with a linked page: /events/harvest-party/2026-10-13/.
	// Paths come from an option refreshed when a series or page is saved, so
	// normal page loads run no extra query.
	foreach ( (array) get_option( 'cce_events_series_paths', array() ) as $key => $path ) {
		if ( 0 === strpos( $path, cce_events_event_slug() . '/' ) ) {
			continue; // Covered by the general rule below.
		}
		add_rewrite_rule(
			'^' . preg_quote( $path, '#' ) . '/([0-9]{4}-[0-9]{2}-[0-9]{2})/?$',
			'index.php?post_type=cce_event_date&name=' . $key . '-$matches[1]',
			'top'
		);
	}

	// Fallback for an Event with no linked page: /event/{slug}/{date}/.
	add_rewrite_rule(
		'^' . preg_quote( cce_events_event_slug(), '#' ) . '/([^/]+)/([0-9]{4}-[0-9]{2}-[0-9]{2})/?$',
		'index.php?post_type=cce_event_date&name=$matches[1]-$matches[2]',
		'top'
	);
}

/**
 * Rebuild the series path map and the rewrite rules when it changes.
 */
function cce_events_refresh_series_paths() {
	$paths = array();
	foreach ( cce_events_series_ids() as $series_id ) {
		$paths[ cce_events_series_key( $series_id ) ] = cce_events_series_path( $series_id );
	}
	if ( get_option( 'cce_events_series_paths' ) === $paths ) {
		return;
	}
	update_option( 'cce_events_series_paths', $paths, false );
	cce_events_register_occurrence_cpt();
	flush_rewrite_rules( false );

	// Keep occurrence slugs in step with a renamed series or page.
	foreach ( get_posts(
		array(
			'post_type'          => 'cce_event_date',
			'post_status'        => 'any',
			'posts_per_page'     => -1,
			'fields'             => 'ids',
			'ignore_custom_sort' => true,
		)
	) as $occ_id ) {
		cce_events_occurrence_autotitle( $occ_id );
	}
}

/**
 * Refresh paths after a series is saved through ACF.
 *
 * @param int|string $post_id Post ID.
 */
function cce_events_maybe_refresh_after_series_save( $post_id ) {
	if ( is_numeric( $post_id ) && 'cce_event' === get_post_type( $post_id ) ) {
		cce_events_refresh_series_paths();
	}
}
add_action( 'acf/save_post', 'cce_events_maybe_refresh_after_series_save', 30 );

/**
 * Refresh paths when an Event is saved without ACF too (block editor, REST).
 *
 * @param int $post_id Post ID.
 */
function cce_events_refresh_on_event_save( $post_id ) {
	if ( ! wp_is_post_revision( $post_id ) && ! wp_is_post_autosave( $post_id ) ) {
		cce_events_refresh_series_paths();
	}
}
add_action( 'save_post_cce_event', 'cce_events_refresh_on_event_save', 30 );

/**
 * Refresh paths when a page linked to a series changes its slug or parent.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $after   Post after the update.
 * @param WP_Post $before  Post before the update.
 */
function cce_events_maybe_refresh_after_page_save( $post_id, $after, $before ) {
	if ( 'page' !== $after->post_type ) {
		return;
	}
	if ( $after->post_name !== $before->post_name || $after->post_parent !== $before->post_parent || $after->post_status !== $before->post_status ) {
		cce_events_refresh_series_paths();
	}
}
add_action( 'post_updated', 'cce_events_maybe_refresh_after_page_save', 10, 3 );

/**
 * An Event with a linked page sends its own /event/ address to that page
 * (301), so the page keeps its rank and the duplicate disappears.
 */
function cce_events_series_redirect() {
	if ( ! is_singular( 'cce_event' ) ) {
		return;
	}
	$series_id = get_queried_object_id();
	if ( ! cce_events_is_series( $series_id ) ) {
		return;
	}
	$page_id = cce_events_series_page_id( $series_id );
	if ( $page_id ) {
		wp_safe_redirect( get_permalink( $page_id ), 301 );
		exit;
	}
}
add_action( 'template_redirect', 'cce_events_series_redirect' );

/**
 * One address per date: a date reached through the /event/ fallback after its
 * Event gained a page forwards (301) to the address under that page.
 */
function cce_events_occurrence_canonical_redirect() {
	if ( ! is_singular( 'cce_event_date' ) ) {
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
add_action( 'template_redirect', 'cce_events_occurrence_canonical_redirect' );
add_action( 'init', 'cce_events_register_occurrence_cpt' );

/**
 * /event/harvest-party/2026-10-10/
 *
 * @param string  $url  Default link.
 * @param WP_Post $post Post.
 * @return string
 */
function cce_events_occurrence_permalink( $url, $post ) {
	if ( 'cce_event_date' !== $post->post_type ) {
		return $url;
	}
	$series_id = cce_events_post_id( get_post_meta( $post->ID, 'cce_occ_series', true ) );
	$date      = cce_events_normalize_date( get_post_meta( $post->ID, 'cce_occ_date', true ) );
	if ( ! $series_id || ! $date ) {
		return $url;
	}
	return home_url( user_trailingslashit( cce_events_series_path( $series_id ) . '/' . $date ) );
}
add_filter( 'post_type_link', 'cce_events_occurrence_permalink', 10, 2 );

/**
 * After ACF saves, set the title and slug from series + date so nobody types them.
 * Title: "Harvest Party, Oct 10, 2026". Slug: "harvest-party-2026-10-10".
 *
 * @param int|string $post_id Post being saved.
 */
function cce_events_occurrence_autotitle( $post_id ) {
	if ( ! is_numeric( $post_id ) || 'cce_event_date' !== get_post_type( $post_id ) ) {
		return;
	}
	$post_id   = absint( $post_id );
	$series_id = cce_events_post_id( get_post_meta( $post_id, 'cce_occ_series', true ) );
	$date      = cce_events_normalize_date( get_post_meta( $post_id, 'cce_occ_date', true ) );
	if ( ! $series_id || ! $date ) {
		return;
	}

	$series_title = get_post_field( 'post_title', $series_id );
	$title        = sprintf( '%s, %s', $series_title, date_i18n( 'M j, Y', strtotime( $date . ' 12:00:00' ) ) );
	$slug         = cce_events_series_key( $series_id ) . '-' . $date;

	$post = get_post( $post_id );
	if ( $post->post_title === $title && $post->post_name === $slug ) {
		return;
	}

	remove_action( 'acf/save_post', 'cce_events_occurrence_autotitle', 20 );
	wp_update_post(
		array(
			'ID'         => $post_id,
			'post_title' => $title,
			'post_name'  => $slug,
		)
	);
	add_action( 'acf/save_post', 'cce_events_occurrence_autotitle', 20 );

	// Two dates for one series on the same day would collide on the URL.
	$saved = get_post_field( 'post_name', $post_id );
	if ( $saved !== $slug ) {
		set_transient( 'cce_events_slug_clash_' . get_current_user_id(), $title, 60 );
	}
}
add_action( 'acf/save_post', 'cce_events_occurrence_autotitle', 20 );

/**
 * Warn when a second occurrence of the same series lands on the same date.
 */
function cce_events_slug_clash_notice() {
	$key   = 'cce_events_slug_clash_' . get_current_user_id();
	$title = get_transient( $key );
	if ( ! $title ) {
		return;
	}
	delete_transient( $key );
	echo '<div class="notice notice-warning"><p>';
	/* translators: %s: occurrence title. */
	echo esc_html( sprintf( __( '%s already exists for this event. This copy got a different web address. Delete one so people land on the right page.', 'club-connection-events' ), $title ) );
	echo '</p></div>';
}
add_action( 'admin_notices', 'cce_events_slug_clash_notice' );

/**
 * Hide the title box on occurrences; the title writes itself.
 */
function cce_events_occurrence_hide_title() {
	$screen = get_current_screen();
	if ( $screen && 'cce_event_date' === $screen->post_type && 'post' === $screen->base ) {
		echo '<style>#titlediv{display:none;}</style>';
	}
}
add_action( 'admin_head', 'cce_events_occurrence_hide_title' );

/**
 * Everything a template needs about one occurrence, with series fallbacks applied.
 *
 * @param int $post_id Occurrence ID.
 * @return array|null
 */
function cce_events_occurrence_data( $post_id ) {
	$post_id = absint( $post_id );
	if ( 'cce_event_date' !== get_post_type( $post_id ) ) {
		return null;
	}

	$series_id = cce_events_post_id( get_post_meta( $post_id, 'cce_occ_series', true ) );
	$date      = cce_events_normalize_date( get_post_meta( $post_id, 'cce_occ_date', true ) );
	if ( ! $series_id || ! $date ) {
		return null;
	}

	$start = cce_events_normalize_time( get_post_meta( $post_id, 'cce_occ_start', true ) );
	$end   = cce_events_normalize_time( get_post_meta( $post_id, 'cce_occ_end', true ) );
	if ( ! $start ) {
		$start = cce_events_normalize_time( get_post_meta( $series_id, 'cce_series_start', true ) );
	}
	if ( ! $end ) {
		$end = cce_events_normalize_time( get_post_meta( $series_id, 'cce_series_end', true ) );
	}

	$host_id = cce_events_post_id( get_post_meta( $post_id, 'cce_occ_host', true ) );
	if ( ! $host_id ) {
		$host_id = cce_events_post_id( get_post_meta( $series_id, 'cce_series_host', true ) );
	}
	if ( ! $host_id ) {
		$host_id = cce_events_default_venue();
	}
	$host = cce_events_host_data( $host_id );

	$status = (string) get_post_meta( $post_id, 'cce_occ_status', true );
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
		$page_id  = cce_events_series_page_id( $series_id );
		$image_id = $page_id ? (int) get_post_thumbnail_id( $page_id ) : 0;
	}
	if ( ! $image_id ) {
		$image_id = (int) get_post_thumbnail_id( $series_id );
	}

	$excerpt = (string) get_post_meta( $series_id, 'cce_series_summary', true );

	return array(
		'type'          => 'occurrence',
		'id'            => $post_id,
		'series_id'     => $series_id,
		'series_title'  => get_post_field( 'post_title', $series_id ),
		'series_url'    => cce_events_series_url( $series_id ),
		'title'         => get_post_field( 'post_title', $series_id ),
		'url'           => get_permalink( $post_id ),
		'date'          => $date,
		'start'         => $start,
		'end'           => $end,
		'host'          => $host,
		'save_the_date' => null === $host,
		'venue_note'    => (string) get_post_meta( $post_id, 'cce_occ_venue_note', true ),
		'theme'         => (string) get_post_meta( $post_id, 'cce_occ_theme', true ),
		'details'       => (string) get_post_meta( $post_id, 'cce_occ_details', true ),
		'summary'       => $excerpt,
		'status'        => $status,
		'admission'     => 'paid' === get_post_meta( $post_id, 'cce_occ_admission', true ) ? 'paid' : 'free',
		'ticket_url'    => (string) get_post_meta( $post_id, 'cce_occ_ticket_url', true ),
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
function cce_events_occurrence_columns( $columns ) {
	return array(
		'cb'         => $columns['cb'],
		'title'      => __( 'Event date', 'club-connection-events' ),
		'cce_date'   => __( 'Date', 'club-connection-events' ),
		'cce_series' => __( 'Event', 'club-connection-events' ),
		'cce_host'   => __( 'Venue', 'club-connection-events' ),
		'cce_status' => __( 'Status', 'club-connection-events' ),
	);
}
add_filter( 'manage_cce_event_date_posts_columns', 'cce_events_occurrence_columns' );

/**
 * Render the occurrence columns.
 *
 * @param string $column  Column key.
 * @param int    $post_id Occurrence ID.
 */
function cce_events_occurrence_column_content( $column, $post_id ) {
	$data = cce_events_occurrence_data( $post_id );
	if ( ! $data ) {
		if ( 'cce_date' === $column ) {
			esc_html_e( 'Needs an event and a date', 'club-connection-events' );
		}
		return;
	}
	switch ( $column ) {
		case 'cce_date':
			echo esc_html( cce_events_format_date( $data['date'] ) );
			break;
		case 'cce_series':
			echo esc_html( $data['series_title'] );
			break;
		case 'cce_host':
			echo $data['host'] ? esc_html( $data['host']['name'] ) : '<em>' . esc_html__( 'Save the date', 'club-connection-events' ) . '</em>';
			break;
		case 'cce_status':
			echo esc_html( ucfirst( $data['status'] ) );
			break;
	}
}
add_action( 'manage_cce_event_date_posts_custom_column', 'cce_events_occurrence_column_content', 10, 2 );

/**
 * Make the Date column sortable.
 *
 * @param array $columns Sortable columns.
 * @return array
 */
function cce_events_occurrence_sortable( $columns ) {
	$columns['cce_date'] = 'cce_date';
	return $columns;
}
add_filter( 'manage_edit-cce_event_date_sortable_columns', 'cce_events_occurrence_sortable' );

/**
 * Default the admin list to event date, soonest first.
 *
 * @param WP_Query $query Query.
 */
function cce_events_occurrence_admin_order( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || 'cce_event_date' !== $query->get( 'post_type' ) ) {
		return;
	}
	$orderby = $query->get( 'orderby' );
	if ( ! $orderby || 'cce_date' === $orderby ) {
		$query->set( 'ignore_custom_sort', true ); // Keeps Post Types Order, if active, from reordering.
		$query->set( 'meta_key', 'cce_occ_date' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$query->set( 'orderby', 'meta_value' );
		if ( ! $query->get( 'order' ) || ! $orderby ) {
			$query->set( 'order', 'ASC' );
		}
	}
}
add_action( 'pre_get_posts', 'cce_events_occurrence_admin_order' );

/**
 * The Event Date page body. The theme renders the title; this fills the content.
 *
 * @param string $content Post content.
 * @return string
 */
function cce_events_occurrence_content( $content ) {
	if ( ! is_singular( 'cce_event_date' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	$data = cce_events_occurrence_data( get_the_ID() );
	if ( ! $data ) {
		return $content;
	}
	wp_enqueue_style( 'cce-events-listing' );
	return cce_events_render_occurrence_full( $data ) . $content;
}
add_filter( 'the_content', 'cce_events_occurrence_content' );

/**
 * Markup for a single occurrence page.
 *
 * @param array $d                Occurrence data.
 * @param bool  $show_series_link Show the "More about" button.
 * @return string
 */
function cce_events_render_occurrence_page( array $d, $show_series_link = true ) {
	$time = cce_events_format_time_range( $d['start'], $d['end'] );
	ob_start();
	?>
	<div class="cce-occ">
		<?php if ( 'scheduled' !== $d['status'] ) : ?>
			<p class="cce-occ-status cce-occ-status--<?php echo esc_attr( $d['status'] ); ?>">
				<?php echo 'cancelled' === $d['status'] ? esc_html__( 'This event is cancelled.', 'club-connection-events' ) : esc_html__( 'This event is postponed. A new date is coming.', 'club-connection-events' ); ?>
			</p>
		<?php endif; ?>

		<p class="cce-occ-when">
			<?php echo esc_html( cce_events_format_date( $d['date'] ) ); ?>
			<?php if ( $time ) : ?>
				<span class="cce-occ-sep">&middot;</span> <?php echo esc_html( $time ); ?>
			<?php endif; ?>
		</p>

		<?php if ( $d['theme'] ) : ?>
			<p class="cce-occ-theme"><?php echo esc_html( $d['theme'] ); ?></p>
		<?php endif; ?>

		<?php if ( $d['host'] ) : ?>
			<div class="cce-occ-host">
				<?php if ( $d['host']['image_id'] ) : ?>
					<div class="cce-occ-host-image"><?php echo wp_get_attachment_image( $d['host']['image_id'], 'medium', false, array( 'alt' => esc_attr( $d['host']['name'] ) ) ); ?></div>
				<?php endif; ?>
				<div class="cce-occ-host-body">
					<p class="cce-occ-host-label"><?php esc_html_e( 'Hosted at', 'club-connection-events' ); ?></p>
					<h3 class="cce-occ-host-name">
						<?php if ( $d['host']['url'] ) : ?>
							<a href="<?php echo esc_url( $d['host']['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $d['host']['name'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $d['host']['name'] ); ?>
						<?php endif; ?>
					</h3>
					<?php if ( $d['host']['people'] ) : ?>
						<p class="cce-occ-host-people">
							<?php
							/* translators: %s: host names. */
							echo esc_html( sprintf( __( 'Hosted by %s', 'club-connection-events' ), cce_events_join_names( $d['host']['people'] ) ) );
							?>
						</p>
					<?php endif; ?>
					<?php if ( $d['host']['blurb'] ) : ?>
						<p class="cce-occ-host-blurb"><?php echo esc_html( $d['host']['blurb'] ); ?></p>
					<?php endif; ?>
					<p class="cce-occ-address">
						<?php echo esc_html( trim( $d['host']['address'] . ', ' . $d['host']['city'], ', ' ) ); ?>
						<?php if ( $d['venue_note'] ) : ?>
							<br><?php echo esc_html( $d['venue_note'] ); ?>
						<?php endif; ?>
						<?php if ( $d['host']['map_url'] ) : ?>
							<br><a href="<?php echo esc_url( $d['host']['map_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Map and directions', 'club-connection-events' ); ?></a>
						<?php endif; ?>
					</p>
					<?php if ( $d['host']['access'] ) : ?>
						<p class="cce-occ-access"><strong><?php esc_html_e( 'Getting there:', 'club-connection-events' ); ?></strong> <?php echo esc_html( $d['host']['access'] ); ?></p>
					<?php endif; ?>
				</div>
			</div>
		<?php else : ?>
			<p class="cce-occ-tba"><?php esc_html_e( 'Location announced soon. Save the date and check back for the details.', 'club-connection-events' ); ?></p>
		<?php endif; ?>

		<?php if ( $d['details'] ) : ?>
			<div class="cce-occ-details"><?php echo wp_kses_post( wpautop( $d['details'] ) ); ?></div>
		<?php endif; ?>

		<p class="cce-occ-actions">
			<?php $tix = function_exists( 'cce_events_ticket_state' ) ? cce_events_ticket_state( $d ) : 'none'; ?>
			<?php if ( 'external' === $tix && 'scheduled' === $d['status'] ) : ?>
				<a class="cce-btn" href="<?php echo esc_url( $d['ticket_url'] ); ?>"><?php esc_html_e( 'Get tickets', 'club-connection-events' ); ?></a>
			<?php elseif ( 'on_sale' === $tix ) : ?>
				<a class="cce-btn" href="<?php echo esc_url( $d['url'] . '#tickets' ); ?>"><?php esc_html_e( 'Get tickets', 'club-connection-events' ); ?></a>
			<?php endif; ?>
			<?php if ( $show_series_link ) : ?>
			<a class="cce-btn cce-btn--quiet" href="<?php echo esc_url( $d['series_url'] ); ?>">
				<?php
				/* translators: %s: series name. */
				echo esc_html( sprintf( __( 'More about %s', 'club-connection-events' ), $d['series_title'] ) );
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
function cce_events_occurrence_schema() {
	if ( ! is_singular( 'cce_event_date' ) ) {
		return;
	}
	$d = cce_events_occurrence_data( get_queried_object_id() );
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
		'organizer'           => cce_events_schema_organization(),
	);

	$description = cce_events_schema_text( $d['details'] );
	if ( '' === $description && $d['theme'] ) {
		$description = $d['theme'];
	}
	if ( '' === $description ) {
		$description = cce_events_schema_text( (string) get_post_field( 'post_content', $d['series_id'] ) );
	}
	if ( '' === $description ) {
		$description = $d['host']
			/* translators: 1: event name, 2: venue, 3: city. */
			? trim( sprintf( __( '%1$s at %2$s, %3$s', 'club-connection-events' ), $d['series_title'], $d['host']['name'], $d['host']['city'] ), ', ' )
			: $d['series_title'];
	}
	$schema['description'] = html_entity_decode( $description, ENT_QUOTES, 'UTF-8' );

	// Performer: the host people when named, otherwise the site itself.
	$performers = array();
	if ( $d['host'] && ! empty( $d['host']['people'] ) ) {
		foreach ( $d['host']['people'] as $person ) {
			$performers[] = array(
				'@type' => 'Person',
				'name'  => $person,
			);
		}
	}
	$schema['performer'] = $performers ? $performers : cce_events_schema_organization();

	// Offer: free RSVP, or the general ticket price.
	$tix   = function_exists( 'cce_events_ticket_state' ) ? cce_events_ticket_state( $d ) : 'none';
	$offer = array(
		'@type'         => 'Offer',
		'url'           => 'external' === $tix && $d['ticket_url'] ? $d['ticket_url'] : $d['url'],
		'priceCurrency' => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
		'availability'  => 'sold_out' === $tix ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock',
		'validFrom'     => get_post_time( 'c', false, $d['id'] ),
	);
	if ( 'paid' === $d['admission'] && function_exists( 'cce_events_ticket_price' ) ) {
		$price = cce_events_ticket_price( $d['id'] );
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
			),
		);
		if ( function_exists( 'WC' ) && WC()->countries ) {
			$schema['location']['address']['addressRegion']  = WC()->countries->get_base_state();
			$schema['location']['address']['addressCountry'] = WC()->countries->get_base_country();
		}
	}
	if ( $d['image_id'] ) {
		$img = wp_get_attachment_image_url( $d['image_id'], 'large' );
		if ( $img ) {
			$schema['image'] = $img;
		}
	}

	echo '<script type="application/ld+json">' . wp_json_encode( apply_filters( 'cce_events_occurrence_schema', $schema, $d ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
}
add_action( 'wp_head', 'cce_events_occurrence_schema' );
