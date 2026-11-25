<?php
/**
 * Venue page template: the theme's header and footer around the venue
 * markup from includes/venue-page.php. No sidebar, no post meta, no comments.
 *
 * @package TLC_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<div id="main-content">
	<div class="container">
		<div id="content-area" class="clearfix tlc-venue-area">
			<?php
			while ( have_posts() ) {
				the_post();
				echo tlc_events_render_venue_page( get_the_ID() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
			}
			?>
		</div>
	</div>
</div>
<?php
get_footer();
