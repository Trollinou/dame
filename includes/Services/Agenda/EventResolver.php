<?php
/**
 * Event Resolver Service.
 *
 * @package DAME\Services\Agenda
 */

declare(strict_types=1);

namespace DAME\Services\Agenda;

use DAME\Repositories\TicketingRepository;
use WP_Query;

/**
 * Centralizes canonical URL resolution, lifecycle date checks, volunteer call visibility,
 * and HelloAsso registration rendering for Agenda events.
 */
class EventResolver {

	/**
	 * Ticketing repository.
	 *
	 * @var TicketingRepository
	 */
	private TicketingRepository $ticketing_repository;

	/**
	 * Constructor.
	 *
	 * @param TicketingRepository|null $ticketing_repository Optional ticketing repository.
	 */
	public function __construct( ?TicketingRepository $ticketing_repository = null ) {
		$this->ticketing_repository = $ticketing_repository ?? new TicketingRepository();
	}

	/**
	 * Determines whether an event is finished for a given date.
	 *
	 * @param string $start_date Event start date (Y-m-d).
	 * @param string $end_date   Event end date (Y-m-d).
	 * @param string $today      Reference date (Y-m-d).
	 * @return bool
	 */
	public static function is_date_finished( string $start_date, string $end_date, string $today ): bool {
		$effective_end = '' !== $end_date ? $end_date : $start_date;
		if ( '' === $effective_end ) {
			return false;
		}

		return $today > $effective_end;
	}

	/**
	 * Evaluates whether a linked HelloAsso campaign accepts registrations.
	 *
	 * @param array<string, mixed>|null $campaign       Campaign record or null.
	 * @param bool                      $event_finished Whether the event is already finished.
	 * @return bool
	 */
	public static function is_campaign_registration_open( ?array $campaign, bool $event_finished ): bool {
		if ( $event_finished || null === $campaign ) {
			return false;
		}

		if ( empty( $campaign['public_url'] ) ) {
			return false;
		}

		return 'Public' === (string) ( $campaign['ha_state'] ?? '' );
	}

	/**
	 * Resolves the canonical URL of an event (linked published WP page or event permalink).
	 *
	 * @param int $event_id Agenda post ID.
	 * @return string
	 */
	public function get_canonical_url( int $event_id ): string {
		$target = $this->get_canonical_target( $event_id );
		return $target['url'];
	}

	/**
	 * Resolves the canonical target metadata for an event.
	 *
	 * @param int $event_id Agenda post ID.
	 * @return array{url: string, target_type: string, target_post_id: int}
	 */
	public function get_canonical_target( int $event_id ): array {
		if ( $event_id <= 0 ) {
			return array(
				'url'            => '',
				'target_type'    => 'agenda_event',
				'target_post_id' => 0,
			);
		}

		$linked_page_id = (int) get_post_meta( $event_id, '_dame_linked_landing_page_id', true );
		if ( $linked_page_id > 0 && 'publish' === get_post_status( $linked_page_id ) ) {
			$page_url = get_permalink( $linked_page_id );
			if ( is_string( $page_url ) && '' !== $page_url ) {
				return array(
					'url'            => $page_url,
					'target_type'    => 'wp_page',
					'target_post_id' => $linked_page_id,
				);
			}
		}

		$event_url = get_permalink( $event_id );

		return array(
			'url'            => is_string( $event_url ) ? $event_url : '',
			'target_type'    => 'agenda_event',
			'target_post_id' => $event_id,
		);
	}

	/**
	 * Checks whether an agenda event is finished (today > effective end date).
	 *
	 * @param int         $event_id Agenda post ID.
	 * @param string|null $today    Optional reference date (Y-m-d). Defaults to local WordPress date.
	 * @return bool
	 */
	public function is_event_finished( int $event_id, ?string $today = null ): bool {
		if ( $event_id <= 0 ) {
			return false;
		}

		$ref_date   = $today ?? current_datetime()->format( 'Y-m-d' );
		$start_date = (string) get_post_meta( $event_id, '_dame_start_date', true );
		$end_date   = (string) get_post_meta( $event_id, '_dame_end_date', true );

		return self::is_date_finished( $start_date, $end_date, $ref_date );
	}

	/**
	 * Checks whether the linked volunteer call should still be displayed publicly.
	 *
	 * @param int         $event_id Agenda post ID.
	 * @param string|null $today    Optional reference date (Y-m-d).
	 * @return bool
	 */
	public function is_benevolat_visible( int $event_id, ?string $today = null ): bool {
		if ( $event_id <= 0 ) {
			return false;
		}

		$benevolat_id = (int) get_post_meta( $event_id, '_dame_linked_benevolat_id', true );
		if ( $benevolat_id <= 0 || 'publish' !== get_post_status( $benevolat_id ) ) {
			return false;
		}

		return ! $this->is_event_finished( $event_id, $today );
	}

	/**
	 * Retrieves the HelloAsso campaign linked to an event, if any.
	 *
	 * @param int $event_id Agenda post ID.
	 * @return array<string, mixed>|null
	 */
	public function get_linked_campaign( int $event_id ): ?array {
		if ( $event_id <= 0 ) {
			return null;
		}

		$campaign_id = (int) get_post_meta( $event_id, '_dame_linked_ha_campaign_id', true );
		if ( $campaign_id <= 0 ) {
			return null;
		}

		return $this->ticketing_repository->get_campaign( $campaign_id );
	}

	/**
	 * Checks whether HelloAsso registration is open for an event.
	 *
	 * @param int         $event_id Agenda post ID.
	 * @param string|null $today    Optional reference date (Y-m-d).
	 * @return bool
	 */
	public function is_registration_open( int $event_id, ?string $today = null ): bool {
		$campaign = $this->get_linked_campaign( $event_id );
		$finished = $this->is_event_finished( $event_id, $today );

		return self::is_campaign_registration_open( $campaign, $finished );
	}

	/**
	 * Finds the published agenda event linked to a dedicated landing page.
	 *
	 * @param int $page_id WordPress page ID.
	 * @return int Agenda post ID or 0 if not found.
	 */
	public function find_event_by_landing_page_id( int $page_id ): int {
		if ( $page_id <= 0 ) {
			return 0;
		}

		$cache_key = 'event_by_landing_page_' . $page_id;
		$cached    = wp_cache_get( $cache_key, 'dame_agenda' );
		if ( false !== $cached && is_numeric( $cached ) ) {
			return (int) $cached;
		}

		$query = new WP_Query(
			array(
				'post_type'      => 'dame_agenda',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Cached lookup by linked landing page ID.
				'meta_key'       => '_dame_linked_landing_page_id',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'meta_value'     => $page_id,
			)
		);

		$event_id = 0;
		if ( ! empty( $query->posts ) && is_numeric( $query->posts[0] ) ) {
			$event_id = (int) $query->posts[0];
		}

		wp_cache_set( $cache_key, $event_id, 'dame_agenda', 3600 );

		return $event_id;
	}

	/**
	 * Renders the HelloAsso registration button or widget for an event.
	 *
	 * @param int    $event_id Agenda post ID.
	 * @param string $mode     Display mode ('button' or 'widget').
	 * @return string
	 */
	public function render_helloasso_registration( int $event_id, string $mode = 'button' ): string {
		$campaign = $this->get_linked_campaign( $event_id );
		if ( null === $campaign ) {
			return '';
		}

		$normalized_mode = ( 'widget' === $mode ) ? 'widget' : 'button';

		if ( ! $this->is_registration_open( $event_id ) ) {
			if ( 'widget' === $normalized_mode ) {
				return '<div class="dame-event-registration dame-event-registration--closed"><p>'
					. esc_html__( 'Les inscriptions pour cet événement sont closes.', 'dame' )
					. '</p></div>';
			}

			return '';
		}

		$public_url = (string) ( $campaign['public_url'] ?? '' );
		if ( '' === $public_url ) {
			return '';
		}

		if ( shortcode_exists( 'helloasso' ) ) {
			if ( 'widget' === $normalized_mode ) {
				return do_shortcode( '[helloasso campaign="' . esc_url( $public_url ) . '" type="widget" height="750px"]' );
			}

			return do_shortcode( '[helloasso campaign="' . esc_url( $public_url ) . '" type="widget-bouton" height="70px"]' );
		}

		return '<div class="dame-event-registration-fallback">'
			. '<a href="' . esc_url( $public_url ) . '" target="_blank" rel="noopener noreferrer" class="button button-primary dame-button-helloasso">'
			. esc_html__( 'S\'inscrire sur HelloAsso', 'dame' )
			. '</a>'
			. '</div>';
	}
}
