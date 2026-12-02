<?php
/**
 * Program Filters block: front-end output.
 *
 * A normal GET form (works without JavaScript), plus a live summary
 * ("4 programs · Clear filters"). With JavaScript, view.js swaps the
 * program grid in place on every change, without reloading the page.
 *
 * The summary is a router region: it is replaced with the new page's
 * version on each change. The form is not, so typing is never interrupted.
 *
 * @package GrantPortal
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

declare( strict_types = 1 );

use GrantPortal\PostTypes\Program;
use GrantPortal\Query\ProgramFilters;
use GrantPortal\Taxonomies\FocusArea;
use GrantPortal\Taxonomies\ProgramType;

defined( 'ABSPATH' ) || exit;

$grant_portal_filters = ProgramFilters::from_request();
$grant_portal_url     = (string) get_post_type_archive_link( Program::POST_TYPE );
$grant_portal_id      = wp_unique_id( 'gp-filters-' );

/**
 * Terms for a dropdown: only ones with programs in them.
 *
 * @var array<int, WP_Term> $grant_portal_focus_terms
 * @var array<int, WP_Term> $grant_portal_type_terms
 */
$grant_portal_focus_terms = get_terms(
	array(
		'taxonomy'   => FocusArea::TAXONOMY,
		'hide_empty' => true,
	)
);
$grant_portal_type_terms  = get_terms(
	array(
		'taxonomy'   => ProgramType::TAXONOMY,
		'hide_empty' => true,
	)
);
$grant_portal_focus_terms = is_array( $grant_portal_focus_terms ) ? $grant_portal_focus_terms : array();
$grant_portal_type_terms  = is_array( $grant_portal_type_terms ) ? $grant_portal_type_terms : array();

$grant_portal_sorts = array(
	'deadline' => __( 'Deadline: soonest first', 'grant-portal' ),
	'award'    => __( 'Largest award', 'grant-portal' ),
	'newest'   => __( 'Newest', 'grant-portal' ),
);

// Result count: only on the real listing (not in the editor preview).
global $wp_query;
$grant_portal_on_listing = $wp_query instanceof WP_Query && $wp_query->is_main_query() && ( $wp_query->is_post_type_archive( Program::POST_TYPE ) || $wp_query->is_tax( array( FocusArea::TAXONOMY, ProgramType::TAXONOMY ) ) );
$grant_portal_found      = $grant_portal_on_listing ? (int) $wp_query->found_posts : null;
?>
<div
	<?php echo get_block_wrapper_attributes( array( 'class' => 'gp-filters' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>
	data-wp-interactive="grant-portal/program-filters"
	data-wp-init="callbacks.init"
	data-wp-class--is-enhanced="context.enhanced"
	<?php echo wp_interactivity_data_wp_context( array( 'enhanced' => false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>
>
	<form
		class="gp-filters__form"
		role="search"
		method="get"
		action="<?php echo esc_url( $grant_portal_url ); ?>"
		data-wp-on--submit="actions.submit"
	>
		<div class="gp-filters__field gp-filters__field--search">
			<label class="gp-form__label" for="<?php echo esc_attr( $grant_portal_id ); ?>-q"><?php esc_html_e( 'Search', 'grant-portal' ); ?></label>
			<input
				class="gp-form__input"
				type="search"
				id="<?php echo esc_attr( $grant_portal_id ); ?>-q"
				name="q"
				value="<?php echo esc_attr( $grant_portal_filters->search ); ?>"
				placeholder="<?php esc_attr_e( 'Program name or topic', 'grant-portal' ); ?>"
				maxlength="100"
				data-wp-on--input="actions.search"
			/>
		</div>

		<?php if ( $grant_portal_focus_terms ) : ?>
			<div class="gp-filters__field">
				<label class="gp-form__label" for="<?php echo esc_attr( $grant_portal_id ); ?>-focus"><?php esc_html_e( 'Focus area', 'grant-portal' ); ?></label>
				<select class="gp-form__input" id="<?php echo esc_attr( $grant_portal_id ); ?>-focus" name="focus" data-wp-on--change="actions.update">
					<option value=""><?php esc_html_e( 'All focus areas', 'grant-portal' ); ?></option>
					<?php foreach ( $grant_portal_focus_terms as $grant_portal_term ) : ?>
						<option value="<?php echo esc_attr( $grant_portal_term->slug ); ?>" <?php selected( $grant_portal_filters->focus, $grant_portal_term->slug ); ?>><?php echo esc_html( $grant_portal_term->name ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		<?php endif; ?>

		<?php if ( $grant_portal_type_terms ) : ?>
			<div class="gp-filters__field">
				<label class="gp-form__label" for="<?php echo esc_attr( $grant_portal_id ); ?>-type"><?php esc_html_e( 'Type', 'grant-portal' ); ?></label>
				<select class="gp-form__input" id="<?php echo esc_attr( $grant_portal_id ); ?>-type" name="type" data-wp-on--change="actions.update">
					<option value=""><?php esc_html_e( 'All types', 'grant-portal' ); ?></option>
					<?php foreach ( $grant_portal_type_terms as $grant_portal_term ) : ?>
						<option value="<?php echo esc_attr( $grant_portal_term->slug ); ?>" <?php selected( $grant_portal_filters->type, $grant_portal_term->slug ); ?>><?php echo esc_html( $grant_portal_term->name ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		<?php endif; ?>

		<div class="gp-filters__field">
			<label class="gp-form__label" for="<?php echo esc_attr( $grant_portal_id ); ?>-sort"><?php esc_html_e( 'Sort by', 'grant-portal' ); ?></label>
			<select class="gp-form__input" id="<?php echo esc_attr( $grant_portal_id ); ?>-sort" name="sort" data-wp-on--change="actions.update">
				<?php foreach ( $grant_portal_sorts as $grant_portal_value => $grant_portal_label ) : ?>
					<option value="<?php echo esc_attr( $grant_portal_value ); ?>" <?php selected( $grant_portal_filters->sort, $grant_portal_value ); ?>><?php echo esc_html( $grant_portal_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>

		<div class="gp-filters__bottom">
			<label class="gp-filters__check">
				<input type="checkbox" name="closed" value="1" <?php checked( $grant_portal_filters->include_closed ); ?> data-wp-on--change="actions.update" />
				<?php esc_html_e( 'Include closed programs', 'grant-portal' ); ?>
			</label>

			<?php // Without JavaScript, this applies the filters; with it, changes apply by themselves. ?>
			<button type="submit" class="gp-filters__apply wp-element-button"><?php esc_html_e( 'Apply filters', 'grant-portal' ); ?></button>
		</div>
	</form>

	<?php if ( null !== $grant_portal_found ) : ?>
		<p
			class="gp-filters__summary"
			data-wp-interactive="grant-portal/program-filters"
			data-wp-router-region="grant-portal/program-filters-summary"
			aria-live="polite"
		>
			<span>
				<?php
				printf(
					/* translators: %s: Number of programs found. */
					esc_html( _n( '%s program', '%s programs', $grant_portal_found, 'grant-portal' ) ),
					esc_html( number_format_i18n( $grant_portal_found ) )
				);
				?>
			</span>

			<?php if ( $grant_portal_filters->is_active() ) : ?>
				<span aria-hidden="true">·</span>
				<a href="<?php echo esc_url( $grant_portal_url ); ?>" data-wp-on--click="actions.clear"><?php esc_html_e( 'Clear filters', 'grant-portal' ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>
</div>
