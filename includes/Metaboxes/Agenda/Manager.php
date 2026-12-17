<?php
/**
 * Agenda Metabox Manager.
 *
 * @package DAME\Metaboxes\Agenda
 */

declare(strict_types=1);

namespace DAME\Metaboxes\Agenda;

use DAME\Services\HelloAsso\Synchronizer;
use WP_Post;

/**
 * Class Manager
 * Orchestrator facade for Agenda metaboxes, scripts and recurrence actions.
 */
class Manager {

	/**
	 * Initialize the metaboxes and scripts.
	 */
	public function init(): void {
		add_action( 'add_meta_boxes', array( $this, 'register_meta_boxes' ) );
		add_action( 'save_post_dame_agenda', array( $this, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'edit_form_top', array( $this, 'render_back_button' ) );
		add_action( 'admin_post_dame_delete_series_from', array( $this, 'handle_delete_series_from' ) );
		add_action( 'admin_post_dame_delete_entire_series', array( $this, 'handle_delete_entire_series' ) );
		add_action( 'admin_post_dame_refresh_ha_campaigns', array( $this, 'handle_refresh_ha_campaigns' ) );
		add_action( 'admin_notices', array( $this, 'display_admin_notices' ) );
	}

	/**
	 * Enqueue necessary scripts for autocomplete and geolocation.
	 *
	 * @param string $hook The current admin page hook.
	 */
	public function enqueue_scripts( string $hook ): void {
		$screen = get_current_screen();

		if ( ! $screen || 'dame_agenda' !== $screen->post_type ) {
			return;
		}

		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_script(
			'dame-admin-agenda-manager',
			DAME_PLUGIN_URL . 'assets/js/admin-agenda-manager.js',
			array( 'dame-admin-common' ),
			DAME_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_localize_script(
			'dame-admin-agenda-manager',
			'dame_agenda_manager_data',
			array(
				'alert_category'         => __( 'Veuillez sélectionner au moins une catégorie.', 'dame' ),
				'alert_competition_type' => __( 'Veuillez sélectionner un type de compétition.', 'dame' ),
			)
		);
	}

	/**
	 * Renders the back link above the form fields.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_back_button( WP_Post $post ): void {
		if ( 'dame_agenda' !== $post->post_type ) {
			return;
		}

		$user_id  = get_current_user_id();
		$list_url = $user_id ? (string) get_user_meta( $user_id, 'dame_last_agenda_list_url', true ) : '';
		if ( empty( $list_url ) ) {
			$list_url = admin_url( 'edit.php?post_type=dame_agenda' );
		} else {
			$list_url = admin_url( ltrim( str_replace( '/wp-admin/', '', $list_url ), '/' ) );
		}
		?>
		<div class="dame-back-link-wrapper">
			<a href="<?php echo esc_url( $list_url ); ?>" class="dame-back-link">
				<span class="dashicons dashicons-arrow-left-alt"></span>
				<span><?php esc_html_e( 'Retour à la liste filtrée', 'dame' ); ?></span>
			</a>
		</div>
		<?php
	}

	/**
	 * Register the metaboxes.
	 */
	public function register_meta_boxes(): void {
		remove_meta_box( 'postcustom', 'dame_agenda', 'normal' );

		add_meta_box(
			'dame_agenda_checklist_metabox',
			__( 'Cycle de vie & Checklist', 'dame' ),
			array( $this, 'render_checklist' ),
			'dame_agenda',
			'normal',
			'high'
		);
		add_meta_box(
			'dame_agenda_lifecycle_metabox',
			__( 'Cycle de vie, Page vitrine & Médias', 'dame' ),
			array( $this, 'render_lifecycle' ),
			'dame_agenda',
			'normal',
			'high'
		);
		add_meta_box(
			'dame_agenda_description_metabox',
			__( 'Description', 'dame' ),
			array( $this, 'render_description' ),
			'dame_agenda',
			'normal',
			'high'
		);
		add_meta_box(
			'dame_agenda_details_metabox',
			__( 'Détails de l\'événement', 'dame' ),
			array( $this, 'render_details' ),
			'dame_agenda',
			'normal',
			'core'
		);
		add_meta_box(
			'dame_agenda_recurrence_metabox',
			__( 'Récurrence & Répétition', 'dame' ),
			array( $this, 'render_recurrence' ),
			'dame_agenda',
			'normal',
			'default'
		);
		add_meta_box(
			'dame_agenda_participants_metabox',
			__( 'Participants', 'dame' ),
			array( $this, 'render_participants' ),
			'dame_agenda',
			'side',
			'high'
		);
		add_meta_box(
			'dame_agenda_ticketing_metabox',
			__( 'Inscrits Billetterie & HelloAsso', 'dame' ),
			array( $this, 'render_ticketing' ),
			'dame_agenda',
			'normal',
			'default'
		);
		add_meta_box(
			'dame_agenda_benevolat_metabox',
			__( 'Appel à bénévoles associé', 'dame' ),
			array( $this, 'render_benevolat' ),
			'dame_agenda',
			'normal',
			'default'
		);
	}

	/**
	 * Renders the lifecycle checklist metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_checklist( WP_Post $post ): void {
		( new ChecklistMetabox() )->render( $post );
	}

	/**
	 * Renders the lifecycle, landing page & media metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_lifecycle( WP_Post $post ): void {
		( new LifecycleMetabox() )->render( $post );
	}

	/**
	 * Renders the recurrence meta box.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_recurrence( WP_Post $post ): void {
		( new Recurrence_Metabox() )->render( $post );
	}

	/**
	 * Renders the meta box for the agenda's description.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_description( WP_Post $post ): void {
		( new DescriptionMetabox() )->render( $post );
	}

	/**
	 * Renders the meta box for agenda details.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_details( WP_Post $post ): void {
		( new DetailsMetabox() )->render( $post );
	}

	/**
	 * Renders the meta box for selecting event participants.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_participants( WP_Post $post ): void {
		( new ParticipantsMetabox() )->render( $post );
	}

	/**
	 * Renders the ticketing & HelloAsso inscriptions metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_ticketing( WP_Post $post ): void {
		( new TicketingMetabox() )->render( $post );
	}

	/**
	 * Renders the associated volunteering call (Benevolat) metabox.
	 *
	 * @param WP_Post $post The post object.
	 */
	public function render_benevolat( WP_Post $post ): void {
		( new BenevolatMetabox() )->render( $post );
	}

	/**
	 * Save meta box content for Agenda CPT.
	 *
	 * @param int $post_id Post ID.
	 */
	public function save( int $post_id ): void {
		( new SaveHandler() )->save( $post_id );
		( new LifecycleMetabox() )->save( $post_id );
		( new TicketingMetabox() )->save( $post_id );
		( new BenevolatMetabox() )->save( $post_id );
	}

	/**
	 * Refreshes HelloAsso campaigns from the agenda event edit screen.
	 */
	public function handle_refresh_ha_campaigns(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Validated immediately below via check_admin_referer.
		$event_id = isset( $_GET['event_id'] ) ? absint( $_GET['event_id'] ) : 0;
		check_admin_referer( 'dame_refresh_ha_campaigns_' . $event_id );

		if ( $event_id <= 0 || ! current_user_can( 'edit_post', $event_id ) ) {
			wp_die( esc_html__( 'Permissions insuffisantes.', 'dame' ) );
		}

		$result  = ( new Synchronizer() )->sync_campaigns();
		$user_id = get_current_user_id();
		set_transient(
			'dame_ha_sync_notice_' . $user_id,
			array(
				'type'    => ! empty( $result['success'] ) ? 'success' : 'error',
				'message' => (string) ( $result['message'] ?? '' ),
			),
			60
		);

		wp_safe_redirect( admin_url( 'post.php?post=' . $event_id . '&action=edit' ) );
		exit;
	}

	/**
	 * Handles deleting an event and subsequent events in a series.
	 */
	public function handle_delete_series_from(): void {
		( new SeriesActions() )->handle_delete_series_from();
	}

	/**
	 * Handles deleting an entire series.
	 */
	public function handle_delete_entire_series(): void {
		( new SeriesActions() )->handle_delete_entire_series();
	}

	/**
	 * Display admin notices for series deletion and HelloAsso sync.
	 */
	public function display_admin_notices(): void {
		( new SeriesActions() )->display_admin_notices();

		$user_id = get_current_user_id();
		if ( $user_id > 0 ) {
			$notice = get_transient( 'dame_ha_sync_notice_' . $user_id );
			if ( is_array( $notice ) && ! empty( $notice['message'] ) ) {
				delete_transient( 'dame_ha_sync_notice_' . $user_id );
				$cls = ( 'error' === ( $notice['type'] ?? '' ) ) ? 'notice-error' : 'notice-success';
				echo '<div class="notice ' . esc_attr( $cls ) . ' is-dismissible"><p>' . esc_html( (string) $notice['message'] ) . '</p></div>';
			}
		}
	}
}
