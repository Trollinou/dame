<?php
/**
 * Main Plugin Class.
 *
 * @package DAME
 */

declare(strict_types=1);

namespace DAME\Core;

use DAME\CPT\Adherent;
use DAME\CPT\Contact;
use DAME\CPT\Message;
use DAME\CPT\PreInscription;
use DAME\CPT\Agenda;
use DAME\CPT\ICalFeed;
use DAME\CPT\Benevolat;
use DAME\Core\Roles;
use DAME\Core\Upgrader;
use DAME\API\Tracker;
use DAME\Admin\Pages\Mailing;
use DAME\Admin\Pages\ImportFFE;
use DAME\Admin\Columns\Message as MessageColumns;
use DAME\Admin\Actions\Message as MessageActions;
use DAME\Admin\Actions\Adherent as AdherentActions;
use DAME\Admin\Actions\EventLifecycleActions;
use DAME\Admin\Dashboard\EventPreparationWidget;
use DAME\Metaboxes\Message\TestSend;
use DAME\Metaboxes\Contact\Details as ContactDetails;
use DAME\Metaboxes\Adherent\Manager as AdherentMetaboxManager;
use DAME\Metaboxes\PreInscription\Actions as PreInscriptionActions;
use DAME\Metaboxes\PreInscription\Details as PreInscriptionDetails;
use DAME\Metaboxes\PreInscription\Reconciliation as PreInscriptionReconciliation;
use DAME\Metaboxes\Agenda\Manager as AgendaMetaboxManager;
use DAME\Metaboxes\ICalFeed\Settings as ICalFeedSettings;
use DAME\Metaboxes\ICalFeed\Info as ICalFeedInfo;
use DAME\Metaboxes\Benevolat\Manager as BenevolatMetaboxManager;
use DAME\Services\PDF_Generator;
use DAME\Services\Document_Storage;
use DAME\Services\ICalFeed as ICalFeedService;
use DAME\Services\Backup;
use DAME\Services\Birthday;
use DAME\Services\Newsletter as NewsletterService;
use DAME\Services\Agenda\DynamicMenuService;
use DAME\Services\Agenda\FeaturedEventService;
use DAME\Services\Agenda\PiwigoIntegrationService;
use DAME\Services\Agenda\PreparationDashboardService;
use DAME\Services\Membership_Role_Sync;
use DAME\Services\Offline_Season_Contract;
use DAME\Shortcodes\RegistrationForm;
use DAME\Shortcodes\Agenda as AgendaShortcode;
use DAME\Shortcodes\Benevolat as BenevolatShortcode;
use DAME\Shortcodes\Contact as ContactShortcode;
use DAME\Shortcodes\EventRegistration as EventRegistrationShortcode;
use DAME\Shortcodes\FeaturedEvents as FeaturedEventsShortcode;
use DAME\Shortcodes\Newsletter as NewsletterShortcode;
use DAME\Shortcodes\TournamentsHub as TournamentsHubShortcode;
use DAME\Admin\Assets;
use DAME\Admin\Pages\ViewAdherent;
use DAME\Admin\Settings\Main as SettingsMain;
use DAME\Admin\Columns\Adherent as AdherentColumns;
use DAME\Admin\Columns\ICalFeed as ICalFeedColumns;
use DAME\Admin\ListTables\Agenda as AgendaListTable;
use DAME\Admin\ListTables\Benevolat as BenevolatListTable;
use DAME\Admin\Actions\Agenda as AgendaActions;
use DAME\Taxonomies\Season;
use DAME\Taxonomies\Contact_Type;
use DAME\Taxonomies\Group;
use DAME\Taxonomies\AgendaCategory;
use DAME\Admin\Toolbar;
use DAME\API\REST\Post_Meta;
use DAME\API\REST\Data_Endpoints;
use DAME\API\REST\Registration;
use DAME\API\REST\Identities;
use DAME\API\REST\Benevolat as Benevolat_REST;
use DAME\API\REST\PreInscription as PreInscription_REST;
use DAME\API\REST\Ticketing_REST;


/**
 * The core plugin class.
 */
class Plugin {

	/**
	 * The unique instance of the plugin.
	 *
	 * @var Plugin
	 */
	private static $instance;

	/**
	 * Gets the unique instance of the plugin.
	 *
	 * @return Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor to enforce singleton.
	 */
	private function __construct() {
		// Initialization code here.
	}

	/**
	 * Starts the plugin execution.
	 */
	public function run(): void {
		// Initialize Roles.
		$roles = new Roles();
		$roles->init();

		// Gestion des montées de version et migrations.
		$upgrader = new Upgrader();
		$upgrader->init();

		// Initialize CPTs.
		$adherent_cpt = new Adherent();
		$adherent_cpt->init();

		$contact_cpt = new Contact();
		$contact_cpt->init();

		$pre_inscription_cpt = new PreInscription();
		$pre_inscription_cpt->init();

		$message_cpt = new Message();
		$message_cpt->init();

		$agenda_cpt = new Agenda();
		$agenda_cpt->init();

		$ical_feed_cpt = new ICalFeed();
		$ical_feed_cpt->init();

		$benevolat_cpt = new Benevolat();
		$benevolat_cpt->init();

		$birthday_service = new Birthday();
		$birthday_service->init();

		// Initialize REST Meta (registers post meta on init).
		$rest_meta = new Post_Meta();
		$rest_meta->init();

		// Initialize Registration logic (auth hooks & token verification).
		$registration = new Registration();
		$registration->init();

		// Defer custom REST routes to rest_api_init hook (lazy loading).
		add_action(
			'rest_api_init',
			static function () use ( $birthday_service ): void {
				( new Data_Endpoints( $birthday_service ) )->register_routes();
				( new Identities() )->register_routes();
				( new Benevolat_REST() )->register_routes();
				( new PreInscription_REST() )->register_routes();
				( new Ticketing_REST() )->register_routes();
				( new Tracker() )->register_routes();
			}
		);

		// Initialize Services.
		$pdf_generator = new PDF_Generator();
		$pdf_generator->init();

		Document_Storage::init();

		$ical_feed_service = new ICalFeedService();
		$ical_feed_service->init();

		$newsletter_service = new NewsletterService();
		$newsletter_service->init();

		$membership_role_sync = new Membership_Role_Sync();
		$membership_role_sync->init();

		$offline_season_contract = new Offline_Season_Contract();
		$offline_season_contract->init();

		$featured_event_service = new FeaturedEventService();
		$featured_event_service->init();

		$dynamic_menu_service = new DynamicMenuService();
		$dynamic_menu_service->init();

		$preparation_dashboard_service = new PreparationDashboardService();
		$preparation_dashboard_service->init();

		$piwigo_integration_service = new PiwigoIntegrationService();
		$piwigo_integration_service->init();

		$cron_manager = new Cron();
		$cron_manager->init();

		// Initialize Shortcodes.
		$registration_form = new RegistrationForm();
		$registration_form->init();

		$agenda_shortcode = new AgendaShortcode();
		$agenda_shortcode->init();

		$benevolat_shortcode = new BenevolatShortcode();
		$benevolat_shortcode->init();

		$contact_shortcode = new ContactShortcode();
		$contact_shortcode->init();

		$newsletter_shortcode = new NewsletterShortcode();
		$newsletter_shortcode->init();

		$event_registration_shortcode = new EventRegistrationShortcode();
		$event_registration_shortcode->init();

		$featured_events_shortcode = new FeaturedEventsShortcode();
		$featured_events_shortcode->init();

		$tournaments_hub_shortcode = new TournamentsHubShortcode();
		$tournaments_hub_shortcode->init();

		// Initialize Taxonomies (MUST BE GLOBAL, NOT INSIDE is_admin).
		$season_taxonomy = new Season();
		$season_taxonomy->init();

		$contact_type_taxonomy = new Contact_Type();
		$contact_type_taxonomy->init();

		$group_taxonomy = new Group();
		$group_taxonomy->init();

		$agenda_category_taxonomy = new AgendaCategory();
		$agenda_category_taxonomy->init();

		// Initialisation de la Toolbar.
		$toolbar = new Toolbar();
		$toolbar->init();

		// Initialize Frontend Assets.
		$frontend_assets = new \DAME\Frontend\Assets();
		$frontend_assets->init();

		// Initialize Gutenberg Blocks & Block Bindings API.
		$blocks_manager = new \DAME\Blocks\Manager();
		$blocks_manager->init();

		// Initialize Metaboxes & Admin-only logic.
		if ( is_admin() ) {
			$admin_menu = new \DAME\Admin\Menu();
			$admin_menu->init();
			$adherent_metaboxes = new AdherentMetaboxManager();
			$adherent_metaboxes->init();

			$contact_details = new ContactDetails();
			$contact_details->init();

			// Initialize Admin Assets.
			$admin_assets = new Assets();
			$admin_assets->init();

			// Initialize Pages.
			$view_adherent_page = new ViewAdherent();
			$view_adherent_page->init();

			// Initialize Settings.
			$settings = new SettingsMain();
			$settings->init();

			// Initialize Adherent Columns (Migrated).
			$adherent_columns = new AdherentColumns();
			$adherent_columns->init();

			// Initialize PreInscription Metaboxes.
			$pre_inscription_details = new PreInscriptionDetails();
			$pre_inscription_details->init();

			$pre_inscription_reconciliation = new PreInscriptionReconciliation();
			$pre_inscription_reconciliation->init();

			$pre_inscription_actions = new PreInscriptionActions();
			$pre_inscription_actions->init();

			// Initialize Message Pages & Actions.
			$mailing_page = new Mailing();
			$mailing_page->init();

			$ffe_import_page = new ImportFFE();
			$ffe_import_page->init();

			$message_columns = new MessageColumns();
			$message_columns->init();

			$message_actions = new MessageActions();
			$message_actions->init();

			$adherent_actions = new AdherentActions();
			$adherent_actions->init();

			$message_test_send = new TestSend();
			$message_test_send->init();

			// Initialize Agenda Metaboxes, Lists and Actions.
			$agenda_metaboxes = new AgendaMetaboxManager();
			$agenda_metaboxes->init();

			$ical_feed_settings = new ICalFeedSettings();
			$ical_feed_settings->init();

			$ical_feed_info = new ICalFeedInfo();
			$ical_feed_info->init();

			$ical_feed_columns = new ICalFeedColumns();
			$ical_feed_columns->init();

			$benevolat_metaboxes = new BenevolatMetaboxManager();
			$benevolat_metaboxes->init();

			$agenda_list_table = new AgendaListTable();
			$agenda_list_table->init();

			$benevolat_list_table = new BenevolatListTable();
			$benevolat_list_table->init();

			$agenda_actions = new AgendaActions();
			$agenda_actions->init();

			$event_lifecycle_actions = new EventLifecycleActions();
			$event_lifecycle_actions->init();

			$event_preparation_widget = new EventPreparationWidget();
			$event_preparation_widget->init();

			// Initialisation des pages et actions de sauvegardes/exports manuels.
			$backup_service = new Backup();
			$backup_service->init();
		}
	}
}
