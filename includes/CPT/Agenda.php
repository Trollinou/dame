<?php
/**
 * Agenda CPT Class.
 *
 * @package DAME\CPT
 */

declare(strict_types=1);

namespace DAME\CPT;

use DateTime;
use DAME\Services\Agenda\EventResolver;
use DAME\Services\Agenda\PiwigoIntegrationService;
use WP_Post;
use WP_Query;

/**
 * Class Agenda
 * Handles the registration and display logic for the 'dame_agenda' Custom Post Type.
 */
class Agenda {

	/**
	 * Initialize the CPT.
	 */
	public function init(): void {
		add_action( 'init', array( $this, 'register' ), 0 );
		add_action( 'save_post_dame_agenda', array( \DAME\Repositories\AgendaRepository::class, 'invalidate_agenda_cache' ) );
		add_action( 'save_post_page', array( $this, 'invalidate_linked_page_cache' ) );
		add_action( 'deleted_post', array( \DAME\Repositories\AgendaRepository::class, 'invalidate_agenda_cache' ) );
		add_action( 'deleted_post', array( $this, 'invalidate_linked_page_cache' ) );
		add_action( 'transition_post_status', array( $this, 'handle_linked_page_publish' ), 10, 3 );
		add_filter( 'the_content', array( $this, 'display_event_details' ) );
		add_filter( 'use_block_editor_for_post_type', array( $this, 'disable_block_editor' ), 10, 2 );
		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'save_last_list_url' ) );
		}
	}

	/**
	 * Invalidates the landing page lookup cache when a page or agenda post is saved or deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public function invalidate_linked_page_cache( int $post_id ): void {
		if ( $post_id <= 0 ) {
			return;
		}
		wp_cache_delete( 'event_by_landing_page_' . $post_id, 'dame_agenda' );
	}

	/**
	 * Automatically marks linked agenda events as ready for listing when a landing page is published.
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Old post status.
	 * @param WP_Post $post       Post object.
	 */
	public function handle_linked_page_publish( string $new_status, string $old_status, WP_Post $post ): void {
		unset( $old_status );

		if ( 'page' !== $post->post_type || 'publish' !== $new_status ) {
			return;
		}

		$this->invalidate_linked_page_cache( (int) $post->ID );

		$query = new WP_Query(
			array(
				'post_type'      => 'dame_agenda',
				'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Triggered only on page publication.
				'meta_key'       => '_dame_linked_landing_page_id',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'meta_value'     => (int) $post->ID,
			)
		);

		if ( is_array( $query->posts ) ) {
			foreach ( $query->posts as $agenda_id ) {
				if ( is_numeric( $agenda_id ) ) {
					update_post_meta( (int) $agenda_id, '_dame_event_ready_for_listing', true );
					\DAME\Repositories\AgendaRepository::invalidate_agenda_cache( (int) $agenda_id );
				}
			}
		}
	}

	/**
	 * Disables the block editor for this CPT.
	 *
	 * @param bool   $use_block_editor Whether to use the block editor.
	 * @param string $post_type        The post type.
	 * @return bool
	 */
	public function disable_block_editor( bool $use_block_editor, string $post_type ): bool {
		if ( 'dame_agenda' === $post_type ) {
			return false;
		}
		return $use_block_editor;
	}

	/**
	 * Register the Agenda CPT.
	 */
	public function register(): void {
		$labels = array(
			'name'                  => _x( 'Agenda', 'Post Type General Name', 'dame' ),
			'singular_name'         => _x( 'Événement', 'Post Type Singular Name', 'dame' ),
			'menu_name'             => __( 'Agenda', 'dame' ),
			'name_admin_bar'        => __( 'Événement', 'dame' ),
			'archives'              => __( 'Archives des événements', 'dame' ),
			'attributes'            => __( 'Attributs de l\'événement', 'dame' ),
			'parent_item_colon'     => __( 'Événement parent :', 'dame' ),
			'all_items'             => __( 'Tous les événements', 'dame' ),
			'add_new_item'          => __( 'Ajouter un nouvel événement', 'dame' ),
			'add_new'               => __( 'Ajouter', 'dame' ),
			'new_item'              => __( 'Nouvel événement', 'dame' ),
			'edit_item'             => __( 'Modifier l\'événement', 'dame' ),
			'update_item'           => __( 'Mettre à jour l\'événement', 'dame' ),
			'view_item'             => __( 'Voir l\'événement', 'dame' ),
			'view_items'            => __( 'Voir les événements', 'dame' ),
			'search_items'          => __( 'Rechercher un événement', 'dame' ),
			'not_found'             => __( 'Non trouvé', 'dame' ),
			'not_found_in_trash'    => __( 'Non trouvé dans la corbeille', 'dame' ),
			'featured_image'        => __( 'Image mise en avant', 'dame' ),
			'set_featured_image'    => __( 'Définir l\'image mise en avant', 'dame' ),
			'remove_featured_image' => __( 'Supprimer l\'image mise en avant', 'dame' ),
			'use_featured_image'    => __( 'Utiliser comme image mise en avant', 'dame' ),
			'insert_into_item'      => __( 'Insérer dans l\'événement', 'dame' ),
			'uploaded_to_this_item' => __( 'Téléversé sur cet événement', 'dame' ),
			'items_list'            => __( 'Liste des événements', 'dame' ),
			'items_list_navigation' => __( 'Navigation de la liste des événements', 'dame' ),
			'filter_items_list'     => __( 'Filtrer la liste des événements', 'dame' ),
		);

		$args = array(
			'label'               => __( 'Événement', 'dame' ),
			'description'         => __( 'Les événements de l\'agenda', 'dame' ),
			'labels'              => $labels,
			'supports'            => array( 'title', 'custom-fields' ),
			'hierarchical'        => false,
			'public'              => true,
			'show_ui'             => true,
			'show_in_menu'        => 'dame-admin',
			'menu_position'       => 25,
			'menu_icon'           => 'dashicons-calendar-alt',
			'show_in_admin_bar'   => true,
			'show_in_nav_menus'   => true,
			'can_export'          => true,
			'has_archive'         => false,
			'exclude_from_search' => false,
			'publicly_queryable'  => true,
			'capability_type'     => 'post',
			'show_in_rest'        => true,
			'rest_base'           => 'agenda',
		);

		register_post_type( 'dame_agenda', $args );

		register_post_meta(
			'dame_agenda',
			'_dame_linked_benevolat_id',
			array(
				'show_in_rest'  => true,
				'single'        => true,
				'type'          => 'integer',
				'auth_callback' => static fn() => current_user_can( 'edit_posts' ),
			)
		);
	}

	/**
	 * Displays event details on the single event page.
	 *
	 * @param string $content The post content.
	 * @return string The modified post content with event details.
	 */
	public function display_event_details( $content ): string {
		// Check if we are on a single 'dame_agenda' post page.
		if ( is_singular( 'dame_agenda' ) && in_the_loop() && is_main_query() ) {
			$post_id = get_the_ID();
			if ( ! $post_id ) {
				return (string) $content;
			}

			// Get event meta data.
			$start_date_str = get_post_meta( $post_id, '_dame_start_date', true );
			$end_date_str   = get_post_meta( $post_id, '_dame_end_date', true );
			$start_time     = get_post_meta( $post_id, '_dame_start_time', true );
			$end_time       = get_post_meta( $post_id, '_dame_end_time', true );
			$all_day        = get_post_meta( $post_id, '_dame_all_day', true );
			$location       = get_post_meta( $post_id, '_dame_location_name', true );
			$description    = get_post_meta( $post_id, '_dame_agenda_description', true );

			$details_html = '<div class="dame-event-details-wrapper">';

			// Date and Time.
			if ( ! empty( $start_date_str ) ) {
				$start_date = new DateTime( $start_date_str );
				$end_date   = new DateTime( $end_date_str );

				$date_display = '';
				// Check if it's a single day event.
				if ( $start_date_str === $end_date_str ) {
					$date_display = date_i18n( get_option( 'date_format' ), $start_date->getTimestamp() );
				} else {
					$date_display = sprintf(
						/* translators: 1: Date de début, 2: Date de fin */
						__( 'Du %1$s au %2$s', 'dame' ),
						date_i18n( get_option( 'date_format' ), $start_date->getTimestamp() ),
						date_i18n( get_option( 'date_format' ), $end_date->getTimestamp() )
					);
				}

				$ics_download_url = add_query_arg(
					array(
						'dame_ics_download' => '1',
						'event_id'          => $post_id,
					),
					home_url()
				);
				$button_html      = '<a href="' . esc_url( $ics_download_url ) . '" class="button dame-add-to-calendar-button">📅 ' . __( 'Ajouter à mon agenda', 'dame' ) . '</a>';

				$details_html .= '<div class="dame-event-detail-item dame-event-date">';
				$details_html .= '<h4>' . __( 'Date', 'dame' ) . '</h4>';
				$details_html .= '<p>' . esc_html( $date_display ) . ' ' . $button_html . '</p>';
				$details_html .= '</div>';

				// Time display.
				if ( ! $all_day && ! empty( $start_time ) ) {
					$details_html .= '<div class="dame-event-detail-item dame-event-time">';
					$details_html .= '<h4>' . __( 'Heure', 'dame' ) . '</h4>';
					$details_html .= '<p>' . esc_html( $start_time . ( ! empty( $end_time ) ? ' - ' . $end_time : '' ) ) . '</p>';
					$details_html .= '</div>';
				}
			}

			// Competition info.
			$competition_type = get_post_meta( $post_id, '_dame_competition_type', true );
			if ( $competition_type && 'non' !== $competition_type ) {
				$competition_level = get_post_meta( $post_id, '_dame_competition_level', true );
				$type_label        = ( 'individuelle' === $competition_type ) ? __( 'Individuelle', 'dame' ) : __( 'Par équipe', 'dame' );
				$level_label       = '';
				if ( 'departementale' === $competition_level ) {
					$level_label = __( 'Départementale', 'dame' );
				} elseif ( 'regionale' === $competition_level ) {
					$level_label = __( 'Régionale', 'dame' );
				} elseif ( 'nationale' === $competition_level ) {
					$level_label = __( 'Nationale', 'dame' );
				}

				$details_html .= '<div class="dame-event-detail-item dame-event-competition">';
				$details_html .= '<h4>' . __( 'Compétition', 'dame' ) . '</h4>';
				$details_html .= '<p>' . esc_html( $type_label . ' - ' . $level_label ) . '</p>';
				$details_html .= '</div>';
			}

			// Description.
			if ( ! empty( $description ) ) {
				$details_html .= '<div class="dame-event-detail-item dame-event-description">';
				$details_html .= '<h4>' . __( 'Description', 'dame' ) . '</h4>';
				$details_html .= '<div>' . wpautop( wp_kses_post( $description ) ) . '</div>';
				$details_html .= '</div>';
			}

			// Location.
			$address_1 = get_post_meta( $post_id, '_dame_address_1', true );
			if ( ! empty( $location ) || ! empty( $address_1 ) ) {
				$address_2   = get_post_meta( $post_id, '_dame_address_2', true );
				$postal_code = get_post_meta( $post_id, '_dame_postal_code', true );
				$city        = get_post_meta( $post_id, '_dame_city', true );
				$latitude    = get_post_meta( $post_id, '_dame_latitude', true );
				$longitude   = get_post_meta( $post_id, '_dame_longitude', true );
				$distance    = get_post_meta( $post_id, '_dame_distance', true );
				$travel_time = get_post_meta( $post_id, '_dame_travel_time', true );

				$details_html  .= '<div class="dame-event-detail-item dame-event-location">';
				$details_html  .= '<h4>' . __( 'Lieu', 'dame' ) . '</h4>';
				$location_title = ! empty( $location ) ? $location : $address_1;
				$details_html  .= '<p><strong>' . esc_html( $location_title ) . '</strong></p>';

				$full_address = '';
				if ( ! empty( $address_1 ) ) {
					$full_address .= $address_1 . '<br>';
				}
				if ( ! empty( $address_2 ) ) {
					$full_address .= $address_2 . '<br>';
				}
				if ( ! empty( $postal_code ) && ! empty( $city ) ) {
					$full_address .= $postal_code . ' ' . $city;
				} elseif ( ! empty( $postal_code ) ) {
					$full_address .= $postal_code;
				} elseif ( ! empty( $city ) ) {
					$full_address .= $city;
				}

				if ( ! empty( $full_address ) ) {
					$details_html .= '<p>' . wp_kses_post( $full_address ) . '</p>';
				}

				if ( ! empty( $latitude ) && ! empty( $longitude ) ) {
					$details_html .= '<p class="dame-gps-coords">(' . esc_html( $latitude ) . ', ' . esc_html( $longitude ) . ')</p>';
				}

				if ( ! empty( $distance ) && ! empty( $travel_time ) ) {
					$details_html .= '<p class="dame-travel-info">' . sprintf(
						/* translators: 1: Distance, 2: Temps de trajet */
						__( 'Distance: %1$s - Temps de trajet: %2$s', 'dame' ),
						esc_html( $distance ),
						esc_html( $travel_time )
					) . '</p>';
				}

				$details_html .= '</div>';

				if ( ! empty( $latitude ) && ! empty( $longitude ) ) {
					$details_html .= '<div class="map-container">';
					// Embed map.
					$details_html .= '<iframe src="https://maps.google.com/maps?q=' . esc_attr( $latitude ) . ',' . esc_attr( $longitude ) . '&hl=es;z=14&amp;output=embed" width="100%" height="300" allowfullscreen="" loading="lazy"></iframe>';

					// Navigation buttons.
					$details_html .= '<div class="nav-buttons">';
					$details_html .= '<a href="https://www.google.com/maps/dir/?api=1&destination=' . esc_attr( $latitude ) . ',' . esc_attr( $longitude ) . '" target="_blank" class="button nav-button">📱 ' . __( 'Calculer l\'itinéraire', 'dame' ) . '</a>';
					$details_html .= '<button id="dame-open-gps" data-lat="' . esc_attr( $latitude ) . '" data-lng="' . esc_attr( $longitude ) . '" class="button nav-button">🧭 ' . __( 'Ouvrir dans le GPS', 'dame' ) . '</button>';
					$details_html .= '</div>';
					$details_html .= '</div>';
				}
			}

			$resolver = new EventResolver();

			// HelloAsso ticketing button (auto-injected if linked and not already embedded in description).
			$linked_campaign_id = (int) get_post_meta( $post_id, '_dame_linked_ha_campaign_id', true );
			if ( $linked_campaign_id > 0 && ! has_shortcode( (string) $description, 'helloasso' ) ) {
				$registration_html = $resolver->render_helloasso_registration( $post_id, 'button' );
				if ( '' !== $registration_html ) {
					$details_html .= '<div class="dame-event-detail-item dame-event-registration">';
					$details_html .= '<h4>🎟 ' . esc_html__( 'Inscriptions', 'dame' ) . '</h4>';
					$details_html .= $registration_html;
					$details_html .= '</div>';
				}
			}

			// Volunteering call (Appel à bénévoles — hidden automatically after J+1).
			if ( $resolver->is_benevolat_visible( $post_id ) ) {
				$linked_benevolat_id = (int) get_post_meta( $post_id, '_dame_linked_benevolat_id', true );
				$benevolat_url       = (string) get_permalink( $linked_benevolat_id );
				$benevolat_title     = get_the_title( $linked_benevolat_id );

				$details_html .= '<div class="dame-event-detail-item dame-event-benevolat">';
				$details_html .= '<h4>🤝 ' . esc_html__( 'Appel à bénévoles', 'dame' ) . '</h4>';
				$details_html .= '<p class="dame-event-benevolat-text">' . sprintf(
					/* translators: %s: Titre de l'appel à bénévoles */
					esc_html__( 'Un appel à bénévoles est en cours pour cet événement : %s. Votre aide est essentielle pour la réussite de cette rencontre !', 'dame' ),
					'<strong>' . esc_html( $benevolat_title ) . '</strong>'
				) . '</p>';
				$details_html .= '<div class="dame-event-benevolat-cta">';
				$details_html .= '<a href="' . esc_url( $benevolat_url ) . '" class="button button-primary dame-button-benevolat">';
				$details_html .= '🤝 ' . esc_html__( 'Participer comme bénévole', 'dame' ) . ' &rarr;';
				$details_html .= '</a>';
				$details_html .= '</div>';
				$details_html .= '</div>';
			}

			// Piwigo Photo Gallery (eg-media programmatic viewer).
			$piwigo_album_id = (int) get_post_meta( $post_id, '_dame_piwigo_album_id', true );
			if ( $piwigo_album_id > 0 && PiwigoIntegrationService::is_available() ) {
				$piwigo_source = (string) get_post_meta( $post_id, '_dame_piwigo_source', true );
				$piwigo_layout = (string) get_post_meta( $post_id, '_dame_piwigo_layout', true );
				$viewer_html   = ( new PiwigoIntegrationService() )->render_viewer(
					$piwigo_album_id,
					'' !== $piwigo_source ? $piwigo_source : 'piwigo',
					'' !== $piwigo_layout ? $piwigo_layout : 'justified'
				);
				if ( '' !== $viewer_html ) {
					$details_html .= '<div class="dame-event-detail-item dame-event-photos">';
					$details_html .= '<h4>📷 ' . esc_html__( 'Photos de l\'événement', 'dame' ) . '</h4>';
					$details_html .= $viewer_html;
					$details_html .= '</div>';
				}
			}

			$details_html .= '</div>';

			// Prepend the details to the original content.
			$content = $details_html . $content;
		}
		return $content;
	}

	/**
	 * Saves the last agenda list URL with its query parameters.
	 */
	public function save_last_list_url(): void {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list view page navigation tracking.
		$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		if ( 'edit.php' === $pagenow && 'dame_agenda' === $post_type ) {
			$user_id = get_current_user_id();
			if ( $user_id ) {
				$url = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
				if ( $url ) {
					$parsed     = wp_parse_url( $url );
					$path_query = ( $parsed['path'] ?? '' ) . ( isset( $parsed['query'] ) ? '?' . $parsed['query'] : '' );
					update_user_meta( $user_id, 'dame_last_agenda_list_url', $path_query );
				}
			}
		}
	}
}
