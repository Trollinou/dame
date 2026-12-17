<?php
/**
 * In-memory wpdb test double evaluating MemberRepository SQL queries.
 *
 * @package DAME\Tests\Unit\Support
 */

declare(strict_types=1);

namespace DAME\Tests\Unit\Support;

use RuntimeException;
use wpdb;

/**
 * Class InMemoryMemberWpdb
 */
final class InMemoryMemberWpdb extends wpdb {

	/**
	 * Total number of executed read queries.
	 */
	public int $query_count = 0;

	/**
	 * History of executed SQL strings.
	 *
	 * @var list<string>
	 */
	public array $queries = array();

	/**
	 * Posts dataset: [post_id => array{ID: int, post_type: string, post_status: string}].
	 *
	 * @var array<int, array{ID: int, post_type: string, post_status: string}>
	 */
	public array $posts_data = array();

	/**
	 * Terms dataset: [term_id => array{term_id: int, name: string, slug: string, taxonomy: string}].
	 *
	 * @var array<int, array{term_id: int, name: string, slug: string, taxonomy: string}>
	 */
	public array $terms_data = array();

	/**
	 * Post -> term_ids relationships: [post_id => list<int>].
	 *
	 * @var array<int, list<int>>
	 */
	public array $relationships = array();

	/**
	 * Adds a post record to the in-memory dataset.
	 *
	 * @param int    $id          Post ID.
	 * @param string $post_type   Post type.
	 * @param string $post_status Post status.
	 */
	public function add_post( int $id, string $post_type = 'adherent', string $post_status = 'publish' ): void {
		$this->posts_data[ $id ] = array(
			'ID'          => $id,
			'post_type'   => $post_type,
			'post_status' => $post_status,
		);
	}

	/**
	 * Adds a taxonomy term to the in-memory dataset.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $name     Term name.
	 * @param string $slug     Term slug.
	 * @param string $taxonomy Taxonomy slug.
	 */
	public function add_term( int $term_id, string $name, string $slug, string $taxonomy ): void {
		$this->terms_data[ $term_id ] = array(
			'term_id'  => $term_id,
			'name'     => $name,
			'slug'     => $slug,
			'taxonomy' => $taxonomy,
		);
	}

	/**
	 * Sets term relationships for a post in a given taxonomy (replaces existing terms in that taxonomy).
	 *
	 * @param int        $post_id  Post ID.
	 * @param string     $taxonomy Taxonomy slug.
	 * @param array<int> $term_ids Term IDs.
	 */
	public function set_post_terms( int $post_id, string $taxonomy, array $term_ids ): void {
		$kept = array();
		foreach ( $this->relationships[ $post_id ] ?? array() as $existing_tid ) {
			if ( ( $this->terms_data[ $existing_tid ]['taxonomy'] ?? '' ) !== $taxonomy ) {
				$kept[] = $existing_tid;
			}
		}

		foreach ( $term_ids as $tid ) {
			$kept[] = (int) $tid;
		}

		$this->relationships[ $post_id ] = array_values( array_unique( $kept ) );
		WpContractState::$post_terms[ $post_id ][ $taxonomy ] = array_values( array_map( 'intval', $term_ids ) );
	}

	/**
	 * Simulates wpdb::prepare() for %i and %d placeholders.
	 *
	 * @param string $query Query with placeholders.
	 * @param mixed  ...$args Replacement arguments.
	 * @return string|null
	 */
	public function prepare( string $query, mixed ...$args ): ?string {
		$index = 0;
		$sql   = (string) preg_replace_callback(
			'/%([id])/',
			static function ( array $matches ) use ( &$index, $args ): string {
				if ( ! array_key_exists( $index, $args ) ) {
					throw new RuntimeException( 'Missing prepare argument at index ' . $index );
				}
				$arg = $args[ $index ];
				++$index;

				if ( 'i' === $matches[1] ) {
					return (string) $arg;
				}

				return (string) (int) $arg;
			},
			$query
		);

		if ( preg_match( '/IN\s*\(\s*\)/i', $sql ) ) {
			throw new RuntimeException( 'Invalid empty IN () clause generated: ' . $sql );
		}

		return $sql;
	}

	/**
	 * Evaluates SELECT DISTINCT p.ID queries.
	 *
	 * @param string|null $query Prepared SQL query.
	 * @param int         $x     Column offset.
	 * @return array<int, int>
	 */
	public function get_col( ?string $query = null, int $x = 0 ): array {
		unset( $x );
		++$this->query_count;
		$sql             = (string) $query;
		$this->queries[] = $sql;

		if (
			str_contains( $sql, 'SELECT DISTINCT p.ID' )
			&& str_contains( $sql, "p.post_type = 'adherent'" )
			&& str_contains( $sql, "p.post_status = 'publish'" )
			&& str_contains( $sql, "tt.taxonomy = 'dame_saison_adhesion'" )
		) {
			$season_ids = $this->extract_in_ids( $sql, 'tt.term_id' );
			$matched    = array();

			foreach ( $this->posts_data as $post_id => $post ) {
				if ( 'adherent' !== $post['post_type'] || 'publish' !== $post['post_status'] ) {
					continue;
				}
				foreach ( $this->relationships[ $post_id ] ?? array() as $tid ) {
					$term = $this->terms_data[ $tid ] ?? null;
					if ( null !== $term && 'dame_saison_adhesion' === $term['taxonomy'] && in_array( $tid, $season_ids, true ) ) {
						$matched[ $post_id ] = $post_id;
						break;
					}
				}
			}

			$ids = array_values( $matched );
			sort( $ids, SORT_NUMERIC );

			return $ids;
		}

		return array();
	}

	/**
	 * Evaluates SELECT tr.object_id AS member_id, t.term_id AS id, t.name AS name, t.slug AS slug queries.
	 *
	 * @param string|null $query  Prepared SQL query.
	 * @param string      $output Output format.
	 * @return array<int, array{member_id: int, id: int, name: string, slug: string}>
	 */
	public function get_results( ?string $query = null, string $output = 'OBJECT' ): array {
		unset( $output );
		++$this->query_count;
		$sql             = (string) $query;
		$this->queries[] = $sql;

		if ( str_contains( $sql, "tt.taxonomy = 'dame_group'" ) && str_contains( $sql, 'tr.object_id IN' ) ) {
			$member_ids = $this->extract_in_ids( $sql, 'tr.object_id' );
			$rows       = array();

			foreach ( $member_ids as $member_id ) {
				foreach ( $this->relationships[ $member_id ] ?? array() as $tid ) {
					$term = $this->terms_data[ $tid ] ?? null;
					if ( null === $term || 'dame_group' !== $term['taxonomy'] ) {
						continue;
					}
					$rows[] = array(
						'member_id' => $member_id,
						'id'        => $term['term_id'],
						'name'      => $term['name'],
						'slug'      => $term['slug'],
					);
				}
			}

			usort(
				$rows,
				static function ( array $a, array $b ): int {
					if ( $a['member_id'] !== $b['member_id'] ) {
						return $a['member_id'] <=> $b['member_id'];
					}
					$name_cmp = strcmp( $a['name'], $b['name'] );
					if ( 0 !== $name_cmp ) {
						return $name_cmp;
					}
					return $a['id'] <=> $b['id'];
				}
			);

			return $rows;
		}

		return array();
	}

	/**
	 * Extracts integers from `<column> IN (1, 2, 3)`.
	 *
	 * @param string $sql    SQL string.
	 * @param string $column Column expression.
	 * @return list<int>
	 */
	private function extract_in_ids( string $sql, string $column ): array {
		$pattern = '/' . preg_quote( $column, '/' ) . '\s+IN\s*\(([^)]+)\)/i';
		if ( ! preg_match( $pattern, $sql, $matches ) ) {
			return array();
		}

		$parts = array_map( 'trim', explode( ',', $matches[1] ) );
		$ids   = array();
		foreach ( $parts as $part ) {
			if ( is_numeric( $part ) ) {
				$ids[] = (int) $part;
			}
		}

		return $ids;
	}
}
