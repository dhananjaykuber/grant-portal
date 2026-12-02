<?php
/**
 * Title: Program card
 * Slug: grant-portal-theme/program-card
 * Categories: query
 * Inserter: false
 * Description: One program in a list: type, title, largest award, summary and deadline. Used inside Query Loops (programs archive, home page).
 *
 * @package GrantPortalTheme
 */

?>
<!-- wp:group {"className":"program-card","style":{"spacing":{"padding":{"top":"24px","bottom":"24px","left":"24px","right":"24px"},"blockGap":"12px"},"border":{"width":"1px","radius":"12px"},"dimensions":{"minHeight":"100%"}},"backgroundColor":"base","borderColor":"border","layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch"}} -->
<div class="wp-block-group program-card has-border-color has-border-border-color has-base-background-color has-background" style="border-width:1px;border-radius:12px;min-height:100%;padding-top:24px;padding-right:24px;padding-bottom:24px;padding-left:24px">

	<!-- wp:post-terms {"term":"gp_program_type","textColor":"muted","fontSize":"x-small","style":{"typography":{"fontWeight":"600","letterSpacing":"0.08em","textTransform":"uppercase"}}} /-->

	<!-- wp:post-title {"level":2,"isLink":true,"fontSize":"medium","style":{"elements":{"link":{"color":{"text":"var:preset|color|contrast"}}}}} /-->

	<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"grant-portal/program","args":{"key":"max_award"}}}},"textColor":"contrast","style":{"typography":{"fontWeight":"700"}}} -->
	<p class="has-contrast-color has-text-color" style="font-weight:700"><?php echo esc_html_x( 'Up to ₹0', 'Placeholder, replaced by the program\'s largest award', 'grant-portal-theme' ); ?></p>
	<!-- /wp:paragraph -->

	<!-- wp:post-excerpt {"excerptLength":20,"textColor":"muted","fontSize":"small"} /-->

	<!-- wp:grant-portal/program-deadline {"style":{"spacing":{"margin":{"top":"auto"}}}} /-->

</div>
<!-- /wp:group -->
