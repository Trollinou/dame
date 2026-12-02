<?php
/**
 * Unit tests for MemberRepository offline season & active members queries.
 *
 * @package DAME\Tests\Unit
 */

declare(strict_types=1);

namespace DAME\Tests\Unit;

require_once __DIR__ . '/Support/WpContractState.php';
require_once __DIR__ . '/Support/wp-shims.php';
require_once __DIR__ . '/Support/InMemoryMemberWpdb.php';

use DAME\Repositories\MemberRepository;
use DAME\Tests\Unit\Support\InMemoryMemberWpdb;
use DAME\Tests\Unit\Support\WpContractState;
use PHPUnit\Framework\TestCase;

/**
 * Class MemberRepositoryTest
 */
class MemberRepositoryTest extends TestCase {

	private InMemoryMemberWpdb $db;
	private MemberRepository $repository;

	/** @var array<string, mixed> */
	private array $saved_options = array();

	/** @var array<int, array<string, list<mixed>>> */
	private array $saved_postmeta = array();

	protected function setUp(): void {
		parent::setUp();

		global $dame_test_options, $dame_test_postmeta;
		$this->saved_options  = is_array( $dame_test_options ) ? $dame_test_options : array();
		$this->saved_postmeta = is_array( $dame_test_postmeta ) ? $dame_test_postmeta : array();
		$dame_test_options    = array();
		$dame_test_postmeta   = array();

		WpContractState::reset();
		$this->db         = new InMemoryMemberWpdb();
		$this->repository = new MemberRepository( $this->db );
	}

	protected function tearDown(): void {
		global $dame_test_options, $dame_test_postmeta;
		$dame_test_options  = $this->saved_options;
		$dame_test_postmeta = $this->saved_postmeta;
		WpContractState::reset();

		parent::tearDown();
	}

	/**
	 * T2.1: Filters strictly on published adherents attached to dame_saison_adhesion.
	 */
	public function test_get_active_member_ids_filters_strictly_by_post_type_status_and_taxonomy(): void {
		$this->db->add_term( 40, 'Saison 2024/2025', 'saison-2024-2025', 'dame_saison_adhesion' );
		$this->db->add_term( 42, 'Saison 2026/2027', 'saison-2026-2027', 'dame_saison_adhesion' );
		$this->db->add_term( 99, 'Autre Taxonomie', 'autre', 'dame_group' );

		// A (101): adherent, publish, current season -> included.
		$this->db->add_post( 101, 'adherent', 'publish' );
		$this->db->set_post_terms( 101, 'dame_saison_adhesion', array( 42 ) );

		// B (102): adherent, publish, old season only -> excluded.
		$this->db->add_post( 102, 'adherent', 'publish' );
		$this->db->set_post_terms( 102, 'dame_saison_adhesion', array( 40 ) );

		// C (103): adherent, draft, current season -> excluded.
		$this->db->add_post( 103, 'adherent', 'draft' );
		$this->db->set_post_terms( 103, 'dame_saison_adhesion', array( 42 ) );

		// D (104): adherent, trash, current season -> excluded.
		$this->db->add_post( 104, 'adherent', 'trash' );
		$this->db->set_post_terms( 104, 'dame_saison_adhesion', array( 42 ) );

		// E (105): standard post, publish, current season -> excluded.
		$this->db->add_post( 105, 'post', 'publish' );
		$this->db->set_post_terms( 105, 'dame_saison_adhesion', array( 42 ) );

		// F (106): adherent, publish, only non-season term 99 -> excluded even if 99 passed.
		$this->db->add_post( 106, 'adherent', 'publish' );
		$this->db->set_post_terms( 106, 'dame_group', array( 99 ) );

		$this->assertSame( array( 101 ), $this->repository->get_active_member_ids_by_seasons( array( 42, 99 ) ) );
	}

	/**
	 * T2.2: Deduplicates and sorts member IDs across multiple overlap seasons.
	 */
	public function test_get_active_member_ids_deduplicates_and_sorts_across_seasons(): void {
		$this->db->add_term( 40, 'Saison 2024/2025', 'saison-2024-2025', 'dame_saison_adhesion' );
		$this->db->add_term( 41, 'Saison 2025/2026', 'saison-2025-2026', 'dame_saison_adhesion' );
		$this->db->add_term( 42, 'Saison 2026/2027', 'saison-2026-2027', 'dame_saison_adhesion' );

		$this->db->add_post( 30, 'adherent', 'publish' );
		$this->db->set_post_terms( 30, 'dame_saison_adhesion', array( 41, 42 ) );

		$this->db->add_post( 10, 'adherent', 'publish' );
		$this->db->set_post_terms( 10, 'dame_saison_adhesion', array( 41 ) );

		$this->db->add_post( 20, 'adherent', 'publish' );
		$this->db->set_post_terms( 20, 'dame_saison_adhesion', array( 42 ) );

		$this->db->add_post( 40, 'adherent', 'publish' );
		$this->db->set_post_terms( 40, 'dame_saison_adhesion', array( 40 ) );

		$this->assertSame( array( 10, 20, 30 ), $this->repository->get_active_member_ids_by_seasons( array( 42, 41, 41 ) ) );
		$this->assertSame( array( 20, 30 ), $this->repository->get_active_member_ids_by_seasons( array( 42 ) ) );
	}

	/**
	 * T2.3: Empty or invalid season IDs return empty array with zero SQL queries.
	 */
	public function test_empty_or_invalid_seasons_execute_no_sql_queries(): void {
		$this->assertSame( array(), $this->repository->get_active_member_ids_by_seasons( array() ) );
		$this->assertSame( array(), $this->repository->get_active_member_ids_by_seasons( array( 0, -4 ) ) );
		$this->assertSame( array(), $this->repository->get_active_members_groups_map( array() ) );
		$this->assertSame( 0, $this->db->query_count );
	}

	/**
	 * T3.1: Projects only {id, name, slug}, keeps members without groups as [], excludes archived members.
	 */
	public function test_get_active_members_groups_map_projection_and_empty_groups(): void {
		$this->db->add_term( 42, 'Saison 2026/2027', 'saison-2026-2027', 'dame_saison_adhesion' );
		$this->db->add_term( 40, 'Saison 2024/2025', 'saison-2024-2025', 'dame_saison_adhesion' );
		$this->db->add_term( 7, 'Jeunes', 'jeunes', 'dame_group' );
		$this->db->add_term( 3, 'Débutants', 'debutants', 'dame_group' );

		// Active member A in two groups.
		$this->db->add_post( 10, 'adherent', 'publish' );
		$this->db->set_post_terms( 10, 'dame_saison_adhesion', array( 42 ) );
		$this->db->set_post_terms( 10, 'dame_group', array( 7, 3 ) );

		// Active member B without any group.
		$this->db->add_post( 20, 'adherent', 'publish' );
		$this->db->set_post_terms( 20, 'dame_saison_adhesion', array( 42 ) );

		// Archived member C with group -> must not appear.
		$this->db->add_post( 30, 'adherent', 'publish' );
		$this->db->set_post_terms( 30, 'dame_saison_adhesion', array( 40 ) );
		$this->db->set_post_terms( 30, 'dame_group', array( 7 ) );

		$map = $this->repository->get_active_members_groups_map( array( 42 ) );

		$this->assertSame( array( 10, 20 ), array_keys( $map ) );
		$this->assertSame(
			array(
				array(
					'id'   => 3,
					'name' => 'Débutants',
					'slug' => 'debutants',
				),
				array(
					'id'   => 7,
					'name' => 'Jeunes',
					'slug' => 'jeunes',
				),
			),
			$map[10]
		);
		$this->assertSame( array(), $map[20] );
		$this->assertArrayNotHasKey( 30, $map );
	}

	/**
	 * T3.2: Cold-cache fetch across 50 active members runs in O(1) SQL queries (<= 2 queries, no N+1).
	 */
	public function test_get_active_members_groups_map_avoids_n_plus_one_queries(): void {
		$this->db->add_term( 42, 'Saison 2026/2027', 'saison-2026-2027', 'dame_saison_adhesion' );
		$this->db->add_term( 1, 'Groupe A', 'groupe-a', 'dame_group' );
		$this->db->add_term( 2, 'Groupe B', 'groupe-b', 'dame_group' );
		$this->db->add_term( 3, 'Groupe C', 'groupe-c', 'dame_group' );

		for ( $i = 1; $i <= 50; $i++ ) {
			$post_id = 1000 + $i;
			$this->db->add_post( $post_id, 'adherent', 'publish' );
			$this->db->set_post_terms( $post_id, 'dame_saison_adhesion', array( 42 ) );
			$this->db->set_post_terms( $post_id, 'dame_group', array( ( $i % 3 ) + 1 ) );
		}

		$map = $this->repository->get_active_members_groups_map( array( 42 ) );

		$this->assertCount( 50, $map );
		$this->assertLessThanOrEqual( 2, $this->db->query_count );
	}

	/**
	 * T4.1: Unitary active check handles active, inactive, non-existent, zero, and negative IDs.
	 */
	public function test_is_member_active_in_seasons(): void {
		$this->db->add_term( 41, 'Saison 2025/2026', 'saison-2025-2026', 'dame_saison_adhesion' );
		$this->db->add_term( 42, 'Saison 2026/2027', 'saison-2026-2027', 'dame_saison_adhesion' );

		$this->db->add_post( 501, 'adherent', 'publish' );
		$this->db->set_post_terms( 501, 'dame_saison_adhesion', array( 41 ) );

		$this->db->add_post( 502, 'adherent', 'draft' );
		$this->db->set_post_terms( 502, 'dame_saison_adhesion', array( 42 ) );

		$this->assertTrue( $this->repository->is_member_active_in_seasons( 501, array( 41, 42 ) ) );
		$this->assertFalse( $this->repository->is_member_active_in_seasons( 501, array( 42 ) ) );
		$this->assertFalse( $this->repository->is_member_active_in_seasons( 502, array( 41, 42 ) ) );
		$this->assertFalse( $this->repository->is_member_active_in_seasons( 9999, array( 41, 42 ) ) );
		$this->assertFalse( $this->repository->is_member_active_in_seasons( 0, array( 41, 42 ) ) );
		$this->assertFalse( $this->repository->is_member_active_in_seasons( -5, array( 41, 42 ) ) );
	}

	/**
	 * T5.1: Subsequent identical reads hit object cache with zero SQL queries and bump invalidates O(1).
	 */
	public function test_object_cache_hit_and_version_bump_invalidation(): void {
		$this->db->add_term( 41, 'Saison 2025/2026', 'saison-2025-2026', 'dame_saison_adhesion' );
		$this->db->add_term( 42, 'Saison 2026/2027', 'saison-2026-2027', 'dame_saison_adhesion' );
		$this->db->add_term( 1, 'Compétition', 'competition', 'dame_group' );

		$this->db->add_post( 701, 'adherent', 'publish' );
		$this->db->set_post_terms( 701, 'dame_saison_adhesion', array( 42 ) );
		$this->db->set_post_terms( 701, 'dame_group', array( 1 ) );

		// Cold cache: 1 query for IDs, 1 query for groups.
		$this->assertSame( array( 701 ), $this->repository->get_active_member_ids_by_seasons( array( 42 ) ) );
		$this->assertCount( 1, $this->repository->get_active_members_groups_map( array( 42 ) ) );
		$this->assertSame( 2, $this->db->query_count );

		// Warm cache across both methods and overlap combination.
		$this->assertSame( array( 701 ), $this->repository->get_active_member_ids_by_seasons( array( 42 ) ) );
		$this->assertCount( 1, $this->repository->get_active_members_groups_map( array( 42 ) ) );
		$this->assertSame( 2, $this->db->query_count );

		// Populate a second combination in cache before bumping.
		$this->assertSame( array( 701 ), $this->repository->get_active_member_ids_by_seasons( array( 41, 42 ) ) );
		$queries_before_bump = $this->db->query_count;

		// Add new member & bump version -> invalidates all combinations in O(1).
		$this->db->add_post( 702, 'adherent', 'publish' );
		$this->db->set_post_terms( 702, 'dame_saison_adhesion', array( 42 ) );
		MemberRepository::bump_active_members_cache_version();

		$this->assertSame( array( 701, 702 ), $this->repository->get_active_member_ids_by_seasons( array( 42 ) ) );
		$this->assertSame( array( 701, 702 ), $this->repository->get_active_member_ids_by_seasons( array( 41, 42 ) ) );
		$this->assertCount( 2, $this->repository->get_active_members_groups_map( array( 42 ) ) );
		$this->assertGreaterThan( $queries_before_bump, $this->db->query_count );
	}
}
