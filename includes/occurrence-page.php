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
 * Load the stylesheet in the head on Event Date pages, so the page never
 * flashes unstyled.
 */
function cce_events_event_date_style() {
	if ( is_singular( 'cce_event_date' ) ) {
		wp_enqueue_style( 'cce-events-listing' );
	}
}
add_action( 'wp_enqueue_scripts', 'cce_events_event_date_style', 20 );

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
 * The Event Date page.
 *
 * Top to bottom: a photo banner with the event name, date and venue; a
 * details strip (when, where, admission); then two columns, the event
 * description and venue on the left and the ticket or RSVP box on the right,
 * which stays in view while the left column scrolls on a wide screen; then
 * more dates of the same event.
 *
 * Parts, for page builders: hero (banner and strip), host (description and
 * venue), rsvp (tickets or RSVP), more. "all" draws the whole page.
 *
 * @param array  $d    Event Date data.
 * @param string $part Which part to draw.
 * @return string
 */
function cce_events_render_occurrence_full( array $d, $part = 'all' ) {
	$ts       = strtotime( $d['date'] . ' 12:00:00' );
	$time     = cce_events_format_time_range( $d['start'], $d['end'] );
	$sched    = (string) get_post_meta( $d['series_id'], 'cce_series_schedule_note', true );
	$rsvp     = cce_events_rsvp_enabled( $d );
	$host     = $d['host'];
	$open     = 'scheduled' === $d['status'];
	$std      = ! empty( $d['save_the_date'] );
	$paid     = 'paid' === $d['admission'];
	$tix      = function_exists( 'cce_events_ticket_state' ) ? cce_events_ticket_state( $d ) : 'none';
	$tix_line = function_exists( 'cce_events_ticket_summary' ) ? cce_events_ticket_summary( $d ) : '';
	$cal_url  = cce_events_ics_url( '', $d['id'] );
	$about    = (string) get_post_field( 'post_content', $d['series_id'] );
	$img      = $d['image_id'] ? wp_get_attachment_image_url( $d['image_id'], 'full' ) : '';
	$all      = 'all' === $part;

	$share_text = sprintf(
		/* translators: 1: event name, 2: date. */
		__( 'Join me at %1$s on %2$s', 'club-connection-events' ),
		$d['series_title'],
		cce_events_format_date( $d['date'] )
	);
	$sms_url  = 'sms:?&body=' . rawurlencode( $share_text . ' ' . $d['url'] );
	$mail_url = 'mailto:?subject=' . rawurlencode( $share_text ) . '&body=' . rawurlencode( $share_text . "\n\n" . $d['url'] );

	$map_url = '';
	if ( $host ) {
		$map_url = $host['map_url'] ? $host['map_url'] : ( $host['address'] ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $host['name'] . ', ' . $host['address'] . ', ' . $host['city'] ) : '' );
	}

	$primary = '';
	if ( $open ) {
		if ( 'external' === $tix ) {
			$primary = '<a class="cce-edp-btn" href="' . esc_url( $d['ticket_url'] ) . '">' . esc_html__( 'Get tickets', 'club-connection-events' ) . '</a>';
		} elseif ( 'on_sale' === $tix ) {
			$primary = '<a class="cce-edp-btn" href="#tickets">' . esc_html__( 'Get tickets', 'club-connection-events' ) . '</a>';
		} elseif ( 'sold_out' === $tix ) {
			$primary = '<span class="cce-edp-btn is-off">' . esc_html__( 'Sold out', 'club-connection-events' ) . '</span>';
		} elseif ( $rsvp ) {
			$primary = '<a class="cce-edp-btn" href="#rsvp">' . esc_html__( 'RSVP', 'club-connection-events' ) . '</a>';
		}
	}

	$more = $all || 'more' === $part ? cce_events_more_dates( $d, 3 ) : array();

	ob_start();
	?>
	<div class="cce-edp<?php echo $all ? '' : ' cce-edp--part'; ?>">

		<?php if ( in_array( $part, array( 'all', 'hero' ), true ) ) : ?>
			<?php if ( ! $open ) : ?>
				<p class="cce-edp-status cce-edp-status--<?php echo esc_attr( $d['status'] ); ?>">
					<?php echo 'cancelled' === $d['status'] ? esc_html__( 'This event is cancelled.', 'club-connection-events' ) : esc_html__( 'This event is postponed. A new date is coming.', 'club-connection-events' ); ?>
				</p>
			<?php endif; ?>

			<header class="cce-edp-banner<?php echo $img ? ' has-image' : ''; ?>"<?php echo $img ? ' style="background-image:url(' . esc_url( $img ) . ')"' : ''; ?>>
				<div class="cce-edp-banner-inner">
					<p class="cce-edp-kicker">
						<?php echo esc_html( $std && $open ? __( 'Save the date', 'club-connection-events' ) : date_i18n( 'l, F j', $ts ) ); ?>
					</p>
					<h1 class="cce-edp-title"><?php echo esc_html( $d['series_title'] ); ?></h1>
					<?php if ( $d['theme'] ) : ?>
						<p class="cce-edp-theme"><?php echo esc_html( $d['theme'] ); ?></p>
					<?php endif; ?>
					<?php if ( $primary ) : ?>
						<p class="cce-edp-banner-cta"><?php echo $primary; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></p>
					<?php endif; ?>
				</div>
			</header>

			<dl class="cce-edp-strip">
				<div>
					<dt><?php esc_html_e( 'When', 'club-connection-events' ); ?></dt>
					<dd>
						<?php echo esc_html( cce_events_format_date( $d['date'] ) ); ?>
						<span><?php echo esc_html( $time ? $time : __( 'Time to come', 'club-connection-events' ) ); ?><?php echo $sched ? ' &middot; ' . esc_html( $sched ) : ''; ?></span>
					</dd>
				</div>
				<div>
					<dt><?php esc_html_e( 'Where', 'club-connection-events' ); ?></dt>
					<dd>
						<?php echo esc_html( $host ? $host['name'] : __( 'Location announced soon', 'club-connection-events' ) ); ?>
						<?php if ( $host && ( $host['address'] || $host['city'] ) ) : ?>
							<span><?php echo esc_html( trim( $host['address'] . ( $host['address'] && $host['city'] ? ', ' : '' ) . $host['city'] ) ); ?></span>
						<?php endif; ?>
					</dd>
				</div>
				<div>
					<dt><?php esc_html_e( 'Admission', 'club-connection-events' ); ?></dt>
					<dd><?php echo esc_html( $tix_line ? $tix_line : ( $paid ? __( 'Ticketed', 'club-connection-events' ) : __( 'Free to attend', 'club-connection-events' ) ) ); ?></dd>
				</div>
			</dl>
		<?php endif; ?>

		<?php if ( in_array( $part, array( 'all', 'host', 'rsvp' ), true ) ) : ?>
		<div class="cce-edp-body">

			<?php if ( in_array( $part, array( 'all', 'host' ), true ) ) : ?>
			<div class="cce-edp-main">
				<?php if ( '' !== trim( wp_strip_all_tags( $about ) ) || $d['details'] || $d['summary'] ) : ?>
					<section class="cce-edp-about">
						<h2 class="cce-edp-h2"><?php esc_html_e( 'About the event', 'club-connection-events' ); ?></h2>
						<?php if ( '' !== trim( wp_strip_all_tags( $about ) ) ) : ?>
							<div class="cce-edp-prose"><?php echo wp_kses_post( wpautop( $about ) ); ?></div>
						<?php elseif ( $d['summary'] ) : ?>
							<div class="cce-edp-prose"><p><?php echo esc_html( $d['summary'] ); ?></p></div>
						<?php endif; ?>
						<?php if ( $d['details'] ) : ?>
							<div class="cce-edp-prose cce-edp-details"><?php echo wp_kses_post( wpautop( $d['details'] ) ); ?></div>
						<?php endif; ?>
					</section>
				<?php endif; ?>

				<section class="cce-edp-where">
					<h2 class="cce-edp-h2"><?php esc_html_e( 'Where', 'club-connection-events' ); ?></h2>
					<?php if ( $host ) : ?>
						<p class="cce-edp-venue"><?php echo esc_html( $host['name'] ); ?></p>
						<?php if ( $host['address'] || $host['city'] ) : ?>
							<p><?php echo esc_html( $host['address'] ); ?><?php echo $host['address'] && $host['city'] ? '<br>' : ''; ?><?php echo esc_html( $host['city'] ); ?></p>
						<?php endif; ?>
						<?php if ( $d['venue_note'] ) : ?>
							<p><?php echo esc_html( $d['venue_note'] ); ?></p>
						<?php endif; ?>
						<?php if ( $host['people'] ) : ?>
							<p>
								<?php
								/* translators: %s: host names. */
								echo esc_html( sprintf( __( 'Hosted by %s', 'club-connection-events' ), cce_events_join_names( $host['people'] ) ) );
								?>
							</p>
						<?php endif; ?>
						<?php if ( $host['access'] ) : ?>
							<p class="cce-edp-note"><?php echo esc_html( $host['access'] ); ?></p>
						<?php endif; ?>
						<?php if ( $map_url ) : ?>
							<p><a class="cce-edp-link" href="<?php echo esc_url( $map_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Map and directions', 'club-connection-events' ); ?></a></p>
						<?php endif; ?>
					<?php else : ?>
						<p><?php esc_html_e( 'The location for this date is coming soon. Add it to your calendar now and the details will fill in once they are set.', 'club-connection-events' ); ?></p>
					<?php endif; ?>
				</section>

				<?php if ( $open ) : ?>
					<div class="cce-edp-share">
						<span class="cce-edp-share-label"><?php esc_html_e( 'Bring a friend', 'club-connection-events' ); ?></span>
						<button type="button" class="cce-edp-share-btn" data-cce-copy="<?php echo esc_url( $d['url'] ); ?>" aria-label="<?php esc_attr_e( 'Copy the link to this date', 'club-connection-events' ); ?>">
							<?php echo cce_events_icon( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?>
							<span class="cce-share-label"><?php esc_html_e( 'Copy link', 'club-connection-events' ); ?></span>
						</button>
						<a class="cce-edp-share-btn" href="<?php echo esc_url( $sms_url, array( 'sms' ) ); ?>">
							<?php echo cce_events_icon( 'text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?>
							<?php esc_html_e( 'Text', 'club-connection-events' ); ?>
						</a>
						<a class="cce-edp-share-btn" href="<?php echo esc_url( $mail_url, array( 'mailto' ) ); ?>">
							<?php echo cce_events_icon( 'email' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed SVG. ?>
							<?php esc_html_e( 'Email', 'club-connection-events' ); ?>
						</a>
					</div>
				<?php endif; ?>
			</div>
			<?php endif; ?>

			<?php if ( in_array( $part, array( 'all', 'rsvp' ), true ) ) : ?>
			<aside class="cce-edp-side">
				<div class="cce-edp-side-inner">
					<?php
					$box = '';
					if ( $paid && function_exists( 'cce_events_ticket_box' ) ) {
						$box .= cce_events_ticket_box( $d );
					}
					$box .= cce_events_rsvp_box( $d );
					echo $box; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
					?>
					<?php if ( '' === $box && $open && 'external' === $tix ) : ?>
						<div class="cce-edp-card"><p><?php echo $primary; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></p></div>
					<?php elseif ( '' === $box && $open ) : ?>
						<div class="cce-edp-card">
							<p class="cce-edp-card-title"><?php echo esc_html( $paid ? __( 'Tickets', 'club-connection-events' ) : __( 'Free to attend', 'club-connection-events' ) ); ?></p>
							<p><?php echo esc_html( 'sold_out' === $tix ? __( 'This date is sold out.', 'club-connection-events' ) : __( 'No reservation needed. We look forward to seeing you.', 'club-connection-events' ) ); ?></p>
						</div>
					<?php endif; ?>
					<?php if ( $open ) : ?>
						<p class="cce-edp-cal"><a class="cce-edp-link" href="<?php echo esc_url( $cal_url ); ?>"><?php esc_html_e( 'Add to calendar', 'club-connection-events' ); ?></a></p>
					<?php endif; ?>
				</div>
			</aside>
			<?php endif; ?>

		</div>
		<?php endif; ?>

		<?php if ( $more ) : ?>
			<section class="cce-edp-more">
				<h2 class="cce-edp-h2">
					<?php
					/* translators: %s: event name. */
					echo esc_html( sprintf( __( 'More %s dates', 'club-connection-events' ), $d['series_title'] ) );
					?>
				</h2>
				<div class="cce-edp-more-grid">
					<?php foreach ( $more as $m ) : ?>
						<?php $mts = strtotime( $m['date'] . ' 12:00:00' ); ?>
						<a class="cce-edp-more-item" href="<?php echo esc_url( $m['url'] ); ?>">
							<span class="cce-edp-more-date"><?php echo esc_html( date_i18n( 'M j', $mts ) ); ?></span>
							<span><?php echo esc_html( date_i18n( 'l', $mts ) ); ?><?php echo $m['host'] ? ' &middot; ' . esc_html( $m['host']['name'] ) : ''; ?></span>
						</a>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Classic themes: Event Dates get the plugin's own full-width template, so
 * the theme's post title, byline and blog sidebar stay off the page. Block
 * themes keep their template and get the page through the_content.
 *
 * @param string $template Template path.
 * @return string
 */
function cce_events_event_date_template( $template ) {
	if ( is_singular( 'cce_event_date' ) && ! cce_events_is_block_theme() ) {
		$file = CCE_EVENTS_PATH . 'templates/single-cce_event_date.php';
		if ( file_exists( $file ) ) {
			return $file;
		}
	}
	return $template;
}
add_filter( 'template_include', 'cce_events_event_date_template', 99 );

/**
 * Body class for the Event Date template, so themes can tell it apart.
 *
 * @param array $classes Classes.
 * @return array
 */
function cce_events_event_date_body_class( $classes ) {
	if ( is_singular( 'cce_event_date' ) ) {
		$classes[] = 'cce-event-date-page';
		$classes[] = 'et_full_width_page';
		$classes[] = 'et_no_sidebar';
		$classes   = array_diff( $classes, array( 'et_right_sidebar', 'et_left_sidebar' ) );
	}
	return $classes;
}
add_filter( 'body_class', 'cce_events_event_date_body_class', 20 );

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
