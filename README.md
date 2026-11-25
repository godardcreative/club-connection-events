# Club Connection Events

Events and tastings for Club Connection Pro. Forked from tlc-events 1.10.2
(commit 7f56a1e) and rebuilt for jaclynnreneewines.com, with the goal of
selling it as a Club Connection add-on.

Requires WooCommerce. Reads Club Connection Pro when it is active; without
it, events still run and everyone pays the general price. ACF (free) edits
the fields; without it, everything still displays.

## The model

- **Event** (`cce_event`): Harvest Party, Library Tasting. Description, usual
  time and venue, general price, club price, RSVPs on or off.
- **Event Date** (`cce_event_date`): one time it happens, at
  `/event/{event}/{Y-m-d}/`. Blank fields fall back to the Event.
- **Venue** (`cce_host`): the place, with a public page at `/venues/{slug}/`.

A one-time event is an Event with one date.

## Free dates: the RSVP form

Built in. No form plugin. Name, email, party size; signed-in guests are
prefilled. Spam checks: honeypot, signed timing token, five tries per ten
minutes per visitor, and Cloudflare Turnstile when both keys are saved in
Events > Settings. RSVPs land in the `cce_attendance` table. Confirmation
and notices render in WooCommerce's email template.

Cancel: signed link in the confirmation email, "Can't make it?" in My
Account > Events, or Cancel on the door list.

## Paid dates: tickets

Unchanged from tlc-events: one hidden WooCommerce product sells every paid
date, priced on the server from the Event Date. New here:

- **Club price.** `cce_events_ticket_price_for( $occ_id, $user_id )` is the
  only place that decides. Active members get the club price; paused
  members, guests and signed-out members get the general price. The cart
  re-prices on every total, so signing in at checkout lowers it.
- **Per-tier later.** Filter `cce_events_ticket_price_for` gets the
  member's `tier_id`. Add a per-tier field and a filter; the cart code does
  not change.
- **Classic checkout only.** Ticket lines are refused on the Store API
  (block cart and checkout) with a readable message.

## Club Connection, read-only

`includes/club.php` is the only file that reads membership:
`wineClubMembershipLevel` (scalar or serialized array, last entry wins, never
`$val[0]`), the `wineClubMembershipLevels` table, and `wineClubProcesManully`
for paused. It never writes, and never reads Square custom attributes.

## Door list

Events > Door List (Editors, Shop Managers, Admins). Name, club badge,
people, RSVP or ticket, a box to tick. Ticks save one at a time. Add
walk-ins at the bottom. Print or save as PDF in the same style as Club
Connection Pro's pickup sign-in sheet.

## Shortcodes

`[cce_events_list]`, `[cce_events_rotator]`, `[cce_events_next]`,
`[cce_events_coming]`, `[cce_events_subscribe]`, `[cce_next_date series=""]`,
`[cce_event_date part="hero|host|rsvp|more"]`, `[cce_my_events]`.

## Cut from tlc-events

FluentCommunity (adapter, menu item, space posts, profile sync), Fluent
Forms (RSVP forms, entry tables, check-in form), member event submission
(form, Turnstile-gated handler, edit keys, Community Calendar), profile
check-in and Ask & Offer, "Who you met", one-off `event` posts.
