<?php
/**
 * Event Checklist Step DTO.
 *
 * @package DAME\DTO
 */

declare(strict_types=1);

namespace DAME\DTO;

use DAME\Enums\EventChecklistStepStatus;

/**
 * Readonly DTO representing a single event lifecycle checklist task.
 */
readonly class EventChecklistStepDTO {

	/**
	 * Constructor.
	 *
	 * @param string                   $key           Step technical key.
	 * @param string                   $label         Human-readable label.
	 * @param EventChecklistStepStatus $status        Step status enum.
	 * @param string|null              $due_date      Calculated milestone date (Y-m-d) or null.
	 * @param bool                     $is_post_event Whether the step is evaluated post-event.
	 * @param string                   $detail        Optional internal detail/warning for WP admin metabox.
	 */
	public function __construct(
		public string $key,
		public string $label,
		public EventChecklistStepStatus $status,
		public ?string $due_date = null,
		public bool $is_post_event = false,
		public string $detail = '',
	) {}

	/**
	 * Serializes the step matching the EventPreparationTask TypeScript contract.
	 *
	 * @return array{key: string, label: string, status: string, due_date: string|null, is_post_event: bool}
	 */
	public function to_array(): array {
		return array(
			'key'           => $this->key,
			'label'         => $this->label,
			'status'        => $this->status->value,
			'due_date'      => $this->due_date,
			'is_post_event' => $this->is_post_event,
		);
	}
}
