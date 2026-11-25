<?php
/**
 * Venue pages: one public page per host at /venues/{slug}/.
 *
 * Everything fills in from the Host record (photo, blurb, people, address,
 * links, access notes) and from the Event Dates that use it: upcoming dates
 * here link to their RSVP pages, past dates list themselves below.
 *
 * @package TLC_Events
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
function tlc_events_venue_template( $template ) {
	if ( is_singular( 'tlc_host' ) ) {
		$file = TLC_EVENTS_PATH . 'templates/single-tlc_host.php';
		if ( file_exists( $file ) ) {
			return $file;
		}
	}
	return $template;
}
add_filter( 'template_include', 'tlc_events_venue_template', 99 );

/**
 * Full-width layout and the stylesheet on venue pages.
 *
 * @param array $classes Body classes.
 * @return array
 */
function tlc_events_venue_body_class( $classes ) {
	if ( is_singular( 'tlc_host' ) ) {
		$classes   = array_diff( $classes, array( 'et_right_sidebar', 'et_left_sidebar' ) );
		$classes[] = 'et_full_width_page';
		$classes[] = 'et_no_sidebar';
	}
	return $classes;
}
add_filter( 'body_class', 'tlc_events_venue_body_class', 20 );

/**
 * Event Dates at a venue.
 *
 * @param int  $host_id Host ID.
 * @param bool $past    True for past dates, newest first; false for upcoming, soonest first.
 * @return array[]
 */
function tlc_events_venue_dates( $host_id, $past = false ) {
	$ids = get_posts(
		array(
			'post_type'          => 'tlc_occurrence',
			'post_status'        => 'publish',
			'posts_per_page'     => $past ? 12 : -1,
			'fields'             => 'ids',
			'ignore_custom_sort' => true,
			'meta_key'           => 'tlc_occ_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'orderby'            => 'meta_value',
			'order'              => $past ? 'DESC' : 'ASC',
			'meta_query'         => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => 'tlc_occ_host',
					'value' => (string) absint( $host_id ),
				),
				array(
					'key'     => 'tlc_occ_date',
					'value'   => current_time( 'Ymd' ),
					'compare' => $past ? '<' : '>=',
				),
			),
		)
	);
	$out = array();
	foreach ( $ids as $id ) {
		$d = tlc_events_occurrence_data( $id );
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
function tlc_events_render_venue_page( $host_id ) {
	$host = tlc_events_host_data( $host_id );
	if ( ! $host ) {
		return '';
	}
	wp_enqueue_style( 'tlc-events-listing' );

	$upcoming = tlc_events_venue_dates( $host_id, false );
	$past     = tlc_events_venue_dates( $host_id, true );
	$insta    = $host['instagram'] ? 'https://www.instagram.com/' . rawurlencode( $host['instagram'] ) . '/' : '';
	$kicker   = $host['city'] ? sprintf( /* translators: %s: city. */ __( 'TLC host · %s', 'tlc-events' ), $host['city'] ) : __( 'TLC host', 'tlc-events' );

	ob_start();
	?>
	<div class="tlc-venue">
		<p class="tlc-venue-crumbs"><a href="<?php echo esc_url( home_url( '/events/' ) ); ?>"><?php esc_html_e( 'Events', 'tlc-events' ); ?></a> / <?php echo esc_html( $host['name'] ); ?></p>

		<section class="tlc-venue-hero<?php echo $host['image_id'] ? '' : ' tlc-venue-hero--text'; ?>">
			<?php if ( $host['image_id'] ) : ?>
				<div class="tlc-venue-media"><?php echo wp_get_attachment_image( $host['image_id'], 'large', false, array( 'alt' => esc_attr( $host['name'] ) ) ); ?></div>
			<?php endif; ?>
			<div class="tlc-venue-intro">
				<p class="tlc-venue-kicker"><?php echo esc_html( $kicker ); ?></p>
				<h1 class="tlc-venue-title"><?php echo esc_html( $host['name'] ); ?></h1>
				<?php if ( $host['people'] ) : ?>
					<p class="tlc-venue-people">
						<?php
						/* translators: %s: host names. */
						echo esc_html( sprintf( __( 'Hosted by %s', 'tlc-events' ), tlc_events_join_names( $host['people'] ) ) );
						?>
					</p>
				<?php endif; ?>
				<?php if ( $host['blurb'] ) : ?>
					<div class="tlc-venue-blurb"><?php echo wp_kses_post( wpautop( $host['blurb'] ) ); ?></div>
				<?php endif; ?>
				<?php if ( $host['url'] || $insta || $host['map_url'] ) : ?>
					<p class="tlc-venue-links">
						<?php if ( $host['url'] ) : ?>
							<a href="<?php echo esc_url( $host['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Website', 'tlc-events' ); ?></a>
						<?php endif; ?>
						<?php if ( $insta ) : ?>
							<a href="<?php echo esc_url( $insta ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Instagram', 'tlc-events' ); ?></a>
						<?php endif; ?>
						<?php if ( $host['map_url'] ) : ?>
							<a href="<?php echo esc_url( $host['map_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Map and directions', 'tlc-events' ); ?></a>
						<?php endif; ?>
					</p>
				<?php endif; ?>
			</div>
		</section>

		<section class="tlc-venue-body">
			<div class="tlc-venue-main">
				<h2 class="tlc-venue-h2"><?php esc_html_e( 'Gather here with TLC', 'tlc-events' ); ?></h2>
				<?php if ( $upcoming ) : ?>
					<ul class="tlc-hub-rows tlc-venue-rows">
						<?php foreach ( $upcoming as $d ) : ?>
							<?php
							$ts   = strtotime( $d['date'] . ' 12:00:00' );
							$time = tlc_events_hub_time( $d['start'] );
							?>
							<li>
								<a class="tlc-hub-row" href="<?php echo esc_url( $d['url'] ); ?>">
									<span class="tlc-hub-row-date" aria-hidden="true">
										<span><?php echo esc_html( date_i18n( 'M', $ts ) ); ?></span>
										<span class="tlc-hub-row-day"><?php echo esc_html( date_i18n( 'j', $ts ) ); ?></span>
									</span>
									<span class="tlc-hub-row-text">
										<span class="tlc-hub-row-when"><?php echo esc_html( date_i18n( 'l, F j', $ts ) . ( $time ? ' · ' . $time : '' ) ); ?></span>
										<span class="tlc-hub-row-title">
											<?php echo esc_html( $d['series_title'] ); ?>
											<?php if ( $d['theme'] ) : ?>
												<span class="tlc-hub-row-theme">· <?php echo esc_html( $d['theme'] ); ?></span>
											<?php endif; ?>
										</span>
									</span>
									<?php if ( 'scheduled' !== $d['status'] ) : ?>
										<span class="tlc-hub-tag tlc-hub-tag--status"><?php echo 'cancelled' === $d['status'] ? esc_html__( 'Cancelled', 'tlc-events' ) : esc_html__( 'Postponed', 'tlc-events' ); ?></span>
									<?php else : ?>
										<span class="tlc-venue-rsvp"><?php esc_html_e( 'RSVP', 'tlc-events' ); ?> &rarr;</span>
									<?php endif; ?>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p class="tlc-venue-empty"><?php esc_html_e( 'No TLC dates on the calendar here right now.', 'tlc-events' ); ?> <a href="<?php echo esc_url( home_url( '/events/' ) ); ?>"><?php esc_html_e( 'See all upcoming events', 'tlc-events' ); ?></a></p>
				<?php endif; ?>

				<?php if ( $past ) : ?>
					<h3 class="tlc-venue-h3"><?php esc_html_e( 'Past gatherings here', 'tlc-events' ); ?></h3>
					<ul class="tlc-venue-past">
						<?php foreach ( $past as $d ) : ?>
							<li><span><?php echo esc_html( $d['series_title'] . ( $d['theme'] ? ' · ' . $d['theme'] : '' ) ); ?></span> <span class="tlc-venue-past-date"><?php echo esc_html( date_i18n( 'F j, Y', strtotime( $d['date'] . ' 12:00:00' ) ) ); ?></span></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>

			<?php if ( $host['address'] || $host['city'] || $host['access'] || $host['people'] ) : ?>
				<aside class="tlc-venue-aside">
					<?php if ( $host['address'] || $host['city'] ) : ?>
						<div>
							<p class="tlc-ed-label"><?php esc_html_e( 'Address', 'tlc-events' ); ?></p>
							<p><?php echo esc_html( $host['address'] ); ?><?php echo $host['address'] && $host['city'] ? '<br>' : ''; ?><?php echo esc_html( $host['city'] ); ?></p>
							<?php if ( $host['map_url'] ) : ?>
								<p><a href="<?php echo esc_url( $host['map_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Map and directions', 'tlc-events' ); ?></a></p>
							<?php endif; ?>
						</div>
					<?php endif; ?>
					<?php if ( $host['access'] ) : ?>
						<div>
							<p class="tlc-ed-label"><?php esc_html_e( 'Getting there', 'tlc-events' ); ?></p>
							<p><?php echo esc_html( $host['access'] ); ?></p>
						</div>
					<?php endif; ?>
					<?php if ( $host['people'] ) : ?>
						<div>
							<p class="tlc-ed-label"><?php esc_html_e( 'Hosts', 'tlc-events' ); ?></p>
							<p><?php echo implode( '<br>', array_map( 'esc_html', $host['people'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by array_map. ?></p>
						</div>
					<?php endif; ?>
				</aside>
			<?php endif; ?>
		</section>

		<section class="tlc-venue-cta">
			<div>
				<h2><?php esc_html_e( 'Could your space host one?', 'tlc-events' ); ?></h2>
				<p><?php esc_html_e( 'A café or shop suits a Friday-morning Coffee & Convo. A tasting room, gallery, or storefront suits an evening Sip & Mingle.', 'tlc-events' ); ?></p>
			</div>
			<a class="tlc-venue-cta-btn" href="<?php echo esc_url( home_url( '/events/#host' ) ); ?>"><?php esc_html_e( 'Tell us about your space', 'tlc-events' ); ?></a>
		</section>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Place schema on each venue page, with the dates held there.
 */
function tlc_events_venue_schema() {
	if ( ! is_singular( 'tlc_host' ) ) {
		return;
	}
	$host_id = get_queried_object_id();
	$h       = tlc_events_host_data( $host_id );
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
	$blurb = tlc_events_schema_text( $h['blurb'] );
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
	foreach ( tlc_events_venue_dates( $host_id ) as $d ) {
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

	echo '<script type="application/ld+json">' . wp_json_encode( apply_filters( 'tlc_events_venue_schema', $schema, $host_id ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n";
}
add_action( 'wp_head', 'tlc_events_venue_schema' );
