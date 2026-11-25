<?php
/**
 * My Events: a signed-in guest's RSVPs and tickets.
 *
 * Shows in WooCommerce > My Account as an "Events" tab, and anywhere else
 * through [cce_my_events]. Two parts, read from the attendance table:
 *
 *   You're going   upcoming dates with a live RSVP or ticket, each RSVP with
 *                  a "Can't make it?" link (tickets cancel through the order)
 *   Past events    dates checked in at the door
 *
 * Rows match the account by user ID, or by email for anyone who RSVPed
 * before creating an account.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_shortcode( 'cce_my_events', 'cce_my_events_shortcode' );

/**
 * The My Account endpoint slug.
 *
 * @return string
 */
function cce_events_my_account_slug() {
	return sanitize_title( (string) apply_filters( 'cce_events_my_account_slug', 'events' ) );
}

/**
 * Register the My Account endpoint. Flushed on activation and on every
 * version change (see cce_events_maybe_flush_rewrites), so it never 404s.
 */
function cce_events_my_account_endpoint() {
	add_rewrite_endpoint( cce_events_my_account_slug(), EP_ROOT | EP_PAGES );
}
add_action( 'init', 'cce_events_my_account_endpoint' );

/**
 * WooCommerce needs the endpoint as a query var too.
 *
 * @param array $vars Query vars.
 * @return array
 */
function cce_events_my_account_query_var( $vars ) {
	$vars[ cce_events_my_account_slug() ] = cce_events_my_account_slug();
	return $vars;
}
add_filter( 'woocommerce_get_query_vars', 'cce_events_my_account_query_var' );

/**
 * Add "Events" to the My Account menu, before Log out.
 *
 * @param array $items Menu items.
 * @return array
 */
function cce_events_my_account_menu( $items ) {
	$slug   = cce_events_my_account_slug();
	$logout = isset( $items['customer-logout'] ) ? $items['customer-logout'] : null;
	unset( $items['customer-logout'] );
	$items[ $slug ] = __( 'Events', 'club-connection-events' );
	if ( null !== $logout ) {
		$items['customer-logout'] = $logout;
	}
	return $items;
}
add_filter( 'woocommerce_account_menu_items', 'cce_events_my_account_menu' );

/**
 * The tab's content.
 */
function cce_events_my_account_content() {
	echo cce_my_events_shortcode(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
}

/**
 * Hook the content to the endpoint once the slug is known.
 */
function cce_events_my_account_hook() {
	add_action( 'woocommerce_account_' . cce_events_my_account_slug() . '_endpoint', 'cce_events_my_account_content' );
}
add_action( 'init', 'cce_events_my_account_hook' );

/**
 * Rows for the signed-in user: by account, plus any under their email from
 * before they had one.
 *
 * @param WP_User $user User.
 * @return object[]
 */
function cce_myevents_rows( $user ) {
	global $wpdb;
	$table = cce_events_attendance_table();
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d OR ( user_id = 0 AND email = %s )", (int) $user->ID, strtolower( (string) $user->user_email ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * The shortcode.
 *
 * @return string
 */
function cce_my_events_shortcode() {
	if ( ! is_user_logged_in() ) {
		$login_url = wp_login_url( get_permalink() );
		return cce_myevents_styles() . '<div class="cce-me"><p class="cce-me-empty"><a href="' . esc_url( $login_url ) . '">' . esc_html__( 'Sign in', 'club-connection-events' ) . '</a> ' . esc_html__( 'to see your RSVPs and tickets.', 'club-connection-events' ) . '</p></div>';
	}

	$user  = wp_get_current_user();
	$today = current_time( 'Y-m-d' );

	$going    = array();
	$attended = array();
	foreach ( cce_myevents_rows( $user ) as $row ) {
		$d = cce_events_occurrence_data( (int) $row->event_id );
		if ( ! $d ) {
			continue;
		}
		if ( $row->checked_in_at ) {
			$attended[] = array(
				'd'   => $d,
				'row' => $row,
			);
		} elseif ( $row->rsvp_at && $d['date'] >= $today && 'cancelled' !== $d['status'] ) {
			$going[] = array(
				'd'   => $d,
				'row' => $row,
			);
		}
	}
	usort(
		$going,
		function ( $a, $b ) {
			return strcmp( $a['d']['date'] . $a['d']['start'], $b['d']['date'] . $b['d']['start'] );
		}
	);
	usort(
		$attended,
		function ( $a, $b ) {
			return strcmp( $b['d']['date'], $a['d']['date'] );
		}
	);

	ob_start();
	echo cce_myevents_styles(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS.
	?>
	<div class="cce-me">
		<section class="cce-me-section" aria-labelledby="cce-me-going">
			<div class="cce-me-section-head">
				<h2 id="cce-me-going"><?php esc_html_e( "You're going", 'club-connection-events' ); ?></h2>
				<span><?php esc_html_e( 'Your RSVPs and tickets', 'club-connection-events' ); ?></span>
			</div>
			<?php if ( $going ) : ?>
				<div class="cce-me-going">
					<?php foreach ( $going as $item ) : ?>
						<?php cce_myevents_going_card( $item['d'], $item['row'] ); ?>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<p class="cce-me-note">
					<?php esc_html_e( 'Nothing on your calendar yet.', 'club-connection-events' ); ?>
					<a href="<?php echo esc_url( cce_events_listing_url() ); ?>"><?php esc_html_e( 'See upcoming events', 'club-connection-events' ); ?></a>
				</p>
			<?php endif; ?>
		</section>

		<?php if ( $attended ) : ?>
			<section class="cce-me-section" aria-labelledby="cce-me-attended">
				<div class="cce-me-section-head">
					<h2 id="cce-me-attended"><?php esc_html_e( 'Past events', 'club-connection-events' ); ?></h2>
					<span><?php esc_html_e( 'Counted when you check in at the door', 'club-connection-events' ); ?></span>
				</div>
				<div class="cce-me-grid">
					<?php foreach ( $attended as $item ) : ?>
						<?php cce_myevents_attended_card( $item['d'] ); ?>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Where an event happened, in a few words.
 *
 * @param array $d Event data.
 * @return string
 */
function cce_myevents_where( array $d ) {
	if ( ! empty( $d['host'] ) ) {
		return trim( $d['host']['name'] . ( $d['host']['city'] ? ', ' . $d['host']['city'] : '' ) );
	}
	return ! empty( $d['venue_note'] ) ? $d['venue_note'] : '';
}

/**
 * The date block.
 *
 * @param string $date Y-m-d.
 */
function cce_myevents_date_block( $date ) {
	$ts = strtotime( $date . ' 12:00:00' );
	?>
	<div class="cce-me-date" aria-hidden="true">
		<span class="cce-me-date-mon"><?php echo esc_html( strtoupper( date_i18n( 'M', $ts ) ) ); ?></span>
		<span class="cce-me-date-day"><?php echo esc_html( date_i18n( 'j', $ts ) ); ?></span>
		<span class="cce-me-date-yr"><?php echo esc_html( date_i18n( 'Y', $ts ) ); ?></span>
	</div>
	<?php
}

/**
 * Display title of an event.
 *
 * @param array $d Event data.
 * @return string
 */
function cce_myevents_title( array $d ) {
	$title = $d['series_title'] ? $d['series_title'] : $d['title'];
	return wp_specialchars_decode( html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ), ENT_QUOTES );
}

/**
 * One "You're going" card, with "Can't make it?" under RSVPs (not tickets).
 *
 * @param array  $d   Event data.
 * @param object $row Attendance row.
 */
function cce_myevents_going_card( array $d, $row ) {
	$ticket = (int) $row->order_id;
	$cancel = $ticket ? '' : cce_events_cancel_url( (int) $row->id, $row->email );
	$time   = $d['start'] ? date_i18n( 'g:i A', strtotime( '2000-01-01 ' . $d['start'] ) ) : '';
	$where  = cce_myevents_where( $d );
	/* translators: %d: number of people. */
	$who    = sprintf( _n( '%d person', '%d people', max( 1, (int) $row->party ), 'club-connection-events' ), max( 1, (int) $row->party ) );
	?>
	<div class="cce-me-going-item">
	<a class="cce-me-going-card" href="<?php echo esc_url( $d['url'] ); ?>">
		<?php cce_myevents_date_block( $d['date'] ); ?>
		<span class="cce-me-going-body">
			<span class="cce-me-card-title"><?php echo esc_html( cce_myevents_title( $d ) ); ?></span>
			<span class="cce-me-card-meta"><?php echo esc_html( date_i18n( 'l', strtotime( $d['date'] . ' 12:00:00' ) ) . ( $time ? ' · ' . $time : '' ) ); ?></span>
			<span class="cce-me-card-meta"><?php echo esc_html( $where ? $where : __( 'Location announced soon', 'club-connection-events' ) ); ?></span>
			<span class="cce-me-card-meta"><?php echo esc_html( $who . ' · ' . ( $ticket ? __( 'Ticket', 'club-connection-events' ) : __( 'RSVP', 'club-connection-events' ) ) ); ?></span>
		</span>
	</a>
	<?php if ( $cancel ) : ?>
		<a class="cce-me-cancel" href="<?php echo esc_url( $cancel ); ?>"><?php esc_html_e( "Can't make it?", 'club-connection-events' ); ?></a>
	<?php endif; ?>
	</div>
	<?php
}

/**
 * One past-event card.
 *
 * @param array $d Event data.
 */
function cce_myevents_attended_card( array $d ) {
	$where = cce_myevents_where( $d );
	?>
	<article class="cce-me-card">
		<?php cce_myevents_date_block( $d['date'] ); ?>
		<div class="cce-me-card-body">
			<h3 class="cce-me-card-title"><a href="<?php echo esc_url( $d['url'] ); ?>"><?php echo esc_html( cce_myevents_title( $d ) ); ?></a></h3>
			<?php if ( $where ) : ?>
				<p class="cce-me-card-meta"><?php echo esc_html( $where ); ?></p>
			<?php endif; ?>
			<div class="cce-me-card-foot">
				<span class="cce-me-tag">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12l5 5 9-10" stroke-linecap="round" stroke-linejoin="round"/></svg>
					<?php esc_html_e( 'Checked in', 'club-connection-events' ); ?>
				</span>
			</div>
		</div>
	</article>
	<?php
}

/**
 * Styles, scoped to .cce-me.
 *
 * @return string
 */
function cce_myevents_styles() {
	return '<style id="cce-my-events-css">
.cce-me{--me-blue:#3b2f28;--me-gold:#b08d57;--me-ink:#1f2328;--me-muted:#5a6168;--me-line:#e6e8eb;max-width:920px;margin:0 auto;padding:8px 24px 64px;box-sizing:border-box;color:var(--me-ink);display:flex;flex-direction:column;gap:40px}
.cce-me *{box-sizing:border-box}
.cce-me a,.cce-me .cce-me-list-foot a,.cce-me .cce-me-who a{color:var(--me-blue);text-decoration:underline;text-underline-offset:2px}.cce-me .cce-me-card-title a,.cce-me .cce-me-btn,.cce-me .cce-me-ghost,.cce-me .cce-me-link,.cce-me .cce-me-going-card{text-decoration:none}
.cce-me-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:16px;padding-bottom:24px;border-bottom:1px solid var(--me-line)}
.cce-me-title{margin:0 0 6px;font-family:Walkester,"DM Serif Display",Georgia,serif;font-weight:400;font-size:40px;line-height:1.1;color:var(--me-blue)}
.cce-me-lede{margin:0;font-size:16px;color:var(--me-muted);max-width:520px}
.cce-me-btn{display:inline-flex;align-items:center;gap:8px;min-height:44px;padding:12px 22px;background:var(--me-gold);color:#2A2A01!important;text-decoration:none;font-size:13px;letter-spacing:2px;text-transform:uppercase;font-weight:600}
.cce-me-btn:hover{background:#f0ad2a}
.cce-me-section{display:flex;flex-direction:column;gap:16px}
.cce-me-section-head{display:flex;flex-wrap:wrap;align-items:baseline;justify-content:space-between;gap:12px}
.cce-me-section-head h2{margin:0;font-size:20px;font-weight:600;color:var(--me-ink)}
.cce-me-section-head span,.cce-me-note{font-size:14px;color:var(--me-muted);margin:0}
.cce-me-going{display:flex;gap:12px;overflow-x:auto;padding-bottom:4px}
.cce-me-going-item{flex:0 0 280px;display:flex;flex-direction:column;gap:6px}.cce-me-cancel{font-size:13px;padding:4px 2px;min-height:24px}
.cce-me-going-card{flex:1 1 auto;display:flex;border:1px solid var(--me-line);border-radius:10px;overflow:hidden;text-decoration:none;color:var(--me-ink)!important;background:#fff}
.cce-me-going-card:hover{border-color:var(--me-blue)}
.cce-me-going-body{display:flex;flex-direction:column;gap:2px;padding:14px 16px;min-width:0}
.cce-me-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.cce-me-card{display:flex;border:1px solid var(--me-line);border-radius:10px;overflow:hidden;background:#fff}
.cce-me-date{flex:0 0 88px;background:var(--me-blue);color:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:14px 8px}
.cce-me-date-mon{font-size:12px;letter-spacing:3px;color:var(--me-gold)}
.cce-me-date-day{font-family:Walkester,"DM Serif Display",Georgia,serif;font-size:36px;line-height:1.05}
.cce-me-date-yr{font-size:12px;color:#d6e6ef}
.cce-me-card-body{flex:1 1 auto;min-width:0;padding:16px 18px;display:flex;flex-direction:column;gap:6px}
.cce-me-card-title{margin:0;font-size:17px;font-weight:600;line-height:1.3}
.cce-me-card-title a{color:var(--me-ink);text-decoration:none}
.cce-me-card-title a:hover{color:var(--me-blue)}
.cce-me-card-meta{margin:0;font-size:14px;color:var(--me-muted)}
.cce-me-card-foot{display:flex;align-items:center;gap:10px;margin-top:4px}
.cce-me-tag{display:inline-flex;align-items:center;gap:6px;font-size:13px;color:#1d6b3a;background:#e8f4ec;padding:4px 10px;border-radius:999px}
.cce-me-who summary{cursor:pointer;font-size:14px;font-weight:500;color:var(--me-blue);padding:6px 0;min-height:32px}
.cce-me-who ul{margin:6px 0 0;padding:0;list-style:none;display:flex;flex-wrap:wrap;gap:6px}
.cce-me-who li{font-size:13px;background:#f1f3f5;border-radius:999px;padding:4px 10px}
.cce-me-who li a{text-decoration:none}
.cce-me-list{border:1px solid var(--me-line);border-radius:10px;overflow:hidden}
.cce-me-row{display:flex;flex-wrap:wrap;align-items:center;gap:16px;padding:14px 20px;border-bottom:1px solid #eef0f2}
.cce-me-row-when{flex:0 0 110px;font-size:14px;display:flex;flex-direction:column}
.cce-me-row-when span{color:var(--me-muted)}
.cce-me-row-what{flex:1 1 220px;min-width:0;font-size:16px;font-weight:600}
.cce-me-pill{font-size:13px;padding:4px 10px;border-radius:999px;background:#e7f0f6;color:var(--me-blue)}
.cce-me-pill.is-past{background:#f1f3f5;color:var(--me-muted)}
.cce-me-row-actions{display:flex;gap:8px}
.cce-me-ghost,.cce-me-link{display:inline-flex;align-items:center;min-height:44px;padding:0 14px;border-radius:8px;font-size:14px;text-decoration:none}
.cce-me-ghost{border:1px solid #cfd4d9;color:var(--me-ink)!important}
.cce-me-link{font-weight:500}
.cce-me-list-foot{padding:14px 20px;background:#fafbfc;font-size:14px;color:var(--me-muted)}
.cce-me-empty{text-align:center;padding:40px 0;font-size:16px}
@media (max-width:640px){.cce-me{padding:24px 16px 48px}.cce-me-title{font-size:32px}.cce-me-grid{grid-template-columns:minmax(0,1fr)}.cce-me-row-when{flex-basis:auto}}
</style>';
}
