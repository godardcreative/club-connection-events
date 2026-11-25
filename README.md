# TLC Events

The community calendar for The Launch Collective SoCo. Members submit their own
events, the calendar renders them, and each new event is announced into the
FluentCommunity Events space feed under the submitting member's name.

Runs on tlcsoco.com. WordPress + Divi, WP Engine.

> **Ownership:** this code is Andrea Godard's, licensed to TLC SoCo for use.
> The data belongs to TLC. The code is portable.

## Required configuration

The plugin needs the Cloudflare Turnstile **secret** key, which is **not** in
this repository. Set it either way:

- **Events > Settings** in wp-admin: paste it once; it is stored in the
  database, never shown again, and survives plugin uploads.
- **`wp-config.php`**, above the "stop editing" line (wins when both are set):

```php
define( 'TLC_TURNSTILE_SECRET_KEY', 'your-cloudflare-turnstile-secret' );
```

Without either, Turnstile verification fails closed, every submission is rejected,
and an admin notice says so. That is deliberate. An unverified submission is
never quietly accepted.

The Turnstile **site** key is public, ships in the form markup, and carries a
default in `tlc-events.php`. Override it from `wp-config.php` if the widget is
ever rotated.

## What's here

```
tlc-events.php          Constants, module loading, activation, admin notice
includes/
  cpt.php               The `event` post type
  submission.php        admin-post handler: Turnstile, rate limit, nonce, create/edit
  shortcodes.php        [tlc_event_form] and [tlc_event_calendar]
  my-events.php         [tlc_my_events] — a member's own submissions
  class-tlc-fluent-adapter.php
                        >>> the ONLY place this plugin calls FluentCommunity <<<
```

### Public contracts, do not rename

These are load-bearing on the live site. Changing any of them breaks published
URLs, existing pages, or stored data.

| Thing | Value | Why it's frozen |
|---|---|---|
| Post type | `event` | Permalinks are `/event/{slug}/`. Rank Math sitemaps and the Redirection plugin are keyed to them. |
| Shortcodes | `[tlc_event_form]`, `[tlc_event_calendar]`, `[tlc_my_events]` | Placed on live pages. |
| Meta keys | `event_date`, `event_time`, `event_end_time`, `ticket_link`, `event_description`, `tlc_edit_key` | Existing rows. |
| Query args | `tlc_edit_id`, `tlc_edit_key`, `tlc_event_success`, `tlc_event_id`, `tlc_event_key` | Private edit links already in members' hands. |

## The FluentCommunity adapter

`includes/class-tlc-fluent-adapter.php` is the single seam. Every call is
guarded: with FluentCommunity inactive the plugin still activates, the calendar
still renders, and submissions still work. Confirmed against FluentCommunity
**2.8.0**:

- `\FluentCommunity\App\Services\FeedsHelper::createFeed( array $data )` — keys `message`, `title`, `user_id`, `space_id`, `type`
- `\FluentCommunity\App\Services\Helper::addToSpace( $space, $userId, $role, $by )`
- `\FluentCommunity\App\Services\Helper::isUserInSpace( $userId, $spaceId )`
- `\FluentCommunity\App\Models\Space::where( 'slug', $slug )->first()`

Re-confirm these on any FluentCommunity major version bump.

## Filters

| Filter | Default | Use |
|---|---|---|
| `tlc_events/target_space_slug` | `events` | Which FluentCommunity space receives event posts |
| `tlc_events/post_to_space` | `true` | Turn the space announcement off entirely |
| `tlc_events/space_feed_data` | array | Reshape the feed payload |
| `tlc_events/space_feed_message` | markdown | Rewrite the announcement copy |
| `tlc_events/my_events_page_url` | `/my-events/` | Where the community menu item points |
| `tlc_events/submission_page_url` | `/community-calendar/` | Where private edit links point |
| `tlc_events/trust_cloudflare_ip` | `true` | Trust `HTTP_CF_CONNECTING_IP` for rate limiting |

## Known gaps

- **Submissions publish immediately.** Any logged-in member's event goes live
  with no moderation queue. Fine while the community is small and everyone
  knows each other. Revisit before the member count grows.
- **Private edit keys travel in the URL query string.** They land in browser
  history, referrer headers, and server logs. The tradeoff buys editing without
  an account, which was the point. Worth revisiting if it ever matters.
- **Venues and RSVPs are not built.** An earlier scaffold sketched a `tlc_venue`
  post type, a venue intake form, and an RSVP table. None of it shipped. See the
  build order in the original spec.
- **Inline CSS.** Styles live in the shortcode output, carried over from the
  child theme. Should move to an enqueued stylesheet.

## Series, dates, and hosts (1.1.0)

Recurring gatherings split into three parts:

- **Series**: an existing `event` post with "This is a recurring series" on
  (Sip & Mingle, Coffee & Convo). Holds the usual start/end time, an optional
  usual host, a card summary, a rhythm label, and an optional **Series page**:
  the Divi page people actually visit (`/events/sip-mingle/`). With a page
  linked, dates live under it (`/events/sip-mingle/2026-10-13/`) and the
  series' own `/event/` address forwards to the page (301).
- **Event Dates** (`tlc_occurrence`): one per gathering, under the series
  page, or at `/event/{series-slug}/{Y-m-d}/` when no page is linked. Title and slug write themselves. Blank
  times or host fall back to the series. No host = shows as a save-the-date
  ("Venue announced soon") until one is added.
- **Hosts** (`tlc_host`): entered once, picked on every date. No public page.

Both live under the Events menu. The three field groups ship as ACF Local
JSON in `acf-json/` and appear in ACF > Field Groups beside "Event Details"
(first time: "Sync available", then Sync to make them editable there). Edits
to `group_tlc_*` groups save back into `acf-json/`; every other group saves
where it always has. An edit made on the live site lands in the plugin folder
on the server: copy that JSON into this repo before the next upload, or the
upload replaces it.

| Shortcode | What it shows |
|---|---|
| `[tlc_events_list]` | Every upcoming date and one-off event, soonest first. `series="sip-mingle"`, `include="series"`, `limit="6"` |
| `[tlc_events_rotator]` | The next few as scrolling cards for the homepage. `count="4"`, `series`, `include` |
| `[tlc_events_subscribe]` | Google and Apple/Outlook subscribe links for the calendar feed. `series` |
| `[tlc_next_date series="sip-mingle"]` | The next date of one series with host, address, and access notes, for its Divi page. `empty="..."` sets the text when nothing is scheduled |

`include="community"` on `[tlc_events_list]` shows only one-off events (the
community calendar). Every query passes `ignore_custom_sort` so the site's Post
Types Order autosort cannot reorder dates.

### The Event Date page

Each date page renders the full layout from `includes/occurrence-page.php`:
date hero with series, when/where/admission, RSVP and Add to calendar, an
"Invite a friend" row (copy link, text, email), the host's story with address
and access, the RSVP form, and the next dates in the series. No host yet: a
save-the-date box takes the host block's place.

- Series fields feed it: **Run of the evening** ("Introductions at 6:15") and
  **RSVP form ID** (Fluent Forms; Sip & Mingle 4, Coffee & Convo 5).
- In Divi, add a Theme Builder template for Event Dates. Either give its body
  one Post Content module (the whole page), or build it from Divi rows using
  `[tlc_event_date part="hero"]`, `part="host"`, `part="rsvp"`, `part="more"`
  in Text or Code modules, with your own Divi sections between them.
- In each RSVP form, add a hidden field with default value `{embed_post.title}`
  so every entry records which date it was for.
- Add to calendar downloads one date: `/calendar-feed/?date={id}`.

Calendar feed: `/calendar-feed/` (or `?series=sip-mingle`). No `.ics`
extension on purpose: WP Engine serves file extensions from disk and would
404 before WordPress sees the request.

New frozen contracts: post types `tlc_occurrence`, `tlc_host`; meta prefixes
`tlc_series_`, `tlc_occ_`, `tlc_host_`, and `tlc_is_series`; the date URL
shapes; `/calendar-feed/`; option `tlc_events_series_paths`.

Nothing changes on the live site until an event is marked as a series. The
existing "Event Details" field group, the submission form, edit links,
`[tlc_event_calendar]`, `[tlc_my_events]`, and the FluentCommunity announcement
are untouched.

Not built yet: RSVPs, host headcount email, WooCommerce ticket integration,
member-free tickets, an Event editor role.

## Events hub (1.2.0)

One page for every upcoming gathering:

- `[tlc_events_next count="4"]` Next up: dates with a confirmed host (and TLC one-offs) as clickable blocks.
- `[tlc_events_coming count="4" months="3"]` Coming up: save-the-dates and community events grouped by month, with series filters and "Show more dates". Keep `count` the same as on `[tlc_events_next]` so nothing repeats.
- `[tlc_events_subscribe]` calendar buttons on the site feed (`/calendar-feed/`).

## Cancelling an RSVP (1.9.0)

`includes/cancel.php`. One function, `tlc_events_cancel_rsvp()`, trashes the Fluent Forms entry (the RSVP list to hello@ skips trashed entries) and clears `rsvp_at` on the attendance row, stamping `cancelled_at` so the history stays. A new RSVP from the same person clears `cancelled_at`.

Three ways in:
- **Confirmation email:** "Plans changed? Cancel your RSVP." The link is `/?tlc_rsvp_cancel=<entry>&k=<key>`, where the key is an HMAC of entry ID and email. No login needed. Opening the link shows a confirm page; only the button (a POST) cancels, so mail scanners that prefetch links cancel nothing. Page is uncached and noindexed.
- **My Events > You're going:** "Can't make it?" under each RSVP card (not under paid tickets).
- **wp-admin:** trash the entry in Fluent Forms. `fluentform/after_submission_status_update` clears the attendance row; restoring the entry puts the RSVP back. Deleting entries does the same.

A self-serve cancel emails hello@ ("RSVP cancelled: name, event"). Admin cancels send nothing. Filters: `tlc_events_cancel_notify`, `tlc_events_cancel_notify_to`. Action: `tlc_events_rsvp_cancelled( $entry, $by )`.

Paid tickets are out of scope: a WooCommerce refund releases the seat. Attendance table is DB version 3 (`cancelled_at`).

## Attendance and check-in (1.6.0)

One printed QR code points at the check-in page (`/event-check-in/`, Fluent
Form 7). RSVPs come from the series RSVP forms (4 and 5). Both now land in one
table, `{prefix}tlc_attendance`: one row per person per event, matched by
WordPress account when logged in, else by email. An RSVP and a later check-in
by the same person share a row.

- **Check-ins** are assigned to whatever Event Date (or one-off event) is on
  the day they were sent; closest start time wins.
- **RSVPs** go to the Event Date page they were sent from, or, sent from a
  series page, that series' next date.
- **Guests** count. When a guest later joins with the same email,
  `user_register` links their past rows.
- **Backfill:** past Fluent Forms entries load once, 300 per admin page load,
  then stop (`tlc_events_attendance_backfilled`).

### Community profile

Each form carries a "Have a TLC community account? Log in" block (Custom HTML,
classes `tlc-checkin-login` / `tlc-rsvp-login`). The plugin hides it for
logged-in visitors.

For a logged-in member on the check-in form:

- **Prefill** (empty fields only): Company from the custom profile field
  "Business name", URL from the built-in Website, Instagram / Facebook /
  LinkedIn from the profile's social links, Ask or Offer from the custom
  field "Current ask / offer".
- **After she checks in:** her Ask or Offer replaces "Current ask / offer" on
  her profile; anything she typed into a field that is blank on her profile
  fills it; nothing on her profile is overwritten.
- **Share checkbox** (`share_ask_offer`): ticked, her Ask or Offer posts to the
  Ask & Offer Thread space (slug `needs`) under her name, with "Shared at
  {series}, {date}". Once per check-in. Guests are never posted.

Custom fields are found by label, so a slug change does not break them.

| Filter | Default | Use |
|---|---|---|
| `tlc_events_checkin_form_id` | `7` | The check-in form |
| `tlc_events_checkin_fields` | form 7 names | Map form fields to meanings |
| `tlc_events_checkin_event` | matched ID | Override which event a check-in counts toward |
| `tlc_events_ask_offer_space_slug` | `needs` | Space shared asks post to |
| `tlc_events_ask_offer_message` | markdown | Rewrite the thread post |
| `tlc_events/profile_field_labels` | Business name, Current ask / offer | Custom field labels |

Action `tlc_events/checked_in( $row_id, $form_data, $user_id )` fires after a
check-in is recorded.

New frozen contracts: table `tlc_attendance`; options
`tlc_events_attendance_db`, `tlc_events_attendance_backfilled`,
`tlc_events_attendance_backfill_cursor`; form field name `share_ask_offer`.
