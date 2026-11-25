=== TLC Events ===
Contributors: andreagodard
Tags: events, calendar, community, fluentcommunity
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Community calendar and member event submission for The Launch Collective SoCo.

== Description ==

Members submit events through a Turnstile-protected front-end form. The calendar
renders upcoming events. Each new submission is announced into the
FluentCommunity Events space feed under the submitting member's name.

Shortcodes:

* `[tlc_event_form]` — submission form, with private-link editing
* `[tlc_event_calendar]` — the calendar, `show="upcoming"` or `show="all"`
* `[tlc_my_events]` — a logged-in member's own submissions

== Installation ==

1. Upload to `wp-content/plugins/` and activate.
2. Add `define( 'TLC_TURNSTILE_SECRET_KEY', '...' );` to `wp-config.php`.
3. Place the shortcodes on their pages.

== Changelog ==

= 1.0.0 =
* Initial repository commit. Migrated out of the tlc-child theme.
