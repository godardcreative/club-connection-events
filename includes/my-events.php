<?php
/**
 * [cce_my_events]: a member's events, inside the community.
 *
 * Three parts, read from the attendance table (attendance.php) and the
 * member's own community-calendar submissions:
 *
 *   You're going          upcoming dates she has RSVPed to
 *   Events I've attended  dates she checked in at, each with "Who was there"
 *   Events I've posted    events she submitted, with View and private Edit links
 *
 * The page holding it (/my-events/) uses the FluentCommunity Frame template so
 * it sits inside the community header and sidebar. "Who was there" lists other
 * members' names, so it renders only for logged-in visitors, like the page.
 *
 * Edit links point at the page holding [cce_event_form]:
 *   add_filter( 'cce_events/submission_page_url', function () {
 *       return home_url( '/submit-an-event/' );
 *   } );
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_shortcode( 'cce_my_events', 'cce_my_events_shortcode' );

/**
 * The shortcode.
 *
 * @return string
 */
function cce_my_events_shortcode() {
	$form_page = trim( (string) apply_filters( 'cce_events/submission_page_url', home_url( '/community-calendar/' ) ) );

	if ( ! is_user_logged_in() ) {
		$login_url = wp_login_url( get_permalink() );
		return cce_myevents_styles() . '<div class="cce-me"><p class="cce-me-empty"><a href="' . esc_url( $login_url ) . '">' . esc_html__( 'Log in', 'club-connection-events' ) . '</a> ' . esc_html__( 'to see the events you have attended and posted.', 'club-connection-events' ) . '</p></div>';
	}

	$user_id = get_current_user_id();
	$today   = current_time( 'Y-m-d' );

	$going    = array();
	$attended = array();
	foreach ( cce_events_attendance_for_user( $user_id ) as $row ) {
		$d = cce_myevents_event( (int) $row->event_id );
		if ( ! $d ) {
			continue;
		}
		if ( $row->checked_in_at ) {
			$attended[] = array( 'd' => $d, 'row' => $row );
		} elseif ( $row->rsvp_at && $d['date'] >= $today && 'cancelled' !== $d['status'] ) {
			$going[] = array( 'd' => $d, 'row' => $row );
		}
	}
	usort( $going, function ( $a, $b ) { return strcmp( $a['d']['date'] . $a['d']['start'], $b['d']['date'] . $b['d']['start'] ); } );
	usort( $attended, function ( $a, $b ) { return strcmp( $b['d']['date'], $a['d']['date'] ); } );

	$posted = cce_myevents_posted( $user_id );

	ob_start();
	echo cce_myevents_styles(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS.
	?>
	<div class="cce-me">
		<header class="cce-me-head">
			<div>
				<p class="cce-me-lede"><?php esc_html_e( "Gatherings you've shown up for, and the ones you've shared with the community.", 'club-connection-events' ); ?></p>
			</div>
			<?php if ( $form_page ) : ?>
				<a class="cce-me-btn" href="<?php echo esc_url( $form_page ); ?>">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
					<?php esc_html_e( 'Post an event', 'club-connection-events' ); ?>
				</a>
			<?php endif; ?>
		</header>

		<?php if ( $going ) : ?>
			<section class="cce-me-section" aria-labelledby="cce-me-going">
				<div class="cce-me-section-head">
					<h2 id="cce-me-going"><?php esc_html_e( "You're going", 'club-connection-events' ); ?></h2>
					<span><?php esc_html_e( 'From your RSVPs', 'club-connection-events' ); ?></span>
				</div>
				<div class="cce-me-going">
					<?php foreach ( $going as $item ) : ?>
						<?php cce_myevents_going_card( $item['d'], $item['row'] ); ?>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

		<section class="cce-me-section" aria-labelledby="cce-me-attended">
			<div class="cce-me-section-head">
				<h2 id="cce-me-attended"><?php esc_html_e( "Events I've attended", 'club-connection-events' ); ?></h2>
				<span><?php esc_html_e( 'Counted when you check in', 'club-connection-events' ); ?></span>
			</div>
			<?php if ( $attended ) : ?>
				<div class="cce-me-grid">
					<?php foreach ( $attended as $item ) : ?>
						<?php cce_myevents_attended_card( $item['d'], $user_id ); ?>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<p class="cce-me-note"><?php esc_html_e( 'Log in when you check in at a gathering and it will show up here.', 'club-connection-events' ); ?></p>
			<?php endif; ?>
		</section>

		<section class="cce-me-section" aria-labelledby="cce-me-posted">
			<div class="cce-me-section-head">
				<h2 id="cce-me-posted"><?php esc_html_e( "Events I've posted", 'club-connection-events' ); ?></h2>
				<span><?php esc_html_e( 'On the Community Calendar', 'club-connection-events' ); ?></span>
			</div>
			<div class="cce-me-list">
				<?php foreach ( $posted as $p ) : ?>
					<?php cce_myevents_posted_row( $p, $form_page, $today ); ?>
				<?php endforeach; ?>
				<div class="cce-me-list-foot">
					<?php if ( ! $posted ) : ?>
						<?php esc_html_e( "You haven't posted an event yet.", 'club-connection-events' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'Hosting something founders would love?', 'club-connection-events' ); ?>
					<?php endif; ?>
					<?php if ( $form_page ) : ?>
						<a href="<?php echo esc_url( $form_page ); ?>"><?php esc_html_e( 'Post it to the Community Calendar', 'club-connection-events' ); ?></a>.
					<?php endif; ?>
				</div>
			</div>
		</section>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Event data for an attendance row: an Event Date or a one-off event.
 *
 * @param int $event_id Event ID.
 * @return array|null
 */
function cce_myevents_event( $event_id ) {
	if ( 'cce_event_date' === get_post_type( $event_id ) ) {
		return cce_events_occurrence_data( $event_id );
	}
	if ( 'cce_event' === get_post_type( $event_id ) ) {
		return cce_events_event_data( $event_id );
	}
	return null;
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
 * @param array       $d   Event data.
 * @param object|null $row Attendance row.
 */
function cce_myevents_going_card( array $d, $row = null ) {
	$cancel = ( $row && (int) $row->rsvp_entry_id && ! (int) $row->order_id && function_exists( 'cce_events_cancel_url' ) ) ? cce_events_cancel_url( (int) $row->rsvp_entry_id, $row->email ) : '';
	$time  = $d['start'] ? date_i18n( 'g:i A', strtotime( '2000-01-01 ' . $d['start'] ) ) : '';
	$where = cce_myevents_where( $d );
	?>
	<div class="cce-me-going-item">
	<a class="cce-me-going-card" href="<?php echo esc_url( $d['url'] ); ?>">
		<?php cce_myevents_date_block( $d['date'] ); ?>
		<span class="cce-me-going-body">
			<span class="cce-me-card-title"><?php echo esc_html( cce_myevents_title( $d ) ); ?></span>
			<span class="cce-me-card-meta"><?php echo esc_html( date_i18n( 'l', strtotime( $d['date'] . ' 12:00:00' ) ) . ( $time ? ' · ' . $time : '' ) ); ?></span>
			<span class="cce-me-card-meta"><?php echo esc_html( $where ? $where : __( 'Location announced soon', 'club-connection-events' ) ); ?></span>
		</span>
	</a>
	<?php if ( $cancel ) : ?>
		<a class="cce-me-cancel" href="<?php echo esc_url( $cancel ); ?>"><?php esc_html_e( "Can't make it?", 'club-connection-events' ); ?></a>
	<?php endif; ?>
	</div>
	<?php
}

/**
 * One attended card, with "Who was there".
 *
 * @param array $d       Event data.
 * @param int   $user_id The viewer.
 */
function cce_myevents_attended_card( array $d, $user_id ) {
	$where  = cce_myevents_where( $d );
	$others = array();
	foreach ( cce_events_attendance_for_event( $d['id'] ) as $r ) {
		if ( $r->checked_in_at && (int) $r->user_id !== (int) $user_id ) {
			$others[] = $r;
		}
	}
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
			<?php if ( $others ) : ?>
				<details class="cce-me-who">
					<summary>
						<?php
						/* translators: %d: number of other people. */
						echo esc_html( sprintf( _n( 'Who was there (%d other)', 'Who was there (%d others)', count( $others ), 'club-connection-events' ), count( $others ) ) );
						?>
					</summary>
					<ul>
						<?php foreach ( $others as $r ) : ?>
							<?php
							$name = $r->name ? $r->name : __( 'A guest', 'club-connection-events' );
							$url  = $r->user_id ? CCE_Events_Fluent_Adapter::profile_url( (int) $r->user_id ) : '';
							?>
							<li>
								<?php if ( $url ) : ?>
									<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $name ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $name ); ?>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endif; ?>
		</div>
	</article>
	<?php
}

/**
 * The member's own community-calendar events, soonest upcoming first, then past.
 *
 * @param int $user_id User ID.
 * @return WP_Post[]
 */
function cce_myevents_posted( $user_id ) {
	$posts = get_posts(
		array(
			'post_type'          => 'cce_event',
			'post_status'        => 'publish',
			'author'             => (int) $user_id,
			'posts_per_page'     => -1,
			'ignore_custom_sort' => true,
		)
	);
	$posts = array_values( array_filter( $posts, function ( $p ) { return ! cce_events_is_series( $p->ID ); } ) );

	$today = current_time( 'Y-m-d' );
	usort(
		$posts,
		function ( $a, $b ) use ( $today ) {
			$da = cce_events_normalize_date( cce_myevents_field( $a->ID, 'event_date' ) );
			$db = cce_events_normalize_date( cce_myevents_field( $b->ID, 'event_date' ) );
			$pa = $da < $today;
			$pb = $db < $today;
			if ( $pa !== $pb ) {
				return $pa ? 1 : -1;
			}
			return $pa ? strcmp( $db, $da ) : strcmp( $da, $db );
		}
	);
	return $posts;
}

/**
 * One posted-event row.
 *
 * @param WP_Post $p         Event.
 * @param string  $form_page Page holding [cce_event_form].
 * @param string  $today     Y-m-d.
 */
function cce_myevents_posted_row( $p, $form_page, $today ) {
	$id    = $p->ID;
	$date  = cce_events_normalize_date( cce_myevents_field( $id, 'event_date' ) );
	$time  = cce_events_normalize_time( cce_myevents_field( $id, 'event_time' ) );
	$link  = cce_myevents_field( $id, 'ticket_link' );
	$view  = $link ? $link : get_permalink( $id );
	$past  = $date && $date < $today;

	$edit = '';
	$key  = get_post_meta( $id, 'cce_edit_key', true );
	if ( $form_page && $key && ! $past ) {
		$edit = add_query_arg( array( 'cce_edit_id' => $id, 'cce_edit_key' => $key ), $form_page );
	}
	?>
	<div class="cce-me-row">
		<div class="cce-me-row-when">
			<strong><?php echo esc_html( $date ? date_i18n( 'D, M j', strtotime( $date . ' 12:00:00' ) ) : '' ); ?></strong>
			<?php if ( $time ) : ?>
				<span><?php echo esc_html( date_i18n( 'g:i A', strtotime( '2000-01-01 ' . $time ) ) ); ?></span>
			<?php endif; ?>
		</div>
		<div class="cce-me-row-what"><?php echo esc_html( wp_specialchars_decode( get_the_title( $p ), ENT_QUOTES ) ); ?></div>
		<span class="cce-me-pill<?php echo $past ? ' is-past' : ''; ?>"><?php echo $past ? esc_html__( 'Past', 'club-connection-events' ) : esc_html__( 'Upcoming', 'club-connection-events' ); ?></span>
		<div class="cce-me-row-actions">
			<?php if ( $edit ) : ?>
				<a class="cce-me-ghost" href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit', 'club-connection-events' ); ?></a>
			<?php endif; ?>
			<a class="cce-me-link" href="<?php echo esc_url( $view ); ?>"<?php echo $link ? ' target="_blank" rel="noopener"' : ''; ?>><?php esc_html_e( 'View', 'club-connection-events' ); ?></a>
		</div>
	</div>
	<?php
}

/**
 * Read an event field via ACF when available, falling back to post meta.
 *
 * @param int    $id  Post ID.
 * @param string $key Field.
 * @return mixed
 */
function cce_myevents_field( $id, $key ) {
	if ( function_exists( 'get_field' ) ) {
		$val = get_field( $key, $id );
	} else {
		$val = get_post_meta( $id, $key, true );
	}
	return is_string( $val ) ? trim( $val ) : ( $val ? $val : '' );
}

/**
 * Styles, scoped to .cce-me.
 *
 * @return string
 */
function cce_myevents_styles() {
	return '<style id="cce-my-events-css">
.cce-me{--me-blue:#005E8C;--me-gold:#F9BE4A;--me-ink:#1f2328;--me-muted:#5a6168;--me-line:#e6e8eb;max-width:920px;margin:0 auto;padding:8px 24px 64px;box-sizing:border-box;color:var(--me-ink);display:flex;flex-direction:column;gap:40px}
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
