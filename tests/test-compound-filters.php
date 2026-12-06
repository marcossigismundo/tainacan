<?php

namespace Tainacan\Tests;

use Tainacan\Entities\Item_Metadata_Entity;

/**
 * Filters on children of a compound metadatum must match the same occurrence.
 *
 * @group compound_metadatum
 * @group queries
 */
class Compound_Filters extends TAINACAN_UnitTestCase {

	private $collection;
	private $name;
	private $role;
	private $items = [];

	public function setUp(): void {
		parent::setUp();

		$this->collection = $this->tainacan_entity_factory->create_entity(
			'collection',
			array( 'name' => 'Compound filters', 'status' => 'publish' ),
			true
		);

		$participants = $this->tainacan_entity_factory->create_entity(
			'metadatum',
			array(
				'name'          => 'Participants',
				'collection'    => $this->collection,
				'metadata_type' => 'Tainacan\Metadata_Types\Compound',
				'status'        => 'publish',
				'multiple'      => 'yes',
			),
			true
		);

		$this->name = $this->tainacan_entity_factory->create_entity(
			'metadatum',
			array(
				'name'          => 'Name',
				'collection'    => $this->collection,
				'metadata_type' => 'Tainacan\Metadata_Types\Text',
				'status'        => 'publish',
				'parent'        => $participants->get_id(),
			),
			true
		);

		$this->role = $this->tainacan_entity_factory->create_entity(
			'metadatum',
			array(
				'name'          => 'Role',
				'collection'    => $this->collection,
				'metadata_type' => 'Tainacan\Metadata_Types\Text',
				'status'        => 'publish',
				'parent'        => $participants->get_id(),
			),
			true
		);

		// A: Ana is the author and Bruno the illustrator. B: Ana is the illustrator. C: Ana is the author.
		$this->items['A'] = $this->create_item( 'A', [ [ 'Ana', 'Author' ], [ 'Bruno', 'Illustrator' ] ] );
		$this->items['B'] = $this->create_item( 'B', [ [ 'Ana', 'Illustrator' ] ] );
		$this->items['C'] = $this->create_item( 'C', [ [ 'Ana', 'Author' ] ] );
	}

	private function create_item( $title, $occurrences ) {
		$item_metadata_repository = \Tainacan\Repositories\Item_Metadata::get_instance();

		$item = $this->tainacan_entity_factory->create_entity(
			'item',
			array( 'title' => $title, 'collection' => $this->collection, 'status' => 'publish' ),
			true
		);

		foreach ( $occurrences as $occurrence ) {
			$name = new Item_Metadata_Entity( $item, $this->name );
			$name->set_value( $occurrence[0] );
			$name->validate();
			$name = $item_metadata_repository->insert( $name );

			$role = new Item_Metadata_Entity( $item, $this->role, null, $name->get_parent_meta_id() );
			$role->set_value( $occurrence[1] );
			$role->validate();
			$item_metadata_repository->insert( $role );
		}

		return $item;
	}

	private function fetch_titles( $meta_query, $extra_args = [] ) {
		$query = \Tainacan\Repositories\Items::get_instance()->fetch(
			array_merge( [ 'meta_query' => $meta_query, 'posts_per_page' => -1 ], $extra_args ),
			$this->collection->get_id(),
			'WP_Query'
		);
		$titles = wp_list_pluck( $query->posts, 'post_title' );
		sort( $titles );
		return $titles;
	}

	public function test_items_match_the_same_occurrence() {
		$meta_query = [
			[ 'key' => $this->name->get_id(), 'value' => 'Ana' ],
			[ 'key' => $this->role->get_id(), 'value' => 'Illustrator' ],
		];

		$this->assertEquals( [ 'B' ], $this->fetch_titles( $meta_query ), 'Only B has Ana as illustrator.' );

		// The REST API always sends meta_compare. WP_Meta_Query then wraps the clauses
		// in a single-child group with relation OR, which must not hide them.
		$this->assertEquals( [ 'B' ], $this->fetch_titles( $meta_query, [ 'meta_compare' => '=' ] ), 'Same result with the args the REST API sends.' );

		$meta_query[1]['value'] = 'Author';
		$this->assertEquals( [ 'A', 'C' ], $this->fetch_titles( $meta_query ) );

		$meta_query[1]['value'] = [ 'Author', 'Illustrator' ];
		$meta_query[1]['compare'] = 'IN';
		$this->assertEquals( [ 'A', 'B', 'C' ], $this->fetch_titles( $meta_query ) );
	}

	public function test_or_relation_and_single_child_are_unchanged() {
		$this->assertEquals( [ 'A', 'B', 'C' ], $this->fetch_titles( [ [ 'key' => $this->name->get_id(), 'value' => 'Ana' ] ] ) );

		$this->assertEquals( [ 'A', 'B' ], $this->fetch_titles( [
			'relation' => 'OR',
			[ 'key' => $this->name->get_id(), 'value' => 'Bruno' ],
			[ 'key' => $this->role->get_id(), 'value' => 'Illustrator' ],
		] ) );
	}

	public function test_previous_behavior_when_disabled() {
		add_filter( 'tainacan-compound-filters-same-occurrence', '__return_false' );

		$titles = $this->fetch_titles( [
			[ 'key' => $this->name->get_id(), 'value' => 'Ana' ],
			[ 'key' => $this->role->get_id(), 'value' => 'Illustrator' ],
		] );

		remove_filter( 'tainacan-compound-filters-same-occurrence', '__return_false' );

		$this->assertEquals( [ 'A', 'B' ], $titles, 'Disabled: A matches because Ana and the illustrator are in different occurrences.' );
	}

	public function test_facet_values_and_counts_follow_the_occurrence() {
		$metadata_repository = \Tainacan\Repositories\Metadata::get_instance();

		$result = $metadata_repository->fetch_all_metadatum_values( $this->role->get_id(), [
			'collection_id' => $this->collection->get_id(),
			'items_filter'  => [ 'meta_query' => [ [ 'key' => $this->name->get_id(), 'value' => 'Bruno' ] ] ],
			'count_items'   => true,
		] );
		$this->assertEquals( [ 'Illustrator' ], wp_list_pluck( $result['values'], 'value' ), 'Bruno only appears as illustrator.' );
		$this->assertEquals( 1, $result['total'] );

		$result = $metadata_repository->fetch_all_metadatum_values( $this->role->get_id(), [
			'collection_id' => $this->collection->get_id(),
			'items_filter'  => [ 'meta_query' => [ [ 'key' => $this->name->get_id(), 'value' => 'Ana' ] ] ],
			'count_items'   => true,
		] );
		$counts = array_combine( wp_list_pluck( $result['values'], 'value' ), wp_list_pluck( $result['values'], 'total_items' ) );
		ksort( $counts );
		$this->assertEquals( [ 'Author' => 2, 'Illustrator' => 1 ], $counts, 'Ana is the author of A and C and the illustrator of B.' );
	}
}
