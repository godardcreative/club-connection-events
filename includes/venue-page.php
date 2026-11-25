<?php
/**
 * Venue pages: one public page per venue at /venues/{slug}/.
 *
 * Everything fills in from the Host record (photo, blurb, people, address,
 * links, access notes) and from the Event Dates that use it: upcoming dates
 * here link to their RSVP pages, past dates list themselves below.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Use the plugin's venue template for single hosts.
 *
 * @param string $template Template path.
 * @return string
 */
function cce_events_venue_template( $template ) {
	if ( is_singular( 'cce_host' ) && ! cce_events_is_block_theme() ) {
		$file = CCE_EVENTS_PATH . 'templates/single-cce_host.php';
		if ( file_exists( $file ) ) {
			return $file;
		}
	}
	return $template;
}
add_filter( 'template_include', 'cce_events_venue_template', 99 );

/**
 * Is the active theme a block theme? Those have no header.php for the venue
 * template to call, so the venue markup goes into the post content instead.
 *
 * @return bool
 */
function cce_events_is_block_theme() {
	return function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
}

/**
 * Block themes: render the venue page as the post content.
 *
 * @param string $content Content.
 * @return string
 */
function cce_events_venue_content( $content ) {
	if ( ! cce_events_is_block_theme() || ! is_singular( 'cce_host' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	return cce_events_render_venue_page( get_the_ID() );
}
add_filter( 'the_content', 'cce_events_venue_content' );

/**
 * Full-width layout and the stylesheet on venue pages.
 *
 * @param array $classes Body classes.
 * @return array
 */
function cce_events_venue_body_class( $classes ) {
	if ( is_singular( 'cce_host' ) ) {
		$classes   = array_diff( $classes, array( 'et_right_sidebar', 'et_left_sidebar' ) );
		$classes[] = 'et_full_width_page';
		$classes[] = 'et_no_sidebar';
	}
	return $classes;
}
add_filter( 'body_class', 'cce_events_venue_body_class', 20 );

/**
 * Event Dates at a venue.
 *
 * @param int  $host_id Host ID.
 * @param bool $past    True for past dates, newest first; false for upcoming, soonest first.
 * @return array[]
 */
function cce_events_venue_dates( $host_id, $past = false ) {
	$ids = get_posts(
		array(
			'post_type'          => 'cce_event_date',
			'post_status'        => 'publish',
			'posts_per_page'     => $past ? 12 : -1,
			'fields'             => 'ids',
			'ignore_custom_sort' => true,
			'meta_key'           => 'cce_occ_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'orderby'            => 'meta_value',
			'order'              => $past ? 'DESC' : 'ASC',
			'meta_query'         => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => 'cce_occ_host',
					'value' => (string) absint( $host_id ),
				),
				array(
					'key'     => 'cce_occ_date',
					'value'   => current_time( 'Ymd' ),
					'compare' => $past ? '<' : '>=',
				),
			),
		)
	);
	$out = array();
	foreach ( $ids as $id ) {
		$d = cce_events_occurrence_data( $id );
		if ( $d ) {
			$out[] = $d;
		}
	}
	return $out;
}

/**
 * Venue page markup.
 *
 * @param int $host_id Host ID.
 * @return string
 */
function cce_events_render_venue_page( $host_id ) {
	$host = cce_events_host_data( $host_id );
	if ( ! $host ) {
		return '';
	}
	wp_enqueue_style( 'cce-events-listing' );

	$upcoming = cce_events_venue_dates( $host_id, false );
	$past     = cce_events_venue_dates( $host_id, true );
	$insta    = $host['instagram'] ? 'https://www.instagram.com/' . rawurlencode( $host['instagram'] ) . '/' : '';
	$kicker   = $host['city'] ? sprintf( /* translators: %s: city. */ __( 'Venue · %s', 'club-connection-events' ), $host['city'] ) : __( 'Venue', 'club-connection-events' );

	ob_start();
	?>
	<div class="cce-venue">
		<p class="cce-venue-crumbs"><a href="<?php echo esc_url( cce_events_listing_url() ); ?>"><?php esc_html_e( 'Events', 'club-connection-events' ); ?></a> / <?php echo esc_html( $host['name'] ); ?></p>

		<section class="cce-venue-hero<?php echo $host['image_id'] ? '' : ' cce-venue-hero--text'; ?>">
			<?php if ( $host['image_id'] ) : ?>
				<div class="cce-venue-media"><?php echo wp_get_attachment_image( $host['image_id'], 'large', false, array( 'alt' => esc_attr( $host['name'] ) ) ); ?></div>
			<?php endif; ?>
			<div class="cce-venue-intro">
				<p class="cce-venue-kicker"><?php echo esc_html( $kicker ); ?></p>
				<h1 class="cce-venue-title"><?php echo esc_html( $host['name'] ); ?></h1>
				<?php if ( $host['people'] ) : ?>
					<p class="cce-venue-people">
						<?php
						/* translators: %s: host names. */
						echo esc_html( sprintf( __( 'Hosted by %s', 'club-connection-events' ), cce_events_join_names( $host['people'] ) ) );
						?>
					</p>
				<?php endif; ?>
				<?php if ( $host['blurb'] ) : ?>
					<div class="cce-venue-blurb"><?php echo wp_kses_post( wpautop( $host['blurb'] ) ); ?></div>
				<?php endif; ?>
				<?php if ( $host['url'] || $insta || $host['map_url'] ) : ?>
					<p class="cce-venue-links">
						<?php if ( $host['url'] ) : ?>
							<a href="<?php echo esc_url( $host['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Website', 'club-connection-events' ); ?></a>
						<?php endif; ?>
						<?php if ( $insta ) : ?>
							<a href="<?php echo esc_url( $insta ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Instagram', 'club-connection-events' ); ?></a>
						<?php endif; ?>
						<?php if ( $host['map_url'] ) : ?>
							<a href="<?php echo esc_url( $host['map_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Map and directions', 'club-connection-events' ); ?></a>
						<?php endif; ?>
					</p>
				<?php endif; ?>
			</div>
		</section>

		<section class="cce-venue-body">
			<div class="cce-venue-main">
				<h2 class="cce-venue-h2"><?php esc_html_e( 'Coming up here', 'club-connection-events' ); ?></h2>
				<?php if ( $upcoming ) : ?>
					<ul class="cce-hub-rows cce-venue-rows">
						<?php foreach ( $upcoming as $d ) : ?>
							<?php
							$ts   = strtotime( $d['date'] . ' 12:00:00' );
							$time = cce_events_hub_time( $d['start'] );
							?>
							<li>
								<a class="cce-hub-row" href="<?php echo esc_url( $d['url'] ); ?>">
									<span class="cce-hub-row-date" aria-hidden="true">
										<span><?php echo esc_html( date_i18n( 'M', $ts ) ); ?></span>
										<span class="cce-hub-row-day"><?php echo esc_html( date_i18n( 'j', $ts ) ); ?></span>
									</span>
									<span class="cce-hub-row-text">
										<span class="cce-hub-row-when"><?php echo esc_html( date_i18n( 'l, F j', $ts ) . ( $time ? ' · ' . $time : '' ) ); ?></span>
										<span class="cce-hub-row-title">
											<?php echo esc_html( $d['series_title'] ); ?>
											<?php if ( $d['theme'] ) : ?>
												<span class="cce-hub-row-theme">· <?php echo esc_html( $d['theme'] ); ?></span>
											<?php endif; ?>
										</span>
									</span>
									<?php if ( 'scheduled' !== $d['status'] ) : ?>
										<span class="cce-hub-tag cce-hub-tag--status"><?php echo 'cancelled' === $d['status'] ? esc_html__( 'Cancelled', 'club-connection-events' ) : esc_html__( 'Postponed', 'club-connection-events' ); ?></span>
									<?php else : ?>
										<span class="cce-venue-rsvp"><?php echo 'paid' === $d['admission'] ? esc_html__( 'Tickets', 'club-connection-events' ) : esc_html__( 'Details', 'club-connection-events' ); ?> &rarr;</span>
									<?php endif; ?>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p class="cce-venue-empty"><?php esc_html_e( 'No dates on the calendar here right now.', 'club-connection-events' ); ?> <a href="<?php echo esc_url( cce_events_listing_url() ); ?>"><?php esc_html_e( 'See all upcoming events', 'club-connection-events' ); ?></a></p>
				<?php endif; ?>

				<?php if ( $past ) : ?>
					<h3 class="cce-venue-h3"><?php esc_html_e( 'Past events here', 'club-connection-events' ); ?></h3>
					<ul class="cce-venue-past">
						<?php foreach ( $past as $d ) : ?>
							<li><span><?php echo esc_html( $d['series_title'] . ( $d['theme'] ? ' · ' . $d['theme'] : '' ) ); ?></span> <span class="cce-venue-past-date"><?php echo esc_html( date_i18n( 'F j, Y', strtotime( $d['date'] . ' 12:00:00' ) ) ); ?></span></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>

			<?php if ( $host['address'] || $host['city'] || $host['access'] || $host['people'] ) : ?>
				<aside class="cce-venue-aside">
					<?php if ( $host['address'] || $host['city'] ) : ?>
						<div>
							<p class="cce-ed-label"><?php esc_html_e( 'Address', 'club-connection-events' ); ?></p>
							<p><?php echo esc_html( $host['address'] ); ?><?php echo $host['address'] && $host['city'] ? '<br>' : ''; ?><?php echo esc_html( $host['city'] ); ?></p>
							<?php if ( $host['map_url'] ) : ?>
								<p><a href="<?php echo esc_url( $host['map_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Map and directions', 'club-connection-events' ); ?></a></p>
							<?php endif; ?>
						</div>
					<?php endif; ?>
					<?php if ( $host['access'] ) : ?>
						<div>
							<p class="cce-ed-label"><?php esc_html_e( 'Getting there', 'club-connection-events' ); ?></p>
							<p><?php echo esc_html( $host['access'] ); ?></p>
						</div>
					<?php endif; ?>
					<?php if ( $host['people'] ) : ?>
						<div>
							<p class="cce-ed-label"><?php esc_html_e( 'Hosts', 'club-connection-events' ); ?></p>
							<p><?php echo implode( '<br>', array_map( 'esc_html', $host['people'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by array_map. ?></p>
						</div>
					<?php endif; ?>
				</aside>
			<?php endif; ?>
		</section>

	</div>
	<?php
	return ob_get_clean();
}

/**
 * Place schema on each venue page, with the dates held there.
 */
function cce_events_venue_schema() {
	if ( ! is_singular( 'cce_host' ) ) {
		return;
	}
	$host_id = get_queried_object_id();
	$h       = cce_events_host_data( $host_id );
	if ( ! $h ) {
		return;
	}

	$schema = array(
		'@context' => 'https://schema.org',
		'@type'    => 'Place',
		'name'     => html_entity_decode( $h['name'], ENT_QUOTES, 'UTF-8' ),
		'url'      => get_permalink( $host_id ),
	);
	if ( $h['address'] || $h['city'] ) {
		$schema['address'] = array(
			'@type'           => 'PostalAddress',
			'streetAddress'   => $h['address'],
			'addressLocality' => $h['city'],
			'addressRegion'   => 'CA',
			'addressCountry'  => 'US',
		);
	}
	$blurb = cce_events_schema_text( $h['blurb'] );
	if ( '' !== $blurb ) {
		$schema['description'] = $blurb;
	}
	if ( $h['map_url'] ) {
		$schema['hasMap'] = $h['map_url'];
	}
	$same = array();
	if ( $h['url'] ) {
		$same[] = $h['url'];
	}
	if ( $h['instagram'] ) {
		$same[] = 'https://www.instagram.com/' . rawurlencode( $h['instagram'] ) . '/';
	}
	if ( $same ) {
		$schema['sameAs'] = $same;
	}
	if ( $h['image_id'] ) {
		$img = wp_get_attachment_image_url( $h['image_id'], 'large' );
		if ( $img ) {
			$schema['image'] = $img;
		}
	}

	$events = array();
	foreach ( cce_events_venue_dates( $host_id ) as $d ) {
		if ( empty( $d['url'] ) || empty( $d['date'] ) ) {
			continue;
		}
		$start    = new DateTime( $d['date'] . ' ' . ( ! empty( $d['start'] ) ? $d['start'] : '00:00' ), wp_timezone() );
		$events[] = array(
			'@type'     => 'Event',
			'name'      => html_entity_decode( ! empty( $d['theme'] ) ? $d['series_title'] . ': ' . $d['theme'] : $d['series_title'], ENT_QUOTES, 'UTF-8' ),
			'url'       => $d['url'],
			'startDate' => ! empty( $d['start'] ) ? $start->format( 'c' ) : $d['date'],
		);
	}
	if ( $events ) {
		$schema['event'] = $events;
	}

	echo '<script type="application/ld+json">' . wp_json_encode( apply_filters( 'cce_events_venue_schema', $schema, $host_id ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
}
add_action( 'wp_head', 'cce_events_venue_schema' );
