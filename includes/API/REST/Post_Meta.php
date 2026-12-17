<?php
/**
 * REST API Post Meta Registration.
 *
 * @package DAME
 */

declare(strict_types=1);

namespace DAME\API\REST;

use WP_REST_Request;

/**
 * Class Post_Meta
 * Handles the registration of custom fields to be exposed in the WordPress REST API.
 */
class Post_Meta {

	/**
	 * Initialize the meta registration.
	 */
	public function init(): void {
		add_action( 'init', array( $this, 'register_all_meta' ) );
		add_action( 'rest_api_init', array( $this, 'register_custom_rest_fields' ) );
		add_action( 'rest_after_insert_adherent', array( $this, 'update_titles_after_rest' ) );
		add_action( 'rest_after_insert_dame_contact', array( $this, 'update_titles_after_rest' ) );
		add_action( 'rest_after_insert_dame_pre_inscription', array( $this, 'update_titles_after_rest' ) );
		add_filter( 'rest_dame_agenda_query', array( $this, 'filter_agenda_query' ), 10, 2 );
		add_filter( 'rest_dame_agenda_collection_params', array( $this, 'allow_meta_orderby' ) );
		add_filter( 'rest_pre_serve_request', array( $this, 'expose_cors_headers' ), 10, 4 );
		add_filter( 'rest_pre_dispatch', array( $this, 'check_protected_routes_access' ), 10, 3 );
	}

	/**
	 * Checks permissions for protected CPT collections in the REST API.
	 *
	 * Allows public access for agenda and volunteering calls. Restricts adherents, contacts,
	 * messages, pre-inscriptions collections, and volunteer poll responses to staff/admin roles.
	 *
	 * @param mixed           $result  Response to replace with, or null to continue.
	 * @param \WP_REST_Server $server  Server instance.
	 * @param WP_REST_Request $request Request object.
	 * @return mixed WP_Error if unauthorized, null otherwise.
	 */
	public function check_protected_routes_access( mixed $result, \WP_REST_Server $server, WP_REST_Request $request ): mixed {
		$route = $request->get_route();

		$protected_prefixes = array(
			'/wp/v2/adherents',
			'/wp/v2/contacts',
			'/wp/v2/messages',
			'/wp/v2/pre-inscriptions',
			'/wp/v2/benevolat-reponses',
			'/wp/v2/ical-feeds',
		);

		foreach ( $protected_prefixes as $prefix ) {
			if ( str_starts_with( $route, $prefix ) ) {
				$allowed_roles = array( 'administrator', 'editor', 'staff', 'entraineur' );
				$user          = wp_get_current_user();

				if ( ! is_user_logged_in() || empty( array_intersect( $allowed_roles, (array) $user->roles ) ) ) {
					return new \WP_Error(
						'rest_forbidden_context',
						__( 'Désolé, vous n\'êtes pas autorisé à accéder à cette ressource.', 'dame' ),
						array( 'status' => rest_authorization_required_code() )
					);
				}
				break;
			}
		}

		return $result;
	}

	/**
	 * Exposes pagination headers for REST API CORS requests.
	 *
	 * @param bool            $served  Whether the request has already been served.
	 * @param mixed           $result  Result to send to the client.
	 * @param WP_REST_Request $request Request object.
	 * @param \WP_REST_Server $server  Server instance.
	 * @return bool Unchanged served parameter.
	 */
	public function expose_cors_headers( bool $served, mixed $result, WP_REST_Request $request, $server ): bool {
		header( 'Access-Control-Expose-Headers: X-WP-Total, X-WP-TotalPages' );
		return $served;
	}

	/**
	 * Allows sorting by meta_value for the agenda collection.
	 *
	 * @param array<string, mixed> $params Collection parameters.
	 * @return array<string, mixed> Modified parameters.
	 */
	public function allow_meta_orderby( array $params ): array {
		if ( isset( $params['orderby']['enum'] ) && is_array( $params['orderby']['enum'] ) ) {
			$params['orderby']['enum'][] = 'meta_value';
		}
		return $params;
	}

	/**
	 * Filters the agenda query to support after_date and before_date parameters.
	 *
	 * @param array<string, mixed> $args    The query arguments.
	 * @param WP_REST_Request      $request The request object.
	 * @return array<string, mixed> The modified query arguments.
	 */
	public function filter_agenda_query( array $args, WP_REST_Request $request ): array {
		// 1. Gestion du tri par date de début.
		$orderby = $request->get_param( 'orderby' );
		if ( 'meta_value' === $orderby ) {
			$args['meta_key'] = '_dame_start_date';
			$args['orderby']  = 'meta_value';
		}

		// 2. Gestion des filtres de fenêtre temporelle (Optimisation Réseau).
		$after_date  = $request->get_param( 'after_date' );
		$before_date = $request->get_param( 'before_date' );

		if ( ! isset( $args['meta_query'] ) ) {
			$args['meta_query'] = array();
		}

		if ( $after_date ) {
			$args['meta_query'][] = array(
				'relation' => 'OR',
				array(
					'key'     => '_dame_start_date',
					'value'   => $after_date,
					'compare' => '>=',
					'type'    => 'DATE',
				),
				array(
					'key'     => '_dame_end_date',
					'value'   => $after_date,
					'compare' => '>=',
					'type'    => 'DATE',
				),
			);
		}

		if ( $before_date ) {
			$args['meta_query'][] = array(
				'key'     => '_dame_start_date',
				'value'   => $before_date,
				'compare' => '<=',
				'type'    => 'DATE',
			);
		}

		return $args;
	}

	/**
	 * Registers custom REST fields that are not automatically handled by register_meta.
	 */
	public function register_custom_rest_fields(): void {
		// Catégorie d'âge pour les adhérents.
		register_rest_field(
			'adherent',
			'dame_age_category',
			array(
				'get_callback' => function ( $post_arr ) {
					$birth_date = get_post_meta( $post_arr['id'], '_dame_birth_date', true );
					$gender     = get_post_meta( $post_arr['id'], '_dame_sexe', true );
					return \DAME\Core\Utils::get_adherent_age_category( $birth_date, $gender );
				},
				'schema'       => array(
					'description' => __( 'Catégorie d\'âge calculée.', 'dame' ),
					'type'        => 'string',
				),
			)
		);

		// Benevolat Data.
		register_rest_field(
			'benevolat',
			'dame_benevolat_data',
			array(
				'get_callback'    => function ( $post_arr ) {
					$data = get_post_meta( $post_arr['id'], '_dame_benevolat_data', true );
					if ( ! is_array( $data ) ) {
						return array();
					}
					foreach ( $data as &$date_group ) {
						if ( isset( $date_group['time_slots'] ) && is_array( $date_group['time_slots'] ) ) {
							foreach ( $date_group['time_slots'] as &$slot ) {
								$slot['needed'] = isset( $slot['needed'] ) ? (int) $slot['needed'] : 0;
							}
							unset( $slot );
						}
					}
					unset( $date_group );
					return $data;
				},
				'update_callback' => function ( $value, $post_obj ) {
					if ( is_array( $value ) ) {
						foreach ( $value as &$date_group ) {
							if ( isset( $date_group['time_slots'] ) && is_array( $date_group['time_slots'] ) ) {
								foreach ( $date_group['time_slots'] as &$slot ) {
									if ( isset( $slot['needed'] ) ) {
										$slot['needed'] = max( 0, (int) $slot['needed'] );
									}
								}
								unset( $slot );
							}
						}
						unset( $date_group );
					}
					return update_post_meta( $post_obj->ID, '_dame_benevolat_data', $value );
				},
				'schema'          => array(
					'description' => __( 'Structured data (dates and time slots).', 'dame' ),
					'type'        => 'array',
				),
			)
		);

		// Benevolat Choice Counts per slot.
		register_rest_field(
			'benevolat',
			'dame_benevolat_counts',
			array(
				'get_callback' => function ( $post_arr ) {
					$repository = new \DAME\Repositories\BenevolatRepository();
					return $repository->get_choice_counts( (int) $post_arr['id'] );
				},
				'schema'       => array(
					'description' => __( 'Nombre d\'inscrits par créneau (clé_choix => décompte).', 'dame' ),
					'type'        => 'object',
				),
			)
		);

		// Linked Agenda Event for Benevolat.
		register_rest_field(
			'benevolat',
			'linked_agenda',
			array(
				'get_callback' => function ( $post_arr ) {
					$agenda_id = (int) get_post_meta( $post_arr['id'], '_dame_linked_agenda_id', true );
					if ( ! $agenda_id || 'publish' !== get_post_status( $agenda_id ) ) {
						return null;
					}
					return array(
						'id'         => $agenda_id,
						'title'      => get_the_title( $agenda_id ),
						'start_date' => (string) get_post_meta( $agenda_id, '_dame_start_date', true ),
						'end_date'   => (string) get_post_meta( $agenda_id, '_dame_end_date', true ),
						'location'   => (string) get_post_meta( $agenda_id, '_dame_location_name', true ),
						'url'        => ( new \DAME\Services\Agenda\EventResolver() )->get_canonical_url( $agenda_id ),
					);
				},
				'schema'       => array(
					'description' => __( 'Événement d\'agenda associé.', 'dame' ),
					'type'        => array( 'object', 'null' ),
					'properties'  => array(
						'id'         => array( 'type' => 'integer' ),
						'title'      => array( 'type' => 'string' ),
						'start_date' => array( 'type' => 'string' ),
						'end_date'   => array( 'type' => 'string' ),
						'location'   => array( 'type' => 'string' ),
						'url'        => array( 'type' => 'string' ),
					),
				),
			)
		);

		// Benevolat Response Parent ID.
		register_rest_field(
			'benevolat_reponse',
			'benevolat_id',
			array(
				'get_callback' => function ( $post_arr ) {
					return wp_get_post_parent_id( $post_arr['id'] );
				},
				'schema'       => array(
					'description' => __( 'ID of the parent benevolat.', 'dame' ),
					'type'        => 'integer',
				),
			)
		);

		// Choix sélectionnés pour une réponse.
		register_rest_field(
			'benevolat_reponse',
			'choices',
			array(
				'get_callback' => function ( $post_arr ) {
					global $wpdb;
					$table = $wpdb->prefix . 'dame_benevolat_votes';
					// Récupère toutes les clés de choix (ex: "0_1", "1_0") pour cette réponse.
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$choices = $wpdb->get_col(
						$wpdb->prepare(
							'SELECT choice_key FROM %i WHERE recipient_id = %d',
							$table,
							$post_arr['id']
						)
					);
					return $choices ? $choices : array();
				},
				'schema'       => array(
					'description' => __( 'Les clés des plages horaires choisies.', 'dame' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
				),
			)
		);

		// Formatage HTML de la description de l'agenda.
		register_rest_field(
			'dame_agenda',
			'_dame_agenda_description_html',
			array(
				'get_callback' => function ( $post_arr ) {
					$desc = get_post_meta( $post_arr['id'], '_dame_agenda_description', true );
					// Applique les <p> et <br> comme le ferait the_content().
					return wpautop( $desc );
				},
				'schema'       => array(
					'description' => __( 'Description formatée en HTML.', 'dame' ),
					'type'        => 'string',
				),
			)
		);

		// Données structurées des catégories d'agenda (avec couleur).
		register_rest_field(
			'dame_agenda',
			'categories_data',
			array(
				'get_callback' => function ( $post_arr ) {
					$terms = get_the_terms( $post_arr['id'], 'dame_agenda_category' );
					$categories_data = array();

					if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
						foreach ( $terms as $term ) {
							$term_meta = get_option( "taxonomy_{$term->term_id}" );
							$color     = ! empty( $term_meta['color'] ) ? (string) $term_meta['color'] : '#3880ff';

							$categories_data[] = array(
								'id'    => (int) $term->term_id,
								'name'  => (string) $term->name,
								'slug'  => (string) $term->slug,
								'color' => $color,
							);
						}
					}

					return $categories_data;
				},
				'schema'       => array(
					'description' => __( 'Catégories d\'agenda associées avec leur couleur.', 'dame' ),
					'type'        => 'array',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'id'    => array( 'type' => 'integer' ),
							'name'  => array( 'type' => 'string' ),
							'slug'  => array( 'type' => 'string' ),
							'color' => array( 'type' => 'string' ),
						),
					),
				),
			)
		);

		// Linked Volunteering call (Benevolat) for Agenda.
		register_rest_field(
			'dame_agenda',
			'linked_benevolat',
			array(
				'get_callback' => function ( $post_arr ) {
					$agenda_id = (int) $post_arr['id'];
					if ( ! ( new \DAME\Services\Agenda\EventResolver() )->is_benevolat_visible( $agenda_id ) ) {
						return null;
					}
					$b_id = (int) get_post_meta( $agenda_id, '_dame_linked_benevolat_id', true );
					return array(
						'id'        => $b_id,
						'title'     => get_the_title( $b_id ),
						'slug'      => (string) get_post_field( 'post_name', $b_id ),
						'url'       => get_permalink( $b_id ),
						'is_active' => true,
					);
				},
				'schema'       => array(
					'description' => __( 'Appel à bénévoles associé.', 'dame' ),
					'type'        => array( 'object', 'null' ),
					'properties'  => array(
						'id'        => array( 'type' => 'integer' ),
						'title'     => array( 'type' => 'string' ),
						'slug'      => array( 'type' => 'string' ),
						'url'       => array( 'type' => 'string' ),
						'is_active' => array( 'type' => 'boolean' ),
					),
				),
			)
		);

		// Résumé de préparation du cycle de vie (restreint aux encadrants authentifiés).
		register_rest_field(
			'dame_agenda',
			'preparation_summary',
			array(
				'get_callback' => static function ( array $post_arr ): ?array {
					if ( ! is_user_logged_in() ) {
						return null;
					}

					$allowed_roles = array( 'administrator', 'editor', 'staff', 'entraineur' );
					$user          = wp_get_current_user();
					if ( ! current_user_can( 'edit_posts' ) && empty( array_intersect( $allowed_roles, (array) $user->roles ) ) ) {
						return null;
					}

					$summary = ( new \DAME\Services\Agenda\ChecklistEvaluator() )->evaluate_event( (int) $post_arr['id'] );
					return null !== $summary ? $summary->to_array() : null;
				},
				'schema'       => array(
					'description' => __( 'Avancement de préparation de l\'événement (usage administration).', 'dame' ),
					'type'        => array( 'object', 'null' ),
				),
			)
		);

		// Album Piwigo associé à un article bilan (depuis l'événement lié ou le bloc eg-media/viewer).
		register_rest_field(
			'post',
			'piwigo_album_id',
			array(
				'get_callback' => static function ( array $post_arr ): int {
					$post_id   = (int) $post_arr['id'];
					$agenda_id = (int) get_post_meta( $post_id, '_dame_linked_agenda_id', true );
					if ( $agenda_id > 0 ) {
						$album_id = (int) get_post_meta( $agenda_id, '_dame_piwigo_album_id', true );
						if ( $album_id > 0 ) {
							return $album_id;
						}
					}

					$content = (string) get_post_field( 'post_content', $post_id );
					if ( '' !== $content && function_exists( 'parse_blocks' ) ) {
						$blocks = parse_blocks( $content );
						return \DAME\Services\Agenda\PiwigoIntegrationService::extract_piwigo_album_id_from_blocks( $blocks );
					}

					return 0;
				},
				'schema'       => array(
					'description' => __( 'ID de l\'album Piwigo associé à cet article.', 'dame' ),
					'type'        => 'integer',
				),
			)
		);

		// Rapport d'envoi et d'ouverture pour les Messages.
		register_rest_field(
			'dame_message',
			'report',
			array(
				'get_callback' => function ( $post_arr ) {
					global $wpdb;
					$message_id = $post_arr['id'];
					$table_name = $wpdb->prefix . 'dame_message_opens';

					// 1. Récupération de tous les destinataires.
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$recipients = $wpdb->get_results(
						$wpdb->prepare(
							'SELECT recipient_id, recipient_name as name, recipient_email as email, sent_at, opened_at FROM %i WHERE message_id = %d ORDER BY recipient_name ASC',
							$table_name,
							$message_id
						),
						ARRAY_A
					);

					if ( empty( $recipients ) ) {
						return array(
							'stats'      => array(
								'total'  => 0,
								'sent'   => 0,
								'opened' => 0,
								'rate'   => 0,
							),
							'recipients' => array(),
						);
					}

					// 2. Calcul des ouvertures uniques.
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$unique_opens = (int) $wpdb->get_var(
						$wpdb->prepare(
							'SELECT COUNT(DISTINCT email_hash) FROM %i WHERE message_id = %d AND opened_at IS NOT NULL',
							$table_name,
							$message_id
						)
					);

					// 3. Calcul du nombre d'envois.
					$total = count( $recipients );
					$sent  = 0;
					foreach ( $recipients as $r ) {
						if ( ! empty( $r['sent_at'] ) ) {
							$sent++;
						}
					}

					$rate = $total > 0 ? round( ( $unique_opens / $total ) * 100, 2 ) : 0;

					return array(
						'stats'      => array(
							'total'  => $total,
							'sent'   => $sent,
							'opened' => $unique_opens,
							'rate'   => $rate,
						),
						'recipients' => $recipients,
					);
				},
				'schema'       => array(
					'description' => __( 'Statistiques et liste des destinataires du message.', 'dame' ),
					'type'        => 'object',
				),
			)
		);
	}

	/**
	 * Updates the post title after a REST API request if meta fields changed.
	 *
	 * @param \WP_Post $post The post object.
	 */
	public function update_titles_after_rest( $post ): void {
		$post_id   = $post->ID;
		$post_type = $post->post_type;
		$new_title = '';

		if ( 'adherent' === $post_type || 'dame_pre_inscription' === $post_type ) {
			$new_title = \DAME\Core\Utils::generate_adherent_title( $post_id );
		} elseif ( 'dame_contact' === $post_type ) {
			$new_title = \DAME\Core\Utils::generate_contact_title( $post_id );
		}

		if ( $new_title && get_the_title( $post_id ) !== $new_title ) {
			// Avoid infinite loop if somehow triggered again.
			remove_action( 'rest_after_insert_adherent', array( $this, 'update_titles_after_rest' ) );
			remove_action( 'rest_after_insert_dame_contact', array( $this, 'update_titles_after_rest' ) );
			remove_action( 'rest_after_insert_dame_pre_inscription', array( $this, 'update_titles_after_rest' ) );

			wp_update_post(
				array(
					'ID'         => $post_id,
					'post_title' => $new_title,
					'post_name'  => sanitize_title( $new_title ),
				)
			);
		}
	}

	/**
	 * Register all meta keys for the REST API.
	 */
	public function register_all_meta(): void {
		$this->register_adherent_meta();
		$this->register_agenda_meta();
		$this->register_contact_meta();
		$this->register_benevolat_meta();
		$this->register_ical_feed_meta();
		$this->register_pre_inscription_meta();
	}

	/**
	 * Helper to register a list of meta keys for a specific post type.
	 *
	 * @param string                $post_type The custom post type.
	 * @param array<string, string> $fields Array of field_name => type.
	 */
	private function register_fields( string $post_type, array $fields ): void {
		foreach ( $fields as $field_name => $type ) {
			register_meta(
				'post',
				$field_name,
				array(
					'object_subtype' => $post_type,
					'show_in_rest'   => true,
					'single'         => true,
					'type'           => $type,
					'auth_callback'  => array( $this, 'auth_callback' ),
				)
			);
		}
	}

	/**
	 * Authentication callback for meta fields.
	 *
	 * @return bool
	 */
	public function auth_callback(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Register meta for Adherent CPT.
	 */
	private function register_adherent_meta(): void {
		$fields = array(
			'_dame_birth_name'                      => 'string',
			'_dame_last_name'                       => 'string',
			'_dame_first_name'                      => 'string',
			'_dame_sexe'                            => 'string',
			'_dame_birth_date'                      => 'string',
			'_dame_birth_city'                      => 'string',
			'_dame_phone_number'                    => 'string',
			'_dame_email'                           => 'string',
			'_dame_email_refuses_comms'             => 'integer',
			'_dame_profession'                      => 'string',
			'_dame_address_1'                       => 'string',
			'_dame_address_2'                       => 'string',
			'_dame_postal_code'                     => 'string',
			'_dame_city'                            => 'string',
			'_dame_country'                         => 'string',
			'_dame_region'                          => 'string',
			'_dame_department'                      => 'string',
			'_dame_latitude'                        => 'string',
			'_dame_longitude'                       => 'string',
			'_dame_distance'                        => 'string',
			'_dame_travel_time'                     => 'string',
			'_dame_license_type'                    => 'string',
			'_dame_license_number'                  => 'string',
			'_dame_linked_wp_user'                  => 'integer',
			'_dame_arbitre_level'                   => 'string',
			'_dame_health_document'                 => 'string',
			'_dame_adherent_honorabilite'           => 'string',
			'_dame_autre_telephone'                 => 'string',
			'_dame_taille_vetements'                => 'string',
			'_dame_allergies'                       => 'string',
			'_dame_diet'                            => 'string',
			'_dame_transport'                       => 'string',
			'_dame_legal_rep_1_first_name'          => 'string',
			'_dame_legal_rep_1_last_name'           => 'string',
			'_dame_legal_rep_1_email'               => 'string',
			'_dame_legal_rep_1_email_refuses_comms' => 'integer',
			'_dame_legal_rep_1_phone'               => 'string',
			'_dame_legal_rep_1_profession'          => 'string',
			'_dame_legal_rep_1_address_1'           => 'string',
			'_dame_legal_rep_1_address_2'           => 'string',
			'_dame_legal_rep_1_postal_code'         => 'string',
			'_dame_legal_rep_1_city'                => 'string',
			'_dame_legal_rep_1_date_naissance'      => 'string',
			'_dame_legal_rep_1_commune_naissance'   => 'string',
			'_dame_legal_rep_1_honorabilite'        => 'string',
			'_dame_legal_rep_2_first_name'          => 'string',
			'_dame_legal_rep_2_last_name'           => 'string',
			'_dame_legal_rep_2_email'               => 'string',
			'_dame_legal_rep_2_email_refuses_comms' => 'integer',
			'_dame_legal_rep_2_phone'               => 'string',
			'_dame_legal_rep_2_profession'          => 'string',
			'_dame_legal_rep_2_address_1'           => 'string',
			'_dame_legal_rep_2_address_2'           => 'string',
			'_dame_legal_rep_2_postal_code'         => 'string',
			'_dame_legal_rep_2_city'                => 'string',
			'_dame_legal_rep_2_date_naissance'      => 'string',
			'_dame_legal_rep_2_commune_naissance'   => 'string',
			'_dame_legal_rep_2_honorabilite'        => 'string',
			'_dame_school_name'                     => 'string',
			'_dame_school_academy'                  => 'string',
			'_dame_fide_id'                         => 'string',
			'_dame_elo_standard'                    => 'string',
			'_dame_elo_rapide'                      => 'string',
			'_dame_elo_blitz'                       => 'string',
		);

		$this->register_fields( 'adherent', $fields );
	}

	/**
	 * Register meta for Agenda CPT.
	 */
	private function register_agenda_meta(): void {
		$fields = array(
			'_dame_start_date'            => 'string',
			'_dame_start_time'            => 'string',
			'_dame_end_date'              => 'string',
			'_dame_end_time'              => 'string',
			'_dame_all_day'               => 'integer',
			'_dame_competition_type'      => 'string',
			'_dame_competition_level'     => 'string',
			'_dame_location_name'         => 'string',
			'_dame_address_1'             => 'string',
			'_dame_address_2'             => 'string',
			'_dame_postal_code'           => 'string',
			'_dame_city'                  => 'string',
			'_dame_latitude'              => 'string',
			'_dame_longitude'             => 'string',
			'_dame_distance'              => 'string',
			'_dame_travel_time'           => 'string',
			'_dame_agenda_description'    => 'string',
			'_dame_linked_benevolat_id'   => 'integer',
			'_dame_linked_ha_campaign_id' => 'integer',
		);

		$this->register_fields( 'dame_agenda', $fields );

		// Participants is an array, needs special handling or 'string' with serialization (not ideal).
		// Better to use 'array' type if supported or custom register_rest_field.
		// WordPress register_meta supports 'array' type since 5.3.
		register_meta(
			'post',
			'_dame_event_participants',
			array(
				'object_subtype' => 'dame_agenda',
				'show_in_rest'   => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
				),
				'single'         => true,
				'type'           => 'array',
				'auth_callback'  => array( $this, 'auth_callback' ),
			)
		);

		$lifecycle_scalars = array(
			'_dame_event_profile'           => array(
				'type'    => 'string',
				'default' => 'standard',
			),
			'_dame_linked_landing_page_id'  => array(
				'type'    => 'integer',
				'default' => 0,
			),
			'_dame_event_ready_for_listing' => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'_dame_event_banner_id'         => array(
				'type'    => 'integer',
				'default' => 0,
			),
			'_dame_event_poster_id'         => array(
				'type'    => 'integer',
				'default' => 0,
			),
			'_dame_featured_enabled'        => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'_dame_featured_start_date'     => array(
				'type'    => 'string',
				'default' => '',
			),
			'_dame_featured_end_date'       => array(
				'type'    => 'string',
				'default' => '',
			),
			'_dame_ffe_registered'          => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'_dame_ffe_url'                 => array(
				'type'    => 'string',
				'default' => '',
			),
			'_dame_piwigo_album_id'         => array(
				'type'    => 'integer',
				'default' => 0,
			),
			'_dame_piwigo_source'           => array(
				'type'    => 'string',
				'default' => 'piwigo',
			),
			'_dame_piwigo_layout'           => array(
				'type'    => 'string',
				'default' => 'justified',
			),
			'_dame_linked_recap_post_id'    => array(
				'type'    => 'integer',
				'default' => 0,
			),
		);

		foreach ( $lifecycle_scalars as $meta_key => $meta_cfg ) {
			register_post_meta(
				'dame_agenda',
				$meta_key,
				array(
					'single'        => true,
					'type'          => $meta_cfg['type'],
					'default'       => $meta_cfg['default'],
					'show_in_rest'  => true,
					'auth_callback' => array( $this, 'auth_callback' ),
				)
			);
		}

		register_post_meta(
			'dame_agenda',
			'_dame_promo_message_ids',
			array(
				'single'        => true,
				'type'          => 'array',
				'default'       => array(),
				'show_in_rest'  => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'message_id' => array( 'type' => 'integer' ),
								'created_at' => array( 'type' => 'string' ),
								'sent_at'    => array( 'type' => array( 'string', 'null' ) ),
							),
						),
					),
				),
				'auth_callback' => array( $this, 'auth_callback' ),
			)
		);

		register_post_meta(
			'dame_agenda',
			'_dame_checklist_skipped_steps',
			array(
				'single'        => true,
				'type'          => 'array',
				'default'       => array(),
				'show_in_rest'  => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
				'auth_callback' => array( $this, 'auth_callback' ),
			)
		);
	}

	/**
	 * Register meta for Contact CPT.
	 */
	private function register_contact_meta(): void {
		$fields = array(
			'_dame_contact_organization' => 'string',
			'_dame_contact_last_name'    => 'string',
			'_dame_contact_first_name'   => 'string',
			'_dame_contact_sexe'         => 'string',
			'_dame_contact_role'         => 'string',
			'_dame_contact_email'        => 'string',
			'_dame_contact_no_emails'    => 'string',
			'_dame_contact_phone'        => 'string',
			'_dame_contact_address_1'    => 'string',
			'_dame_contact_address_2'    => 'string',
			'_dame_contact_postcode'     => 'string',
			'_dame_contact_city'         => 'string',
			'_dame_contact_department'   => 'string',
			'_dame_contact_region'       => 'string',
		);

		$this->register_fields( 'dame_contact', $fields );
	}

	/**
	 * Register meta for Benevolat CPT.
	 */
	private function register_benevolat_meta(): void {
		// Benevolat data is a complex array.
		register_meta(
			'post',
			'_dame_benevolat_data',
			array(
				'object_subtype' => 'benevolat',
				'show_in_rest'   => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'date'       => array( 'type' => 'string' ),
								'time_slots' => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'start'  => array( 'type' => 'string' ),
											'end'    => array( 'type' => 'string' ),
											'needed' => array(
												'type'    => 'integer',
												'description' => __( 'Nombre de bénévoles souhaités.', 'dame' ),
												'minimum' => 0,
											),
										),
									),
								),
							),
						),
					),
				),
				'single'         => true,
				'type'           => 'array',
				'auth_callback'  => array( $this, 'auth_callback' ),
			)
		);

		register_meta(
			'post',
			'_dame_linked_agenda_id',
			array(
				'object_subtype' => 'benevolat',
				'show_in_rest'   => true,
				'single'         => true,
				'type'           => 'integer',
				'auth_callback'  => array( $this, 'auth_callback' ),
			)
		);

		register_meta(
			'post',
			'_dame_benevolat_responses',
			array(
				'object_subtype' => 'benevolat_reponse',
				'show_in_rest'   => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
				),
				'single'         => true,
				'type'           => 'array',
				'auth_callback'  => array( $this, 'auth_callback' ),
			)
		);
	}

	/**
	 * Register meta for iCal Feed CPT.
	 */
	private function register_ical_feed_meta(): void {
		register_meta(
			'post',
			'_dame_ical_feed_categories',
			array(
				'object_subtype' => 'dame_ical_feed',
				'show_in_rest'   => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
				),
				'single'         => true,
				'type'           => 'array',
				'auth_callback'  => array( $this, 'auth_callback' ),
			)
		);
	}

	/**
	 * Register meta for Pre-Inscription CPT.
	 */
	private function register_pre_inscription_meta(): void {
		$fields = array(
			'_dame_first_name'                    => 'string',
			'_dame_last_name'                     => 'string',
			'_dame_birth_name'                    => 'string',
			'_dame_birth_date'                    => 'string',
			'_dame_license_type'                  => 'string',
			'_dame_birth_city'                    => 'string',
			'_dame_sexe'                          => 'string',
			'_dame_profession'                    => 'string',
			'_dame_email'                         => 'string',
			'_dame_phone_number'                  => 'string',
			'_dame_address_1'                     => 'string',
			'_dame_address_2'                     => 'string',
			'_dame_postal_code'                   => 'string',
			'_dame_city'                          => 'string',
			'_dame_taille_vetements'              => 'string',
			'_dame_health_document'               => 'string',
			'_dame_legal_rep_1_honorabilite'      => 'string',
			'_dame_legal_rep_2_honorabilite'      => 'string',
			'_dame_legal_rep_1_first_name'        => 'string',
			'_dame_legal_rep_1_last_name'         => 'string',
			'_dame_legal_rep_1_email'             => 'string',
			'_dame_legal_rep_1_phone'             => 'string',
			'_dame_legal_rep_1_address_1'         => 'string',
			'_dame_legal_rep_1_address_2'         => 'string',
			'_dame_legal_rep_1_postal_code'       => 'string',
			'_dame_legal_rep_1_city'              => 'string',
			'_dame_legal_rep_1_profession'        => 'string',
			'_dame_legal_rep_1_date_naissance'    => 'string',
			'_dame_legal_rep_1_commune_naissance' => 'string',
			'_dame_legal_rep_2_first_name'        => 'string',
			'_dame_legal_rep_2_last_name'         => 'string',
			'_dame_legal_rep_2_email'             => 'string',
			'_dame_legal_rep_2_phone'             => 'string',
			'_dame_legal_rep_2_address_1'         => 'string',
			'_dame_legal_rep_2_address_2'         => 'string',
			'_dame_legal_rep_2_postal_code'       => 'string',
			'_dame_legal_rep_2_city'              => 'string',
			'_dame_legal_rep_2_profession'        => 'string',
			'_dame_legal_rep_2_date_naissance'    => 'string',
			'_dame_legal_rep_2_commune_naissance' => 'string',
			'_dame_adherent_id'                   => 'integer',
			'_dame_submitted_by_email'            => 'string',
			'_dame_submitted_by_user_id'          => 'integer',
		);

		$this->register_fields( 'dame_pre_inscription', $fields );
	}
}
