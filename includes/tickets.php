<?php
/**
 * Tickets: one hidden WooCommerce product sells every paid Event Date.
 *
 * The product never carries a price of its own. Each cart line is tagged with
 * the Event Date it is for, and the price, capacity and "what's included" line
 * are read from that Event Date (falling back to the series default price) on
 * the server, so a browser cannot change what a ticket costs.
 *
 * A buyer can add guests on the event page. Each guest is optional: a guest
 * with an email gets her own attendance row and matches herself at check-in;
 * a guest with only a name, or no details at all, rides on the buyer's row as
 * part of her party.
 *
 * When an order is paid, the buyer (and any guest with an email) land in the
 * attendance table as RSVPs, so ticket holders appear on the RSVP list email,
 * on My Events, and in "Who was there", exactly like a free RSVP.
 *
 * Free events never touch WooCommerce. They keep their RSVP forms.
 *
 * Meta keys:
 *   tlc_series_ticket_price   default price on a series
 *   tlc_occ_ticket_price      price for one Event Date (blank: series default)
 *   tlc_occ_ticket_includes   short line shown with the price
 *   tlc_occ_capacity          ticket limit for the date (blank: no limit)
 *   tlc_occ_tickets_sold      running count of paid tickets (plugin-managed)
 *   tlc_occ_ticket_url        external ticket link; when set it wins
 *
 * @package TLC_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Most tickets one order line can carry (buyer plus five guests). */
define( 'TLC_EVENTS_TICKET_MAX', 6 );

/**
 * Is WooCommerce here?
 *
 * @return bool
 */
function tlc_events_tickets_ready() {
	return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
}

/**
 * The one ticket product. Created the first time it is needed.
 *
 * @param bool $create Create it when missing.
 * @return int Product ID, 0 when WooCommerce is unavailable.
 */
function tlc_events_ticket_product_id( $create = true ) {
	if ( ! tlc_events_tickets_ready() ) {
		return 0;
	}
	$id = absint( get_option( 'tlc_events_ticket_product', 0 ) );
	if ( $id && 'product' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) ) {
		return $id;
	}
	if ( ! $create ) {
		return 0;
	}

	$product = new WC_Product_Simple();
	$product->set_name( 'TLC Event Ticket' );
	$product->set_slug( 'tlc-event-ticket' );
	$product->set_status( 'publish' );
	$product->set_catalog_visibility( 'hidden' );
	$product->set_virtual( true );
	$product->set_regular_price( '0' );
	$product->set_tax_status( 'none' );
	$product->set_manage_stock( false );
	$product->set_short_description( 'Sells tickets for every paid TLC event. Prices, capacity and what is included live on each Event Date. Leave this product as it is.' );
	$id = (int) $product->save();

	if ( $id ) {
		update_option( 'tlc_events_ticket_product', $id, false );
		update_post_meta( $id, 'rank_math_robots', array( 'noindex', 'nofollow' ) );
	}
	return $id;
}

/**
 * Make sure the product exists once an admin is in the dashboard.
 */
function tlc_events_ticket_admin_init() {
	if ( current_user_can( 'manage_woocommerce' ) ) {
		tlc_events_ticket_product_id();
	}
}
add_action( 'admin_init', 'tlc_events_ticket_admin_init' );

/**
 * Is this cart line, order line or product the ticket?
 *
 * @param int $product_id Product ID.
 * @return bool
 */
function tlc_events_is_ticket_product( $product_id ) {
	$ticket = tlc_events_ticket_product_id( false );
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
function tlc_events_ticket_money( $v ) {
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
function tlc_events_ticket_price( $occ_id ) {
	$price = tlc_events_ticket_money( get_post_meta( $occ_id, 'tlc_occ_ticket_price', true ) );
	if ( null !== $price ) {
		return $price;
	}
	$series_id = tlc_events_post_id( get_post_meta( $occ_id, 'tlc_occ_series', true ) );
	return $series_id ? tlc_events_ticket_money( get_post_meta( $series_id, 'tlc_series_ticket_price', true ) ) : null;
}

/**
 * Tickets sold so far.
 *
 * @param int $occ_id Event Date ID.
 * @return int
 */
function tlc_events_tickets_sold( $occ_id ) {
	return absint( get_post_meta( $occ_id, 'tlc_occ_tickets_sold', true ) );
}

/**
 * Tickets left, or null when there is no limit.
 *
 * @param int $occ_id Event Date ID.
 * @return int|null
 */
function tlc_events_tickets_left( $occ_id ) {
	$cap = absint( get_post_meta( $occ_id, 'tlc_occ_capacity', true ) );
	if ( ! $cap ) {
		return null;
	}
	return max( 0, $cap - tlc_events_tickets_sold( $occ_id ) );
}

/**
 * Ticket state for one Event Date.
 *
 * @param array $d Event Date data.
 * @return string none (not sold here) | external | on_sale | sold_out | closed
 */
function tlc_events_ticket_state( array $d ) {
	if ( 'paid' !== $d['admission'] ) {
		return 'none';
	}
	if ( $d['ticket_url'] ) {
		return 'external';
	}
	if ( ! tlc_events_tickets_ready() || null === tlc_events_ticket_price( $d['id'] ) ) {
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
	$left = tlc_events_tickets_left( $d['id'] );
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
function tlc_events_ticket_format( $price ) {
	if ( $price <= 0 ) {
		return __( 'Free', 'tlc-events' );
	}
	$sym = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$';
	return $sym . ( floor( $price ) === $price ? number_format( $price, 0 ) : number_format( $price, 2 ) );
}

/**
 * One line for the Admission fact: "$25 · Includes a glass of wine".
 *
 * @param array $d Event Date data.
 * @return string Empty when the date is not sold here.
 */
function tlc_events_ticket_summary( array $d ) {
	$state = tlc_events_ticket_state( $d );
	if ( in_array( $state, array( 'none', 'external' ), true ) ) {
		return '';
	}
	$out      = tlc_events_ticket_format( (float) tlc_events_ticket_price( $d['id'] ) );
	$includes = trim( (string) get_post_meta( $d['id'], 'tlc_occ_ticket_includes', true ) );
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
function tlc_events_ticket_box( array $d ) {
	$state = tlc_events_ticket_state( $d );
	if ( in_array( $state, array( 'none', 'external' ), true ) ) {
		return '';
	}

	$price    = (float) tlc_events_ticket_price( $d['id'] );
	$includes = trim( (string) get_post_meta( $d['id'], 'tlc_occ_ticket_includes', true ) );
	$left     = tlc_events_tickets_left( $d['id'] );
	$max      = null === $left ? TLC_EVENTS_TICKET_MAX : min( TLC_EVENTS_TICKET_MAX, $left );
	$notice   = isset( $_GET['ticket'] ) ? sanitize_key( wp_unslash( $_GET['ticket'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$uid      = 'tlc-tix-' . (int) $d['id'];

	ob_start();
	?>
	<section id="tickets" class="tlc-ed-rsvp tlc-ed-tickets">
		<div class="tlc-ed-rsvp-intro">
			<h2 class="tlc-ed-h2"><?php esc_html_e( 'Tickets', 'tlc-events' ); ?></h2>
			<p class="tlc-tix-price"><?php echo esc_html( tlc_events_ticket_format( $price ) ); ?> <span><?php esc_html_e( 'per person', 'tlc-events' ); ?></span></p>
			<?php if ( $includes ) : ?>
				<p><?php echo esc_html( $includes ); ?></p>
			<?php endif; ?>
			<p class="tlc-ed-rsvp-for">
				<?php
				/* translators: %s: date. */
				echo esc_html( sprintf( __( 'Tickets are for %s.', 'tlc-events' ), tlc_events_format_date( $d['date'] ) ) );
				?>
			</p>
		</div>
		<div class="tlc-ed-rsvp-form">
			<?php if ( 'soldout' === $notice || 'sold_out' === $state ) : ?>
				<p class="tlc-tix-note"><?php esc_html_e( 'This date is sold out. Thank you to everyone coming.', 'tlc-events' ); ?></p>
			<?php elseif ( 'closed' === $state ) : ?>
				<p class="tlc-tix-note"><?php esc_html_e( 'Ticket sales for this date are closed.', 'tlc-events' ); ?></p>
			<?php else : ?>
				<?php if ( 'fewer' === $notice ) : ?>
					<p class="tlc-tix-note"><?php esc_html_e( 'Fewer tickets are left than you asked for. Choose a smaller number and try again.', 'tlc-events' ); ?></p>
				<?php endif; ?>
				<form class="tlc-tix-form" method="post" action="<?php echo esc_url( $d['url'] ); ?>" data-tlc-tix="<?php echo esc_attr( $uid ); ?>">
					<input type="hidden" name="tlc_ticket_event" value="<?php echo (int) $d['id']; ?>">
					<p class="tlc-tix-qty">
						<label for="<?php echo esc_attr( $uid ); ?>-qty"><?php esc_html_e( 'How many tickets?', 'tlc-events' ); ?></label>
						<select id="<?php echo esc_attr( $uid ); ?>-qty" name="tlc_ticket_qty">
							<?php for ( $i = 1; $i <= $max; $i++ ) : ?>
								<option value="<?php echo (int) $i; ?>"><?php echo esc_html( 1 === $i ? __( '1, just me', 'tlc-events' ) : sprintf( /* translators: %d: tickets. */ __( '%d, me and guests', 'tlc-events' ), $i ) ); ?></option>
							<?php endfor; ?>
						</select>
					</p>
					<?php if ( null !== $left && $left <= 10 ) : ?>
						<p class="tlc-tix-left">
							<?php
							/* translators: %d: tickets left. */
							echo esc_html( sprintf( _n( '%d spot left', '%d spots left', $left, 'tlc-events' ), $left ) );
							?>
						</p>
					<?php endif; ?>
					<fieldset class="tlc-tix-guests" hidden>
						<legend><?php esc_html_e( 'Your guests', 'tlc-events' ); ?></legend>
						<p class="tlc-tix-hint"><?php esc_html_e( 'Optional. Add a name so we can greet her, and an email if she would like her own check-in.', 'tlc-events' ); ?></p>
						<?php for ( $g = 1; $g < $max; $g++ ) : ?>
							<div class="tlc-tix-guest" data-guest="<?php echo (int) $g; ?>" hidden>
								<label>
									<span>
									<?php
									/* translators: %d: guest number. */
									echo esc_html( sprintf( __( 'Guest %d name', 'tlc-events' ), $g ) );
									?>
									</span>
									<input type="text" name="tlc_guest[<?php echo (int) $g; ?>][name]" autocomplete="off" maxlength="120">
								</label>
								<label>
									<span><?php esc_html_e( 'Email', 'tlc-events' ); ?></span>
									<input type="email" name="tlc_guest[<?php echo (int) $g; ?>][email]" autocomplete="off" maxlength="190">
								</label>
							</div>
						<?php endfor; ?>
					</fieldset>
					<p><button type="submit" class="tlc-btn tlc-tix-submit" data-price="<?php echo esc_attr( (string) $price ); ?>"><?php echo esc_html( sprintf( /* translators: %s: total. */ __( 'Get tickets · %s', 'tlc-events' ), tlc_events_ticket_format( $price ) ) ); ?></button></p>
				</form>
				<script>
				(function () {
					var f = document.querySelector('[data-tlc-tix="<?php echo esc_js( $uid ); ?>"]');
					if (!f) { return; }
					var q = f.querySelector('select'), set = f.querySelector('.tlc-tix-guests'), b = f.querySelector('.tlc-tix-submit');
					var p = parseFloat(b.getAttribute('data-price')) || 0, sym = <?php echo wp_json_encode( function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$' ); ?>;
					function money(v) { return sym + (v % 1 ? v.toFixed(2) : String(v)); }
					function sync() {
						var n = parseInt(q.value, 10) || 1;
						set.hidden = n < 2;
						f.querySelectorAll('.tlc-tix-guest').forEach(function (g) { g.hidden = parseInt(g.getAttribute('data-guest'), 10) >= n; });
						b.textContent = b.textContent.replace(/·.*$/, '· ' + money(p * n));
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
function tlc_events_ticket_add() {
	if ( empty( $_POST['tlc_ticket_event'] ) || ! tlc_events_tickets_ready() ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- public add-to-cart, like WooCommerce's own; the page is cached, so a nonce would go stale.
		return;
	}
	$occ_id = absint( $_POST['tlc_ticket_event'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$qty    = isset( $_POST['tlc_ticket_qty'] ) ? max( 1, min( TLC_EVENTS_TICKET_MAX, absint( $_POST['tlc_ticket_qty'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	$d      = tlc_events_occurrence_data( $occ_id );
	if ( ! $d ) {
		return;
	}

	$back  = $d['url'];
	$state = tlc_events_ticket_state( $d );
	if ( 'on_sale' !== $state ) {
		wp_safe_redirect( add_query_arg( 'ticket', 'sold_out' === $state ? 'soldout' : 'closed', $back ) . '#tickets' );
		exit;
	}
	$left = tlc_events_tickets_left( $occ_id );
	if ( null !== $left && $qty > $left ) {
		wp_safe_redirect( add_query_arg( 'ticket', 'fewer', $back ) . '#tickets' );
		exit;
	}

	$guests = array();
	$raw    = isset( $_POST['tlc_guest'] ) && is_array( $_POST['tlc_guest'] ) ? wp_unslash( $_POST['tlc_guest'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below.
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
	$product_id = tlc_events_ticket_product_id();
	$added      = $product_id ? WC()->cart->add_to_cart(
		$product_id,
		$qty,
		0,
		array(),
		array(
			'tlc_event_id' => $occ_id,
			'tlc_guests'   => $guests,
		)
	) : false;

	wp_safe_redirect( $added ? wc_get_checkout_url() : add_query_arg( 'ticket', 'closed', $back ) . '#tickets' );
	exit;
}
add_action( 'wp_loaded', 'tlc_events_ticket_add', 25 );

/**
 * Price each ticket line from its Event Date.
 *
 * @param WC_Cart $cart Cart.
 */
function tlc_events_ticket_set_prices( $cart ) {
	if ( is_admin() && ! wp_doing_ajax() ) {
		return;
	}
	foreach ( $cart->get_cart() as $item ) {
		if ( empty( $item['tlc_event_id'] ) ) {
			continue;
		}
		$price = tlc_events_ticket_price( (int) $item['tlc_event_id'] );
		$item['data']->set_price( null === $price ? 0 : $price );
	}
}
add_action( 'woocommerce_before_calculate_totals', 'tlc_events_ticket_set_prices', 20 );

/**
 * A ticket line without an event, or for a date that closed or sold out while
 * it sat in the cart, cannot check out.
 */
function tlc_events_ticket_check_cart() {
	if ( ! WC()->cart ) {
		return;
	}
	$want = array();
	foreach ( WC()->cart->get_cart() as $key => $item ) {
		if ( ! tlc_events_is_ticket_product( $item['product_id'] ) ) {
			continue;
		}
		$occ_id = isset( $item['tlc_event_id'] ) ? (int) $item['tlc_event_id'] : 0;
		$d      = $occ_id ? tlc_events_occurrence_data( $occ_id ) : null;
		if ( ! $d || 'on_sale' !== tlc_events_ticket_state( $d ) ) {
			WC()->cart->remove_cart_item( $key );
			wc_add_notice( __( 'Tickets for one of your events are no longer on sale, so we took them out of your cart.', 'tlc-events' ), 'error' );
			continue;
		}
		$want[ $occ_id ] = ( isset( $want[ $occ_id ] ) ? $want[ $occ_id ] : 0 ) + (int) $item['quantity'];
	}
	foreach ( $want as $occ_id => $n ) {
		$left = tlc_events_tickets_left( $occ_id );
		if ( null !== $left && $n > $left ) {
			wc_add_notice(
				sprintf(
					/* translators: %d: tickets left. */
					_n( 'Only %d ticket is left for that date. Please lower the number in your cart.', 'Only %d tickets are left for that date. Please lower the number in your cart.', $left, 'tlc-events' ),
					$left
				),
				'error'
			);
		}
	}
}
add_action( 'woocommerce_check_cart_items', 'tlc_events_ticket_check_cart' );

/**
 * Event name on the cart line, in place of "TLC Event Ticket".
 *
 * @param int $occ_id Event Date ID.
 * @return string "Sip & Mingle, Tuesday, November 10, 2026"
 */
function tlc_events_ticket_label( $occ_id ) {
	$d = tlc_events_occurrence_data( $occ_id );
	if ( ! $d ) {
		return __( 'TLC event ticket', 'tlc-events' );
	}
	$title = wp_specialchars_decode( html_entity_decode( $d['series_title'], ENT_QUOTES, 'UTF-8' ), ENT_QUOTES );
	return $title . ', ' . tlc_events_format_date( $d['date'] );
}

/**
 * Cart line name.
 *
 * @param string $name Name HTML.
 * @param array  $item Cart item.
 * @return string
 */
function tlc_events_ticket_cart_name( $name, $item ) {
	if ( empty( $item['tlc_event_id'] ) ) {
		return $name;
	}
	return esc_html( tlc_events_ticket_label( (int) $item['tlc_event_id'] ) );
}
add_filter( 'woocommerce_cart_item_name', 'tlc_events_ticket_cart_name', 10, 2 );

/**
 * Details under the cart line: where, and the guests.
 *
 * @param array $data Item data.
 * @param array $item Cart item.
 * @return array
 */
function tlc_events_ticket_item_data( $data, $item ) {
	if ( empty( $item['tlc_event_id'] ) ) {
		return $data;
	}
	$d = tlc_events_occurrence_data( (int) $item['tlc_event_id'] );
	if ( $d && $d['host'] ) {
		$data[] = array(
			'key'   => __( 'Where', 'tlc-events' ),
			'value' => trim( $d['host']['name'] . ( $d['host']['city'] ? ', ' . $d['host']['city'] : '' ) ),
		);
	}
	if ( ! empty( $item['tlc_guests'] ) ) {
		$data[] = array(
			'key'   => __( 'Guests', 'tlc-events' ),
			'value' => tlc_events_ticket_guest_names( $item['tlc_guests'] ),
		);
	}
	return $data;
}
add_filter( 'woocommerce_get_item_data', 'tlc_events_ticket_item_data', 10, 2 );

/**
 * Guest list as text.
 *
 * @param array $guests Guests.
 * @return string
 */
function tlc_events_ticket_guest_names( array $guests ) {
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
function tlc_events_ticket_cart_qty( $html, $key, $item ) {
	return empty( $item['tlc_event_id'] ) ? $html : (string) (int) $item['quantity'];
}
add_filter( 'woocommerce_cart_item_quantity', 'tlc_events_ticket_cart_qty', 10, 3 );

/**
 * Same rule for the block cart.
 *
 * @param bool       $editable Editable.
 * @param WC_Product $product  Product.
 * @param array      $item     Cart item.
 * @return bool
 */
function tlc_events_ticket_block_qty( $editable, $product, $item = array() ) {
	return ! empty( $item['tlc_event_id'] ) ? false : $editable;
}
add_filter( 'woocommerce_store_api_product_quantity_editable', 'tlc_events_ticket_block_qty', 10, 3 );

/**
 * Carry the event and guests onto the order line.
 *
 * @param WC_Order_Item_Product $line   Order line.
 * @param string                $key    Cart item key.
 * @param array                 $values Cart item.
 */
function tlc_events_ticket_order_line( $line, $key, $values ) {
	if ( empty( $values['tlc_event_id'] ) ) {
		return;
	}
	$occ_id = (int) $values['tlc_event_id'];
	$line->set_name( tlc_events_ticket_label( $occ_id ) );
	$line->add_meta_data( '_tlc_event_id', $occ_id, true );
	if ( ! empty( $values['tlc_guests'] ) ) {
		$line->add_meta_data( '_tlc_guests', wp_json_encode( $values['tlc_guests'] ), true );
		$line->add_meta_data( __( 'Guests', 'tlc-events' ), tlc_events_ticket_guest_names( $values['tlc_guests'] ), true );
	}
}
add_action( 'woocommerce_checkout_create_order_line_item', 'tlc_events_ticket_order_line', 10, 3 );

/**
 * The product page itself is never shown. Anyone landing there goes to the events.
 */
function tlc_events_ticket_product_redirect() {
	if ( function_exists( 'is_product' ) && is_product() && tlc_events_is_ticket_product( get_queried_object_id() ) ) {
		wp_safe_redirect( home_url( '/events/' ), 301 );
		exit;
	}
}
add_action( 'template_redirect', 'tlc_events_ticket_product_redirect' );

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
function tlc_events_ticket_autocomplete( $status, $order_id, $order = null ) {
	$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
	if ( ! $order ) {
		return $status;
	}
	foreach ( $order->get_items() as $line ) {
		if ( ! $line->get_meta( '_tlc_event_id' ) ) {
			return $status;
		}
	}
	return 'completed';
}
add_filter( 'woocommerce_payment_complete_order_status', 'tlc_events_ticket_autocomplete', 10, 3 );

/**
 * A paid order: count the tickets and put everyone on the guest list.
 *
 * @param int $order_id Order ID.
 */
function tlc_events_ticket_record_order( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! $order || $order->get_meta( '_tlc_tickets_recorded' ) ) {
		return;
	}

	$email = strtolower( (string) $order->get_billing_email() );
	$name  = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
	$user  = (int) $order->get_customer_id();
	$at    = current_time( 'mysql', true );
	$found = false;

	foreach ( $order->get_items() as $line ) {
		$occ_id = absint( $line->get_meta( '_tlc_event_id' ) );
		if ( ! $occ_id ) {
			continue;
		}
		$found  = true;
		$qty    = max( 1, (int) $line->get_quantity() );
		$guests = json_decode( (string) $line->get_meta( '_tlc_guests' ), true );
		$guests = is_array( $guests ) ? $guests : array();

		update_post_meta( $occ_id, 'tlc_occ_tickets_sold', tlc_events_tickets_sold( $occ_id ) + $qty );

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

		// The buyer's party: herself plus every guest without a row of her own.
		$party = max( 1, $qty - count( $own_rows ) );
		tlc_events_ticket_write_row( $occ_id, $email, $name, $user, $party, $names, $order_id, $at, '' );

		foreach ( $own_rows as $g ) {
			/* translators: %s: buyer name. */
			$note = $name ? sprintf( __( 'Guest of %s', 'tlc-events' ), $name ) : '';
			tlc_events_ticket_write_row( $occ_id, $g['email'], $g['name'], 0, 1, array(), $order_id, $at, $note );
		}
	}

	if ( $found ) {
		$order->update_meta_data( '_tlc_tickets_recorded', gmdate( 'c' ) );
		$order->save();
	}
}
add_action( 'woocommerce_order_status_processing', 'tlc_events_ticket_record_order' );
add_action( 'woocommerce_order_status_completed', 'tlc_events_ticket_record_order' );

/**
 * Write or add to one attendance row for a ticket.
 *
 * A second order from the same person for the same date adds to her party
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
function tlc_events_ticket_write_row( $occ_id, $email, $name, $user_id, $party, array $names, $order_id, $at, $note ) {
	global $wpdb;
	if ( ! is_email( $email ) ) {
		return;
	}
	$table = tlc_events_attendance_table();
	$prior = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND email = %s", $occ_id, $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$id = tlc_events_attendance_record(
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
 * already checked in stays, since she was there.
 *
 * @param int $order_id Order ID.
 */
function tlc_events_ticket_release_order( $order_id ) {
	global $wpdb;
	$order = wc_get_order( $order_id );
	if ( ! $order || ! $order->get_meta( '_tlc_tickets_recorded' ) || $order->get_meta( '_tlc_tickets_released' ) ) {
		return;
	}
	$table = tlc_events_attendance_table();
	foreach ( $order->get_items() as $line ) {
		$occ_id = absint( $line->get_meta( '_tlc_event_id' ) );
		if ( ! $occ_id ) {
			continue;
		}
		update_post_meta( $occ_id, 'tlc_occ_tickets_sold', max( 0, tlc_events_tickets_sold( $occ_id ) - max( 1, (int) $line->get_quantity() ) ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET rsvp_at = NULL, order_id = 0 WHERE event_id = %d AND order_id = %d AND checked_in_at IS NULL", $occ_id, (int) $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	$order->update_meta_data( '_tlc_tickets_released', gmdate( 'c' ) );
	$order->save();
}
add_action( 'woocommerce_order_status_cancelled', 'tlc_events_ticket_release_order' );
add_action( 'woocommerce_order_status_refunded', 'tlc_events_ticket_release_order' );

/*
 * RSVP list email.
 */

/**
 * Ticket holders join the RSVP list for their date.
 *
 * @param array[] $list Form RSVPs: name, email, party, updates.
 * @param array   $d    Event Date data.
 * @return array[]
 */
function tlc_events_ticket_roster( $list, $d ) {
	global $wpdb;
	if ( 'paid' !== $d['admission'] ) {
		return $list;
	}
	$table = tlc_events_attendance_table();
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND order_id > 0 AND rsvp_at IS NOT NULL", (int) $d['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$by = array();
	foreach ( $list as $r ) {
		$by[ $r['email'] ? strtolower( $r['email'] ) : uniqid( 'r', true ) ] = $r;
	}
	foreach ( (array) $rows as $row ) {
		$label = $row->name ? $row->name : $row->email;
		if ( $row->guest_names ) {
			$label .= ' (' . $row->guest_names . ')';
		}
		$by[ strtolower( $row->email ) ] = array(
			'name'    => $label,
			'email'   => $row->email,
			'party'   => max( 1, (int) $row->party ),
			'updates' => false,
		);
	}
	$list = array_values( $by );
	usort(
		$list,
		function ( $a, $b ) {
			return strcasecmp( $a['name'], $b['name'] );
		}
	);
	return $list;
}
add_filter( 'tlc_events_roster_rsvps', 'tlc_events_ticket_roster', 10, 2 );

/**
 * The "Sold" box on the Event Date screen shows the live count.
 *
 * @param array $field ACF field.
 * @return array
 */
function tlc_events_ticket_sold_field( $field ) {
	$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	if ( ! $post_id ) {
		return $field;
	}
	$sold = tlc_events_tickets_sold( $post_id );
	$left = tlc_events_tickets_left( $post_id );
	/* translators: %d: tickets sold. */
	$msg = sprintf( _n( '%d ticket sold', '%d tickets sold', $sold, 'tlc-events' ), $sold );
	if ( null !== $left ) {
		/* translators: %d: tickets left. */
		$msg .= ', ' . sprintf( __( '%d left', 'tlc-events' ), $left );
	}
	$field['message'] = '<strong>' . esc_html( $msg ) . '</strong>';
	return $field;
}
add_filter( 'acf/load_field/key=field_tlc_occ_tickets_sold_view', 'tlc_events_ticket_sold_field' );
