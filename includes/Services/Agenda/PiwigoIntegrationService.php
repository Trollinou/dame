<?php
/**
 * Piwigo & EG Media Integration Service for Agenda Events.
 *
 * @package DAME\Services\Agenda
 */

declare(strict_types=1);

namespace DAME\Services\Agenda;

use WP_Block_Type_Registry;
use WP_Error;

/**
 * Provides decoupled integration with eg-media (Piwigo albums, viewer rendering, recap post blocks).
 */
class PiwigoIntegrationService {

	/**
	 * WordPress option name for seasonal Piwigo/Album mappings.
	 */
	public const OPTION_NAME = 'dame_event_piwigo_settings';

	/**
	 * Registers frontend preloading filter for eg-media/viewer on singular agenda pages.
	 */
	public function init(): void {
		add_filter( 'eg_media_should_enqueue_viewer', array( $this, 'should_enqueue_viewer_on_agenda' ) );
	}

	/**
	 * Requests eg-media to preload viewer assets in head on singular agenda events with a linked Piwigo album.
	 *
	 * @param bool $should_enqueue Current filter value.
	 * @return bool
	 */
	public function should_enqueue_viewer_on_agenda( bool $should_enqueue ): bool {
		if ( $should_enqueue ) {
			return true;
		}

		if ( ! is_singular( 'dame_agenda' ) ) {
			return false;
		}

		$post_id = (int) get_queried_object_id();
		if ( $post_id <= 0 ) {
			return false;
		}

		return (int) get_post_meta( $post_id, '_dame_piwigo_album_id', true ) > 0;
	}

	/**
	 * Detects non-fatally whether eg-media and Piwigo integration are available.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		if ( ! class_exists( WP_Block_Type_Registry::class ) ) {
			return false;
		}

		$block_registered = WP_Block_Type_Registry::get_instance()->is_registered( 'eg-media/viewer' );
		if ( ! $block_registered ) {
			return false;
		}

		return (bool) apply_filters( 'eg_media_is_piwigo_ready', false );
	}

	/**
	 * Retrieves seasonal Piwigo & eg_media_album settings.
	 *
	 * @return array{piwigo_parent_album_id: int, season_eg_album_id: int}
	 */
	public function get_settings(): array {
		$raw = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		return array(
			'piwigo_parent_album_id' => max( 0, (int) ( $raw['piwigo_parent_album_id'] ?? 0 ) ),
			'season_eg_album_id'     => max( 0, (int) ( $raw['season_eg_album_id'] ?? 0 ) ),
		);
	}

	/**
	 * Saves seasonal Piwigo & eg_media_album settings with autoload disabled.
	 *
	 * @param array<string, mixed> $raw_settings Raw settings input.
	 * @return bool
	 */
	public function save_settings( array $raw_settings ): bool {
		$clean = array(
			'piwigo_parent_album_id' => max( 0, (int) ( $raw_settings['piwigo_parent_album_id'] ?? 0 ) ),
			'season_eg_album_id'     => max( 0, (int) ( $raw_settings['season_eg_album_id'] ?? 0 ) ),
		);

		return (bool) update_option( self::OPTION_NAME, $clean, false );
	}

	/**
	 * Retrieves Piwigo albums via the eg-media public filter facade.
	 *
	 * @param bool $force_refresh Force cache refresh.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_albums( bool $force_refresh = false ): array {
		$albums = apply_filters( 'eg_media_get_piwigo_albums', array(), $force_refresh );
		return is_array( $albums ) ? $albums : array();
	}

	/**
	 * Retrieves summary metadata for a single Piwigo album.
	 *
	 * @param int  $album_id      Piwigo album ID.
	 * @param bool $force_refresh Force cache refresh.
	 * @return array{id: int, name: string, nb_images: int, cover_url: string, status: string}|null
	 */
	public function get_album_summary( int $album_id, bool $force_refresh = false ): ?array {
		if ( $album_id <= 0 ) {
			return null;
		}

		$summary = apply_filters( 'eg_media_get_album_summary', null, $album_id, $force_refresh );
		if ( ! is_array( $summary ) || ! isset( $summary['id'] ) ) {
			return null;
		}

		return array(
			'id'        => (int) $summary['id'],
			'name'      => (string) ( $summary['name'] ?? '' ),
			'nb_images' => (int) ( $summary['nb_images'] ?? 0 ),
			'cover_url' => (string) ( $summary['cover_url'] ?? '' ),
			'status'    => (string) ( $summary['status'] ?? 'public' ),
		);
	}

	/**
	 * Purges eg-media cache for a Piwigo album.
	 *
	 * @param int $album_id Piwigo album ID.
	 */
	public function clear_album_cache( int $album_id ): void {
		if ( $album_id > 0 ) {
			do_action( 'eg_media_clear_album_cache', $album_id );
		}
	}

	/**
	 * Creates a Piwigo album via eg-media facade.
	 *
	 * @param string   $name      Album title.
	 * @param int|null $parent_id Optional parent album ID.
	 * @return int|WP_Error Created album ID or WP_Error on failure.
	 */
	public function create_album( string $name, ?int $parent_id = null ): int|WP_Error {
		$default = new WP_Error(
			'dame_eg_media_unavailable',
			__( 'Le plugin EG Media Manager ou l\'API Piwigo n\'est pas disponible.', 'dame' )
		);

		$result = apply_filters( 'eg_media_create_piwigo_album', $default, $name, $parent_id );
		if ( is_int( $result ) && $result > 0 ) {
			return $result;
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $default;
	}

	/**
	 * Attaches a Piwigo album to the configured seasonal eg_media_album post.
	 *
	 * @param int    $piwigo_album_id Piwigo album ID.
	 * @param string $album_name      Display name of the gallery.
	 */
	public function attach_to_season_album( int $piwigo_album_id, string $album_name = '' ): void {
		if ( $piwigo_album_id <= 0 ) {
			return;
		}

		$settings           = $this->get_settings();
		$season_eg_album_id = $settings['season_eg_album_id'];
		if ( $season_eg_album_id <= 0 ) {
			return;
		}

		do_action( 'eg_media_attach_piwigo_to_album', $season_eg_album_id, $piwigo_album_id, $album_name, 'date_asc' );
	}

	/**
	 * Programmatically renders the eg-media/viewer block for a Piwigo album.
	 *
	 * @param int    $album_id Piwigo album ID.
	 * @param string $source   Gallery source ('piwigo' or 'local').
	 * @param string $layout   Viewer layout ('justified' or 'viewer').
	 * @return string
	 */
	public function render_viewer( int $album_id, string $source = 'piwigo', string $layout = 'justified' ): string {
		if ( $album_id <= 0 ) {
			return '';
		}

		$valid_source = in_array( $source, array( 'piwigo', 'local' ), true ) ? $source : 'piwigo';
		$valid_layout = in_array( $layout, array( 'justified', 'viewer' ), true ) ? $layout : 'justified';

		$html = apply_filters(
			'eg_media_render_viewer',
			'',
			array(
				'galleryId'     => $album_id,
				'gallerySource' => $valid_source,
				'layout'        => $valid_layout,
				'sortBy'        => 'date',
				'sortOrder'     => 'ASC',
			)
		);

		return is_string( $html ) ? $html : '';
	}

	/**
	 * Builds Gutenberg block markup for the 1-click recap article draft.
	 *
	 * @param string $event_title     Event title.
	 * @param string $date_label      Formatted date label.
	 * @param string $place           Formatted venue/city label.
	 * @param string $canonical_url   Event canonical URL.
	 * @param int    $piwigo_album_id Linked Piwigo album ID (0 if none).
	 * @param string $piwigo_layout   Preferred viewer layout ('justified' or 'viewer').
	 * @return string
	 */
	public static function build_recap_gutenberg_content(
		string $event_title,
		string $date_label,
		string $place,
		string $canonical_url,
		int $piwigo_album_id,
		string $piwigo_layout = 'justified'
	): string {
		$intro_parts = array();
		if ( '' !== $date_label ) {
			$intro_parts[] = $date_label;
		}
		if ( '' !== $place ) {
			$intro_parts[] = $place;
		}
		$context_suffix = ! empty( $intro_parts ) ? ' (' . implode( ' — ', $intro_parts ) . ')' : '';

		$intro_text = sprintf(
			/* translators: 1: Event title, 2: Event date and place context */
			__( 'Retour en images et résultats sur %1$s%2$s.', 'dame' ),
			$event_title,
			$context_suffix
		);

		$blocks = array(
			"<!-- wp:paragraph -->\n<p>" . self::escape_html_text( $intro_text ) . "</p>\n<!-- /wp:paragraph -->",
		);

		if ( '' !== $canonical_url ) {
			$btn_label = __( 'Revoir les informations de l\'événement', 'dame' );
			$blocks[]  = sprintf(
				"<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\" href=\"%1\$s\">%2\$s</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->",
				self::escape_url_text( $canonical_url ),
				self::escape_html_text( $btn_label )
			);
		}

		if ( $piwigo_album_id > 0 ) {
			$layout = in_array( $piwigo_layout, array( 'justified', 'viewer' ), true ) ? $piwigo_layout : 'justified';
			$attrs  = wp_json_encode(
				array(
					'galleryId'     => $piwigo_album_id,
					'gallerySource' => 'piwigo',
					'layout'        => $layout,
					'sortBy'        => 'date',
					'sortOrder'     => 'ASC',
				)
			);

			if ( is_string( $attrs ) ) {
				$blocks[] = '<!-- wp:eg-media/viewer ' . $attrs . ' /-->';
			}
		}

		return implode( "\n\n", $blocks );
	}

	/**
	 * Recursively extracts the first Piwigo galleryId from parsed Gutenberg blocks.
	 *
	 * @param array<int|string, array<string, mixed>> $blocks Parsed Gutenberg blocks array.
	 * @return int Piwigo album ID or 0 if not found.
	 */
	public static function extract_piwigo_album_id_from_blocks( array $blocks ): int {
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			if (
				'eg-media/viewer' === ( $block['blockName'] ?? '' ) &&
				is_array( $block['attrs'] ?? null ) &&
				'piwigo' === ( $block['attrs']['gallerySource'] ?? '' ) &&
				! empty( $block['attrs']['galleryId'] )
			) {
				return max( 0, (int) $block['attrs']['galleryId'] );
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$nested = self::extract_piwigo_album_id_from_blocks( $block['innerBlocks'] );
				if ( $nested > 0 ) {
					return $nested;
				}
			}
		}

		return 0;
	}

	/**
	 * Escapes HTML text safely without requiring full WordPress bootstrap.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private static function escape_html_text( string $text ): string {
		if ( function_exists( 'esc_html' ) ) {
			return esc_html( $text );
		}
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Escapes URLs safely without requiring full WordPress bootstrap.
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	private static function escape_url_text( string $url ): string {
		if ( function_exists( 'esc_url' ) ) {
			return esc_url( $url );
		}
		return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
	}
}
