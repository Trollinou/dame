<?php
/**
 * Unit tests for DynamicMenuService.
 *
 * @package DAME\Tests\Unit
 */

declare(strict_types=1);

namespace DAME\Tests\Unit;

use DAME\Services\Agenda\DynamicMenuService;
use PHPUnit\Framework\TestCase;

/**
 * Class DynamicMenuServiceTest.
 */
final class DynamicMenuServiceTest extends TestCase {

	/**
	 * Tests menu active window and J+1 extinction rules.
	 */
	public function test_is_event_active_for_menu(): void {
		// Default grace_days = 1 => active up to end_date, disappears on J+1.
		$this->assertTrue( DynamicMenuService::is_event_active_for_menu( '2026-05-15', '2026-05-17', 1, '2026-05-17' ) );
		$this->assertFalse( DynamicMenuService::is_event_active_for_menu( '2026-05-15', '2026-05-17', 1, '2026-05-18' ) );

		// Extended grace_days = 3 => stays active 2 extra days (through 2026-05-19), gone on 2026-05-20.
		$this->assertTrue( DynamicMenuService::is_event_active_for_menu( '2026-05-15', '2026-05-17', 3, '2026-05-19' ) );
		$this->assertFalse( DynamicMenuService::is_event_active_for_menu( '2026-05-15', '2026-05-17', 3, '2026-05-20' ) );

		// Single-day event without end_date.
		$this->assertTrue( DynamicMenuService::is_event_active_for_menu( '2026-05-15', '', 1, '2026-05-15' ) );
		$this->assertFalse( DynamicMenuService::is_event_active_for_menu( '2026-05-15', '', 1, '2026-05-16' ) );
	}

	/**
	 * Tests PWA menu merging, negative IDs, deduplication and include_agenda_items opt-in.
	 */
	public function test_merge_pwa_menu_items(): void {
		$base_items = array(
			array(
				'id'         => 10,
				'object_id'  => 500,
				'parent'     => 0,
				'title'      => 'Festival déjà présent',
				'menu_order' => 1,
				'modified'   => '2026-04-01T10:00:00+02:00',
			),
		);

		$active_events = array(
			// Already manually linked to page 500 -> should be deduplicated.
			array(
				'id'             => 101,
				'title'          => 'Festival déjà présent',
				'url'            => 'https://example.com/festival/',
				'target_type'    => 'wp_page',
				'target_post_id' => 500,
				'modified'       => '2026-04-01T10:00:00+02:00',
			),
			// New WP page event -> always included.
			array(
				'id'             => 102,
				'title'          => 'Open Régional',
				'url'            => 'https://example.com/open-regional/',
				'target_type'    => 'wp_page',
				'target_post_id' => 501,
				'modified'       => '2026-04-02T12:00:00+02:00',
			),
			// Agenda-only event -> only included when include_agenda_items = true.
			array(
				'id'             => 103,
				'title'          => 'Stage Pâques',
				'url'            => 'https://example.com/agenda/stage-paques/',
				'target_type'    => 'agenda_event',
				'target_post_id' => 103,
				'modified'       => '2026-04-03T14:00:00+02:00',
			),
		);

		// Legacy mode (include_agenda_items = false): only WP page 501 is appended.
		$legacy_merged = DynamicMenuService::merge_pwa_menu_items( $base_items, $active_events, 0, false );
		$this->assertCount( 2, $legacy_merged );
		$this->assertSame( 'page', $legacy_merged[0]['object_type'] );
		$this->assertFalse( $legacy_merged[0]['is_dynamic'] );
		$this->assertSame( -100102, $legacy_merged[1]['id'] );
		$this->assertSame( 501, $legacy_merged[1]['object_id'] );
		$this->assertSame( 'page', $legacy_merged[1]['object_type'] );
		$this->assertTrue( $legacy_merged[1]['is_dynamic'] );
		$this->assertSame( 2, $legacy_merged[1]['menu_order'] );

		// Modern mode (include_agenda_items = true): both WP page 501 and agenda event 103 are appended.
		$modern_merged = DynamicMenuService::merge_pwa_menu_items( $base_items, $active_events, 0, true );
		$this->assertCount( 3, $modern_merged );
		$this->assertSame( -100103, $modern_merged[2]['id'] );
		$this->assertSame( 103, $modern_merged[2]['object_id'] );
		$this->assertSame( 'dame_agenda', $modern_merged[2]['object_type'] );
		$this->assertTrue( $modern_merged[2]['is_dynamic'] );
		$this->assertSame( 3, $modern_merged[2]['menu_order'] );
	}

	/**
	 * Tests sports season key calculation from start date.
	 */
	public function test_compute_season_key_for_date(): void {
		$this->assertSame( '2026-2027', DynamicMenuService::compute_season_key_for_date( '2026-09-01' ) );
		$this->assertSame( '2026-2027', DynamicMenuService::compute_season_key_for_date( '2027-05-15' ) );
		$this->assertSame( '2025-2026', DynamicMenuService::compute_season_key_for_date( '2026-08-31' ) );
		$this->assertSame( '', DynamicMenuService::compute_season_key_for_date( 'invalid' ) );
	}
}
