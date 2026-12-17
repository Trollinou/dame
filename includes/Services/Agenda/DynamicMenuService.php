<?php
/**
 * Dynamic Menu & Tournaments Hub Service.
 *
 * @package DAME\Services\Agenda
 */

declare(strict_types=1);

namespace DAME\Services\Agenda;

use DateTimeImmutable;
use Exception;
use WP_Post;
use WP_Query;

/**
 * Automates dynamic WordPress & PWA navigation menu injection and powers the Tournaments Hub.
 */
class DynamicMenuService {

	/**
	 * WordPress option name for dynamic menu parent mappings.
	 */
	public const OPTION_NAME = 'dame_event_menu_settings';

	/**
	 * Event profile service.
	 *
	 * @var EventProfileService
	 */
	private EventProfileService $profile_service;

	/**
	 * Event resolver service.
	 *
	 * @var EventResolver
	 */
	private EventResolver $event_resolver;

	/**
	 * Constructor.
	 *
	 * @param EventProfileService|null $profile_service Optional profile service.
	 * @param EventResolver|null       $event_resolver  Optional event resolver.
	 */
	public function __construct(
		?EventProfileService $profile_service = null,
		?EventResolver $event_resolver = null
	) {
		$this->profile_service = $profile_service ?? new EventProfileService();
		$this->event_resolver  = $event_resolver ?? new EventResolver();
	}

	/**
	 * Registers navigation menu hooks and cache invalidation listeners.
	 */
	public function init(): void {
		if ( ! is_admin() ) {
			add_filter( 'wp_nav_menu_objects', array( $this, 'inject_wp_nav_menu_objects' ), 10, 2 );
		}

		add_action( 'save_post_dame_agenda', array( $this, 'invalidate_cache' ) );
		add_action( 'save_post_page', array( $this, 'invalidate_cache' ) );
		add_action( 'deleted_post', array( $this, 'invalidate_cache' ) );
		add_action( 'update_option_' . EventProfileService::OPTION_NAME, array( $this, 'invalidate_cache' ) );
		add_action( 'update_option_' . self::OPTION_NAME, array( $this, 'invalidate_cache' ) );
	}

	/**
	 * Determines whether an event remains active in navigation menus for a reference date.
	 *
	 * With default grace_days = 1, the event stays visible through end_date and disappears on J+1.
	 *
	 * @param string $start_date Event start date (Y-m-d).
	 * @param string $end_date   Event end date (Y-m-d).
	 * @param int    $grace_days Menu grace period in days after end_date.
	 * @param string $today      Reference date (Y-m-d).
	 * @return bool
	 */
	public static function is_event_active_for_menu(
		string $start_date,
		string $end_date,
		int $grace_days,
		string $today
	): bool {
		$effective_end = '' !== $end_date ? $end_date : $start_date;
		if ( '' === $effective_end ) {
			return false;
		}

		if ( $grace_days <= 1 ) {
			return $today <= $effective_end;
		}

		try {
			$end_dt   = new DateTimeImmutable( $effective_end );
			$limit_dt = $end_dt->modify( '+' . ( $grace_days - 1 ) . ' days' );
			return $today <= $limit_dt->format( 'Y-m-d' );
		} catch ( Exception $e ) {
			unset( $e );
			return $today <= $effective_end;
		}
	}

	/**
	 * Merges active dynamic events into the manual PWA menu items with deduplication and opt-in compatibility.
	 *
	 * @param array<int, array<string, mixed>> $base_items           Existing Menu_PWA items.
	 * @param array<int, array<string, mixed>> $active_events        Active menu event payloads.
	 * @param int                              $parent_id            Parent menu item ID (0 for root).
	 * @param bool                             $include_agenda_items Whether to include agenda_event items without WP page.
	 * @return array<int, array<string, mixed>>
	 */
	public static function merge_pwa_menu_items(
		array $base_items,
		array $active_events,
		int $parent_id,
		bool $include_agenda_items = false
	): array {
		$merged         = array();
		$existing_keys  = array();
		$max_menu_order = 0;

		foreach ( $base_items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$object_type = (string) ( $item['object_type'] ?? 'page' );
			$object_id   = (int) ( $item['object_id'] ?? 0 );
			$menu_order  = (int) ( $item['menu_order'] ?? 0 );

			$item['object_type'] = $object_type;
			$item['is_dynamic']  = ! empty( $item['is_dynamic'] );

			if ( $object_id > 0 ) {
				$existing_keys[ $object_type . ':' . $object_id ] = true;
			}
			if ( $menu_order > $max_menu_order ) {
				$max_menu_order = $menu_order;
			}

			$merged[] = $item;
		}

		$next_order = $max_menu_order + 1;

		foreach ( $active_events as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}

			$event_id       = (int) ( $event['id'] ?? 0 );
			$target_type    = (string) ( $event['target_type'] ?? 'agenda_event' );
			$target_post_id = (int) ( $event['target_post_id'] ?? $event_id );

			if ( $event_id <= 0 ) {
				continue;
			}

			if ( 'wp_page' === $target_type ) {
				$object_type = 'page';
				$object_id   = $target_post_id;
			} else {
				if ( ! $include_agenda_items ) {
					continue;
				}
				$object_type = 'dame_agenda';
				$object_id   = $event_id;
			}

			$dedup_key = $object_type . ':' . $object_id;
			if ( isset( $existing_keys[ $dedup_key ] ) ) {
				continue;
			}

			$existing_keys[ $dedup_key ] = true;

			$merged[] = array(
				'id'          => -100000 - $event_id,
				'object_id'   => $object_id,
				'parent'      => $parent_id,
				'title'       => (string) ( $event['title'] ?? '' ),
				'menu_order'  => $next_order,
				'modified'    => (string) ( $event['modified'] ?? '' ),
				'object_type' => $object_type,
				'url'         => (string) ( $event['url'] ?? '' ),
				'is_dynamic'  => true,
			);

			++$next_order;
		}

		return $merged;
	}

	/**
	 * Computes the sports season label (e.g. "2026-2027") for a Y-m-d event start date.
	 *
	 * @param string $start_date Start date (Y-m-d).
	 * @return string
	 */
	public static function compute_season_key_for_date( string $start_date ): string {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-\d{2}$/', $start_date, $matches ) ) {
			return '';
		}

		$year  = (int) $matches[1];
		$month = (int) $matches[2];
		$start = ( $month >= 9 ) ? $year : $year - 1;

		return sprintf( '%d-%d', $start, $start + 1 );
	}

	/**
	 * Retrieves dynamic menu settings.
	 *
	 * @return array{wp_parent_menu_item_id: int, pwa_parent_menu_item_id: int}
	 */
	public function get_settings(): array {
		$raw = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		return array(
			'wp_parent_menu_item_id'  => max( 0, (int) ( $raw['wp_parent_menu_item_id'] ?? 0 ) ),
			'pwa_parent_menu_item_id' => max( 0, (int) ( $raw['pwa_parent_menu_item_id'] ?? 0 ) ),
		);
	}

	/**
	 * Saves dynamic menu settings with autoload disabled.
	 *
	 * @param array<string, mixed> $raw_settings Raw settings input.
	 * @return bool
	 */
	public function save_settings( array $raw_settings ): bool {
		$clean = array(
			'wp_parent_menu_item_id'  => max( 0, (int) ( $raw_settings['wp_parent_menu_item_id'] ?? 0 ) ),
			'pwa_parent_menu_item_id' => max( 0, (int) ( $raw_settings['pwa_parent_menu_item_id'] ?? 0 ) ),
		);

		$updated = update_option( self::OPTION_NAME, $clean, false );
		$this->invalidate_cache();

		return (bool) $updated;
	}

	/**
	 * Retrieves active events eligible for dynamic navigation menus.
	 *
	 * @param string|null $today Optional reference date (Y-m-d).
	 * @return array<int, array<string, mixed>>
	 */
	public function get_active_menu_events( ?string $today = null ): array {
		$now       = current_datetime();
		$today_str = $today ?? $now->format( 'Y-m-d' );
		$cache_key = 'active_menu_events_' . $today_str;

		$cached = wp_cache_get( $cache_key, 'dame_agenda' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$query = new WP_Query(
			array(
				'post_type'      => 'dame_agenda',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sorting ready events by start date.
				'meta_key'       => '_dame_start_date',
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only events explicitly marked ready for listing.
				'meta_query'     => array(
					array(
						'key'     => '_dame_event_ready_for_listing',
						'value'   => '1',
						'compare' => '=',
					),
				),
			)
		);

		$events = array();
		if ( is_array( $query->posts ) ) {
			foreach ( $query->posts as $raw_id ) {
				if ( ! is_numeric( $raw_id ) ) {
					continue;
				}

				$event_id     = (int) $raw_id;
				$profile_slug = (string) get_post_meta( $event_id, '_dame_event_profile', true );
				$profile      = $this->profile_service->get_profile( $profile_slug );

				if ( empty( $profile['show_in_tournaments_hub'] ) ) {
					continue;
				}

				$start_date = (string) get_post_meta( $event_id, '_dame_start_date', true );
				$end_date   = (string) get_post_meta( $event_id, '_dame_end_date', true );
				$grace_days = max( 0, (int) ( $profile['menu_grace_days_after'] ?? 1 ) );

				if ( ! self::is_event_active_for_menu( $start_date, $end_date, $grace_days, $today_str ) ) {
					continue;
				}

				$target   = $this->event_resolver->get_canonical_target( $event_id );
				$modified = (string) get_post_modified_time( 'c', false, $target['target_post_id'] );

				$events[] = array(
					'id'             => $event_id,
					'title'          => (string) get_the_title( $event_id ),
					'start_date'     => $start_date,
					'end_date'       => '' !== $end_date ? $end_date : $start_date,
					'url'            => $target['url'],
					'target_type'    => $target['target_type'],
					'target_post_id' => $target['target_post_id'],
					'modified'       => $modified,
				);
			}
		}

		$midnight = $now->modify( 'tomorrow midnight' );
		$ttl      = max( 60, $midnight->getTimestamp() - $now->getTimestamp() );
		wp_cache_set( $cache_key, $events, 'dame_agenda', $ttl );

		return $events;
	}

	/**
	 * Injects dynamic active events into the configured WordPress parent menu item.
	 *
	 * @param array<int, WP_Post> $sorted_menu_items Sorted menu item objects.
	 * @param \stdClass           $args              Menu rendering arguments.
	 * @return array<int, WP_Post>
	 */
	public function inject_wp_nav_menu_objects( array $sorted_menu_items, \stdClass $args ): array {
		unset( $args );

		$settings  = $this->get_settings();
		$parent_id = $settings['wp_parent_menu_item_id'];
		if ( $parent_id <= 0 ) {
			return $sorted_menu_items;
		}

		$has_parent    = false;
		$existing_urls = array();
		$max_order     = 0;

		foreach ( $sorted_menu_items as $menu_item ) {
			$item_db_id = (int) ( $menu_item->db_id ?? $menu_item->ID );
			if ( $item_db_id === $parent_id ) {
				$has_parent = true;
			}
			if ( ! empty( $menu_item->url ) && is_string( $menu_item->url ) ) {
				$existing_urls[ untrailingslashit( $menu_item->url ) ] = true;
			}
			if ( (int) $menu_item->menu_order > $max_order ) {
				$max_order = (int) $menu_item->menu_order;
			}
		}

		if ( ! $has_parent ) {
			return $sorted_menu_items;
		}

		$active_events = $this->get_active_menu_events();
		if ( empty( $active_events ) ) {
			return $sorted_menu_items;
		}

		$order = $max_order + 1;

		foreach ( $active_events as $event ) {
			$event_id  = (int) $event['id'];
			$event_url = (string) $event['url'];
			if ( '' === $event_url ) {
				continue;
			}

			$normalized_url = untrailingslashit( $event_url );
			if ( isset( $existing_urls[ $normalized_url ] ) ) {
				continue;
			}
			$existing_urls[ $normalized_url ] = true;

			$virtual_id = -100000 - $event_id;
			$raw_post   = (object) array(
				'ID'                    => $virtual_id,
				'post_author'           => '0',
				'post_date'             => '0000-00-00 00:00:00',
				'post_date_gmt'         => '0000-00-00 00:00:00',
				'post_content'          => '',
				'post_title'            => (string) $event['title'],
				'post_excerpt'          => '',
				'post_status'           => 'publish',
				'comment_status'        => 'closed',
				'ping_status'           => 'closed',
				'post_password'         => '',
				'post_name'             => 'dame-event-' . $event_id,
				'to_ping'               => '',
				'pinged'                => '',
				'post_modified'         => '0000-00-00 00:00:00',
				'post_modified_gmt'     => '0000-00-00 00:00:00',
				'post_content_filtered' => '',
				'post_parent'           => 0,
				'guid'                  => $event_url,
				'menu_order'            => $order,
				'post_type'             => 'nav_menu_item',
				'post_mime_type'        => '',
				'comment_count'         => '0',
				'filter'                => 'raw',
				'db_id'                 => $virtual_id,
				'menu_item_parent'      => (string) $parent_id,
				'object_id'             => (string) $event['target_post_id'],
				'object'                => 'custom',
				'type'                  => 'custom',
				'type_label'            => __( 'Événement DAME', 'dame' ),
				'title'                 => (string) $event['title'],
				'url'                   => $event_url,
				'target'                => '',
				'attr_title'            => '',
				'description'           => '',
				'classes'               => array( 'menu-item', 'menu-item-type-custom', 'dame-dynamic-event-item' ),
				'xfn'                   => '',
				'current'               => false,
				'current_item_ancestor' => false,
				'current_item_parent'   => false,
			);

			$sorted_menu_items[] = new WP_Post( $raw_post );
			++$order;
		}

		return $sorted_menu_items;
	}

	/**
	 * Builds upcoming and past event lists for the Tournaments Hub shortcode/block.
	 *
	 * @param string|null $season    Optional season filter (YYYY-YYYY).
	 * @param string|null $today     Optional reference date (Y-m-d).
	 * @return array{upcoming: array<int, array<string, mixed>>, past: array<int, array<string, mixed>>, seasons: array<int, string>}
	 */
	public function get_hub_events( ?string $season = null, ?string $today = null ): array {
		$today_str = $today ?? current_datetime()->format( 'Y-m-d' );

		$query = new WP_Query(
			array(
				'post_type'      => 'dame_agenda',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sorting hub events by start date.
				'meta_key'       => '_dame_start_date',
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only events explicitly marked ready for listing.
				'meta_query'     => array(
					array(
						'key'     => '_dame_event_ready_for_listing',
						'value'   => '1',
						'compare' => '=',
					),
				),
			)
		);

		$upcoming = array();
		$past     = array();
		$seasons  = array();

		if ( is_array( $query->posts ) ) {
			foreach ( $query->posts as $raw_id ) {
				if ( ! is_numeric( $raw_id ) ) {
					continue;
				}

				$event_id     = (int) $raw_id;
				$profile_slug = (string) get_post_meta( $event_id, '_dame_event_profile', true );
				$profile      = $this->profile_service->get_profile( $profile_slug );

				if ( empty( $profile['show_in_tournaments_hub'] ) ) {
					continue;
				}

				$start_date = (string) get_post_meta( $event_id, '_dame_start_date', true );
				$end_date   = (string) get_post_meta( $event_id, '_dame_end_date', true );
				$season_key = self::compute_season_key_for_date( $start_date );

				if ( '' !== $season_key ) {
					$seasons[ $season_key ] = $season_key;
				}

				$is_finished = EventResolver::is_date_finished( $start_date, $end_date, $today_str );
				$banner_id   = (int) get_post_meta( $event_id, '_dame_event_banner_id', true );
				$poster_id   = (int) get_post_meta( $event_id, '_dame_event_poster_id', true );
				$thumb_id    = $banner_id > 0 ? $banner_id : $poster_id;
				$thumb_url   = $thumb_id > 0 ? wp_get_attachment_image_url( $thumb_id, 'medium_large' ) : false;

				$campaign        = $this->event_resolver->get_linked_campaign( $event_id );
				$reg_open        = $this->event_resolver->is_registration_open( $event_id, $today_str );
				$ha_url          = ( $reg_open && is_array( $campaign ) && ! empty( $campaign['public_url'] ) )
					? (string) $campaign['public_url']
					: '';
				$recap_post_id   = (int) get_post_meta( $event_id, '_dame_linked_recap_post_id', true );
				$recap_url       = ( $recap_post_id > 0 && 'publish' === get_post_status( $recap_post_id ) )
					? (string) get_permalink( $recap_post_id )
					: '';
				$piwigo_album_id = (int) get_post_meta( $event_id, '_dame_piwigo_album_id', true );
				$photos_count    = 0;
				$resolved_thumb  = is_string( $thumb_url ) ? $thumb_url : '';

				if ( $piwigo_album_id > 0 && PiwigoIntegrationService::is_available() ) {
					$piwigo_summary = ( new PiwigoIntegrationService() )->get_album_summary( $piwigo_album_id );
					if ( is_array( $piwigo_summary ) ) {
						$photos_count = (int) $piwigo_summary['nb_images'];
						if ( '' === $resolved_thumb && '' !== (string) $piwigo_summary['cover_url'] ) {
							$resolved_thumb = (string) $piwigo_summary['cover_url'];
						}
					}
				}

				$card = array(
					'id'                => $event_id,
					'title'             => (string) get_the_title( $event_id ),
					'profile_slug'      => (string) ( $profile['slug'] ?? $profile_slug ),
					'profile_label'     => (string) ( $profile['label'] ?? $profile_slug ),
					'start_date'        => $start_date,
					'end_date'          => '' !== $end_date ? $end_date : $start_date,
					'city'              => (string) get_post_meta( $event_id, '_dame_city', true ),
					'location_name'     => (string) get_post_meta( $event_id, '_dame_location_name', true ),
					'thumbnail_url'     => $resolved_thumb,
					'canonical_url'     => $this->event_resolver->get_canonical_url( $event_id ),
					'helloasso_url'     => $ha_url,
					'registration_open' => $reg_open,
					'recap_url'         => $recap_url,
					'has_photos'        => $piwigo_album_id > 0,
					'photos_count'      => $photos_count,
					'season'            => $season_key,
				);

				if ( $is_finished ) {
					if ( null === $season || '' === $season || $season_key === $season ) {
						$past[] = $card;
					}
				} else {
					$upcoming[] = $card;
				}
			}
		}

		// Sort past events descending by start_date.
		usort(
			$past,
			static fn( array $a, array $b ): int => strcmp( (string) $b['start_date'], (string) $a['start_date'] )
		);

		$season_list = array_values( $seasons );
		rsort( $season_list );

		return array(
			'upcoming' => $upcoming,
			'past'     => $past,
			'seasons'  => $season_list,
		);
	}

	/**
	 * Invalidates dynamic menu caches.
	 */
	public function invalidate_cache(): void {
		$today_str = current_datetime()->format( 'Y-m-d' );
		wp_cache_delete( 'active_menu_events_' . $today_str, 'dame_agenda' );
		if ( function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( 'dame_agenda' );
		}
	}
}
