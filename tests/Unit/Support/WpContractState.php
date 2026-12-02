<?php
/**
 * Shared in-memory WordPress state for Offline Season Contract unit tests.
 *
 * @package DAME\Tests\Unit\Support
 */

declare(strict_types=1);

namespace DAME\Tests\Unit\Support;

use WP_Term;

/**
 * Class WpContractState
 */
final class WpContractState {

	/**
	 * Object cache store: [group][key] => mixed.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public static array $cache = array();

	/**
	 * Registered filter callbacks: [hook][priority][] => array{callback: callable, accepted_args: int}.
	 *
	 * @var array<string, array<int, list<array{callback: callable, accepted_args: int}>>>
	 */
	public static array $filters = array();

	/**
	 * Registered terms indexed by taxonomy and term_id.
	 *
	 * @var array<string, array<int, WP_Term>>
	 */
	public static array $terms_by_id = array();

	/**
	 * Registered terms indexed by taxonomy and name.
	 *
	 * @var array<string, array<string, WP_Term>>
	 */
	public static array $terms_by_name = array();

	/**
	 * Post-term IDs indexed by post_id and taxonomy.
	 *
	 * @var array<int, array<string, list<int>>>
	 */
	public static array $post_terms = array();

	/**
	 * Autosave post IDs.
	 *
	 * @var array<int, bool>
	 */
	public static array $autosaves = array();

	/**
	 * Revision post IDs.
	 *
	 * @var array<int, bool>
	 */
	public static array $revisions = array();

	/**
	 * Resets all shared in-memory state.
	 */
	public static function reset(): void {
		self::$cache         = array();
		self::$filters       = array();
		self::$terms_by_id   = array();
		self::$terms_by_name = array();
		self::$post_terms    = array();
		self::$autosaves     = array();
		self::$revisions     = array();
	}

	/**
	 * Registers a WP_Term in both ID and name lookups.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $name     Term name.
	 * @param string $slug     Term slug.
	 * @param string $taxonomy Taxonomy slug.
	 * @return WP_Term
	 */
	public static function register_term( int $term_id, string $name, string $slug, string $taxonomy ): WP_Term {
		$term           = new WP_Term();
		$term->term_id  = $term_id;
		$term->name     = $name;
		$term->slug     = $slug;
		$term->taxonomy = $taxonomy;

		self::$terms_by_id[ $taxonomy ][ $term_id ] = $term;
		self::$terms_by_name[ $taxonomy ][ $name ]  = $term;

		return $term;
	}
}
