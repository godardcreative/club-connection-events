<?php
/**
 * Tickets: one hidden WooCommerce product sells every paid Event Date.
 *
 * The product never carries a price of its own. Each cart line is tagged with
 * the Event Date it is for, and the price, capacity and "what's included" line
 * are read from that Event Date (falling back to the series default price) on
 * the server, so a browser cannot change what a ticket costs.
 *
 * Club pricing: an active Club Connection member pays the club price when
 * one is set, worked out again every time the cart totals, so signing in at
 * checkout brings the price down and a browser can never pick its own price.
 * A paused member, a guest, or a member who checks out signed out pays the
 * general price. cce_events_ticket_price_for() is the one place that decides,
 * and its filter receives the member's tier, so per-tier prices can be added
 * later without touching the cart code.
 *
 * Checkout: ticket lines are refused by the WooCommerce Store API (block cart
 * and checkout), so they only ever pay through the classic checkout, the path
 * covered by the September 2026 audit.
 *
 * A buyer can add guests on the event page. Each guest is optional: a guest
 * with an email gets their own attendance row and their own line on the door
 * list; a guest with only a name, or no details at all, rides on the buyer's
 * row as part of the party.
 *
 * When an order is paid, the buyer (and any guest with an email) land in the
 * attendance table, so ticket holders appear on the door list, the RSVP list
 * email and My Events, exactly like a free RSVP.
 *
 * Free events never touch WooCommerce. They use the RSVP form.
 *
 * Meta keys:
 *   cce_series_ticket_price   general price on an Event
 *   cce_series_club_price     club price on an Event (blank: members pay general)
 *   cce_occ_ticket_price      general price for one Event Date (blank: the Event's)
 *   cce_occ_club_price        club price for one Event Date (blank: the Event's)
 *   cce_occ_ticket_includes   short line shown with the price
 *   cce_occ_capacity          ticket limit for the date (blank: no limit)
 *   cce_occ_tickets_sold      running count of paid tickets (plugin-managed)
 *   cce_occ_ticket_url        external ticket link; when set it wins
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Most tickets one order line can carry (buyer plus five guests). */
define( 'CCE_EVENTS_TICKET_MAX', 6 );

/**
 * Is WooCommerce here?
 *
 * @return bool
 */
function cce_events_tickets_ready() {
	return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
}

/**
 * The one ticket product. Created the first time it is needed.
 *
 * @param bool $create Create it when missing.
 * @return int Product ID, 0 when WooCommerce is unavailable.
 */
function cce_events_ticket_product_id( $create = true ) {
	if ( ! cce_events_tickets_ready() ) {
		return 0;
	}
	$id = absint( get_option( 'cce_events_ticket_product', 0 ) );
	if ( $id && 'product' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) ) {
		return $id;
	}
	if ( ! $create ) {
		return 0;
	}

	$product = new WC_Product_Simple();
	$product->set_name( __( 'Event Ticket', 'club-connection-events' ) );
	$product->set_slug( 'cce-event-ticket' );
	$product->set_status( 'publish' );
	$product->set_catalog_visibility( 'hidden' );
	$product->set_virtual( true );
	$product->set_regular_price( '0' );
	$product->set_tax_status( 'none' );
	$product->set_manage_stock( false );
	$product->set_short_description( __( 'Sells tickets for every paid event. Prices, capacity and what is included live on each Event Date. Leave this product as it is.', 'club-connection-events' ) );
	$id = (int) $product->save();

	if ( $id ) {
		update_option( 'cce_events_ticket_product', $id, false );
		update_post_meta( $id, 'rank_math_robots', array( 'noindex', 'nofollow' ) );
	}
	return $id;
}

/**
 * Make sure the product exists once an admin is in the dashboard.
 */
function cce_events_ticket_admin_init() {
	if ( current_user_can( 'manage_woocommerce' ) ) {
		cce_events_ticket_product_id();
	}
}
add_action( 'admin_init', 'cce_events_ticket_admin_init' );

/**
 * Is this cart line, order line or product the ticket?
 *
 * @param int $product_id Product ID.
 * @return bool
 */
function cce_events_is_ticket_product( $product_id ) {
	$ticket = cce_events_ticket_product_id( false );
	return $ticket && (int) $product_id === $ticket;
}

/*
 * Price, capacity, status.
 */

/**
 * Parse a money field. Blank stays blank.
 *
 * @param mixed $v Raw value.
 * @return float|null
 */
function cce_events_ticket_money( $v ) {
	$v = trim( (string) $v );
	if ( '' === $v ) {
		return null;
	}
	$v = (float) preg_replace( '/[^0-9.]/', '', $v );
	return $v >= 0 ? round( $v, 2 ) : null;
}

/**
 * Price for one Event Date: its own, else the series default.
 *
 * @param int $occ_id Event Date ID.
 * @return float|null Null when no price is set anywhere.
 */
function cce_events_ticket_price( $occ_id ) {
	$price = cce_events_ticket_money( get_post_meta( $occ_id, 'cce_occ_ticket_price', true ) );
	if ( null !== $price ) {
		return $price;
	}
	$series_id = cce_events_post_id( get_post_meta( $occ_id, 'cce_occ_series', true ) );
	return $series_id ? cce_events_ticket_money( get_post_meta( $series_id, 'cce_series_ticket_price', true ) ) : null;
}

/**
 * Club price for one Event Date: its own, else the Event's.
 *
 * @param int $occ_id Event Date ID.
 * @return float|null Null when no club price is set anywhere.
 */
function cce_events_ticket_club_price( $occ_id ) {
	$price = cce_events_ticket_money( get_post_meta( $occ_id, 'cce_occ_club_price', true ) );
	if ( null !== $price ) {
		return $price;
	}
	$series_id = cce_events_post_id( get_post_meta( $occ_id, 'cce_occ_series', true ) );
	return $series_id ? cce_events_ticket_money( get_post_meta( $series_id, 'cce_series_club_price', true ) ) : null;
}

/**
 * What one person pays for one ticket. The only place that decides.
 *
 * @param int $occ_id  Event Date ID.
 * @param int $user_id User ID, 0 for a guest.
 * @return array price (float|null), type (general|club).
 */
function cce_events_ticket_price_for( $occ_id, $user_id ) {
	$general = cce_events_ticket_price( $occ_id );
	$out     = array(
		'price' => $general,
		'type'  => 'general',
	);
	$member  = cce_events_club_member( $user_id );
	if ( 'active' === $member['status'] ) {
		$club = cce_events_ticket_club_price( $occ_id );
		if ( null !== $club && ( null === $general || $club < $general ) ) {
			$out = array(
				'price' => $club,
				'type'  => 'club',
			);
		}
	}

	/**
	 * What one person pays for one ticket. Return the same shape.
	 *
	 * Per-tier pricing hooks in here: $member['tier_id'] says which club.
	 *
	 * @param array $out     price, type.
	 * @param int   $occ_id  Event Date ID.
	 * @param int   $user_id User ID.
	 * @param array $member  status, tier_id, tier_name.
	 */
	$out = (array) apply_filters( 'cce_events_ticket_price_for', $out, $occ_id, $user_id, $member );
	return array(
		'price' => isset( $out['price'] ) && null !== $out['price'] ? round( max( 0, (float) $out['price'] ), 2 ) : null,
		'type'  => isset( $out['type'] ) && 'club' === $out['type'] ? 'club' : 'general',
	);
}

/**
 * How many tickets each active member gets at the club price, per date.
 *
 * The Event Date's own number wins, then the Event's. Blank on both means no
 * limit: every ticket an active member buys is at the club price.
 *
 * @param int $occ_id Event Date ID.
 * @return int|null Null for no limit.
 */
function cce_events_ticket_club_limit( $occ_id ) {
	$raw = get_post_meta( $occ_id, 'cce_occ_club_limit', true );
	if ( '' === (string) $raw || null === $raw ) {
		$series_id = cce_events_post_id( get_post_meta( $occ_id, 'cce_occ_series', true ) );
		$raw       = $series_id ? get_post_meta( $series_id, 'cce_series_club_limit', true ) : '';
	}
	if ( '' === (string) $raw || null === $raw || ! is_numeric( $raw ) ) {
		return null;
	}
	return max( 0, (int) $raw );
}

/**
 * Club-price tickets a member already holds for one date, from earlier
 * orders that are paid or on hold.
 *
 * @param int $occ_id  Event Date ID.
 * @param int $user_id User ID.
 * @return int
 */
function cce_events_ticket_club_used( $occ_id, $user_id ) {
	if ( ! $user_id || ! function_exists( 'wc_get_orders' ) ) {
		return 0;
	}
	$used   = 0;
	$orders = wc_get_orders(
		array(
			'customer_id' => (int) $user_id,
			'status'      => array( 'processing', 'completed', 'on-hold' ),
			'limit'       => -1,
		)
	);
	foreach ( $orders as $order ) {
		foreach ( $order->get_items() as $line ) {
			if ( (int) $line->get_meta( '_cce_event_id' ) === (int) $occ_id ) {
				$used += (int) $line->get_meta( '_cce_club_qty' );
			}
		}
	}
	return $used;
}

/**
 * How many more club-price tickets this person can get for one date.
 *
 * @param int $occ_id  Event Date ID.
 * @param int $user_id User ID.
 * @return int|null 0 when none (not an active member, or no club price),
 *                  null when an active member has no limit.
 */
function cce_events_ticket_club_allowance( $occ_id, $user_id ) {
	$mine = cce_events_ticket_price_for( $occ_id, $user_id );
	if ( 'club' !== $mine['type'] ) {
		return 0;
	}
	$limit = cce_events_ticket_club_limit( $occ_id );
	if ( null === $limit ) {
		return null;
	}
	return max( 0, $limit - cce_events_ticket_club_used( $occ_id, $user_id ) );
}

/**
 * Tickets sold so far.
 *
 * @param int $occ_id Event Date ID.
 * @return int
 */
function cce_events_tickets_sold( $occ_id ) {
	return absint( get_post_meta( $occ_id, 'cce_occ_tickets_sold', true ) );
}

/**
 * Tickets left, or null when there is no limit.
 *
 * @param int $occ_id Event Date ID.
 * @return int|null
 */
function cce_events_tickets_left( $occ_id ) {
	$cap = absint( get_post_meta( $occ_id, 'cce_occ_capacity', true ) );
	if ( ! $cap ) {
		return null;
	}
	return max( 0, $cap - cce_events_tickets_sold( $occ_id ) );
}

/**
 * Ticket state for one Event Date.
 *
 * @param array $d Event Date data.
 * @return string none (not sold here) | external | on_sale | sold_out | closed
 */
function cce_events_ticket_state( array $d ) {
	if ( 'paid' !== $d['admission'] ) {
		return 'none';
	}
	if ( $d['ticket_url'] ) {
		return 'external';
	}
	if ( ! cce_events_tickets_ready() || null === cce_events_ticket_price( $d['id'] ) ) {
		return 'none';
	}
	if ( 'scheduled' !== $d['status'] || ! empty( $d['save_the_date'] ) ) {
		return 'closed';
	}
	// Sales stay open during the event, so people can buy at the door, and
	// close when it ends: at the end time when one is set, otherwise at
	// 11:59 PM on the event date. Site time.
	$close_at = ! empty( $d['end'] ) ? $d['end'] : '23:59:59';
	try {
		$close = ( new DateTime( $d['date'] . ' ' . $close_at, wp_timezone() ) )->getTimestamp();
	} catch ( Exception $e ) {
		$close = strtotime( $d['date'] . ' 23:59:59' );
	}
	if ( time() >= $close ) {
		return 'closed';
	}
	$left = cce_events_tickets_left( $d['id'] );
	if ( null !== $left && $left < 1 ) {
		return 'sold_out';
	}
	return 'on_sale';
}

/**
 * Format a price for the page: $25, or $22.50.
 *
 * @param float $price Price.
 * @return string
 */
function cce_events_ticket_format( $price ) {
	if ( $price <= 0 ) {
		return __( 'Free', 'club-connection-events' );
	}
	$sym = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$';
	return $sym . ( floor( $price ) === $price ? number_format( $price, 0 ) : number_format( $price, 2 ) );
}

/**
 * The club offer in a few words: "Free for club members",
 * "2 free tickets per club membership", "Club $35", "Club $35, up to 2".
 *
 * @param int  $occ_id Event Date ID.
 * @param bool $long   Longer wording, for the ticket box.
 * @return string Empty when there is no club price.
 */
function cce_events_ticket_club_phrase( $occ_id, $long = false ) {
	$club  = cce_events_ticket_club_price( $occ_id );
	$gen   = cce_events_ticket_price( $occ_id );
	$limit = cce_events_ticket_club_limit( $occ_id );
	if ( null === $club || ( null !== $gen && $club >= $gen ) ) {
		return '';
	}
	if ( $club <= 0 ) {
		if ( null === $limit ) {
			return __( 'Free for club members', 'club-connection-events' );
		}
		/* translators: %d: tickets. */
		return sprintf( _n( '%d free ticket per club membership', '%d free tickets per club membership', $limit, 'club-connection-events' ), $limit );
	}
	$price = cce_events_ticket_format( $club );
	if ( null === $limit ) {
		/* translators: %s: club price. */
		return $long ? sprintf( __( 'Club members: %s per person', 'club-connection-events' ), $price ) : sprintf( __( 'Club %s', 'club-connection-events' ), $price );
	}
	/* translators: 1: club price, 2: tickets. */
	return sprintf( _n( 'Club members: %1$s for up to %2$d ticket', 'Club members: %1$s each for up to %2$d tickets', $limit, 'club-connection-events' ), $price, $limit );
}

/**
 * One line for the Admission fact: "$25 · Includes a glass of wine".
 *
 * @param array $d Event Date data.
 * @return string Empty when the date is not sold here.
 */
function cce_events_ticket_summary( array $d ) {
	$state = cce_events_ticket_state( $d );
	if ( in_array( $state, array( 'none', 'external' ), true ) ) {
		return '';
	}
	$out    = cce_events_ticket_format( (float) cce_events_ticket_price( $d['id'] ) );
	$phrase = cce_events_ticket_club_phrase( $d['id'] );
	if ( '' !== $phrase ) {
		$out .= ' · ' . $phrase;
	}
	$includes = trim( (string) get_post_meta( $d['id'], 'cce_occ_ticket_includes', true ) );
	return $includes ? $out . ' · ' . $includes : $out;
}

/*
 * The ticket box on the Event Date page.
 */

/**
 * Ticket section markup. Sits where the RSVP form sits on a free date.
 *
 * @param array $d Event Date data.
 * @return string
 */
function cce_events_ticket_box( array $d ) {
	$state = cce_events_ticket_state( $d );
	if ( in_array( $state, array( 'none', 'external' ), true ) ) {
		return '';
	}

	$general  = (float) cce_events_ticket_price( $d['id'] );
	$club     = cce_events_ticket_club_price( $d['id'] );
	$mine     = cce_events_ticket_price_for( $d['id'], get_current_user_id() );
	$allow    = cce_events_ticket_club_allowance( $d['id'], get_current_user_id() );
	$limit    = cce_events_ticket_club_limit( $d['id'] );
	$club_ea  = 'club' === $mine['type'] && null !== $mine['price'] ? (float) $mine['price'] : $general;
	$price    = ( 'club' === $mine['type'] && 0 !== $allow ) ? $club_ea : $general;
	$member   = cce_events_club_member( get_current_user_id() );
	$includes = trim( (string) get_post_meta( $d['id'], 'cce_occ_ticket_includes', true ) );
	$left     = cce_events_tickets_left( $d['id'] );
	$max      = null === $left ? CCE_EVENTS_TICKET_MAX : min( CCE_EVENTS_TICKET_MAX, $left );
	$notice   = isset( $_GET['ticket'] ) ? sanitize_key( wp_unslash( $_GET['ticket'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$uid      = 'cce-tix-' . (int) $d['id'];

	ob_start();
	?>
	<section id="tickets" class="cce-ed-rsvp cce-ed-tickets">
		<div class="cce-ed-rsvp-intro">
			<h2 class="cce-ed-h2"><?php esc_html_e( 'Tickets', 'club-connection-events' ); ?></h2>
			<p class="cce-tix-price"><?php echo esc_html( cce_events_ticket_format( $general ) ); ?> <span><?php esc_html_e( 'per person', 'club-connection-events' ); ?></span></p>
			<?php if ( null !== $club && $club < $general ) : ?>
				<p class="cce-tix-club">
					<?php
					echo esc_html( cce_events_ticket_club_phrase( $d['id'], true ) );
					?>
				</p>
				<?php if ( 'club' === $mine['type'] ) : ?>
					<p class="cce-tix-club-note">
						<?php
						if ( null === $allow ) {
							/* translators: %s: club tier name. */
							echo esc_html( sprintf( __( 'You are in %s, so your tickets are at the club price.', 'club-connection-events' ), $member['tier_name'] ) );
						} elseif ( $allow > 0 ) {
							echo esc_html(
								sprintf(
									/* translators: 1: tier, 2: tickets, 3: general price. */
									_n( 'You are in %1$s, so %2$d ticket is at the club price. Any more are %3$s each.', 'You are in %1$s, so %2$d tickets are at the club price. Any more are %3$s each.', $allow, 'club-connection-events' ),
									$member['tier_name'],
									$allow,
									cce_events_ticket_format( $general )
								)
							);
						} else {
							echo esc_html(
								sprintf(
									/* translators: 1: tickets, 2: general price. */
									_n( 'You have used your %1$d club ticket for this date. More tickets are %2$s each.', 'You have used your %1$d club tickets for this date. More tickets are %2$s each.', (int) $limit, 'club-connection-events' ),
									(int) $limit,
									cce_events_ticket_format( $general )
								)
							);
						}
						?>
					</p>
				<?php elseif ( 'paused' === $member['status'] ) : ?>
					<p class="cce-tix-club-note"><?php esc_html_e( 'Your membership is paused, so tickets are at the general price.', 'club-connection-events' ); ?></p>
				<?php elseif ( ! is_user_logged_in() ) : ?>
					<p class="cce-tix-club-note">
						<?php
						printf(
							/* translators: %s: sign-in link. */
							esc_html__( 'Club member? %s to get your price.', 'club-connection-events' ),
							'<a href="' . esc_url( wp_login_url( $d['url'] . '#tickets' ) ) . '">' . esc_html__( 'Sign in', 'club-connection-events' ) . '</a>'
						);
						?>
					</p>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( $includes ) : ?>
				<p><?php echo esc_html( $includes ); ?></p>
			<?php endif; ?>
			<p class="cce-ed-rsvp-for">
				<?php
				/* translators: %s: date. */
				echo esc_html( sprintf( __( 'Tickets are for %s.', 'club-connection-events' ), cce_events_format_date( $d['date'] ) ) );
				?>
			</p>
		</div>
		<div class="cce-ed-rsvp-form">
			<?php if ( 'soldout' === $notice || 'sold_out' === $state ) : ?>
				<p class="cce-tix-note"><?php esc_html_e( 'This date is sold out. Thank you to everyone coming.', 'club-connection-events' ); ?></p>
			<?php elseif ( 'closed' === $state ) : ?>
				<p class="cce-tix-note"><?php esc_html_e( 'Ticket sales for this date are closed.', 'club-connection-events' ); ?></p>
			<?php else : ?>
				<?php if ( 'fewer' === $notice ) : ?>
					<p class="cce-tix-note"><?php esc_html_e( 'Fewer tickets are left than you asked for. Choose a smaller number and try again.', 'club-connection-events' ); ?></p>
				<?php endif; ?>
				<form class="cce-tix-form" method="post" action="<?php echo esc_url( $d['url'] ); ?>" data-cce-tix="<?php echo esc_attr( $uid ); ?>">
					<input type="hidden" name="cce_ticket_event" value="<?php echo (int) $d['id']; ?>">
					<p class="cce-tix-qty">
						<label for="<?php echo esc_attr( $uid ); ?>-qty"><?php esc_html_e( 'How many tickets?', 'club-connection-events' ); ?></label>
						<select id="<?php echo esc_attr( $uid ); ?>-qty" name="cce_ticket_qty">
							<?php for ( $i = 1; $i <= $max; $i++ ) : ?>
								<option value="<?php echo (int) $i; ?>"><?php echo esc_html( 1 === $i ? __( '1, just me', 'club-connection-events' ) : sprintf( /* translators: %d: tickets. */ __( '%d, me and guests', 'club-connection-events' ), $i ) ); ?></option>
							<?php endfor; ?>
						</select>
					</p>
					<?php if ( null !== $left && $left <= 10 ) : ?>
						<p class="cce-tix-left">
							<?php
							/* translators: %d: tickets left. */
							echo esc_html( sprintf( _n( '%d spot left', '%d spots left', $left, 'club-connection-events' ), $left ) );
							?>
						</p>
					<?php endif; ?>
					<fieldset class="cce-tix-guests" hidden>
						<legend><?php esc_html_e( 'Your guests', 'club-connection-events' ); ?></legend>
						<p class="cce-tix-hint"><?php esc_html_e( 'Optional. Add a name so we can greet them, and an email if they would like their own confirmation and line on the guest list.', 'club-connection-events' ); ?></p>
						<?php for ( $g = 1; $g < $max; $g++ ) : ?>
							<div class="cce-tix-guest" data-guest="<?php echo (int) $g; ?>" hidden>
								<label>
									<span>
									<?php
									/* translators: %d: guest number. */
									echo esc_html( sprintf( __( 'Guest %d name', 'club-connection-events' ), $g ) );
									?>
									</span>
									<input type="text" name="cce_guest[<?php echo (int) $g; ?>][name]" autocomplete="off" maxlength="120">
								</label>
								<label>
									<span><?php esc_html_e( 'Email', 'club-connection-events' ); ?></span>
									<input type="email" name="cce_guest[<?php echo (int) $g; ?>][email]" autocomplete="off" maxlength="190">
								</label>
							</div>
						<?php endfor; ?>
					</fieldset>
					<p><button type="submit" class="cce-btn cce-tix-submit" data-price="<?php echo esc_attr( (string) $general ); ?>" data-club="<?php echo esc_attr( (string) $club_ea ); ?>" data-allow="<?php echo esc_attr( (string) ( 'club' === $mine['type'] ? ( null === $allow ? 99 : $allow ) : 0 ) ); ?>"><?php echo esc_html( sprintf( /* translators: %s: total. */ __( 'Get tickets · %s', 'club-connection-events' ), $price > 0 ? cce_events_ticket_format( $price ) : __( 'Free', 'club-connection-events' ) ) ); ?></button></p>
				</form>
				<script>
				(function () {
					var f = document.querySelector('[data-cce-tix="<?php echo esc_js( $uid ); ?>"]');
					if (!f) { return; }
					var q = f.querySelector('select'), set = f.querySelector('.cce-tix-guests'), b = f.querySelector('.cce-tix-submit');
					var p = parseFloat(b.getAttribute('data-price')) || 0, c = parseFloat(b.getAttribute('data-club')), a = parseInt(b.getAttribute('data-allow'), 10) || 0, sym = <?php echo wp_json_encode( function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$' ); ?>;
					function money(v) { return v <= 0 ? <?php echo wp_json_encode( __( 'Free', 'club-connection-events' ) ); ?> : sym + (v % 1 ? v.toFixed(2) : String(v)); }
					function sync() {
						var n = parseInt(q.value, 10) || 1;
						set.hidden = n < 2;
						f.querySelectorAll('.cce-tix-guest').forEach(function (g) { g.hidden = parseInt(g.getAttribute('data-guest'), 10) >= n; });
						var k = Math.min(n, a), t = (isNaN(c) ? p : c) * k + p * (n - k);
						b.textContent = b.textContent.replace(/·.*$/, '· ' + money(Math.round(t * 100) / 100));
					}
					q.addEventListener('change', sync);
					sync();
				})();
				</script>
			<?php endif; ?>
		</div>
	</section>
	<?php
	return (string) ob_get_clean();
}

/*
 * Cart.
 */

/**
 * Handle the ticket form: add one line to the cart, then go to checkout.
 *
 * Posts go to the Event Date page itself. A POST is never served from the
 * page cache, and the cart is loaded on front-end requests.
 */
function cce_events_ticket_add() {
	if ( empty( $_POST['cce_ticket_event'] ) || ! cce_events_tickets_ready() ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public add-to-cart, like WooCommerce's own; the page is cached, so a nonce would go stale.
		return;
	}
	$occ_id = absint( $_POST['cce_ticket_event'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$qty    = isset( $_POST['cce_ticket_qty'] ) ? max( 1, min( CCE_EVENTS_TICKET_MAX, absint( $_POST['cce_ticket_qty'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$d      = cce_events_occurrence_data( $occ_id );
	if ( ! $d ) {
		return;
	}

	$back  = $d['url'];
	$state = cce_events_ticket_state( $d );
	if ( 'on_sale' !== $state ) {
		wp_safe_redirect( add_query_arg( 'ticket', 'sold_out' === $state ? 'soldout' : 'closed', $back ) . '#tickets' );
		exit;
	}
	$left = cce_events_tickets_left( $occ_id );
	if ( null !== $left && $qty > $left ) {
		wp_safe_redirect( add_query_arg( 'ticket', 'fewer', $back ) . '#tickets' );
		exit;
	}

	$guests = array();
	$raw    = isset( $_POST['cce_guest'] ) && is_array( $_POST['cce_guest'] ) ? wp_unslash( $_POST['cce_guest'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
	for ( $g = 1; $g < $qty; $g++ ) {
		$name  = isset( $raw[ $g ]['name'] ) ? trim( sanitize_text_field( $raw[ $g ]['name'] ) ) : '';
		$email = isset( $raw[ $g ]['email'] ) ? strtolower( sanitize_email( $raw[ $g ]['email'] ) ) : '';
		if ( '' !== $name || is_email( $email ) ) {
			$guests[] = array(
				'name'  => $name,
				'email' => is_email( $email ) ? $email : '',
			);
		}
	}

	if ( function_exists( 'wc_load_cart' ) && ! WC()->cart ) {
		wc_load_cart();
	}
	$product_id = cce_events_ticket_product_id();
	$added      = $product_id ? WC()->cart->add_to_cart(
		$product_id,
		$qty,
		0,
		array(),
		array(
			'cce_event_id' => $occ_id,
			'cce_guests'   => $guests,
		)
	) : false;

	wp_safe_redirect( $added ? wc_get_checkout_url() : add_query_arg( 'ticket', 'closed', $back ) . '#tickets' );
	exit;
}
add_action( 'wp_loaded', 'cce_events_ticket_add', 25 );

/**
 * Price each ticket line at the general price from its Event Date. The club
 * price comes off as a cart discount (cce_events_ticket_club_fee), which can
 * cover some tickets on a line and not others.
 *
 * @param WC_Cart $cart Cart.
 */
function cce_events_ticket_set_prices( $cart ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return;
	}
	foreach ( $cart->get_cart() as $item ) {
		if ( empty( $item['cce_event_id'] ) ) {
			continue;
		}
		$general = cce_events_ticket_price( (int) $item['cce_event_id'] );
		$item['data']->set_price( null === $general ? 0 : $general );
	}
}
add_action( 'woocommerce_before_calculate_totals', 'cce_events_ticket_set_prices', 20 );

/**
 * Club tickets in the cart, per date: how many get the club price and how
 * much comes off. Worked out again on every total, so signing in at checkout
 * applies it and signing out removes it.
 *
 * @param WC_Cart $cart Cart.
 * @return array occ_id => array( qty, club_qty, discount ).
 */
function cce_events_ticket_club_split( $cart ) {
	$user_id = get_current_user_id();
	$want    = array();
	foreach ( $cart->get_cart() as $item ) {
		if ( ! empty( $item['cce_event_id'] ) ) {
			$occ_id          = (int) $item['cce_event_id'];
			$want[ $occ_id ] = ( isset( $want[ $occ_id ] ) ? $want[ $occ_id ] : 0 ) + (int) $item['quantity'];
		}
	}
	$out = array();
	foreach ( $want as $occ_id => $qty ) {
		$allow          = cce_events_ticket_club_allowance( $occ_id, $user_id );
		$club_n         = null === $allow ? $qty : min( $qty, $allow );
		$mine           = cce_events_ticket_price_for( $occ_id, $user_id );
		$general        = (float) cce_events_ticket_price( $occ_id );
		$off            = ( $club_n > 0 && null !== $mine['price'] ) ? round( max( 0, $general - (float) $mine['price'] ) * $club_n, 2 ) : 0;
		$out[ $occ_id ] = array(
			'qty'      => $qty,
			'club_qty' => $off > 0 ? $club_n : 0,
			'discount' => $off,
		);
	}
	return $out;
}

/**
 * Take the club price off as one discount line per date.
 *
 * @param WC_Cart $cart Cart.
 */
function cce_events_ticket_club_fee( $cart ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return;
	}
	foreach ( cce_events_ticket_club_split( $cart ) as $occ_id => $split ) {
		if ( $split['discount'] <= 0 ) {
			continue;
		}
		$cart->add_fee(
			sprintf(
				/* translators: 1: number of tickets, 2: event and date. */
				_n( 'Club member ticket (%1$d), %2$s', 'Club member tickets (%1$d), %2$s', $split['club_qty'], 'club-connection-events' ),
				$split['club_qty'],
				cce_events_ticket_label( $occ_id )
			),
			-1 * $split['discount'],
			false
		);
	}
}
add_action( 'woocommerce_cart_calculate_fees', 'cce_events_ticket_club_fee' );

/**
 * Keep other discounts off the ticket price.
 *
 * Club Connection Pro takes its member discount on woocommerce_product_get_price
 * for any product in a tier's discount categories, and WooCommerce files the
 * ticket product under the default category, which a tier may include. The
 * club price is already the member price, so the ticket always reports the
 * price set above, unfiltered.
 *
 * @param mixed      $price   Filtered price.
 * @param WC_Product $product Product.
 * @return mixed
 */
function cce_events_ticket_keep_price( $price, $product ) {
	if ( $product instanceof WC_Product && cce_events_is_ticket_product( $product->get_id() ) ) {
		return $product->get_price( 'edit' );
	}
	return $price;
}
add_filter( 'woocommerce_product_get_price', 'cce_events_ticket_keep_price', 999, 2 );

/**
 * A ticket line without an event, or for a date that closed or sold out while
 * it sat in the cart, cannot check out.
 */
function cce_events_ticket_check_cart() {
	if ( ! WC()->cart ) {
		return;
	}
	$want = array();
	foreach ( WC()->cart->get_cart() as $key => $item ) {
		if ( ! cce_events_is_ticket_product( $item['product_id'] ) ) {
			continue;
		}
		$occ_id = isset( $item['cce_event_id'] ) ? (int) $item['cce_event_id'] : 0;
		$d      = $occ_id ? cce_events_occurrence_data( $occ_id ) : null;
		if ( ! $d || 'on_sale' !== cce_events_ticket_state( $d ) ) {
			WC()->cart->remove_cart_item( $key );
			wc_add_notice( __( 'Tickets for one of your events are no longer on sale, so we took them out of your cart.', 'club-connection-events' ), 'error' );
			continue;
		}
		$want[ $occ_id ] = ( isset( $want[ $occ_id ] ) ? $want[ $occ_id ] : 0 ) + (int) $item['quantity'];
	}
	foreach ( $want as $occ_id => $n ) {
		$left = cce_events_tickets_left( $occ_id );
		if ( null !== $left && $n > $left ) {
			wc_add_notice(
				sprintf(
					/* translators: %d: tickets left. */
					_n( 'Only %d ticket is left for that date. Please lower the number in your cart.', 'Only %d tickets are left for that date. Please lower the number in your cart.', $left, 'club-connection-events' ),
					$left
				),
				'error'
			);
		}
	}
}
add_action( 'woocommerce_check_cart_items', 'cce_events_ticket_check_cart' );

/**
 * Event name on the cart line, in place of "Event Ticket".
 *
 * @param int $occ_id Event Date ID.
 * @return string "Harvest Party, Saturday, October 10, 2026"
 */
function cce_events_ticket_label( $occ_id ) {
	$d = cce_events_occurrence_data( $occ_id );
	if ( ! $d ) {
		return __( 'Event ticket', 'club-connection-events' );
	}
	$title = wp_specialchars_decode( html_entity_decode( $d['series_title'], ENT_QUOTES, 'UTF-8' ), ENT_QUOTES );
	return $title . ', ' . cce_events_format_date( $d['date'] );
}

/**
 * Cart line name.
 *
 * @param string $name Name HTML.
 * @param array  $item Cart item.
 * @return string
 */
function cce_events_ticket_cart_name( $name, $item ) {
	if ( empty( $item['cce_event_id'] ) ) {
		return $name;
	}
	return esc_html( cce_events_ticket_label( (int) $item['cce_event_id'] ) );
}
add_filter( 'woocommerce_cart_item_name', 'cce_events_ticket_cart_name', 10, 2 );

/**
 * Details under the cart line: where, and the guests.
 *
 * @param array $data Item data.
 * @param array $item Cart item.
 * @return array
 */
function cce_events_ticket_item_data( $data, $item ) {
	if ( empty( $item['cce_event_id'] ) ) {
		return $data;
	}
	$d = cce_events_occurrence_data( (int) $item['cce_event_id'] );
	if ( $d && $d['host'] ) {
		$data[] = array(
			'key'   => __( 'Where', 'club-connection-events' ),
			'value' => trim( $d['host']['name'] . ( $d['host']['city'] ? ', ' . $d['host']['city'] : '' ) ),
		);
	}
	if ( ! empty( $item['cce_guests'] ) ) {
		$data[] = array(
			'key'   => __( 'Guests', 'club-connection-events' ),
			'value' => cce_events_ticket_guest_names( $item['cce_guests'] ),
		);
	}
	return $data;
}
add_filter( 'woocommerce_get_item_data', 'cce_events_ticket_item_data', 10, 2 );

/**
 * Guest list as text.
 *
 * @param array $guests Guests.
 * @return string
 */
function cce_events_ticket_guest_names( array $guests ) {
	$names = array();
	foreach ( $guests as $g ) {
		$names[] = '' !== $g['name'] ? $g['name'] : $g['email'];
	}
	return implode( ', ', array_filter( $names ) );
}

/**
 * Guests are tied to the number chosen on the event page, so the number is
 * fixed in the cart. To change it, remove the line and choose again.
 *
 * @param string $html Quantity HTML.
 * @param string $key  Cart item key.
 * @param array  $item Cart item.
 * @return string
 */
function cce_events_ticket_cart_qty( $html, $key, $item ) {
	return empty( $item['cce_event_id'] ) ? $html : (string) (int) $item['quantity'];
}
add_filter( 'woocommerce_cart_item_quantity', 'cce_events_ticket_cart_qty', 10, 3 );

/**
 * Same rule for the block cart.
 *
 * @param bool       $editable Editable.
 * @param WC_Product $product  Product.
 * @param array      $item     Cart item.
 * @return bool
 */
function cce_events_ticket_block_qty( $editable, $product, $item = array() ) {
	return ! empty( $item['cce_event_id'] ) ? false : $editable;
}
add_filter( 'woocommerce_store_api_product_quantity_editable', 'cce_events_ticket_block_qty', 10, 3 );

/**
 * Carry the event and guests onto the order line.
 *
 * @param WC_Order_Item_Product $line   Order line.
 * @param string                $key    Cart item key.
 * @param array                 $values Cart item.
 */
function cce_events_ticket_order_line( $line, $key, $values ) {
	if ( empty( $values['cce_event_id'] ) ) {
		return;
	}
	static $club_left = null;
	if ( null === $club_left ) {
		$club_left = array();
		foreach ( cce_events_ticket_club_split( WC()->cart ) as $id => $split ) {
			$club_left[ $id ] = $split['club_qty'];
		}
	}
	$occ_id = (int) $values['cce_event_id'];
	$club_n = isset( $club_left[ $occ_id ] ) ? min( (int) $values['quantity'], $club_left[ $occ_id ] ) : 0;
	if ( $club_n > 0 ) {
		$club_left[ $occ_id ] -= $club_n;
	}
	$line->set_name( cce_events_ticket_label( $occ_id ) );
	$line->add_meta_data( '_cce_event_id', $occ_id, true );
	$line->add_meta_data( '_cce_club_qty', $club_n, true );
	$line->add_meta_data( '_cce_price_type', $club_n > 0 ? 'club' : 'general', true );
	if ( $club_n > 0 ) {
		$line->add_meta_data( __( 'Club member tickets', 'club-connection-events' ), $club_n, true );
	}
	if ( ! empty( $values['cce_guests'] ) ) {
		$line->add_meta_data( '_cce_guests', wp_json_encode( $values['cce_guests'] ), true );
		$line->add_meta_data( __( 'Guests', 'club-connection-events' ), cce_events_ticket_guest_names( $values['cce_guests'] ), true );
	}
}
add_action( 'woocommerce_checkout_create_order_line_item', 'cce_events_ticket_order_line', 10, 3 );

/**
 * The product page itself is never shown. Anyone landing there goes to the events.
 */
function cce_events_ticket_product_redirect() {
	if ( function_exists( 'is_product' ) && is_product() && cce_events_is_ticket_product( get_queried_object_id() ) ) {
		wp_safe_redirect( cce_events_listing_url(), 301 );
		exit;
	}
}
add_action( 'template_redirect', 'cce_events_ticket_product_redirect' );

/**
 * Refuse ticket lines on the WooCommerce Store API (block cart and checkout).
 *
 * Ticket prices, guests and the event tag are set by the classic flow above,
 * and only the classic checkout carries them onto the order. Both checks
 * throw the Store API's own error, so the block shows a readable message.
 */
function cce_events_ticket_store_api_message() {
	return __( 'Event tickets can only be bought from the event page. Please use the Get tickets button there.', 'club-connection-events' );
}

/**
 * Store API add-to-cart: no ticket product.
 *
 * @param WC_Product $product Product being added.
 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When the product is the ticket.
 */
function cce_events_ticket_store_api_add( $product ) {
	if ( $product instanceof WC_Product && cce_events_is_ticket_product( $product->get_id() ) && class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
		throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'cce_ticket_classic_only', esc_html( cce_events_ticket_store_api_message() ), 400 );
	}
}
add_action( 'woocommerce_store_api_validate_add_to_cart', 'cce_events_ticket_store_api_add' );

/**
 * Store API checkout: no order with a ticket line.
 *
 * @param WC_Order $order Order being placed.
 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When the order holds a ticket.
 */
function cce_events_ticket_store_api_checkout( $order ) {
	if ( ! $order instanceof WC_Order || ! class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
		return;
	}
	foreach ( $order->get_items() as $line ) {
		if ( $line instanceof WC_Order_Item_Product && cce_events_is_ticket_product( $line->get_product_id() ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'cce_ticket_classic_only', esc_html( cce_events_ticket_store_api_message() ), 400 );
		}
	}
}
add_action( 'woocommerce_store_api_checkout_update_order_from_request', 'cce_events_ticket_store_api_checkout' );

/*
 * Orders.
 */

/**
 * Ticket-only orders need no fulfilment: mark them completed once paid.
 *
 * @param string   $status   Status.
 * @param int      $order_id Order ID.
 * @param WC_Order $order    Order.
 * @return string
 */
function cce_events_ticket_autocomplete( $status, $order_id, $order = null ) {
	$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
	if ( ! $order ) {
		return $status;
	}
	foreach ( $order->get_items() as $line ) {
		if ( ! $line->get_meta( '_cce_event_id' ) ) {
			return $status;
		}
	}
	return 'completed';
}
add_filter( 'woocommerce_payment_complete_order_status', 'cce_events_ticket_autocomplete', 10, 3 );

/**
 * A paid order: count the tickets and put everyone on the guest list.
 *
 * @param int $order_id Order ID.
 */
function cce_events_ticket_record_order( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! $order || $order->get_meta( '_cce_tickets_recorded' ) ) {
		return;
	}

	$email = strtolower( (string) $order->get_billing_email() );
	$name  = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
	$user  = (int) $order->get_customer_id();
	$at    = current_time( 'mysql', true );
	$found = false;

	foreach ( $order->get_items() as $line ) {
		$occ_id = absint( $line->get_meta( '_cce_event_id' ) );
		if ( ! $occ_id ) {
			continue;
		}
		$found  = true;
		$qty    = max( 1, (int) $line->get_quantity() );
		$guests = json_decode( (string) $line->get_meta( '_cce_guests' ), true );
		$guests = is_array( $guests ) ? $guests : array();

		update_post_meta( $occ_id, 'cce_occ_tickets_sold', cce_events_tickets_sold( $occ_id ) + $qty );

		$own_rows = array();
		$names    = array();
		foreach ( $guests as $g ) {
			$g_email = isset( $g['email'] ) ? strtolower( sanitize_email( $g['email'] ) ) : '';
			$g_name  = isset( $g['name'] ) ? sanitize_text_field( $g['name'] ) : '';
			if ( is_email( $g_email ) && $g_email !== $email ) {
				$own_rows[] = array(
					'email' => $g_email,
					'name'  => $g_name,
				);
			} elseif ( '' !== $g_name ) {
				$names[] = $g_name;
			}
		}

		// The buyer's party: the buyer plus every guest without a row of their own.
		$party = max( 1, $qty - count( $own_rows ) );
		cce_events_ticket_write_row( $occ_id, $email, $name, $user, $party, $names, $order_id, $at, '' );

		foreach ( $own_rows as $g ) {
			/* translators: %s: buyer name. */
			$note = $name ? sprintf( __( 'Guest of %s', 'club-connection-events' ), $name ) : '';
			cce_events_ticket_write_row( $occ_id, $g['email'], $g['name'], 0, 1, array(), $order_id, $at, $note );
		}
	}

	if ( $found ) {
		$order->update_meta_data( '_cce_tickets_recorded', gmdate( 'c' ) );
		$order->save();
	}
}
add_action( 'woocommerce_order_status_processing', 'cce_events_ticket_record_order' );
add_action( 'woocommerce_order_status_completed', 'cce_events_ticket_record_order' );

/**
 * Write or add to one attendance row for a ticket.
 *
 * A second order from the same person for the same date adds to the party
 * rather than replacing it.
 *
 * @param int    $occ_id   Event Date ID.
 * @param string $email    Email.
 * @param string $name     Name.
 * @param int    $user_id  User ID, 0 for a guest.
 * @param int    $party    People on this row from this order.
 * @param array  $names    Guest names riding on this row.
 * @param int    $order_id Order ID.
 * @param string $at       UTC mysql datetime.
 * @param string $note     Note for a guest row.
 */
function cce_events_ticket_write_row( $occ_id, $email, $name, $user_id, $party, array $names, $order_id, $at, $note ) {
	global $wpdb;
	if ( ! is_email( $email ) ) {
		return;
	}
	$table = cce_events_attendance_table();
	$prior = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND email = %s", $occ_id, $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$id = cce_events_attendance_record(
		$occ_id,
		array(
			'type'    => 'rsvp',
			'email'   => $email,
			'name'    => $name,
			'user_id' => $user_id,
			'party'   => $party,
			'at'      => $at,
			'source'  => 'ticket',
		)
	);
	if ( ! $id ) {
		return;
	}

	$data = array( 'order_id' => (int) $order_id );
	if ( $prior && (int) $prior->order_id && (int) $prior->order_id !== (int) $order_id ) {
		$data['party'] = (int) $prior->party + $party;
		$names         = array_merge( array_filter( array_map( 'trim', explode( ',', (string) $prior->guest_names ) ) ), $names );
	}
	$data['guest_names'] = implode( ', ', $names );
	if ( '' !== $note ) {
		$data['guest_names'] = $note;
	}
	$wpdb->update( $table, $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * A cancelled or refunded order gives its tickets back.
 *
 * Rows that came only from this order come off the list; a person who has
 * already checked in stays, since they were there.
 *
 * @param int $order_id Order ID.
 */
function cce_events_ticket_release_order( $order_id ) {
	global $wpdb;
	$order = wc_get_order( $order_id );
	if ( ! $order || ! $order->get_meta( '_cce_tickets_recorded' ) || $order->get_meta( '_cce_tickets_released' ) ) {
		return;
	}
	$table = cce_events_attendance_table();
	foreach ( $order->get_items() as $line ) {
		$occ_id = absint( $line->get_meta( '_cce_event_id' ) );
		if ( ! $occ_id ) {
			continue;
		}
		update_post_meta( $occ_id, 'cce_occ_tickets_sold', max( 0, cce_events_tickets_sold( $occ_id ) - max( 1, (int) $line->get_quantity() ) ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET rsvp_at = NULL, order_id = 0 WHERE event_id = %d AND order_id = %d AND checked_in_at IS NULL", $occ_id, (int) $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	$order->update_meta_data( '_cce_tickets_released', gmdate( 'c' ) );
	$order->save();
}
add_action( 'woocommerce_order_status_cancelled', 'cce_events_ticket_release_order' );
add_action( 'woocommerce_order_status_refunded', 'cce_events_ticket_release_order' );

/**
 * The "Sold" box on the Event Date screen shows the live count.
 *
 * @param array $field ACF field.
 * @return array
 */
function cce_events_ticket_sold_field( $field ) {
	$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	if ( ! $post_id ) {
		return $field;
	}
	$sold = cce_events_tickets_sold( $post_id );
	$left = cce_events_tickets_left( $post_id );
	/* translators: %d: tickets sold. */
	$msg = sprintf( _n( '%d ticket sold', '%d tickets sold', $sold, 'club-connection-events' ), $sold );
	if ( null !== $left ) {
		/* translators: %d: tickets left. */
		$msg .= ', ' . sprintf( __( '%d left', 'club-connection-events' ), $left );
	}
	$field['message'] = '<strong>' . esc_html( $msg ) . '</strong>';
	return $field;
}
add_filter( 'acf/load_field/key=field_cce_occ_tickets_sold_view', 'cce_events_ticket_sold_field' );
