<?php
/**
 * Unit tests for EventResolver pure helpers and HelloAsso URL fallback.
 *
 * @package DAME\Tests\Unit
 */

declare(strict_types=1);

namespace DAME\Tests\Unit;

use DAME\Services\Agenda\EventResolver;
use DAME\Services\HelloAsso\Synchronizer;
use PHPUnit\Framework\TestCase;

/**
 * Class EventResolverTest.
 */
final class EventResolverTest extends TestCase {

	/**
	 * Tests event completion date logic (before, same day, J+1, single day without end_date).
	 */
	public function test_is_date_finished(): void {
		// Multi-day event.
		$this->assertFalse( EventResolver::is_date_finished( '2026-05-10', '2026-05-12', '2026-05-09' ) );
		$this->assertFalse( EventResolver::is_date_finished( '2026-05-10', '2026-05-12', '2026-05-12' ) );
		$this->assertTrue( EventResolver::is_date_finished( '2026-05-10', '2026-05-12', '2026-05-13' ) );

		// Single-day event without explicit end_date falls back to start_date.
		$this->assertFalse( EventResolver::is_date_finished( '2026-05-10', '', '2026-05-10' ) );
		$this->assertTrue( EventResolver::is_date_finished( '2026-05-10', '', '2026-05-11' ) );

		// Empty dates are never considered finished.
		$this->assertFalse( EventResolver::is_date_finished( '', '', '2026-05-11' ) );
	}

	/**
	 * Tests campaign registration availability based on state, URL and event completion.
	 */
	public function test_is_campaign_registration_open(): void {
		$public_campaign = array(
			'public_url' => 'https://www.helloasso.com/associations/club/evenements/open',
			'ha_state'   => 'Public',
		);

		$this->assertTrue( EventResolver::is_campaign_registration_open( $public_campaign, false ) );
		$this->assertFalse( EventResolver::is_campaign_registration_open( $public_campaign, true ) );
		$this->assertFalse( EventResolver::is_campaign_registration_open( null, false ) );

		$draft_campaign = array(
			'public_url' => 'https://www.helloasso.com/associations/club/evenements/open',
			'ha_state'   => 'Draft',
		);
		$this->assertFalse( EventResolver::is_campaign_registration_open( $draft_campaign, false ) );

		$private_campaign = array(
			'public_url' => 'https://www.helloasso.com/associations/club/evenements/open',
			'ha_state'   => 'Private',
		);
		$this->assertFalse( EventResolver::is_campaign_registration_open( $private_campaign, false ) );

		$missing_url = array(
			'public_url' => '',
			'ha_state'   => 'Public',
		);
		$this->assertFalse( EventResolver::is_campaign_registration_open( $missing_url, false ) );
	}

	/**
	 * Tests HelloAsso public URL fallback builder across form types.
	 */
	public function test_build_fallback_public_url(): void {
		$this->assertSame(
			'https://www.helloasso.com/associations/echiquier-ledonien/evenements/open-jura-2026',
			Synchronizer::build_fallback_public_url( 'echiquier-ledonien', 'Event', 'open-jura-2026' )
		);
		$this->assertSame(
			'https://www.helloasso.com/associations/echiquier-ledonien/adhesions/saison-2026',
			Synchronizer::build_fallback_public_url( 'echiquier-ledonien', 'Membership', 'saison-2026' )
		);
		$this->assertSame(
			'https://www.helloasso.com/associations/echiquier-ledonien/formulaires/don-club',
			Synchronizer::build_fallback_public_url( 'echiquier-ledonien', 'Donation', 'don-club' )
		);
		$this->assertSame(
			'https://www.helloasso.com/associations/echiquier-ledonien/collectes/festival',
			Synchronizer::build_fallback_public_url( 'echiquier-ledonien', 'CrowdFunding', 'festival' )
		);
		$this->assertSame(
			'https://www.helloasso.com/associations/echiquier-ledonien/boutiques/maillots',
			Synchronizer::build_fallback_public_url( 'echiquier-ledonien', 'Shop', 'maillots' )
		);
		$this->assertSame(
			'https://www.helloasso.com/associations/echiquier-ledonien/paiements/inscription',
			Synchronizer::build_fallback_public_url( 'echiquier-ledonien', 'PaymentForm', 'inscription' )
		);
		$this->assertSame( '', Synchronizer::build_fallback_public_url( '', 'Event', 'open' ) );
		$this->assertSame( '', Synchronizer::build_fallback_public_url( 'club', 'Event', '' ) );
	}
}
