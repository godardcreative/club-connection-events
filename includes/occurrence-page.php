<?php
/**
 * The Event Date page: the full layout for one dated gathering.
 *
 * Divi supplies the header and footer; this fills the post content. Pair it
 * with a Divi Theme Builder template for Event Dates whose body holds a
 * single Post Content module, so the theme does not print its own title.
 *
 * Order, top to bottom: date hero (series, date, when/where/admission strip,
 * RSVP + calendar, invite a friend, photo) · host story with address and
 * access · RSVP form · more dates in the series. No host yet: the host block
 * becomes a save-the-date box.
 *
 * @package TLC_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Load the copy-link script on Event Date pages only.
 */
function tlc_events_share_script() {
	if ( is_singular( 'tlc_occurrence' ) ) {
		wp_enqueue_script( 'tlc-events-share', TLC_EVENTS_URL . 'assets/js/share.js', array(), TLC_EVENTS_VERSION, true );
	}
}
add_action( 'wp_enqueue_scripts', 'tlc_events_share_script' );

/**
 * Small inline icons for the invite buttons.
 *
 * @param string $name link|text|email.
 * @return string SVG markup.
 */
function tlc_events_icon( $name ) {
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
function tlc_events_more_dates( array $d, $count = 2 ) {
	$key   = tlc_events_series_key( $d['series_id'] );
	$items = tlc_events_upcoming(
		array(
			'include' => 'series',
			'series'  => array( $key ),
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
 * @param array  $d    Occurrence data from tlc_events_occurrence_data().
 * @param string $part all|hero|host|rsvp|more.
 * @return string
 */
function tlc_events_render_occurrence_full( array $d, $part = 'all' ) {
	$ts        = strtotime( $d['date'] . ' 12:00:00' );
	$long_date = tlc_events_format_date( $d['date'] );
	$start     = $d['start'] ? date_i18n( 'g:i A', strtotime( '2000-01-01 ' . $d['start'] ) ) : '';
	$sched     = (string) get_post_meta( $d['series_id'], 'tlc_series_schedule_note', true );
	$form_id   = absint( get_post_meta( $d['series_id'], 'tlc_series_rsvp_form', true ) );
	$host      = $d['host'];
	$open      = 'scheduled' === $d['status'];
	$std       = ! empty( $d['save_the_date'] );
	$paid      = 'paid' === $d['admission'];
	$tix       = function_exists( 'tlc_events_ticket_state' ) ? tlc_events_ticket_state( $d ) : 'none';
	$tix_line  = function_exists( 'tlc_events_ticket_summary' ) ? tlc_events_ticket_summary( $d ) : '';
	$cal_url   = tlc_events_ics_url( '', $d['id'] );

	$share_text = sprintf(
		/* translators: 1: series name, 2: date. */
		__( 'Join me at %1$s on %2$s', 'tlc-events' ),
		$d['series_title'],
		$long_date
	);
	$sms_url  = 'sms:?&body=' . rawurlencode( $share_text . ' ' . $d['url'] );
	$mail_url = 'mailto:?subject=' . rawurlencode( $share_text ) . '&body=' . rawurlencode( $share_text . "\n\n" . $d['url'] );

	if ( $host ) {
		$where_1 = $host['name'];
		$where_2 = $host['city'];
	} else {
		$where_1 = __( 'Location announced soon', 'tlc-events' );
		$where_2 = '';
	}

	$plan_who = $host && $host['people'] ? tlc_events_join_names( $host['people'] ) : __( 'our hosts', 'tlc-events' );
	$more     = tlc_events_more_dates( $d, 2 );

	ob_start();
	?>
	<div class="tlc-ed<?php echo 'all' === $part ? '' : ' tlc-ed--part'; ?>">

		<?php if ( in_array( $part, array( 'all', 'hero' ), true ) ) : ?>
			<?php if ( ! $open ) : ?>
			<p class="tlc-ed-status tlc-ed-status--<?php echo esc_attr( $d['status'] ); ?>">
				<?php echo 'cancelled' === $d['status'] ? esc_html__( 'This gathering is cancelled.', 'tlc-events' ) : esc_html__( 'This gathering is postponed. A new date is coming.', 'tlc-events' ); ?>
			</p>
		<?php endif; ?>

		<section class="tlc-ed-hero">
			<div class="tlc-ed-hero-text">
				<?php if ( $std && $open ) : ?>
					<p class="tlc-ed-flag"><?php esc_html_e( 'Save the date', 'tlc-events' ); ?></p>
				<?php endif; ?>
				<p class="tlc-ed-eyebrow"><a href="<?php echo esc_url( $d['series_url'] ); ?>"><?php echo esc_html( $d['series_title'] ); ?></a></p>
				<h1 class="tlc-ed-title"><?php echo esc_html( $long_date ); ?></h1>
				<?php if ( $d['theme'] ) : ?>
					<p class="tlc-ed-theme"><?php echo esc_html( $d['theme'] ); ?></p>
				<?php endif; ?>

				<dl class="tlc-ed-facts">
					<div>
						<dt><?php esc_html_e( 'When', 'tlc-events' ); ?></dt>
						<dd><?php echo esc_html( $start ? $start : __( 'Time to come', 'tlc-events' ) ); ?>
						<?php
						if ( $sched ) :
							?>
							<br><?php echo esc_html( $sched ); ?><?php endif; ?></dd>
					</div>
					<div>
						<dt><?php esc_html_e( 'Where', 'tlc-events' ); ?></dt>
						<dd<?php echo $host ? '' : ' class="tlc-ed-tba"'; ?>><?php echo esc_html( $where_1 ); ?>
						<?php
						if ( $where_2 ) :
							?>
							<br><?php echo esc_html( $where_2 ); ?><?php endif; ?></dd>
					</div>
					<div>
						<dt><?php esc_html_e( 'Admission', 'tlc-events' ); ?></dt>
						<dd><?php echo esc_html( $tix_line ? $tix_line : ( $paid ? __( 'Ticketed', 'tlc-events' ) : __( 'Free to attend', 'tlc-events' ) ) ); ?></dd>
					</div>
				</dl>

				<?php if ( $open ) : ?>
					<p class="tlc-ed-actions">
						<?php if ( 'external' === $tix ) : ?>
							<a class="tlc-btn" href="<?php echo esc_url( $d['ticket_url'] ); ?>"><?php esc_html_e( 'Get tickets', 'tlc-events' ); ?></a>
						<?php elseif ( 'on_sale' === $tix ) : ?>
							<a class="tlc-btn" href="#tickets"><?php esc_html_e( 'Get tickets', 'tlc-events' ); ?></a>
						<?php elseif ( 'sold_out' === $tix ) : ?>
							<span class="tlc-btn tlc-btn--quiet tlc-btn--off"><?php esc_html_e( 'Sold out', 'tlc-events' ); ?></span>
						<?php elseif ( $form_id && ! $std ) : ?>
							<a class="tlc-btn" href="#rsvp"><?php esc_html_e( 'RSVP', 'tlc-events' ); ?></a>
						<?php endif; ?>
						<a class="tlc-btn<?php echo $std ? '' : ' tlc-btn--quiet'; ?>" href="<?php echo esc_url( $cal_url ); ?>"><?php esc_html_e( 'Add to calendar', 'tlc-events' ); ?></a>
					</p>

					<div class="tlc-ed-share">
						<span class="tlc-ed-share-label"><?php esc_html_e( 'Invite a friend', 'tlc-events' ); ?></span>
						<button type="button" class="tlc-ed-share-btn" data-tlc-copy="<?php echo esc_url( $d['url'] ); ?>" aria-label="<?php esc_attr_e( 'Copy the link to this date', 'tlc-events' ); ?>">
							<?php echo tlc_events_icon( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?>
							<span class="tlc-share-label"><?php esc_html_e( 'Copy link', 'tlc-events' ); ?></span>
						</button>
						<a class="tlc-ed-share-btn" href="<?php echo esc_url( $sms_url, array( 'sms' ) ); ?>">
							<?php echo tlc_events_icon( 'text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?>
							<?php esc_html_e( 'Text', 'tlc-events' ); ?>
						</a>
						<a class="tlc-ed-share-btn" href="<?php echo esc_url( $mail_url, array( 'mailto' ) ); ?>">
							<?php echo tlc_events_icon( 'email' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?>
							<?php esc_html_e( 'Email', 'tlc-events' ); ?>
						</a>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( $d['image_id'] ) : ?>
				<div class="tlc-ed-hero-media">
					<?php echo wp_get_attachment_image( $d['image_id'], 'large', false, array( 'alt' => $host ? esc_attr( $host['name'] ) : '' ) ); ?>
				</div>
			<?php endif; ?>
		</section>
		<?php endif; ?>

		<?php if ( in_array( $part, array( 'all', 'host' ), true ) ) : ?>
			<?php if ( $host ) : ?>
			<section class="tlc-ed-host">
				<article class="tlc-ed-host-story">
					<p class="tlc-ed-kicker"><?php esc_html_e( 'Hosted at', 'tlc-events' ); ?></p>
					<h2 class="tlc-ed-h2">
						<a href="<?php echo esc_url( get_permalink( $host['id'] ) ); ?>"><?php echo esc_html( $host['name'] ); ?></a>
					</h2>
					<?php if ( $host['people'] ) : ?>
						<p class="tlc-ed-people">
							<?php
							/* translators: %s: host names. */
							echo esc_html( sprintf( __( 'Hosted by %s', 'tlc-events' ), tlc_events_join_names( $host['people'] ) ) );
							?>
						</p>
					<?php endif; ?>
					<?php if ( $host['blurb'] ) : ?>
						<p><?php echo esc_html( $host['blurb'] ); ?></p>
					<?php endif; ?>
					<?php if ( $d['details'] ) : ?>
						<div class="tlc-ed-details"><?php echo wp_kses_post( wpautop( $d['details'] ) ); ?></div>
					<?php endif; ?>
				</article>

				<aside class="tlc-ed-aside">
					<div>
						<p class="tlc-ed-label"><?php esc_html_e( 'Address', 'tlc-events' ); ?></p>
						<p><?php echo esc_html( $host['address'] ); ?><br><?php echo esc_html( $host['city'] ); ?></p>
						<?php if ( $d['venue_note'] ) : ?>
							<p><?php echo esc_html( $d['venue_note'] ); ?></p>
						<?php endif; ?>
						<?php if ( $host['map_url'] ) : ?>
							<p><a href="<?php echo esc_url( $host['map_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Map and directions', 'tlc-events' ); ?></a></p>
						<?php endif; ?>
					</div>
					<?php if ( $host['access'] ) : ?>
						<div>
							<p class="tlc-ed-label"><?php esc_html_e( 'Getting there', 'tlc-events' ); ?></p>
							<p><?php echo esc_html( $host['access'] ); ?></p>
						</div>
					<?php endif; ?>
					<?php if ( $d['summary'] ) : ?>
						<div>
							<p class="tlc-ed-label"><?php esc_html_e( 'The gathering', 'tlc-events' ); ?></p>
							<p><?php echo esc_html( $d['summary'] ); ?></p>
						</div>
					<?php endif; ?>
				</aside>
			</section>
		<?php else : ?>
			<section class="tlc-ed-std">
				<p class="tlc-ed-kicker"><?php esc_html_e( 'Save the date', 'tlc-events' ); ?></p>
				<p><?php esc_html_e( 'Our host for this date is coming soon. Add it to your calendar now and the location will fill in once it is confirmed. RSVPs open then too.', 'tlc-events' ); ?></p>
				<?php if ( $d['details'] ) : ?>
					<div class="tlc-ed-details"><?php echo wp_kses_post( wpautop( $d['details'] ) ); ?></div>
				<?php endif; ?>
			</section>
		<?php endif; ?>
		<?php endif; ?>

		<?php if ( in_array( $part, array( 'all', 'rsvp' ), true ) ) : ?>
			<?php
			if ( $paid && function_exists( 'tlc_events_ticket_box' ) ) {
				echo tlc_events_ticket_box( $d ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			?>
			<?php if ( $open && $form_id && ! $paid && ! $std ) : ?>
			<section id="rsvp" class="tlc-ed-rsvp">
				<div class="tlc-ed-rsvp-intro">
					<h2 class="tlc-ed-h2"><?php esc_html_e( 'RSVP', 'tlc-events' ); ?></h2>
					<p>
						<?php
						/* translators: %s: host names or "our hosts". */
						echo esc_html( sprintf( __( 'Free to attend. RSVP so %s can plan.', 'tlc-events' ), $plan_who ) );
						?>
					</p>
					<p class="tlc-ed-rsvp-for">
						<?php
						/* translators: %s: date. */
						echo esc_html( sprintf( __( 'Your RSVP is for %s.', 'tlc-events' ), $long_date ) );
						?>
					</p>
				</div>
				<div class="tlc-ed-rsvp-form">
					<?php echo do_shortcode( '[fluentform id="' . $form_id . '"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fluent Forms escapes its own output. ?>
				</div>
			</section>
		<?php endif; ?>
		<?php endif; ?>

		<?php if ( in_array( $part, array( 'all', 'more' ), true ) ) : ?>
			<?php if ( $more ) : ?>
			<section class="tlc-ed-more">
				<h2 class="tlc-ed-h2">
					<?php
					/* translators: %s: series name. */
					echo esc_html( sprintf( __( 'More %s dates', 'tlc-events' ), $d['series_title'] ) );
					?>
				</h2>
				<div class="tlc-ed-more-grid">
					<?php foreach ( $more as $m ) : ?>
						<?php $mts = strtotime( $m['date'] . ' 12:00:00' ); ?>
						<a class="tlc-ed-more-item" href="<?php echo esc_url( $m['url'] ); ?>">
							<span class="tlc-ev-date" aria-hidden="true">
								<span class="tlc-ev-month"><?php echo esc_html( date_i18n( 'M', $mts ) ); ?></span>
								<span class="tlc-ev-day"><?php echo esc_html( date_i18n( 'j', $mts ) ); ?></span>
							</span>
							<span class="tlc-ed-more-text">
								<span><?php echo esc_html( tlc_events_format_date( $m['date'] ) ); ?></span>
								<span class="<?php echo $m['host'] ? '' : 'tlc-ed-tba'; ?>"><?php echo $m['host'] ? esc_html( $m['host']['name'] ) : esc_html__( 'Location announced soon', 'tlc-events' ); ?></span>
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
 * [tlc_event_date part="hero"] — one part of the Event Date page, for a Divi
 * Theme Builder template. Parts: hero, host, rsvp, more, all. Reads the Event
 * Date being viewed; outputs nothing anywhere else, so it is safe to leave in
 * a template.
 *
 * @param array $atts Attributes.
 * @return string
 */
function tlc_events_event_date_shortcode( $atts = array() ) {
	$atts = shortcode_atts( array( 'part' => 'all' ), $atts, 'tlc_event_date' );
	$part = in_array( $atts['part'], array( 'all', 'hero', 'host', 'rsvp', 'more' ), true ) ? $atts['part'] : 'all';
	if ( ! is_singular( 'tlc_occurrence' ) ) {
		return '';
	}
	$data = tlc_events_occurrence_data( get_queried_object_id() );
	if ( ! $data ) {
		return '';
	}
	wp_enqueue_style( 'tlc-events-listing' );
	return tlc_events_render_occurrence_full( $data, $part );
}
add_shortcode( 'tlc_event_date', 'tlc_events_event_date_shortcode' );


/**
 * The gold and sand line under the header on Event Date and Host pages,
 * matching the newsletter pages (Divi's chloe_border_medium section).
 */
function tlc_events_header_line() {
	if ( is_singular( array( 'tlc_occurrence', 'tlc_host' ) ) ) {
		echo '<div class="tlc-topline" aria-hidden="true"></div>';
	}
}
add_action( 'et_before_main_content', 'tlc_events_header_line' );

/**
 * Inline style for the header line, so it does not depend on a shortcode
 * having enqueued the stylesheet.
 */
function tlc_events_header_line_style() {
	if ( is_singular( array( 'tlc_occurrence', 'tlc_host' ) ) ) {
		wp_register_style( 'tlc-events-topline', false, array(), TLC_EVENTS_VERSION );
		wp_enqueue_style( 'tlc-events-topline' );
		wp_add_inline_style( 'tlc-events-topline', '.tlc-topline{display:block;height:11px;background:#F9BE4A;border-bottom:8px solid #EDD5BB;box-sizing:content-box;margin:0 0 32px;padding:0}' );
	}
}
add_action( 'wp_enqueue_scripts', 'tlc_events_header_line_style' );
