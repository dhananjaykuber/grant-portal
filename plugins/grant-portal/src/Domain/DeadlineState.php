<?php
/**
 * Deadline state enum.
 *
 * @package GrantPortal
 */

declare( strict_types = 1 );

namespace GrantPortal\Domain;

/**
 * Where a program is relative to its deadline.
 * The value is used as a CSS class suffix: "is-closing-soon".
 */
enum DeadlineState: string {

	case Open        = 'open';
	case ClosingSoon = 'closing-soon';
	case Closed      = 'closed';
}
