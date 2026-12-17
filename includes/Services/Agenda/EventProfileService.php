<?php
/**
 * Event Profile Service.
 *
 * @package DAME\Services\Agenda
 */

declare(strict_types=1);

namespace DAME\Services\Agenda;

/**
 * Manages configurable event lifecycle profiles stored in WordPress options.
 */
class EventProfileService {

	/**
	 * WordPress option name for event profiles.
	 */
	public const OPTION_NAME = 'dame_event_profiles';

	/**
	 * Cache key for event profiles in the dame_agenda group.
	 */
	private const CACHE_KEY = 'event_profiles';

	/**
	 * Returns all supported lifecycle step definitions.
	 *
	 * @return array<string, array{label: string, is_post_event: bool}>
	 */
	public static function get_step_definitions(): array {
		return array(
			'location'      => array(
				'label'         => __( 'Date et lieu précisés', 'dame' ),
				'is_post_event' => false,
			),
			'ffe'           => array(
				'label'         => __( 'Homologation FFE', 'dame' ),
				'is_post_event' => false,
			),
			'landing_page'  => array(
				'label'         => __( 'Fiche / Page vitrine prête', 'dame' ),
				'is_post_event' => false,
			),
			'media'         => array(
				'label'         => __( 'Bannière & affiche', 'dame' ),
				'is_post_event' => false,
			),
			'helloasso'     => array(
				'label'         => __( 'Billetterie HelloAsso', 'dame' ),
				'is_post_event' => false,
			),
			'promo_mailing' => array(
				'label'         => __( 'Promotion mailing', 'dame' ),
				'is_post_event' => false,
			),
			'benevolat'     => array(
				'label'         => __( 'Appel à bénévoles', 'dame' ),
				'is_post_event' => false,
			),
			'featured_home' => array(
				'label'         => __( 'Mise en avant en accueil', 'dame' ),
				'is_post_event' => false,
			),
			'piwigo'        => array(
				'label'         => __( 'Album photos Piwigo', 'dame' ),
				'is_post_event' => true,
			),
			'recap_post'    => array(
				'label'         => __( 'Article bilan publié', 'dame' ),
				'is_post_event' => true,
			),
		);
	}

	/**
	 * Returns default lifecycle profiles matching the functional design specification.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_default_profiles(): array {
		return array(
			'standard'        => array(
				'slug'                       => 'standard',
				'label'                      => __( 'Standard (sans suivi)', 'dame' ),
				'is_promoted'                => false,
				'show_in_tournaments_hub'    => false,
				'preparation_horizon_days'   => 0,
				'default_banner_days_before' => 0,
				'menu_grace_days_after'      => 1,
				'steps'                      => array(),
			),
			'stage'           => array(
				'slug'                       => 'stage',
				'label'                      => __( 'Stage club / vacances', 'dame' ),
				'is_promoted'                => true,
				'show_in_tournaments_hub'    => true,
				'preparation_horizon_days'   => 45,
				'default_banner_days_before' => 21,
				'menu_grace_days_after'      => 1,
				'steps'                      => array(
					'location'      => array(
						'enabled'     => true,
						'days_before' => 30,
					),
					'ffe'           => array(
						'enabled'     => false,
						'days_before' => 30,
					),
					'landing_page'  => array(
						'enabled'     => true,
						'days_before' => 30,
					),
					'media'         => array(
						'enabled'     => true,
						'days_before' => 25,
					),
					'helloasso'     => array(
						'enabled'     => true,
						'days_before' => 30,
					),
					'promo_mailing' => array(
						'enabled'     => true,
						'days_before' => 21,
					),
					'benevolat'     => array(
						'enabled'     => false,
						'days_before' => 21,
					),
					'featured_home' => array(
						'enabled'     => true,
						'days_before' => 21,
					),
					'piwigo'        => array(
						'enabled'    => true,
						'days_after' => 3,
					),
					'recap_post'    => array(
						'enabled'    => true,
						'days_after' => 7,
					),
				),
			),
			'tournoi_interne' => array(
				'slug'                       => 'tournoi_interne',
				'label'                      => __( 'Tournoi interne', 'dame' ),
				'is_promoted'                => true,
				'show_in_tournaments_hub'    => true,
				'preparation_horizon_days'   => 30,
				'default_banner_days_before' => 15,
				'menu_grace_days_after'      => 1,
				'steps'                      => array(
					'location'      => array(
						'enabled'     => true,
						'days_before' => 21,
					),
					'ffe'           => array(
						'enabled'     => false,
						'days_before' => 21,
					),
					'landing_page'  => array(
						'enabled'     => true,
						'days_before' => 21,
					),
					'media'         => array(
						'enabled'     => true,
						'days_before' => 15,
					),
					'helloasso'     => array(
						'enabled'     => true,
						'days_before' => 21,
					),
					'promo_mailing' => array(
						'enabled'     => false,
						'days_before' => 15,
					),
					'benevolat'     => array(
						'enabled'     => false,
						'days_before' => 15,
					),
					'featured_home' => array(
						'enabled'     => true,
						'days_before' => 15,
					),
					'piwigo'        => array(
						'enabled'    => true,
						'days_after' => 3,
					),
					'recap_post'    => array(
						'enabled'    => true,
						'days_after' => 7,
					),
				),
			),
			'tournoi_open'    => array(
				'slug'                       => 'tournoi_open',
				'label'                      => __( 'Tournoi Open / Rapide', 'dame' ),
				'is_promoted'                => true,
				'show_in_tournaments_hub'    => true,
				'preparation_horizon_days'   => 90,
				'default_banner_days_before' => 30,
				'menu_grace_days_after'      => 1,
				'steps'                      => array(
					'location'      => array(
						'enabled'     => true,
						'days_before' => 75,
					),
					'ffe'           => array(
						'enabled'     => true,
						'days_before' => 60,
					),
					'landing_page'  => array(
						'enabled'     => true,
						'days_before' => 60,
					),
					'media'         => array(
						'enabled'     => true,
						'days_before' => 45,
					),
					'helloasso'     => array(
						'enabled'     => true,
						'days_before' => 45,
					),
					'promo_mailing' => array(
						'enabled'     => true,
						'days_before' => 35,
					),
					'benevolat'     => array(
						'enabled'     => true,
						'days_before' => 30,
					),
					'featured_home' => array(
						'enabled'     => true,
						'days_before' => 30,
					),
					'piwigo'        => array(
						'enabled'    => true,
						'days_after' => 3,
					),
					'recap_post'    => array(
						'enabled'    => true,
						'days_after' => 7,
					),
				),
			),
			'festival'        => array(
				'slug'                       => 'festival',
				'label'                      => __( 'Festival international', 'dame' ),
				'is_promoted'                => true,
				'show_in_tournaments_hub'    => true,
				'preparation_horizon_days'   => 270,
				'default_banner_days_before' => 60,
				'menu_grace_days_after'      => 1,
				'steps'                      => array(
					'location'      => array(
						'enabled'     => true,
						'days_before' => 240,
					),
					'ffe'           => array(
						'enabled'     => true,
						'days_before' => 180,
					),
					'landing_page'  => array(
						'enabled'     => true,
						'days_before' => 180,
					),
					'media'         => array(
						'enabled'     => true,
						'days_before' => 120,
					),
					'helloasso'     => array(
						'enabled'     => true,
						'days_before' => 120,
					),
					'promo_mailing' => array(
						'enabled'     => true,
						'days_before' => 90,
					),
					'benevolat'     => array(
						'enabled'     => true,
						'days_before' => 45,
					),
					'featured_home' => array(
						'enabled'     => true,
						'days_before' => 60,
					),
					'piwigo'        => array(
						'enabled'    => true,
						'days_after' => 3,
					),
					'recap_post'    => array(
						'enabled'    => true,
						'days_after' => 7,
					),
				),
			),
		);
	}

	/**
	 * Retrieves all configured event profiles, falling back to defaults.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_profiles(): array {
		if ( function_exists( 'wp_cache_get' ) ) {
			$cached = wp_cache_get( self::CACHE_KEY, 'dame_agenda' );
			if ( is_array( $cached ) && isset( $cached['standard'] ) ) {
				return $cached;
			}
		}

		$stored = get_option( self::OPTION_NAME, null );
		if ( ! is_array( $stored ) || empty( $stored ) ) {
			$profiles = self::get_default_profiles();
		} else {
			$profiles = self::sanitize_profiles( $stored );
		}

		if ( function_exists( 'wp_cache_set' ) ) {
			wp_cache_set( self::CACHE_KEY, $profiles, 'dame_agenda', 3600 );
		}

		return $profiles;
	}

	/**
	 * Retrieves a single profile by slug, defaulting to 'standard'.
	 *
	 * @param string $slug Profile slug.
	 * @return array<string, mixed>
	 */
	public function get_profile( string $slug ): array {
		$profiles = $this->get_profiles();
		if ( '' !== $slug && isset( $profiles[ $slug ] ) ) {
			return $profiles[ $slug ];
		}

		return $profiles['standard'];
	}

	/**
	 * Sanitizes an array of raw event profiles.
	 *
	 * @param mixed $raw_profiles Raw profile data.
	 * @return array<string, array<string, mixed>>
	 */
	public static function sanitize_profiles( mixed $raw_profiles ): array {
		$defaults         = self::get_default_profiles();
		$step_definitions = self::get_step_definitions();

		if ( ! is_array( $raw_profiles ) || empty( $raw_profiles ) ) {
			return $defaults;
		}

		$sanitized = array();

		// Always preserve the 'standard' profile as the immutable non-promoted baseline.
		$standard_label = $defaults['standard']['label'];
		$standard_grace = 1;
		if ( isset( $raw_profiles['standard'] ) && is_array( $raw_profiles['standard'] ) ) {
			$raw_std_label = self::clean_label( $raw_profiles['standard']['label'] ?? '' );
			if ( '' !== $raw_std_label ) {
				$standard_label = $raw_std_label;
			}
			if ( isset( $raw_profiles['standard']['menu_grace_days_after'] ) ) {
				$standard_grace = max( 0, (int) $raw_profiles['standard']['menu_grace_days_after'] );
			}
		}

		$sanitized['standard'] = array(
			'slug'                       => 'standard',
			'label'                      => $standard_label,
			'is_promoted'                => false,
			'show_in_tournaments_hub'    => false,
			'preparation_horizon_days'   => 0,
			'default_banner_days_before' => 0,
			'menu_grace_days_after'      => $standard_grace,
			'steps'                      => array(),
		);

		foreach ( $raw_profiles as $key => $profile ) {
			if ( ! is_array( $profile ) ) {
				continue;
			}

			$raw_slug = is_string( $profile['slug'] ?? null ) ? (string) $profile['slug'] : (string) $key;
			$slug     = self::clean_slug( $raw_slug );

			if ( '' === $slug || 'standard' === $slug ) {
				continue;
			}

			$label = self::clean_label( $profile['label'] ?? '' );
			if ( '' === $label ) {
				$label = $slug;
			}

			$raw_steps = is_array( $profile['steps'] ?? null ) ? $profile['steps'] : array();
			$steps     = array();

			foreach ( $step_definitions as $step_key => $definition ) {
				$step_cfg     = is_array( $raw_steps[ $step_key ] ?? null ) ? $raw_steps[ $step_key ] : array();
				$enabled      = ! empty( $step_cfg['enabled'] );
				$offset_field = $definition['is_post_event'] ? 'days_after' : 'days_before';
				$offset_val   = max( 0, (int) ( $step_cfg[ $offset_field ] ?? 0 ) );

				$steps[ $step_key ] = array(
					'enabled'     => $enabled,
					$offset_field => $offset_val,
				);
			}

			$sanitized[ $slug ] = array(
				'slug'                       => $slug,
				'label'                      => $label,
				'is_promoted'                => ! empty( $profile['is_promoted'] ),
				'show_in_tournaments_hub'    => ! empty( $profile['show_in_tournaments_hub'] ),
				'preparation_horizon_days'   => max( 0, (int) ( $profile['preparation_horizon_days'] ?? 0 ) ),
				'default_banner_days_before' => max( 0, (int) ( $profile['default_banner_days_before'] ?? 0 ) ),
				'menu_grace_days_after'      => max( 0, (int) ( $profile['menu_grace_days_after'] ?? 1 ) ),
				'steps'                      => $steps,
			);
		}

		return $sanitized;
	}

	/**
	 * Saves event profiles with autoload disabled and invalidates the cache.
	 *
	 * @param array<string, mixed> $profiles Raw or sanitized profiles array.
	 * @return bool
	 */
	public function save_profiles( array $profiles ): bool {
		$sanitized = self::sanitize_profiles( $profiles );
		$updated   = update_option( self::OPTION_NAME, $sanitized, false );

		$this->invalidate_cache();

		return (bool) $updated;
	}

	/**
	 * Invalidates cached event profiles and related agenda data.
	 */
	public function invalidate_cache(): void {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::CACHE_KEY, 'dame_agenda' );
		}
		if ( function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( 'dame_agenda' );
		}
	}

	/**
	 * Sanitizes a profile slug without requiring full WordPress bootstrap.
	 *
	 * @param string $raw_slug Raw slug value.
	 * @return string
	 */
	private static function clean_slug( string $raw_slug ): string {
		$slug = strtolower( trim( $raw_slug ) );
		$slug = preg_replace( '/[^a-z0-9_-]/', '_', $slug );
		return is_string( $slug ) ? trim( $slug, '_' ) : '';
	}

	/**
	 * Sanitizes a profile label without requiring full WordPress bootstrap.
	 *
	 * @param mixed $raw_label Raw label value.
	 * @return string
	 */
	private static function clean_label( mixed $raw_label ): string {
		if ( ! is_scalar( $raw_label ) ) {
			return '';
		}
		$text = (string) $raw_label;
		if ( function_exists( 'sanitize_text_field' ) ) {
			$text = sanitize_text_field( $text );
		} else {
			$text = function_exists( 'wp_strip_all_tags' )
				? wp_strip_all_tags( $text )
				: (string) preg_replace( '/<[^>]*>/', '', $text );
		}
		$clean = preg_replace( '/[\r\n\t]+/', ' ', $text );
		return is_string( $clean ) ? trim( $clean ) : '';
	}
}
