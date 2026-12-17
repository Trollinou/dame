<?php
/**
 * Unit tests for ChecklistEvaluator, PreparationDashboardService, and EventPreparationSummaryDTO.
 *
 * @package DAME\Tests\Unit
 */

declare(strict_types=1);

namespace DAME\Tests\Unit;

use DAME\DTO\EventChecklistStepDTO;
use DAME\DTO\EventPreparationSummaryDTO;
use DAME\Enums\EventChecklistStepStatus;
use DAME\Services\Agenda\ChecklistEvaluator;
use DAME\Services\Agenda\PreparationDashboardService;
use PHPUnit\Framework\TestCase;

/**
 * Class ChecklistEvaluatorTest.
 */
final class ChecklistEvaluatorTest extends TestCase {

	/**
	 * Tests due date calculation for pre-event and post-event milestones.
	 */
	public function test_compute_due_date(): void {
		$this->assertSame( '2026-04-15', ChecklistEvaluator::compute_due_date( '2026-05-15', '2026-05-17', false, 30 ) );
		$this->assertSame( '2026-05-20', ChecklistEvaluator::compute_due_date( '2026-05-15', '2026-05-17', true, 3 ) );
		$this->assertSame( '2026-05-18', ChecklistEvaluator::compute_due_date( '2026-05-15', '', true, 3 ) );
		$this->assertNull( ChecklistEvaluator::compute_due_date( '', '', false, 15 ) );
	}

	/**
	 * Tests step status evaluation across disabled, skipped, done, overdue and upcoming states.
	 */
	public function test_evaluate_step_status(): void {
		$this->assertSame(
			EventChecklistStepStatus::NOT_APPLICABLE,
			ChecklistEvaluator::evaluate_step_status( false, false, true, '2026-04-01', '2026-05-01' )
		);
		$this->assertSame(
			EventChecklistStepStatus::NOT_APPLICABLE,
			ChecklistEvaluator::evaluate_step_status( true, true, false, '2026-04-01', '2026-05-01' )
		);
		$this->assertSame(
			EventChecklistStepStatus::DONE,
			ChecklistEvaluator::evaluate_step_status( true, false, true, '2026-04-01', '2026-05-01' )
		);
		$this->assertSame(
			EventChecklistStepStatus::OVERDUE,
			ChecklistEvaluator::evaluate_step_status( true, false, false, '2026-04-15', '2026-04-15' )
		);
		$this->assertSame(
			EventChecklistStepStatus::UPCOMING,
			ChecklistEvaluator::evaluate_step_status( true, false, false, '2026-04-15', '2026-04-14' )
		);
	}

	/**
	 * Tests relative days delta before, during, and after the event.
	 */
	public function test_compute_days_delta(): void {
		$this->assertSame( -10, ChecklistEvaluator::compute_days_delta( '2026-05-15', '2026-05-17', '2026-05-05' ) );
		$this->assertSame( 0, ChecklistEvaluator::compute_days_delta( '2026-05-15', '2026-05-17', '2026-05-15' ) );
		$this->assertSame( 0, ChecklistEvaluator::compute_days_delta( '2026-05-15', '2026-05-17', '2026-05-16' ) );
		$this->assertSame( 0, ChecklistEvaluator::compute_days_delta( '2026-05-15', '2026-05-17', '2026-05-17' ) );
		$this->assertSame( 2, ChecklistEvaluator::compute_days_delta( '2026-05-15', '2026-05-17', '2026-05-19' ) );
	}

	/**
	 * Tests dashboard inclusion and automatic disappearance rules.
	 */
	public function test_should_include_in_dashboard(): void {
		// Non-promoted profile (standard) or empty applicable tasks -> excluded.
		$this->assertFalse( PreparationDashboardService::should_include_in_dashboard( false, 'publish', '2026-05-15', '2026-05-17', 90, 5, 1, '2026-04-01' ) );
		$this->assertFalse( PreparationDashboardService::should_include_in_dashboard( true, 'publish', '2026-05-15', '2026-05-17', 90, 0, 0, '2026-04-01' ) );

		// Draft event -> excluded.
		$this->assertFalse( PreparationDashboardService::should_include_in_dashboard( true, 'draft', '2026-05-15', '2026-05-17', 90, 5, 1, '2026-04-01' ) );

		// Outside horizon (J-91 with 90-day horizon) -> excluded; inside horizon (J-90) -> included.
		$this->assertFalse( PreparationDashboardService::should_include_in_dashboard( true, 'publish', '2026-05-15', '2026-05-17', 90, 5, 1, '2026-02-13' ) );
		$this->assertTrue( PreparationDashboardService::should_include_in_dashboard( true, 'future', '2026-05-15', '2026-05-17', 90, 5, 1, '2026-02-14' ) );

		// Finished event with remaining tasks -> included; all tasks completed -> disappears automatically.
		$this->assertTrue( PreparationDashboardService::should_include_in_dashboard( true, 'publish', '2026-05-15', '2026-05-17', 90, 5, 4, '2026-05-18' ) );
		$this->assertFalse( PreparationDashboardService::should_include_in_dashboard( true, 'publish', '2026-05-15', '2026-05-17', 90, 5, 5, '2026-05-18' ) );
	}

	/**
	 * Tests EventPreparationSummaryDTO serialization matching EventPreparationSummary.
	 */
	public function test_summary_dto_to_array(): void {
		$step = new EventChecklistStepDTO(
			key: 'helloasso',
			label: 'Billetterie HelloAsso',
			status: EventChecklistStepStatus::OVERDUE,
			due_date: '2026-04-01',
			is_post_event: false,
			detail: 'État HelloAsso : Draft',
		);

		$summary = new EventPreparationSummaryDTO(
			id: 77,
			title: 'Open du Jura',
			profile: 'tournoi_open',
			profile_label: 'Tournoi Open / Rapide',
			start_date: '2026-05-15',
			end_date: '2026-05-17',
			days_delta: -14,
			is_finished: false,
			completed_count: 3,
			total_applicable_count: 8,
			overdue_count: 1,
			tasks: array( $step ),
			canonical_url: 'https://example.com/open-jura/',
		);

		$this->assertSame(
			array(
				'id'                     => 77,
				'title'                  => 'Open du Jura',
				'profile'                => 'tournoi_open',
				'profile_label'          => 'Tournoi Open / Rapide',
				'start_date'             => '2026-05-15',
				'end_date'               => '2026-05-17',
				'days_delta'             => -14,
				'is_finished'            => false,
				'completed_count'        => 3,
				'total_applicable_count' => 8,
				'overdue_count'          => 1,
				'tasks'                  => array(
					array(
						'key'           => 'helloasso',
						'label'         => 'Billetterie HelloAsso',
						'status'        => 'overdue',
						'due_date'      => '2026-04-01',
						'is_post_event' => false,
					),
				),
				'canonical_url'          => 'https://example.com/open-jura/',
			),
			$summary->to_array()
		);
	}
}
