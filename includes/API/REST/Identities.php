<?php
/**
 * REST API My Identities Endpoint.
 *
 * @package DAME
 */

declare(strict_types=1);

namespace DAME\API\REST;

use DAME\Services\Season_Service;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;
use WP_Query;

/**
 * Class Identities
 * Handles retrieving identities linked to the current user.
 */
class Identities {

	/**
	 * Namespace for the API.
	 *
	 * @var non-falsy-string
	 */
	protected string $namespace = 'dame/v1';

	/**
	 * Base path for the resource.
	 *
	 * @var string
	 */
	protected string $rest_base = 'my-identities';

	/**
	 * Initialize the class and register hooks.
	 */
	public function init(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the REST API routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_my_identities' ),
					'permission_callback' => array( $this, 'get_permissions_check' ),
				),
			)
		);
	}

	/**
	 * Permission callback for the endpoint.
	 *
	 * @return bool|WP_Error
	 */
	public function get_permissions_check(): bool|WP_Error {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Vous devez être connecté.', 'dame' ),
				array( 'status' => 401 )
			);
		}

		return true;
	}

	/**
	 * Retrieves identities linked to the current user's email based on business rules.
	 *
	 * @param WP_REST_Request $request The request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_my_identities( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$current_user = wp_get_current_user();
		$email        = $current_user->user_email;

		if ( empty( $email ) ) {
			return new WP_Error( 'no_email', __( 'Utilisateur sans email', 'dame' ), array( 'status' => 400 ) );
		}

		// 1. REQUÊTES DE BASE (Uniquement les membres actifs).
		$args_base = array(
			'post_type'      => 'adherent',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
		);

		// Requête A (Directe : l'utilisateur est le joueur).
		$query_a = new WP_Query(
			array_merge(
				$args_base,
				array(
					'meta_query' => array(
						array(
							'key'     => '_dame_email',
							'value'   => $email,
							'compare' => '=',
						),
					),
				)
			)
		);

		// Requête B (Responsable Légal : l'utilisateur est le parent).
		$query_b = new WP_Query(
			array_merge(
				$args_base,
				array(
					'meta_query' => array(
						'relation' => 'OR',
						array(
							'key'     => '_dame_legal_rep_1_email',
							'value'   => $email,
							'compare' => '=',
						),
						array(
							'key'     => '_dame_legal_rep_2_email',
							'value'   => $email,
							'compare' => '=',
						),
					),
				)
			)
		);

		$adherents_a = array_values( array_filter( $query_a->posts ?? array(), static fn( $p ) => $p instanceof \WP_Post ) );
		$adherents_b = array_values( array_filter( $query_b->posts ?? array(), static fn( $p ) => $p instanceof \WP_Post ) );

		$accessible_adh_ids = array_values(
			array_filter(
				array_map(
					static fn( \WP_Post $p ) => (int) $p->ID,
					array_merge( $adherents_a, $adherents_b )
				)
			)
		);

		$pending_pre_or = array(
			array(
				'key'     => '_dame_email',
				'value'   => $email,
				'compare' => '=',
			),
			array(
				'key'     => '_dame_legal_rep_1_email',
				'value'   => $email,
				'compare' => '=',
			),
			array(
				'key'     => '_dame_legal_rep_2_email',
				'value'   => $email,
				'compare' => '=',
			),
			array(
				'key'     => '_dame_submitted_by_email',
				'value'   => $email,
				'compare' => '=',
			),
		);

		if ( ! empty( $accessible_adh_ids ) ) {
			$pending_pre_or[] = array(
				'key'     => '_dame_adherent_id',
				'value'   => $accessible_adh_ids,
				'compare' => 'IN',
			);
		}

		// Query pending pre-inscriptions for this user's email or accessible adherents in a single request.
		$pending_pre_query       = new WP_Query(
			array(
				'post_type'      => 'dame_pre_inscription',
				'post_status'    => array( 'pending', 'publish', 'draft' ),
				'posts_per_page' => -1,
				'meta_query'     => array_merge(
					array( 'relation' => 'OR' ),
					$pending_pre_or
				),
			)
		);
		$pending_preinscriptions = array_values( array_filter( $pending_pre_query->posts ?? array(), static fn( $p ) => $p instanceof \WP_Post ) );
		$matched_pre_ids         = array();

		// Bulk prime post, taxonomy term, and meta caches to eliminate N+1 queries.
		$all_prime_ids = array_values(
			array_unique(
				array_merge(
					$accessible_adh_ids,
					array_map( static fn( \WP_Post $p ) => (int) $p->ID, $pending_preinscriptions )
				)
			)
		);
		if ( ! empty( $all_prime_ids ) ) {
			_prime_post_caches( $all_prime_ids, true, true );
		}

		$identities = array();
		$seen_ids   = array(); // Pour éviter les doublons techniques.

		$valid_season_ids = Season_Service::get_valid_membership_season_ids();
		if ( empty( $valid_season_ids ) ) {
			$fallback_season = Season_Service::get_current_season_id();
			if ( $fallback_season > 0 ) {
				$valid_season_ids = array( $fallback_season );
			}
		}
		$valid_season_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', $valid_season_ids ),
					static fn( int $id ): bool => $id > 0
				)
			)
		);

		// 2. CONSTRUCTION DES IDENTITÉS.
		$own_adherent_post       = $this->resolve_own_adherent_post( $current_user, $adherents_a, $email, $valid_season_ids );
		$has_own_adherent        = $own_adherent_post instanceof \WP_Post;
		$has_active_own_adherent = $has_own_adherent && $this->is_adherent_active_season( (int) $own_adherent_post->ID, $valid_season_ids );

		// AJOUT DU PROFIL PERSONNEL DE L'UTILISATEUR (avec enfants associés si responsable légal).
		if ( $has_own_adherent ) {
			$associated_children = array_values(
				array_filter(
					$adherents_b,
					static fn( \WP_Post $child ): bool => (int) $child->ID !== (int) $own_adherent_post->ID
				)
			);
			$own_identity        = $this->prepare_full_identity(
				$own_adherent_post,
				'member',
				$associated_children,
				$pending_preinscriptions,
				$matched_pre_ids,
				$email,
				$valid_season_ids
			);
			$seen_ids[]          = 'member_' . $own_adherent_post->ID;

			// Rattacher les pré-inscriptions d'enfants non encore convertis en fiches adhérents.
			$unmatched_pres = $this->collect_unmatched_representative_preinscriptions( $pending_preinscriptions, $matched_pre_ids, $email );
			if ( ! empty( $unmatched_pres ) ) {
				$associated_members = (array) $own_identity['associated_members'];
				foreach ( $unmatched_pres as $unmatched_pre ) {
					$matched_pre_ids[]    = $unmatched_pre->ID;
					$associated_members[] = $this->format_unmatched_preinscription_member( $unmatched_pre );
				}
				$own_identity['associated_members'] = $associated_members;
			}

			$identities[] = $own_identity;
		}

		// AJOUT DES AUTRES PROFILS JOUEURS DIRECTS (Adhérents partageant _dame_email).
		foreach ( $adherents_a as $adh ) {
			$key = 'member_' . $adh->ID;
			if ( in_array( $key, $seen_ids, true ) ) {
				continue;
			}
			$identities[] = $this->prepare_full_identity( $adh, 'member', array(), $pending_preinscriptions, $matched_pre_ids, $email, $valid_season_ids );
			$seen_ids[]   = $key;
		}

		// AJOUT DES PROFILS ENFANTS LIÉS VIA RESPONSABLE LÉGAL (pour sélection directe dans l'Apprentissage).
		foreach ( $adherents_b as $adh ) {
			$key = 'member_' . $adh->ID;
			if ( in_array( $key, $seen_ids, true ) ) {
				continue;
			}
			$identities[] = $this->prepare_full_identity( $adh, 'member', array(), $pending_preinscriptions, $matched_pre_ids, $email, $valid_season_ids );
			$seen_ids[]   = $key;
		}

		// AJOUT DES PROFILS PARENTS (Responsables Légaux uniquement si non adhérent lui-même).
		if ( ! $has_own_adherent && ( ! empty( $adherents_b ) || ! empty( $pending_preinscriptions ) ) ) {
			$reps = $this->extract_representative_identities( $adherents_b, $email, $pending_preinscriptions, $matched_pre_ids, $valid_season_ids );
			foreach ( $reps as $rep ) {
				$identities[] = $rep;
			}
		}

		// 3. CAS PARTICULIER : Identité Admin (uniquement si pas d'adhésion personnelle active).
		$allowed_roles = array( 'staff', 'entraineur', 'editor', 'administrator' );
		if ( ! $has_active_own_adherent && array_intersect( $allowed_roles, (array) $current_user->roles ) ) {
			array_unshift(
				$identities,
				array(
					'id'                  => 'wp_virtual',
					'name'                => $current_user->display_name,
					'firstname'           => ! empty( $current_user->first_name ) ? $current_user->first_name : $current_user->display_name,
					'type'                => 'admin',
					'member_id'           => 0,
					'elo_standard'        => 'NC',
					'elo_rapide'          => 'NC',
					'elo_blitz'           => 'NC',
					'associated_members'  => array(),
					'has_pre_inscription' => false,
					'already_registered'  => true,
					'is_active_season'    => false,
				)
			);
		}

		return rest_ensure_response( $identities );
	}

	/**
	 * Matches an adherent post to a pending pre-inscription from a cached list or targeted query.
	 *
	 * @param int        $adherent_id             The adherent post ID.
	 * @param \WP_Post[] $pending_preinscriptions List of pending pre-inscription posts.
	 * @param string     $user_email              Optional user email.
	 * @return \WP_Post|null
	 */
	private function match_pending_pre_inscription( int $adherent_id, array $pending_preinscriptions, string $user_email = '' ): ?\WP_Post {
		// 1. Direct match by _dame_adherent_id.
		foreach ( $pending_preinscriptions as $pre ) {
			$linked_adh_id = (int) get_post_meta( $pre->ID, '_dame_adherent_id', true );
			if ( $linked_adh_id === $adherent_id ) {
				return $pre;
			}
		}

		// 2. Fallback match by first_name and birth_date.
		$adh_fname = (string) get_post_meta( $adherent_id, '_dame_first_name', true );
		$adh_bdate = (string) get_post_meta( $adherent_id, '_dame_birth_date', true );
		$adh_email = (string) get_post_meta( $adherent_id, '_dame_email', true );

		if ( ! empty( $adh_fname ) && ! empty( $adh_bdate ) ) {
			foreach ( $pending_preinscriptions as $pre ) {
				$pre_fname = (string) get_post_meta( $pre->ID, '_dame_first_name', true );
				$pre_bdate = (string) get_post_meta( $pre->ID, '_dame_birth_date', true );

				if ( strcasecmp( trim( $adh_fname ), trim( $pre_fname ) ) === 0 && $adh_bdate === $pre_bdate ) {
					update_post_meta( $pre->ID, '_dame_adherent_id', $adherent_id );
					return $pre;
				}
			}

			// 3. Fallback targeted DB query in case pre-inscription wasn't yet loaded in memory.
			$email_conditions = array(
				array(
					'key'     => '_dame_adherent_id',
					'value'   => $adherent_id,
					'compare' => '=',
				),
			);
			if ( ! empty( $user_email ) ) {
				$email_conditions[] = array(
					'key'     => '_dame_submitted_by_email',
					'value'   => $user_email,
					'compare' => '=',
				);
				$email_conditions[] = array(
					'key'     => '_dame_legal_rep_1_email',
					'value'   => $user_email,
					'compare' => '=',
				);
				$email_conditions[] = array(
					'key'     => '_dame_legal_rep_2_email',
					'value'   => $user_email,
					'compare' => '=',
				);
			}
			if ( ! empty( $adh_email ) ) {
				$email_conditions[] = array(
					'key'     => '_dame_email',
					'value'   => $adh_email,
					'compare' => '=',
				);
			}

			$db_query = new WP_Query(
				array(
					'post_type'      => 'dame_pre_inscription',
					'post_status'    => array( 'pending', 'publish', 'draft' ),
					'posts_per_page' => 1,
					'meta_query'     => array(
						'relation' => 'AND',
						array(
							'key'     => '_dame_first_name',
							'value'   => $adh_fname,
							'compare' => '=',
						),
						array(
							'key'     => '_dame_birth_date',
							'value'   => $adh_bdate,
							'compare' => '=',
						),
						array_merge(
							array( 'relation' => 'OR' ),
							$email_conditions
						),
					),
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);

			if ( ! empty( $db_query->posts ) ) {
				$found_pre = $db_query->posts[0];
				if ( $found_pre instanceof \WP_Post ) {
					update_post_meta( $found_pre->ID, '_dame_adherent_id', $adherent_id );
					return $found_pre;
				}
			}
		}

		return null;
	}

	/**
	 * Extracts representative identities from a list of adherents.
	 *
	 * @param \WP_Post[] $adherents               List of adherent posts.
	 * @param string     $email                   Email to check.
	 * @param \WP_Post[] $pending_preinscriptions Cached pending pre-inscriptions.
	 * @param int[]      $matched_pre_ids         Array of matched pre-inscription IDs passed by reference.
	 * @param int[]      $valid_season_ids        Valid active season term IDs.
	 * @return array<int, array<string, mixed>>
	 */
	private function extract_representative_identities( array $adherents, string $email, array $pending_preinscriptions = array(), array &$matched_pre_ids = array(), array $valid_season_ids = array() ): array {
		/* @var array<string, array{id: string, name: string, firstname: string, type: string, member_id: int, elo_standard: string, elo_rapide: string, elo_blitz: string, is_active_season: bool, associated_members: array<int, array<string, mixed>>}> $reps */
		$reps             = array();
		$seen_names       = array();
		$normalized_email = strtolower( trim( $email ) );

		foreach ( $adherents as $adh ) {
			$rep_names_to_check = array();

			// On vérifie RL1.
			if ( strtolower( trim( (string) get_post_meta( $adh->ID, '_dame_legal_rep_1_email', true ) ) ) === $normalized_email ) {
				$rep_names_to_check[] = trim( get_post_meta( $adh->ID, '_dame_legal_rep_1_first_name', true ) . ' ' . get_post_meta( $adh->ID, '_dame_legal_rep_1_last_name', true ) );
			}
			// On vérifie RL2.
			if ( strtolower( trim( (string) get_post_meta( $adh->ID, '_dame_legal_rep_2_email', true ) ) ) === $normalized_email ) {
				$rep_names_to_check[] = trim( get_post_meta( $adh->ID, '_dame_legal_rep_2_first_name', true ) . ' ' . get_post_meta( $adh->ID, '_dame_legal_rep_2_last_name', true ) );
			}

			foreach ( array_unique( $rep_names_to_check ) as $rep_name ) {
				if ( empty( $rep_name ) ) {
					continue;
				}

				if ( ! isset( $seen_names[ $rep_name ] ) ) {
					$reps[ $rep_name ]       = array(
						'id'                 => 'rep_' . md5( $rep_name ),
						'name'               => $rep_name,
						'firstname'          => explode( ' ', $rep_name )[0],
						'type'               => 'representative',
						'member_id'          => 0,
						'elo_standard'       => 'NC',
						'elo_rapide'         => 'NC',
						'elo_blitz'          => 'NC',
						'is_active_season'   => false,
						'associated_members' => array(), // On remplira après.
					);
					$seen_names[ $rep_name ] = $rep_name;
				}

				// On ajoute cet enfant à la liste des membres associés de ce parent.
				$elo_std     = get_post_meta( $adh->ID, '_dame_elo_standard', true );
				$elo_rap     = get_post_meta( $adh->ID, '_dame_elo_rapide', true );
				$elo_blz     = get_post_meta( $adh->ID, '_dame_elo_blitz', true );
				$matched_pre = $this->match_pending_pre_inscription( $adh->ID, $pending_preinscriptions, $email );
				if ( $matched_pre ) {
					$matched_pre_ids[] = $matched_pre->ID;
				}

				$associated_members                      = (array) $reps[ $rep_name ]['associated_members'];
				$associated_members[]                    = array(
					'firstname'           => $this->get_firstname( $adh->ID ),
					'member_id'           => $adh->ID,
					'elo_standard'        => ! empty( $elo_std ) ? $elo_std : 'NC',
					'elo_rapide'          => ! empty( $elo_rap ) ? $elo_rap : 'NC',
					'elo_blitz'           => ! empty( $elo_blz ) ? $elo_blz : 'NC',
					'already_registered'  => has_term( Season_Service::get_current_season_id(), 'dame_saison_adhesion', $adh->ID ),
					'is_active_season'    => $this->is_adherent_active_season( $adh->ID, $valid_season_ids ),
					'has_pre_inscription' => ( null !== $matched_pre ),
					'pre_inscription_id'  => $matched_pre ? $matched_pre->ID : null,
				);
				$reps[ $rep_name ]['associated_members'] = $associated_members;
			}
		}

		// Check for any pending pre-inscriptions that didn't match existing adherents.
		// (e.g. newly pre-inscribed children for this representative).
		$unmatched_pres = $this->collect_unmatched_representative_preinscriptions( $pending_preinscriptions, $matched_pre_ids, $email );

		if ( ! empty( $unmatched_pres ) ) {
			// If no representative profile exists yet, create one using the legal rep name from the pre-inscription.
			if ( empty( $reps ) ) {
				$first_pre = $unmatched_pres[0];
				$rep_name  = trim( (string) get_post_meta( $first_pre->ID, '_dame_legal_rep_1_first_name', true ) . ' ' . (string) get_post_meta( $first_pre->ID, '_dame_legal_rep_1_last_name', true ) );
				if ( empty( $rep_name ) ) {
					$current_user = wp_get_current_user();
					$rep_name     = $current_user->display_name;
				}
				$reps[ $rep_name ] = array(
					'id'                 => 'rep_' . md5( $rep_name ),
					'name'               => $rep_name,
					'firstname'          => explode( ' ', $rep_name )[0],
					'type'               => 'representative',
					'member_id'          => 0,
					'elo_standard'       => 'NC',
					'elo_rapide'         => 'NC',
					'elo_blitz'          => 'NC',
					'is_active_season'   => false,
					'associated_members' => array(),
				);
			}

			// Add each unmatched pre-inscription to the representative's associated members.
			$first_rep_key = (string) array_key_first( $reps );
			foreach ( $unmatched_pres as $unmatched_pre ) {
				$matched_pre_ids[]                            = $unmatched_pre->ID;
				$first_rep_members                            = (array) $reps[ $first_rep_key ]['associated_members'];
				$first_rep_members[]                          = $this->format_unmatched_preinscription_member( $unmatched_pre );
				$reps[ $first_rep_key ]['associated_members'] = $first_rep_members;
			}
		}

		return array_values( $reps );
	}

	/**
	 * Prepares a full identity object.
	 *
	 * @param \WP_Post   $post                  The adherent post.
	 * @param string     $type                  Identity type.
	 * @param \WP_Post[] $associated_adherents  Associated adherent posts.
	 * @param \WP_Post[] $pending_preinscriptions Cached pending pre-inscriptions.
	 * @param int[]      $matched_pre_ids       Array of matched pre-inscription IDs passed by reference.
	 * @param string     $user_email            Optional user email.
	 * @param int[]      $valid_season_ids      Valid active season term IDs.
	 * @return array<string, mixed>
	 */
	private function prepare_full_identity( \WP_Post $post, string $type, array $associated_adherents, array $pending_preinscriptions = array(), array &$matched_pre_ids = array(), string $user_email = '', array $valid_season_ids = array() ): array {
		$post_id     = $post->ID;
		$elo_std     = get_post_meta( $post_id, '_dame_elo_standard', true );
		$elo_rap     = get_post_meta( $post_id, '_dame_elo_rapide', true );
		$elo_blz     = get_post_meta( $post_id, '_dame_elo_blitz', true );
		$matched_pre = $this->match_pending_pre_inscription( $post_id, $pending_preinscriptions, $user_email );
		if ( $matched_pre ) {
			$matched_pre_ids[] = $matched_pre->ID;
		}

		return array(
			'id'                  => 'member_' . $post_id,
			'name'                => get_the_title( $post_id ),
			'firstname'           => $this->get_firstname( $post_id ),
			'type'                => $type,
			'member_id'           => $post_id,
			'elo_standard'        => ! empty( $elo_std ) ? $elo_std : 'NC',
			'elo_rapide'          => ! empty( $elo_rap ) ? $elo_rap : 'NC',
			'elo_blitz'           => ! empty( $elo_blz ) ? $elo_blz : 'NC',
			'associated_members'  => $this->prepare_associated_members( $associated_adherents, $pending_preinscriptions, $matched_pre_ids, $user_email, $valid_season_ids ),
			'already_registered'  => has_term( Season_Service::get_current_season_id(), 'dame_saison_adhesion', $post_id ),
			'is_active_season'    => $this->is_adherent_active_season( $post_id, $valid_season_ids ),
			'has_pre_inscription' => ( null !== $matched_pre ),
			'pre_inscription_id'  => $matched_pre ? $matched_pre->ID : null,
		);
	}

	/**
	 * Prepares the list of associated members for the JSON response.
	 *
	 * @param \WP_Post[] $adherents               List of adherent posts.
	 * @param \WP_Post[] $pending_preinscriptions Cached pending pre-inscriptions.
	 * @param int[]      $matched_pre_ids         Array of matched pre-inscription IDs passed by reference.
	 * @param string     $user_email              Optional user email.
	 * @param int[]      $valid_season_ids        Valid active season term IDs.
	 * @return array<int, array<string, mixed>>
	 */
	private function prepare_associated_members( array $adherents, array $pending_preinscriptions = array(), array &$matched_pre_ids = array(), string $user_email = '', array $valid_season_ids = array() ): array {
		$list = array();
		foreach ( $adherents as $adh ) {
			$elo_std     = get_post_meta( $adh->ID, '_dame_elo_standard', true );
			$elo_rap     = get_post_meta( $adh->ID, '_dame_elo_rapide', true );
			$elo_blz     = get_post_meta( $adh->ID, '_dame_elo_blitz', true );
			$matched_pre = $this->match_pending_pre_inscription( $adh->ID, $pending_preinscriptions, $user_email );
			if ( $matched_pre ) {
				$matched_pre_ids[] = $matched_pre->ID;
			}
			$list[] = array(
				'firstname'           => $this->get_firstname( $adh->ID ),
				'member_id'           => $adh->ID,
				'elo_standard'        => ! empty( $elo_std ) ? $elo_std : 'NC',
				'elo_rapide'          => ! empty( $elo_rap ) ? $elo_rap : 'NC',
				'elo_blitz'           => ! empty( $elo_blz ) ? $elo_blz : 'NC',
				'already_registered'  => has_term( Season_Service::get_current_season_id(), 'dame_saison_adhesion', $adh->ID ),
				'is_active_season'    => $this->is_adherent_active_season( $adh->ID, $valid_season_ids ),
				'has_pre_inscription' => ( null !== $matched_pre ),
				'pre_inscription_id'  => $matched_pre ? $matched_pre->ID : null,
			);
		}
		return $list;
	}

	/**
	 * Checks whether an adherent post is active for the current season or FFE overlap window.
	 *
	 * @param int   $post_id          Adherent post ID.
	 * @param int[] $valid_season_ids Valid season term IDs.
	 * @return bool
	 */
	private function is_adherent_active_season( int $post_id, array $valid_season_ids ): bool {
		if ( $post_id <= 0 || empty( $valid_season_ids ) ) {
			return false;
		}
		return has_term( $valid_season_ids, 'dame_saison_adhesion', $post_id );
	}

	/**
	 * Collects pending pre-inscriptions not yet matched to an existing adherent for a representative email.
	 *
	 * @param \WP_Post[] $pending_preinscriptions Cached pending pre-inscriptions.
	 * @param int[]      $matched_pre_ids         Already matched pre-inscription IDs.
	 * @param string     $email                   User email.
	 * @return \WP_Post[]
	 */
	private function collect_unmatched_representative_preinscriptions( array $pending_preinscriptions, array $matched_pre_ids, string $email ): array {
		$normalized_email = strtolower( trim( $email ) );
		$unmatched_pres   = array();

		foreach ( $pending_preinscriptions as $pre ) {
			if ( in_array( $pre->ID, $matched_pre_ids, true ) ) {
				continue;
			}
			$rep1_email = strtolower( trim( (string) get_post_meta( $pre->ID, '_dame_legal_rep_1_email', true ) ) );
			$rep2_email = strtolower( trim( (string) get_post_meta( $pre->ID, '_dame_legal_rep_2_email', true ) ) );
			$sub_email  = strtolower( trim( (string) get_post_meta( $pre->ID, '_dame_submitted_by_email', true ) ) );
			if ( $normalized_email === $rep1_email || $normalized_email === $rep2_email || $normalized_email === $sub_email ) {
				$unmatched_pres[] = $pre;
			}
		}

		return $unmatched_pres;
	}

	/**
	 * Formats an unmatched pending pre-inscription as an associated member entry.
	 *
	 * @param \WP_Post $unmatched_pre Pre-inscription post.
	 * @return array<string, mixed>
	 */
	private function format_unmatched_preinscription_member( \WP_Post $unmatched_pre ): array {
		return array(
			'firstname'           => (string) get_post_meta( $unmatched_pre->ID, '_dame_first_name', true ),
			'name'                => get_the_title( $unmatched_pre->ID ),
			'member_id'           => 0,
			'elo_standard'        => 'NC',
			'elo_rapide'          => 'NC',
			'elo_blitz'           => 'NC',
			'already_registered'  => false,
			'is_active_season'    => false,
			'has_pre_inscription' => true,
			'pre_inscription_id'  => $unmatched_pre->ID,
		);
	}

	/**
	 * Resolves the WP user's own personal adherent post (excluding children sharing the same email).
	 *
	 * @param \WP_User   $user             Current WordPress user.
	 * @param \WP_Post[] $adherents_a      Adherent posts matching _dame_email.
	 * @param string     $email            User email.
	 * @param int[]      $valid_season_ids Valid active season term IDs.
	 * @return \WP_Post|null
	 */
	private function resolve_own_adherent_post( \WP_User $user, array $adherents_a, string $email, array $valid_season_ids ): ?\WP_Post {
		if ( empty( $adherents_a ) ) {
			return null;
		}

		$normalized_email     = strtolower( trim( $email ) );
		$non_child_candidates = array();

		foreach ( $adherents_a as $adh ) {
			$rep1 = strtolower( trim( (string) get_post_meta( $adh->ID, '_dame_legal_rep_1_email', true ) ) );
			$rep2 = strtolower( trim( (string) get_post_meta( $adh->ID, '_dame_legal_rep_2_email', true ) ) );
			if ( $rep1 !== $normalized_email && $rep2 !== $normalized_email ) {
				$non_child_candidates[] = $adh;
			}
		}

		if ( empty( $non_child_candidates ) ) {
			return null;
		}

		if ( 1 === count( $non_child_candidates ) ) {
			return $non_child_candidates[0];
		}

		$user_names = array();
		$full_name  = trim( (string) $user->first_name . ' ' . (string) $user->last_name );
		if ( '' !== $full_name ) {
			$user_names[] = $this->normalize_person_name( $full_name );
			$user_names[] = $this->normalize_person_name( trim( (string) $user->last_name . ' ' . (string) $user->first_name ) );
		}
		if ( '' !== trim( (string) $user->display_name ) ) {
			$user_names[] = $this->normalize_person_name( (string) $user->display_name );
		}
		$user_names = array_values( array_unique( array_filter( $user_names ) ) );

		$matched = array();
		if ( ! empty( $user_names ) ) {
			foreach ( $non_child_candidates as $adh ) {
				$first_name = (string) get_post_meta( $adh->ID, '_dame_first_name', true );
				$last_name  = (string) get_post_meta( $adh->ID, '_dame_last_name', true );
				$birth_name = (string) get_post_meta( $adh->ID, '_dame_birth_name', true );
				$nom        = '' !== $last_name ? $last_name : $birth_name;

				$adh_names = array();
				$adh_full  = trim( $first_name . ' ' . $nom );
				if ( '' !== $adh_full ) {
					$adh_names[] = $this->normalize_person_name( $adh_full );
				}
				if ( '' !== trim( (string) $adh->post_title ) ) {
					$adh_names[] = $this->normalize_person_name( (string) $adh->post_title );
				}

				if ( ! empty( array_intersect( $user_names, array_filter( $adh_names ) ) ) ) {
					$matched[] = $adh;
				}
			}
		}

		$pool = ! empty( $matched ) ? $matched : $non_child_candidates;
		if ( 1 === count( $pool ) ) {
			return $pool[0];
		}

		$active_pool = array_values(
			array_filter(
				$pool,
				fn( \WP_Post $p ): bool => $this->is_adherent_active_season( (int) $p->ID, $valid_season_ids )
			)
		);

		if ( 1 === count( $active_pool ) ) {
			return $active_pool[0];
		}

		return null;
	}

	/**
	 * Normalizes a person's name (lowercase, accent-folded, single spaces) for comparison.
	 *
	 * @param string $name Raw name string.
	 * @return string Normalized name.
	 */
	private function normalize_person_name( string $name ): string {
		$clean = strtolower( remove_accents( trim( $name ) ) );
		return (string) preg_replace( '/\s+/', ' ', $clean );
	}

	/**
	 * Gets the first name of an adherent.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function get_firstname( int $post_id ): string {
		$dto = \DAME\DTO\MemberProfileDTO::from_post( $post_id );
		if ( $dto && ! empty( $dto->first_name ) ) {
			return $dto->first_name;
		}

		$title = get_the_title( $post_id );
		$parts = explode( ' ', $title );
		return ( count( $parts ) > 1 ) ? implode( ' ', array_slice( $parts, 1 ) ) : (string) ( $parts[0] ?? '' );
	}
}
