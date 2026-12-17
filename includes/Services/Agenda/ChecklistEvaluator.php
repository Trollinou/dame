<?php
/**
 * Checklist Evaluator Service.
 *
 * @package DAME\Services\Agenda
 */

declare(strict_types=1);

namespace DAME\Services\Agenda;

use DAME\DTO\EventChecklistStepDTO;
use DAME\DTO\EventPreparationSummaryDTO;
use DAME\Enums\EventChecklistStepStatus;
use DateTimeImmutable;
use Exception;

/**
 * Evaluates event preparation checklist steps from real event post meta and profile milestones.
 */
class ChecklistEvaluator {

	/**
	 * Event profile service.
	 *
	 * @var EventProfileService
	 */
	private EventProfileService $profile_service;

	/**
	 * Event resolver service.
	 *
	 * @var EventResolver
	 */
	private EventResolver $event_resolver;

	/**
	 * Constructor.
	 *
	 * @param EventProfileService|null $profile_service Optional profile service.
	 * @param EventResolver|null       $event_resolver  Optional event resolver.
	 */
	public function __construct(
		?EventProfileService $profile_service = null,
		?EventResolver $event_resolver = null
	) {
		$this->profile_service = $profile_service ?? new EventProfileService();
		$this->event_resolver  = $event_resolver ?? new EventResolver();
	}

	/**
	 * Computes the due date (Y-m-d) for a checklist step.
	 *
	 * @param string $start_date    Event start date (Y-m-d).
	 * @param string $end_date      Event end date (Y-m-d).
	 * @param bool   $is_post_event Whether the step milestone is relative to end_date.
	 * @param int    $offset_days   Offset in days (before start_date or after end_date).
	 * @return string|null
	 */
	public static function compute_due_date(
		string $start_date,
		string $end_date,
		bool $is_post_event,
		int $offset_days
	): ?string {
		$days = max( 0, $offset_days );

		if ( $is_post_event ) {
			$ref = '' !== $end_date ? $end_date : $start_date;
			if ( '' === $ref ) {
				return null;
			}
			try {
				return ( new DateTimeImmutable( $ref ) )->modify( '+' . $days . ' days' )->format( 'Y-m-d' );
			} catch ( Exception $e ) {
				unset( $e );
				return null;
			}
		}

		if ( '' === $start_date ) {
			return null;
		}

		try {
			return ( new DateTimeImmutable( $start_date ) )->modify( '-' . $days . ' days' )->format( 'Y-m-d' );
		} catch ( Exception $e ) {
			unset( $e );
			return null;
		}
	}

	/**
	 * Determines the status of a checklist step.
	 *
	 * @param bool        $is_enabled Whether the step is enabled in the profile.
	 * @param bool        $is_skipped Whether the user marked the step as N/A for this event.
	 * @param bool        $is_done    Whether the completion condition is met.
	 * @param string|null $due_date   Milestone date (Y-m-d) or null.
	 * @param string      $today      Reference date (Y-m-d).
	 * @return EventChecklistStepStatus
	 */
	public static function evaluate_step_status(
		bool $is_enabled,
		bool $is_skipped,
		bool $is_done,
		?string $due_date,
		string $today
	): EventChecklistStepStatus {
		if ( ! $is_enabled || $is_skipped ) {
			return EventChecklistStepStatus::NOT_APPLICABLE;
		}

		if ( $is_done ) {
			return EventChecklistStepStatus::DONE;
		}

		if ( null !== $due_date && '' !== $due_date && $today >= $due_date ) {
			return EventChecklistStepStatus::OVERDUE;
		}

		return EventChecklistStepStatus::UPCOMING;
	}

	/**
	 * Computes relative days delta from the event period (negative before, 0 during, positive after).
	 *
	 * @param string $start_date Start date (Y-m-d).
	 * @param string $end_date   End date (Y-m-d).
	 * @param string $today      Reference date (Y-m-d).
	 * @return int
	 */
	public static function compute_days_delta( string $start_date, string $end_date, string $today ): int {
		if ( '' === $start_date ) {
			return 0;
		}

		$effective_end = '' !== $end_date ? $end_date : $start_date;

		try {
			$today_dt = new DateTimeImmutable( $today );
			$start_dt = new DateTimeImmutable( $start_date );
			$end_dt   = new DateTimeImmutable( $effective_end );

			if ( $today_dt < $start_dt ) {
				return - (int) $today_dt->diff( $start_dt )->days;
			}

			if ( $today_dt > $end_dt ) {
				return (int) $end_dt->diff( $today_dt )->days;
			}

			return 0;
		} catch ( Exception $e ) {
			unset( $e );
			return 0;
		}
	}

	/**
	 * Evaluates the full lifecycle checklist for a promoted agenda event.
	 *
	 * Returns null for 'standard' or non-promoted event profiles.
	 *
	 * @param int         $event_id Agenda post ID.
	 * @param string|null $today    Optional reference date (Y-m-d).
	 * @return EventPreparationSummaryDTO|null
	 */
	public function evaluate_event( int $event_id, ?string $today = null ): ?EventPreparationSummaryDTO {
		if ( $event_id <= 0 ) {
			return null;
		}

		$profile_slug = (string) get_post_meta( $event_id, '_dame_event_profile', true );
		if ( '' === $profile_slug ) {
			$profile_slug = 'standard';
		}

		$profile = $this->profile_service->get_profile( $profile_slug );
		if ( 'standard' === (string) ( $profile['slug'] ?? 'standard' ) || empty( $profile['is_promoted'] ) ) {
			return null;
		}

		$today_str  = $today ?? current_datetime()->format( 'Y-m-d' );
		$start_date = (string) get_post_meta( $event_id, '_dame_start_date', true );
		$end_date   = (string) get_post_meta( $event_id, '_dame_end_date', true );
		$eff_end    = '' !== $end_date ? $end_date : $start_date;

		$skipped_raw = get_post_meta( $event_id, '_dame_checklist_skipped_steps', true );
		$skipped     = is_array( $skipped_raw ) ? array_map( 'strval', $skipped_raw ) : array();

		$profile_steps    = is_array( $profile['steps'] ?? null ) ? $profile['steps'] : array();
		$step_definitions = EventProfileService::get_step_definitions();

		$tasks                  = array();
		$completed_count        = 0;
		$total_applicable_count = 0;
		$overdue_count          = 0;

		foreach ( $step_definitions as $step_key => $definition ) {
			$step_cfg     = is_array( $profile_steps[ $step_key ] ?? null ) ? $profile_steps[ $step_key ] : array();
			$is_enabled   = ! empty( $step_cfg['enabled'] );
			$is_skipped   = in_array( $step_key, $skipped, true );
			$is_post      = $definition['is_post_event'];
			$offset_field = $is_post ? 'days_after' : 'days_before';
			$offset_days  = (int) ( $step_cfg[ $offset_field ] ?? 0 );

			if ( 'featured_home' === $step_key ) {
				$featured_start = (string) get_post_meta( $event_id, '_dame_featured_start_date', true );
				$featured_end   = (string) get_post_meta( $event_id, '_dame_featured_end_date', true );
				$default_days   = (int) ( $profile['default_banner_days_before'] ?? 0 );
				$window         = FeaturedEventService::compute_effective_window(
					$start_date,
					$end_date,
					$featured_start,
					$featured_end,
					$default_days
				);
				$due_date       = '' !== $window['start'] ? $window['start'] : null;
			} else {
				$due_date = self::compute_due_date( $start_date, $end_date, $is_post, $offset_days );
			}

			$evaluation = $this->evaluate_step_completion( $event_id, $step_key, $profile );
			$status     = self::evaluate_step_status(
				$is_enabled,
				$is_skipped,
				$evaluation['done'],
				$due_date,
				$today_str
			);

			if ( EventChecklistStepStatus::NOT_APPLICABLE !== $status ) {
				++$total_applicable_count;
				if ( EventChecklistStepStatus::DONE === $status ) {
					++$completed_count;
				} elseif ( EventChecklistStepStatus::OVERDUE === $status ) {
					++$overdue_count;
				}
			}

			$tasks[] = new EventChecklistStepDTO(
				key: $step_key,
				label: $definition['label'],
				status: $status,
				due_date: $due_date,
				is_post_event: $is_post,
				detail: $evaluation['detail'],
			);
		}

		return new EventPreparationSummaryDTO(
			id: $event_id,
			title: (string) get_the_title( $event_id ),
			profile: (string) ( $profile['slug'] ?? $profile_slug ),
			profile_label: (string) ( $profile['label'] ?? $profile_slug ),
			start_date: $start_date,
			end_date: $eff_end,
			days_delta: self::compute_days_delta( $start_date, $end_date, $today_str ),
			is_finished: EventResolver::is_date_finished( $start_date, $end_date, $today_str ),
			completed_count: $completed_count,
			total_applicable_count: $total_applicable_count,
			overdue_count: $overdue_count,
			tasks: $tasks,
			canonical_url: $this->event_resolver->get_canonical_url( $event_id ),
		);
	}

	/**
	 * Evaluates completion state and optional detail text for a single checklist step.
	 *
	 * @param int                  $event_id Agenda post ID.
	 * @param string               $step_key Step key.
	 * @param array<string, mixed> $profile  Resolved profile config.
	 * @return array{done: bool, detail: string}
	 */
	private function evaluate_step_completion( int $event_id, string $step_key, array $profile ): array {
		switch ( $step_key ) {
			case 'location':
				$start = (string) get_post_meta( $event_id, '_dame_start_date', true );
				$loc   = (string) get_post_meta( $event_id, '_dame_location_name', true );
				$city  = (string) get_post_meta( $event_id, '_dame_city', true );
				return array(
					'done'   => '' !== $start && ( '' !== $loc || '' !== $city ),
					'detail' => '',
				);

			case 'ffe':
				return array(
					'done'   => (bool) get_post_meta( $event_id, '_dame_ffe_registered', true ),
					'detail' => '',
				);

			case 'landing_page':
				$ready   = (bool) get_post_meta( $event_id, '_dame_event_ready_for_listing', true );
				$page_id = (int) get_post_meta( $event_id, '_dame_linked_landing_page_id', true );
				$is_pub  = $page_id > 0 && 'publish' === get_post_status( $page_id );
				return array(
					'done'   => $ready || $is_pub,
					'detail' => $is_pub ? __( 'Page WP publiée', 'dame' ) : '',
				);

			case 'media':
				$banner_id = (int) get_post_meta( $event_id, '_dame_event_banner_id', true );
				$poster_id = (int) get_post_meta( $event_id, '_dame_event_poster_id', true );
				$detail    = ( $banner_id > 0 && $poster_id <= 0 ) ? __( 'Affiche optionnelle non renseignée', 'dame' ) : '';
				return array(
					'done'   => $banner_id > 0,
					'detail' => $detail,
				);

			case 'helloasso':
				$campaign = $this->event_resolver->get_linked_campaign( $event_id );
				if ( null === $campaign ) {
					return array(
						'done'   => false,
						'detail' => '',
					);
				}
				$ha_state = (string) ( $campaign['ha_state'] ?? '' );
				$detail   = ( '' !== $ha_state && 'Public' !== $ha_state )
					? sprintf(
						/* translators: %s: HelloAsso campaign state */
						__( 'État HelloAsso : %s (non Public)', 'dame' ),
						$ha_state
					)
					: '';
				return array(
					'done'   => true,
					'detail' => $detail,
				);

			case 'promo_mailing':
				$promos = get_post_meta( $event_id, '_dame_promo_message_ids', true );
				if ( ! is_array( $promos ) || empty( $promos ) ) {
					return array(
						'done'   => false,
						'detail' => '',
					);
				}
				$has_sent = false;
				foreach ( $promos as $entry ) {
					if ( is_array( $entry ) && ! empty( $entry['sent_at'] ) ) {
						$has_sent = true;
						break;
					}
				}
				return array(
					'done'   => $has_sent,
					'detail' => $has_sent ? '' : __( 'Brouillon prêt (non envoyé)', 'dame' ),
				);

			case 'benevolat':
				$b_id = (int) get_post_meta( $event_id, '_dame_linked_benevolat_id', true );
				$done = $b_id > 0 && 'publish' === get_post_status( $b_id );
				return array(
					'done'   => $done,
					'detail' => ( $b_id > 0 && ! $done ) ? __( 'Appel en brouillon', 'dame' ) : '',
				);

			case 'featured_home':
				$banner_id      = (int) get_post_meta( $event_id, '_dame_event_banner_id', true );
				$raw_enabled    = get_post_meta( $event_id, '_dame_featured_enabled', true );
				$is_enabled     = '' === $raw_enabled ? true : (bool) $raw_enabled;
				$start_date     = (string) get_post_meta( $event_id, '_dame_start_date', true );
				$end_date       = (string) get_post_meta( $event_id, '_dame_end_date', true );
				$featured_start = (string) get_post_meta( $event_id, '_dame_featured_start_date', true );
				$featured_end   = (string) get_post_meta( $event_id, '_dame_featured_end_date', true );
				$default_days   = (int) ( $profile['default_banner_days_before'] ?? 0 );
				$window         = FeaturedEventService::compute_effective_window(
					$start_date,
					$end_date,
					$featured_start,
					$featured_end,
					$default_days
				);
				$detail         = ( '' !== $window['start'] && '' !== $window['end'] )
					? sprintf( '%s → %s', $window['start'], $window['end'] )
					: '';
				return array(
					'done'   => $banner_id > 0 && $is_enabled,
					'detail' => $detail,
				);

			case 'piwigo':
				$album_id = (int) get_post_meta( $event_id, '_dame_piwigo_album_id', true );
				$detail   = '';
				if ( $album_id > 0 && PiwigoIntegrationService::is_available() ) {
					$summary = ( new PiwigoIntegrationService() )->get_album_summary( $album_id );
					if ( is_array( $summary ) ) {
						$nb_images = (int) $summary['nb_images'];
						$detail    = $nb_images > 0
							? sprintf(
								/* translators: %d: Number of photos */
								__( 'Album Piwigo lié (%d photo(s))', 'dame' ),
								$nb_images
							)
							: __( '⚠ Album lié mais 0 photo', 'dame' );
					}
				}
				return array(
					'done'   => $album_id > 0,
					'detail' => $detail,
				);

			case 'recap_post':
				$recap_id = (int) get_post_meta( $event_id, '_dame_linked_recap_post_id', true );
				$done     = $recap_id > 0 && 'publish' === get_post_status( $recap_id );
				return array(
					'done'   => $done,
					'detail' => ( $recap_id > 0 && ! $done ) ? __( 'Bilan en brouillon', 'dame' ) : '',
				);

			default:
				return array(
					'done'   => false,
					'detail' => '',
				);
		}
	}
}
