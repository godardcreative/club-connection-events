<?php
/**
 * Subscribable calendar feed at /calendar-feed/.
 *
 * A downloaded .ics freezes the moment it is saved. A subscription refreshes,
 * so when a host confirms, the address appears in everyone's calendar on its
 * own. Save-the-dates go out as all-day entries until a start time exists.
 *
 *   /calendar-feed/                    everything upcoming
 *   /calendar-feed/?series=sip-mingle  one series
 *
 * No .ics extension on purpose: hosts like WP Engine serve file extensions
 * straight from disk and 404 before WordPress ever sees the request.
 *
 * [cce_events_subscribe] prints the "add to calendar" links.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Route /calendar-feed/.
 */
function cce_events_ics_rewrite() {
	add_rewrite_rule( '^calendar-feed/?$', 'index.php?cce_events_ics=1', 'top' );
}
add_action( 'init', 'cce_events_ics_rewrite' );

/**
 * Allow the query var.
 *
 * @param array $vars Query vars.
 * @return array
 */
function cce_events_ics_query_var( $vars ) {
	$vars[] = 'cce_events_ics';
	return $vars;
}
add_filter( 'query_vars', 'cce_events_ics_query_var' );

/**
 * Feed URL: everything, one series, or a single date.
 *
 * @param string $series Series slug.
 * @param int    $occ_id One Event Date ID (an "Add to calendar" file).
 * @return string
 */
function cce_events_ics_url( $series = '', $occ_id = 0 ) {
	$url = home_url( '/calendar-feed/' );
	if ( $occ_id ) {
		return add_query_arg( 'date', absint( $occ_id ), $url );
	}
	return $series ? add_query_arg( 'series', sanitize_title( $series ), $url ) : $url;
}

/**
 * Escape text for an iCalendar property value.
 *
 * @param string $text Raw text.
 * @return string
 */
function cce_events_ics_escape( $text ) {
	$text = wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) );
	$text = str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\;', '\,', '\n', '\n', '\n' ), $text );
	return $text;
}

/**
 * Fold a content line at 75 octets, per RFC 5545.
 *
 * @param string $line Unfolded line.
 * @return string
 */
function cce_events_ics_fold( $line ) {
	$out = '';
	$max = 75; // First line 75 octets; continuation lines 74 plus the leading space.
	$len = strlen( $line );
	while ( $len > $max ) {
		$cut = $max;
		// Never split a multibyte character.
		while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
			--$cut;
		}
		$out .= substr( $line, 0, $cut ) . "\r\n ";
		$line = substr( $line, $cut );
		$len  = strlen( $line );
		$max  = 74;
	}
	return $out . $line . "\r\n";
}

/**
 * Serve the feed.
 */
function cce_events_ics_serve() {
	if ( ! get_query_var( 'cce_events_ics' ) ) {
		return;
	}

	$series = isset( $_GET['series'] ) ? sanitize_title( wp_unslash( $_GET['series'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public read-only feed.
	$one    = isset( $_GET['date'] ) ? absint( $_GET['date'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public read-only feed.
	if ( $one ) {
		$single = 'publish' === get_post_status( $one ) ? cce_events_occurrence_data( $one ) : null;
		$items  = $single ? array( $single ) : array();
	} else {
		$items = cce_events_upcoming(
			array(
				'series' => $series ? array( $series ) : array(),
			)
		);
	}

	$tz    = wp_timezone();
	$utc   = new DateTimeZone( 'UTC' );
	$stamp = gmdate( 'Ymd\THis\Z' );
	$host  = wp_parse_url( home_url(), PHP_URL_HOST );

	$lines   = array();
	$lines[] = 'BEGIN:VCALENDAR';
	$lines[] = 'VERSION:2.0';
	$lines[] = 'PRODID:-//Club Connection//Club Connection Events ' . CCE_EVENTS_VERSION . '//EN';
	$lines[] = 'CALSCALE:GREGORIAN';
	$lines[] = 'METHOD:PUBLISH';
	$lines[] = 'X-WR-CALNAME:' . cce_events_ics_escape( sprintf( /* translators: %s: site name. */ __( '%s Events', 'club-connection-events' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) );
	$lines[] = 'X-WR-TIMEZONE:' . $tz->getName();
	$lines[] = 'REFRESH-INTERVAL;VALUE=DURATION:PT6H';
	$lines[] = 'X-PUBLISHED-TTL:PT6H';

	foreach ( $items as $d ) {
		$summary = $d['theme'] ? $d['title'] . ': ' . $d['theme'] : $d['title'];
		if ( 'cancelled' === $d['status'] ) {
			$summary = __( 'Cancelled:', 'club-connection-events' ) . ' ' . $summary;
		}

		$lines[] = 'BEGIN:VEVENT';
		$lines[] = 'UID:cce-' . $d['type'] . '-' . $d['id'] . '@' . $host;
		$lines[] = 'DTSTAMP:' . $stamp;
		$lines[] = 'LAST-MODIFIED:' . get_post_modified_time( 'Ymd\THis\Z', true, $d['id'] );

		if ( $d['start'] ) {
			$start   = new DateTime( $d['date'] . ' ' . $d['start'], $tz );
			$end     = $d['end'] ? new DateTime( $d['date'] . ' ' . $d['end'], $tz ) : ( clone $start )->modify( '+2 hours' );
			$lines[] = 'DTSTART:' . $start->setTimezone( $utc )->format( 'Ymd\THis\Z' );
			$lines[] = 'DTEND:' . $end->setTimezone( $utc )->format( 'Ymd\THis\Z' );
		} else {
			$day     = new DateTime( $d['date'], $tz );
			$lines[] = 'DTSTART;VALUE=DATE:' . $day->format( 'Ymd' );
			$lines[] = 'DTEND;VALUE=DATE:' . $day->modify( '+1 day' )->format( 'Ymd' );
		}

		$lines[] = 'SUMMARY:' . cce_events_ics_escape( $summary );

		if ( $d['host'] ) {
			$lines[] = 'LOCATION:' . cce_events_ics_escape( trim( $d['host']['name'] . ', ' . $d['host']['address'] . ', ' . $d['host']['city'], ', ' ) );
		} elseif ( $d['save_the_date'] ) {
			$lines[] = 'LOCATION:' . cce_events_ics_escape( __( 'Location announced soon', 'club-connection-events' ) );
		}

		$desc    = trim( $d['summary'] . "\n\n" . $d['url'] );
		$lines[] = 'DESCRIPTION:' . cce_events_ics_escape( $desc );
		$lines[] = 'URL:' . esc_url_raw( $d['url'] );
		$lines[] = 'STATUS:' . ( 'cancelled' === $d['status'] ? 'CANCELLED' : ( $d['save_the_date'] ? 'TENTATIVE' : 'CONFIRMED' ) );
		$lines[] = 'END:VEVENT';
	}

	$lines[] = 'END:VCALENDAR';

	nocache_headers();
	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: ' . ( $one ? 'attachment; filename="cce-event.ics"' : 'inline; filename="cce-events.ics"' ) );

	foreach ( $lines as $line ) {
		echo cce_events_ics_fold( $line ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar, escaped per RFC 5545 above.
	}
	exit;
}
add_action( 'template_redirect', 'cce_events_ics_serve' );

/**
 * [cce_events_subscribe series=""] — add-to-calendar links.
 *
 * @param array $atts Attributes.
 * @return string
 */
function cce_events_subscribe_shortcode( $atts = array() ) {
	$atts   = shortcode_atts( array( 'series' => '' ), $atts, 'cce_events_subscribe' );
	$feed   = cce_events_ics_url( $atts['series'] );
	$webcal = preg_replace( '#^https?://#', 'webcal://', $feed );
	$google = add_query_arg( 'cid', rawurlencode( $webcal ), 'https://calendar.google.com/calendar/render' );

	wp_enqueue_style( 'cce-events-listing' );
	ob_start();
	?>
	<div class="cce-evsub">
		<p class="cce-evsub-lead"><?php esc_html_e( 'Add every event to your calendar. New dates and details fill in on their own.', 'club-connection-events' ); ?></p>
		<p class="cce-evsub-links">
			<a class="cce-btn" href="<?php echo esc_url( $google ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Google Calendar', 'club-connection-events' ); ?></a>
			<a class="cce-btn" href="<?php echo esc_url( $webcal, array( 'webcal', 'https', 'http' ) ); ?>"><?php esc_html_e( 'Apple or Outlook', 'club-connection-events' ); ?></a>
		</p>
	</div>
	<?php
	return ob_get_clean();
}
add_shortcode( 'cce_events_subscribe', 'cce_events_subscribe_shortcode' );
