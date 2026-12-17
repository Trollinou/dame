<?php
/**
 * Main Settings Controller.
 *
 * @package DAME
 */

declare(strict_types=1);

namespace DAME\Admin\Settings;

use DAME\Admin\Settings\Tabs\Association;
use DAME\Admin\Settings\Tabs\Agenda;
use DAME\Admin\Settings\Tabs\Assignation;
use DAME\Admin\Settings\Tabs\Saisons;
use DAME\Admin\Settings\Tabs\Anniversaires;
use DAME\Admin\Settings\Tabs\Paiements;
use DAME\Admin\Settings\Tabs\HelloAsso;
use DAME\Admin\Settings\Tabs\Sauvegarde;
use DAME\Admin\Settings\Tabs\Emails;
use DAME\Admin\Settings\Tabs\Benevolat;
use DAME\Admin\Settings\Tabs\Desinstallation;

/**
 * Class Main
 */
class Main {

	/**
	 * Array of tab instances.
	 *
	 * @var array<string, Association|Agenda|Assignation|Saisons|Benevolat|Anniversaires|Paiements|HelloAsso|Sauvegarde|Emails|Desinstallation>
	 */
	private array $tabs = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Instantiate Tabs.
		$this->tabs['association']     = new Association();
		$this->tabs['agenda']          = new Agenda();
		$this->tabs['assignation']     = new Assignation();
		$this->tabs['saisons']         = new Saisons();
		$this->tabs['benevolat']       = new Benevolat();
		$this->tabs['anniversaires']   = new Anniversaires();
		$this->tabs['paiements']       = new Paiements();
		$this->tabs['helloasso']       = new HelloAsso();
		$this->tabs['sauvegarde']      = new Sauvegarde();
		$this->tabs['emails']          = new Emails();
		$this->tabs['desinstallation'] = new Desinstallation();
	}

	/**
	 * Initialize the settings page.
	 */
	public function init(): void {

		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Register settings for all tabs.
	 */
	public function register_settings(): void {
		// Register the main option group once with explicit autoload => false.
		register_setting(
			'dame_options_group',
			'dame_options',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_options' ),
				'default'           => array(),
				'show_in_rest'      => false,
				'autoload'          => false,
			)
		);

		// Let each tab register its sections and fields.
		foreach ( $this->tabs as $tab ) {
			if ( method_exists( $tab, 'register' ) ) {
				$tab->register();
			}
		}
	}

	/**
	 * Add the options page.
	 */
	public function add_menu(): void {
		add_options_page(
			__( 'Options DAME', 'dame' ),
			__( 'Options DAME', 'dame' ),
			'manage_options',
			'dame-settings',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the options page.
	 */
	public function render_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'association';
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<h2 class="nav-tab-wrapper">
				<?php foreach ( $this->tabs as $slug => $tab_obj ) : ?>
					<a href="?page=dame-settings&tab=<?php echo esc_attr( $slug ); ?>" class="nav-tab <?php echo $active_tab === $slug ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $tab_obj->get_label() ); ?>
					</a>
				<?php endforeach; ?>
			</h2>

			<?php
			$custom_form_tabs = array( 'saisons', 'assignation', 'agenda' );
			if ( ! in_array( $active_tab, $custom_form_tabs, true ) ) :
				?>
				<form action="options.php" method="post">
					<?php settings_fields( 'dame_options_group' ); ?>
			<?php endif; ?>

			<input type="hidden" name="dame_active_tab" value="<?php echo esc_attr( $active_tab ); ?>" />

			<?php
			if ( isset( $this->tabs[ $active_tab ] ) ) {
				$this->tabs[ $active_tab ]->render();
			}
			?>

			<?php if ( ! in_array( $active_tab, $custom_form_tabs, true ) ) : ?>
					<?php submit_button( __( 'Enregistrer les modifications', 'dame' ) ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Sanitize options.
	 *
	 * @param array<string, mixed> $input The input array.
	 * @return array<string, mixed> The sanitized array.
	 */
	public function sanitize_options( $input ) {
		$options = get_option( 'dame_options', array() );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$active_tab = isset( $_POST['dame_active_tab'] ) ? sanitize_key( wp_unslash( $_POST['dame_active_tab'] ) ) : '';

		if ( isset( $this->tabs[ $active_tab ] ) && method_exists( $this->tabs[ $active_tab ], 'sanitize' ) ) {
			$options = $this->tabs[ $active_tab ]->sanitize( $input, $options );
		}

		return $options;
	}
}
