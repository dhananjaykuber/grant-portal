<?php
/**
 * Budget and application columns on the Programs list.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Admin;

use GrantPortal\Awards\ProgramSummaries;
use GrantPortal\PostTypes\Program;
use GrantPortal\Users\Roles;

/**
 * Adds two columns to wp-admin → Programs:
 *
 *     Budget        ₹18,40,000 of ₹50,00,000 awarded   [■■■■□□□□□□]
 *                   ₹31,60,000 left · 4 awards
 *     Applications  12 · 3 waiting   → opens the review queue for that program
 *
 * All rows' numbers are loaded together, once, on the first cell
 * (ProgramSummaries: two grouped queries for the whole page).
 */
final class ProgramColumns {

	/**
	 * Budget and application numbers.
	 *
	 * @var ProgramSummaries
	 */
	private readonly ProgramSummaries $summaries;

	/**
	 * Summaries for the programs on this page, loaded on first use.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private ?array $loaded = null;

	/**
	 * Constructor.
	 *
	 * @param ProgramSummaries $summaries Budget and application numbers.
	 */
	public function __construct( ProgramSummaries $summaries ) {
		$this->summaries = $summaries;
	}

	/**
	 * Hooks into the Programs list screen.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'manage_' . Program::POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
		add_action( 'manage_' . Program::POST_TYPE . '_posts_custom_column', array( $this, 'cell' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'styles' ) );
	}

	/**
	 * Adds the columns after the title.
	 *
	 * @param array<string, string> $columns Column labels by key.
	 * @return array<string, string>
	 */
	public function columns( array $columns ): array {
		$added = array();

		foreach ( $columns as $key => $label ) {
			$added[ $key ] = $label;

			if ( 'title' === $key ) {
				$added['gp_budget']       = __( 'Budget', 'grant-portal' );
				$added['gp_applications'] = __( 'Applications', 'grant-portal' );
			}
		}

		return $added;
	}

	/**
	 * Prints one cell.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Program ID.
	 * @return void
	 */
	public function cell( string $column, int $post_id ): void {
		if ( 'gp_budget' !== $column && 'gp_applications' !== $column ) {
			return;
		}

		$summary = $this->summary( $post_id );

		if ( 'gp_budget' === $column ) {
			$this->budget_cell( $summary );
		} else {
			$this->applications_cell( $post_id, $summary );
		}
	}

	/**
	 * "₹X of ₹Y awarded", a bar, and what is left.
	 *
	 * @param array<string, mixed> $summary Program summary.
	 * @return void
	 */
	private function budget_cell( array $summary ): void {
		$budget = $summary['budget']->to_array();

		if ( null === $budget['total'] ) {
			printf(
				'<span class="gp-col__muted">%s</span><br>%s',
				esc_html__( 'No budget set', 'grant-portal' ),
				esc_html(
					sprintf(
						/* translators: %s: Amount awarded so far. */
						__( '%s awarded', 'grant-portal' ),
						$budget['awarded']['formatted']
					)
				)
			);
			return;
		}

		$percent = $budget['total']['amount'] > 0 ? min( 100, (int) round( 100 * $budget['awarded']['amount'] / $budget['total']['amount'] ) ) : 0;

		printf(
			'<strong>%1$s</strong> %2$s<span class="gp-col__bar" role="img" aria-label="%3$s"><span style="width:%4$d%%"></span></span><span class="gp-col__muted">%5$s</span>',
			esc_html( $budget['awarded']['formatted'] ),
			esc_html(
				sprintf(
					/* translators: %s: Total budget. */
					__( 'of %s awarded', 'grant-portal' ),
					$budget['total']['formatted']
				)
			),
			esc_attr(
				sprintf(
					/* translators: %d: Percent of the budget awarded. */
					__( '%d%% of the budget awarded', 'grant-portal' ),
					$percent
				)
			),
			(int) $percent,
			esc_html(
				sprintf(
					/* translators: 1: Money left, 2: Number of awards. */
					_n( '%1$s left · %2$d award', '%1$s left · %2$d awards', (int) $summary['awards'], 'grant-portal' ),
					$budget['remaining']['formatted'],
					(int) $summary['awards']
				)
			)
		);
	}

	/**
	 * "12 · 3 waiting", linking to the review queue for this program.
	 *
	 * @param int                  $program_id Program ID.
	 * @param array<string, mixed> $summary    Program summary.
	 * @return void
	 */
	private function applications_cell( int $program_id, array $summary ): void {
		$text = (string) $summary['applications'];

		if ( $summary['waiting'] > 0 ) {
			/* translators: 1: Number of applications, 2: Number waiting for review. */
			$text = sprintf( __( '%1$d · %2$d waiting', 'grant-portal' ), $summary['applications'], $summary['waiting'] );
		}

		if ( 0 === $summary['applications'] || ! current_user_can( Roles::CAP_REVIEW ) ) {
			echo esc_html( $text );
			return;
		}

		printf(
			'<a href="%1$s">%2$s</a>',
			esc_url( ReviewPage::url( array( 'program' => $program_id ) ) ),
			esc_html( $text )
		);
	}

	/**
	 * A program's summary (loads every program on the page the first time).
	 *
	 * @param int $program_id Program ID.
	 * @return array<string, mixed>
	 */
	private function summary( int $program_id ): array {
		if ( null === $this->loaded ) {
			global $wp_query;

			$ids          = wp_list_pluck( (array) $wp_query->posts, 'ID' );
			$this->loaded = $this->summaries->for( array_map( 'intval', $ids ) );
		}

		if ( ! isset( $this->loaded[ $program_id ] ) ) {
			$this->loaded += $this->summaries->for( array( $program_id ) );
		}

		return $this->loaded[ $program_id ];
	}

	/**
	 * Small styles for the bar, only on the Programs list.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function styles( string $hook_suffix ): void {
		$screen = get_current_screen();

		if ( 'edit.php' !== $hook_suffix || null === $screen || Program::POST_TYPE !== $screen->post_type ) {
			return;
		}

		wp_add_inline_style(
			'list-tables',
			'.column-gp_budget{width:22%}.column-gp_applications{width:12%}'
			. '.gp-col__bar{display:block;height:6px;margin:6px 0 4px;border-radius:3px;background:#e0e0e0;overflow:hidden;max-width:220px}'
			. '.gp-col__bar span{display:block;height:100%;background:var(--wp-admin-theme-color,#3858e9)}'
			. '.gp-col__muted{color:#757575;font-size:12px}'
		);
	}
}
