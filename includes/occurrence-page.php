<?php
/**
 * The Event Date page: the full layout for one dated gathering.
 *
 * The theme supplies the header and footer; this fills the post content. On
 * a page builder (Divi, Elementor), give Event Dates a template whose body is
 * a single Post Content module so the theme does not print its own title, or
 * place [cce_event_date part="..."] blocks yourself.
 *
 * Order, top to bottom: date hero (event, date, when/where/admission strip,
 * RSVP or tickets + calendar, invite a friend, photo) · venue story with
 * address and access · RSVP form or ticket box · more dates of the event. No
 * venue yet: the venue block becomes a save-the-date box.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Load the copy-link script on Event Date pages only.
 */
function cce_events_share_script() {
	if ( is_singular( 'cce_event_date' ) ) {
		wp_enqueue_script( 'cce-events-share', CCE_EVENTS_URL . 'assets/js/share.js', array(), CCE_EVENTS_VERSION, true );
	}
}
add_action( 'wp_enqueue_scripts', 'cce_events_share_script' );

/**
 * Small inline icons for the invite buttons.
 *
 * @param string $name link|text|email.
 * @return string SVG markup.
 */
function cce_events_icon( $name ) {
	$paths = array(
		'link'  => '<path d="M10 13a5 5 0 0 0 7.07 0l3-3a5 5 0 0 0-7.07-7.07l-1.5 1.5"/><path d="M14 11a5 5 0 0 0-7.07 0l-3 3a5 5 0 0 0 7.07 7.07l1.5-1.5"/>',
		'text'  => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1.1-4.6A8 8 0 1 1 21 12z"/>',
		'email' => '<rect x="3" y="5" width="18" height="14" rx="1"/><path d="M3 7l9 6 9-6"/>',
	);
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/**
 * The next few dates of the same series after this one.
 *
 * @param array $d     Occurrence data.
 * @param int   $count How many.
 * @return array[]
 */
function cce_events_more_dates( array $d, $count = 2 ) {
	$key   = cce_events_series_key( $d['series_id'] );
	$items = cce_events_upcoming(
		array(
			'series' => array( $key ),
		)
	);
	$more  = array();
	foreach ( $items as $item ) {
		if ( (int) $item['id'] !== (int) $d['id'] && $item['date'] >= $d['date'] ) {
			$more[] = $item;
		}
		if ( count( $more ) >= $count ) {
			break;
		}
	}
	return $more;
}

/**
 * Full Event Date page markup, or one part of it.
 *
 * @param array  $d    Occurrence data from cce_events_occurrence_data().
 * @param string $part all|hero|host|rsvp|more.
 * @return string
 */
function cce_events_render_occurrence_full( array $d, $part = 'all' ) {
	$ts        = strtotime( $d['date'] . ' 12:00:00' );
	$long_date = cce_events_format_date( $d['date'] );
	$start     = $d['start'] ? date_i18n( 'g:i A', strtotime( '2000-01-01 ' . $d['start'] ) ) : '';
	$sched     = (string) get_post_meta( $d['series_id'], 'cce_series_schedule_note', true );
	$rsvp      = cce_events_rsvp_enabled( $d );
	$host      = $d['host'];
	$open      = 'scheduled' === $d['status'];
	$std       = ! empty( $d['save_the_date'] );
	$paid      = 'paid' === $d['admission'];
	$tix       = function_exists( 'cce_events_ticket_state' ) ? cce_events_ticket_state( $d ) : 'none';
	$tix_line  = function_exists( 'cce_events_ticket_summary' ) ? cce_events_ticket_summary( $d ) : '';
	$cal_url   = cce_events_ics_url( '', $d['id'] );

	$share_text = sprintf(
		/* translators: 1: series name, 2: date. */
		__( 'Join me at %1$s on %2$s', 'club-connection-events' ),
		$d['series_title'],
		$long_date
	);
	$sms_url  = 'sms:?&body=' . rawurlencode( $share_text . ' ' . $d['url'] );
	$mail_url = 'mailto:?subject=' . rawurlencode( $share_text ) . '&body=' . rawurlencode( $share_text . "\n\n" . $d['url'] );

	if ( $host ) {
		$where_1 = $host['name'];
		$where_2 = $host['city'];
	} else {
		$where_1 = __( 'Location announced soon', 'club-connection-events' );
		$where_2 = '';
	}

	$more     = cce_events_more_dates( $d, 2 );

	ob_start();
	?>
	<div class="cce-ed<?php echo 'all' === $part ? '' : ' cce-ed--part'; ?>">

		<?php if ( in_array( $part, array( 'all', 'hero' ), true ) ) : ?>
			<?php if ( ! $open ) : ?>
			<p class="cce-ed-status cce-ed-status--<?php echo esc_attr( $d['status'] ); ?>">
				<?php echo 'cancelled' === $d['status'] ? esc_html__( 'This event is cancelled.', 'club-connection-events' ) : esc_html__( 'This event is postponed. A new date is coming.', 'club-connection-events' ); ?>
			</p>
		<?php endif; ?>

		<section class="cce-ed-hero">
			<div class="cce-ed-hero-text">
				<?php if ( $std && $open ) : ?>
					<p class="cce-ed-flag"><?php esc_html_e( 'Save the date', 'club-connection-events' ); ?></p>
				<?php endif; ?>
				<p class="cce-ed-eyebrow"><a href="<?php echo esc_url( $d['series_url'] ); ?>"><?php echo esc_html( $d['series_title'] ); ?></a></p>
				<h1 class="cce-ed-title"><?php echo esc_html( $long_date ); ?></h1>
				<?php if ( $d['theme'] ) : ?>
					<p class="cce-ed-theme"><?php echo esc_html( $d['theme'] ); ?></p>
				<?php endif; ?>

				<dl class="cce-ed-facts">
					<div>
						<dt><?php esc_html_e( 'When', 'club-connection-events' ); ?></dt>
						<dd><?php echo esc_html( $start ? $start : __( 'Time to come', 'club-connection-events' ) ); ?>
						<?php
						if ( $sched ) :
							?>
							<br><?php echo esc_html( $sched ); ?><?php endif; ?></dd>
					</div>
					<div>
						<dt><?php esc_html_e( 'Where', 'club-connection-events' ); ?></dt>
						<dd<?php echo $host ? '' : ' class="cce-ed-tba"'; ?>><?php echo esc_html( $where_1 ); ?>
						<?php
						if ( $where_2 ) :
							?>
							<br><?php echo esc_html( $where_2 ); ?><?php endif; ?></dd>
					</div>
					<div>
						<dt><?php esc_html_e( 'Admission', 'club-connection-events' ); ?></dt>
						<dd><?php echo esc_html( $tix_line ? $tix_line : ( $paid ? __( 'Ticketed', 'club-connection-events' ) : __( 'Free to attend', 'club-connection-events' ) ) ); ?></dd>
					</div>
				</dl>

				<?php if ( $open ) : ?>
					<p class="cce-ed-actions">
						<?php if ( 'external' === $tix ) : ?>
							<a class="cce-btn" href="<?php echo esc_url( $d['ticket_url'] ); ?>"><?php esc_html_e( 'Get tickets', 'club-connection-events' ); ?></a>
						<?php elseif ( 'on_sale' === $tix ) : ?>
							<a class="cce-btn" href="#tickets"><?php esc_html_e( 'Get tickets', 'club-connection-events' ); ?></a>
						<?php elseif ( 'sold_out' === $tix ) : ?>
							<span class="cce-btn cce-btn--quiet cce-btn--off"><?php esc_html_e( 'Sold out', 'club-connection-events' ); ?></span>
						<?php elseif ( $rsvp ) : ?>
							<a class="cce-btn" href="#rsvp"><?php esc_html_e( 'RSVP', 'club-connection-events' ); ?></a>
						<?php endif; ?>
						<a class="cce-btn<?php echo $std ? '' : ' cce-btn--quiet'; ?>" href="<?php echo esc_url( $cal_url ); ?>"><?php esc_html_e( 'Add to calendar', 'club-connection-events' ); ?></a>
					</p>

					<div class="cce-ed-share">
						<span class="cce-ed-share-label"><?php esc_html_e( 'Invite a friend', 'club-connection-events' ); ?></span>
						<button type="button" class="cce-ed-share-btn" data-cce-copy="<?php echo esc_url( $d['url'] ); ?>" aria-label="<?php esc_attr_e( 'Copy the link to this date', 'club-connection-events' ); ?>">
							<?php echo cce_events_icon( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?>
							<span class="cce-share-label"><?php esc_html_e( 'Copy link', 'club-connection-events' ); ?></span>
						</button>
						<a class="cce-ed-share-btn" href="<?php echo esc_url( $sms_url, array( 'sms' ) ); ?>">
							<?php echo cce_events_icon( 'text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?>
							<?php esc_html_e( 'Text', 'club-connection-events' ); ?>
						</a>
						<a class="cce-ed-share-btn" href="<?php echo esc_url( $mail_url, array( 'mailto' ) ); ?>">
							<?php echo cce_events_icon( 'email' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?>
							<?php esc_html_e( 'Email', 'club-connection-events' ); ?>
						</a>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( $d['image_id'] ) : ?>
				<div class="cce-ed-hero-media">
					<?php echo wp_get_attachment_image( $d['image_id'], 'large', false, array( 'alt' => $host ? esc_attr( $host['name'] ) : '' ) ); ?>
				</div>
			<?php endif; ?>
		</section>
		<?php endif; ?>

		<?php if ( in_array( $part, array( 'all', 'host' ), true ) ) : ?>
			<?php if ( $host ) : ?>
			<section class="cce-ed-host">
				<article class="cce-ed-host-story">
					<p class="cce-ed-kicker"><?php esc_html_e( 'Where', 'club-connection-events' ); ?></p>
					<h2 class="cce-ed-h2">
						<a href="<?php echo esc_url( get_permalink( $host['id'] ) ); ?>"><?php echo esc_html( $host['name'] ); ?></a>
					</h2>
					<?php if ( $host['people'] ) : ?>
						<p class="cce-ed-people">
							<?php
							/* translators: %s: host names. */
							echo esc_html( sprintf( __( 'Hosted by %s', 'club-connection-events' ), cce_events_join_names( $host['people'] ) ) );
							?>
						</p>
					<?php endif; ?>
					<?php if ( $host['blurb'] ) : ?>
						<p><?php echo esc_html( $host['blurb'] ); ?></p>
					<?php endif; ?>
					<?php if ( $d['details'] ) : ?>
						<div class="cce-ed-details"><?php echo wp_kses_post( wpautop( $d['details'] ) ); ?></div>
					<?php endif; ?>
				</article>

				<aside class="cce-ed-aside">
					<div>
						<p class="cce-ed-label"><?php esc_html_e( 'Address', 'club-connection-events' ); ?></p>
						<p><?php echo esc_html( $host['address'] ); ?><br><?php echo esc_html( $host['city'] ); ?></p>
						<?php if ( $d['venue_note'] ) : ?>
							<p><?php echo esc_html( $d['venue_note'] ); ?></p>
						<?php endif; ?>
						<?php if ( $host['map_url'] ) : ?>
							<p><a href="<?php echo esc_url( $host['map_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Map and directions', 'club-connection-events' ); ?></a></p>
						<?php endif; ?>
					</div>
					<?php if ( $host['access'] ) : ?>
						<div>
							<p class="cce-ed-label"><?php esc_html_e( 'Getting there', 'club-connection-events' ); ?></p>
							<p><?php echo esc_html( $host['access'] ); ?></p>
						</div>
					<?php endif; ?>
					<?php if ( $d['summary'] ) : ?>
						<div>
							<p class="cce-ed-label"><?php esc_html_e( 'The event', 'club-connection-events' ); ?></p>
							<p><?php echo esc_html( $d['summary'] ); ?></p>
						</div>
					<?php endif; ?>
				</aside>
			</section>
		<?php else : ?>
			<section class="cce-ed-std">
				<p class="cce-ed-kicker"><?php esc_html_e( 'Save the date', 'club-connection-events' ); ?></p>
				<p><?php esc_html_e( 'The location for this date is coming soon. Add it to your calendar now and the details will fill in once they are set. RSVPs and tickets open then too.', 'club-connection-events' ); ?></p>
				<?php if ( $d['details'] ) : ?>
					<div class="cce-ed-details"><?php echo wp_kses_post( wpautop( $d['details'] ) ); ?></div>
				<?php endif; ?>
			</section>
		<?php endif; ?>
		<?php endif; ?>

		<?php if ( in_array( $part, array( 'all', 'rsvp' ), true ) ) : ?>
			<?php
			if ( $paid && function_exists( 'cce_events_ticket_box' ) ) {
				echo cce_events_ticket_box( $d ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			?>
			<?php echo cce_events_rsvp_box( $d ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
		<?php endif; ?>

		<?php if ( in_array( $part, array( 'all', 'more' ), true ) ) : ?>
			<?php if ( $more ) : ?>
			<section class="cce-ed-more">
				<h2 class="cce-ed-h2">
					<?php
					/* translators: %s: series name. */
					echo esc_html( sprintf( __( 'More %s dates', 'club-connection-events' ), $d['series_title'] ) );
					?>
				</h2>
				<div class="cce-ed-more-grid">
					<?php foreach ( $more as $m ) : ?>
						<?php $mts = strtotime( $m['date'] . ' 12:00:00' ); ?>
						<a class="cce-ed-more-item" href="<?php echo esc_url( $m['url'] ); ?>">
							<span class="cce-ev-date" aria-hidden="true">
								<span class="cce-ev-month"><?php echo esc_html( date_i18n( 'M', $mts ) ); ?></span>
								<span class="cce-ev-day"><?php echo esc_html( date_i18n( 'j', $mts ) ); ?></span>
							</span>
							<span class="cce-ed-more-text">
								<span><?php echo esc_html( cce_events_format_date( $m['date'] ) ); ?></span>
								<span class="<?php echo $m['host'] ? '' : 'cce-ed-tba'; ?>"><?php echo $m['host'] ? esc_html( $m['host']['name'] ) : esc_html__( 'Location announced soon', 'club-connection-events' ); ?></span>
							</span>
						</a>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>
		<?php endif; ?>

	</div>
	<?php
	return ob_get_clean();
}

/**
 * [cce_event_date part="hero"] — one part of the Event Date page, for a page-builder
 * Theme Builder template. Parts: hero, host, rsvp, more, all. Reads the Event
 * Date being viewed; outputs nothing anywhere else, so it is safe to leave in
 * a template.
 *
 * @param array $atts Attributes.
 * @return string
 */
function cce_events_event_date_shortcode( $atts = array() ) {
	$atts = shortcode_atts( array( 'part' => 'all' ), $atts, 'cce_event_date' );
	$part = in_array( $atts['part'], array( 'all', 'hero', 'host', 'rsvp', 'more' ), true ) ? $atts['part'] : 'all';
	if ( ! is_singular( 'cce_event_date' ) ) {
		return '';
	}
	$data = cce_events_occurrence_data( get_queried_object_id() );
	if ( ! $data ) {
		return '';
	}
	wp_enqueue_style( 'cce-events-listing' );
	return cce_events_render_occurrence_full( $data, $part );
}
add_shortcode( 'cce_event_date', 'cce_events_event_date_shortcode' );
