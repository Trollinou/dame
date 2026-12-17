<?php
/**
 * Event Preparation Dashboard Service.
 *
 * @package DAME\Services\Agenda
 */

declare(strict_types=1);

namespace DAME\Services\Agenda;

use DAME\DTO\EventPreparationSummaryDTO;
use DateTimeImmutable;
use Exception;
use WP_Query;

/**
 * Provides the unified list of promoted events requiring preparation or post-event follow-up.
 */
class PreparationDashboardService {

	/**
	 * Event profile service.
	 *
	 * @var EventProfileService
	 */
	private EventProfileService $profile_service;

	/**
	 * Checklist evaluator.
	 *
	 * @var ChecklistEvaluator
	 */
	private ChecklistEvaluator $evaluator;

	/**
	 * Constructor.
	 *
	 * @param EventProfileService|null $profile_service Optional profile service.
	 * @param ChecklistEvaluator|null  $evaluator       Optional checklist evaluator.
	 */
	public function __construct(
		?EventProfileService $profile_service = null,
		?ChecklistEvaluator $evaluator = null
	) {
		$this->profile_service = $profile_service ?? new EventProfileService();
		$this->evaluator       = $evaluator ?? new ChecklistEvaluator( $this->profile_service );
	}

	/**
	 * Registers deterministic cache invalidation hooks.
	 */
	public function init(): void {
		add_action( 'save_post_dame_agenda', array( $this, 'invalidate_cache' ) );
		add_action( 'save_post_page', array( $this, 'invalidate_cache' ) );
		add_action( 'save_post_benevolat', array( $this, 'invalidate_cache' ) );
		add_action( 'save_post_dame_message', array( $this, 'invalidate_cache' ) );
		add_action( 'save_post', array( $this, 'maybe_invalidate_for_linked_post' ) );
		add_action( 'deleted_post', array( $this, 'invalidate_cache' ) );
		add_action( 'update_option_' . EventProfileService::OPTION_NAME, array( $this, 'invalidate_cache' ) );
	}

	/**
	 * Invalidates cache when a standard post linked to an agenda event is saved.
	 *
	 * @param int $post_id Saved post ID.
	 */
	public function maybe_invalidate_for_linked_post( int $post_id ): void {
		if ( (int) get_post_meta( $post_id, '_dame_linked_agenda_id', true ) > 0 ) {
			$this->invalidate_cache();
		}
	}

	/**
	 * Determines whether an event must appear in the preparation dashboard.
	 *
	 * @param bool   $is_promoted            Whether the profile is promoted.
	 * @param string $post_status            WordPress post status.
	 * @param string $start_date             Start date (Y-m-d).
	 * @param string $end_date               End date (Y-m-d).
	 * @param int    $horizon_days           Preparation horizon days before start_date.
	 * @param int    $total_applicable_count Applicable checklist tasks count.
	 * @param int    $completed_count        Completed checklist tasks count.
	 * @param string $today                  Reference date (Y-m-d).
	 * @return bool
	 */
	public static function should_include_in_dashboard(
		bool $is_promoted,
		string $post_status,
		string $start_date,
		string $end_date,
		int $horizon_days,
		int $total_applicable_count,
		int $completed_count,
		string $today
	): bool {
		if ( ! $is_promoted || $total_applicable_count <= 0 || '' === $start_date ) {
			return false;
		}

		$is_finished = EventResolver::is_date_finished( $start_date, $end_date, $today );

		if ( $is_finished ) {
			return 'publish' === $post_status && $completed_count < $total_applicable_count;
		}

		if ( ! in_array( $post_status, array( 'publish', 'future' ), true ) ) {
			return false;
		}

		try {
			$horizon_date = ( new DateTimeImmutable( $start_date ) )
				->modify( '-' . max( 0, $horizon_days ) . ' days' )
				->format( 'Y-m-d' );
			return $today >= $horizon_date;
		} catch ( Exception $e ) {
			unset( $e );
			return false;
		}
	}

	/**
	 * Retrieves all promoted events currently tracked by the dashboard, sorted by urgency then start date.
	 *
	 * @param string|null $today Optional reference date (Y-m-d).
	 * @return array<int, EventPreparationSummaryDTO>
	 */
	public function get_dashboard_items( ?string $today = null ): array {
		$now       = current_datetime();
		$today_str = $today ?? $now->format( 'Y-m-d' );
		$cache_key = 'preparation_dashboard_' . $today_str;

		$cached = wp_cache_get( $cache_key, 'dame_agenda' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$query = new WP_Query(
			array(
				'post_type'      => 'dame_agenda',
				'post_status'    => array( 'publish', 'future' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Narrowing to non-standard profiles only.
				'meta_query'     => array(
					array(
						'key'     => '_dame_event_profile',
						'value'   => array( '', 'standard' ),
						'compare' => 'NOT IN',
					),
				),
			)
		);

		$items = array();
		if ( is_array( $query->posts ) ) {
			foreach ( $query->posts as $raw_id ) {
				if ( ! is_numeric( $raw_id ) ) {
					continue;
				}

				$event_id     = (int) $raw_id;
				$profile_slug = (string) get_post_meta( $event_id, '_dame_event_profile', true );
				$profile      = $this->profile_service->get_profile( $profile_slug );
				$summary      = $this->evaluator->evaluate_event( $event_id, $today_str );

				if ( null === $summary ) {
					continue;
				}

				$include = self::should_include_in_dashboard(
					! empty( $profile['is_promoted'] ),
					(string) get_post_status( $event_id ),
					$summary->start_date,
					$summary->end_date,
					(int) ( $profile['preparation_horizon_days'] ?? 0 ),
					$summary->total_applicable_count,
					$summary->completed_count,
					$today_str
				);

				if ( $include ) {
					$items[] = $summary;
				}
			}
		}

		usort(
			$items,
			static function ( EventPreparationSummaryDTO $a, EventPreparationSummaryDTO $b ): int {
				if ( $a->overdue_count !== $b->overdue_count ) {
					return $b->overdue_count <=> $a->overdue_count;
				}
				return strcmp( $a->start_date, $b->start_date );
			}
		);

		$midnight = $now->modify( 'tomorrow midnight' );
		$ttl      = max( 60, $midnight->getTimestamp() - $now->getTimestamp() );
		wp_cache_set( $cache_key, $items, 'dame_agenda', $ttl );

		return $items;
	}

	/**
	 * Builds the REST payload matching EventPreparationDashboardResponse.
	 *
	 * @param string|null $today Optional reference date (Y-m-d).
	 * @return array{items: array<int, array<string, mixed>>, total_overdue_tasks: int, generated_at: string}
	 */
	public function get_dashboard_payload( ?string $today = null ): array {
		$items         = $this->get_dashboard_items( $today );
		$total_overdue = 0;

		foreach ( $items as $item ) {
			$total_overdue += $item->overdue_count;
		}

		return array(
			'items'               => array_map(
				static fn( EventPreparationSummaryDTO $dto ): array => $dto->to_array(),
				$items
			),
			'total_overdue_tasks' => $total_overdue,
			'generated_at'        => current_datetime()->format( \DateTimeInterface::ATOM ),
		);
	}

	/**
	 * Invalidates dashboard caches.
	 */
	public function invalidate_cache(): void {
		$today_str = current_datetime()->format( 'Y-m-d' );
		wp_cache_delete( 'preparation_dashboard_' . $today_str, 'dame_agenda' );
		if ( function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( 'dame_agenda' );
		}
	}
}
