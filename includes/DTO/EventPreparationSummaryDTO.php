<?php
/**
 * Event Preparation Summary DTO.
 *
 * @package DAME\DTO
 */

declare(strict_types=1);

namespace DAME\DTO;

/**
 * Readonly DTO summarizing lifecycle preparation progress for a promoted agenda event.
 */
readonly class EventPreparationSummaryDTO {

	/**
	 * Constructor.
	 *
	 * @param int                             $id                     Agenda post ID.
	 * @param string                          $title                  Event title.
	 * @param string                          $profile                Profile slug.
	 * @param string                          $profile_label          Profile display label.
	 * @param string                          $start_date             Start date (Y-m-d).
	 * @param string                          $end_date               End date (Y-m-d).
	 * @param int                             $days_delta             Negative before start, 0 during, positive after end.
	 * @param bool                            $is_finished            Whether the event is finished.
	 * @param int                             $completed_count        Count of completed applicable tasks.
	 * @param int                             $total_applicable_count Total applicable tasks count.
	 * @param int                             $overdue_count          Count of overdue applicable tasks.
	 * @param array<int, EventChecklistStepDTO> $tasks                  Ordered checklist steps.
	 * @param string                          $canonical_url          Canonical event URL.
	 */
	public function __construct(
		public int $id,
		public string $title,
		public string $profile,
		public string $profile_label,
		public string $start_date,
		public string $end_date,
		public int $days_delta,
		public bool $is_finished,
		public int $completed_count,
		public int $total_applicable_count,
		public int $overdue_count,
		public array $tasks,
		public string $canonical_url,
	) {}

	/**
	 * Serializes the summary matching the EventPreparationSummary TypeScript contract.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'                     => $this->id,
			'title'                  => $this->title,
			'profile'                => $this->profile,
			'profile_label'          => $this->profile_label,
			'start_date'             => $this->start_date,
			'end_date'               => $this->end_date,
			'days_delta'             => $this->days_delta,
			'is_finished'            => $this->is_finished,
			'completed_count'        => $this->completed_count,
			'total_applicable_count' => $this->total_applicable_count,
			'overdue_count'          => $this->overdue_count,
			'tasks'                  => array_map(
				static fn( EventChecklistStepDTO $task ): array => $task->to_array(),
				$this->tasks
			),
			'canonical_url'          => $this->canonical_url,
		);
	}
}
