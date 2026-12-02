<?php
/**
 * Application Form block: front-end output.
 *
 * Prints the whole step-by-step form from Applications\FormSchema.
 * view.js then starts or resumes the applicant's draft through the REST API
 * (Rest\ApplicationsEndpoint), fills in saved values, moves between steps,
 * saves drafts and submits, all without reloading the page.
 *
 * URL: /apply/?program=38
 *
 * @package GrantPortal
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var string               $content    Inner content (unused).
 * @var WP_Block             $block      Block instance.
 */

declare( strict_types = 1 );

use GrantPortal\Applications\ApplyPage;
use GrantPortal\Applications\DashboardPage;
use GrantPortal\Applications\FormSchema;
use GrantPortal\Domain\Deadline;
use GrantPortal\Domain\Money;
use GrantPortal\Meta\ProgramMeta;
use GrantPortal\PostTypes\Program;
use GrantPortal\Rest\ApplicationsEndpoint;
use GrantPortal\Rest\RegistrationEndpoint;
use GrantPortal\Users\AccountLinks;
use GrantPortal\Users\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Prints a short message instead of the form, with an optional link.
 *
 * @param string $text      Message.
 * @param string $link_url  Link URL.
 * @param string $link_text Link text.
 */
$grant_portal_message = static function ( string $text, string $link_url = '', string $link_text = '' ): void {
	printf(
		'<div %1$s><p class="gp-form__notice is-info">%2$s %3$s</p></div>',
		get_block_wrapper_attributes(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress.
		esc_html( $text ),
		$link_url ? '<a href="' . esc_url( $link_url ) . '">' . esc_html( $link_text ) . '</a>' : ''
	);
};

// Normally ApplyPage redirects logged-out visitors to log in before the page loads.
if ( ! is_user_logged_in() ) {
	$grant_portal_message( __( 'Please log in to apply.', 'grant-portal' ), home_url( AccountLinks::LOGIN_PATH ), __( 'Log in', 'grant-portal' ) );
	return;
}

if ( ! current_user_can( Roles::CAP_SUBMIT ) ) {
	$grant_portal_message( __( 'Only applicant accounts can apply for programs.', 'grant-portal' ) );
	return;
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: which program to show.
$grant_portal_program_id = isset( $_GET[ ApplyPage::PROGRAM_ARG ] ) ? absint( $_GET[ ApplyPage::PROGRAM_ARG ] ) : 0;

if ( Program::POST_TYPE !== get_post_type( $grant_portal_program_id ) || 'publish' !== get_post_status( $grant_portal_program_id ) ) {
	$grant_portal_message( __( 'Please choose a program to apply for.', 'grant-portal' ), (string) get_post_type_archive_link( Program::POST_TYPE ), __( 'Browse programs', 'grant-portal' ) );
	return;
}

$grant_portal_schema    = new FormSchema();
$grant_portal_steps     = $grant_portal_schema->steps();
$grant_portal_max_award = new Money( absint( get_post_meta( $grant_portal_program_id, ProgramMeta::MAX_AWARD, true ) ) );
$grant_portal_deadline  = Deadline::from_meta( (string) get_post_meta( $grant_portal_program_id, ProgramMeta::DEADLINE, true ) );

// Field rules for the live checks in view.js (same rules the server uses).
$grant_portal_js_fields = array_map(
	static fn( array $field ): array => array_intersect_key( $field, array_flip( array( 'step', 'type', 'label', 'required', 'max_length', 'min', 'max', 'options', 'max_lines', 'accept', 'max_size' ) ) ),
	$grant_portal_schema->fields()
);

/**
 * Prints one form field.
 *
 * @param string               $name  Field name.
 * @param array<string, mixed> $field Field settings from FormSchema.
 */
$grant_portal_field = static function ( string $name, array $field ) use ( $grant_portal_max_award ): void {
	$id       = 'gp-apply-' . str_replace( '_', '-', $name );
	$type     = (string) $field['type'];
	$help     = (string) ( $field['help'] ?? '' );
	$optional = empty( $field['required'] ) ? ' <span class="gp-form__optional">' . esc_html__( '(optional)', 'grant-portal' ) . '</span>' : '';
	$max_len  = isset( $field['max_length'] ) ? (int) $field['max_length'] : 0;
	?>
	<div class="gp-form__field gp-form__field--<?php echo esc_attr( $type ); ?><?php echo 'half' === ( $field['width'] ?? '' ) ? ' gp-form__field--half' : ''; ?>" data-field="<?php echo esc_attr( $name ); ?>">

		<?php if ( 'checkbox' === $type ) : ?>
			<label class="gp-form__check">
				<input id="<?php echo esc_attr( $id ); ?>" type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1">
				<?php echo esc_html( (string) $field['label'] ); ?>
			</label>

		<?php elseif ( 'file' === $type ) : ?>
			<?php
			$accept = array_map( static fn( string $extension ): string => '.' . $extension, (array) $field['accept'] );
			?>
			<span class="gp-form__label" id="<?php echo esc_attr( $id ); ?>-label"><?php echo esc_html( (string) $field['label'] ) . $optional; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $optional is built from escaped parts above. ?></span>

			<div class="gp-upload">
				<?php // No file yet: choose one. ?>
				<div class="gp-upload__empty">
					<input
						class="gp-upload__input"
						id="<?php echo esc_attr( $id ); ?>"
						type="file"
						name="<?php echo esc_attr( $name ); ?>"
						accept="<?php echo esc_attr( implode( ',', $accept ) ); ?>"
						aria-labelledby="<?php echo esc_attr( $id ); ?>-label"
						<?php echo $help ? 'aria-describedby="' . esc_attr( $id ) . '-help"' : ''; ?>
					>
					<label class="gp-upload__choose" for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Choose file', 'grant-portal' ); ?></label>
					<span class="gp-upload__hint">
						<?php
						/* translators: %s: Maximum file size, e.g. "5 MB". */
						echo esc_html( sprintf( __( 'PDF, JPG or PNG, up to %s', 'grant-portal' ), size_format( (int) $field['max_size'] ) ) );
						?>
					</span>
				</div>

				<?php // A file is uploaded: show it, with View and Remove. ?>
				<div class="gp-upload__file" hidden>
					<span class="gp-upload__icon" aria-hidden="true">📄</span>
					<span class="gp-upload__details">
						<a class="gp-upload__name" href="#" target="_blank" rel="noopener"></a>
						<span class="gp-upload__meta"></span>
					</span>
					<button type="button" class="gp-upload__remove"><?php esc_html_e( 'Remove', 'grant-portal' ); ?></button>
				</div>

				<p class="gp-upload__status" aria-live="polite" hidden></p>
			</div>

		<?php elseif ( 'budget' === $type ) : ?>
			<span class="gp-form__label" id="<?php echo esc_attr( $id ); ?>-label"><?php echo esc_html( (string) $field['label'] ); ?></span>

			<div class="gp-budget" role="group" aria-labelledby="<?php echo esc_attr( $id ); ?>-label">
				<div class="gp-budget__head" aria-hidden="true">
					<span><?php esc_html_e( 'Category', 'grant-portal' ); ?></span>
					<span><?php esc_html_e( 'Description', 'grant-portal' ); ?></span>
					<span><?php esc_html_e( 'Amount (₹)', 'grant-portal' ); ?></span>
					<span></span>
				</div>
				<div class="gp-budget__rows"></div>

				<template class="gp-budget__row-template">
					<div class="gp-budget__row">
						<select class="gp-form__input" name="category" aria-label="<?php esc_attr_e( 'Category', 'grant-portal' ); ?>">
							<option value=""><?php esc_html_e( 'Choose…', 'grant-portal' ); ?></option>
							<?php foreach ( (array) $field['options'] as $value => $label ) : ?>
								<option value="<?php echo esc_attr( (string) $value ); ?>"><?php echo esc_html( (string) $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<input class="gp-form__input" type="text" name="description" maxlength="200" aria-label="<?php esc_attr_e( 'Description', 'grant-portal' ); ?>">
						<input class="gp-form__input" type="number" name="amount" min="0" step="1" inputmode="numeric" aria-label="<?php esc_attr_e( 'Amount in rupees', 'grant-portal' ); ?>">
						<button type="button" class="gp-budget__remove" aria-label="<?php esc_attr_e( 'Remove this line', 'grant-portal' ); ?>">×</button>
					</div>
				</template>

				<div class="gp-budget__foot">
					<button type="button" class="gp-budget__add"><?php esc_html_e( '+ Add line', 'grant-portal' ); ?></button>
					<p class="gp-budget__total">
						<?php esc_html_e( 'Total requested:', 'grant-portal' ); ?>
						<strong class="gp-budget__total-amount">₹0</strong>
						<?php if ( ! $grant_portal_max_award->is_zero() ) : ?>
							<span class="gp-budget__max">
								<?php
								/* translators: %s: Program's maximum award, e.g. "₹7,50,000". */
								echo esc_html( sprintf( __( '(maximum %s)', 'grant-portal' ), $grant_portal_max_award->format() ) );
								?>
							</span>
						<?php endif; ?>
					</p>
				</div>
			</div>

		<?php else : ?>
			<label class="gp-form__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( (string) $field['label'] ) . $optional; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $optional is built from escaped parts above. ?></label>

			<?php if ( 'textarea' === $type ) : ?>
				<textarea class="gp-form__input" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="5"<?php echo $max_len ? ' maxlength="' . esc_attr( (string) $max_len ) . '"' : ''; ?><?php echo $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : ''; ?>></textarea>
				<?php if ( $max_len ) : ?>
					<span class="gp-form__counter" aria-live="polite"><span class="gp-form__count">0</span> / <?php echo esc_html( (string) $max_len ); ?></span>
				<?php endif; ?>

			<?php elseif ( 'select' === $type ) : ?>
				<select class="gp-form__input" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>">
					<option value=""><?php esc_html_e( 'Choose…', 'grant-portal' ); ?></option>
					<?php foreach ( (array) $field['options'] as $value => $label ) : ?>
						<option value="<?php echo esc_attr( (string) $value ); ?>"><?php echo esc_html( (string) $label ); ?></option>
					<?php endforeach; ?>
				</select>

			<?php else : ?>
				<input
					class="gp-form__input"
					id="<?php echo esc_attr( $id ); ?>"
					name="<?php echo esc_attr( $name ); ?>"
					type="<?php echo esc_attr( $type ); ?>"
					<?php echo $max_len ? 'maxlength="' . esc_attr( (string) $max_len ) . '"' : ''; ?>
					<?php echo isset( $field['min'] ) ? 'min="' . esc_attr( (string) $field['min'] ) . '"' : ''; ?>
					<?php echo isset( $field['max'] ) ? 'max="' . esc_attr( (string) $field['max'] ) . '"' : ''; ?>
					<?php echo 'number' === $type ? 'inputmode="numeric"' : ''; ?>
					<?php echo $help ? 'aria-describedby="' . esc_attr( $id ) . '-help"' : ''; ?>
				>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( $help ) : ?>
			<p class="gp-form__help" id="<?php echo esc_attr( $id ); ?>-help"><?php echo esc_html( $help ); ?></p>
		<?php endif; ?>

		<?php // Error slot, filled in by view.js. ?>
		<p class="gp-form__error" id="<?php echo esc_attr( $id ); ?>-error" hidden></p>
	</div>
	<?php
};
?>
<div
	<?php echo get_block_wrapper_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by WordPress. ?>
	data-program-id="<?php echo esc_attr( (string) $grant_portal_program_id ); ?>"
	data-rest-path="<?php echo esc_attr( RegistrationEndpoint::NAMESPACE . ApplicationsEndpoint::ROUTE ); ?>"
	data-max-award="<?php echo esc_attr( (string) $grant_portal_max_award->amount() ); ?>"
	data-fields="<?php echo esc_attr( (string) wp_json_encode( $grant_portal_js_fields ) ); ?>"
>
	<header class="gp-apply__header">
		<p class="gp-apply__eyebrow"><?php esc_html_e( 'Application for', 'grant-portal' ); ?></p>
		<p class="gp-apply__program">
			<a href="<?php echo esc_url( (string) get_permalink( $grant_portal_program_id ) ); ?>"><?php echo esc_html( get_the_title( $grant_portal_program_id ) ); ?></a>
		</p>
		<p class="gp-apply__meta">
			<?php if ( ! $grant_portal_max_award->is_zero() ) : ?>
				<span>
					<?php
					/* translators: %s: Maximum award, e.g. "₹7,50,000". */
					echo esc_html( sprintf( __( 'Up to %s', 'grant-portal' ), $grant_portal_max_award->format() ) );
					?>
				</span>
			<?php endif; ?>
			<?php if ( null !== $grant_portal_deadline ) : ?>
				<span>
					<?php
					/* translators: %s: Deadline date and time. */
					echo esc_html( sprintf( __( 'Deadline: %s', 'grant-portal' ), $grant_portal_deadline->format_date() ) );
					?>
				</span>
			<?php endif; ?>
		</p>
	</header>

	<noscript>
		<p class="gp-form__notice"><?php esc_html_e( 'Please turn on JavaScript in your browser to apply.', 'grant-portal' ); ?></p>
	</noscript>

	<?php // Message for the whole form (errors, "Draft saved"), filled in by view.js. ?>
	<p class="gp-form__notice" role="alert" hidden></p>

	<?php // Message from the review team (Needs revision / Declined), filled in by view.js. ?>
	<div class="gp-apply__feedback" hidden>
		<strong><?php esc_html_e( 'Message from the review team', 'grant-portal' ); ?></strong>
		<p class="gp-apply__feedback-text"></p>
	</div>

	<p class="gp-apply__loading"><?php esc_html_e( 'Loading your application…', 'grant-portal' ); ?></p>

	<?php // Shown instead of the form once the application is submitted. ?>
	<div class="gp-apply__locked" hidden>
		<p class="gp-apply__back-link"><a href="<?php echo esc_url( DashboardPage::url() ); ?>"><?php esc_html_e( '← My applications', 'grant-portal' ); ?></a></p>
		<p class="gp-apply__status"></p>
		<div class="gp-review" data-review="locked"></div>
	</div>

	<form class="gp-form gp-apply" novalidate hidden>
		<ol class="gp-steps">
			<?php
			$grant_portal_number = 0;
			foreach ( $grant_portal_steps as $grant_portal_step => $grant_portal_definition ) :
				++$grant_portal_number;
				?>
				<li>
					<button type="button" class="gp-steps__step" data-step="<?php echo esc_attr( $grant_portal_step ); ?>">
						<span class="gp-steps__number"><?php echo esc_html( (string) $grant_portal_number ); ?></span>
						<span class="gp-steps__label"><?php echo esc_html( $grant_portal_definition['label'] ); ?></span>
					</button>
				</li>
			<?php endforeach; ?>
		</ol>

		<?php foreach ( $grant_portal_steps as $grant_portal_step => $grant_portal_definition ) : ?>
			<section class="gp-apply__panel" data-panel="<?php echo esc_attr( $grant_portal_step ); ?>" hidden>
				<h2 class="gp-apply__panel-title"><?php echo esc_html( $grant_portal_definition['label'] ); ?></h2>

				<?php if ( 'documents' === $grant_portal_step ) : ?>
					<p class="gp-form__help"><?php esc_html_e( 'Files are stored privately: only you and our review team can open them. Each file is saved as soon as you choose it.', 'grant-portal' ); ?></p>
				<?php endif; ?>

				<?php if ( 'review' === $grant_portal_step ) : ?>
					<p class="gp-form__help"><?php esc_html_e( 'Check your answers. You cannot change them after submitting.', 'grant-portal' ); ?></p>
					<div class="gp-review" data-review="form"></div>
				<?php endif; ?>

				<div class="gp-apply__fields">
					<?php
					foreach ( $grant_portal_definition['fields'] as $grant_portal_name => $grant_portal_settings ) {
						$grant_portal_field( $grant_portal_name, $grant_portal_settings );
					}
					?>
				</div>
			</section>
		<?php endforeach; ?>

		<div class="gp-apply__nav">
			<button type="button" class="gp-apply__back"><?php esc_html_e( 'Back', 'grant-portal' ); ?></button>
			<span class="gp-apply__saved" aria-live="polite"></span>
			<button type="button" class="gp-apply__save"><?php esc_html_e( 'Save draft', 'grant-portal' ); ?></button>
			<button type="button" class="gp-apply__next wp-element-button"><?php esc_html_e( 'Save and continue', 'grant-portal' ); ?></button>
			<button type="submit" class="gp-apply__submit wp-element-button" hidden><?php esc_html_e( 'Submit application', 'grant-portal' ); ?></button>
		</div>
	</form>
</div>
