<?php

namespace Tainacan\Tests;

/**
 * "Load filters on demand" setting.
 *
 * @group filters
 */
class Filters_Load_On_Demand extends TAINACAN_UnitTestCase {

	public function tear_down() {
		delete_option( 'tainacan_option_filters_load_on_demand' );
		parent::tear_down();
	}

	public function test_default_is_none() {
		$this->assertSame( 'none', \Tainacan\Settings::get_filters_load_on_demand() );
	}

	public function test_accepted_values() {
		foreach ( [ 'none', 'admin', 'theme', 'both' ] as $value ) {
			update_option( 'tainacan_option_filters_load_on_demand', $value );
			$this->assertSame( $value, \Tainacan\Settings::get_filters_load_on_demand() );
		}
	}

	public function test_unknown_value_falls_back_to_none() {
		update_option( 'tainacan_option_filters_load_on_demand', 'always' );
		$this->assertSame( 'none', \Tainacan\Settings::get_filters_load_on_demand() );

		$this->assertSame( 'none', \Tainacan\Settings::get_instance()->sanitize_filters_load_on_demand( '<b>admin</b>x' ) );
		$this->assertSame( 'theme', \Tainacan\Settings::get_instance()->sanitize_filters_load_on_demand( 'theme' ) );
	}

	public function test_value_reaches_the_javascript_settings() {
		update_option( 'tainacan_option_filters_load_on_demand', 'admin' );
		$settings = \Tainacan\Admin::get_instance()->get_admin_js_localization_params();
		$this->assertSame( 'admin', $settings['filters_load_on_demand'] );
	}
}
