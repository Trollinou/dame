<?php
/**
 * Unit tests for EventProfileService.
 *
 * @package DAME\Tests\Unit
 */

declare(strict_types=1);

namespace DAME\Tests\Unit;

use DAME\Services\Agenda\EventProfileService;
use PHPUnit\Framework\TestCase;

/**
 * Class EventProfileServiceTest.
 */
final class EventProfileServiceTest extends TestCase {

	/**
	 * Tests that step definitions cover all 10 lifecycle steps with expected flags.
	 */
	public function test_get_step_definitions(): void {
		$steps = EventProfileService::get_step_definitions();

		$this->assertCount( 10, $steps );
		$this->assertArrayHasKey( 'location', $steps );
		$this->assertArrayHasKey( 'helloasso', $steps );
		$this->assertArrayHasKey( 'piwigo', $steps );
		$this->assertArrayHasKey( 'recap_post', $steps );

		$this->assertFalse( $steps['location']['is_post_event'] );
		$this->assertTrue( $steps['piwigo']['is_post_event'] );
		$this->assertTrue( $steps['recap_post']['is_post_event'] );
	}

	/**
	 * Tests default profiles structure and key settings.
	 */
	public function test_get_default_profiles(): void {
		$defaults = EventProfileService::get_default_profiles();

		$this->assertSame(
			array( 'standard', 'stage', 'tournoi_interne', 'tournoi_open', 'festival' ),
			array_keys( $defaults )
		);

		$this->assertFalse( $defaults['standard']['is_promoted'] );
		$this->assertFalse( $defaults['standard']['show_in_tournaments_hub'] );
		$this->assertSame( 0, $defaults['standard']['preparation_horizon_days'] );

		$this->assertTrue( $defaults['festival']['is_promoted'] );
		$this->assertSame( 270, $defaults['festival']['preparation_horizon_days'] );
		$this->assertSame( 60, $defaults['festival']['default_banner_days_before'] );
		$this->assertSame( 180, $defaults['festival']['steps']['ffe']['days_before'] );
	}

	/**
	 * Tests sanitization, standard profile immutability, clamping and custom profile addition.
	 */
	public function test_sanitize_profiles(): void {
		$raw = array(
			'standard' => array(
				'slug'                     => 'standard',
				'label'                    => 'Courant',
				'is_promoted'              => true,
				'show_in_tournaments_hub'  => true,
				'preparation_horizon_days' => 99,
				'menu_grace_days_after'    => -5,
			),
			'Simultanee !' => array(
				'slug'                       => 'Simultanee !',
				'label'                      => "  <b>Simultanée</b>\nClub  ",
				'is_promoted'                => '1',
				'show_in_tournaments_hub'    => '',
				'preparation_horizon_days'   => -10,
				'default_banner_days_before' => '21',
				'menu_grace_days_after'      => '2',
				'steps'                      => array(
					'location'   => array(
						'enabled'     => '1',
						'days_before' => -4,
					),
					'recap_post' => array(
						'enabled'    => '1',
						'days_after' => '5',
					),
				),
			),
		);

		$sanitized = EventProfileService::sanitize_profiles( $raw );

		// Standard profile stays strictly non-promoted and keeps empty steps.
		$this->assertArrayHasKey( 'standard', $sanitized );
		$this->assertSame( 'Courant', $sanitized['standard']['label'] );
		$this->assertFalse( $sanitized['standard']['is_promoted'] );
		$this->assertFalse( $sanitized['standard']['show_in_tournaments_hub'] );
		$this->assertSame( 0, $sanitized['standard']['preparation_horizon_days'] );
		$this->assertSame( 0, $sanitized['standard']['menu_grace_days_after'] );
		$this->assertSame( array(), $sanitized['standard']['steps'] );

		// Custom profile slug, label, booleans, negative clamping and step offsets.
		$this->assertArrayHasKey( 'simultanee', $sanitized );
		$custom = $sanitized['simultanee'];
		$this->assertSame( 'simultanee', $custom['slug'] );
		$this->assertSame( 'Simultanée Club', $custom['label'] );
		$this->assertTrue( $custom['is_promoted'] );
		$this->assertFalse( $custom['show_in_tournaments_hub'] );
		$this->assertSame( 0, $custom['preparation_horizon_days'] );
		$this->assertSame( 21, $custom['default_banner_days_before'] );
		$this->assertSame( 2, $custom['menu_grace_days_after'] );

		$this->assertTrue( $custom['steps']['location']['enabled'] );
		$this->assertSame( 0, $custom['steps']['location']['days_before'] );
		$this->assertTrue( $custom['steps']['recap_post']['enabled'] );
		$this->assertSame( 5, $custom['steps']['recap_post']['days_after'] );
		$this->assertFalse( $custom['steps']['helloasso']['enabled'] );
	}
}
