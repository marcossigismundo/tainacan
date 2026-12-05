<?php

namespace Tainacan\Tests;

/**
 * The blocks assets must carry the plugin version, so that browsers fetch the
 * new bundles (and the chunks they point to) after an update.
 *
 * @group gutenberg_blocks
 */
class Gutenberg_Blocks_Assets extends TAINACAN_UnitTestCase {

	public function test_blocks_assets_are_versioned_with_the_plugin_version() {
		$blocks = \Tainacan\Gutenberg_Blocks::get_instance();
		// The blocks themselves were registered on init, when the plugin loaded.
		$blocks->add_common_theme_scripts();
		$blocks->get_common_theme_styles();
		$blocks->get_common_editor_styles();

		$checked = 0;
		foreach ( array( wp_scripts(), wp_styles() ) as $dependencies ) {
			foreach ( $dependencies->registered as $handle => $asset ) {
				if ( 0 !== strpos( $handle, 'tainacan' ) || empty( $asset->src ) ) {
					continue;
				}
				$this->assertSame( TAINACAN_VERSION, $asset->ver, "Asset {$handle} is not versioned." );
				++$checked;
			}
		}

		$this->assertGreaterThan( 0, $checked );
		$this->assertArrayHasKey( 'tainacan-blocks-common-scripts', wp_scripts()->registered );
	}
}
