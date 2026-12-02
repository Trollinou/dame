<?php
/**
 * Unit tests for Offline_Season_Contract public WordPress filters and invalidation hooks.
 *
 * @package DAME\Tests\Unit
 */

declare(strict_types=1);

namespace DAME\Tests\Unit;

require_once __DIR__ . '/Support/WpContractState.php';
require_once __DIR__ . '/Support/wp-shims.php';
require_once __DIR__ . '/Support/InMemoryMemberWpdb.php';

use DAME\Repositories\MemberRepository;
use DAME\Services\Offline_Season_Contract;
use DAME\Tests\Unit\Support\InMemoryMemberWpdb;
use DAME\Tests\Unit\Support\WpContractState;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use WP_Post;

/**
 * Class OfflineSeasonContractTest
 */
class OfflineSeasonContractTest extends TestCase {

	private InMemoryMemberWpdb $db;
	private MemberRepository $repository;
	private ?DateTimeImmutable $reference_date = null;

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
		$this->db             = new InMemoryMemberWpdb();
		$this->repository     = new MemberRepository( $this->db );
		$this->reference_date = new DateTimeImmutable( '2026-12-02' );

		$contract = new Offline_Season_Contract(
			$this->repository,
			fn (): ?DateTimeImmutable => $this->reference_date
		);
		$contract->init();
	}

	protected function tearDown(): void {
		global $dame_test_options, $dame_test_postmeta;
		$dame_test_options  = $this->saved_options;
		$dame_test_postmeta = $this->saved_postmeta;
		WpContractState::reset();

		parent::tearDown();
	}

	/**
	 * Helper to register a season term in both DB double and WP term cache shims.
	 */
	private function register_season( int $term_id, string $name, string $slug ): void {
		$this->db->add_term( $term_id, $name, $slug, 'dame_saison_adhesion' );
		WpContractState::register_term( $term_id, $name, $slug, 'dame_saison_adhesion' );
	}

	/**
	 * T1.1: Current season outside overlap window (Dec 2, 2026).
	 */
	public function test_current_season_info_outside_overlap(): void {
		$this->register_season( 42, 'Saison 2026/2027', 'saison-2026-2027' );
		update_option( 'dame_current_season_tag_id', 42 );
		$this->reference_date = new DateTimeImmutable( '2026-12-02' );

		$info = apply_filters( 'dame_current_season_info', null );

		$this->assertSame(
			array(
				'id'               => 42,
				'name'             => 'Saison 2026/2027',
				'slug'             => 'saison-2026-2027',
				'valid_season_ids' => array( 42 ),
			),
			$info
		);
	}

	/**
	 * T1.2: Current season inside overlap window (07-01 -> 09-30, e.g. Sept 15, 2026).
	 */
	public function test_current_season_info_during_overlap_window(): void {
		$this->register_season( 41, 'Saison 2025/2026', 'saison-2025-2026' );
		$this->register_season( 42, 'Saison 2026/2027', 'saison-2026-2027' );
		update_option( 'dame_current_season_tag_id', 42 );
		$this->reference_date = new DateTimeImmutable( '2026-09-15' );

		$info = apply_filters( 'dame_current_season_info', null );

		$this->assertIsArray( $info );
		$this->assertSame( 42, $info['id'] );
		$this->assertSame( 'Saison 2026/2027', $info['name'] );
		$this->assertSame( 'saison-2026-2027', $info['slug'] );
		$this->assertSame( array( 41, 42 ), $info['valid_season_ids'] );
	}

	/**
	 * T1.3: Unconfigured current season returns typed empty structure (never null).
	 */
	public function test_current_season_info_when_unconfigured_returns_empty_typed_array(): void {
		$this->register_season( 41, 'Saison 2025/2026', 'saison-2025-2026' );
		$this->register_season( 42, 'Saison 2026/2027', 'saison-2026-2027' );
		update_option( 'dame_current_season_tag_id', 0 );

		// Both outside overlap and inside overlap window must return empty typed array.
		$this->reference_date = new DateTimeImmutable( '2026-12-02' );
		$this->assertSame(
			array(
				'id'               => 0,
				'name'             => '',
				'slug'             => '',
				'valid_season_ids' => array(),
			),
			apply_filters( 'dame_current_season_info', null )
		);

		$this->reference_date = new DateTimeImmutable( '2026-09-15' );
		$this->assertSame(
			array(
				'id'               => 0,
				'name'             => '',
				'slug'             => '',
				'valid_season_ids' => array(),
			),
			apply_filters( 'dame_current_season_info', null )
		);
	}

	/**
	 * T2.2 / T4.1: Overlap toggle ($include_overlap true vs false) across all member filters.
	 */
	public function test_member_filters_respect_include_overlap_flag(): void {
		$this->register_season( 40, 'Saison 2024/2025', 'saison-2024-2025' );
		$this->register_season( 41, 'Saison 2025/2026', 'saison-2025-2026' );
		$this->register_season( 42, 'Saison 2026/2027', 'saison-2026-2027' );
		$this->db->add_term( 5, 'Loisir', 'loisir', 'dame_group' );
		update_option( 'dame_current_season_tag_id', 42 );
		$this->reference_date = new DateTimeImmutable( '2026-09-15' );

		// Adherent A (10): N-1/N (41).
		$this->db->add_post( 10, 'adherent', 'publish' );
		$this->db->set_post_terms( 10, 'dame_saison_adhesion', array( 41 ) );
		$this->db->set_post_terms( 10, 'dame_group', array( 5 ) );

		// Adherent B (20): N/N+1 (42).
		$this->db->add_post( 20, 'adherent', 'publish' );
		$this->db->set_post_terms( 20, 'dame_saison_adhesion', array( 42 ) );

		// Adherent C (30): both (41, 42).
		$this->db->add_post( 30, 'adherent', 'publish' );
		$this->db->set_post_terms( 30, 'dame_saison_adhesion', array( 41, 42 ) );

		// Adherent D (40): N-2/N-1 (40).
		$this->db->add_post( 40, 'adherent', 'publish' );
		$this->db->set_post_terms( 40, 'dame_saison_adhesion', array( 40 ) );

		$this->assertSame( array( 10, 20, 30 ), apply_filters( 'dame_active_member_ids', null, true ) );
		$this->assertSame( array( 20, 30 ), apply_filters( 'dame_active_member_ids', null, false ) );

		$groups_with_overlap = apply_filters( 'dame_active_members_with_groups', null, true );
		$this->assertSame( array( 10, 20, 30 ), array_keys( $groups_with_overlap ) );
		$this->assertSame( array(), $groups_with_overlap[20] );

		$groups_no_overlap = apply_filters( 'dame_active_members_with_groups', null, false );
		$this->assertSame( array( 20, 30 ), array_keys( $groups_no_overlap ) );

		$this->assertTrue( apply_filters( 'dame_is_member_active', null, 10, true ) );
		$this->assertFalse( apply_filters( 'dame_is_member_active', null, 10, false ) );
		$this->assertTrue( apply_filters( 'dame_is_member_active', null, 20, false ) );
		$this->assertFalse( apply_filters( 'dame_is_member_active', null, 40, true ) );
		$this->assertFalse( apply_filters( 'dame_is_member_active', null, 0, true ) );
	}

	/**
	 * T5.2: Member mutations (save_post_adherent, transition_post_status, deleted_post) invalidate caches.
	 */
	public function test_invalidation_on_adherent_post_mutations(): void {
		$this->register_season( 42, 'Saison 2026/2027', 'saison-2026-2027' );
		update_option( 'dame_current_season_tag_id', 42 );

		$this->db->add_post( 101, 'adherent', 'publish' );
		$this->db->set_post_terms( 101, 'dame_saison_adhesion', array( 42 ) );
		$this->assertSame( array( 101 ), apply_filters( 'dame_active_member_ids', null, true ) );

		// Autosave and revision must NOT invalidate cache.
		$this->db->add_post( 102, 'adherent', 'publish' );
		$this->db->set_post_terms( 102, 'dame_saison_adhesion', array( 42 ) );
		WpContractState::$autosaves[102] = true;
		do_action( 'save_post_adherent', 102 );
		$this->assertSame( array( 101 ), apply_filters( 'dame_active_member_ids', null, true ) );

		WpContractState::$autosaves[102] = false;
		WpContractState::$revisions[102] = true;
		do_action( 'save_post_adherent', 102 );
		$this->assertSame( array( 101 ), apply_filters( 'dame_active_member_ids', null, true ) );

		// Real save invalidates cache.
		WpContractState::$revisions[102] = false;
		do_action( 'save_post_adherent', 102 );
		$this->assertSame( array( 101, 102 ), apply_filters( 'dame_active_member_ids', null, true ) );

		// Status transition publish -> draft invalidates cache.
		$this->db->posts_data[102]['post_status'] = 'draft';
		do_action( 'transition_post_status', 'draft', 'publish', new WP_Post( 102, 'adherent', 'draft' ) );
		$this->assertSame( array( 101 ), apply_filters( 'dame_active_member_ids', null, true ) );

		// Non-adherent deletion does not invalidate; adherent deletion does.
		unset( $this->db->posts_data[101] );
		do_action( 'deleted_post', 999, new WP_Post( 999, 'post', 'publish' ) );
		$this->assertSame( array( 101 ), apply_filters( 'dame_active_member_ids', null, true ) );

		do_action( 'deleted_post', 101, new WP_Post( 101, 'adherent', 'trash' ) );
		$this->assertSame( array(), apply_filters( 'dame_active_member_ids', null, true ) );
	}

	/**
	 * T5.3: Taxonomy term assignment/removal on dame_saison_adhesion and dame_group invalidates caches.
	 */
	public function test_invalidation_on_taxonomy_relationship_mutations(): void {
		$this->register_season( 42, 'Saison 2026/2027', 'saison-2026-2027' );
		$this->db->add_term( 8, 'Perfectionnement', 'perfectionnement', 'dame_group' );
		update_option( 'dame_current_season_tag_id', 42 );

		$this->db->add_post( 201, 'adherent', 'publish' );
		$this->assertSame( array(), apply_filters( 'dame_active_member_ids', null, true ) );

		// Assign season via set_object_terms.
		$this->db->set_post_terms( 201, 'dame_saison_adhesion', array( 42 ) );
		do_action( 'set_object_terms', 201, array( 42 ), array( 42 ), 'dame_saison_adhesion' );
		$this->assertSame( array( 201 ), apply_filters( 'dame_active_member_ids', null, true ) );

		// Assign group via set_object_terms.
		$this->db->set_post_terms( 201, 'dame_group', array( 8 ) );
		do_action( 'set_object_terms', 201, array( 8 ), array( 8 ), 'dame_group' );
		$map = apply_filters( 'dame_active_members_with_groups', null, true );
		$this->assertCount( 1, $map[201] );
		$this->assertSame( 'Perfectionnement', $map[201][0]['name'] );

		// Remove group relationship via deleted_term_relationships.
		$this->db->set_post_terms( 201, 'dame_group', array() );
		do_action( 'deleted_term_relationships', 201, array( 8 ), 'dame_group' );
		$map = apply_filters( 'dame_active_members_with_groups', null, true );
		$this->assertSame( array(), $map[201] );
	}

	/**
	 * T5.4 & T5.5: Group rename/deletion and current season option change invalidate caches immediately.
	 */
	public function test_invalidation_on_group_term_and_season_option_mutations(): void {
		$this->register_season( 41, 'Saison 2025/2026', 'saison-2025-2026' );
		$this->register_season( 42, 'Saison 2026/2027', 'saison-2026-2027' );
		$this->db->add_term( 9, 'Jeunes', 'jeunes', 'dame_group' );
		update_option( 'dame_current_season_tag_id', 41 );

		$this->db->add_post( 301, 'adherent', 'publish' );
		$this->db->set_post_terms( 301, 'dame_saison_adhesion', array( 41 ) );
		$this->db->set_post_terms( 301, 'dame_group', array( 9 ) );

		$this->db->add_post( 302, 'adherent', 'publish' );
		$this->db->set_post_terms( 302, 'dame_saison_adhesion', array( 42 ) );

		$map = apply_filters( 'dame_active_members_with_groups', null, true );
		$this->assertSame( 'Jeunes', $map[301][0]['name'] );

		// T5.4: Rename group -> edited_dame_group refreshes map immediately.
		$this->db->terms_data[9]['name'] = 'Jeunes Élite';
		$this->db->terms_data[9]['slug'] = 'jeunes-elite';
		do_action( 'edited_dame_group' );

		$map = apply_filters( 'dame_active_members_with_groups', null, true );
		$this->assertSame( 'Jeunes Élite', $map[301][0]['name'] );
		$this->assertSame( 'jeunes-elite', $map[301][0]['slug'] );

		// T5.4: Delete group -> delete_dame_group refreshes map immediately.
		unset( $this->db->terms_data[9] );
		do_action( 'delete_dame_group' );
		$map = apply_filters( 'dame_active_members_with_groups', null, true );
		$this->assertSame( array(), $map[301] );

		// T5.5: Switch current season option -> update_option_dame_current_season_tag_id refreshes active IDs.
		update_option( 'dame_current_season_tag_id', 42 );
		do_action( 'update_option_dame_current_season_tag_id' );
		$this->assertSame( array( 302 ), apply_filters( 'dame_active_member_ids', null, true ) );
	}
}
