<?php
/**
 * Featured Events Shortcode.
 *
 * @package DAME\Shortcodes
 */

declare(strict_types=1);

namespace DAME\Shortcodes;

use DAME\Services\Agenda\FeaturedEventService;

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Handles the [dame_featured_events] shortcode and block rendering.
 */
class FeaturedEvents {

	/**
	 * Initializes the shortcode.
	 */
	public function init(): void {
		add_shortcode( 'dame_featured_events', array( $this, 'render' ) );
	}

	/**
	 * Renders homepage featured event banners (static if 1, carousel if 2+, empty if 0).
	 *
	 * @param array<string, mixed>|string $atts Shortcode or block attributes.
	 * @return string
	 */
	public function render( $atts = array() ): string {
		unset( $atts );

		$service = new FeaturedEventService();
		$events  = $service->get_featured_events();
		$count   = count( $events );

		if ( 0 === $count ) {
			return '';
		}

		wp_enqueue_style( 'dame-public-styles' );

		if ( 1 === $count ) {
			$event = $events[0];
			ob_start();
			?>
			<div class="dame-featured-events dame-featured-events--single">
				<a class="dame-featured-events__link" href="<?php echo esc_url( $event->target_url ); ?>">
					<img
						class="dame-featured-events__image"
						src="<?php echo esc_url( $event->banner_url ); ?>"
						alt="<?php echo esc_attr( $event->banner_alt ); ?>"
						<?php if ( $event->banner_width > 0 ) : ?>
							width="<?php echo esc_attr( (string) $event->banner_width ); ?>"
						<?php endif; ?>
						<?php if ( $event->banner_height > 0 ) : ?>
							height="<?php echo esc_attr( (string) $event->banner_height ); ?>"
						<?php endif; ?>
						loading="eager"
						fetchpriority="high"
					/>
				</a>
			</div>
			<?php
			$output = ob_get_clean();
			return false !== $output ? $output : '';
		}

		if ( function_exists( 'wp_enqueue_script_module' ) ) {
			wp_enqueue_script_module( 'dame/featured-events' );
		}

		$context = array(
			'currentIndex' => 0,
			'total'        => $count,
			'isPaused'     => false,
			'autoplayMs'   => 6000,
		);

		$context_attr = function_exists( 'wp_interactivity_data_wp_context' )
			? wp_interactivity_data_wp_context( $context )
			: 'data-wp-context=\'' . wp_json_encode( $context ) . '\'';

		ob_start();
		?>
		<div
			class="dame-featured-events dame-featured-events--carousel"
			role="region"
			aria-roledescription="carousel"
			aria-label="<?php esc_attr_e( 'Événements à la une', 'dame' ); ?>"
			data-wp-interactive="dame/featured-events"
			<?php echo $context_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			data-wp-init="callbacks.initAutoplay"
			data-wp-on--mouseenter="actions.pause"
			data-wp-on--mouseleave="actions.resume"
			data-wp-on--focusin="actions.pause"
			data-wp-on--focusout="actions.resume"
		>
			<div class="dame-featured-events__viewport">
				<div class="dame-featured-events__track" data-wp-style--transform="state.trackTransform">
					<?php foreach ( $events as $index => $event ) : ?>
						<?php $is_first = ( 0 === $index ); ?>
						<div class="dame-featured-events__slide">
							<a class="dame-featured-events__link" href="<?php echo esc_url( $event->target_url ); ?>">
								<img
									class="dame-featured-events__image"
									src="<?php echo esc_url( $event->banner_url ); ?>"
									alt="<?php echo esc_attr( $event->banner_alt ); ?>"
									<?php if ( $event->banner_width > 0 ) : ?>
										width="<?php echo esc_attr( (string) $event->banner_width ); ?>"
									<?php endif; ?>
									<?php if ( $event->banner_height > 0 ) : ?>
										height="<?php echo esc_attr( (string) $event->banner_height ); ?>"
									<?php endif; ?>
									loading="<?php echo $is_first ? 'eager' : 'lazy'; ?>"
									<?php if ( $is_first ) : ?>
										fetchpriority="high"
									<?php endif; ?>
								/>
							</a>
						</div>
					<?php endforeach; ?>
				</div>

				<button
					type="button"
					class="dame-featured-events__nav dame-featured-events__nav--prev"
					aria-label="<?php esc_attr_e( 'Bannière précédente', 'dame' ); ?>"
					data-wp-on--click="actions.prev"
				>
					&#8249;
				</button>
				<button
					type="button"
					class="dame-featured-events__nav dame-featured-events__nav--next"
					aria-label="<?php esc_attr_e( 'Bannière suivante', 'dame' ); ?>"
					data-wp-on--click="actions.next"
				>
					&#8250;
				</button>
			</div>

			<div class="dame-featured-events__dots" role="tablist" aria-label="<?php esc_attr_e( 'Choisir une bannière', 'dame' ); ?>">
				<?php foreach ( $events as $index => $event ) : ?>
					<?php
					$dot_ctx      = array( 'slideIndex' => $index );
					$dot_ctx_attr = function_exists( 'wp_interactivity_data_wp_context' )
						? wp_interactivity_data_wp_context( $dot_ctx )
						: 'data-wp-context=\'' . wp_json_encode( $dot_ctx ) . '\'';
					?>
					<button
						type="button"
						class="dame-featured-events__dot<?php echo 0 === $index ? ' is-active' : ''; ?>"
						aria-label="<?php echo esc_attr( $event->title ); ?>"
						<?php echo $dot_ctx_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						data-wp-on--click="actions.goTo"
						data-wp-class--is-active="state.isDotActive"
						data-wp-bind--aria-current="state.isDotActive"
					></button>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
		$output = ob_get_clean();
		return false !== $output ? $output : '';
	}
}
