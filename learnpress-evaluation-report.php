<?php
/**
 * Plugin Name: LearnPress - Evaluation Report
 * Plugin URI:  https://example.com/
 * Description: Export numeric grades (points) for LearnPress quizzes and assignments to an Excel-friendly CSV.
 * Author:      IFTC Developer
 * Version:     4.2.0
 * Author URI:  https://example.com/
 * Tags:        learnpress, lms, gradebook, report, export
 * Text Domain: learnpress-evaluation-report
 * Domain Path: /languages/
 * Require_LP_Version: 4.0.0
 *
 * @package learnpress-evaluation-report
 */

defined( 'ABSPATH' ) || exit;

define( 'LP_ADDON_EVAL_REPORT_PLUGIN_PATH', dirname( __FILE__ ) );
const LP_ADDON_EVAL_REPORT_PLUGIN_FILE = __FILE__;

/**
 * Preload to ensure LearnPress is available before loading the add-on.
 */
class LP_Addon_Evaluation_Report_Preload {
	/**
	 * @var array
	 */
	public static $addon_info = array();

	public function __construct() {
		$can_load = true;

		// Set Base name plugin.
		if ( ! defined( 'LP_ADDON_EVAL_REPORT_BASENAME' ) ) {
			define( 'LP_ADDON_EVAL_REPORT_BASENAME', plugin_basename( LP_ADDON_EVAL_REPORT_PLUGIN_FILE ) );
		}

		// Read plugin header for Require_LP_Version, Version.
		include_once ABSPATH . 'wp-admin/includes/plugin.php';
		self::$addon_info = get_file_data(
			LP_ADDON_EVAL_REPORT_PLUGIN_FILE,
			array(
				'Name'               => 'Plugin Name',
				'Require_LP_Version' => 'Require_LP_Version',
				'Version'            => 'Version',
			)
		);

		if ( ! defined( 'LP_ADDON_EVAL_REPORT_VER' ) ) {
			define( 'LP_ADDON_EVAL_REPORT_VER', self::$addon_info['Version'] );
		}
		if ( ! defined( 'LP_ADDON_EVAL_REPORT_REQUIRE_VER' ) ) {
			define( 'LP_ADDON_EVAL_REPORT_REQUIRE_VER', self::$addon_info['Require_LP_Version'] );
		}

		// Check LearnPress activated.
		if ( ! is_plugin_active( 'learnpress/learnpress.php' ) ) {
			$can_load = false;
		} elseif ( version_compare( LP_ADDON_EVAL_REPORT_REQUIRE_VER, get_option( 'learnpress_version', '3.0.0' ), '>' ) ) {
			$can_load = false;
		}

		if ( ! $can_load ) {
			add_action( 'admin_notices', array( $this, 'show_note_errors_require_lp' ) );
			deactivate_plugins( LP_ADDON_EVAL_REPORT_BASENAME );

			if ( isset( $_GET['activate'] ) ) {
				unset( $_GET['activate'] );
			}
			return;
		}

		// Make sure LearnPress is fully loaded.
		add_action( 'learn-press/ready', array( $this, 'load' ) );
	}

	/**
	 * Load addon.
	 */
	public function load() {
		if ( ! class_exists( 'LP_Addon' ) ) {
			return;
		}

		LP_Addon::load( 'LP_Addon_Evaluation_Report', 'inc/load.php', __FILE__ );
	}

	public function show_note_errors_require_lp() {
		$require = defined( 'LP_ADDON_EVAL_REPORT_REQUIRE_VER' ) ? LP_ADDON_EVAL_REPORT_REQUIRE_VER : '4.0.0';
		$name    = ! empty( self::$addon_info['Name'] ) ? self::$addon_info['Name'] : 'LearnPress - Evaluation Report';
		?>
		<div class="notice notice-error">
			<p><?php echo wp_kses_post( 'Please activate <strong>LearnPress version ' . esc_html( $require ) . ' or later</strong> before activating <strong>' . esc_html( $name ) . '</strong>.' ); ?></p>
		</div>
		<?php
	}
}

new LP_Addon_Evaluation_Report_Preload();
