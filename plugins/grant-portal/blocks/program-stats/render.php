<?php
/**
 * Funding Stats block: front-end output.
 *
 *     3            ₹1.45 Cr            ₹15.7 L
 *     open         available to        awarded to
 *     programs     apply for           9 projects
 *
 * Numbers come from Awards\FundingStats (cached for a few minutes).
 * The "awarded" figure is hidden until something has been awarded.
 *
 * @package GrantPortal
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types = 1 );

defined( 'ABSPATH' ) || exit;

$grant_portal_stats = \GrantPortal\plugin()->funding_stats()->get();

$grant_portal_items = array(
	array(
		'value' => number_format_i18n( $grant_portal_stats['open'] ),
		/* translators: Label under the number of open programs. */
		'label' => _n( 'open program', 'open programs', $grant_portal_stats['open'], 'grant-portal' ),
	),
);

if ( ! $grant_portal_stats['available']->is_zero() ) {
	$grant_portal_items[] = array(
		'value' => $grant_portal_stats['available']->format_short(),
		'label' => __( 'available to apply for', 'grant-portal' ),
	);
}

if ( $grant_portal_stats['awards'] > 0 ) {
	$grant_portal_items[] = array(
		'value' => $grant_portal_stats['awarded']->format_short(),
		'label' => sprintf(
			/* translators: %s: Number of projects awarded. */
			_n( 'awarded to %s project', 'awarded to %s projects', $grant_portal_stats['awards'], 'grant-portal' ),
			number_format_i18n( $grant_portal_stats['awards'] )
		),
	);
}
?>
<dl <?php echo get_block_wrapper_attributes( array( 'class' => 'gp-stats' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>>
	<?php foreach ( $grant_portal_items as $grant_portal_item ) : ?>
		<div class="gp-stats__item">
			<dt class="gp-stats__label"><?php echo esc_html( $grant_portal_item['label'] ); ?></dt>
			<dd class="gp-stats__value"><?php echo esc_html( $grant_portal_item['value'] ); ?></dd>
		</div>
	<?php endforeach; ?>
</dl>
