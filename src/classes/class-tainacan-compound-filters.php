<?php
/**
 * Same-occurrence rule for filters on children of a compound metadatum.
 *
 * @package Tainacan
 */

namespace Tainacan;

defined( 'ABSPATH' ) or die( 'No script kiddies please!' );

/**
 * Filters on child metadata of the same compound metadatum match the same occurrence.
 *
 * A compound metadatum stores each child value in its own postmeta row, whose meta_key
 * is the child metadatum ID. For each occurrence, a parent row (meta_key = compound
 * metadatum ID) keeps a serialized array with the meta_id of the child rows of that
 * occurrence, e.g. a:2:{i:0;i:1201;i:1;i:1202;}.
 *
 * WP_Query joins each meta_query clause independently. Without this class, filtering
 * by "Name = Ana" and "Role = Author" also returns an item whose occurrences are
 * "Ana, Illustrator" and "Bruno, Author". Here, when two or more clauses of a meta
 * query target children of the same compound metadatum, the rows they matched must be
 * listed in the same parent row. No table is added: the check reads the parent row,
 * only for the items that already passed the other clauses.
 *
 * The same rule narrows the facet of a child metadatum: once a sibling is filtered,
 * its values come only from the occurrences that match the sibling clause.
 *
 * Disable with: add_filter( 'tainacan-compound-filters-same-occurrence', '__return_false' );
 */
class Compound_Filters {

	/**
	 * Comparisons that select rows. Only rows selected by a clause can be checked
	 * against an occurrence; negative comparisons (!=, NOT IN, NOT EXISTS...) are left as they are.
	 */
	const OCCURRENCE_COMPARES = array( '=', 'IN', 'LIKE', 'BETWEEN', '>', '>=', '<', '<=', 'EXISTS', 'REGEXP', 'RLIKE' );

	/**
	 * Compound parent of each metadatum already looked up in this request.
	 *
	 * @var array<int, int>
	 */
	private static $compound_parents = array();

	/**
	 * Whether filters on children of a compound metadatum must match the same occurrence.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) apply_filters( 'tainacan-compound-filters-same-occurrence', true );
	}

	/**
	 * Returns the ID of the compound metadatum that contains a metadatum.
	 *
	 * @param int|string $metadatum_id Metadatum ID, as used in meta_query keys.
	 *
	 * @return int The compound metadatum ID, or 0 when the metadatum is not inside one.
	 */
	public static function get_compound_parent_id( $metadatum_id ) {
		if ( ! is_numeric( $metadatum_id ) || (int) $metadatum_id <= 0 ) {
			return 0;
		}
		$metadatum_id = (int) $metadatum_id;

		if ( isset( self::$compound_parents[ $metadatum_id ] ) ) {
			return self::$compound_parents[ $metadatum_id ];
		}

		$parent_id = 0;
		$metadatum = Repositories\Metadata::get_instance()->fetch( $metadatum_id );
		if ( $metadatum instanceof Entities\Metadatum && (int) $metadatum->get_parent() > 0 ) {
			$parent = Repositories\Metadata::get_instance()->fetch( (int) $metadatum->get_parent() );
			if ( $parent instanceof Entities\Metadatum && 'Tainacan\Metadata_Types\Compound' === $parent->get_metadata_type() ) {
				$parent_id = (int) $parent->get_id();
			}
		}

		self::$compound_parents[ $metadatum_id ] = $parent_id;
		return $parent_id;
	}

	/**
	 * Adds the same-occurrence condition to the SQL of an items meta query.
	 *
	 * Hooked to 'get_meta_sql' by Repositories\Items::fetch() only while it runs its
	 * WP_Query, so other queries are not touched.
	 *
	 * @param array  $sql               Array with 'join' and 'where' clauses.
	 * @param array  $queries           The meta query, first-order clauses and nested groups.
	 * @param string $type              Meta type ('post' for items).
	 * @param string $primary_table     Primary table name.
	 * @param string $primary_id_column Primary ID column.
	 * @param object $context           The WP_Query being built.
	 *
	 * @return array
	 */
	public static function filter_meta_sql( $sql, $queries, $type, $primary_table, $primary_id_column, $context = null ) {
		if ( 'post' !== $type || ! is_array( $sql ) || ! $context instanceof \WP_Query || ! $context->meta_query instanceof \WP_Meta_Query ) {
			return $sql;
		}
		if ( ! self::is_items_query( $context ) || ! self::is_flat_and_query( $queries ) || ! self::is_enabled() ) {
			return $sql;
		}

		$aliases_by_parent = array();
		foreach ( $context->meta_query->get_clauses() as $clause ) {
			if ( ! self::is_occurrence_clause( $clause ) || empty( $clause['alias'] ) ) {
				continue;
			}
			$parent_id = self::get_compound_parent_id( $clause['key'] );
			if ( $parent_id > 0 ) {
				$aliases_by_parent[ $parent_id ][ $clause['alias'] ] = $clause['alias'];
			}
		}

		global $wpdb;
		$index = 0;
		foreach ( $aliases_by_parent as $parent_id => $aliases ) {
			if ( count( $aliases ) < 2 ) {
				continue;
			}
			$occurrence = 'tnc_occurrence_' . ( $index++ );
			$conditions = array();
			foreach ( $aliases as $alias ) {
				$conditions[] = self::get_listed_in_occurrence_sql( $occurrence, $alias . '.meta_id' );
			}
			// $parent_id is an integer and the aliases come from WP_Meta_Query.
			$sql['where'] .= " AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} {$occurrence}"
				. " WHERE {$occurrence}.post_id = {$primary_table}.{$primary_id_column}"
				. " AND {$occurrence}.meta_key = '" . (int) $parent_id . "'"
				. ' AND ' . implode( ' AND ', $conditions ) . ' )';
		}

		return $sql;
	}

	/**
	 * SQL condition that narrows the values of a child metadatum facet to the
	 * occurrences that match the filters on its siblings.
	 *
	 * @param int|string $metadatum_id   The metadatum whose values are listed.
	 * @param array      $items_filter   Items query args used by the facet (current metadatum already removed).
	 * @param string     $values_alias   Alias of the postmeta table that holds the listed values.
	 *
	 * @return string SQL starting with " AND ", or an empty string when nothing applies.
	 */
	public static function get_facet_values_sql( $metadatum_id, $items_filter, $values_alias ) {
		if ( ! is_array( $items_filter ) || empty( $items_filter['meta_query'] ) || ! is_array( $items_filter['meta_query'] ) ) {
			return '';
		}
		$meta_query = self::unwrap_single_group( $items_filter['meta_query'] );
		if ( ! self::is_flat_and_query( $meta_query ) || ! self::is_enabled() ) {
			return '';
		}
		$parent_id = self::get_compound_parent_id( $metadatum_id );
		if ( $parent_id <= 0 ) {
			return '';
		}

		global $wpdb;
		$sibling_conditions = array();
		foreach ( $meta_query as $key => $clause ) {
			if ( 'relation' === $key || ! self::is_occurrence_clause( $clause ) ) {
				continue;
			}
			if ( (int) $clause['key'] === (int) $metadatum_id || self::get_compound_parent_id( $clause['key'] ) !== $parent_id ) {
				continue;
			}

			// WP_Meta_Query writes the comparison (type cast, IN, LIKE, BETWEEN) the
			// same way the items query does. The alias of its postmeta table is read
			// back from the clause (a single clause keeps the table name).
			$sibling_query = new \WP_Meta_Query( array( $clause ) );
			$sibling_sql   = $sibling_query->get_sql( 'post', 'tnc_sibling_post', 'ID' );
			if ( empty( $sibling_sql['where'] ) ) {
				continue;
			}
			$sibling_clauses = $sibling_query->get_clauses();
			$sibling_clause  = reset( $sibling_clauses );
			$sibling_alias   = ! empty( $sibling_clause['alias'] ) ? $sibling_clause['alias'] : $wpdb->postmeta;

			$sibling_conditions[] = "EXISTS ( SELECT 1 FROM {$wpdb->posts} tnc_sibling_post {$sibling_sql['join']}"
				. ' WHERE tnc_sibling_post.ID = tnc_occurrence.post_id'
				. " {$sibling_sql['where']}"
				. ' AND ' . self::get_listed_in_occurrence_sql( 'tnc_occurrence', $sibling_alias . '.meta_id' ) . ' )';
		}

		if ( empty( $sibling_conditions ) ) {
			return '';
		}

		// $parent_id is an integer; $values_alias is set by the caller.
		return " AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} tnc_occurrence"
			. " WHERE tnc_occurrence.post_id = {$values_alias}.post_id"
			. " AND tnc_occurrence.meta_key = '" . (int) $parent_id . "'"
			. ' AND ' . self::get_listed_in_occurrence_sql( 'tnc_occurrence', $values_alias . '.meta_id' )
			. ' AND ' . implode( ' AND ', $sibling_conditions ) . ' )';
	}

	/**
	 * Condition: the parent row lists the given meta_id.
	 *
	 * The parent row is a serialized array of integers (i:1201;). The string form
	 * (s:4:"1201";) is also accepted, for values saved by other code paths.
	 *
	 * @param string $occurrence_alias Alias of the parent postmeta row.
	 * @param string $meta_id_column   Column holding the child meta_id.
	 *
	 * @return string
	 */
	private static function get_listed_in_occurrence_sql( $occurrence_alias, $meta_id_column ) {
		return "( {$occurrence_alias}.meta_value LIKE CONCAT('%;i:', {$meta_id_column}, ';%')"
			. " OR {$occurrence_alias}.meta_value LIKE CONCAT('%:\"', {$meta_id_column}, '\";%') )";
	}

	/**
	 * Whether a meta query clause selects rows that can be checked against an occurrence.
	 *
	 * @param mixed $clause Meta query clause.
	 *
	 * @return bool
	 */
	private static function is_occurrence_clause( $clause ) {
		if ( ! is_array( $clause ) || ! isset( $clause['key'] ) || ! is_numeric( $clause['key'] ) ) {
			return false;
		}
		$compare = isset( $clause['compare'] ) ? strtoupper( (string) $clause['compare'] ) : ( isset( $clause['value'] ) && is_array( $clause['value'] ) ? 'IN' : '=' );
		return in_array( $compare, self::OCCURRENCE_COMPARES, true );
	}

	/**
	 * Whether a meta query is a single AND group of clauses.
	 *
	 * Nested groups and OR relations are left as they are: the same-occurrence rule
	 * is only clear when every clause must match.
	 *
	 * @param array $queries Meta query.
	 *
	 * @return bool
	 */
	private static function is_flat_and_query( $queries ) {
		$queries = self::unwrap_single_group( $queries );
		if ( ! is_array( $queries ) ) {
			return false;
		}
		if ( isset( $queries['relation'] ) && 'AND' !== strtoupper( (string) $queries['relation'] ) ) {
			return false;
		}
		foreach ( $queries as $key => $clause ) {
			if ( 'relation' === $key ) {
				continue;
			}
			if ( ! is_array( $clause ) || ( ! isset( $clause['key'] ) && ! isset( $clause['value'] ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Returns the inner group of a meta query that only wraps one group.
	 *
	 * WP_Meta_Query::parse_query_vars() wraps the meta_query arg with the "primary"
	 * clause built from meta_key, meta_value and meta_compare. The REST API always
	 * sends meta_compare, so that clause exists without a key and is dropped by
	 * sanitize_query(), which leaves a group with a single child and relation OR.
	 * A relation between a single child has no effect, so the child is what counts.
	 *
	 * @param mixed $queries Meta query.
	 *
	 * @return mixed
	 */
	private static function unwrap_single_group( $queries ) {
		while ( is_array( $queries ) ) {
			$children = array();
			foreach ( $queries as $key => $child ) {
				if ( 'relation' !== $key ) {
					$children[] = $child;
				}
			}
			if ( 1 !== count( $children ) || ! is_array( $children[0] ) || isset( $children[0]['key'] ) || isset( $children[0]['value'] ) ) {
				break;
			}
			$queries = $children[0];
		}
		return $queries;
	}

	/**
	 * Whether a WP_Query only looks for Tainacan items.
	 *
	 * @param \WP_Query $query Query being built.
	 *
	 * @return bool
	 */
	private static function is_items_query( $query ) {
		$post_types = (array) $query->get( 'post_type' );
		if ( empty( $post_types ) ) {
			return false;
		}
		foreach ( $post_types as $post_type ) {
			if ( ! is_string( $post_type ) || ! preg_match( '/^' . preg_quote( Entities\Collection::$db_identifier_prefix, '/' ) . '\d+' . preg_quote( Entities\Collection::$db_identifier_sufix, '/' ) . '$/', $post_type ) ) {
				return false;
			}
		}
		return true;
	}
}
