<?php
/**
 * Admin 1-Click Actions for Event Lifecycle Orchestration.
 *
 * @package DAME\Admin\Actions
 */

declare(strict_types=1);

namespace DAME\Admin\Actions;

use DAME\Services\Agenda\EventProfileService;
use DAME\Services\Agenda\EventResolver;
use DAME\Services\Agenda\PreparationDashboardService;
use DAME\Services\BenevolatArticleSync;
use DateTimeImmutable;
use Exception;

/**
 * Handles 1-click volunteer call creation, promotional mailing draft creation,
 * and checklist step N/A toggling.
 */
class EventLifecycleActions {

	/**
	 * Registers admin_post action handlers.
	 */
	public function init(): void {
		add_action( 'admin_post_dame_create_event_benevolat', array( $this, 'handle_create_benevolat' ) );
		add_action( 'admin_post_dame_create_event_promo', array( $this, 'handle_create_promo' ) );
		add_action( 'admin_post_dame_toggle_checklist_step', array( $this, 'handle_toggle_step' ) );
	}

	/**
	 * Creates a draft volunteer call (CPT benevolat) linked to an agenda event in 1 click.
	 */
	public function handle_create_benevolat(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Validated immediately via check_admin_referer.
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		check_admin_referer( 'dame_create_event_benevolat_' . $event_id );

		if ( $event_id <= 0 || ! current_user_can( 'edit_posts' ) || ! current_user_can( 'edit_post', $event_id ) ) {
			wp_die( esc_html__( 'Permissions insuffisantes.', 'dame' ) );
		}

		$existing_id = (int) get_post_meta( $event_id, '_dame_linked_benevolat_id', true );
		if ( $existing_id > 0 && 'trash' !== get_post_status( $existing_id ) ) {
			wp_safe_redirect( admin_url( 'post.php?post=' . $existing_id . '&action=edit' ) );
			exit;
		}

		$event_title = (string) get_the_title( $event_id );
		$start_date  = (string) get_post_meta( $event_id, '_dame_start_date', true );
		$end_date    = (string) get_post_meta( $event_id, '_dame_end_date', true );

		$benevolat_data = $this->build_initial_benevolat_dates( $start_date, $end_date );

		$benevolat_id = BenevolatArticleSync::run_suspended(
			static function () use ( $event_id, $event_title, $benevolat_data ): int {
				$inserted = wp_insert_post(
					array(
						'post_type'   => 'benevolat',
						'post_status' => 'draft',
						'post_title'  => sprintf(
							/* translators: %s: Event title */
							__( 'Appel à bénévoles — %s', 'dame' ),
							$event_title
						),
					),
					true
				);

				if ( is_wp_error( $inserted ) || $inserted <= 0 ) {
					return 0;
				}

				update_post_meta( $inserted, '_dame_benevolat_data', $benevolat_data );
				update_post_meta( $inserted, '_dame_linked_agenda_id', $event_id );
				update_post_meta( $event_id, '_dame_linked_benevolat_id', $inserted );

				return (int) $inserted;
			}
		);

		if ( ! is_int( $benevolat_id ) || $benevolat_id <= 0 ) {
			wp_die( esc_html__( 'Impossible de créer l\'appel à bénévoles.', 'dame' ) );
		}

		( new PreparationDashboardService() )->invalidate_cache();

		wp_safe_redirect( admin_url( 'post.php?post=' . $benevolat_id . '&action=edit' ) );
		exit;
	}

	/**
	 * Creates a pre-filled promotional mailing draft (CPT dame_message) in 1 click.
	 */
	public function handle_create_promo(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Validated immediately via check_admin_referer.
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		check_admin_referer( 'dame_create_event_promo_' . $event_id );

		if ( $event_id <= 0 || ! current_user_can( 'edit_dame_messages' ) ) {
			wp_die( esc_html__( 'Permissions insuffisantes.', 'dame' ) );
		}

		$event_title = (string) get_the_title( $event_id );
		$start_date  = (string) get_post_meta( $event_id, '_dame_start_date', true );
		$end_date    = (string) get_post_meta( $event_id, '_dame_end_date', true );
		$start_time  = (string) get_post_meta( $event_id, '_dame_start_time', true );
		$end_time    = (string) get_post_meta( $event_id, '_dame_end_time', true );
		$all_day     = (bool) get_post_meta( $event_id, '_dame_all_day', true );
		$location    = (string) get_post_meta( $event_id, '_dame_location_name', true );
		$city        = (string) get_post_meta( $event_id, '_dame_city', true );
		$description = (string) get_post_meta( $event_id, '_dame_agenda_description', true );
		$banner_id   = (int) get_post_meta( $event_id, '_dame_event_banner_id', true );

		$resolver      = new EventResolver();
		$canonical_url = $resolver->get_canonical_url( $event_id );
		$date_label    = $this->format_date_range( $start_date, $end_date );
		$subject       = '' !== $date_label ? sprintf( '%s — %s', $event_title, $date_label ) : $event_title;

		$html_parts = array();

		if ( $banner_id > 0 ) {
			$banner_url = wp_get_attachment_image_url( $banner_id, 'large' );
			if ( is_string( $banner_url ) && '' !== $banner_url ) {
				$html_parts[] = sprintf(
					'<p style="text-align: center;"><a href="%1$s"><img src="%2$s" alt="%3$s" style="max-width: 100%%; height: auto; border-radius: 6px;" /></a></p>',
					esc_url( $canonical_url ),
					esc_url( $banner_url ),
					esc_attr( $event_title )
				);
			}
		}

		$html_parts[] = '<h2>' . esc_html( $event_title ) . '</h2>';

		$meta_lines = array();
		if ( '' !== $date_label ) {
			$meta_lines[] = '<strong>' . esc_html__( 'Date :', 'dame' ) . '</strong> ' . esc_html( $date_label );
		}
		if ( ! $all_day && '' !== $start_time ) {
			$time_str     = $start_time . ( '' !== $end_time ? ' - ' . $end_time : '' );
			$meta_lines[] = '<strong>' . esc_html__( 'Horaires :', 'dame' ) . '</strong> ' . esc_html( $time_str );
		}
		$place = trim( $location . ( '' !== $location && '' !== $city ? ' — ' : '' ) . $city );
		if ( '' !== $place ) {
			$meta_lines[] = '<strong>' . esc_html__( 'Lieu :', 'dame' ) . '</strong> ' . esc_html( $place );
		}

		if ( ! empty( $meta_lines ) ) {
			$html_parts[] = '<p>' . implode( '<br />', $meta_lines ) . '</p>';
		}

		if ( '' !== trim( $description ) ) {
			$excerpt      = wp_trim_words( wp_strip_all_tags( $description ), 60, '…' );
			$html_parts[] = '<p>' . esc_html( $excerpt ) . '</p>';
		}

		$cta_links = array();
		if ( '' !== $canonical_url ) {
			$cta_links[] = sprintf(
				'<a href="%1$s" style="display: inline-block; padding: 10px 18px; background-color: #2271b1; color: #ffffff; text-decoration: none; border-radius: 4px; font-weight: bold;">%2$s</a>',
				esc_url( $canonical_url ),
				esc_html__( 'Voir les informations complètes', 'dame' )
			);
		}

		if ( $resolver->is_registration_open( $event_id ) ) {
			$campaign = $resolver->get_linked_campaign( $event_id );
			if ( is_array( $campaign ) && ! empty( $campaign['public_url'] ) ) {
				$cta_links[] = sprintf(
					'<a href="%1$s" style="display: inline-block; padding: 10px 18px; background-color: #00a32a; color: #ffffff; text-decoration: none; border-radius: 4px; font-weight: bold;">%2$s</a>',
					esc_url( (string) $campaign['public_url'] ),
					esc_html__( 'S\'inscrire en ligne (HelloAsso)', 'dame' )
				);
			}
		}

		if ( ! empty( $cta_links ) ) {
			$html_parts[] = '<p style="margin-top: 20px;">' . implode( '&nbsp;&nbsp;', $cta_links ) . '</p>';
		}

		$message_id = wp_insert_post(
			array(
				'post_type'    => 'dame_message',
				'post_status'  => 'draft',
				'post_title'   => $subject,
				'post_content' => implode( "\n\n", $html_parts ),
			),
			true
		);

		if ( is_wp_error( $message_id ) || $message_id <= 0 ) {
			wp_die( esc_html__( 'Impossible de créer le brouillon de promotion.', 'dame' ) );
		}

		update_post_meta( $message_id, '_dame_linked_agenda_id', $event_id );

		$promos = get_post_meta( $event_id, '_dame_promo_message_ids', true );
		if ( ! is_array( $promos ) ) {
			$promos = array();
		}
		$promos[] = array(
			'message_id' => (int) $message_id,
			'created_at' => current_datetime()->format( 'Y-m-d H:i:s' ),
			'sent_at'    => null,
		);
		update_post_meta( $event_id, '_dame_promo_message_ids', $promos );

		( new PreparationDashboardService() )->invalidate_cache();

		wp_safe_redirect( admin_url( 'post.php?post=' . (int) $message_id . '&action=edit' ) );
		exit;
	}

	/**
	 * Toggles the manual N/A skipped state of a checklist step for a given event.
	 */
	public function handle_toggle_step(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Validated immediately via check_admin_referer.
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Validated immediately via check_admin_referer.
		$step_key = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( (string) $_GET['step'] ) ) : '';

		check_admin_referer( 'dame_toggle_step_' . $event_id . '_' . $step_key );

		if ( $event_id <= 0 || '' === $step_key || ! current_user_can( 'edit_post', $event_id ) ) {
			wp_die( esc_html__( 'Permissions insuffisantes.', 'dame' ) );
		}

		$definitions = EventProfileService::get_step_definitions();
		if ( ! isset( $definitions[ $step_key ] ) ) {
			wp_safe_redirect( admin_url( 'post.php?post=' . $event_id . '&action=edit' ) );
			exit;
		}

		$skipped_raw = get_post_meta( $event_id, '_dame_checklist_skipped_steps', true );
		$skipped     = is_array( $skipped_raw ) ? array_map( 'strval', $skipped_raw ) : array();

		if ( in_array( $step_key, $skipped, true ) ) {
			$skipped = array_values( array_diff( $skipped, array( $step_key ) ) );
		} else {
			$skipped[] = $step_key;
		}

		update_post_meta( $event_id, '_dame_checklist_skipped_steps', $skipped );
		( new PreparationDashboardService() )->invalidate_cache();

		wp_safe_redirect( admin_url( 'post.php?post=' . $event_id . '&action=edit' ) );
		exit;
	}

	/**
	 * Builds initial empty date groups for a volunteer call from event dates.
	 *
	 * @param string $start_date Start date (Y-m-d).
	 * @param string $end_date   End date (Y-m-d).
	 * @return array<int, array{date: string, time_slots: array<int, mixed>}>
	 */
	private function build_initial_benevolat_dates( string $start_date, string $end_date ): array {
		if ( '' === $start_date ) {
			return array();
		}

		$effective_end = '' !== $end_date ? $end_date : $start_date;

		try {
			$cursor = new DateTimeImmutable( $start_date );
			$end_dt = new DateTimeImmutable( $effective_end );
			if ( $end_dt < $cursor ) {
				$end_dt = $cursor;
			}

			$groups = array();
			$guard  = 0;
			while ( $cursor <= $end_dt && $guard < 31 ) {
				$groups[] = array(
					'date'       => $cursor->format( 'Y-m-d' ),
					'time_slots' => array(),
				);
				$cursor   = $cursor->modify( '+1 day' );
				++$guard;
			}

			return $groups;
		} catch ( Exception $e ) {
			unset( $e );
			return array();
		}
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
