<?php
/**
 * The door list: who is coming to one Event Date, and who has arrived.
 *
 * Events > Door List. One row per attendance row: a checkbox, the name (with
 * any guests riding on it), a club badge, how many people, and whether it is
 * an RSVP or a paid ticket. Sorted by last name.
 *
 * Two ways to use it:
 *
 *   Tablet   Tick the box as people arrive. Each tick saves on its own, so
 *            two devices at the door stay in step on reload. Add walk-ins at
 *            the bottom.
 *   Paper    Print, or Print > Save as PDF. The print layout follows Club
 *            Connection Pro's pickup sign-in sheet: dark header row, banded
 *            rows, an empty box to tick by hand.
 *
 * Who can open it: anyone with edit_others_posts (Editors, Shop Managers,
 * Administrators), changeable with the cce_events_door_cap filter. Guest
 * emails are on this screen, so it is never public.
 *
 * Club badges read Club Connection Pro at the moment the list loads, so a
 * member who renewed this morning shows their current tier.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Capability needed for the door list.
 *
 * @return string
 */
function cce_events_door_cap() {
	return (string) apply_filters( 'cce_events_door_cap', 'edit_others_posts' );
}

/**
 * URL of the door list, for one Event Date or the default (the next one).
 *
 * @param int $occ_id Event Date ID.
 * @return string
 */
function cce_events_door_list_url( $occ_id = 0 ) {
	$args = array(
		'post_type' => 'cce_event',
		'page'      => 'cce-door-list',
	);
	if ( $occ_id ) {
		$args['date'] = absint( $occ_id );
	}
	return add_query_arg( $args, admin_url( 'edit.php' ) );
}

/**
 * Add Events > Door List.
 */
function cce_events_door_menu() {
	add_submenu_page(
		'edit.php?post_type=cce_event',
		__( 'Door List', 'club-connection-events' ),
		__( 'Door List', 'club-connection-events' ),
		cce_events_door_cap(),
		'cce-door-list',
		'cce_events_door_page'
	);
}
add_action( 'admin_menu', 'cce_events_door_menu' );

/**
 * "Door list" link on each row of Events > Event Dates.
 *
 * @param array   $actions Row actions.
 * @param WP_Post $post    Post.
 * @return array
 */
function cce_events_door_row_action( $actions, $post ) {
	if ( 'cce_event_date' === $post->post_type && current_user_can( cce_events_door_cap() ) ) {
		$actions['cce_door'] = '<a href="' . esc_url( cce_events_door_list_url( $post->ID ) ) . '">' . esc_html__( 'Door list', 'club-connection-events' ) . '</a>';
	}
	return $actions;
}
add_filter( 'post_row_actions', 'cce_events_door_row_action', 10, 2 );

/**
 * Event Dates to pick from: the last two weeks and everything ahead.
 *
 * @return array[] Event Date data, soonest first.
 */
function cce_events_door_dates() {
	$ids   = get_posts(
		array(
			'post_type'          => 'cce_event_date',
			'post_status'        => 'publish',
			'posts_per_page'     => 60,
			'fields'             => 'ids',
			'ignore_custom_sort' => true,
			'meta_key'           => 'cce_occ_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'orderby'            => 'meta_value',
			'order'              => 'ASC',
			'meta_query'         => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => 'cce_occ_date',
					'value'   => wp_date( 'Ymd', time() - 14 * DAY_IN_SECONDS ),
					'compare' => '>=',
				),
			),
		)
	);
	$dates = array();
	foreach ( $ids as $id ) {
		$d = cce_events_occurrence_data( $id );
		if ( $d ) {
			$dates[] = $d;
		}
	}
	return $dates;
}

/**
 * The date to open when none is chosen: today's, else the next one ahead,
 * else the most recent.
 *
 * @param array[] $dates From cce_events_door_dates().
 * @return int Event Date ID, 0 when there are none.
 */
function cce_events_door_default( array $dates ) {
	$today = current_time( 'Y-m-d' );
	foreach ( $dates as $d ) {
		if ( $d['date'] >= $today ) {
			return (int) $d['id'];
		}
	}
	return $dates ? (int) $dates[ count( $dates ) - 1 ]['id'] : 0;
}

/**
 * Is this a stand-in address for a walk-in who gave none?
 *
 * @param string $email Email.
 * @return bool
 */
function cce_events_door_is_placeholder( $email ) {
	return (bool) preg_match( '/@walk-in\.invalid$/', (string) $email );
}

/**
 * Sort key: last name, then first.
 *
 * @param string $name Full name.
 * @return string
 */
function cce_events_door_sort_key( $name ) {
	$parts = preg_split( '/\s+/', trim( (string) $name ) );
	if ( ! $parts || '' === $parts[0] ) {
		return 'zzz';
	}
	$last = array_pop( $parts );
	return strtolower( $last . ' ' . implode( ' ', $parts ) );
}

/**
 * Rows for the list: everyone with a live RSVP or ticket, anyone checked
 * in, and every walk-in, by last name.
 *
 * @param int $occ_id Event Date ID.
 * @return array[] Each: row, club, name, guests, party, ticket, here.
 */
function cce_events_door_rows( $occ_id ) {
	$out = array();
	foreach ( cce_events_attendance_for_event( $occ_id ) as $row ) {
		// Cancelled RSVPs and released tickets drop off. Walk-ins stay even when
		// unticked, since a mis-tap should not make someone vanish.
		if ( null === $row->rsvp_at && null === $row->checked_in_at && 'door' !== $row->source ) {
			continue;
		}
		$out[] = array(
			'row'    => $row,
			'club'   => cce_events_club_member( (int) $row->user_id ),
			'name'   => $row->name ? (string) $row->name : (string) $row->email,
			'guests' => (string) $row->guest_names,
			'party'  => max( 1, (int) $row->party ),
			'ticket' => (int) $row->order_id,
			'here'   => null !== $row->checked_in_at,
		);
	}
	usort(
		$out,
		function ( $a, $b ) {
			return strcmp( cce_events_door_sort_key( $a['name'] ), cce_events_door_sort_key( $b['name'] ) );
		}
	);
	return $out;
}

/**
 * Render the door list screen.
 */
function cce_events_door_page() {
	if ( ! current_user_can( cce_events_door_cap() ) ) {
		wp_die( esc_html__( 'You do not have permission to view this page.', 'club-connection-events' ) );
	}

	$dates  = cce_events_door_dates();
	$occ_id = isset( $_GET['date'] ) ? absint( $_GET['date'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen.
	$d      = $occ_id ? cce_events_occurrence_data( $occ_id ) : null;
	if ( ! $d ) {
		$occ_id = cce_events_door_default( $dates );
		$d      = $occ_id ? cce_events_occurrence_data( $occ_id ) : null;
	}
	$notice = isset( $_GET['cce_door'] ) ? sanitize_key( wp_unslash( $_GET['cce_door'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.

	echo '<div class="wrap cce-door">';
	cce_events_door_styles();
	echo '<h1 class="cce-door-noprint">' . esc_html__( 'Door List', 'club-connection-events' ) . '</h1>';

	if ( ! $d ) {
		echo '<p class="cce-door-empty">' . esc_html__( 'No Event Dates yet. Add one under Events > Event Dates and it shows up here.', 'club-connection-events' ) . '</p></div>';
		return;
	}

	$notes = array(
		'added'     => __( 'Walk-in added and checked in.', 'club-connection-events' ),
		'cancelled' => __( 'RSVP cancelled.', 'club-connection-events' ),
		'invalid'   => __( 'Add a name for the walk-in.', 'club-connection-events' ),
		'ticket'    => __( 'That spot is a paid ticket. Refund the order in WooCommerce to release it.', 'club-connection-events' ),
	);
	if ( isset( $notes[ $notice ] ) ) {
		echo '<div class="notice notice-info is-dismissible cce-door-noprint"><p>' . esc_html( $notes[ $notice ] ) . '</p></div>';
	}

	// Picker and actions.
	echo '<form method="get" class="cce-door-bar cce-door-noprint">';
	echo '<input type="hidden" name="post_type" value="cce_event"><input type="hidden" name="page" value="cce-door-list">';
	echo '<select name="date" onchange="this.form.submit()">';
	foreach ( $dates as $opt ) {
		echo '<option value="' . (int) $opt['id'] . '"' . selected( (int) $opt['id'], (int) $d['id'], false ) . '>' . esc_html( cce_events_format_date( $opt['date'] ) . ' · ' . wp_specialchars_decode( $opt['series_title'], ENT_QUOTES ) ) . '</option>';
	}
	echo '</select> ';
	echo '<noscript><button class="button">' . esc_html__( 'Show', 'club-connection-events' ) . '</button></noscript>';
	echo '<span class="cce-door-actions"><button type="button" class="button button-primary" onclick="window.print()">' . esc_html__( 'Print or save as PDF', 'club-connection-events' ) . '</button></span>';
	echo '</form>';

	$rows    = cce_events_door_rows( (int) $d['id'] );
	$people  = 0;
	$arrived = 0;
	foreach ( $rows as $r ) {
		$people += $r['party'];
		if ( $r['here'] ) {
			$arrived += $r['party'];
		}
	}
	$time  = cce_events_format_time_range( $d['start'], $d['end'] );
	$where = $d['host'] ? $d['host']['name'] : '';

	echo '<div class="cce-door-head"><div>';
	echo '<h2 class="cce-door-title">' . esc_html( wp_specialchars_decode( $d['series_title'], ENT_QUOTES ) . ( $d['theme'] ? ' · ' . $d['theme'] : '' ) ) . '</h2>';
	echo '<p class="cce-door-sub">' . esc_html( implode( ' · ', array_filter( array( cce_events_format_date( $d['date'] ), $time, $where ) ) ) ) . '</p>';
	echo '</div><div class="cce-door-count" data-cce-count>';
	/* translators: 1: people checked in, 2: people expected. */
	echo '<span data-cce-arrived>' . (int) $arrived . '</span> ' . esc_html( sprintf( __( 'of %d here', 'club-connection-events' ), $people ) );
	echo '</div></div>';

	if ( ! $rows ) {
		echo '<p class="cce-door-empty">' . esc_html__( 'Nobody on the list for this date yet.', 'club-connection-events' ) . '</p>';
	} else {
		echo '<table class="cce-door-table"><thead><tr>';
		echo '<th class="box">' . esc_html__( 'Here', 'club-connection-events' ) . '</th>';
		echo '<th class="l who">' . esc_html__( 'Name', 'club-connection-events' ) . '</th>';
		echo '<th>' . esc_html__( 'Club', 'club-connection-events' ) . '</th>';
		echo '<th>' . esc_html__( 'People', 'club-connection-events' ) . '</th>';
		echo '<th>' . esc_html__( 'Booked', 'club-connection-events' ) . '</th>';
		echo '<th class="l w-wide">' . esc_html__( 'Notes', 'club-connection-events' ) . '</th>';
		echo '<th class="cce-door-noprint"></th>';
		echo '</tr></thead><tbody>';

		foreach ( $rows as $r ) {
			$row = $r['row'];
			$cb  = 'cce-door-' . (int) $row->id;
			echo '<tr class="' . ( $r['here'] ? 'is-here' : '' ) . '">';

			echo '<td class="box"><label class="cce-door-noprint" for="' . esc_attr( $cb ) . '"><input type="checkbox" id="' . esc_attr( $cb ) . '" data-cce-row="' . (int) $row->id . '" data-cce-party="' . (int) $r['party'] . '"' . checked( $r['here'], true, false ) . '><span class="screen-reader-text">' . esc_html__( 'Checked in', 'club-connection-events' ) . '</span></label><span class="cce-door-printbox' . ( $r['here'] ? ' is-on' : '' ) . '"></span></td>';

			echo '<td class="l who"><div class="nm">' . esc_html( $r['name'] ) . '</div>';
			if ( '' !== $r['guests'] ) {
				echo '<div class="ad">' . esc_html( 0 === strpos( $r['guests'], __( 'Guest of', 'club-connection-events' ) ) ? $r['guests'] : sprintf( /* translators: %s: guest names. */ __( 'With %s', 'club-connection-events' ), $r['guests'] ) ) . '</div>';
			}
			if ( ! cce_events_door_is_placeholder( $row->email ) ) {
				echo '<div class="ad cce-door-email">' . esc_html( $row->email ) . '</div>';
			}
			echo '</td>';

			echo '<td>';
			if ( 'none' !== $r['club']['status'] ) {
				echo '<span class="cce-door-badge' . ( 'paused' === $r['club']['status'] ? ' is-paused' : '' ) . '">' . esc_html( $r['club']['tier_name'] ) . '</span>';
				if ( 'paused' === $r['club']['status'] ) {
					echo '<div class="ad">' . esc_html__( 'paused', 'club-connection-events' ) . '</div>';
				}
			} else {
				echo '&ndash;';
			}
			echo '</td>';

			echo '<td class="tot">' . (int) $r['party'] . '</td>';

			echo '<td>';
			if ( $r['ticket'] ) {
				$order = function_exists( 'wc_get_order' ) ? wc_get_order( $r['ticket'] ) : null;
				$url   = $order ? $order->get_edit_order_url() : '';
				/* translators: %d: order number. */
				$label = sprintf( __( 'Ticket #%d', 'club-connection-events' ), $r['ticket'] );
				echo $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>' : esc_html( $label );
			} elseif ( 'door' === $row->source ) {
				esc_html_e( 'Walk-in', 'club-connection-events' );
			} else {
				esc_html_e( 'RSVP', 'club-connection-events' );
			}
			echo '</td>';

			echo '<td class="write"></td>';

			echo '<td class="cce-door-noprint">';
			if ( ! $r['ticket'] && ! $r['here'] && null !== $row->rsvp_at ) {
				$cancel = wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'cce_door_cancel',
							'row'    => (int) $row->id,
						),
						admin_url( 'admin-post.php' )
					),
					'cce_door_cancel_' . (int) $row->id
				);
				echo '<a class="cce-door-cancel" href="' . esc_url( $cancel ) . '" onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Cancel this RSVP?', 'club-connection-events' ) ) ) . ')">' . esc_html__( 'Cancel', 'club-connection-events' ) . '</a>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	// Walk-in.
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cce-door-walkin cce-door-noprint">';
	echo '<input type="hidden" name="action" value="cce_door_walkin"><input type="hidden" name="date" value="' . (int) $d['id'] . '">';
	wp_nonce_field( 'cce_door_walkin_' . (int) $d['id'] );
	echo '<strong>' . esc_html__( 'Walk-in', 'club-connection-events' ) . '</strong> ';
	echo '<label>' . esc_html__( 'Name', 'club-connection-events' ) . ' <input type="text" name="name" required maxlength="120"></label> ';
	echo '<label>' . esc_html__( 'Email (optional)', 'club-connection-events' ) . ' <input type="email" name="email" maxlength="190"></label> ';
	echo '<label>' . esc_html__( 'People', 'club-connection-events' ) . ' <input type="number" name="party" value="1" min="1" max="20" style="width:4em"></label> ';
	submit_button( __( 'Add and check in', 'club-connection-events' ), 'secondary', '', false );
	echo '</form>';

	/* translators: %d: people. */
	echo '<p class="cce-door-foot">' . esc_html( sprintf( _n( '%d person expected.', '%d people expected.', $people, 'club-connection-events' ), $people ) . ' ' . __( 'Tick the box as each party arrives. Sorted by last name.', 'club-connection-events' ) ) . '</p>';
	echo '</div>';

	cce_events_door_script();
}

/**
 * Tick-to-save. Each box posts on its own and rolls back if the save fails.
 */
function cce_events_door_script() {
	$nonce = wp_create_nonce( 'cce_door_toggle' );
	?>
	<script>
	(function () {
		var url = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, nonce = <?php echo wp_json_encode( $nonce ); ?>;
		var arrived = document.querySelector('[data-cce-arrived]');
		function recount() {
			var n = 0;
			document.querySelectorAll('[data-cce-row]').forEach(function (b) { if (b.checked) { n += parseInt(b.getAttribute('data-cce-party'), 10) || 1; } });
			if (arrived) { arrived.textContent = n; }
		}
		document.querySelectorAll('[data-cce-row]').forEach(function (box) {
			box.addEventListener('change', function () {
				var on = box.checked, tr = box.closest('tr');
				tr.classList.toggle('is-here', on);
				tr.querySelector('.cce-door-printbox').classList.toggle('is-on', on);
				recount();
				var body = new FormData();
				body.append('action', 'cce_door_toggle');
				body.append('_ajax_nonce', nonce);
				body.append('row', box.getAttribute('data-cce-row'));
				body.append('on', on ? '1' : '0');
				fetch(url, { method: 'POST', credentials: 'same-origin', body: body })
					.then(function (r) { return r.json(); })
					.then(function (j) { if (!j || !j.success) { throw new Error('save'); } })
					.catch(function () {
						box.checked = !on;
						tr.classList.toggle('is-here', !on);
						tr.querySelector('.cce-door-printbox').classList.toggle('is-on', !on);
						recount();
						alert(<?php echo wp_json_encode( __( 'That check-in did not save. Check the connection and tick it again.', 'club-connection-events' ) ); ?>);
					});
			});
		});
	})();
	</script>
	<?php
}

/**
 * AJAX: check a row in or out.
 */
function cce_events_door_toggle() {
	check_ajax_referer( 'cce_door_toggle' );
	if ( ! current_user_can( cce_events_door_cap() ) ) {
		wp_send_json_error( null, 403 );
	}
	$id  = isset( $_POST['row'] ) ? absint( $_POST['row'] ) : 0;
	$on  = ! empty( $_POST['on'] );
	$row = $id ? cce_events_attendance_get( $id ) : null;
	if ( ! $row ) {
		wp_send_json_error( null, 404 );
	}
	wp_send_json_success( array( 'saved' => cce_events_attendance_set_checked_in( $id, $on ) ) );
}
add_action( 'wp_ajax_cce_door_toggle', 'cce_events_door_toggle' );

/**
 * Cancel an RSVP from the door list.
 */
function cce_events_door_cancel() {
	$id = isset( $_GET['row'] ) ? absint( $_GET['row'] ) : 0;
	check_admin_referer( 'cce_door_cancel_' . $id );
	if ( ! current_user_can( cce_events_door_cap() ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'club-connection-events' ) );
	}
	$row    = cce_events_attendance_get( $id );
	$result = $row ? cce_events_cancel_rsvp( $id, array( 'by' => 'admin' ) ) : new WP_Error( 'missing' );
	$state  = is_wp_error( $result ) ? ( 'cce_cancel_ticket' === $result->get_error_code() ? 'ticket' : 'invalid' ) : 'cancelled';
	wp_safe_redirect( add_query_arg( 'cce_door', $state, cce_events_door_list_url( $row ? (int) $row->event_id : 0 ) ) );
	exit;
}
add_action( 'admin_post_cce_door_cancel', 'cce_events_door_cancel' );

/**
 * Add a walk-in and check them in.
 */
function cce_events_door_walkin() {
	$occ_id = isset( $_POST['date'] ) ? absint( $_POST['date'] ) : 0;
	check_admin_referer( 'cce_door_walkin_' . $occ_id );
	if ( ! current_user_can( cce_events_door_cap() ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'club-connection-events' ) );
	}
	$name  = isset( $_POST['name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['name'] ) ) ) : '';
	$email = isset( $_POST['email'] ) ? strtolower( sanitize_email( wp_unslash( $_POST['email'] ) ) ) : '';
	$party = isset( $_POST['party'] ) ? min( 20, max( 1, absint( $_POST['party'] ) ) ) : 1;
	$state = 'invalid';

	if ( '' !== $name && cce_events_occurrence_data( $occ_id ) ) {
		if ( ! is_email( $email ) ) {
			$email = 'walkin-' . wp_generate_password( 10, false, false ) . '@walk-in.invalid';
		}
		$id    = cce_events_attendance_record(
			$occ_id,
			array(
				'type'   => 'checkin',
				'email'  => $email,
				'name'   => $name,
				'party'  => $party,
				'source' => 'door',
			)
		);
		$state = $id ? 'added' : 'invalid';
	}
	wp_safe_redirect( add_query_arg( 'cce_door', $state, cce_events_door_list_url( $occ_id ) ) );
	exit;
}
add_action( 'admin_post_cce_door_walkin', 'cce_events_door_walkin' );

/**
 * Screen and print styles, after Club Connection Pro's pickup sign-in sheet.
 */
function cce_events_door_styles() {
	?>
	<style>
		.cce-door-bar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:12px 0 16px;padding:12px 14px;background:#fff;border:1px solid #dcdcde}
		.cce-door-bar select{min-width:280px;max-width:100%}
		.cce-door-actions{margin-left:auto}
		.cce-door-head{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;margin:4px 0 12px}
		.cce-door-title{font-family:Georgia,'Times New Roman',serif;font-weight:400;font-size:26px;margin:0 0 4px;padding:0}
		.cce-door-sub{margin:0;color:#4a423b;font-size:14px}
		.cce-door-count{font-size:15px;color:#4a423b;white-space:nowrap}
		.cce-door-count span{font-family:Georgia,serif;font-size:28px;color:#2b2622}
		.cce-door-table{width:100%;border-collapse:collapse;background:#fff;font-size:14px}
		.cce-door-table th{background:#3b2f28;color:#fff;font-weight:600;font-size:12px;text-align:center;padding:9px 6px}
		.cce-door-table td{padding:10px 6px;text-align:center;vertical-align:middle;border-bottom:1px solid #d9d2c9}
		.cce-door-table tbody tr:nth-child(even) td:not(.write){background:#f2ede6}
		.cce-door-table tbody tr.is-here td:not(.write){background:#e3eddc}
		.cce-door-table .l{text-align:left}
		.cce-door-table .who{min-width:200px}
		.cce-door-table .nm{font-weight:600;font-size:15px}
		.cce-door-table .ad{font-size:12px;color:#5e554d;margin-top:1px}
		.cce-door-table .tot{font-weight:700;font-size:15px}
		.cce-door-table td.write{border-bottom:1px solid #3b2f28;min-width:140px}
		.cce-door-table .box{width:56px}
		.cce-door-table .box input{width:26px;height:26px;margin:0;cursor:pointer}
		.cce-door-printbox{display:none;width:14px;height:14px;border:1.5px solid #2b2622;vertical-align:middle}
		.cce-door-printbox.is-on{background:#2b2622}
		.cce-door-badge{display:inline-block;padding:2px 8px;border-radius:10px;background:#3b2f28;color:#fff;font-size:12px;font-weight:600}
		.cce-door-badge.is-paused{background:#fff;color:#3b2f28;border:1px solid #3b2f28}
		.cce-door-cancel{color:#b32d2e}
		.cce-door-walkin{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:16px 0 0;padding:12px 14px;background:#fff;border:1px solid #dcdcde}
		.cce-door-foot{font-size:12px;color:#5e554d;margin-top:10px}
		.cce-door-empty{padding:20px;background:#fff;border:1px solid #dcdcde}
		@media print{
			@page{size:portrait;margin:.45in}
			#adminmenumain,#wpadminbar,#wpfooter,.notice,.update-nag,#screen-meta,#screen-meta-links,.cce-door-noprint{display:none!important}
			#wpcontent,#wpbody-content{margin:0!important;padding:0!important}
			html.wp-toolbar{padding-top:0!important}
			body,#wpwrap{background:#fff!important}
			.cce-door-printbox{display:inline-block}
			.cce-door-table{font-size:12px}
			.cce-door-table thead{display:table-header-group}
			.cce-door-table tr{page-break-inside:avoid}
			.cce-door-table th,.cce-door-table tbody tr:nth-child(even) td:not(.write),.cce-door-badge,.cce-door-printbox.is-on{-webkit-print-color-adjust:exact;print-color-adjust:exact}
			.cce-door-table tbody tr.is-here td:not(.write){background:inherit}
			.cce-door-table a{color:inherit;text-decoration:none}
			.cce-door-email{display:none}
		}
	</style>
	<?php
}
