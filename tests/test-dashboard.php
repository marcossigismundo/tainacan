<?php

namespace Tainacan\Tests;

/**
 * @group dashboard
 */
class Test_Dashboard extends TAINACAN_UnitTestCase {

	private function card( $name, $created, $items_count, $is_pinned = false ) {
		return array(
			'name'        => $name,
			'created'     => $created,
			'items_count' => $items_count,
			'is_pinned'   => $is_pinned,
		);
	}

	private function names( array $cards ) {
		return array_column( $cards, 'name' );
	}

	public function test_collection_cards_sorting() {
		$dashboard = \Tainacan\Dashboard::get_instance();
		$cards = array(
			$this->card( 'Pinacoteca', 300, 14 ),
			$this->card( 'Álbuns de família', 100, 7 ),
			$this->card( 'Coleção 10', 200, 7 ),
			$this->card( 'coleção 9', 200, 3 ),
		);

		// Accents and case do not change the alphabetical order, and numbers sort as numbers.
		$this->assertSame( array( 'Álbuns de família', 'coleção 9', 'Coleção 10', 'Pinacoteca' ), $this->names( $dashboard->sort_collection_cards( $cards, 'name-asc' ) ) );
		$this->assertSame( array( 'Pinacoteca', 'Coleção 10', 'coleção 9', 'Álbuns de família' ), $this->names( $dashboard->sort_collection_cards( $cards, 'name-desc' ) ) );

		// Ties are broken by the name.
		$this->assertSame( array( 'Pinacoteca', 'coleção 9', 'Coleção 10', 'Álbuns de família' ), $this->names( $dashboard->sort_collection_cards( $cards, 'newest' ) ) );
		$this->assertSame( array( 'Álbuns de família', 'coleção 9', 'Coleção 10', 'Pinacoteca' ), $this->names( $dashboard->sort_collection_cards( $cards, 'oldest' ) ) );
		$this->assertSame( array( 'Pinacoteca', 'Álbuns de família', 'Coleção 10', 'coleção 9' ), $this->names( $dashboard->sort_collection_cards( $cards, 'most-items' ) ) );

		// An unknown order falls back to the name.
		$this->assertSame( array( 'Álbuns de família', 'coleção 9', 'Coleção 10', 'Pinacoteca' ), $this->names( $dashboard->sort_collection_cards( $cards, 'whatever' ) ) );
	}

	public function test_pinned_collections_come_first_in_any_order() {
		$dashboard = \Tainacan\Dashboard::get_instance();
		$cards = array(
			$this->card( 'Arte sacra', 100, 12 ),
			$this->card( 'Herbário', 200, 6, true ),
			$this->card( 'Gravuras', 300, 13 ),
			$this->card( 'Cerâmica', 400, 15, true ),
		);

		$this->assertSame( array( 'Cerâmica', 'Herbário', 'Arte sacra', 'Gravuras' ), $this->names( $dashboard->sort_collection_cards( $cards, 'name-asc' ) ) );
		$this->assertSame( array( 'Cerâmica', 'Herbário', 'Gravuras', 'Arte sacra' ), $this->names( $dashboard->sort_collection_cards( $cards, 'most-items' ) ) );
	}

	public function test_collections_prefs_are_read_and_sanitized() {
		$dashboard = \Tainacan\Dashboard::get_instance();
		$user_id   = get_current_user_id();

		$this->assertSame( array( 'order' => 'name-asc', 'view' => 'cards', 'pinned' => array() ), $dashboard->get_collections_prefs() );

		update_user_meta( $user_id, 'tainacan_prefs', wp_json_encode( array(
			'dashboard_collections_order'  => 'most-items',
			'dashboard_collections_view'   => 'list',
			'dashboard_pinned_collections' => array( 12, '7', array( 'x' ) ),
			'is_navigation_sidebar_collapsed' => true,
		) ) );
		$this->assertSame( array( 'order' => 'most-items', 'view' => 'list', 'pinned' => array( 12, 7 ) ), $dashboard->get_collections_prefs() );

		update_user_meta( $user_id, 'tainacan_prefs', wp_json_encode( array(
			'dashboard_collections_order'  => '<script>',
			'dashboard_collections_view'   => 'masonry',
			'dashboard_pinned_collections' => 'all',
		) ) );
		$this->assertSame( array( 'order' => 'name-asc', 'view' => 'cards', 'pinned' => array() ), $dashboard->get_collections_prefs() );

		update_user_meta( $user_id, 'tainacan_prefs', 'not json' );
		$this->assertSame( 'name-asc', $dashboard->get_collections_prefs()['order'] );
	}

	public function test_collection_cards_go_to_the_collections_section() {
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		set_current_screen( 'toplevel_page_tainacan_dashboard' );
		global $wp_meta_boxes;
		$wp_meta_boxes = array();

		$collection = $this->tainacan_entity_factory->create_entity(
			'collection',
			array( 'name' => 'Coleção do painel', 'status' => 'publish' ),
			true
		);

		$extra_card = function( $cards ) {
			$cards[] = array(
				'id'      => 'test-extra-card',
				'title'   => 'Extra',
				'content' => '__return_null',
				'color'   => 'purple',
			);
			return $cards;
		};
		add_filter( 'tainacan-dashboard-cards', $extra_card );

		$dashboard = \Tainacan\Dashboard::get_instance();
		$dashboard->register_cards();
		remove_filter( 'tainacan-dashboard-cards', $extra_card );

		$screen_id  = get_current_screen()->id;
		$widget_ids = array();
		foreach ( $wp_meta_boxes[ $screen_id ] as $context ) {
			foreach ( $context as $priority ) {
				$widget_ids = array_merge( $widget_ids, array_keys( $priority ) );
			}
		}

		$this->assertContains( 'test-extra-card', $widget_ids );
		$this->assertNotContains( 'tainacan-dashboard-collection-card-' . $collection->get_id(), $widget_ids );
		$this->assertContains( 'tainacan-dashboard-card--purple', apply_filters( "postbox_classes_{$screen_id}_test-extra-card", array() ) );

		ob_start();
		$dashboard->render_collections_section();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'id="tainacan-dashboard-collection-card-' . $collection->get_id() . '"', $html );
		$this->assertStringContainsString( 'data-name="Coleção do painel"', $html );
		$this->assertStringContainsString( 'data-items-count="0"', $html );
		$this->assertStringContainsString( '#/collections/' . $collection->get_id() . '/items', $html );

		set_current_screen( 'front' );
	}
}
