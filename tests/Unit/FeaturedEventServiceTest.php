<?php
/**
 * Unit tests for FeaturedEventService and FeaturedEventDTO.
 *
 * @package DAME\Tests\Unit
 */

declare(strict_types=1);

namespace DAME\Tests\Unit;

use DAME\DTO\FeaturedEventDTO;
use DAME\Services\Agenda\FeaturedEventService;
use PHPUnit\Framework\TestCase;

/**
 * Class FeaturedEventServiceTest.
 */
final class FeaturedEventServiceTest extends TestCase {

	/**
	 * Tests effective featured window calculation with defaults and explicit overrides.
	 */
	public function test_compute_effective_window(): void {
		// Automatic calculation from start_date - default_days_before, end_date fallback.
		$window = FeaturedEventService::compute_effective_window( '2026-05-15', '2026-05-17', '', '', 30 );
		$this->assertSame( '2026-04-15', $window['start'] );
		$this->assertSame( '2026-05-17', $window['end'] );

		// Single day event (empty end_date falls back to start_date).
		$single_day = FeaturedEventService::compute_effective_window( '2026-06-01', '', '', '', 15 );
		$this->assertSame( '2026-05-17', $single_day['start'] );
		$this->assertSame( '2026-06-01', $single_day['end'] );

		// Explicit overrides take precedence.
		$override = FeaturedEventService::compute_effective_window( '2026-05-15', '2026-05-17', '2026-03-01', '2026-05-16', 30 );
		$this->assertSame( '2026-03-01', $override['start'] );
		$this->assertSame( '2026-05-16', $override['end'] );
	}

	/**
	 * Tests inclusive window membership and J+1 extinction.
	 */
	public function test_is_within_window(): void {
		$this->assertFalse( FeaturedEventService::is_within_window( '2026-04-14', '2026-04-15', '2026-05-17' ) );
		$this->assertTrue( FeaturedEventService::is_within_window( '2026-04-15', '2026-04-15', '2026-05-17' ) );
		$this->assertTrue( FeaturedEventService::is_within_window( '2026-05-17', '2026-04-15', '2026-05-17' ) );
		$this->assertFalse( FeaturedEventService::is_within_window( '2026-05-18', '2026-04-15', '2026-05-17' ) );
		$this->assertFalse( FeaturedEventService::is_within_window( '2026-05-01', '', '2026-05-17' ) );
	}

	/**
	 * Tests FeaturedEventDTO serialization shape matching DameFeaturedEventItem.
	 */
	public function test_featured_event_dto_to_array(): void {
		$dto = new FeaturedEventDTO(
			id: 42,
			title: 'Open du Jura',
			profile: 'tournoi_open',
			start_date: '2026-05-15',
			end_date: '2026-05-17',
			banner_url: 'https://example.com/banner.jpg',
			banner_alt: 'Open du Jura — Du 15/05/2026 au 17/05/2026',
			banner_width: 1200,
			banner_height: 628,
			target_url: 'https://example.com/open-jura/',
			target_type: 'wp_page',
			target_post_id: 99,
			helloasso_url: 'https://www.helloasso.com/associations/club/evenements/open-jura',
			registration_open: true,
		);

		$this->assertSame(
			array(
				'id'                => 42,
				'title'             => 'Open du Jura',
				'profile'           => 'tournoi_open',
				'start_date'        => '2026-05-15',
				'end_date'          => '2026-05-17',
				'banner_url'        => 'https://example.com/banner.jpg',
				'banner_alt'        => 'Open du Jura — Du 15/05/2026 au 17/05/2026',
				'banner_width'      => 1200,
				'banner_height'     => 628,
				'target_url'        => 'https://example.com/open-jura/',
				'target_type'       => 'wp_page',
				'target_post_id'    => 99,
				'helloasso_url'     => 'https://www.helloasso.com/associations/club/evenements/open-jura',
				'registration_open' => true,
			),
			$dto->to_array()
		);
	}
}
