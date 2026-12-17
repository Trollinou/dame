<?php
/**
 * Tournaments & Stages Hub Shortcode.
 *
 * @package DAME\Shortcodes
 */

declare(strict_types=1);

namespace DAME\Shortcodes;

use DAME\Services\Agenda\DynamicMenuService;
use DateTimeImmutable;
use Exception;

if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Handles the [dame_tournaments_hub] shortcode and block rendering.
 */
class TournamentsHub {

	/**
	 * Initializes the shortcode.
	 */
	public function init(): void {
		add_shortcode( 'dame_tournaments_hub', array( $this, 'render' ) );
	}

	/**
	 * Renders the Tournaments & Stages hub with upcoming and past/recap sections.
	 *
	 * @param array<string, mixed>|string $atts Shortcode or block attributes.
	 * @return string
	 */
	public function render( $atts = array() ): string {
		unset( $atts );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public season filter query parameter.
		$selected_season = isset( $_GET['dame_hub_season'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['dame_hub_season'] ) ) : '';

		$service = new DynamicMenuService();
		$data    = $service->get_hub_events( '' !== $selected_season ? $selected_season : null );

		wp_enqueue_style( 'dame-public-styles' );

		$upcoming = $data['upcoming'];
		$past     = $data['past'];
		$seasons  = $data['seasons'];

		ob_start();
		?>
		<div class="dame-tournaments-hub">
			<section class="dame-tournaments-hub__section dame-tournaments-hub__section--upcoming">
				<h2 class="dame-tournaments-hub__heading"><?php esc_html_e( 'À venir & Inscriptions ouvertes', 'dame' ); ?></h2>

				<?php if ( empty( $upcoming ) ) : ?>
					<p class="dame-tournaments-hub__empty"><?php esc_html_e( 'Aucun stage ou tournoi à venir n\'est encore ouvert pour le moment.', 'dame' ); ?></p>
				<?php else : ?>
					<div class="dame-tournaments-hub__grid">
						<?php foreach ( $upcoming as $event ) : ?>
							<article class="dame-tournaments-hub__card">
								<?php if ( ! empty( $event['thumbnail_url'] ) ) : ?>
									<a class="dame-tournaments-hub__media" href="<?php echo esc_url( (string) $event['canonical_url'] ); ?>">
										<img
											src="<?php echo esc_url( (string) $event['thumbnail_url'] ); ?>"
											alt="<?php echo esc_attr( (string) $event['title'] ); ?>"
											loading="lazy"
										/>
									</a>
								<?php endif; ?>

								<div class="dame-tournaments-hub__body">
									<span class="dame-tournaments-hub__badge"><?php echo esc_html( (string) $event['profile_label'] ); ?></span>
									<h3 class="dame-tournaments-hub__title">
										<a href="<?php echo esc_url( (string) $event['canonical_url'] ); ?>">
											<?php echo esc_html( (string) $event['title'] ); ?>
										</a>
									</h3>

									<p class="dame-tournaments-hub__meta">
										<span><?php echo esc_html( $this->format_date_range( (string) $event['start_date'], (string) $event['end_date'] ) ); ?></span>
										<?php
										$place = ! empty( $event['city'] ) ? (string) $event['city'] : (string) $event['location_name'];
										if ( '' !== $place ) :
											?>
											<span> &bull; <?php echo esc_html( $place ); ?></span>
										<?php endif; ?>
									</p>

									<div class="dame-tournaments-hub__actions">
										<a class="button dame-tournaments-hub__cta" href="<?php echo esc_url( (string) $event['canonical_url'] ); ?>">
											<?php esc_html_e( 'Découvrir / Informations', 'dame' ); ?>
										</a>
										<?php if ( ! empty( $event['registration_open'] ) && ! empty( $event['helloasso_url'] ) ) : ?>
											<a
												class="button button-primary dame-tournaments-hub__cta dame-tournaments-hub__cta--register"
												href="<?php echo esc_url( (string) $event['helloasso_url'] ); ?>"
												target="_blank"
												rel="noopener noreferrer"
											>
												<?php esc_html_e( 'S\'inscrire (HelloAsso)', 'dame' ); ?>
											</a>
										<?php endif; ?>
									</div>
								</div>
							</article>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</section>

			<section class="dame-tournaments-hub__section dame-tournaments-hub__section--past">
				<div class="dame-tournaments-hub__header">
					<h2 class="dame-tournaments-hub__heading"><?php esc_html_e( 'Éditions passées & Bilans', 'dame' ); ?></h2>

					<?php if ( ! empty( $seasons ) ) : ?>
						<form method="get" class="dame-tournaments-hub__filter">
							<label for="dame_hub_season" class="screen-reader-text"><?php esc_html_e( 'Filtrer par saison', 'dame' ); ?></label>
							<select id="dame_hub_season" name="dame_hub_season" onchange="this.form.submit()">
								<option value=""><?php esc_html_e( 'Toutes les saisons', 'dame' ); ?></option>
								<?php foreach ( $seasons as $season ) : ?>
									<option value="<?php echo esc_attr( $season ); ?>" <?php selected( $selected_season, $season ); ?>>
										<?php
										printf(
											/* translators: %s: Season label e.g. 2026-2027 */
											esc_html__( 'Saison %s', 'dame' ),
											esc_html( $season )
										);
										?>
									</option>
								<?php endforeach; ?>
							</select>
						</form>
					<?php endif; ?>
				</div>

				<?php if ( empty( $past ) ) : ?>
					<p class="dame-tournaments-hub__empty"><?php esc_html_e( 'Aucune édition passée trouvée pour cette sélection.', 'dame' ); ?></p>
				<?php else : ?>
					<div class="dame-tournaments-hub__grid">
						<?php foreach ( $past as $event ) : ?>
							<article class="dame-tournaments-hub__card dame-tournaments-hub__card--past">
								<?php if ( ! empty( $event['thumbnail_url'] ) ) : ?>
									<a class="dame-tournaments-hub__media" href="<?php echo esc_url( (string) $event['canonical_url'] ); ?>">
										<img
											src="<?php echo esc_url( (string) $event['thumbnail_url'] ); ?>"
											alt="<?php echo esc_attr( (string) $event['title'] ); ?>"
											loading="lazy"
										/>
									</a>
								<?php endif; ?>

								<div class="dame-tournaments-hub__body">
									<div class="dame-tournaments-hub__badges">
										<span class="dame-tournaments-hub__badge"><?php echo esc_html( (string) $event['profile_label'] ); ?></span>
										<?php if ( ! empty( $event['has_photos'] ) ) : ?>
											<span class="dame-tournaments-hub__badge dame-tournaments-hub__badge--photos">
												📷
												<?php if ( ! empty( $event['photos_count'] ) ) : ?>
													<?php
													echo esc_html(
														sprintf(
															/* translators: %d: Number of photos */
															__( '%d photos disponibles', 'dame' ),
															(int) $event['photos_count']
														)
													);
													?>
												<?php else : ?>
													<?php esc_html_e( 'Photos disponibles', 'dame' ); ?>
												<?php endif; ?>
											</span>
										<?php endif; ?>
									</div>

									<h3 class="dame-tournaments-hub__title">
										<a href="<?php echo esc_url( (string) $event['canonical_url'] ); ?>">
											<?php echo esc_html( (string) $event['title'] ); ?>
										</a>
									</h3>

									<p class="dame-tournaments-hub__meta">
										<span><?php echo esc_html( $this->format_date_range( (string) $event['start_date'], (string) $event['end_date'] ) ); ?></span>
										<?php
										$place = ! empty( $event['city'] ) ? (string) $event['city'] : (string) $event['location_name'];
										if ( '' !== $place ) :
											?>
											<span> &bull; <?php echo esc_html( $place ); ?></span>
										<?php endif; ?>
									</p>

									<div class="dame-tournaments-hub__actions">
										<?php if ( ! empty( $event['recap_url'] ) ) : ?>
											<a class="button button-primary dame-tournaments-hub__cta" href="<?php echo esc_url( (string) $event['recap_url'] ); ?>">
												<?php esc_html_e( 'Lire le bilan', 'dame' ); ?>
											</a>
										<?php endif; ?>
										<a class="button dame-tournaments-hub__cta" href="<?php echo esc_url( (string) $event['canonical_url'] ); ?>">
											<?php esc_html_e( 'Page de l\'événement', 'dame' ); ?>
										</a>
									</div>
								</div>
							</article>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</section>
		</div>
		<?php
		$output = ob_get_clean();
		return false !== $output ? $output : '';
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
