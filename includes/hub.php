<?php
/**
 * The events hub: one page for every upcoming gathering.
 *
 *   [tlc_events_next count="4"]     "Next up": dates with a confirmed host, as
 *                                   clickable blocks that open the date page.
 *   [tlc_events_coming months="3"]  "Coming up": everything else (save-the-dates),
 *                                   grouped by month, with series filters and a
 *                                   "show more" button.
 *
 * Both leave out member-submitted community events, which live on the
 * Community Calendar. include="all" brings them back.
 *
 * The two never repeat an item: anything in Next up is left out of Coming up.
 * When a host is attached to a save-the-date, it moves up on its own.
 * [tlc_events_subscribe] supplies the calendar buttons.
 *
 * @package TLC_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the hub script (filters and "show more"). Without it, every
 * date shows, so the page still works.
 */
function tlc_events_register_hub_assets() {
	wp_register_script( 'tlc-events-hub', TLC_EVENTS_URL . 'assets/js/hub.js', array(), TLC_EVENTS_VERSION, true );
}
add_action( 'wp_enqueue_scripts', 'tlc_events_register_hub_assets' );

/**
 * Is this item confirmed: a series date with a host, or a TLC one-off?
 *
 * @param array $d Item data.
 * @return bool
 */
function tlc_events_hub_is_confirmed( array $d ) {
	if ( 'scheduled' !== $d['status'] ) {
		return false;
	}
	if ( 'event' === $d['type'] ) {
		return empty( $d['community'] );
	}
	return ! empty( $d['host'] );
}

/**
 * Split upcoming items into Next up and Coming up. Cached per request so
 * both shortcodes agree.
 *
 * @param int $count How many confirmed items go in Next up.
 * @return array{next: array[], coming: array[]}
 */
function tlc_events_hub_split( $count = 4, $include = 'tlc' ) {
	static $cache = array();
	$count   = max( 1, absint( $count ) );
	$include = 'all' === $include ? 'all' : 'tlc';
	$key     = $count . '|' . $include;
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$next   = array();
	$coming = array();
	foreach ( tlc_events_upcoming() as $d ) {
		// Member events live on the Community Calendar, not here.
		if ( 'tlc' === $include && ! empty( $d['community'] ) ) {
			continue;
		}
		if ( count( $next ) < $count && tlc_events_hub_is_confirmed( $d ) ) {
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
function tlc_events_hub_time( $start ) {
	return $start ? date_i18n( 'g:i A', strtotime( '2000-01-01 ' . $start ) ) : '';
}

/**
 * Filter key for an item: the series slug, or "community".
 *
 * @param array $d Item data.
 * @return array{key: string, label: string}
 */
function tlc_events_hub_group( array $d ) {
	if ( $d['series_id'] ) {
		return array(
			'key'   => (string) get_post_field( 'post_name', $d['series_id'] ),
			'label' => $d['series_title'],
		);
	}
	return array(
		'key'   => 'community',
		'label' => __( 'Community', 'tlc-events' ),
	);
}

/**
 * [tlc_events_next count="4"]
 *
 * @param array $atts Attributes.
 * @return string
 */
function tlc_events_next_shortcode( $atts = array() ) {
	$atts  = shortcode_atts(
		array(
			'count'   => 4,
			'include' => 'tlc',
			'empty'   => __( 'Hosts for our next gatherings are being confirmed. The dates below are ready to save.', 'tlc-events' ),
		),
		$atts,
		'tlc_events_next'
	);
	$split = tlc_events_hub_split( $atts['count'], $atts['include'] );

	wp_enqueue_style( 'tlc-events-listing' );
	if ( ! $split['next'] ) {
		return '<p class="tlc-hub-empty">' . esc_html( $atts['empty'] ) . '</p>';
	}

	ob_start();
	?>
	<div class="tlc-hub-next">
		<?php foreach ( $split['next'] as $d ) : ?>
			<?php
			$ts       = strtotime( $d['date'] . ' 12:00:00' );
			$time     = tlc_events_hub_time( $d['start'] );
			$eyebrow  = $d['series_title'] ? $d['series_title'] : __( 'TLC event', 'tlc-events' );
			$name     = $d['host'] ? $d['host']['name'] : ( $d['series_id'] ? '' : $d['title'] );
			$where    = $d['host'] ? $d['host']['city'] : '';
			$people   = $d['host'] && $d['host']['people'] ? tlc_events_join_names( $d['host']['people'] ) : '';
			$external = ! empty( $d['external'] );
			?>
			<a class="tlc-hub-block" href="<?php echo esc_url( $d['url'] ); ?>"<?php echo $external ? ' target="_blank" rel="noopener"' : ''; ?>>
				<?php if ( $d['image_id'] ) : ?>
					<span class="tlc-hub-block-media"><?php echo wp_get_attachment_image( $d['image_id'], 'medium_large', false, array( 'alt' => '' ) ); ?></span>
				<?php endif; ?>
				<span class="tlc-hub-block-body">
					<span class="tlc-hub-block-date">
						<span class="tlc-hub-block-month"><?php echo esc_html( date_i18n( 'M', $ts ) ); ?></span>
						<span class="tlc-hub-block-day"><?php echo esc_html( date_i18n( 'j', $ts ) ); ?></span>
						<span class="tlc-hub-block-when"><?php echo esc_html( date_i18n( 'D', $ts ) . ( $time ? ' · ' . $time : '' ) ); ?></span>
					</span>
					<span class="tlc-hub-block-text">
						<span class="tlc-hub-block-eyebrow"><?php echo esc_html( $eyebrow ); ?></span>
						<?php if ( $name ) : ?>
							<span class="tlc-hub-block-name"><?php echo esc_html( $name ); ?></span>
						<?php endif; ?>
						<?php if ( $d['theme'] ) : ?>
							<span class="tlc-hub-block-theme"><?php echo esc_html( $d['theme'] ); ?></span>
						<?php endif; ?>
						<?php if ( $where || $people ) : ?>
							<span class="tlc-hub-block-meta">
								<?php
								/* translators: %s: host names. */
								echo esc_html( trim( $where . ( $where && $people ? ' · ' : '' ) . ( $people ? sprintf( __( 'Hosted by %s', 'tlc-events' ), $people ) : '' ) ) );
								?>
							</span>
						<?php endif; ?>
						<span class="tlc-hub-block-cta"><?php echo $d['series_id'] ? ( 'paid' === $d['admission'] ? esc_html__( 'Tickets and details', 'tlc-events' ) : esc_html__( 'RSVP and details', 'tlc-events' ) ) : esc_html__( 'Details', 'tlc-events' ); ?> &rarr;</span>
					</span>
				</span>
			</a>
		<?php endforeach; ?>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'tlc_events_next', 'tlc_events_next_shortcode' );

/**
 * [tlc_events_coming months="3" count="4"]
 *
 * @param array $atts Attributes. count must match [tlc_events_next] on the same page.
 * @return string
 */
function tlc_events_coming_shortcode( $atts = array() ) {
	$atts   = shortcode_atts(
		array(
			'count'   => 4,
			'months'  => 3,
			'include' => 'tlc',
		),
		$atts,
		'tlc_events_coming'
	);
	$items  = tlc_events_hub_split( $atts['count'], $atts['include'] )['coming'];
	$months = absint( $atts['months'] );

	wp_enqueue_style( 'tlc-events-listing' );
	if ( ! $items ) {
		return '<p class="tlc-hub-empty">' . esc_html__( 'New dates are on the way. Check back soon.', 'tlc-events' ) . '</p>';
	}
	wp_enqueue_script( 'tlc-events-hub' );

	// Group by month; collect filters in the order they first appear.
	$groups  = array();
	$filters = array();
	foreach ( $items as $d ) {
		$groups[ substr( $d['date'], 0, 7 ) ][] = $d;
		$g                                       = tlc_events_hub_group( $d );
		$filters[ $g['key'] ]                    = $g['label'];
	}
	if ( isset( $filters['community'] ) ) { // Community last.
		$label = $filters['community'];
		unset( $filters['community'] );
		$filters['community'] = $label;
	}
	$this_year = current_time( 'Y' );

	ob_start();
	?>
	<div class="tlc-hub-coming" data-tlc-hub data-months="<?php echo esc_attr( $months ); ?>">
		<?php if ( count( $filters ) > 1 ) : ?>
			<div class="tlc-hub-filters" role="group" aria-label="<?php esc_attr_e( 'Show dates for', 'tlc-events' ); ?>">
				<button type="button" class="tlc-hub-filter" data-filter="" aria-pressed="true"><?php esc_html_e( 'All', 'tlc-events' ); ?></button>
				<?php foreach ( $filters as $key => $label ) : ?>
					<button type="button" class="tlc-hub-filter" data-filter="<?php echo esc_attr( $key ); ?>" aria-pressed="false"><?php echo esc_html( $label ); ?></button>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php foreach ( $groups as $ym => $rows ) : ?>
			<?php
			$mts   = strtotime( $ym . '-01 12:00:00' );
			$label = date_i18n( substr( $ym, 0, 4 ) === $this_year ? 'F' : 'F Y', $mts );
			?>
			<section class="tlc-hub-month" data-month>
				<h3 class="tlc-hub-month-label"><?php echo esc_html( $label ); ?></h3>
				<ul class="tlc-hub-rows">
					<?php foreach ( $rows as $d ) : ?>
						<?php
						$ts       = strtotime( $d['date'] . ' 12:00:00' );
						$g        = tlc_events_hub_group( $d );
						$time     = tlc_events_hub_time( $d['start'] );
						$std      = ! empty( $d['save_the_date'] ) && 'scheduled' === $d['status'];
						$is_comm  = 'community' === $g['key'];
						$external = ! empty( $d['external'] );
						if ( $d['host'] ) {
							$where = $d['host']['name'] . ( $d['host']['city'] ? ', ' . $d['host']['city'] : '' );
						} elseif ( $std ) {
							$where = __( 'Location announced soon', 'tlc-events' );
						} else {
							$where = '';
						}
						?>
						<li data-group="<?php echo esc_attr( $g['key'] ); ?>">
							<a class="tlc-hub-row<?php echo $is_comm ? ' tlc-hub-row--community' : ''; ?>" href="<?php echo esc_url( $d['url'] ); ?>"<?php echo $external ? ' target="_blank" rel="noopener"' : ''; ?>>
								<span class="tlc-hub-row-date" aria-hidden="true">
									<span><?php echo esc_html( date_i18n( 'M', $ts ) ); ?></span>
									<span class="tlc-hub-row-day"><?php echo esc_html( date_i18n( 'j', $ts ) ); ?></span>
								</span>
								<span class="tlc-hub-row-text">
									<span class="tlc-hub-row-when"><?php echo esc_html( date_i18n( 'l, F j', $ts ) . ( $time ? ' · ' . $time : '' ) ); ?></span>
									<span class="tlc-hub-row-title">
										<?php echo esc_html( $d['series_title'] ? $d['series_title'] : $d['title'] ); ?>
										<?php if ( $d['theme'] ) : ?>
											<span class="tlc-hub-row-theme">· <?php echo esc_html( $d['theme'] ); ?></span>
										<?php endif; ?>
									</span>
									<?php if ( $where ) : ?>
										<span class="tlc-hub-row-where<?php echo $std ? ' tlc-hub-row-where--tba' : ''; ?>"><?php echo esc_html( $where ); ?></span>
									<?php endif; ?>
								</span>
								<?php if ( 'scheduled' !== $d['status'] ) : ?>
									<span class="tlc-hub-tag tlc-hub-tag--status"><?php echo 'cancelled' === $d['status'] ? esc_html__( 'Cancelled', 'tlc-events' ) : esc_html__( 'Postponed', 'tlc-events' ); ?></span>
								<?php elseif ( $std ) : ?>
									<span class="tlc-hub-tag"><?php esc_html_e( 'Save the date', 'tlc-events' ); ?></span>
								<?php elseif ( $is_comm ) : ?>
									<span class="tlc-hub-tag tlc-hub-tag--quiet"><?php esc_html_e( 'Community', 'tlc-events' ); ?></span>
								<?php endif; ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endforeach; ?>

		<p class="tlc-hub-more-wrap" hidden><button type="button" class="tlc-btn tlc-btn--quiet tlc-hub-more"><?php esc_html_e( 'Show more dates', 'tlc-events' ); ?></button></p>
		<p class="tlc-hub-none" hidden><?php esc_html_e( 'No dates for this one yet. Check back soon.', 'tlc-events' ); ?></p>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'tlc_events_coming', 'tlc_events_coming_shortcode' );
