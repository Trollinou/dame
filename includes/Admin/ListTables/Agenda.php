<?php
/**
 * Agenda List Table Class.
 *
 * @package DAME\Admin\ListTables
 */

declare(strict_types=1);

namespace DAME\Admin\ListTables;

use DAME\Enums\EventChecklistStepStatus;
use DAME\Services\Agenda\ChecklistEvaluator;
use WP_Query;

/**
 * Class Agenda
 * Manages the columns and filters for the Agenda CPT list table.
 */
class Agenda {

	/**
	 * Initialize the list table customizations.
	 */
	public function init(): void {
		add_filter( 'manage_edit-dame_agenda_columns', array( $this, 'set_columns' ) );
		add_action( 'manage_dame_agenda_posts_custom_column', array( $this, 'render_columns' ), 10, 2 );
		add_filter( 'manage_edit-dame_agenda_sortable_columns', array( $this, 'set_sortable_columns' ) );
		add_action( 'restrict_manage_posts', array( $this, 'add_filters' ) );
		add_action( 'pre_get_posts', array( $this, 'filter_and_sort' ) );
		add_filter( 'months_dropdown_results', array( $this, 'suppress_months_dropdown' ), 10, 2 );
	}

	/**
	 * Sets the custom columns for the Agenda CPT.
	 *
	 * @param array<string, mixed> $columns The existing columns.
	 * @return array<string, mixed> The modified columns.
	 */
	public function set_columns( $columns ) {
		$new_columns = array(
			'cb'               => $columns['cb'],
			'title'            => __( 'Titre', 'dame' ),
			'dame_start_date'  => __( 'Date de début', 'dame' ),
			'dame_end_date'    => __( 'Date de fin', 'dame' ),
			'dame_location'    => __( 'Lieu', 'dame' ),
			'dame_category'    => __( 'Catégorie', 'dame' ),
			'dame_preparation' => __( 'Préparation', 'dame' ),
			'dame_actions'     => __( 'Actions', 'dame' ),
		);
		return $new_columns;
	}

	/**
	 * Renders the content for the custom Agenda columns.
	 *
	 * @param string $column The name of the column to render.
	 * @param int    $post_id The ID of the post.
	 */
	public function render_columns( $column, $post_id ): void {
		switch ( $column ) {
			case 'dame_start_date':
				$start_date = get_post_meta( $post_id, '_dame_start_date', true );
				$start_time = get_post_meta( $post_id, '_dame_start_time', true );
				$all_day    = get_post_meta( $post_id, '_dame_all_day', true );

				if ( $start_date ) {
					$timestamp = strtotime( $start_date );
					echo esc_html( date_i18n( get_option( 'date_format' ), $timestamp ) );
					if ( ! $all_day && $start_time ) {
						echo '<br>' . esc_html( $start_time );
					}
				} else {
					echo '—';
				}
				break;

			case 'dame_end_date':
				$end_date = get_post_meta( $post_id, '_dame_end_date', true );
				$end_time = get_post_meta( $post_id, '_dame_end_time', true );
				$all_day  = get_post_meta( $post_id, '_dame_all_day', true );

				if ( $end_date ) {
					$timestamp = strtotime( $end_date );
					echo esc_html( date_i18n( get_option( 'date_format' ), $timestamp ) );
					if ( ! $all_day && $end_time ) {
						echo '<br>' . esc_html( $end_time );
					}
				} else {
					echo '—';
				}
				break;

			case 'dame_location':
				$location = get_post_meta( $post_id, '_dame_location_name', true );
				echo esc_html( $location ? $location : '—' );
				break;

			case 'dame_category':
				$categories = get_the_terms( $post_id, 'dame_agenda_category' );
				if ( ! empty( $categories ) && ! is_wp_error( $categories ) ) {
					$category_links = array();
					foreach ( $categories as $category ) {
						$term_meta = get_option( "taxonomy_{$category->term_id}" );
						$color     = isset( $term_meta['color'] ) && ! empty( $term_meta['color'] ) ? $term_meta['color'] : '#e0e0e0';

						$text_color = \DAME\Core\Utils::get_contrast_color( $color );

						$category_links[] = sprintf(
							'<span style="display: inline-block; background-color: %s; color: %s; padding: 2px 8px; margin: 2px; border-radius: 4px; font-size: 0.9em;">%s</span>',
							esc_attr( $color ),
							esc_attr( $text_color ),
							esc_html( $category->name )
						);
					}
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo implode( ' ', $category_links );
				} else {
					echo '—';
				}
				break;
			case 'dame_preparation':
				$summary = ( new ChecklistEvaluator() )->evaluate_event( (int) $post_id );
				if ( null === $summary ) {
					echo '<span style="color: #8c8f94;">—</span>';
					break;
				}
				$overdue_labels = array();
				foreach ( $summary->tasks as $task ) {
					if ( EventChecklistStepStatus::OVERDUE === $task->status ) {
						$overdue_labels[] = $task->label;
					}
				}
				$ratio_text = sprintf( '%d/%d', $summary->completed_count, $summary->total_applicable_count );
				if ( ! empty( $overdue_labels ) ) {
					$tooltip = __( 'En retard : ', 'dame' ) . implode( ', ', $overdue_labels );
					printf(
						'<span title="%1$s" style="display: inline-block; padding: 2px 8px; border-radius: 999px; font-weight: 600; font-size: 12px; background: #fcf0f1; color: #d63638;">⚠ %2$s</span>',
						esc_attr( $tooltip ),
						esc_html( $ratio_text )
					);
				} else {
					printf(
						'<span style="display: inline-block; padding: 2px 8px; border-radius: 999px; font-weight: 600; font-size: 12px; background: #edfaef; color: #00a32a;">✓ %s</span>',
						esc_html( $ratio_text )
					);
				}
				break;
			case 'dame_actions':
				$duplicate_url = wp_nonce_url(
					admin_url( 'admin.php?action=dame_duplicate_event&post=' . $post_id ),
					'dame_duplicate_event_nonce_' . $post_id,
					'dame_duplicate_nonce'
				);
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<a href="' . esc_url( $duplicate_url ) . '">' . esc_html__( 'Dupliquer', 'dame' ) . '</a>';
				break;
		}
	}

	/**
	 * Makes the custom date columns sortable for the Agenda CPT.
	 *
	 * @param array<string, mixed> $columns The existing sortable columns.
	 * @return array<string, mixed> The modified sortable columns.
	 */
	public function set_sortable_columns( $columns ) {
		$columns['dame_start_date'] = '_dame_start_date';
		$columns['dame_end_date']   = '_dame_end_date';
		return $columns;
	}

	/**
	 * Adds custom filters to the Agenda CPT admin list for category and date range.
	 */
	public function add_filters(): void {
		global $typenow, $wp_locale;

		if ( 'dame_agenda' !== $typenow ) {
			return;
		}

		// --- Category Filter (existing) ---.
		$taxonomy = 'dame_agenda_category';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table GET query filter.
		$selected_category = isset( $_GET[ $taxonomy ] ) ? sanitize_text_field( wp_unslash( $_GET[ $taxonomy ] ) ) : '';
		$category_terms    = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		if ( $category_terms && ! is_wp_error( $category_terms ) ) {
			echo '<select name="' . esc_attr( $taxonomy ) . '" id="' . esc_attr( $taxonomy ) . '" class="postform">';
			echo '<option value="">' . esc_html__( 'Toutes les catégories', 'dame' ) . '</option>';
			foreach ( $category_terms as $term ) {
				printf(
					'<option value="%s"%s>%s</option>',
					esc_attr( $term->slug ),
					selected( $selected_category, $term->slug, false ),
					esc_html( $term->name )
				);
			}
			echo '</select>';
		}

		// --- New Date Range Filter ---.
		global $wpdb, $wp_locale;

		$defaults = $this->get_default_date_range();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table GET query filter.
		$raw_start_month = isset( $_GET['dame_start_month'] ) ? sanitize_text_field( wp_unslash( $_GET['dame_start_month'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table GET query filter.
		$raw_start_year = isset( $_GET['dame_start_year'] ) ? sanitize_text_field( wp_unslash( $_GET['dame_start_year'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table GET query filter.
		$raw_end_month = isset( $_GET['dame_end_month'] ) ? sanitize_text_field( wp_unslash( $_GET['dame_end_month'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table GET query filter.
		$raw_end_year = isset( $_GET['dame_end_year'] ) ? sanitize_text_field( wp_unslash( $_GET['dame_end_year'] ) ) : '';

		$start_month = '' !== $raw_start_month ? $raw_start_month : $defaults['start_month'];
		$start_year  = '' !== $raw_start_year ? $raw_start_year : $defaults['start_year'];
		$end_month   = '' !== $raw_end_month ? $raw_end_month : $defaults['end_month'];
		$end_year    = '' !== $raw_end_year ? $raw_end_year : $defaults['end_year'];

		// Get all distinct years from event start and end dates.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$raw_years = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT YEAR(meta_value) FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s) AND meta_value != '' AND meta_value IS NOT NULL",
				'_dame_start_date',
				'_dame_end_date'
			)
		);

		$years = array_filter( array_map( 'intval', (array) $raw_years ) );

		$needed_years = array(
			(int) wp_date( 'Y' ),
			(int) $start_year,
			(int) $end_year,
		);

		foreach ( $needed_years as $y ) {
			if ( $y > 0 && ! in_array( $y, $years, true ) ) {
				$years[] = $y;
			}
		}

		rsort( $years );

		$months = array();
		for ( $i = 1; $i <= 12; $i++ ) {
			$months[ sprintf( '%02d', $i ) ] = $wp_locale->get_month( $i );
		}

		// Render the dropdowns.
		?>
		<label for="dame_start_month" class="screen-reader-text"><?php esc_html_e( 'Mois de début', 'dame' ); ?></label>
		<select name="dame_start_month" id="dame_start_month">
			<?php foreach ( $months as $month_val => $month_name ) : ?>
				<option value="<?php echo esc_attr( (string) $month_val ); ?>" <?php selected( $start_month, (string) $month_val ); ?>><?php echo esc_html( $month_name ); ?></option>
			<?php endforeach; ?>
		</select>
		<label for="dame_start_year" class="screen-reader-text"><?php esc_html_e( 'Année de début', 'dame' ); ?></label>
		<select name="dame_start_year" id="dame_start_year">
			<?php foreach ( $years as $year ) : ?>
				<option value="<?php echo esc_attr( (string) $year ); ?>" <?php selected( (int) $start_year, (int) $year ); ?>><?php echo esc_html( (string) $year ); ?></option>
			<?php endforeach; ?>
		</select>
		<label for="dame_end_month" class="screen-reader-text"><?php esc_html_e( 'Mois de fin', 'dame' ); ?></label>
		<select name="dame_end_month" id="dame_end_month">
			<?php foreach ( $months as $month_val => $month_name ) : ?>
				<option value="<?php echo esc_attr( (string) $month_val ); ?>" <?php selected( $end_month, (string) $month_val ); ?>><?php echo esc_html( $month_name ); ?></option>
			<?php endforeach; ?>
		</select>
		<label for="dame_end_year" class="screen-reader-text"><?php esc_html_e( 'Année de fin', 'dame' ); ?></label>
		<select name="dame_end_year" id="dame_end_year">
			<?php foreach ( $years as $year ) : ?>
				<option value="<?php echo esc_attr( (string) $year ); ?>" <?php selected( (int) $end_year, (int) $year ); ?>><?php echo esc_html( (string) $year ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
		$export_url = add_query_arg(
			array(
				'action'                       => 'dame_export_agenda_csv',
				'dame_agenda_category'         => $selected_category,
				'dame_start_month'             => $start_month,
				'dame_start_year'              => $start_year,
				'dame_end_month'               => $end_month,
				'dame_end_year'                => $end_year,
				'dame_export_agenda_csv_nonce' => wp_create_nonce( 'dame_export_agenda_csv_action' ),
			),
			admin_url( 'admin.php' )
		);
		?>
		<a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary" style="margin-left: 4px; display: inline-flex; align-items: center; gap: 4px;" title="<?php esc_attr_e( 'Exporter les événements au format Excel (CSV)', 'dame' ); ?>">
			<span class="dashicons dashicons-download" style="font-size: 16px; width: 16px; height: 16px; line-height: 16px;"></span>
			<span><?php esc_html_e( 'Exporter (Excel)', 'dame' ); ?></span>
		</a>
		<?php
	}

	/**
	 * Handles sorting and filtering for the Agenda CPT list.
	 *
	 * @param WP_Query $query The main WP_Query instance.
	 */
	public function filter_and_sort( $query ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table GET query filter.
		if ( ! is_admin() || ! $query->is_main_query() || ! isset( $_GET['post_type'] ) || 'dame_agenda' !== $_GET['post_type'] ) {
			return;
		}

		// Handle sorting: default to ascending (oldest to newest) by start date if orderby is not set.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table GET query filter.
		if ( ! isset( $_GET['orderby'] ) ) {
			$query->set( 'meta_key', '_dame_start_date' );
			$query->set( 'orderby', 'meta_value' );
			$query->set( 'meta_type', 'DATE' );
			$query->set( 'order', 'ASC' );
		} else {
			$orderby = $query->get( 'orderby' );
			if ( '_dame_start_date' === $orderby ) {
				$query->set( 'meta_key', '_dame_start_date' );
				$query->set( 'orderby', 'meta_value' );
				$query->set( 'meta_type', 'DATE' );
			} elseif ( '_dame_end_date' === $orderby ) {
				$query->set( 'meta_key', '_dame_end_date' );
				$query->set( 'orderby', 'meta_value' );
				$query->set( 'meta_type', 'DATE' );
			}
		}

		// Handle category filter.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table GET query filter.
		if ( isset( $_GET['dame_agenda_category'] ) && '' !== $_GET['dame_agenda_category'] ) {
			$tax_query = ! empty( $query->get( 'tax_query' ) ) ? $query->get( 'tax_query' ) : array();
			if ( empty( $tax_query ) ) {
				$tax_query = array( 'relation' => 'AND' );
			}
			$tax_query[] = array(
				'taxonomy' => 'dame_agenda_category',
				'field'    => 'slug',
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table GET query filter.
				'terms'    => sanitize_text_field( wp_unslash( $_GET['dame_agenda_category'] ) ),
			);
			$query->set( 'tax_query', $tax_query );
		}

		// --- Handle Date Range Filter ---.
		$defaults = $this->get_default_date_range();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table GET query filter.
		$raw_start_month = isset( $_GET['dame_start_month'] ) ? sanitize_text_field( wp_unslash( $_GET['dame_start_month'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table GET query filter.
		$raw_start_year = isset( $_GET['dame_start_year'] ) ? sanitize_text_field( wp_unslash( $_GET['dame_start_year'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table GET query filter.
		$raw_end_month = isset( $_GET['dame_end_month'] ) ? sanitize_text_field( wp_unslash( $_GET['dame_end_month'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table GET query filter.
		$raw_end_year = isset( $_GET['dame_end_year'] ) ? sanitize_text_field( wp_unslash( $_GET['dame_end_year'] ) ) : '';

		$start_month = '' !== $raw_start_month ? $raw_start_month : $defaults['start_month'];
		$start_year  = '' !== $raw_start_year ? $raw_start_year : $defaults['start_year'];
		$end_month   = '' !== $raw_end_month ? $raw_end_month : $defaults['end_month'];
		$end_year    = '' !== $raw_end_year ? $raw_end_year : $defaults['end_year'];

		if ( ! empty( $start_month ) && ! empty( $start_year ) && ! empty( $end_month ) && ! empty( $end_year ) ) {
			$start_date_str = $start_year . '-' . $start_month . '-01';
			$end_date_str   = $end_year . '-' . $end_month . '-01';

			$start_ts = strtotime( $start_date_str );
			$end_ts   = strtotime( $end_date_str );
			if ( false !== $start_ts && false !== $end_ts && $start_ts <= $end_ts ) {
				$raw_first = wp_date( 'Y-m-d', $start_ts );
				$raw_last  = wp_date( 'Y-m-t', $end_ts );
				$first_day = false !== $raw_first ? (string) $raw_first : $start_date_str;
				$last_day  = false !== $raw_last ? (string) $raw_last : $end_date_str;

				$meta_query = ! empty( $query->get( 'meta_query' ) ) ? $query->get( 'meta_query' ) : array();
				if ( empty( $meta_query ) ) {
					$meta_query = array( 'relation' => 'AND' );
				} elseif ( ! isset( $meta_query['relation'] ) ) {
					$meta_query['relation'] = 'AND';
				}

				$meta_query[] = array(
					'key'     => '_dame_start_date',
					'value'   => array( $first_day, $last_day ),
					'compare' => 'BETWEEN',
					'type'    => 'DATE',
				);
				$query->set( 'meta_query', $meta_query );
			}
		}
	}

	/**
	 * Gets the default start and end month/year for the agenda filter.
	 *
	 * @return array{start_month: string, start_year: string, end_month: string, end_year: string}
	 */
	private function get_default_date_range(): array {
		global $wpdb;

		$raw_start_m         = wp_date( 'm' );
		$raw_start_y         = wp_date( 'Y' );
		$default_start_month = false !== $raw_start_m ? (string) $raw_start_m : '01';
		$default_start_year  = false !== $raw_start_y ? (string) $raw_start_y : gmdate( 'Y' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$max_date = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(pm.meta_value)
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE p.post_type = %s
				  AND p.post_status NOT IN ('trash', 'auto-draft')
				  AND pm.meta_key IN (%s, %s)",
				'dame_agenda',
				'_dame_start_date',
				'_dame_end_date'
			)
		);

		if ( is_string( $max_date ) && '' !== $max_date ) {
			$max_ts  = strtotime( $max_date );
			$raw_now = wp_date( 'Y-m-t' );
			$now_ts  = strtotime( false !== $raw_now ? $raw_now : gmdate( 'Y-m-t' ) );
			if ( false !== $max_ts && false !== $now_ts && $max_ts > $now_ts ) {
				$formatted_m = wp_date( 'm', $max_ts );
				$formatted_y = wp_date( 'Y', $max_ts );
				if ( false !== $formatted_m && false !== $formatted_y ) {
					$default_end_month = $formatted_m;
					$default_end_year  = $formatted_y;
				} else {
					$default_end_month = $default_start_month;
					$default_end_year  = $default_start_year;
				}
			} else {
				$default_end_month = $default_start_month;
				$default_end_year  = $default_start_year;
			}
		} else {
			$default_end_month = $default_start_month;
			$default_end_year  = $default_start_year;
		}

		return array(
			'start_month' => $default_start_month,
			'start_year'  => $default_start_year,
			'end_month'   => $default_end_month,
			'end_year'    => $default_end_year,
		);
	}

	/**
	 * Suppresses the default months dropdown for the Agenda CPT.
	 *
	 * @param array<string, mixed> $months    The default months list.
	 * @param string               $post_type The current post type.
	 * @return array<string, mixed> The modified months list (empty for our CPT).
	 */
	public function suppress_months_dropdown( $months, $post_type ) {
		if ( 'dame_agenda' === $post_type ) {
			return array();
		}
		return $months;
	}
}
