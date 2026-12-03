<?php
/**
 * Title: News card
 * Slug: grant-portal-theme/post-card
 * Categories: query
 * Inserter: false
 * Description: One news post in a list: category, title, date and summary. Used inside Query Loops (news page, category archives).
 *
 * @package GrantPortalTheme
 */

?>
<!-- wp:group {"className":"post-card","style":{"spacing":{"padding":{"top":"24px","bottom":"24px","left":"24px","right":"24px"},"blockGap":"10px"},"border":{"width":"1px","radius":"12px"},"dimensions":{"minHeight":"100%"}},"backgroundColor":"base","borderColor":"border","layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch"}} -->
<div class="wp-block-group post-card has-border-color has-border-border-color has-base-background-color has-background" style="border-width:1px;border-radius:12px;min-height:100%;padding-top:24px;padding-right:24px;padding-bottom:24px;padding-left:24px">

	<!-- wp:post-terms {"term":"category","textColor":"primary","fontSize":"x-small","style":{"typography":{"fontWeight":"600","letterSpacing":"0.08em","textTransform":"uppercase"}}} /-->

	<!-- wp:post-title {"level":2,"isLink":true,"fontSize":"medium","style":{"elements":{"link":{"color":{"text":"var:preset|color|contrast"}}}}} /-->

	<!-- wp:post-date {"textColor":"muted","fontSize":"x-small"} /-->

	<!-- wp:post-excerpt {"excerptLength":24,"textColor":"muted","fontSize":"small"} /-->

</div>
<!-- /wp:group -->
