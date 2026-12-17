<?php
/**
 * Event Checklist Step Status Enum.
 *
 * @package DAME\Enums
 */

declare(strict_types=1);

namespace DAME\Enums;

/**
 * Status of an event preparation lifecycle checklist step.
 */
enum EventChecklistStepStatus: string {
	case DONE           = 'done';
	case OVERDUE        = 'overdue';
	case UPCOMING       = 'upcoming';
	case NOT_APPLICABLE = 'not_applicable';
}
