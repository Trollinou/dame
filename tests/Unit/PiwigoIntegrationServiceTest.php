<?php
/**
 * Unit tests for PiwigoIntegrationService pure helpers.
 *
 * @package DAME\Tests\Unit
 */

declare(strict_types=1);

namespace DAME\Tests\Unit;

use DAME\Services\Agenda\PiwigoIntegrationService;
use PHPUnit\Framework\TestCase;

/**
 * Class PiwigoIntegrationServiceTest.
 */
final class PiwigoIntegrationServiceTest extends TestCase {

	/**
	 * Tests Gutenberg recap post markup generation with and without Piwigo viewer block.
	 */
	public function test_build_recap_gutenberg_content(): void {
		$with_album = PiwigoIntegrationService::build_recap_gutenberg_content(
			'Open du Jura',
			'Du 15/05/2026 au 17/05/2026',
			'Lons-le-Saunier',
			'https://example.com/open-jura/',
			42,
			'justified'
		);

		$this->assertStringContainsString( '<!-- wp:paragraph -->', $with_album );
		$this->assertStringContainsString( 'Open du Jura (Du 15/05/2026 au 17/05/2026 — Lons-le-Saunier)', $with_album );
		$this->assertStringContainsString( 'https://example.com/open-jura/', $with_album );
		$this->assertStringContainsString( '<!-- wp:eg-media/viewer {"galleryId":42,"gallerySource":"piwigo","layout":"justified","sortBy":"date","sortOrder":"ASC"} /-->', $with_album );

		$without_album = PiwigoIntegrationService::build_recap_gutenberg_content(
			'Tournoi Interne',
			'10/06/2026',
			'',
			'',
			0
		);

		$this->assertStringNotContainsString( 'eg-media/viewer', $without_album );
		$this->assertStringNotContainsString( 'wp:button', $without_album );
	}

	/**
	 * Tests recursive extraction of Piwigo galleryId from parsed Gutenberg blocks.
	 */
	public function test_extract_piwigo_album_id_from_blocks(): void {
		$blocks = array(
			array(
				'blockName'   => 'core/paragraph',
				'attrs'       => array(),
				'innerBlocks' => array(),
			),
			array(
				'blockName'   => 'core/group',
				'attrs'       => array(),
				'innerBlocks' => array(
					array(
						'blockName'   => 'eg-media/viewer',
						'attrs'       => array(
							'galleryId'     => 15,
							'gallerySource' => 'local',
						),
						'innerBlocks' => array(),
					),
					array(
						'blockName'   => 'eg-media/viewer',
						'attrs'       => array(
							'galleryId'     => 99,
							'gallerySource' => 'piwigo',
						),
						'innerBlocks' => array(),
					),
				),
			),
		);

		$this->assertSame( 99, PiwigoIntegrationService::extract_piwigo_album_id_from_blocks( $blocks ) );
		$this->assertSame( 0, PiwigoIntegrationService::extract_piwigo_album_id_from_blocks( array() ) );
	}
}
