<?php
/**
 * WooCommerce Settings Page — SimpleCirc
 *
 * Adds a "SimpleCirc" tab under WooCommerce > Settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SimpleCirc_Settings extends WC_Settings_Page {

	public function __construct() {
		$this->id    = 'simplecirc';
		$this->label = __( 'SimpleCirc', 'wc-simplecirc' );
		parent::__construct();
		add_action( 'admin_footer', array( $this, 'output_admin_js' ) );
	}

	public function get_settings() {
		return apply_filters( 'woocommerce_simplecirc_settings', array(

			array(
				'title' => __( 'SimpleCirc Integration', 'wc-simplecirc' ),
				'type'  => 'title',
				'desc'  => __( 'Connect WooCommerce to SimpleCirc. Your API token and IDs can be found under Account Settings > API tab in SimpleCirc.', 'wc-simplecirc' ),
				'id'    => 'simplecirc_section_title',
			),

			array(
				'title'    => __( 'API Token', 'wc-simplecirc' ),
				'type'     => 'password',
				'desc'     => __( 'Your SimpleCirc API token (Account Settings > API).', 'wc-simplecirc' ),
				'desc_tip' => true,
				'id'       => 'simplecirc_api_token',
				'default'  => '',
			),

			array(
				'title'    => __( 'Publication ID', 'wc-simplecirc' ),
				'type'     => 'text',
				'desc'     => __( 'The numeric ID of your publication in SimpleCirc. Pre-filled for Performance VW.', 'wc-simplecirc' ),
				'desc_tip' => true,
				'id'       => 'simplecirc_publication_id',
				'default'  => '5146',
			),

			array(
				'type' => 'sectionend',
				'id'   => 'simplecirc_section_end',
			),

			array(
				'title' => __( 'Region & Postage IDs', 'wc-simplecirc' ),
				'type'  => 'title',
				'desc'  => __( 'Select which region this store serves, then enter the postage IDs for that region. For the USA/Canada/Rest of World store, separate IDs are required for USA+Canada and Rest of World.', 'wc-simplecirc' ),
				'id'    => 'simplecirc_postage_section',
			),

			array(
				'title'    => __( 'Store Region', 'wc-simplecirc' ),
				'type'     => 'select',
				'desc'     => __( 'Which region does this WooCommerce store serve?', 'wc-simplecirc' ),
				'desc_tip' => true,
				'id'       => 'simplecirc_region',
				'default'  => 'us_can_row',
				'options'  => array(
					'uk'         => __( 'United Kingdom', 'wc-simplecirc' ),
					'eu'         => __( 'European Union', 'wc-simplecirc' ),
					'us_can_row' => __( 'USA / Canada / Rest of World', 'wc-simplecirc' ),
				),
			),

			array(
				'title'    => __( 'Postage ID - Print', 'wc-simplecirc' ),
				'type'     => 'text',
				'desc'     => __( 'SimpleCirc postage ID for Print subscriptions. On the USA/Canada/RoW store this applies to Rest of World orders.', 'wc-simplecirc' ),
				'desc_tip' => true,
				'id'       => 'simplecirc_postage_print',
				'default'  => '',
			),

			array(
				'title'    => __( 'Postage ID - Digital', 'wc-simplecirc' ),
				'type'     => 'text',
				'desc'     => __( 'SimpleCirc postage ID for Digital subscriptions. On the USA/Canada/RoW store this applies to Rest of World orders.', 'wc-simplecirc' ),
				'desc_tip' => true,
				'id'       => 'simplecirc_postage_digital',
				'default'  => '',
			),

			array(
				'title'    => __( 'Postage ID - Print + Digital', 'wc-simplecirc' ),
				'type'     => 'text',
				'desc'     => __( 'SimpleCirc postage ID for Print + Digital subscriptions. On the USA/Canada/RoW store this applies to Rest of World orders.', 'wc-simplecirc' ),
				'desc_tip' => true,
				'id'       => 'simplecirc_postage_print_digital',
				'default'  => '',
			),

			array(
				'title'    => __( 'USA/Canada - Postage ID - Print', 'wc-simplecirc' ),
				'type'     => 'text',
				'desc'     => __( 'Postage ID for Print subscriptions shipped to USA or Canada.', 'wc-simplecirc' ),
				'desc_tip' => true,
				'id'       => 'simplecirc_postage_uscan_print',
				'default'  => '',
			),

			array(
				'title'    => __( 'USA/Canada - Postage ID - Digital', 'wc-simplecirc' ),
				'type'     => 'text',
				'desc'     => __( 'Postage ID for Digital subscriptions for USA or Canada customers.', 'wc-simplecirc' ),
				'desc_tip' => true,
				'id'       => 'simplecirc_postage_uscan_digital',
				'default'  => '',
			),

			array(
				'title'    => __( 'USA/Canada - Postage ID - Print + Digital', 'wc-simplecirc' ),
				'type'     => 'text',
				'desc'     => __( 'Postage ID for Print + Digital subscriptions shipped to USA or Canada.', 'wc-simplecirc' ),
				'desc_tip' => true,
				'id'       => 'simplecirc_postage_uscan_print_digital',
				'default'  => '',
			),

			array(
				'type' => 'sectionend',
				'id'   => 'simplecirc_postage_section_end',
			),

			array(
				'title' => __( 'Logging', 'wc-simplecirc' ),
				'type'  => 'title',
				'id'    => 'simplecirc_logging_section',
			),

			array(
				'title'   => __( 'Enable Logging', 'wc-simplecirc' ),
				'type'    => 'checkbox',
				'label'   => __( 'Log SimpleCirc API activity to WooCommerce > Status > Logs', 'wc-simplecirc' ),
				'id'      => 'simplecirc_logging_enabled',
				'default' => 'yes',
			),

			array(
				'type' => 'sectionend',
				'id'   => 'simplecirc_logging_section_end',
			),

			array(
				'title' => __( 'Test Connection', 'wc-simplecirc' ),
				'type'  => 'title',
				'desc'  => '<button type="button" id="simplecirc-test-btn" class="button button-secondary">Test API Connection</button> <span id="simplecirc-test-result" style="margin-left:10px;"></span>',
				'id'    => 'simplecirc_test_section',
			),

			array(
				'type' => 'sectionend',
				'id'   => 'simplecirc_test_section_end',
			),

		) );
	}

	/**
	 * Output all JS in the admin footer, only on the SimpleCirc settings tab.
	 */
	public function output_admin_js() {
		$screen = get_current_screen();
		$tab    = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';

		if ( ! $screen || $screen->id !== 'woocommerce_page_wc-settings' || $tab !== 'simplecirc' ) {
			return;
		}
		?>
		<script>
		(function() {

			/* Data passed from PHP */
			var simpleCircData = {
				ajaxUrl : '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>'

			};

			/* --- Region toggle --- */
			var uscanIds = [
				'simplecirc_postage_uscan_print',
				'simplecirc_postage_uscan_digital',
				'simplecirc_postage_uscan_print_digital'
			];
			var labelMap = {
				'simplecirc_postage_print':         { normal: 'Postage ID - Print',           row: 'Rest of World - Postage ID - Print' },
				'simplecirc_postage_digital':       { normal: 'Postage ID - Digital',         row: 'Rest of World - Postage ID - Digital' },
				'simplecirc_postage_print_digital': { normal: 'Postage ID - Print + Digital', row: 'Rest of World - Postage ID - Print + Digital' }
			};

			function getRow( id ) {
				var el = document.getElementById( id );
				return el ? el.closest( 'tr' ) : null;
			}

			function updateVisibility() {
				var regionEl = document.getElementById( 'simplecirc_region' );
				if ( ! regionEl ) { return; }
				var isUsCanRow = ( regionEl.value === 'us_can_row' );

				Object.keys( labelMap ).forEach( function( id ) {
					var row = getRow( id );
					if ( row ) {
						var th = row.querySelector( 'th label' ) || row.querySelector( 'th' );
						if ( th ) { th.textContent = isUsCanRow ? labelMap[ id ].row : labelMap[ id ].normal; }
					}
				} );

				uscanIds.forEach( function( id ) {
					var row = getRow( id );
					if ( row ) { row.style.display = isUsCanRow ? '' : 'none'; }
				} );
			}

			/* --- Test connection button --- */
			function initTestBtn() {
				var btn    = document.getElementById( 'simplecirc-test-btn' );
				var result = document.getElementById( 'simplecirc-test-result' );
				if ( ! btn || ! result ) { return; }

				btn.addEventListener( 'click', function() {
					result.style.color = '#666';
					result.textContent = 'Testing...';

					var params = new URLSearchParams();
					params.append( 'action', 'simplecirc_test_connection' );

					fetch( simpleCircData.ajaxUrl, {
						method  : 'POST',
						headers : { 'Content-Type': 'application/x-www-form-urlencoded' },
						body    : params.toString()
					} )
					.then( function( r ) {
						if ( ! r.ok ) { throw new Error( 'HTTP ' + r.status ); }
						return r.json();
					} )
					.then( function( d ) {
						result.textContent = d.message;
						result.style.color = d.success ? 'green' : 'red';
					} )
					.catch( function( err ) {
						result.textContent = 'Request failed: ' + err.message;
						result.style.color = 'red';
					} );
				} );
			}

			document.addEventListener( 'DOMContentLoaded', function() {
				updateVisibility();
				var regionEl = document.getElementById( 'simplecirc_region' );
				if ( regionEl ) { regionEl.addEventListener( 'change', updateVisibility ); }
				initTestBtn();
			} );

		})();
		</script>
		<?php
	}
}
