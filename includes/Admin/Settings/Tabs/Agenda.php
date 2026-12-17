<?php
/**
 * Agenda Settings Tab.
 *
 * @package DAME\Admin\Settings\Tabs
 */

declare(strict_types=1);

namespace DAME\Admin\Settings\Tabs;

use DAME\Services\Agenda\DynamicMenuService;
use DAME\Services\Agenda\EventProfileService;
use DAME\Services\Agenda\PiwigoIntegrationService;

/**
 * Class Agenda
 * Manages event lifecycle profiles and future agenda orchestration settings.
 */
class Agenda {

	/**
	 * Event profile service.
	 *
	 * @var EventProfileService
	 */
	private EventProfileService $profile_service;

	/**
	 * Dynamic menu service.
	 *
	 * @var DynamicMenuService
	 */
	private DynamicMenuService $menu_service;

	/**
	 * Piwigo integration service.
	 *
	 * @var PiwigoIntegrationService
	 */
	private PiwigoIntegrationService $piwigo_service;

	/**
	 * Constructor.
	 *
	 * @param EventProfileService|null      $profile_service Optional profile service.
	 * @param DynamicMenuService|null       $menu_service    Optional dynamic menu service.
	 * @param PiwigoIntegrationService|null $piwigo_service  Optional Piwigo service.
	 */
	public function __construct(
		?EventProfileService $profile_service = null,
		?DynamicMenuService $menu_service = null,
		?PiwigoIntegrationService $piwigo_service = null
	) {
		$this->profile_service = $profile_service ?? new EventProfileService();
		$this->menu_service    = $menu_service ?? new DynamicMenuService( $this->profile_service );
		$this->piwigo_service  = $piwigo_service ?? new PiwigoIntegrationService();
	}

	/**
	 * Gets the tab label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return __( 'Agenda', 'dame' );
	}

	/**
	 * Registers option metadata and admin action handlers.
	 */
	public function register(): void {
		register_setting(
			'dame_agenda_profiles_group',
			EventProfileService::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_profiles_option' ),
				'default'           => array(),
				'show_in_rest'      => false,
				'autoload'          => false,
			)
		);

		register_setting(
			'dame_agenda_profiles_group',
			DynamicMenuService::OPTION_NAME,
			array(
				'type'         => 'array',
				'default'      => array(),
				'show_in_rest' => false,
				'autoload'     => false,
			)
		);

		register_setting(
			'dame_agenda_profiles_group',
			PiwigoIntegrationService::OPTION_NAME,
			array(
				'type'         => 'array',
				'default'      => array(),
				'show_in_rest' => false,
				'autoload'     => false,
			)
		);

		if ( doing_action( 'admin_init' ) ) {
			$this->handle_actions();
		} else {
			add_action( 'admin_init', array( $this, 'handle_actions' ) );
		}

		add_action( 'admin_notices', array( $this, 'render_notices' ) );
	}

	/**
	 * Sanitize callback for register_setting.
	 *
	 * @param mixed $raw_value Raw option value.
	 * @return array<string, array<string, mixed>>
	 */
	public function sanitize_profiles_option( mixed $raw_value ): array {
		return EventProfileService::sanitize_profiles( $raw_value );
	}

	/**
	 * Handles form submissions on the Agenda settings tab.
	 */
	public function handle_actions(): void {
		if ( ! isset( $_POST['dame_agenda_profiles_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( (string) $_POST['dame_agenda_profiles_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'dame_agenda_profiles_action' ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$redirect_url = admin_url( 'options-general.php?page=dame-settings&tab=agenda' );

		if ( isset( $_POST['dame_reset_profiles'] ) ) {
			$this->profile_service->save_profiles( EventProfileService::get_default_profiles() );
			wp_safe_redirect( add_query_arg( 'dame_agenda_notice', 'reset', $redirect_url ) );
			exit;
		}

		if ( isset( $_POST['dame_delete_profile'] ) ) {
			$slug_to_delete = sanitize_key( wp_unslash( (string) $_POST['dame_delete_profile'] ) );
			$profiles       = $this->profile_service->get_profiles();
			if ( '' !== $slug_to_delete && 'standard' !== $slug_to_delete && isset( $profiles[ $slug_to_delete ] ) ) {
				unset( $profiles[ $slug_to_delete ] );
				$this->profile_service->save_profiles( $profiles );
				wp_safe_redirect( add_query_arg( 'dame_agenda_notice', 'deleted', $redirect_url ) );
				exit;
			}
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in EventProfileService::sanitize_profiles().
		$raw_profiles = isset( $_POST['dame_event_profiles'] ) && is_array( $_POST['dame_event_profiles'] ) ? wp_unslash( $_POST['dame_event_profiles'] ) : array();

		// Optional new custom profile.
		$new_slug  = isset( $_POST['dame_new_profile_slug'] ) ? sanitize_key( wp_unslash( (string) $_POST['dame_new_profile_slug'] ) ) : '';
		$new_label = isset( $_POST['dame_new_profile_label'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['dame_new_profile_label'] ) ) : '';
		if ( '' !== $new_slug && 'standard' !== $new_slug && ! isset( $raw_profiles[ $new_slug ] ) ) {
			$raw_profiles[ $new_slug ] = array(
				'slug'                       => $new_slug,
				'label'                      => '' !== $new_label ? $new_label : $new_slug,
				'is_promoted'                => true,
				'show_in_tournaments_hub'    => true,
				'preparation_horizon_days'   => 60,
				'default_banner_days_before' => 21,
				'menu_grace_days_after'      => 1,
				'steps'                      => array(),
			);
		}

		$this->profile_service->save_profiles( $raw_profiles );

		$raw_menu_settings = array(
			'wp_parent_menu_item_id'  => isset( $_POST['dame_wp_parent_menu_item_id'] ) ? absint( $_POST['dame_wp_parent_menu_item_id'] ) : 0,
			'pwa_parent_menu_item_id' => isset( $_POST['dame_pwa_parent_menu_item_id'] ) ? absint( $_POST['dame_pwa_parent_menu_item_id'] ) : 0,
		);
		$this->menu_service->save_settings( $raw_menu_settings );

		if ( isset( $_POST['dame_piwigo_parent_album_id'] ) || isset( $_POST['dame_season_eg_album_id'] ) ) {
			$this->piwigo_service->save_settings(
				array(
					'piwigo_parent_album_id' => isset( $_POST['dame_piwigo_parent_album_id'] ) ? absint( $_POST['dame_piwigo_parent_album_id'] ) : 0,
					'season_eg_album_id'     => isset( $_POST['dame_season_eg_album_id'] ) ? absint( $_POST['dame_season_eg_album_id'] ) : 0,
				)
			);
		}

		wp_safe_redirect( add_query_arg( 'dame_agenda_notice', 'saved', $redirect_url ) );
		exit;
	}

	/**
	 * Displays admin notices for the Agenda settings tab.
	 */
	public function render_notices(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
		$notice = isset( $_GET['dame_agenda_notice'] ) ? sanitize_key( wp_unslash( (string) $_GET['dame_agenda_notice'] ) ) : '';

		if ( 'agenda' !== $tab || '' === $notice ) {
			return;
		}

		$messages = array(
			'saved'   => __( 'Profils d\'événement enregistrés.', 'dame' ),
			'deleted' => __( 'Profil personnalisé supprimé.', 'dame' ),
			'reset'   => __( 'Profils réinitialisés aux valeurs par défaut.', 'dame' ),
		);

		if ( isset( $messages[ $notice ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $messages[ $notice ] ) . '</p></div>';
		}
	}

	/**
	 * Renders the Agenda settings tab UI.
	 */
	public function render(): void {
		$profiles         = $this->profile_service->get_profiles();
		$step_definitions = EventProfileService::get_step_definitions();
		$core_slugs       = array( 'standard', 'stage', 'tournoi_interne', 'tournoi_open', 'festival' );
		$menu_settings    = $this->menu_service->get_settings();
		$nav_menus        = wp_get_nav_menus();
		$pwa_menu_items   = wp_get_nav_menu_items( 'Menu_PWA' );
		$piwigo_available = PiwigoIntegrationService::is_available();
		$piwigo_settings  = $this->piwigo_service->get_settings();
		$piwigo_albums    = $piwigo_available ? $this->piwigo_service->get_albums() : array();
		$eg_albums        = $piwigo_available ? get_posts(
			array(
				'post_type'      => 'eg_media_album',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		) : array();
		?>
		<form method="post" action="">
			<?php wp_nonce_field( 'dame_agenda_profiles_action', 'dame_agenda_profiles_nonce' ); ?>

			<h2><?php esc_html_e( 'Gabarits / Profils de cycle de vie des événements', 'dame' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Configurez les gabarits disponibles lors de la création d\'un événement dans l\'Agenda (horizon de préparation, bannière automatique, durée de maintien dans les menus et jalons de suivi).', 'dame' ); ?>
			</p>

			<table class="widefat striped" style="margin-top: 15px;">
				<thead>
					<tr>
						<th style="width: 16%;"><?php esc_html_e( 'Profil', 'dame' ); ?></th>
						<th style="width: 7%;"><?php esc_html_e( 'Promu', 'dame' ); ?></th>
						<th style="width: 9%;"><?php esc_html_e( 'Menus / Hub', 'dame' ); ?></th>
						<th style="width: 9%;"><?php esc_html_e( 'Horizon (J-)', 'dame' ); ?></th>
						<th style="width: 10%;"><?php esc_html_e( 'Bannière auto (J-)', 'dame' ); ?></th>
						<th style="width: 9%;"><?php esc_html_e( 'Grâce menu (J+)', 'dame' ); ?></th>
						<th><?php esc_html_e( 'Étapes actives & jalons (jours)', 'dame' ); ?></th>
						<th style="width: 7%;"><?php esc_html_e( 'Action', 'dame' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $profiles as $slug => $profile ) : ?>
						<?php
						$is_standard = ( 'standard' === $slug );
						$is_core     = in_array( $slug, $core_slugs, true );
						$steps       = is_array( $profile['steps'] ?? null ) ? $profile['steps'] : array();
						$prefix      = 'dame_event_profiles[' . $slug . ']';
						?>
						<tr>
							<td>
								<input type="hidden" name="<?php echo esc_attr( $prefix . '[slug]' ); ?>" value="<?php echo esc_attr( $slug ); ?>" />
								<input
									type="text"
									class="regular-text"
									style="width: 100%;"
									name="<?php echo esc_attr( $prefix . '[label]' ); ?>"
									value="<?php echo esc_attr( (string) ( $profile['label'] ?? $slug ) ); ?>"
								/>
								<code><?php echo esc_html( $slug ); ?></code>
							</td>
							<td>
								<input
									type="checkbox"
									name="<?php echo esc_attr( $prefix . '[is_promoted]' ); ?>"
									value="1"
									<?php checked( ! empty( $profile['is_promoted'] ) ); ?>
									<?php disabled( $is_standard ); ?>
								/>
							</td>
							<td>
								<input
									type="checkbox"
									name="<?php echo esc_attr( $prefix . '[show_in_tournaments_hub]' ); ?>"
									value="1"
									<?php checked( ! empty( $profile['show_in_tournaments_hub'] ) ); ?>
									<?php disabled( $is_standard ); ?>
								/>
							</td>
							<td>
								<input
									type="number"
									min="0"
									max="730"
									class="small-text"
									name="<?php echo esc_attr( $prefix . '[preparation_horizon_days]' ); ?>"
									value="<?php echo esc_attr( (string) (int) ( $profile['preparation_horizon_days'] ?? 0 ) ); ?>"
									<?php disabled( $is_standard ); ?>
								/>
							</td>
							<td>
								<input
									type="number"
									min="0"
									max="365"
									class="small-text"
									name="<?php echo esc_attr( $prefix . '[default_banner_days_before]' ); ?>"
									value="<?php echo esc_attr( (string) (int) ( $profile['default_banner_days_before'] ?? 0 ) ); ?>"
									<?php disabled( $is_standard ); ?>
								/>
							</td>
							<td>
								<input
									type="number"
									min="0"
									max="60"
									class="small-text"
									name="<?php echo esc_attr( $prefix . '[menu_grace_days_after]' ); ?>"
									value="<?php echo esc_attr( (string) (int) ( $profile['menu_grace_days_after'] ?? 1 ) ); ?>"
								/>
							</td>
							<td>
								<?php if ( $is_standard ) : ?>
									<em><?php esc_html_e( 'Aucune checklist (événements courants sans suivi).', 'dame' ); ?></em>
								<?php else : ?>
									<div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 6px;">
										<?php foreach ( $step_definitions as $step_key => $def ) : ?>
											<?php
											$step_cfg     = is_array( $steps[ $step_key ] ?? null ) ? $steps[ $step_key ] : array();
											$offset_field = $def['is_post_event'] ? 'days_after' : 'days_before';
											$offset_label = $def['is_post_event'] ? 'J+' : 'J-';
											$offset_val   = (int) ( $step_cfg[ $offset_field ] ?? 0 );
											$step_prefix  = $prefix . '[steps][' . $step_key . ']';
											?>
											<label style="display: flex; align-items: center; gap: 4px; font-size: 12px;">
												<input
													type="checkbox"
													name="<?php echo esc_attr( $step_prefix . '[enabled]' ); ?>"
													value="1"
													<?php checked( ! empty( $step_cfg['enabled'] ) ); ?>
												/>
												<span><?php echo esc_html( $def['label'] ); ?></span>
												<span style="margin-left: auto; white-space: nowrap;">
													<?php echo esc_html( $offset_label ); ?>
													<input
														type="number"
														min="0"
														max="365"
														style="width: 52px;"
														name="<?php echo esc_attr( $step_prefix . '[' . $offset_field . ']' ); ?>"
														value="<?php echo esc_attr( (string) $offset_val ); ?>"
													/>
												</span>
											</label>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( ! $is_core ) : ?>
									<button
										type="submit"
										name="dame_delete_profile"
										value="<?php echo esc_attr( $slug ); ?>"
										class="button button-link-delete"
									>
										<?php esc_html_e( 'Supprimer', 'dame' ); ?>
									</button>
								<?php else : ?>
									<span class="description"><?php esc_html_e( 'Natif', 'dame' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<h3 style="margin-top: 24px;"><?php esc_html_e( 'Ajouter un profil personnalisé', 'dame' ); ?></h3>
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><label for="dame_new_profile_slug"><?php esc_html_e( 'Identifiant technique (slug)', 'dame' ); ?></label></th>
						<td>
							<input type="text" id="dame_new_profile_slug" name="dame_new_profile_slug" class="regular-text" placeholder="ex: simultanee" pattern="[a-z0-9_-]*" />
							<p class="description"><?php esc_html_e( 'Lettres minuscules, chiffres et tirets/underscores uniquement.', 'dame' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="dame_new_profile_label"><?php esc_html_e( 'Libellé affiché', 'dame' ); ?></label></th>
						<td>
							<input type="text" id="dame_new_profile_label" name="dame_new_profile_label" class="regular-text" placeholder="ex: Simultanée / Animation" />
						</td>
					</tr>
				</tbody>
			</table>

			<h2 style="margin-top: 28px;"><?php esc_html_e( 'Menus dynamiques (WordPress & PWA)', 'dame' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Sélectionnez les éléments de menu parents dans lesquels les événements prêts et actifs seront injectés automatiquement (avec extinction à J+1).', 'dame' ); ?>
			</p>
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row"><label for="dame_wp_parent_menu_item_id"><?php esc_html_e( 'Élément parent dans le menu WordPress', 'dame' ); ?></label></th>
						<td>
							<select id="dame_wp_parent_menu_item_id" name="dame_wp_parent_menu_item_id" class="regular-text">
								<option value="0"><?php esc_html_e( '— Désactivé —', 'dame' ); ?></option>
								<?php if ( is_array( $nav_menus ) ) : ?>
									<?php foreach ( $nav_menus as $menu_obj ) : ?>
										<?php
										if ( 'Menu_PWA' === $menu_obj->name ) {
											continue;
										}
										$items = wp_get_nav_menu_items( $menu_obj->term_id );
										if ( ! is_array( $items ) || empty( $items ) ) {
											continue;
										}
										?>
										<optgroup label="<?php echo esc_attr( $menu_obj->name ); ?>">
											<?php foreach ( $items as $menu_item ) : ?>
												<option value="<?php echo esc_attr( (string) $menu_item->ID ); ?>" <?php selected( $menu_settings['wp_parent_menu_item_id'], (int) $menu_item->ID ); ?>>
													<?php echo esc_html( (string) $menu_item->title ); ?>
												</option>
											<?php endforeach; ?>
										</optgroup>
									<?php endforeach; ?>
								<?php endif; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Ex. « Événements et Compétitions » ou le sous-élément « Stages et Tournois ».', 'dame' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="dame_pwa_parent_menu_item_id"><?php esc_html_e( 'Élément parent dans Menu_PWA', 'dame' ); ?></label></th>
						<td>
							<select id="dame_pwa_parent_menu_item_id" name="dame_pwa_parent_menu_item_id" class="regular-text">
								<option value="0"><?php esc_html_e( '— Racine de Menu_PWA (premier niveau) —', 'dame' ); ?></option>
								<?php if ( is_array( $pwa_menu_items ) ) : ?>
									<?php foreach ( $pwa_menu_items as $pwa_item ) : ?>
										<option value="<?php echo esc_attr( (string) $pwa_item->ID ); ?>" <?php selected( $menu_settings['pwa_parent_menu_item_id'], (int) $pwa_item->ID ); ?>>
											<?php echo esc_html( (string) $pwa_item->title ); ?>
										</option>
									<?php endforeach; ?>
								<?php endif; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Laisser sur « Racine » pour afficher chaque événement actif comme carte de premier niveau dans l\'onglet Tournois de la PWA.', 'dame' ); ?></p>
						</td>
					</tr>
				</tbody>
			</table>

			<?php if ( $piwigo_available ) : ?>
				<h2 style="margin-top: 28px;"><?php esc_html_e( 'Photos Piwigo & Album annuel de saison (eg-media)', 'dame' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Configurez l\'album parent Piwigo sous lequel créer les nouveaux albums d\'événement en 1 clic, ainsi que l\'Album WordPress annuel auquel ils seront automatiquement rattachés.', 'dame' ); ?>
				</p>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="dame_piwigo_parent_album_id"><?php esc_html_e( 'Album parent Piwigo de la saison', 'dame' ); ?></label></th>
							<td>
								<select id="dame_piwigo_parent_album_id" name="dame_piwigo_parent_album_id" class="regular-text">
									<option value="0"><?php esc_html_e( '— Racine Piwigo —', 'dame' ); ?></option>
									<?php foreach ( $piwigo_albums as $p_album ) : ?>
										<option value="<?php echo esc_attr( (string) ( $p_album['id'] ?? 0 ) ); ?>" <?php selected( $piwigo_settings['piwigo_parent_album_id'], (int) ( $p_album['id'] ?? 0 ) ); ?>>
											<?php echo esc_html( (string) ( $p_album['name'] ?? '' ) ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="dame_season_eg_album_id"><?php esc_html_e( 'Album annuel WordPress (eg_media_album)', 'dame' ); ?></label></th>
							<td>
								<select id="dame_season_eg_album_id" name="dame_season_eg_album_id" class="regular-text">
									<option value="0"><?php esc_html_e( '— Aucun rattachement automatique —', 'dame' ); ?></option>
									<?php if ( is_array( $eg_albums ) ) : ?>
										<?php foreach ( $eg_albums as $eg_album ) : ?>
											<option value="<?php echo esc_attr( (string) $eg_album->ID ); ?>" <?php selected( $piwigo_settings['season_eg_album_id'], (int) $eg_album->ID ); ?>>
												<?php echo esc_html( (string) $eg_album->post_title ); ?>
											</option>
										<?php endforeach; ?>
									<?php endif; ?>
								</select>
							</td>
						</tr>
					</tbody>
				</table>
			<?php endif; ?>

			<p class="submit" style="display: flex; gap: 12px; align-items: center;">
				<?php submit_button( __( 'Enregistrer les profils', 'dame' ), 'primary', 'submit', false ); ?>
				<button
					type="submit"
					name="dame_reset_profiles"
					value="1"
					class="button button-secondary"
					onclick="return confirm('<?php echo esc_js( __( 'Réinitialiser tous les gabarits aux valeurs par défaut ?', 'dame' ) ); ?>');"
				>
					<?php esc_html_e( 'Réinitialiser par défaut', 'dame' ); ?>
				</button>
			</p>
		</form>
		<?php
	}

	/**
	 * Keeps compatibility with Settings\Main::sanitize_options().
	 *
	 * @param array<string, mixed> $input            New input.
	 * @param array<string, mixed> $existing_options Existing options.
	 * @return array<string, mixed>
	 */
	public function sanitize( array $input, array $existing_options ): array {
		unset( $input );
		return $existing_options;
	}
}
