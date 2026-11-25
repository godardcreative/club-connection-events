<?php
/**
 * [tlc_my_events]: a member's events, inside the community.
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
 * Edit links point at the page holding [tlc_event_form]:
 *   add_filter( 'tlc_events/submission_page_url', function () {
 *       return home_url( '/submit-an-event/' );
 *   } );
 *
 * @package TLC_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_shortcode( 'tlc_my_events', 'tlc_my_events_shortcode' );

/**
 * The shortcode.
 *
 * @return string
 */
function tlc_my_events_shortcode() {
	$form_page = trim( (string) apply_filters( 'tlc_events/submission_page_url', home_url( '/community-calendar/' ) ) );

	if ( ! is_user_logged_in() ) {
		$login_url = wp_login_url( get_permalink() );
		return tlc_myevents_styles() . '<div class="tlc-me"><p class="tlc-me-empty"><a href="' . esc_url( $login_url ) . '">' . esc_html__( 'Log in', 'tlc-events' ) . '</a> ' . esc_html__( 'to see the events you have attended and posted.', 'tlc-events' ) . '</p></div>';
	}

	$user_id = get_current_user_id();
	$today   = current_time( 'Y-m-d' );

	$going    = array();
	$attended = array();
	foreach ( tlc_events_attendance_for_user( $user_id ) as $row ) {
		$d = tlc_myevents_event( (int) $row->event_id );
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

	$posted = tlc_myevents_posted( $user_id );

	ob_start();
	echo tlc_myevents_styles(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS.
	?>
	<div class="tlc-me">
		<header class="tlc-me-head">
			<div>
				<p class="tlc-me-lede"><?php esc_html_e( "Gatherings you've shown up for, and the ones you've shared with the community.", 'tlc-events' ); ?></p>
			</div>
			<?php if ( $form_page ) : ?>
				<a class="tlc-me-btn" href="<?php echo esc_url( $form_page ); ?>">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
					<?php esc_html_e( 'Post an event', 'tlc-events' ); ?>
				</a>
			<?php endif; ?>
		</header>

		<?php if ( $going ) : ?>
			<section class="tlc-me-section" aria-labelledby="tlc-me-going">
				<div class="tlc-me-section-head">
					<h2 id="tlc-me-going"><?php esc_html_e( "You're going", 'tlc-events' ); ?></h2>
					<span><?php esc_html_e( 'From your RSVPs', 'tlc-events' ); ?></span>
				</div>
				<div class="tlc-me-going">
					<?php foreach ( $going as $item ) : ?>
						<?php tlc_myevents_going_card( $item['d'], $item['row'] ); ?>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

		<section class="tlc-me-section" aria-labelledby="tlc-me-attended">
			<div class="tlc-me-section-head">
				<h2 id="tlc-me-attended"><?php esc_html_e( "Events I've attended", 'tlc-events' ); ?></h2>
				<span><?php esc_html_e( 'Counted when you check in', 'tlc-events' ); ?></span>
			</div>
			<?php if ( $attended ) : ?>
				<div class="tlc-me-grid">
					<?php foreach ( $attended as $item ) : ?>
						<?php tlc_myevents_attended_card( $item['d'], $user_id ); ?>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<p class="tlc-me-note"><?php esc_html_e( 'Log in when you check in at a gathering and it will show up here.', 'tlc-events' ); ?></p>
			<?php endif; ?>
		</section>

		<section class="tlc-me-section" aria-labelledby="tlc-me-posted">
			<div class="tlc-me-section-head">
				<h2 id="tlc-me-posted"><?php esc_html_e( "Events I've posted", 'tlc-events' ); ?></h2>
				<span><?php esc_html_e( 'On the Community Calendar', 'tlc-events' ); ?></span>
			</div>
			<div class="tlc-me-list">
				<?php foreach ( $posted as $p ) : ?>
					<?php tlc_myevents_posted_row( $p, $form_page, $today ); ?>
				<?php endforeach; ?>
				<div class="tlc-me-list-foot">
					<?php if ( ! $posted ) : ?>
						<?php esc_html_e( "You haven't posted an event yet.", 'tlc-events' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'Hosting something founders would love?', 'tlc-events' ); ?>
					<?php endif; ?>
					<?php if ( $form_page ) : ?>
						<a href="<?php echo esc_url( $form_page ); ?>"><?php esc_html_e( 'Post it to the Community Calendar', 'tlc-events' ); ?></a>.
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
function tlc_myevents_event( $event_id ) {
	if ( 'tlc_occurrence' === get_post_type( $event_id ) ) {
		return tlc_events_occurrence_data( $event_id );
	}
	if ( 'event' === get_post_type( $event_id ) ) {
		return tlc_events_event_data( $event_id );
	}
	return null;
}

/**
 * Where an event happened, in a few words.
 *
 * @param array $d Event data.
 * @return string
 */
function tlc_myevents_where( array $d ) {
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
function tlc_myevents_date_block( $date ) {
	$ts = strtotime( $date . ' 12:00:00' );
	?>
	<div class="tlc-me-date" aria-hidden="true">
		<span class="tlc-me-date-mon"><?php echo esc_html( strtoupper( date_i18n( 'M', $ts ) ) ); ?></span>
		<span class="tlc-me-date-day"><?php echo esc_html( date_i18n( 'j', $ts ) ); ?></span>
		<span class="tlc-me-date-yr"><?php echo esc_html( date_i18n( 'Y', $ts ) ); ?></span>
	</div>
	<?php
}

/**
 * Display title of an event.
 *
 * @param array $d Event data.
 * @return string
 */
function tlc_myevents_title( array $d ) {
	$title = $d['series_title'] ? $d['series_title'] : $d['title'];
	return wp_specialchars_decode( html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ), ENT_QUOTES );
}

/**
 * One "You're going" card, with "Can't make it?" under RSVPs (not tickets).
 *
 * @param array       $d   Event data.
 * @param object|null $row Attendance row.
 */
function tlc_myevents_going_card( array $d, $row = null ) {
	$cancel = ( $row && (int) $row->rsvp_entry_id && ! (int) $row->order_id && function_exists( 'tlc_events_cancel_url' ) ) ? tlc_events_cancel_url( (int) $row->rsvp_entry_id, $row->email ) : '';
	$time  = $d['start'] ? date_i18n( 'g:i A', strtotime( '2000-01-01 ' . $d['start'] ) ) : '';
	$where = tlc_myevents_where( $d );
	?>
	<div class="tlc-me-going-item">
	<a class="tlc-me-going-card" href="<?php echo esc_url( $d['url'] ); ?>">
		<?php tlc_myevents_date_block( $d['date'] ); ?>
		<span class="tlc-me-going-body">
			<span class="tlc-me-card-title"><?php echo esc_html( tlc_myevents_title( $d ) ); ?></span>
			<span class="tlc-me-card-meta"><?php echo esc_html( date_i18n( 'l', strtotime( $d['date'] . ' 12:00:00' ) ) . ( $time ? ' · ' . $time : '' ) ); ?></span>
			<span class="tlc-me-card-meta"><?php echo esc_html( $where ? $where : __( 'Location announced soon', 'tlc-events' ) ); ?></span>
		</span>
	</a>
	<?php if ( $cancel ) : ?>
		<a class="tlc-me-cancel" href="<?php echo esc_url( $cancel ); ?>"><?php esc_html_e( "Can't make it?", 'tlc-events' ); ?></a>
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
function tlc_myevents_attended_card( array $d, $user_id ) {
	$where  = tlc_myevents_where( $d );
	$others = array();
	foreach ( tlc_events_attendance_for_event( $d['id'] ) as $r ) {
		if ( $r->checked_in_at && (int) $r->user_id !== (int) $user_id ) {
			$others[] = $r;
		}
	}
	?>
	<article class="tlc-me-card">
		<?php tlc_myevents_date_block( $d['date'] ); ?>
		<div class="tlc-me-card-body">
			<h3 class="tlc-me-card-title"><a href="<?php echo esc_url( $d['url'] ); ?>"><?php echo esc_html( tlc_myevents_title( $d ) ); ?></a></h3>
			<?php if ( $where ) : ?>
				<p class="tlc-me-card-meta"><?php echo esc_html( $where ); ?></p>
			<?php endif; ?>
			<div class="tlc-me-card-foot">
				<span class="tlc-me-tag">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12l5 5 9-10" stroke-linecap="round" stroke-linejoin="round"/></svg>
					<?php esc_html_e( 'Checked in', 'tlc-events' ); ?>
				</span>
			</div>
			<?php if ( $others ) : ?>
				<details class="tlc-me-who">
					<summary>
						<?php
						/* translators: %d: number of other people. */
						echo esc_html( sprintf( _n( 'Who was there (%d other)', 'Who was there (%d others)', count( $others ), 'tlc-events' ), count( $others ) ) );
						?>
					</summary>
					<ul>
						<?php foreach ( $others as $r ) : ?>
							<?php
							$name = $r->name ? $r->name : __( 'A guest', 'tlc-events' );
							$url  = $r->user_id ? TLC_Events_Fluent_Adapter::profile_url( (int) $r->user_id ) : '';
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
function tlc_myevents_posted( $user_id ) {
	$posts = get_posts(
		array(
			'post_type'          => 'event',
			'post_status'        => 'publish',
			'author'             => (int) $user_id,
			'posts_per_page'     => -1,
			'ignore_custom_sort' => true,
		)
	);
	$posts = array_values( array_filter( $posts, function ( $p ) { return ! tlc_events_is_series( $p->ID ); } ) );

	$today = current_time( 'Y-m-d' );
	usort(
		$posts,
		function ( $a, $b ) use ( $today ) {
			$da = tlc_events_normalize_date( tlc_myevents_field( $a->ID, 'event_date' ) );
			$db = tlc_events_normalize_date( tlc_myevents_field( $b->ID, 'event_date' ) );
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
 * @param string  $form_page Page holding [tlc_event_form].
 * @param string  $today     Y-m-d.
 */
function tlc_myevents_posted_row( $p, $form_page, $today ) {
	$id    = $p->ID;
	$date  = tlc_events_normalize_date( tlc_myevents_field( $id, 'event_date' ) );
	$time  = tlc_events_normalize_time( tlc_myevents_field( $id, 'event_time' ) );
	$link  = tlc_myevents_field( $id, 'ticket_link' );
	$view  = $link ? $link : get_permalink( $id );
	$past  = $date && $date < $today;

	$edit = '';
	$key  = get_post_meta( $id, 'tlc_edit_key', true );
	if ( $form_page && $key && ! $past ) {
		$edit = add_query_arg( array( 'tlc_edit_id' => $id, 'tlc_edit_key' => $key ), $form_page );
	}
	?>
	<div class="tlc-me-row">
		<div class="tlc-me-row-when">
			<strong><?php echo esc_html( $date ? date_i18n( 'D, M j', strtotime( $date . ' 12:00:00' ) ) : '' ); ?></strong>
			<?php if ( $time ) : ?>
				<span><?php echo esc_html( date_i18n( 'g:i A', strtotime( '2000-01-01 ' . $time ) ) ); ?></span>
			<?php endif; ?>
		</div>
		<div class="tlc-me-row-what"><?php echo esc_html( wp_specialchars_decode( get_the_title( $p ), ENT_QUOTES ) ); ?></div>
		<span class="tlc-me-pill<?php echo $past ? ' is-past' : ''; ?>"><?php echo $past ? esc_html__( 'Past', 'tlc-events' ) : esc_html__( 'Upcoming', 'tlc-events' ); ?></span>
		<div class="tlc-me-row-actions">
			<?php if ( $edit ) : ?>
				<a class="tlc-me-ghost" href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit', 'tlc-events' ); ?></a>
			<?php endif; ?>
			<a class="tlc-me-link" href="<?php echo esc_url( $view ); ?>"<?php echo $link ? ' target="_blank" rel="noopener"' : ''; ?>><?php esc_html_e( 'View', 'tlc-events' ); ?></a>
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
function tlc_myevents_field( $id, $key ) {
	if ( function_exists( 'get_field' ) ) {
		$val = get_field( $key, $id );
	} else {
		$val = get_post_meta( $id, $key, true );
	}
	return is_string( $val ) ? trim( $val ) : ( $val ? $val : '' );
}

/**
 * Styles, scoped to .tlc-me.
 *
 * @return string
 */
function tlc_myevents_styles() {
	return '<style id="tlc-my-events-css">
.tlc-me{--me-blue:#005E8C;--me-gold:#F9BE4A;--me-ink:#1f2328;--me-muted:#5a6168;--me-line:#e6e8eb;max-width:920px;margin:0 auto;padding:8px 24px 64px;box-sizing:border-box;color:var(--me-ink);display:flex;flex-direction:column;gap:40px}
.tlc-me *{box-sizing:border-box}
.tlc-me a,.tlc-me .tlc-me-list-foot a,.tlc-me .tlc-me-who a{color:var(--me-blue);text-decoration:underline;text-underline-offset:2px}.tlc-me .tlc-me-card-title a,.tlc-me .tlc-me-btn,.tlc-me .tlc-me-ghost,.tlc-me .tlc-me-link,.tlc-me .tlc-me-going-card{text-decoration:none}
.tlc-me-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:16px;padding-bottom:24px;border-bottom:1px solid var(--me-line)}
.tlc-me-title{margin:0 0 6px;font-family:Walkester,"DM Serif Display",Georgia,serif;font-weight:400;font-size:40px;line-height:1.1;color:var(--me-blue)}
.tlc-me-lede{margin:0;font-size:16px;color:var(--me-muted);max-width:520px}
.tlc-me-btn{display:inline-flex;align-items:center;gap:8px;min-height:44px;padding:12px 22px;background:var(--me-gold);color:#2A2A01!important;text-decoration:none;font-size:13px;letter-spacing:2px;text-transform:uppercase;font-weight:600}
.tlc-me-btn:hover{background:#f0ad2a}
.tlc-me-section{display:flex;flex-direction:column;gap:16px}
.tlc-me-section-head{display:flex;flex-wrap:wrap;align-items:baseline;justify-content:space-between;gap:12px}
.tlc-me-section-head h2{margin:0;font-size:20px;font-weight:600;color:var(--me-ink)}
.tlc-me-section-head span,.tlc-me-note{font-size:14px;color:var(--me-muted);margin:0}
.tlc-me-going{display:flex;gap:12px;overflow-x:auto;padding-bottom:4px}
.tlc-me-going-item{flex:0 0 280px;display:flex;flex-direction:column;gap:6px}.tlc-me-cancel{font-size:13px;padding:4px 2px;min-height:24px}
.tlc-me-going-card{flex:1 1 auto;display:flex;border:1px solid var(--me-line);border-radius:10px;overflow:hidden;text-decoration:none;color:var(--me-ink)!important;background:#fff}
.tlc-me-going-card:hover{border-color:var(--me-blue)}
.tlc-me-going-body{display:flex;flex-direction:column;gap:2px;padding:14px 16px;min-width:0}
.tlc-me-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.tlc-me-card{display:flex;border:1px solid var(--me-line);border-radius:10px;overflow:hidden;background:#fff}
.tlc-me-date{flex:0 0 88px;background:var(--me-blue);color:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:14px 8px}
.tlc-me-date-mon{font-size:12px;letter-spacing:3px;color:var(--me-gold)}
.tlc-me-date-day{font-family:Walkester,"DM Serif Display",Georgia,serif;font-size:36px;line-height:1.05}
.tlc-me-date-yr{font-size:12px;color:#d6e6ef}
.tlc-me-card-body{flex:1 1 auto;min-width:0;padding:16px 18px;display:flex;flex-direction:column;gap:6px}
.tlc-me-card-title{margin:0;font-size:17px;font-weight:600;line-height:1.3}
.tlc-me-card-title a{color:var(--me-ink);text-decoration:none}
.tlc-me-card-title a:hover{color:var(--me-blue)}
.tlc-me-card-meta{margin:0;font-size:14px;color:var(--me-muted)}
.tlc-me-card-foot{display:flex;align-items:center;gap:10px;margin-top:4px}
.tlc-me-tag{display:inline-flex;align-items:center;gap:6px;font-size:13px;color:#1d6b3a;background:#e8f4ec;padding:4px 10px;border-radius:999px}
.tlc-me-who summary{cursor:pointer;font-size:14px;font-weight:500;color:var(--me-blue);padding:6px 0;min-height:32px}
.tlc-me-who ul{margin:6px 0 0;padding:0;list-style:none;display:flex;flex-wrap:wrap;gap:6px}
.tlc-me-who li{font-size:13px;background:#f1f3f5;border-radius:999px;padding:4px 10px}
.tlc-me-who li a{text-decoration:none}
.tlc-me-list{border:1px solid var(--me-line);border-radius:10px;overflow:hidden}
.tlc-me-row{display:flex;flex-wrap:wrap;align-items:center;gap:16px;padding:14px 20px;border-bottom:1px solid #eef0f2}
.tlc-me-row-when{flex:0 0 110px;font-size:14px;display:flex;flex-direction:column}
.tlc-me-row-when span{color:var(--me-muted)}
.tlc-me-row-what{flex:1 1 220px;min-width:0;font-size:16px;font-weight:600}
.tlc-me-pill{font-size:13px;padding:4px 10px;border-radius:999px;background:#e7f0f6;color:var(--me-blue)}
.tlc-me-pill.is-past{background:#f1f3f5;color:var(--me-muted)}
.tlc-me-row-actions{display:flex;gap:8px}
.tlc-me-ghost,.tlc-me-link{display:inline-flex;align-items:center;min-height:44px;padding:0 14px;border-radius:8px;font-size:14px;text-decoration:none}
.tlc-me-ghost{border:1px solid #cfd4d9;color:var(--me-ink)!important}
.tlc-me-link{font-weight:500}
.tlc-me-list-foot{padding:14px 20px;background:#fafbfc;font-size:14px;color:var(--me-muted)}
.tlc-me-empty{text-align:center;padding:40px 0;font-size:16px}
@media (max-width:640px){.tlc-me{padding:24px 16px 48px}.tlc-me-title{font-size:32px}.tlc-me-grid{grid-template-columns:minmax(0,1fr)}.tlc-me-row-when{flex-basis:auto}}
</style>';
}
