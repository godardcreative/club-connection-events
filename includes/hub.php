<?php
/**
 * The events hub: one page for every upcoming event.
 *
 *   [cce_events_next count="4"]     "Next up": dates with a confirmed host, as
 *                                   clickable blocks that open the date page.
 *   [cce_events_coming months="3"]  "Coming up": everything else (save-the-dates),
 *                                   grouped by month, with event filters and a
 *                                   "show more" button.
 *
 * The two never repeat an item: anything in Next up is left out of Coming up.
 * When a venue is attached to a save-the-date, it moves up on its own.
 * [cce_events_subscribe] supplies the calendar buttons.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the hub script (filters and "show more"). Without it, every
 * date shows, so the page still works.
 */
function cce_events_register_hub_assets() {
	wp_register_script( 'cce-events-hub', CCE_EVENTS_URL . 'assets/js/hub.js', array(), CCE_EVENTS_VERSION, true );
}
add_action( 'wp_enqueue_scripts', 'cce_events_register_hub_assets' );

/**
 * Is this item confirmed: scheduled, with a venue.
 *
 * @param array $d Item data.
 * @return bool
 */
function cce_events_hub_is_confirmed( array $d ) {
	if ( 'scheduled' !== $d['status'] ) {
		return false;
	}
	return ! empty( $d['host'] );
}

/**
 * Split upcoming items into Next up and Coming up. Cached per request so
 * both shortcodes agree.
 *
 * @param int    $count   How many confirmed items go in Next up.
 * @param string $include 'events' (default) or 'all'. Kept for shortcode compatibility.
 * @return array{next: array[], coming: array[]}
 */
function cce_events_hub_split( $count = 4, $include = 'events' ) {
	static $cache = array();
	$count        = max( 1, absint( $count ) );
	$include      = 'all' === $include ? 'all' : 'events';
	$key          = $count . '|' . $include;
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$next   = array();
	$coming = array();
	foreach ( cce_events_upcoming() as $d ) {
		if ( 'events' === $include && ! empty( $d['community'] ) ) {
			continue;
		}
		if ( count( $next ) < $count && cce_events_hub_is_confirmed( $d ) ) {
			$next[] = $d;
		} else {
			$coming[] = $d;
		}
	}
	$cache[ $key ] = array(
		'next'   => $next,
		'coming' => $coming,
	);
	return $cache[ $key ];
}

/**
 * The short start time: "5:30 PM", or '' when none is set.
 *
 * @param string $start H:i.
 * @return string
 */
function cce_events_hub_time( $start ) {
	return $start ? date_i18n( 'g:i A', strtotime( '2000-01-01 ' . $start ) ) : '';
}

/**
 * Filter key for an item: the series slug, or "community".
 *
 * @param array $d Item data.
 * @return array{key: string, label: string}
 */
function cce_events_hub_group( array $d ) {
	if ( $d['series_id'] ) {
		return array(
			'key'   => (string) get_post_field( 'post_name', $d['series_id'] ),
			'label' => $d['series_title'],
		);
	}
	return array(
		'key'   => 'community',
		'label' => __( 'Community', 'club-connection-events' ),
	);
}

/**
 * [cce_events_next count="4"]
 *
 * @param array $atts Attributes.
 * @return string
 */
function cce_events_next_shortcode( $atts = array() ) {
	$atts  = shortcode_atts(
		array(
			'count'   => 4,
			'include' => 'events',
			'empty'   => __( 'Details for our next events are on the way. The dates below are ready to save.', 'club-connection-events' ),
		),
		$atts,
		'cce_events_next'
	);
	$split = cce_events_hub_split( $atts['count'], $atts['include'] );

	wp_enqueue_style( 'cce-events-listing' );
	if ( ! $split['next'] ) {
		// empty="" prints nothing, so a page pairing this with [cce_events_coming] shows one message, not two.
		return '' === $atts['empty'] ? '' : '<p class="cce-hub-empty">' . esc_html( $atts['empty'] ) . '</p>';
	}

	ob_start();
	?>
	<div class="cce-hub-next">
		<?php foreach ( $split['next'] as $d ) : ?>
			<?php
			$ts       = strtotime( $d['date'] . ' 12:00:00' );
			$time     = cce_events_hub_time( $d['start'] );
			$eyebrow  = $d['series_title'] ? $d['series_title'] : __( 'Event', 'club-connection-events' );
			$name     = $d['host'] ? $d['host']['name'] : ( $d['series_id'] ? '' : $d['title'] );
			$where    = $d['host'] ? $d['host']['city'] : '';
			$people   = $d['host'] && $d['host']['people'] ? cce_events_join_names( $d['host']['people'] ) : '';
			$external = ! empty( $d['external'] );
			?>
			<a class="cce-hub-block" href="<?php echo esc_url( $d['url'] ); ?>"<?php echo $external ? ' target="_blank" rel="noopener"' : ''; ?>>
				<?php if ( $d['image_id'] ) : ?>
					<span class="cce-hub-block-media"><?php echo wp_get_attachment_image( $d['image_id'], 'medium_large', false, array( 'alt' => '' ) ); ?></span>
				<?php endif; ?>
				<span class="cce-hub-block-body">
					<span class="cce-hub-block-date">
						<span class="cce-hub-block-month"><?php echo esc_html( date_i18n( 'M', $ts ) ); ?></span>
						<span class="cce-hub-block-day"><?php echo esc_html( date_i18n( 'j', $ts ) ); ?></span>
						<span class="cce-hub-block-when"><?php echo esc_html( date_i18n( 'D', $ts ) . ( $time ? ' · ' . $time : '' ) ); ?></span>
					</span>
					<span class="cce-hub-block-text">
						<span class="cce-hub-block-eyebrow"><?php echo esc_html( $eyebrow ); ?></span>
						<?php if ( $name ) : ?>
							<span class="cce-hub-block-name"><?php echo esc_html( $name ); ?></span>
						<?php endif; ?>
						<?php if ( $d['theme'] ) : ?>
							<span class="cce-hub-block-theme"><?php echo esc_html( $d['theme'] ); ?></span>
						<?php endif; ?>
						<?php if ( $where || $people ) : ?>
							<span class="cce-hub-block-meta">
								<?php
								/* translators: %s: host names. */
								echo esc_html( trim( $where . ( $where && $people ? ' · ' : '' ) . ( $people ? sprintf( __( 'Hosted by %s', 'club-connection-events' ), $people ) : '' ) ) );
								?>
							</span>
						<?php endif; ?>
						<span class="cce-hub-block-cta"><?php
							if ( $d['series_id'] && 'paid' === $d['admission'] ) {
								esc_html_e( 'Tickets and details', 'club-connection-events' );
							} elseif ( $d['series_id'] && cce_events_rsvp_enabled( $d ) ) {
								esc_html_e( 'RSVP and details', 'club-connection-events' );
							} else {
								esc_html_e( 'Details', 'club-connection-events' );
							}
							?> &rarr;</span>
					</span>
				</span>
			</a>
		<?php endforeach; ?>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'cce_events_next', 'cce_events_next_shortcode' );

/**
 * [cce_events_coming months="3" count="4"]
 *
 * @param array $atts Attributes. count must match [cce_events_next] on the same page.
 * @return string
 */
function cce_events_coming_shortcode( $atts = array() ) {
	$atts   = shortcode_atts(
		array(
			'count'   => 4,
			'months'  => 3,
			'include' => 'events',
		),
		$atts,
		'cce_events_coming'
	);
	$items  = cce_events_hub_split( $atts['count'], $atts['include'] )['coming'];
	$months = absint( $atts['months'] );

	wp_enqueue_style( 'cce-events-listing' );
	if ( ! $items ) {
		return '<p class="cce-hub-empty">' . esc_html__( 'New dates are on the way. Check back soon.', 'club-connection-events' ) . '</p>';
	}
	wp_enqueue_script( 'cce-events-hub' );

	// Group by month; collect filters in the order they first appear.
	$groups  = array();
	$filters = array();
	foreach ( $items as $d ) {
		$groups[ substr( $d['date'], 0, 7 ) ][] = $d;
		$g                                      = cce_events_hub_group( $d );
		$filters[ $g['key'] ]                   = $g['label'];
	}
	if ( isset( $filters['community'] ) ) { // Community last.
		$label = $filters['community'];
		unset( $filters['community'] );
		$filters['community'] = $label;
	}
	$this_year = current_time( 'Y' );

	ob_start();
	?>
	<div class="cce-hub-coming" data-cce-hub data-months="<?php echo esc_attr( $months ); ?>">
		<?php if ( count( $filters ) > 1 ) : ?>
			<div class="cce-hub-filters" role="group" aria-label="<?php esc_attr_e( 'Show dates for', 'club-connection-events' ); ?>">
				<button type="button" class="cce-hub-filter" data-filter="" aria-pressed="true"><?php esc_html_e( 'All', 'club-connection-events' ); ?></button>
				<?php foreach ( $filters as $key => $label ) : ?>
					<button type="button" class="cce-hub-filter" data-filter="<?php echo esc_attr( $key ); ?>" aria-pressed="false"><?php echo esc_html( $label ); ?></button>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php foreach ( $groups as $ym => $rows ) : ?>
			<?php
			$mts   = strtotime( $ym . '-01 12:00:00' );
			$label = date_i18n( substr( $ym, 0, 4 ) === $this_year ? 'F' : 'F Y', $mts );
			?>
			<section class="cce-hub-month" data-month>
				<h3 class="cce-hub-month-label"><?php echo esc_html( $label ); ?></h3>
				<ul class="cce-hub-rows">
					<?php foreach ( $rows as $d ) : ?>
						<?php
						$ts       = strtotime( $d['date'] . ' 12:00:00' );
						$g        = cce_events_hub_group( $d );
						$time     = cce_events_hub_time( $d['start'] );
						$std      = ! empty( $d['save_the_date'] ) && 'scheduled' === $d['status'];
						$is_comm  = 'community' === $g['key'];
						$external = ! empty( $d['external'] );
						if ( $d['host'] ) {
							$where = $d['host']['name'] . ( $d['host']['city'] ? ', ' . $d['host']['city'] : '' );
						} elseif ( $std ) {
							$where = __( 'Location announced soon', 'club-connection-events' );
						} else {
							$where = '';
						}
						?>
						<li data-group="<?php echo esc_attr( $g['key'] ); ?>">
							<a class="cce-hub-row<?php echo $is_comm ? ' cce-hub-row--community' : ''; ?>" href="<?php echo esc_url( $d['url'] ); ?>"<?php echo $external ? ' target="_blank" rel="noopener"' : ''; ?>>
								<span class="cce-hub-row-date" aria-hidden="true">
									<span><?php echo esc_html( date_i18n( 'M', $ts ) ); ?></span>
									<span class="cce-hub-row-day"><?php echo esc_html( date_i18n( 'j', $ts ) ); ?></span>
								</span>
								<span class="cce-hub-row-text">
									<span class="cce-hub-row-when"><?php echo esc_html( date_i18n( 'l, F j', $ts ) . ( $time ? ' · ' . $time : '' ) ); ?></span>
									<span class="cce-hub-row-title">
										<?php echo esc_html( $d['series_title'] ? $d['series_title'] : $d['title'] ); ?>
										<?php if ( $d['theme'] ) : ?>
											<span class="cce-hub-row-theme">· <?php echo esc_html( $d['theme'] ); ?></span>
										<?php endif; ?>
									</span>
									<?php if ( $where ) : ?>
										<span class="cce-hub-row-where<?php echo $std ? ' cce-hub-row-where--tba' : ''; ?>"><?php echo esc_html( $where ); ?></span>
									<?php endif; ?>
								</span>
								<?php if ( 'scheduled' !== $d['status'] ) : ?>
									<span class="cce-hub-tag cce-hub-tag--status"><?php echo 'cancelled' === $d['status'] ? esc_html__( 'Cancelled', 'club-connection-events' ) : esc_html__( 'Postponed', 'club-connection-events' ); ?></span>
								<?php elseif ( $std ) : ?>
									<span class="cce-hub-tag"><?php esc_html_e( 'Save the date', 'club-connection-events' ); ?></span>
								<?php elseif ( $is_comm ) : ?>
									<span class="cce-hub-tag cce-hub-tag--quiet"><?php esc_html_e( 'Community', 'club-connection-events' ); ?></span>
								<?php endif; ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endforeach; ?>

		<p class="cce-hub-more-wrap" hidden><button type="button" class="cce-btn cce-btn--quiet cce-hub-more"><?php esc_html_e( 'Show more dates', 'club-connection-events' ); ?></button></p>
		<p class="cce-hub-none" hidden><?php esc_html_e( 'No dates for this one yet. Check back soon.', 'club-connection-events' ); ?></p>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'cce_events_coming', 'cce_events_coming_shortcode' );
