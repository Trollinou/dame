<?php
/**
 * Event Registration Shortcode.
 *
 * @package DAME\Shortcodes
 */

declare(strict_types=1);

namespace DAME\Shortcodes;

use DAME\Services\Agenda\EventResolver;

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Handles the [dame_event_registration] shortcode and block rendering.
 */
class EventRegistration {

	/**
	 * Initializes the shortcode.
	 */
	public function init(): void {
		add_shortcode( 'dame_event_registration', array( $this, 'render' ) );
	}

	/**
	 * Renders the event registration widget or button.
	 *
	 * @param array<string, mixed>|string $atts Shortcode or block attributes.
	 * @return string
	 */
	public function render( $atts = array() ): string {
		$raw_atts = is_array( $atts ) ? $atts : array();

		// Support both snake_case shortcode attributes and camelCase block attributes.
		if ( isset( $raw_atts['eventId'] ) && ! isset( $raw_atts['event_id'] ) ) {
			$raw_atts['event_id'] = $raw_atts['eventId'];
		}

		$atts = shortcode_atts(
			array(
				'mode'     => 'widget',
				'event_id' => 'auto',
			),
			$raw_atts,
			'dame_event_registration'
		);

		$mode = ( 'button' === strtolower( (string) $atts['mode'] ) ) ? 'button' : 'widget';

		$resolver = new EventResolver();
		$event_id = 0;

		if ( 'auto' === strtolower( trim( (string) $atts['event_id'] ) ) ) {
			$current_id = (int) get_the_ID();
			if ( $current_id > 0 ) {
				if ( 'dame_agenda' === get_post_type( $current_id ) ) {
					$event_id = $current_id;
				} else {
					$event_id = $resolver->find_event_by_landing_page_id( $current_id );
				}
			}
		} else {
			$event_id = absint( $atts['event_id'] );
		}

		if ( $event_id <= 0 ) {
			return '';
		}

		$html = $resolver->render_helloasso_registration( $event_id, $mode );
		if ( '' === $html ) {
			return '';
		}

		wp_enqueue_style( 'dame-public-styles' );

		return '<div class="dame-event-registration-shortcode">' . $html . '</div>';
	}
}
