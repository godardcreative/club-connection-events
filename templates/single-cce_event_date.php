<?php
/**
 * Event Date page for classic themes: the theme's header and footer around
 * the plugin's full-width page, with no post title, byline or sidebar.
 *
 * @package CCE_Events
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

while ( have_posts() ) :
	the_post();
	$cce_data = cce_events_occurrence_data( get_the_ID() );
	wp_enqueue_style( 'cce-events-listing' );
	?>
	<div id="main-content" class="cce-edp-wrap">
		<?php
		if ( $cce_data ) {
			echo cce_events_render_occurrence_full( $cce_data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
		}
		?>
	</div>
	<?php
endwhile;

get_footer();
