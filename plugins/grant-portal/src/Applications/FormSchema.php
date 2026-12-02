<?php
/**
 * Application form schema.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Applications;

use GrantPortal\Domain\Budget;
use GrantPortal\Domain\BudgetLine;

/**
 * The single source of truth for the application form: its steps, and
 * each field's label, type and rules.
 *
 * Used by:
 * - Meta\ApplicationMeta       registers one meta key per field (_gp_{name}),
 * - ApplicationValidator       cleans and checks values,
 * - the Application Form block shows the fields and checks them live.
 *
 * Field settings:
 *   label       Shown above the field.
 *   type        text, textarea, select, number, url, tel, date, budget, checkbox, file.
 *   required    Must be filled in before submitting.
 *   max_length  Most characters allowed (text types).
 *   min, max    Allowed range (number).
 *   options     Allowed values => labels (select).
 *   help        Hint shown under the field.
 *   width       "half" to sit next to another half field on wide screens
 *               (both stack on phones). Default: full width.
 *   accept      Allowed file extensions (file).
 *   max_size    Largest file allowed, in bytes (file).
 */
final class FormSchema {

	/**
	 * The form's steps, in order, each with its fields.
	 *
	 * @return array<string, array{label: string, fields: array<string, array<string, mixed>>}>
	 */
	public function steps(): array {
		return array(
			'organisation' => array(
				'label'  => __( 'Organisation', 'grant-portal' ),
				'fields' => array(
					'org_name'     => array(
						'label'      => __( 'Organisation name', 'grant-portal' ),
						'type'       => 'text',
						'required'   => true,
						'max_length' => 150,
					),
					'org_type'     => array(
						'label'    => __( 'Legal type', 'grant-portal' ),
						'type'     => 'select',
						'required' => true,
						'width'    => 'half',
						'options'  => array(
							'trust'    => __( 'Trust', 'grant-portal' ),
							'society'  => __( 'Society', 'grant-portal' ),
							'section8' => __( 'Section 8 company', 'grant-portal' ),
							'other'    => __( 'Other', 'grant-portal' ),
						),
					),
					'org_year'     => array(
						'label'    => __( 'Year established', 'grant-portal' ),
						'type'     => 'number',
						'required' => true,
						'width'    => 'half',
						'min'      => 1900,
						'max'      => (int) wp_date( 'Y' ),
					),
					'org_location' => array(
						'label'      => __( 'City and state', 'grant-portal' ),
						'type'       => 'text',
						'required'   => true,
						'max_length' => 150,
						'width'      => 'half',
						'help'       => __( 'For example: Pune, Maharashtra', 'grant-portal' ),
					),
					'org_phone'    => array(
						'label'      => __( 'Contact phone', 'grant-portal' ),
						'type'       => 'tel',
						'required'   => true,
						'max_length' => 20,
						'width'      => 'half',
					),
					'org_website'  => array(
						'label'      => __( 'Website', 'grant-portal' ),
						'type'       => 'url',
						'required'   => false,
						'max_length' => 200,
					),
				),
			),
			'project'      => array(
				'label'  => __( 'Project', 'grant-portal' ),
				'fields' => array(
					'title'           => array(
						'label'      => __( 'Project title', 'grant-portal' ),
						'type'       => 'text',
						'required'   => true,
						'max_length' => 120,
					),
					'summary'         => array(
						'label'      => __( 'Summary', 'grant-portal' ),
						'type'       => 'textarea',
						'required'   => true,
						'max_length' => 500,
						'help'       => __( 'Your project in a few sentences.', 'grant-portal' ),
					),
					'problem'         => array(
						'label'      => __( 'Problem or need', 'grant-portal' ),
						'type'       => 'textarea',
						'required'   => true,
						'max_length' => 2000,
						'help'       => __( 'What problem does your project address, and for whom?', 'grant-portal' ),
					),
					'approach'        => array(
						'label'      => __( 'Approach and plan', 'grant-portal' ),
						'type'       => 'textarea',
						'required'   => true,
						'max_length' => 2000,
						'help'       => __( 'What will you do, and how?', 'grant-portal' ),
					),
					'outcomes'        => array(
						'label'      => __( 'Expected outcomes', 'grant-portal' ),
						'type'       => 'textarea',
						'required'   => true,
						'max_length' => 1500,
						'help'       => __( 'What will change, and how will you measure it?', 'grant-portal' ),
					),
					'start_date'      => array(
						'label'    => __( 'Start date', 'grant-portal' ),
						'type'     => 'date',
						'required' => true,
						'width'    => 'half',
					),
					'duration_months' => array(
						'label'    => __( 'Duration (months)', 'grant-portal' ),
						'type'     => 'number',
						'required' => true,
						'width'    => 'half',
						'min'      => 1,
						'max'      => 24,
					),
				),
			),
			'budget'       => array(
				'label'  => __( 'Budget', 'grant-portal' ),
				'fields' => array(
					'budget_lines'  => array(
						'label'     => __( 'Budget lines', 'grant-portal' ),
						'type'      => 'budget',
						'required'  => true,
						'max_lines' => Budget::MAX_LINES,
						'options'   => array_combine( BudgetLine::CATEGORIES, $this->budget_category_labels() ),
					),
					'other_funding' => array(
						'label'      => __( 'Other funding sources', 'grant-portal' ),
						'type'       => 'textarea',
						'required'   => false,
						'max_length' => 1000,
						'help'       => __( 'Other grants or income supporting this project, if any.', 'grant-portal' ),
					),
				),
			),
			'documents'    => array(
				'label'  => __( 'Documents', 'grant-portal' ),
				'fields' => array(
					'registration_certificate' => $this->document_field(
						__( 'Registration certificate', 'grant-portal' ),
						__( 'Trust deed, society registration or Section 8 certificate.', 'grant-portal' ),
						true
					),
					'tax_certificate'          => $this->document_field(
						__( '12A / 80G certificate', 'grant-portal' ),
						__( 'Your income tax exemption registration.', 'grant-portal' ),
						true
					),
					'budget_document'          => $this->document_field(
						__( 'Detailed budget', 'grant-portal' ),
						__( 'A spreadsheet or document with more detail than the budget lines.', 'grant-portal' ),
						false
					),
					'annual_report'            => $this->document_field(
						__( 'Latest annual report', 'grant-portal' ),
						'',
						false
					),
				),
			),
			'review'       => array(
				'label'  => __( 'Review and submit', 'grant-portal' ),
				'fields' => array(
					'declaration' => array(
						'label'    => __( 'I confirm that the information in this application is true and complete.', 'grant-portal' ),
						'type'     => 'checkbox',
						'required' => true,
					),
				),
			),
		);
	}

	/**
	 * Every field, keyed by name, with its step added.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function fields(): array {
		$fields = array();

		foreach ( $this->steps() as $step => $definition ) {
			foreach ( $definition['fields'] as $name => $field ) {
				$fields[ $name ] = array( 'step' => $step ) + $field;
			}
		}

		return $fields;
	}

	/**
	 * Settings for a document upload field: PDF, JPG or PNG, up to 5 MB.
	 *
	 * @param string $label    Label.
	 * @param string $help     Hint under the field.
	 * @param bool   $required Whether it must be uploaded before submitting.
	 * @return array<string, mixed>
	 */
	private function document_field( string $label, string $help, bool $required ): array {
		return array(
			'label'    => $label,
			'type'     => 'file',
			'required' => $required,
			'help'     => $help,
			'accept'   => array( 'pdf', 'jpg', 'jpeg', 'png' ),
			'max_size' => 5 * MB_IN_BYTES,
		);
	}

	/**
	 * Labels for the budget categories, in the order of BudgetLine::CATEGORIES.
	 *
	 * @return string[]
	 */
	private function budget_category_labels(): array {
		return array(
			__( 'Staff', 'grant-portal' ),
			__( 'Equipment', 'grant-portal' ),
			__( 'Materials', 'grant-portal' ),
			__( 'Travel', 'grant-portal' ),
			__( 'Training', 'grant-portal' ),
			__( 'Other', 'grant-portal' ),
		);
	}
}
