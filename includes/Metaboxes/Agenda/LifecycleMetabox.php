<?php
/**
 * Lifecycle, Landing Page & Media Metabox for Agenda events.
 *
 * @package DAME\Metaboxes\Agenda
 */

declare(strict_types=1);

namespace DAME\Metaboxes\Agenda;

use DAME\Services\Agenda\EventProfileService;
use DAME\Services\Agenda\PiwigoIntegrationService;
use WP_Post;

/**
 * Class LifecycleMetabox
 */
class LifecycleMetabox {

	/**
	 * Event profile service.
	 *
	 * @var EventProfileService
	 */
	private EventProfileService $profile_service;

	/**
	 * Constructor.
	 *
	 * @param EventProfileService|null $profile_service Optional profile service.
	 */
	public function __construct( ?EventProfileService $profile_service = null ) {
		$this->profile_service = $profile_service ?? new EventProfileService();
	}

	/**
	 * Renders the lifecycle metabox.
	 *
	 * @param WP_Post $post Current event post.
	 */
	public function render( WP_Post $post ): void {
		wp_nonce_field( 'dame_agenda_lifecycle_nonce_action', 'dame_agenda_lifecycle_nonce' );

		$profiles        = $this->profile_service->get_profiles();
		$current_profile = (string) get_post_meta( $post->ID, '_dame_event_profile', true );
		if ( '' === $current_profile || ! isset( $profiles[ $current_profile ] ) ) {
			$current_profile = 'standard';
		}

		$linked_page_id    = (int) get_post_meta( $post->ID, '_dame_linked_landing_page_id', true );
		$ready_for_listing = (bool) get_post_meta( $post->ID, '_dame_event_ready_for_listing', true );
		$banner_id         = (int) get_post_meta( $post->ID, '_dame_event_banner_id', true );
		$poster_id         = (int) get_post_meta( $post->ID, '_dame_event_poster_id', true );

		$raw_featured_enabled = get_post_meta( $post->ID, '_dame_featured_enabled', true );
		$featured_enabled     = '' === $raw_featured_enabled ? true : (bool) $raw_featured_enabled;
		$featured_start_date  = (string) get_post_meta( $post->ID, '_dame_featured_start_date', true );
		$featured_end_date    = (string) get_post_meta( $post->ID, '_dame_featured_end_date', true );

		$ffe_registered = (bool) get_post_meta( $post->ID, '_dame_ffe_registered', true );
		$ffe_url        = (string) get_post_meta( $post->ID, '_dame_ffe_url', true );

		$piwigo_available = PiwigoIntegrationService::is_available();
		$piwigo_service   = new PiwigoIntegrationService();
		$piwigo_album_id  = (int) get_post_meta( $post->ID, '_dame_piwigo_album_id', true );
		$piwigo_layout    = (string) get_post_meta( $post->ID, '_dame_piwigo_layout', true );
		if ( ! in_array( $piwigo_layout, array( 'justified', 'viewer' ), true ) ) {
			$piwigo_layout = 'justified';
		}
		$piwigo_albums  = $piwigo_available ? $piwigo_service->get_albums() : array();
		$piwigo_summary = ( $piwigo_available && $piwigo_album_id > 0 ) ? $piwigo_service->get_album_summary( $piwigo_album_id ) : null;
		$recap_post_id  = (int) get_post_meta( $post->ID, '_dame_linked_recap_post_id', true );
		$is_saved       = 'auto-draft' !== $post->post_status && $post->ID > 0;

		$banner_url = $banner_id > 0 ? wp_get_attachment_image_url( $banner_id, 'medium' ) : false;
		$poster_url = $poster_id > 0 ? wp_get_attachment_image_url( $poster_id, 'medium' ) : false;
		$poster_att = $poster_id > 0 ? wp_get_attachment_url( $poster_id ) : false;

		$pages_dropdown = wp_dropdown_pages(
			array(
				'name'              => 'dame_linked_landing_page_id',
				'id'                => 'dame_linked_landing_page_id',
				'selected'          => absint( $linked_page_id ),
				'show_option_none'  => esc_html__( '— Aucune (utiliser cette fiche Agenda) —', 'dame' ),
				'option_none_value' => '0',
				'post_status'       => array( 'publish', 'draft', 'pending', 'private' ),
				'echo'              => 0,
			)
		);
		?>
		<div class="dame-agenda-lifecycle-wrapper">
			<table class="form-table" role="presentation">
				<tbody>
					<tr>
						<th scope="row">
							<label for="dame_event_profile"><?php esc_html_e( 'Gabarit / Profil de cycle de vie', 'dame' ); ?></label>
						</th>
						<td>
							<select name="dame_event_profile" id="dame_event_profile" class="regular-text">
								<?php foreach ( $profiles as $slug => $profile ) : ?>
									<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $current_profile, $slug ); ?>>
										<?php echo esc_html( (string) ( $profile['label'] ?? $slug ) ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<label for="dame_linked_landing_page_id"><?php esc_html_e( 'Page vitrine WordPress dédiée', 'dame' ); ?></label>
						</th>
						<td>
							<?php if ( is_string( $pages_dropdown ) && '' !== $pages_dropdown ) : ?>
								<?php echo $pages_dropdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php else : ?>
								<select name="dame_linked_landing_page_id" id="dame_linked_landing_page_id">
									<option value="0"><?php esc_html_e( '— Aucune page disponible —', 'dame' ); ?></option>
								</select>
							<?php endif; ?>
							<?php if ( $linked_page_id > 0 ) : ?>
								<a href="<?php echo esc_url( (string) get_edit_post_link( $linked_page_id ) ); ?>" class="button button-secondary" style="margin-left: 8px;">
									<?php esc_html_e( 'Modifier la page', 'dame' ); ?>
								</a>
							<?php endif; ?>
							<p class="description">
								<?php esc_html_e( 'Si renseignée et publiée, cette Page devient l\'URL canonique de l\'événement (menus, calendrier, PWA, mailing).', 'dame' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Publication dans les menus & hub', 'dame' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="dame_event_ready_for_listing" id="dame_event_ready_for_listing" value="1" <?php checked( $ready_for_listing ); ?> />
								<?php esc_html_e( 'Fiche / Page prête pour publication (éligible aux menus et au hub « Stages et Tournois »)', 'dame' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Bannière d\'accueil (paysage)', 'dame' ); ?></th>
						<td>
							<div class="dame-media-uploader-wrapper" data-library-type="image">
								<input type="hidden" name="dame_event_banner_id" class="dame-media-input" value="<?php echo esc_attr( $banner_id > 0 ? (string) $banner_id : '' ); ?>" />
								<div class="dame-media-preview" style="margin-bottom: 8px; <?php echo $banner_url ? '' : 'display: none;'; ?>">
									<img src="<?php echo $banner_url ? esc_url( (string) $banner_url ) : ''; ?>" alt="" style="max-width: 360px; max-height: 140px; height: auto; border: 1px solid #dcdcde; border-radius: 4px;" />
								</div>
								<button type="button" class="button dame-media-upload-btn" data-title="<?php esc_attr_e( 'Sélectionner la bannière d\'accueil', 'dame' ); ?>">
									<?php esc_html_e( 'Choisir la bannière', 'dame' ); ?>
								</button>
								<button type="button" class="button button-link-delete dame-media-remove-btn" style="margin-left: 8px; <?php echo $banner_id > 0 ? '' : 'display: none;'; ?>">
									<?php esc_html_e( 'Retirer', 'dame' ); ?>
								</button>
								<p class="description">
									<?php esc_html_e( 'Sans bannière renseignée, l\'événement n\'apparaît pas dans le carrousel d\'accueil (WordPress et PWA).', 'dame' ); ?>
								</p>
							</div>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Affiche officielle (image ou PDF)', 'dame' ); ?></th>
						<td>
							<div class="dame-media-uploader-wrapper" data-library-type="">
								<input type="hidden" name="dame_event_poster_id" class="dame-media-input" value="<?php echo esc_attr( $poster_id > 0 ? (string) $poster_id : '' ); ?>" />
								<div class="dame-media-preview" style="margin-bottom: 8px; <?php echo ( $poster_url || $poster_att ) ? '' : 'display: none;'; ?>">
									<?php if ( $poster_url ) : ?>
										<img src="<?php echo esc_url( (string) $poster_url ); ?>" alt="" style="max-width: 200px; max-height: 180px; height: auto; border: 1px solid #dcdcde; border-radius: 4px;" />
									<?php else : ?>
										<img src="" alt="" style="max-width: 200px; max-height: 180px; height: auto; border: 1px solid #dcdcde; border-radius: 4px; display: none;" />
									<?php endif; ?>
									<p class="dame-media-filename" style="margin: 4px 0 0; <?php echo ( ! $poster_url && $poster_att ) ? '' : 'display: none;'; ?>">
										<?php if ( $poster_att ) : ?>
											<a href="<?php echo esc_url( (string) $poster_att ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( basename( (string) $poster_att ) ); ?></a>
										<?php endif; ?>
									</p>
								</div>
								<button type="button" class="button dame-media-upload-btn" data-title="<?php esc_attr_e( 'Sélectionner l\'affiche officielle', 'dame' ); ?>">
									<?php esc_html_e( 'Choisir l\'affiche', 'dame' ); ?>
								</button>
								<button type="button" class="button button-link-delete dame-media-remove-btn" style="margin-left: 8px; <?php echo $poster_id > 0 ? '' : 'display: none;'; ?>">
									<?php esc_html_e( 'Retirer', 'dame' ); ?>
								</button>
							</div>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Mise en avant en accueil', 'dame' ); ?></th>
						<td>
							<label style="display: block; margin-bottom: 8px;">
								<input type="checkbox" name="dame_featured_enabled" value="1" <?php checked( $featured_enabled ); ?> />
								<?php esc_html_e( 'Activer la mise en avant automatique en page d\'accueil', 'dame' ); ?>
							</label>
							<div style="display: flex; gap: 16px; flex-wrap: wrap; align-items: center;">
								<label>
									<?php esc_html_e( 'Début :', 'dame' ); ?>
									<input type="date" name="dame_featured_start_date" value="<?php echo esc_attr( $featured_start_date ); ?>" />
								</label>
								<label>
									<?php esc_html_e( 'Fin incluse :', 'dame' ); ?>
									<input type="date" name="dame_featured_end_date" value="<?php echo esc_attr( $featured_end_date ); ?>" />
								</label>
							</div>
							<p class="description">
								<?php esc_html_e( 'Laisser vide pour calculer automatiquement selon le gabarit (avec extinction à J+1).', 'dame' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Homologation FFE', 'dame' ); ?></th>
						<td>
							<label style="display: block; margin-bottom: 8px;">
								<input type="checkbox" name="dame_ffe_registered" value="1" <?php checked( $ffe_registered ); ?> />
								<?php esc_html_e( 'Homologation FFE validée', 'dame' ); ?>
							</label>
							<input
								type="url"
								name="dame_ffe_url"
								class="large-text"
								value="<?php echo esc_attr( $ffe_url ); ?>"
								placeholder="https://www.echecs.asso.fr/FicheTournoi.aspx?Ref=..."
							/>
						</td>
					</tr>

					<?php if ( $piwigo_available ) : ?>
						<tr>
							<th scope="row"><label for="dame_piwigo_album_id"><?php esc_html_e( 'Album photos Piwigo', 'dame' ); ?></label></th>
							<td>
								<div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
									<select name="dame_piwigo_album_id" id="dame_piwigo_album_id" class="regular-text">
										<option value="0"><?php esc_html_e( '— Aucun album Piwigo lié —', 'dame' ); ?></option>
										<?php foreach ( $piwigo_albums as $p_album ) : ?>
											<option value="<?php echo esc_attr( (string) ( $p_album['id'] ?? 0 ) ); ?>" <?php selected( $piwigo_album_id, (int) ( $p_album['id'] ?? 0 ) ); ?>>
												<?php echo esc_html( (string) ( $p_album['name'] ?? '' ) ); ?>
											</option>
										<?php endforeach; ?>
									</select>

									<select name="dame_piwigo_layout" aria-label="<?php esc_attr_e( 'Disposition de la galerie', 'dame' ); ?>">
										<option value="justified" <?php selected( $piwigo_layout, 'justified' ); ?>><?php esc_html_e( 'Grille justifiée (défaut)', 'dame' ); ?></option>
										<option value="viewer" <?php selected( $piwigo_layout, 'viewer' ); ?>><?php esc_html_e( 'Visionneuse / Diaporama', 'dame' ); ?></option>
									</select>

									<?php if ( $is_saved && 0 === $piwigo_album_id ) : ?>
										<?php
										$create_album_url = wp_nonce_url(
											admin_url( 'admin-post.php?action=dame_create_event_piwigo_album&event_id=' . $post->ID ),
											'dame_create_event_piwigo_album_' . $post->ID
										);
										?>
										<a href="<?php echo esc_url( $create_album_url ); ?>" class="button button-secondary">
											<?php esc_html_e( 'Créer l\'album Piwigo', 'dame' ); ?>
										</a>
									<?php elseif ( $is_saved && $piwigo_album_id > 0 ) : ?>
										<?php
										$clear_cache_url = wp_nonce_url(
											admin_url( 'admin-post.php?action=dame_clear_event_piwigo_cache&event_id=' . $post->ID ),
											'dame_clear_event_piwigo_cache_' . $post->ID
										);
										?>
										<a href="<?php echo esc_url( $clear_cache_url ); ?>" class="button button-secondary">
											<?php esc_html_e( 'Rafraîchir le cache photos', 'dame' ); ?>
										</a>
									<?php endif; ?>
								</div>
								<?php if ( is_array( $piwigo_summary ) ) : ?>
									<p class="description" style="margin-top: 6px;">
										<?php if ( (int) $piwigo_summary['nb_images'] > 0 ) : ?>
											<span style="color: #00a32a; font-weight: 600;">
												✓
												<?php
												echo esc_html(
													sprintf(
														/* translators: %d: Number of photos in Piwigo album */
														__( '%d photo(s) détectée(s) dans cet album.', 'dame' ),
														(int) $piwigo_summary['nb_images']
													)
												);
												?>
											</span>
										<?php else : ?>
											<span style="color: #d63638; font-weight: 600;">
												⚠ <?php esc_html_e( 'Album lié mais 0 photo publiée pour le moment.', 'dame' ); ?>
											</span>
										<?php endif; ?>
									</p>
								<?php endif; ?>
							</td>
						</tr>
					<?php endif; ?>

					<tr>
						<th scope="row"><?php esc_html_e( 'Article bilan (après-événement)', 'dame' ); ?></th>
						<td>
							<?php if ( $recap_post_id > 0 && 'trash' !== get_post_status( $recap_post_id ) ) : ?>
								<a href="<?php echo esc_url( (string) get_edit_post_link( $recap_post_id ) ); ?>" class="button button-secondary">
									<?php esc_html_e( 'Modifier l\'article bilan', 'dame' ); ?>
								</a>
								<?php if ( 'publish' === get_post_status( $recap_post_id ) ) : ?>
									<a href="<?php echo esc_url( (string) get_permalink( $recap_post_id ) ); ?>" target="_blank" class="button button-secondary" style="margin-left: 6px;">
										<?php esc_html_e( 'Voir le bilan ↗', 'dame' ); ?>
									</a>
								<?php endif; ?>
							<?php elseif ( $is_saved ) : ?>
								<?php
								$recap_url = wp_nonce_url(
									admin_url( 'admin-post.php?action=dame_create_event_recap&event_id=' . $post->ID ),
									'dame_create_event_recap_' . $post->ID
								);
								?>
								<a href="<?php echo esc_url( $recap_url ); ?>" class="button button-secondary">
									<?php esc_html_e( 'Créer l\'article bilan', 'dame' ); ?>
								</a>
								<p class="description">
									<?php esc_html_e( 'Génère un brouillon WordPress pré-rempli (accroche, bouton événement et visionneuse Piwigo si liée).', 'dame' ); ?>
								</p>
							<?php else : ?>
								<span class="description"><?php esc_html_e( 'Enregistrez d\'abord l\'événement pour générer l\'article bilan.', 'dame' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Saves lifecycle metadata when the agenda post is saved.
	 *
	 * @param int $post_id Agenda post ID.
	 */
	public function save( int $post_id ): void {
		$nonce = isset( $_POST['dame_agenda_lifecycle_nonce'] ) ? sanitize_key( wp_unslash( (string) $_POST['dame_agenda_lifecycle_nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'dame_agenda_lifecycle_nonce_action' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$profiles = $this->profile_service->get_profiles();
		$profile  = isset( $_POST['dame_event_profile'] ) ? sanitize_key( wp_unslash( (string) $_POST['dame_event_profile'] ) ) : 'standard';
		if ( ! isset( $profiles[ $profile ] ) ) {
			$profile = 'standard';
		}
		update_post_meta( $post_id, '_dame_event_profile', $profile );

		$old_linked_page_id = (int) get_post_meta( $post_id, '_dame_linked_landing_page_id', true );
		$linked_page_id     = isset( $_POST['dame_linked_landing_page_id'] ) ? absint( $_POST['dame_linked_landing_page_id'] ) : 0;
		update_post_meta( $post_id, '_dame_linked_landing_page_id', $linked_page_id );

		if ( $old_linked_page_id > 0 && $old_linked_page_id !== $linked_page_id ) {
			wp_cache_delete( 'event_by_landing_page_' . $old_linked_page_id, 'dame_agenda' );
		}
		if ( $linked_page_id > 0 ) {
			wp_cache_delete( 'event_by_landing_page_' . $linked_page_id, 'dame_agenda' );
		}

		$ready_for_listing = ! empty( $_POST['dame_event_ready_for_listing'] );
		if ( ! $ready_for_listing && $linked_page_id > 0 && $linked_page_id !== $old_linked_page_id && 'publish' === get_post_status( $linked_page_id ) ) {
			$ready_for_listing = true;
		}
		update_post_meta( $post_id, '_dame_event_ready_for_listing', $ready_for_listing );

		$banner_id = isset( $_POST['dame_event_banner_id'] ) ? absint( $_POST['dame_event_banner_id'] ) : 0;
		$poster_id = isset( $_POST['dame_event_poster_id'] ) ? absint( $_POST['dame_event_poster_id'] ) : 0;
		update_post_meta( $post_id, '_dame_event_banner_id', $banner_id );
		update_post_meta( $post_id, '_dame_event_poster_id', $poster_id );

		$featured_enabled = ! empty( $_POST['dame_featured_enabled'] );
		$featured_start   = isset( $_POST['dame_featured_start_date'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['dame_featured_start_date'] ) ) : '';
		$featured_end     = isset( $_POST['dame_featured_end_date'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['dame_featured_end_date'] ) ) : '';
		update_post_meta( $post_id, '_dame_featured_enabled', $featured_enabled );
		update_post_meta( $post_id, '_dame_featured_start_date', $featured_start );
		update_post_meta( $post_id, '_dame_featured_end_date', $featured_end );

		$ffe_registered = ! empty( $_POST['dame_ffe_registered'] );
		$ffe_url        = isset( $_POST['dame_ffe_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['dame_ffe_url'] ) ) : '';
		update_post_meta( $post_id, '_dame_ffe_registered', $ffe_registered );
		update_post_meta( $post_id, '_dame_ffe_url', $ffe_url );

		if ( isset( $_POST['dame_piwigo_album_id'] ) ) {
			$old_album_id = (int) get_post_meta( $post_id, '_dame_piwigo_album_id', true );
			$album_id     = absint( $_POST['dame_piwigo_album_id'] );
			$layout       = isset( $_POST['dame_piwigo_layout'] ) ? sanitize_key( wp_unslash( (string) $_POST['dame_piwigo_layout'] ) ) : 'justified';
			if ( ! in_array( $layout, array( 'justified', 'viewer' ), true ) ) {
				$layout = 'justified';
			}

			update_post_meta( $post_id, '_dame_piwigo_album_id', $album_id );
			update_post_meta( $post_id, '_dame_piwigo_source', 'piwigo' );
			update_post_meta( $post_id, '_dame_piwigo_layout', $layout );

			if ( $album_id > 0 && $album_id !== $old_album_id ) {
				( new PiwigoIntegrationService() )->attach_to_season_album( $album_id, (string) get_the_title( $post_id ) );
			}
		}
	}
}
