=== Club Connection Events ===
Contributors: andreagodard
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 0.2.3
License: GPLv2 or later

Events and tastings for Club Connection Pro: RSVPs, tickets with club pricing, and a door list.

== Changelog ==

= 0.2.3 =
* RSVPs on or off for the whole site in Events > Settings. Turn them off to list events for promotion only. An Event's own Take RSVPs switch still wins once saved.
* Event blocks read Details, not RSVP and details, when a free date takes no RSVPs.

= 0.2.2 =
* Club tickets per member: a limit on how many tickets each active member gets at the club price for each date, counted across orders. Tickets past it are at the general price. Set on the Event, or on one date.
* The club price comes off as a discount line in the cart, so one order can mix club and general tickets.

= 0.2.1 =
* Ticket and RSVP buttons keep white text on themes that restyle buttons.

= 0.2.0 =
* New Event Date page: photo banner, details strip, the event description and venue beside a ticket or RSVP box that stays in view.
* Classic themes get a full-width template with no post title, byline or blog sidebar.
* Brand settings: main color, accent color, heading font.
* A $0 ticket reads Free on the button.

= 0.1.6 =
* Dates box on the Event screen: lists the Event's dates and adds a new one with the Event already chosen.
* A published Event with no dates says why it is not on the Events page yet.
* A club price of 0 reads "Free for club members".

= 0.1.5 =
* Default venue in Events > Settings. Events and dates without a venue of their own use it.

= 0.1.4 =
* Events open in the classic edit screen, with their fields full width.
* The Event Date screen says to add an Event first when none is published.

= 0.1.3 =
* Define the three color variables (copper, line, tint) the stylesheet used but never set, so borders and tints show on every theme.

= 0.1.2 =
* [cce_events_next empty=""] prints nothing when no dates are confirmed, so an events page shows one message instead of two.

= 0.1.1 =
* Ticket prices are never discounted again by Club Connection Pro's member discount, which applies to products in a tier's discount categories.

= 0.1.0 =
* First build, forked from tlc-events 1.10.2.
* Built-in RSVP form replaces Fluent Forms.
* Club price on tickets for active Club Connection members.
* Door list with tick-to-check-in, walk-ins, and a printable sheet.
* Emails use WooCommerce's email template.
* My Account > Events tab.
