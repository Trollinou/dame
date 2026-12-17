<?php
/**
 * REST API Data Endpoints.
 *
 * @package DAME
 */

declare(strict_types=1);

namespace DAME\API\REST;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use DAME\Services\Agenda\DynamicMenuService;
use DAME\Services\Agenda\FeaturedEventService;
use DAME\Services\Agenda\PreparationDashboardService;
use DAME\Services\Data_Provider;
use DAME\Services\Season_Service;

/**
 * Class Data_Endpoints
 * Exposes static lookup data from Data_Provider via the REST API.
 */
class Data_Endpoints {

	/**
	 * Namespace for the API.
	 *
	 * @var non-falsy-string
	 */
	protected string $namespace = 'dame/v1';

	/**
	 * Base path for the resource.
	 *
	 * @var string
	 */
	protected string $rest_base = 'data';

	/**
	 * Birthday service.
	 *
	 * @var \DAME\Services\Birthday
	 */
	private \DAME\Services\Birthday $birthday_service;

	/**
	 * Constructor.
	 *
	 * @param \DAME\Services\Birthday $birthday_service Birthday service instance.
	 */
	public function __construct( \DAME\Services\Birthday $birthday_service ) {
		$this->birthday_service = $birthday_service;
	}

	/**
	 * Initialize the class and register hooks.
	 */
	public function init(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the REST API routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<type>[a-zA-Z0-9_-]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_data' ),
					'permission_callback' => array( $this, 'get_permissions_check' ),
					'args'                => array(
						'type' => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_key',
							'validate_callback' => static fn( $param ) => is_string( $param ) && ! empty( $param ),
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/birthdays/today',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_today_birthdays' ),
					'permission_callback' => array( $this, 'get_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/birthdays/upcoming',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_upcoming_birthdays' ),
					'permission_callback' => array( $this, 'get_permissions_check' ),
					'args'                => array(
						'limit' => array(
							'type'              => 'integer',
							'default'           => 10,
							'sanitize_callback' => 'absint',
							'validate_callback' => static fn( $param ) => is_numeric( $param ) && (int) $param > 0,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/featured-events',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_featured_events' ),
					'permission_callback' => '__return_true',
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/events/preparation-dashboard',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_events_preparation_dashboard' ),
					'permission_callback' => array( $this, 'get_preparation_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/pwa-menu',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_pwa_menu' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'include_agenda_items' => array(
							'type'              => 'boolean',
							'default'           => false,
							'sanitize_callback' => 'rest_sanitize_boolean',
							'validate_callback' => 'rest_validate_request_arg',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/pwa-config',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_pwa_config' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * Permission callback for the endpoints.
	 *
	 * @return bool
	 */
	public function get_permissions_check(): bool {
		// Only users who can edit posts (Staff, Coaches, Admins) can access this data.
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Permission callback for event preparation dashboard endpoints.
	 *
	 * @return bool
	 */
	public function get_preparation_permissions_check(): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		if ( current_user_can( 'edit_posts' ) ) {
			return true;
		}

		$allowed_roles = array( 'administrator', 'editor', 'staff', 'entraineur' );
		$user          = wp_get_current_user();

		return ! empty( array_intersect( $allowed_roles, (array) $user->roles ) );
	}

	/**
	 * Retrieves promoted events requiring preparation or post-event follow-up.
	 *
	 * @return WP_REST_Response
	 */
	public function get_events_preparation_dashboard(): WP_REST_Response {
		$service = new PreparationDashboardService();
		return rest_ensure_response( $service->get_dashboard_payload() );
	}

	/**
	 * Retrieves the PWA configuration.
	 *
	 * @return WP_REST_Response
	 */
	public function get_pwa_config(): WP_REST_Response {
		$current_season_name = Season_Service::get_current_season_name();

		// Détecte si le plugin ROI est actif (classe principale chargée).
		$roi_active = class_exists( 'ROI\\Core\\Plugin' );

		return rest_ensure_response(
			array(
				'current_season' => $current_season_name,
				'roi_active'     => $roi_active,
			)
		);
	}

	/**
	 * Retrieves homepage featured events for the website and PWA.
	 *
	 * @return WP_REST_Response
	 */
	public function get_featured_events(): WP_REST_Response {
		$service = new FeaturedEventService();
		$dtos    = $service->get_featured_events();
		$items   = array_map(
			static fn( \DAME\DTO\FeaturedEventDTO $dto ): array => $dto->to_array(),
			$dtos
		);

		return rest_ensure_response(
			array(
				'items'        => $items,
				'generated_at' => current_datetime()->format( \DateTimeInterface::ATOM ),
			)
		);
	}

	/**
	 * Retrieves the PWA menu items merged with active dynamic agenda events.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_pwa_menu( WP_REST_Request $request ): WP_REST_Response {
		$include_agenda_items = (bool) $request->get_param( 'include_agenda_items' );
		$menu_items           = wp_get_nav_menu_items( 'Menu_PWA' );

		$data = array();
		if ( is_array( $menu_items ) ) {
			$data = array_map(
				static function ( $item ): array {
					$object_id = (int) $item->object_id;
					$modified  = $object_id > 0 ? (string) get_post_modified_time( 'c', false, $object_id ) : '';
					return array(
						'id'          => (int) $item->ID,
						'object_id'   => $object_id,
						'parent'      => (int) $item->menu_item_parent,
						'title'       => (string) $item->title,
						'menu_order'  => (int) $item->menu_order,
						'modified'    => $modified,
						'object_type' => 'page',
						'is_dynamic'  => false,
					);
				},
				$menu_items
			);
		}

		$menu_service  = new DynamicMenuService();
		$settings      = $menu_service->get_settings();
		$active_events = $menu_service->get_active_menu_events();

		$merged = DynamicMenuService::merge_pwa_menu_items(
			$data,
			$active_events,
			$settings['pwa_parent_menu_item_id'],
			$include_agenda_items
		);

		return rest_ensure_response( $merged );
	}

	/**
	 * Retrieves members having their birthday in the coming days.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_upcoming_birthdays( WP_REST_Request $request ): WP_REST_Response {
		$limit  = (int) $request['limit'];
		$result = $this->birthday_service->get_upcoming_birthdays( $limit );
		return rest_ensure_response( $result );
	}

	/**
	 * Retrieves members having their birthday today.
	 *
	 * @return WP_REST_Response
	 */
	public function get_today_birthdays(): WP_REST_Response {
		$birthdays = $this->birthday_service->get_today_birthdays();
		return rest_ensure_response( $birthdays );
	}

	/**
	 * Callback to retrieve the data based on the requested type.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 * @return WP_REST_Response|\WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function get_data( WP_REST_Request $request ): mixed {
		$type = $request['type'];
		$data = null;

		switch ( $type ) {
			case 'countries':
				$data = Data_Provider::get_countries();
				break;
			case 'regions':
				$data = Data_Provider::get_regions();
				break;
			case 'departments':
				$data = Data_Provider::get_departments();
				break;
			case 'department-region-mapping':
				$data = Data_Provider::get_department_region_mapping();
				break;
			case 'academies':
				$data = Data_Provider::get_academies();
				break;
			case 'health-document-options':
				$data = Data_Provider::get_health_document_options();
				break;
			case 'clothing-sizes':
				$data = Data_Provider::get_clothing_sizes();
				break;
			default:
				return new \WP_Error(
					'rest_invalid_type',
					__( 'Type de données invalide.', 'dame' ),
					array( 'status' => 404 )
				);
		}

		return rest_ensure_response( $data );
	}
}
