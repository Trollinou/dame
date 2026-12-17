<?php
/**
 * Member Data Repository.
 *
 * @package DAME
 */

declare(strict_types=1);

namespace DAME\Repositories;

use wpdb;

/**
 * Repository for Member and Contact database queries.
 */
class MemberRepository {

	/**
	 * Object cache group for member queries.
	 */
	private const CACHE_GROUP = 'dame_members';

	/**
	 * Cache key storing the version counter for active-member queries.
	 */
	private const CACHE_VERSION_KEY = 'active_members_cache_version';

	/**
	 * Cache TTL in seconds for active-member queries.
	 */
	private const CACHE_TTL = 1800;

	/**
	 * WordPress database instance.
	 *
	 * @var wpdb
	 */
	private wpdb $db;

	/**
	 * Constructor.
	 *
	 * @param wpdb|null $db Optional database instance.
	 */
	public function __construct( ?wpdb $db = null ) {
		global $wpdb;
		$this->db = $db ?? $wpdb;
	}

	/**
	 * Finds an adherent ID by FFE license code.
	 *
	 * @param string $ffe_id FFE license ID (e.g. N12345).
	 * @return int|null Post ID if found, null otherwise.
	 */
	public function find_by_ffe_id( string $ffe_id ): ?int {
		$sanitized_ffe = sanitize_text_field( trim( $ffe_id ) );
		if ( empty( $sanitized_ffe ) ) {
			return null;
		}

		$cache_key = 'ffe_' . md5( strtolower( $sanitized_ffe ) );
		$cached    = wp_cache_get( $cache_key, 'dame_members' );

		if ( false !== $cached ) {
			return (int) $cached > 0 ? (int) $cached : null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$id = $this->db->get_var(
			$this->db->prepare(
				"SELECT post_id FROM %i WHERE meta_key = '_dame_ffe_id' AND meta_value = %s LIMIT 1",
				$this->db->postmeta,
				$sanitized_ffe
			)
		);

		$result_id = $id ? (int) $id : 0;
		wp_cache_set( $cache_key, $result_id, 'dame_members', 3600 );

		return $result_id > 0 ? $result_id : null;
	}

	/**
	 * Counts active members registered for a specific season.
	 *
	 * @param int $season_term_id Season taxonomy term ID.
	 * @return int Total number of active members in the season.
	 */
	public function count_active_members_by_season( int $season_term_id ): int {
		if ( $season_term_id <= 0 ) {
			return 0;
		}

		$cache_key = 'count_season_' . $season_term_id;
		$cached    = wp_cache_get( $cache_key, 'dame_members' );

		if ( false !== $cached ) {
			return (int) $cached;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$count = $this->db->get_var(
			$this->db->prepare(
				"SELECT COUNT(DISTINCT p.ID) FROM %i p
				INNER JOIN %i tr ON p.ID = tr.object_id
				INNER JOIN %i tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
				WHERE p.post_type = 'adherent'
				AND p.post_status = 'publish'
				AND tt.term_id = %d",
				$this->db->posts,
				$this->db->term_relationships,
				$this->db->term_taxonomy,
				$season_term_id
			)
		);

		$count_int = (int) $count;
		wp_cache_set( $cache_key, $count_int, 'dame_members', 1800 );

		return $count_int;
	}

	/**
	 * Invalidates member repository caches upon mutation.
	 *
	 * @param int $post_id Post ID being mutated.
	 */
	public static function invalidate_member_cache( int $post_id ): void {
		$ffe_id = get_post_meta( $post_id, '_dame_ffe_id', true );
		if ( ! empty( $ffe_id ) && is_string( $ffe_id ) ) {
			wp_cache_delete( 'ffe_' . md5( strtolower( trim( $ffe_id ) ) ), 'dame_members' );
		}

		$terms = wp_get_post_terms( $post_id, 'dame_saison_adhesion', array( 'fields' => 'ids' ) );
		if ( ! is_wp_error( $terms ) && is_array( $terms ) ) {
			foreach ( $terms as $term_id ) {
				wp_cache_delete( 'count_season_' . (int) $term_id, self::CACHE_GROUP );
			}
		}

		self::bump_active_members_cache_version();
	}

	/**
	 * Returns active published adherent post IDs registered in any of the given seasons.
	 *
	 * @param array<int> $season_term_ids List of dame_saison_adhesion term IDs.
	 * @return list<int> Sorted unique adherent post IDs.
	 */
	public function get_active_member_ids_by_seasons( array $season_term_ids ): array {
		$normalized_ids = self::normalize_positive_int_list( $season_term_ids );
		if ( empty( $normalized_ids ) ) {
			return array();
		}

		$cache_key = 'active_ids_v' . self::get_active_members_cache_version() . '_' . md5( implode( ',', $normalized_ids ) );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );

		if ( is_array( $cached ) ) {
			return self::extract_cached_id_list( $cached );
		}

		$placeholders = implode( ', ', array_fill( 0, count( $normalized_ids ), '%d' ) );
		$sql          = "SELECT DISTINCT p.ID
			FROM %i p
			INNER JOIN %i tr ON p.ID = tr.object_id
			INNER JOIN %i tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
			WHERE p.post_type = 'adherent'
			AND p.post_status = 'publish'
			AND tt.taxonomy = 'dame_saison_adhesion'
			AND tt.term_id IN ($placeholders)
			ORDER BY p.ID ASC";

		$args = array_merge(
			array(
				$this->db->posts,
				$this->db->term_relationships,
				$this->db->term_taxonomy,
			),
			$normalized_ids
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$prepared = $this->db->prepare( $sql, ...$args );
		if ( ! is_string( $prepared ) || '' === $prepared ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$raw_ids    = $this->db->get_col( $prepared );
		$member_ids = is_array( $raw_ids ) ? self::extract_cached_id_list( $raw_ids ) : array();

		wp_cache_set( $cache_key, $member_ids, self::CACHE_GROUP, self::CACHE_TTL );

		return $member_ids;
	}

	/**
	 * Returns a map of active adherent post IDs to their dame_group terms.
	 *
	 * @param array<int> $season_term_ids List of dame_saison_adhesion term IDs.
	 * @return array<int, list<array{id: int, name: string, slug: string}>>
	 */
	public function get_active_members_groups_map( array $season_term_ids ): array {
		$normalized_ids = self::normalize_positive_int_list( $season_term_ids );
		if ( empty( $normalized_ids ) ) {
			return array();
		}

		$cache_key = 'active_groups_v' . self::get_active_members_cache_version() . '_' . md5( implode( ',', $normalized_ids ) );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );

		if ( false !== $cached ) {
			$cached_map = self::extract_cached_groups_map( $cached );
			if ( null !== $cached_map ) {
				return $cached_map;
			}
		}

		$member_ids = $this->get_active_member_ids_by_seasons( $normalized_ids );
		if ( empty( $member_ids ) ) {
			wp_cache_set( $cache_key, array(), self::CACHE_GROUP, self::CACHE_TTL );
			return array();
		}

		$map = array();
		foreach ( $member_ids as $member_id ) {
			$map[ $member_id ] = array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $member_ids ), '%d' ) );
		$sql          = "SELECT tr.object_id AS member_id, t.term_id AS id, t.name AS name, t.slug AS slug
			FROM %i tr
			INNER JOIN %i tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
			INNER JOIN %i t ON tt.term_id = t.term_id
			WHERE tt.taxonomy = 'dame_group'
			AND tr.object_id IN ($placeholders)
			ORDER BY tr.object_id ASC, t.name ASC, t.term_id ASC";

		$args = array_merge(
			array(
				$this->db->term_relationships,
				$this->db->term_taxonomy,
				$this->db->terms,
			),
			$member_ids
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$prepared = $this->db->prepare( $sql, ...$args );
		if ( is_string( $prepared ) && '' !== $prepared ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows = $this->db->get_results( $prepared, ARRAY_A );
			if ( is_array( $rows ) ) {
				foreach ( $rows as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					if ( ! isset( $row['member_id'], $row['id'], $row['name'], $row['slug'] ) ) {
						continue;
					}
					if ( ! is_numeric( $row['member_id'] ) || ! is_numeric( $row['id'] ) ) {
						continue;
					}
					if ( ! is_string( $row['name'] ) || ! is_string( $row['slug'] ) ) {
						continue;
					}

					$mid      = (int) $row['member_id'];
					$group_id = (int) $row['id'];
					if ( $group_id <= 0 || ! isset( $map[ $mid ] ) ) {
						continue;
					}

					$map[ $mid ][] = array(
						'id'   => $group_id,
						'name' => $row['name'],
						'slug' => $row['slug'],
					);
				}
			}
		}

		wp_cache_set( $cache_key, $map, self::CACHE_GROUP, self::CACHE_TTL );

		return $map;
	}

	/**
	 * Checks whether a specific adherent is active in any of the given seasons.
	 *
	 * @param int        $member_id       Adherent post ID.
	 * @param array<int> $season_term_ids List of dame_saison_adhesion term IDs.
	 * @return bool
	 */
	public function is_member_active_in_seasons( int $member_id, array $season_term_ids ): bool {
		if ( $member_id <= 0 ) {
			return false;
		}

		$active_ids = $this->get_active_member_ids_by_seasons( $season_term_ids );

		return in_array( $member_id, $active_ids, true );
	}

	/**
	 * Bumps the active-members cache version in the 'dame_members' object cache group.
	 */
	public static function bump_active_members_cache_version(): void {
		$current = wp_cache_get( self::CACHE_VERSION_KEY, self::CACHE_GROUP );
		$next    = ( is_numeric( $current ) && (int) $current >= 1 ) ? ( (int) $current + 1 ) : 2;

		wp_cache_set( self::CACHE_VERSION_KEY, $next, self::CACHE_GROUP );
	}

	/**
	 * Gets the current active-members cache version integer.
	 *
	 * @return int Version number (>= 1).
	 */
	private static function get_active_members_cache_version(): int {
		$version = wp_cache_get( self::CACHE_VERSION_KEY, self::CACHE_GROUP );
		if ( is_numeric( $version ) && (int) $version >= 1 ) {
			return (int) $version;
		}

		wp_cache_set( self::CACHE_VERSION_KEY, 1, self::CACHE_GROUP );

		return 1;
	}

	/**
	 * Normalizes an array of integers into a sorted, unique list of positive integers.
	 *
	 * @param array<int|string> $raw_ids Raw IDs.
	 * @return list<int> Sorted unique positive integers.
	 */
	private static function normalize_positive_int_list( array $raw_ids ): array {
		$unique = array();
		foreach ( $raw_ids as $raw_id ) {
			$id = (int) $raw_id;
			if ( $id > 0 ) {
				$unique[ $id ] = $id;
			}
		}

		$ids = array_values( $unique );
		sort( $ids, SORT_NUMERIC );

		return $ids;
	}

	/**
	 * Validates and converts raw scalar/cached values into a sorted unique list of positive integers.
	 *
	 * @param array<mixed> $raw_values Raw cached or DB column values.
	 * @return list<int>
	 */
	private static function extract_cached_id_list( array $raw_values ): array {
		$unique = array();
		foreach ( $raw_values as $value ) {
			if ( is_numeric( $value ) ) {
				$id = (int) $value;
				if ( $id > 0 ) {
					$unique[ $id ] = $id;
				}
			}
		}

		$ids = array_values( $unique );
		sort( $ids, SORT_NUMERIC );

		return $ids;
	}

	/**
	 * Validates a cached member-groups map shape at runtime.
	 *
	 * @param mixed $cached Raw cached payload.
	 * @return array<int, list<array{id: int, name: string, slug: string}>>|null
	 */
	private static function extract_cached_groups_map( mixed $cached ): ?array {
		if ( ! is_array( $cached ) ) {
			return null;
		}

		$map = array();
		foreach ( $cached as $member_id => $groups ) {
			if ( ! is_int( $member_id ) || $member_id <= 0 || ! is_array( $groups ) ) {
				return null;
			}

			$normalized_groups = array();
			foreach ( $groups as $group ) {
				if ( ! is_array( $group ) ) {
					return null;
				}
				if ( ! isset( $group['id'], $group['name'], $group['slug'] ) ) {
					return null;
				}
				if ( ! is_int( $group['id'] ) || ! is_string( $group['name'] ) || ! is_string( $group['slug'] ) ) {
					return null;
				}

				$normalized_groups[] = array(
					'id'   => $group['id'],
					'name' => $group['name'],
					'slug' => $group['slug'],
				);
			}

			$map[ $member_id ] = $normalized_groups;
		}

		return $map;
	}
}
