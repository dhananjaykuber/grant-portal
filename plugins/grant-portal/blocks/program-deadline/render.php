<?php
/**
 * Program Deadline block: front-end output.
 *
 * Shows "Closes in 12 days" as a badge. The badge colour follows the
 * state: is-open, is-closing-soon (7 days or less) or is-closed.
 * Hovering shows the full date. Outputs nothing if no deadline is set.
 *
 * @package GrantPortal
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var string               $content    Inner content (unused).
 * @var WP_Block             $block      Block instance.
 */

declare( strict_types = 1 );

use GrantPortal\Domain\Deadline;
use GrantPortal\Meta\ProgramMeta;

defined( 'ABSPATH' ) || exit;

$grant_portal_post_id  = (int) ( $block->context['postId'] ?? get_the_ID() );
$grant_portal_deadline = Deadline::from_meta( (string) get_post_meta( $grant_portal_post_id, ProgramMeta::DEADLINE, true ) );

if ( null === $grant_portal_deadline ) {
	return;
}

$grant_portal_wrapper = get_block_wrapper_attributes(
	array(
		'class' => 'is-' . $grant_portal_deadline->state()->value,
		'title' => $grant_portal_deadline->format_date(),
	)
);
?>
<p <?php echo $grant_portal_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false">
		<circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2"/>
		<path d="M12 7v5l3 2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
	</svg>
	<time datetime="<?php echo esc_attr( $grant_portal_deadline->closes_at()->format( DATE_ATOM ) ); ?>">
		<?php echo esc_html( $grant_portal_deadline->label() ); ?>
	</time>
</p>
