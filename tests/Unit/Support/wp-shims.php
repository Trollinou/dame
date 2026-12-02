<?php
/**
 * PHPUnit-only WordPress function and class shims for Offline Season Contract tests.
 *
 * Loaded explicitly by MemberRepositoryTest and OfflineSeasonContractTest so
 * phpstan's global bootstrap remains untouched.
 *
 * @package DAME\Tests\Unit\Support
 */

declare(strict_types=1);

use DAME\Tests\Unit\Support\WpContractState;

if ( ! class_exists( 'WP_Term', false ) ) {
	class WP_Term {
		public int $term_id = 0;
		public string $name = '';
		public string $slug = '';
		public string $taxonomy = '';
	}
}

if ( ! class_exists( 'WP_Post', false ) ) {
	class WP_Post {
		public int $ID = 0;
		public string $post_type = 'post';
		public string $post_status = 'publish';

		public function __construct( int $id = 0, string $post_type = 'post', string $post_status = 'publish' ) {
			$this->ID          = $id;
			$this->post_type   = $post_type;
			$this->post_status = $post_status;
		}
	}
}

if ( ! class_exists( 'wpdb', false ) ) {
	class wpdb {
		public string $posts = 'wp_posts';
		public string $postmeta = 'wp_postmeta';
		public string $term_relationships = 'wp_term_relationships';
		public string $term_taxonomy = 'wp_term_taxonomy';
		public string $terms = 'wp_terms';

		public function prepare( string $query, mixed ...$args ): string|null {
			return $query;
		}

		/** @return array<int, mixed> */
		public function get_col( ?string $query = null, int $x = 0 ): array {
			return array();
		}

		/** @return array<int, mixed> */
		public function get_results( ?string $query = null, string $output = 'OBJECT' ): array {
			return array();
		}

		public function get_var( ?string $query = null, int $x = 0, int $y = 0 ): mixed {
			return null;
		}
	}
}

if ( ! function_exists( 'wp_cache_get' ) ) {
	function wp_cache_get( int|string $key, string $group = '', bool $force = false, ?bool &$found = null ): mixed {
		$group_key = '' === $group ? 'default' : $group;
		$k         = (string) $key;
		if ( array_key_exists( $group_key, WpContractState::$cache ) && array_key_exists( $k, WpContractState::$cache[ $group_key ] ) ) {
			$found = true;
			return WpContractState::$cache[ $group_key ][ $k ];
		}
		$found = false;
		return false;
	}
}

if ( ! function_exists( 'wp_cache_set' ) ) {
	function wp_cache_set( int|string $key, mixed $data, string $group = '', int $expire = 0 ): bool {
		$group_key = '' === $group ? 'default' : $group;
		WpContractState::$cache[ $group_key ][ (string) $key ] = $data;
		return true;
	}
}

if ( ! function_exists( 'wp_cache_delete' ) ) {
	function wp_cache_delete( int|string $key, string $group = '' ): bool {
		$group_key = '' === $group ? 'default' : $group;
		unset( WpContractState::$cache[ $group_key ][ (string) $key ] );
		return true;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( string $hook_name, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		WpContractState::$filters[ $hook_name ][ $priority ][] = array(
			'callback'      => $callback,
			'accepted_args' => $accepted_args,
		);
		return true;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( string $hook_name, callable $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		return add_filter( $hook_name, $callback, $priority, $accepted_args );
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( string $hook_name, mixed $value, mixed ...$args ): mixed {
		if ( empty( WpContractState::$filters[ $hook_name ] ) ) {
			return $value;
		}
		$priorities = WpContractState::$filters[ $hook_name ];
		ksort( $priorities, SORT_NUMERIC );
		foreach ( $priorities as $callbacks ) {
			foreach ( $callbacks as $entry ) {
				$call_args = array_merge( array( $value ), $args );
				$call_args = array_slice( $call_args, 0, $entry['accepted_args'] );
				$value     = ( $entry['callback'] )( ...$call_args );
			}
		}
		return $value;
	}
}

if ( ! function_exists( 'do_action' ) ) {
	function do_action( string $hook_name, mixed ...$args ): void {
		if ( empty( WpContractState::$filters[ $hook_name ] ) ) {
			return;
		}
		$priorities = WpContractState::$filters[ $hook_name ];
		ksort( $priorities, SORT_NUMERIC );
		foreach ( $priorities as $callbacks ) {
			foreach ( $callbacks as $entry ) {
				$call_args = array_slice( $args, 0, $entry['accepted_args'] );
				( $entry['callback'] )( ...$call_args );
			}
		}
	}
}

if ( ! function_exists( 'get_term' ) ) {
	function get_term( int|WP_Term $term, string $taxonomy = '' ): ?WP_Term {
		if ( $term instanceof WP_Term ) {
			return $term;
		}
		return WpContractState::$terms_by_id[ $taxonomy ][ $term ] ?? null;
	}
}

if ( ! function_exists( 'get_term_by' ) ) {
	function get_term_by( string $field, int|string $value, string $taxonomy = '' ): WP_Term|false {
		if ( 'name' === $field && is_string( $value ) ) {
			return WpContractState::$terms_by_name[ $taxonomy ][ $value ] ?? false;
		}
		if ( 'id' === $field || 'term_id' === $field ) {
			return WpContractState::$terms_by_id[ $taxonomy ][ (int) $value ] ?? false;
		}
		return false;
	}
}

if ( ! function_exists( 'wp_get_post_terms' ) ) {
	function wp_get_post_terms( int $post_id, string|array $taxonomy = 'post_tag', array $args = array() ): array {
		if ( is_string( $taxonomy ) ) {
			return WpContractState::$post_terms[ $post_id ][ $taxonomy ] ?? array();
		}
		return array();
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( mixed $thing ): bool {
		return false;
	}
}

if ( ! function_exists( 'wp_is_post_autosave' ) ) {
	function wp_is_post_autosave( int $post_id ): int|false {
		return ! empty( WpContractState::$autosaves[ $post_id ] ) ? $post_id : false;
	}
}

if ( ! function_exists( 'wp_is_post_revision' ) ) {
	function wp_is_post_revision( int $post_id ): int|false {
		return ! empty( WpContractState::$revisions[ $post_id ] ) ? $post_id : false;
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( string $str ): string {
		return trim( strip_tags( $str ) );
	}
}
