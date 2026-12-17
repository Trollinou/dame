<?php
/**
 * Event Lifecycle Checklist Metabox.
 *
 * @package DAME\Metaboxes\Agenda
 */

declare(strict_types=1);

namespace DAME\Metaboxes\Agenda;

use DAME\Enums\EventChecklistStepStatus;
use DAME\Services\Agenda\ChecklistEvaluator;
use DAME\Services\Agenda\PiwigoIntegrationService;
use WP_Post;

/**
 * Class ChecklistMetabox
 */
class ChecklistMetabox {

	/**
	 * Checklist evaluator.
	 *
	 * @var ChecklistEvaluator
	 */
	private ChecklistEvaluator $evaluator;

	/**
	 * Constructor.
	 *
	 * @param ChecklistEvaluator|null $evaluator Optional checklist evaluator.
	 */
	public function __construct( ?ChecklistEvaluator $evaluator = null ) {
		$this->evaluator = $evaluator ?? new ChecklistEvaluator();
	}

	/**
	 * Renders the event lifecycle checklist metabox.
	 *
	 * @param WP_Post $post Current agenda post.
	 */
	public function render( WP_Post $post ): void {
		$summary = $this->evaluator->evaluate_event( (int) $post->ID );

		if ( null === $summary ) {
			?>
			<p class="description" style="margin: 0;">
				<?php esc_html_e( 'Profil « Standard » actif : aucune checklist de préparation ni mise en avant automatique n\'est activée. Sélectionnez un gabarit (Stage, Tournoi, Festival…) ci-dessous pour activer le suivi anti-oubli.', 'dame' ); ?>
			</p>
			<?php
			return;
		}

		$skipped_raw = get_post_meta( $post->ID, '_dame_checklist_skipped_steps', true );
		$skipped     = is_array( $skipped_raw ) ? array_map( 'strval', $skipped_raw ) : array();
		$is_saved    = 'auto-draft' !== $post->post_status;
		?>
		<div class="dame-event-checklist-metabox">
			<div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; padding: 10px 12px; background: #f6f7f7; border-left: 4px solid <?php echo $summary->overdue_count > 0 ? '#d63638' : '#00a32a'; ?>; border-radius: 3px;">
				<div>
					<strong><?php echo esc_html( $summary->profile_label ); ?></strong>
					&nbsp;&mdash;&nbsp;
					<span>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: completed count, 2: total count */
								__( 'Avancement : %1$d / %2$d étapes', 'dame' ),
								$summary->completed_count,
								$summary->total_applicable_count
							)
						);
						?>
					</span>
				</div>
				<div>
					<?php if ( $summary->overdue_count > 0 ) : ?>
						<span style="color: #d63638; font-weight: 600;">
							⚠
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: overdue tasks count */
									__( '%d étape(s) en retard', 'dame' ),
									$summary->overdue_count
								)
							);
							?>
						</span>
					<?php else : ?>
						<span style="color: #00a32a; font-weight: 600;">✓ <?php esc_html_e( 'À jour sur les jalons', 'dame' ); ?></span>
					<?php endif; ?>
				</div>
			</div>

			<table class="widefat striped">
				<thead>
					<tr>
						<th style="width: 110px;"><?php esc_html_e( 'Statut', 'dame' ); ?></th>
						<th><?php esc_html_e( 'Étape', 'dame' ); ?></th>
						<th style="width: 115px;"><?php esc_html_e( 'Jalon', 'dame' ); ?></th>
						<th><?php esc_html_e( 'Action rapide', 'dame' ); ?></th>
						<th style="width: 90px;"><?php esc_html_e( 'Option', 'dame' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $summary->tasks as $task ) : ?>
						<?php
						$is_skipped = in_array( $task->key, $skipped, true );
						$badge      = $this->get_status_badge( $task->status );
						$due_label  = $task->due_date ? date_i18n( 'd/m/Y', strtotime( $task->due_date ) ) : '—';
						?>
						<tr>
							<td>
								<span style="display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; background: <?php echo esc_attr( $badge['bg'] ); ?>; color: <?php echo esc_attr( $badge['color'] ); ?>;">
									<?php echo esc_html( $badge['text'] ); ?>
								</span>
							</td>
							<td>
								<strong><?php echo esc_html( $task->label ); ?></strong>
								<?php if ( '' !== $task->detail ) : ?>
									<br><span class="description"><?php echo esc_html( $task->detail ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( $due_label ); ?></td>
							<td><?php $this->render_quick_action( (int) $post->ID, $task->key, $is_saved ); ?></td>
							<td>
								<?php if ( $is_saved ) : ?>
									<?php
									$toggle_url = wp_nonce_url(
										admin_url( 'admin-post.php?action=dame_toggle_checklist_step&event_id=' . $post->ID . '&step=' . $task->key ),
										'dame_toggle_step_' . $post->ID . '_' . $task->key
									);
									?>
									<a href="<?php echo esc_url( $toggle_url ); ?>" class="button button-small">
										<?php echo $is_skipped ? esc_html__( 'Réactiver', 'dame' ) : esc_html__( 'N/A', 'dame' ); ?>
									</a>
								<?php else : ?>
									<span class="description">—</span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Renders a 1-click quick action button or anchor for a checklist step.
	 *
	 * @param int    $event_id Agenda post ID.
	 * @param string $step_key Step technical key.
	 * @param bool   $is_saved Whether the event post is saved.
	 */
	private function render_quick_action( int $event_id, string $step_key, bool $is_saved ): void {
		switch ( $step_key ) {
			case 'location':
				echo '<a href="#dame_agenda_details_metabox" class="button button-small">' . esc_html__( 'Compléter le lieu', 'dame' ) . '</a>';
				break;

			case 'ffe':
			case 'media':
			case 'featured_home':
				echo '<a href="#dame_agenda_lifecycle_metabox" class="button button-small">' . esc_html__( 'Configurer', 'dame' ) . '</a>';
				break;

			case 'landing_page':
				$page_id = (int) get_post_meta( $event_id, '_dame_linked_landing_page_id', true );
				if ( $page_id > 0 ) {
					echo '<a href="' . esc_url( (string) get_edit_post_link( $page_id ) ) . '" class="button button-small">' . esc_html__( 'Ouvrir la Page WP', 'dame' ) . '</a>';
				} else {
					echo '<a href="' . esc_url( admin_url( 'post-new.php?post_type=page' ) ) . '" target="_blank" class="button button-small">' . esc_html__( 'Créer une Page WP', 'dame' ) . '</a>';
				}
				break;

			case 'helloasso':
				echo '<a href="#dame_agenda_ticketing_metabox" class="button button-small">' . esc_html__( 'Billetterie HelloAsso', 'dame' ) . '</a>';
				break;

			case 'promo_mailing':
				if ( $is_saved && current_user_can( 'edit_dame_messages' ) ) {
					$promo_url = wp_nonce_url(
						admin_url( 'admin-post.php?action=dame_create_event_promo&event_id=' . $event_id ),
						'dame_create_event_promo_' . $event_id
					);
					echo '<a href="' . esc_url( $promo_url ) . '" class="button button-small button-primary">' . esc_html__( 'Préparer la promo', 'dame' ) . '</a>';
				} else {
					echo '<span class="description">' . esc_html__( 'Enregistrez d\'abord', 'dame' ) . '</span>';
				}
				break;

			case 'benevolat':
				$b_id = (int) get_post_meta( $event_id, '_dame_linked_benevolat_id', true );
				if ( $b_id > 0 ) {
					echo '<a href="' . esc_url( (string) get_edit_post_link( $b_id ) ) . '" class="button button-small">' . esc_html__( 'Modifier l\'appel', 'dame' ) . '</a>';
				} elseif ( $is_saved ) {
					$b_url = wp_nonce_url(
						admin_url( 'admin-post.php?action=dame_create_event_benevolat&event_id=' . $event_id ),
						'dame_create_event_benevolat_' . $event_id
					);
					echo '<a href="' . esc_url( $b_url ) . '" class="button button-small button-primary">' . esc_html__( 'Créer l\'appel à bénévoles', 'dame' ) . '</a>';
				} else {
					echo '<span class="description">' . esc_html__( 'Enregistrez d\'abord', 'dame' ) . '</span>';
				}
				break;

			case 'piwigo':
				if ( ! PiwigoIntegrationService::is_available() ) {
					echo '<span class="description">' . esc_html__( 'EG Media / Piwigo non configuré', 'dame' ) . '</span>';
					break;
				}
				$album_id = (int) get_post_meta( $event_id, '_dame_piwigo_album_id', true );
				if ( $album_id > 0 && $is_saved ) {
					$clear_url = wp_nonce_url(
						admin_url( 'admin-post.php?action=dame_clear_event_piwigo_cache&event_id=' . $event_id ),
						'dame_clear_event_piwigo_cache_' . $event_id
					);
					echo '<a href="' . esc_url( $clear_url ) . '" class="button button-small">' . esc_html__( 'Rafraîchir le cache photos', 'dame' ) . '</a>';
				} elseif ( $is_saved ) {
					$create_album_url = wp_nonce_url(
						admin_url( 'admin-post.php?action=dame_create_event_piwigo_album&event_id=' . $event_id ),
						'dame_create_event_piwigo_album_' . $event_id
					);
					echo '<a href="' . esc_url( $create_album_url ) . '" class="button button-small button-primary">' . esc_html__( 'Créer l\'album Piwigo', 'dame' ) . '</a>';
				} else {
					echo '<span class="description">' . esc_html__( 'Enregistrez d\'abord', 'dame' ) . '</span>';
				}
				break;

			case 'recap_post':
				$recap_id = (int) get_post_meta( $event_id, '_dame_linked_recap_post_id', true );
				if ( $recap_id > 0 && 'trash' !== get_post_status( $recap_id ) ) {
					echo '<a href="' . esc_url( (string) get_edit_post_link( $recap_id ) ) . '" class="button button-small">' . esc_html__( 'Modifier le bilan', 'dame' ) . '</a>';
				} elseif ( $is_saved ) {
					$recap_url = wp_nonce_url(
						admin_url( 'admin-post.php?action=dame_create_event_recap&event_id=' . $event_id ),
						'dame_create_event_recap_' . $event_id
					);
					echo '<a href="' . esc_url( $recap_url ) . '" class="button button-small button-primary">' . esc_html__( 'Créer l\'article bilan', 'dame' ) . '</a>';
				} else {
					echo '<span class="description">' . esc_html__( 'Enregistrez d\'abord', 'dame' ) . '</span>';
				}
				break;
		}
	}

	/**
	 * Maps step status enum to display badge styling.
	 *
	 * @param EventChecklistStepStatus $status Step status.
	 * @return array{text: string, bg: string, color: string}
	 */
	private function get_status_badge( EventChecklistStepStatus $status ): array {
		return match ( $status ) {
			EventChecklistStepStatus::DONE           => array(
				'text'  => '✓ ' . __( 'Fait', 'dame' ),
				'bg'    => '#edfaef',
				'color' => '#00a32a',
			),
			EventChecklistStepStatus::OVERDUE        => array(
				'text'  => '⚠ ' . __( 'En retard', 'dame' ),
				'bg'    => '#fcf0f1',
				'color' => '#d63638',
			),
			EventChecklistStepStatus::UPCOMING       => array(
				'text'  => '○ ' . __( 'À venir', 'dame' ),
				'bg'    => '#f0f0f1',
				'color' => '#50575e',
			),
			EventChecklistStepStatus::NOT_APPLICABLE => array(
				'text'  => '— ' . __( 'N/A', 'dame' ),
				'bg'    => '#f6f7f7',
				'color' => '#8c8f94',
			),
		};
	}
}
