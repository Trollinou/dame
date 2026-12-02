<?php
/**
 * Offline Season & Active Members Contract for external plugins (ROI / EEA).
 *
 * @package DAME\Services
 */

declare(strict_types=1);

namespace DAME\Services;

use DAME\Repositories\MemberRepository;
use DateTimeInterface;
use WP_Post;
use WP_Term;

/**
 * Class Offline_Season_Contract
 *
 * Exposes public WordPress filters for active season resolution and active
 * adherent/group queries without coupling external plugins to DAME classes,
 * and handles deterministic cache invalidation on member/taxonomy/option mutations.
 */
class Offline_Season_Contract {

	/**
	 * Member repository instance.
	 *
	 * @var MemberRepository
	 */
	private MemberRepository $member_repository;

	/**
	 * Optional reference date provider for deterministic testing.
	 *
	 * @var (callable(): ?DateTimeInterface)|null
	 */
	private $date_provider;

	/**
	 * Constructor.
	 *
	 * @param MemberRepository|null                  $member_repository Optional repository instance.
	 * @param (callable(): ?DateTimeInterface)|null  $date_provider     Optional date provider callback.
	 */
	public function __construct( ?MemberRepository $member_repository = null, ?callable $date_provider = null ) {
		$this->member_repository = $member_repository ?? new MemberRepository();
		$this->date_provider     = $date_provider;
	}

	/**
	 * Registers public contract filters and cache invalidation hooks.
	 */
	public function init(): void {
		// Public inter-plugin contract filters (priority 10).
		add_filter( 'dame_current_season_info', array( $this, 'filter_current_season_info' ), 10, 1 );
		add_filter( 'dame_active_member_ids', array( $this, 'filter_active_member_ids' ), 10, 2 );
		add_filter( 'dame_active_members_with_groups', array( $this, 'filter_active_members_with_groups' ), 10, 2 );
		add_filter( 'dame_is_member_active', array( $this, 'filter_is_member_active' ), 10, 3 );

		// Deterministic object cache invalidation hooks for 'dame_members'.
		add_action( 'save_post_adherent', array( $this, 'handle_save_post_adherent' ), 10, 1 );
		add_action( 'deleted_post', array( $this, 'handle_deleted_post' ), 10, 2 );
		add_action( 'transition_post_status', array( $this, 'handle_transition_post_status' ), 10, 3 );
		add_action( 'set_object_terms', array( $this, 'handle_set_object_terms' ), 10, 4 );
		add_action( 'deleted_term_relationships', array( $this, 'handle_deleted_term_relationships' ), 10, 3 );
		add_action( 'edited_dame_group', array( $this, 'handle_group_term_mutation' ), 10, 0 );
		add_action( 'delete_dame_group', array( $this, 'handle_group_term_mutation' ), 10, 0 );
		add_action( 'update_option_dame_current_season_tag_id', array( $this, 'handle_current_season_option_mutation' ), 10, 0 );
		add_action( 'add_option_dame_current_season_tag_id', array( $this, 'handle_current_season_option_mutation' ), 10, 0 );
		add_action( 'delete_option_dame_current_season_tag_id', array( $this, 'handle_current_season_option_mutation' ), 10, 0 );
	}

	/**
	 * Filters 'dame_current_season_info'.
	 *
	 * @param mixed $value Initial filter value (typically null).
	 * @return array{id: int, name: string, slug: string, valid_season_ids: list<int>}
	 */
	public function filter_current_season_info( mixed $value ): array {
		unset( $value );

		$season_id = Season_Service::get_current_season_id();
		if ( $season_id <= 0 ) {
			return array(
				'id'               => 0,
				'name'             => '',
				'slug'             => '',
				'valid_season_ids' => array(),
			);
		}

		$term = Season_Service::get_current_season_term();
		$name = Season_Service::get_current_season_name();
		$slug = ( $term instanceof WP_Term ) ? (string) $term->slug : '';

		$valid_season_ids = $this->normalize_season_ids(
			Season_Service::get_valid_membership_season_ids( $this->get_reference_date() )
		);

		return array(
			'id'               => $season_id,
			'name'             => $name,
			'slug'             => $slug,
			'valid_season_ids' => $valid_season_ids,
		);
	}

	/**
	 * Filters 'dame_active_member_ids'.
	 *
	 * @param mixed $value           Initial filter value (typically null).
	 * @param bool  $include_overlap Whether to include the July 1st - Sept 30th overlap window.
	 * @return list<int>
	 */
	public function filter_active_member_ids( mixed $value, bool $include_overlap = true ): array {
		unset( $value );

		$season_ids = $this->resolve_season_ids( $include_overlap );

		return $this->member_repository->get_active_member_ids_by_seasons( $season_ids );
	}

	/**
	 * Filters 'dame_active_members_with_groups'.
	 *
	 * @param mixed $value           Initial filter value (typically null).
	 * @param bool  $include_overlap Whether to include the July 1st - Sept 30th overlap window.
	 * @return array<int, list<array{id: int, name: string, slug: string}>>
	 */
	public function filter_active_members_with_groups( mixed $value, bool $include_overlap = true ): array {
		unset( $value );

		$season_ids = $this->resolve_season_ids( $include_overlap );

		return $this->member_repository->get_active_members_groups_map( $season_ids );
	}

	/**
	 * Filters 'dame_is_member_active'.
	 *
	 * @param mixed $value           Initial filter value (typically null).
	 * @param int   $member_id       Adherent post ID.
	 * @param bool  $include_overlap Whether to include the July 1st - Sept 30th overlap window.
	 * @return bool
	 */
	public function filter_is_member_active( mixed $value, int $member_id = 0, bool $include_overlap = true ): bool {
		unset( $value );

		if ( $member_id <= 0 ) {
			return false;
		}

		$season_ids = $this->resolve_season_ids( $include_overlap );

		return $this->member_repository->is_member_active_in_seasons( $member_id, $season_ids );
	}

	/**
	 * Invalidates member caches when an adherent post is saved.
	 *
	 * @param int $post_id Adherent post ID.
	 */
	public function handle_save_post_adherent( int $post_id ): void {
		if ( $post_id <= 0 || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		MemberRepository::invalidate_member_cache( $post_id );
	}

	/**
	 * Invalidates member caches when an adherent post is deleted.
	 *
	 * @param int          $post_id Deleted post ID.
	 * @param WP_Post|null $post    Optional deleted post object.
	 */
	public function handle_deleted_post( int $post_id, ?WP_Post $post = null ): void {
		if ( $post_id <= 0 ) {
			return;
		}

		$post_type = ( $post instanceof WP_Post ) ? $post->post_type : get_post_type( $post_id );
		if ( 'adherent' === $post_type ) {
			MemberRepository::invalidate_member_cache( $post_id );
		}
	}

	/**
	 * Invalidates member caches when an adherent post transitions status.
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Old post status.
	 * @param WP_Post $post       Post object.
	 */
	public function handle_transition_post_status( string $new_status, string $old_status, WP_Post $post ): void {
		if ( $new_status === $old_status || 'adherent' !== $post->post_type ) {
			return;
		}

		MemberRepository::invalidate_member_cache( (int) $post->ID );
	}

	/**
	 * Invalidates member caches when season or group terms are assigned on an object.
	 *
	 * @param int          $object_id Object ID.
	 * @param array<mixed> $terms     Assigned terms.
	 * @param array<mixed> $tt_ids    Term taxonomy IDs.
	 * @param string       $taxonomy  Taxonomy slug.
	 */
	public function handle_set_object_terms( int $object_id, array $terms, array $tt_ids, string $taxonomy ): void {
		unset( $terms, $tt_ids );

		$this->invalidate_for_taxonomy_change( $object_id, $taxonomy );
	}

	/**
	 * Invalidates member caches when season or group term relationships are deleted.
	 *
	 * @param int          $object_id Object ID.
	 * @param array<mixed> $tt_ids    Term taxonomy IDs.
	 * @param string       $taxonomy  Taxonomy slug.
	 */
	public function handle_deleted_term_relationships( int $object_id, array $tt_ids, string $taxonomy ): void {
		unset( $tt_ids );

		$this->invalidate_for_taxonomy_change( $object_id, $taxonomy );
	}

	/**
	 * Invalidates active-members cache when a dame_group term is edited or deleted.
	 */
	public function handle_group_term_mutation(): void {
		MemberRepository::bump_active_members_cache_version();
	}

	/**
	 * Invalidates active-members cache when the current season option changes.
	 */
	public function handle_current_season_option_mutation(): void {
		MemberRepository::bump_active_members_cache_version();
	}

	/**
	 * Resolves valid membership season IDs according to the overlap flag.
	 *
	 * @param bool $include_overlap Whether to include the overlap season.
	 * @return list<int>
	 */
	private function resolve_season_ids( bool $include_overlap ): array {
		$current_id = Season_Service::get_current_season_id();
		if ( $current_id <= 0 ) {
			return array();
		}

		if ( $include_overlap ) {
			return $this->normalize_season_ids(
				Season_Service::get_valid_membership_season_ids( $this->get_reference_date() )
			);
		}

		return array( $current_id );
	}

	/**
	 * Returns the reference date for season overlap checks.
	 *
	 * @return DateTimeInterface|null
	 */
	private function get_reference_date(): ?DateTimeInterface {
		if ( null === $this->date_provider ) {
			return null;
		}

		return ( $this->date_provider )();
	}

	/**
	 * Normalizes a list of season term IDs into unique positive integers.
	 *
	 * @param array<int> $season_ids Raw season term IDs.
	 * @return list<int>
	 */
	private function normalize_season_ids( array $season_ids ): array {
		$unique = array();
		foreach ( $season_ids as $season_id ) {
			$id = (int) $season_id;
			if ( $id > 0 ) {
				$unique[ $id ] = $id;
			}
		}

		return array_values( $unique );
	}

	/**
	 * Invalidates relevant caches upon season or group term relationship mutation.
	 *
	 * @param int    $object_id Object ID.
	 * @param string $taxonomy  Taxonomy slug.
	 */
	private function invalidate_for_taxonomy_change( int $object_id, string $taxonomy ): void {
		if ( 'dame_saison_adhesion' === $taxonomy ) {
			if ( $object_id > 0 ) {
				MemberRepository::invalidate_member_cache( $object_id );
			} else {
				MemberRepository::bump_active_members_cache_version();
			}
			return;
		}

		if ( 'dame_group' === $taxonomy ) {
			MemberRepository::bump_active_members_cache_version();
		}
	}
}
