<?php
/**
 * Featured Event Service.
 *
 * @package DAME\Services\Agenda
 */

declare(strict_types=1);

namespace DAME\Services\Agenda;

use DAME\DTO\FeaturedEventDTO;
use DateTimeImmutable;
use Exception;
use WP_Query;

/**
 * Resolves and caches homepage featured events for WordPress and the PWA.
 */
class FeaturedEventService {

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
	 * Registers cache invalidation hooks.
	 */
	public function init(): void {
		add_action( 'save_post_dame_agenda', array( $this, 'invalidate_cache' ) );
		add_action( 'save_post_page', array( $this, 'invalidate_cache' ) );
		add_action( 'deleted_post', array( $this, 'invalidate_cache' ) );
		add_action( 'update_option_' . EventProfileService::OPTION_NAME, array( $this, 'invalidate_cache' ) );
	}

	/**
	 * Computes the effective start and end dates (Y-m-d) for a homepage featured banner.
	 *
	 * @param string $start_date          Event start date (Y-m-d).
	 * @param string $end_date            Event end date (Y-m-d).
	 * @param string $featured_start      Explicit override start date (Y-m-d).
	 * @param string $featured_end        Explicit override end date (Y-m-d).
	 * @param int    $default_days_before Profile default days before start_date.
	 * @return array{start: string, end: string}
	 */
	public static function compute_effective_window(
		string $start_date,
		string $end_date,
		string $featured_start,
		string $featured_end,
		int $default_days_before
	): array {
		$effective_start = $featured_start;
		if ( '' === $effective_start && '' !== $start_date ) {
			try {
				$dt              = new DateTimeImmutable( $start_date );
				$offset_days     = max( 0, $default_days_before );
				$effective_start = $dt->modify( '-' . $offset_days . ' days' )->format( 'Y-m-d' );
			} catch ( Exception $e ) {
				unset( $e );
				$effective_start = $start_date;
			}
		}

		$effective_end = $featured_end;
		if ( '' === $effective_end ) {
			$effective_end = '' !== $end_date ? $end_date : $start_date;
		}

		return array(
			'start' => $effective_start,
			'end'   => $effective_end,
		);
	}

	/**
	 * Checks whether a reference date falls inclusively inside the featured window.
	 *
	 * @param string $today           Reference date (Y-m-d).
	 * @param string $effective_start Effective start date (Y-m-d).
	 * @param string $effective_end   Effective end date (Y-m-d).
	 * @return bool
	 */
	public static function is_within_window( string $today, string $effective_start, string $effective_end ): bool {
		if ( '' === $effective_start || '' === $effective_end ) {
			return false;
		}

		return $today >= $effective_start && $today <= $effective_end;
	}

	/**
	 * Retrieves all currently eligible featured events sorted by start date ascending.
	 *
	 * @param string|null $today Optional reference date (Y-m-d).
	 * @return array<int, FeaturedEventDTO>
	 */
	public function get_featured_events( ?string $today = null ): array {
		$now       = current_datetime();
		$today_str = $today ?? $now->format( 'Y-m-d' );
		$cache_key = 'featured_events_' . $today_str;

		$cached = wp_cache_get( $cache_key, 'dame_agenda' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$query = new WP_Query(
			array(
				'post_type'      => 'dame_agenda',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sorting published events by start date.
				'meta_key'       => '_dame_start_date',
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filtering only events that have a banner image set.
				'meta_query'     => array(
					array(
						'key'     => '_dame_event_banner_id',
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$results = array();
		if ( is_array( $query->posts ) ) {
			foreach ( $query->posts as $raw_id ) {
				if ( ! is_numeric( $raw_id ) ) {
					continue;
				}

				$event_id = (int) $raw_id;
				$dto      = $this->build_featured_dto( $event_id, $today_str );
				if ( null !== $dto ) {
					$results[] = $dto;
				}
			}
		}

		$midnight = $now->modify( 'tomorrow midnight' );
		$ttl      = max( 60, $midnight->getTimestamp() - $now->getTimestamp() );
		wp_cache_set( $cache_key, $results, 'dame_agenda', $ttl );

		return $results;
	}

	/**
	 * Invalidates featured event caches.
	 */
	public function invalidate_cache(): void {
		$today_str = current_datetime()->format( 'Y-m-d' );
		wp_cache_delete( 'featured_events_' . $today_str, 'dame_agenda' );
		if ( function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( 'dame_agenda' );
		}
	}

	/**
	 * Builds a FeaturedEventDTO if the event satisfies all eligibility criteria.
	 *
	 * @param int    $event_id  Agenda post ID.
	 * @param string $today_str Reference date (Y-m-d).
	 * @return FeaturedEventDTO|null
	 */
	private function build_featured_dto( int $event_id, string $today_str ): ?FeaturedEventDTO {
		$profile_slug = (string) get_post_meta( $event_id, '_dame_event_profile', true );
		if ( '' === $profile_slug ) {
			$profile_slug = 'standard';
		}

		$profile = $this->profile_service->get_profile( $profile_slug );
		if ( empty( $profile['is_promoted'] ) ) {
			return null;
		}

		$raw_enabled = get_post_meta( $event_id, '_dame_featured_enabled', true );
		$is_enabled  = '' === $raw_enabled ? true : (bool) $raw_enabled;
		if ( ! $is_enabled ) {
			return null;
		}

		$banner_id = (int) get_post_meta( $event_id, '_dame_event_banner_id', true );
		if ( $banner_id <= 0 ) {
			return null;
		}

		$image_src = wp_get_attachment_image_src( $banner_id, 'full' );
		if ( ! is_array( $image_src ) || empty( $image_src[0] ) ) {
			return null;
		}

		$start_date     = (string) get_post_meta( $event_id, '_dame_start_date', true );
		$end_date       = (string) get_post_meta( $event_id, '_dame_end_date', true );
		$featured_start = (string) get_post_meta( $event_id, '_dame_featured_start_date', true );
		$featured_end   = (string) get_post_meta( $event_id, '_dame_featured_end_date', true );
		$default_days   = (int) ( $profile['default_banner_days_before'] ?? 0 );

		$window = self::compute_effective_window( $start_date, $end_date, $featured_start, $featured_end, $default_days );
		if ( ! self::is_within_window( $today_str, $window['start'], $window['end'] ) ) {
			return null;
		}

		$title          = (string) get_the_title( $event_id );
		$formatted_date = $this->format_date_range( $start_date, $end_date );
		$banner_alt     = '' !== $formatted_date ? sprintf( '%s — %s', $title, $formatted_date ) : $title;
		$target         = $this->event_resolver->get_canonical_target( $event_id );
		$campaign       = $this->event_resolver->get_linked_campaign( $event_id );
		$reg_open       = $this->event_resolver->is_registration_open( $event_id, $today_str );
		$ha_url         = ( $reg_open && is_array( $campaign ) && ! empty( $campaign['public_url'] ) )
			? (string) $campaign['public_url']
			: null;

		return new FeaturedEventDTO(
			id: $event_id,
			title: $title,
			profile: (string) ( $profile['slug'] ?? $profile_slug ),
			start_date: $start_date,
			end_date: '' !== $end_date ? $end_date : $start_date,
			banner_url: (string) $image_src[0],
			banner_alt: $banner_alt,
			banner_width: (int) ( $image_src[1] ?? 0 ),
			banner_height: (int) ( $image_src[2] ?? 0 ),
			target_url: $target['url'],
			target_type: $target['target_type'],
			target_post_id: $target['target_post_id'],
			helloasso_url: $ha_url,
			registration_open: $reg_open,
		);
	}

	/**
	 * Formats an event start/end date range using WordPress date settings.
	 *
	 * @param string $start_date Start date (Y-m-d).
	 * @param string $end_date   End date (Y-m-d).
	 * @return string
	 */
	private function format_date_range( string $start_date, string $end_date ): string {
		if ( '' === $start_date ) {
			return '';
		}

		try {
			$start_dt = new DateTimeImmutable( $start_date );
			$format   = (string) get_option( 'date_format', 'd/m/Y' );

			if ( '' === $end_date || $start_date === $end_date ) {
				return date_i18n( $format, $start_dt->getTimestamp() );
			}

			$end_dt = new DateTimeImmutable( $end_date );

			return sprintf(
				/* translators: 1: start date, 2: end date */
				__( 'Du %1$s au %2$s', 'dame' ),
				date_i18n( $format, $start_dt->getTimestamp() ),
				date_i18n( $format, $end_dt->getTimestamp() )
			);
		} catch ( Exception $e ) {
			unset( $e );
			return $start_date;
		}
	}
}
