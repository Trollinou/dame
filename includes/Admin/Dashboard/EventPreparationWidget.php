<?php
/**
 * WordPress Dashboard Widget for Major Event Preparation.
 *
 * @package DAME\Admin\Dashboard
 */

declare(strict_types=1);

namespace DAME\Admin\Dashboard;

use DAME\Enums\EventChecklistStepStatus;
use DAME\Services\Agenda\PreparationDashboardService;

/**
 * Class EventPreparationWidget
 */
class EventPreparationWidget {

	/**
	 * Dashboard service.
	 *
	 * @var PreparationDashboardService
	 */
	private PreparationDashboardService $dashboard_service;

	/**
	 * Constructor.
	 *
	 * @param PreparationDashboardService|null $dashboard_service Optional dashboard service.
	 */
	public function __construct( ?PreparationDashboardService $dashboard_service = null ) {
		$this->dashboard_service = $dashboard_service ?? new PreparationDashboardService();
	}

	/**
	 * Registers the dashboard setup hook.
	 */
	public function init(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'register_widget' ) );
	}

	/**
	 * Registers the WordPress dashboard widget for authorized staff roles.
	 */
	public function register_widget(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		wp_add_dashboard_widget(
			'dame_event_preparation_widget',
			__( 'Prochains événements majeurs à préparer', 'dame' ),
			array( $this, 'render' )
		);
	}

	/**
	 * Renders the dashboard widget body.
	 */
	public function render(): void {
		$items = $this->dashboard_service->get_dashboard_items();

		if ( empty( $items ) ) {
			echo '<p class="description">' . esc_html__( 'Aucun événement majeur à préparer dans l\'immédiat.', 'dame' ) . '</p>';
			return;
		}

		foreach ( $items as $item ) {
			$delta_label = $item->days_delta < 0
				? 'J' . $item->days_delta
				: ( 0 === $item->days_delta ? 'J-0' : 'J+' . $item->days_delta );
			$edit_url    = (string) get_edit_post_link( $item->id );
			?>
			<div style="padding: 10px 0; border-bottom: 1px solid #dcdcde;">
				<div style="display: flex; justify-content: space-between; align-items: baseline; gap: 8px;">
					<a href="<?php echo esc_url( $edit_url ); ?>" style="font-weight: 600;">
						<?php echo esc_html( $item->title ); ?>
					</a>
					<span style="font-size: 12px; white-space: nowrap;">
						<span style="background: #f0f0f1; padding: 1px 6px; border-radius: 3px;"><?php echo esc_html( $item->profile_label ); ?></span>
						<strong><?php echo esc_html( $delta_label ); ?></strong>
					</span>
				</div>
				<div style="font-size: 12px; color: #50575e; margin: 4px 0;">
					<?php echo esc_html( date_i18n( 'd/m/Y', strtotime( $item->start_date ) ) ); ?>
					&bull;
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: completed count, 2: total count */
							__( '%1$d/%2$d étapes', 'dame' ),
							$item->completed_count,
							$item->total_applicable_count
						)
					);
					?>
					<?php if ( $item->overdue_count > 0 ) : ?>
						&bull;
						<span style="color: #d63638; font-weight: 600;">
							⚠
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: overdue count */
									__( '%d en retard', 'dame' ),
									$item->overdue_count
								)
							);
							?>
						</span>
					<?php endif; ?>
				</div>
				<div style="display: flex; flex-wrap: wrap; gap: 4px; margin-top: 4px;">
					<?php foreach ( $item->tasks as $task ) : ?>
						<?php
						if ( EventChecklistStepStatus::NOT_APPLICABLE === $task->status ) {
							continue;
						}
						$prefix = match ( $task->status ) {
							EventChecklistStepStatus::DONE     => '✓',
							EventChecklistStepStatus::OVERDUE  => '⚠',
							EventChecklistStepStatus::UPCOMING => '○',
						};
						$color = match ( $task->status ) {
							EventChecklistStepStatus::DONE     => '#00a32a',
							EventChecklistStepStatus::OVERDUE  => '#d63638',
							EventChecklistStepStatus::UPCOMING => '#50575e',
						};
	?>
						<span style="font-size: 11px; color: <?php echo esc_attr( $color ); ?>; background: #f6f7f7; padding: 1px 6px; border-radius: 3px;">
							<?php echo esc_html( $prefix . ' ' . $task->label ); ?>
						</span>
					<?php endforeach; ?>
				</div>
			</div>
			<?php
		}
	}
}
