<?php
/**
 * Stores leads.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the wp_af_leads table. Every query goes through $wpdb->prepare(); column and order names
 * come from allow-lists, never from the request.
 *
 * @phpstan-type Lead array{
 *     id: int,
 *     reference: string,
 *     token_hash: string,
 *     created_at: string,
 *     updated_at: string,
 *     status: string,
 *     project_type: string,
 *     description: string,
 *     home_built: string,
 *     start_window: string,
 *     zip: string,
 *     finish: string,
 *     name: string,
 *     email: string,
 *     phone: string,
 *     answers: string,
 *     estimate: string|null,
 *     estimate_low: int|null,
 *     estimate_high: int|null,
 *     pricing: string,
 *     pricing_reason: string,
 *     ai_meta: string,
 *     webhook_status: string,
 *     webhook_attempts: int,
 *     notes: string,
 *     consent_at: string,
 *     visitor_hash: string
 * }
 * @phpstan-type Query array{
 *     status?: string,
 *     project_type?: string,
 *     webhook_status?: string,
 *     search?: string,
 *     orderby?: string,
 *     order?: string,
 *     per_page?: int,
 *     page?: int
 * }
 */
final class Lead_Repository {

	/**
	 * Caches the number of new leads for the admin menu badge. Cleared whenever a lead is added, changed or deleted.
	 */
	public const NEW_COUNT_TRANSIENT = 'af_estimates_new_leads';

	public const STATUSES         = array( 'new', 'contacted', 'visit_booked', 'won', 'lost', 'not_a_job' );
	public const WEBHOOK_STATUSES = array( 'pending', 'delivered', 'retrying', 'failed', 'not_sent' );
	public const PRICING          = array( 'ai', 'by_hand', 'none' );

	/**
	 * Columns stored as JSON. Arrays given for these are encoded.
	 */
	private const JSON_COLUMNS = array( 'answers', 'estimate', 'ai_meta' );

	/**
	 * Integer columns, for the $wpdb formats and for typing rows.
	 */
	private const INT_COLUMNS = array( 'id', 'estimate_low', 'estimate_high', 'webhook_attempts' );

	/**
	 * Columns that can be written, with their value when create() is not given one.
	 */
	private const WRITABLE = array(
		'token_hash'       => '',
		'created_at'       => '',
		'status'           => 'new',
		'project_type'     => '',
		'description'      => '',
		'home_built'       => '',
		'start_window'     => '',
		'zip'              => '',
		'finish'           => '',
		'name'             => '',
		'email'            => '',
		'phone'            => '',
		'answers'          => '{}',
		'estimate'         => null,
		'estimate_low'     => null,
		'estimate_high'    => null,
		'pricing'          => 'none',
		'pricing_reason'   => '',
		'ai_meta'          => '{}',
		'webhook_status'   => 'pending',
		'webhook_attempts' => 0,
		'notes'            => '',
		'consent_at'       => '',
		'visitor_hash'     => '',
	);

	/**
	 * Columns the leads list can sort by.
	 */
	public const SORTABLE = array( 'created_at', 'name', 'estimate_low', 'status' );

	/**
	 * Where each lead's history is kept.
	 *
	 * @var Event_Repository
	 */
	private Event_Repository $events;

	/**
	 * Creates the repository.
	 *
	 * @param Event_Repository|null $events Where each lead's history is kept, deleted along with the lead.
	 */
	public function __construct( ?Event_Repository $events = null ) {
		$this->events = $events ?? new Event_Repository();
	}

	/**
	 * Saves a new lead and gives it the next reference for the year, such as AF-2026-0418.
	 *
	 * @param array<string, mixed> $columns Column values; created_at defaults to now (UTC).
	 * @return Lead
	 *
	 * @throws \RuntimeException When the row cannot be written.
	 */
	public function create( array $columns ): array {
		global $wpdb;

		$now    = gmdate( 'Y-m-d H:i:s' );
		$values = array_merge( self::WRITABLE, array_intersect_key( $columns, self::WRITABLE ) );

		$values['created_at'] = '' !== $values['created_at'] ? $values['created_at'] : $now;
		$values['consent_at'] = '' !== $values['consent_at'] ? $values['consent_at'] : $values['created_at'];
		$values['updated_at'] = $now;
		$values               = $this->encode( $values );
		$year                 = wp_date( 'Y', (int) strtotime( $values['created_at'] . ' UTC' ) );

		// Two requests can reach for the same number. The unique key refuses the second insert; when the reference is
		// then taken, that was the clash, so try the next number. Any other failure stops at once. Checking the table
		// rather than the error text works the same on MySQL, MariaDB and SQLite.
		for ( $try = 0; $try < 5; $try++ ) {
			$values['reference'] = sprintf( 'AF-%s-%04d', $year, $this->last_sequence( (string) $year ) + 1 );

			$inserted = $wpdb->insert( Schema::leads_table(), $values, $this->formats( $values ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.

			if ( false !== $inserted ) {
				delete_transient( self::NEW_COUNT_TRANSIENT );

				return $this->find( (int) $wpdb->insert_id ) ?? throw new \RuntimeException( 'The saved lead could not be read back.' );
			}

			if ( null === $this->find_by_reference( $values['reference'] ) ) {
				break;
			}
		}

		throw new \RuntimeException( 'The lead could not be saved: ' . esc_html( (string) $wpdb->last_error ) );
	}

	/**
	 * One lead by id.
	 *
	 * @param int $id Lead id.
	 * @return Lead|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;

		$table = Schema::leads_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; the name comes from Schema.

		return is_array( $row ) ? $this->hydrate( $row ) : null;
	}

	/**
	 * One lead by reference, such as AF-2026-0418.
	 *
	 * @param string $reference Lead reference.
	 * @return Lead|null
	 */
	public function find_by_reference( string $reference ): ?array {
		global $wpdb;

		$table = Schema::leads_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE reference = %s", $reference ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; the name comes from Schema.

		return is_array( $row ) ? $this->hydrate( $row ) : null;
	}

	/**
	 * Changes columns of a lead. Unknown columns are ignored; updated_at is set to now.
	 *
	 * @param int                  $id      Lead id.
	 * @param array<string, mixed> $columns Column values.
	 */
	public function update( int $id, array $columns ): void {
		global $wpdb;

		$values = $this->encode( array_intersect_key( $columns, self::WRITABLE ) );

		$values['updated_at'] = gmdate( 'Y-m-d H:i:s' );

		$wpdb->update( Schema::leads_table(), $values, array( 'id' => $id ), $this->formats( $values ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.

		if ( isset( $values['status'] ) ) {
			delete_transient( self::NEW_COUNT_TRANSIENT );
		}
	}

	/**
	 * Counts one more webhook attempt, but only if no one else has since the lead was read. Two cron runners can
	 * pick up the same event at once; only the one that claims the attempt sends it.
	 *
	 * @param int $id   Lead id.
	 * @param int $seen The attempt count the caller read.
	 * @return bool Whether this caller claimed the attempt.
	 */
	public function claim_webhook_attempt( int $id, int $seen ): bool {
		global $wpdb;

		$table = Schema::leads_table();

		return 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET webhook_attempts = webhook_attempts + 1, updated_at = %s WHERE id = %d AND webhook_attempts = %d", gmdate( 'Y-m-d H:i:s' ), $id, $seen ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; one atomic compare-and-set.
	}

	/**
	 * Deletes leads and their history.
	 *
	 * @param list<int> $ids Lead ids.
	 * @return int How many leads were deleted.
	 */
	public function delete( array $ids ): int {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );

		if ( array() === $ids ) {
			return 0;
		}

		$this->events->delete_for_leads( $ids );
		delete_transient( self::NEW_COUNT_TRANSIENT );

		$table        = Schema::leads_table();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ({$placeholders})", $ids ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Custom table; one %d per id.
	}

	/**
	 * A page of leads for the admin list, with the total that matches.
	 *
	 * @param Query $query Filters, search, order and page.
	 * @return array{rows: list<Lead>, total: int}
	 */
	public function search( array $query ): array {
		global $wpdb;

		list( $where, $params ) = $this->where( $query );

		$table    = Schema::leads_table();
		$orderby  = in_array( $query['orderby'] ?? '', self::SORTABLE, true ) ? $query['orderby'] : 'created_at';
		$order    = 'asc' === strtolower( $query['order'] ?? '' ) ? 'ASC' : 'DESC';
		$per_page = max( 1, min( 200, $query['per_page'] ?? 20 ) );
		$offset   = ( max( 1, $query['page'] ?? 1 ) - 1 ) * $per_page;

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		$total     = (int) $wpdb->get_var( array() === $params ? $count_sql : $wpdb->prepare( $count_sql, $params ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Custom table; $where holds only fixed SQL and placeholders.
		$rows      = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY {$orderby} {$order}, id {$order} LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table; order comes from an allow-list; the replacements are one array.

		return array(
			'rows'  => array_values( array_map( array( $this, 'hydrate' ), is_array( $rows ) ? $rows : array() ) ),
			'total' => $total,
		);
	}

	/**
	 * How many leads are new, for the admin menu badge; cached until a lead is added, changed or deleted.
	 *
	 * @phpstan-impure It reads the database (or the cache), which changes between calls.
	 */
	public function new_count(): int {
		$cached = get_transient( self::NEW_COUNT_TRANSIENT );

		if ( is_numeric( $cached ) ) {
			return (int) $cached;
		}

		$count = $this->status_counts()['new'] ?? 0;
		set_transient( self::NEW_COUNT_TRANSIENT, $count, DAY_IN_SECONDS );

		return $count;
	}

	/**
	 * How many leads have each status, plus "all".
	 *
	 * @return array<string, int>
	 */
	public function status_counts(): array {
		global $wpdb;

		$table  = Schema::leads_table();
		$rows   = $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$table} GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table, no input.
		$counts = array_fill_keys( self::STATUSES, 0 );

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( isset( $counts[ $row['status'] ] ) ) {
				$counts[ $row['status'] ] = (int) $row['total'];
			}
		}

		return array( 'all' => array_sum( $counts ) ) + $counts;
	}

	/**
	 * The columns the summary cards need, for leads received since a moment.
	 *
	 * @param string $since 'Y-m-d H:i:s' in UTC.
	 * @return list<array{status: string, pricing: string, estimate_low: int|null, estimate_high: int|null, webhook_status: string}>
	 */
	public function summary_since( string $since ): array {
		global $wpdb;

		$table = Schema::leads_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT status, pricing, estimate_low, estimate_high, webhook_status FROM {$table} WHERE created_at >= %s", $since ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; the name comes from Schema.
		$list  = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$list[] = array(
				'status'         => (string) $row['status'],
				'pricing'        => (string) $row['pricing'],
				'estimate_low'   => null === $row['estimate_low'] ? null : (int) $row['estimate_low'],
				'estimate_high'  => null === $row['estimate_high'] ? null : (int) $row['estimate_high'],
				'webhook_status' => (string) $row['webhook_status'],
			);
		}

		return $list;
	}

	/**
	 * Ids of leads received before a moment, for the retention purge.
	 *
	 * @param string $before 'Y-m-d H:i:s' in UTC.
	 * @param int    $limit  Most ids to return.
	 * @return list<int>
	 */
	public function ids_created_before( string $before, int $limit = 500 ): array {
		global $wpdb;

		$table = Schema::leads_table();
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE created_at < %s ORDER BY id ASC LIMIT %d", $before, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; the name comes from Schema.

		return array_values( array_map( 'intval', $ids ) );
	}

	/**
	 * Leads sent from one email address, for the personal data exporter and eraser.
	 *
	 * @param string $email  Email address.
	 * @param int    $limit  Page size.
	 * @param int    $offset Rows to skip.
	 * @return list<Lead>
	 */
	public function find_by_email( string $email, int $limit, int $offset = 0 ): array {
		global $wpdb;

		$table = Schema::leads_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE email = %s ORDER BY id ASC LIMIT %d OFFSET %d", $email, $limit, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; the name comes from Schema.

		return array_values( array_map( array( $this, 'hydrate' ), is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * Decodes a JSON column into an array; empty when the column is empty or not valid JSON.
	 *
	 * @param string|null $json Column value.
	 * @return array<mixed>
	 */
	public static function decode( ?string $json ): array {
		$data = null === $json ? null : json_decode( $json, true );

		return is_array( $data ) ? $data : array();
	}

	/**
	 * The WHERE clause and its parameters for list filters and search.
	 *
	 * @param Query $query Filters and search.
	 * @return array{0: string, 1: list<string>}
	 */
	private function where( array $query ): array {
		global $wpdb;

		$where  = array( '1=1' );
		$params = array();

		if ( in_array( $query['status'] ?? '', self::STATUSES, true ) ) {
			$where[]  = 'status = %s';
			$params[] = (string) $query['status'];
		}

		if ( '' !== ( $query['project_type'] ?? '' ) ) {
			$where[]  = 'project_type = %s';
			$params[] = (string) $query['project_type'];
		}

		if ( in_array( $query['webhook_status'] ?? '', self::WEBHOOK_STATUSES, true ) ) {
			$where[]  = 'webhook_status = %s';
			$params[] = (string) $query['webhook_status'];
		}

		$search = trim( $query['search'] ?? '' );

		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(name LIKE %s OR email LIKE %s OR reference LIKE %s OR description LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		return array( implode( ' AND ', $where ), $params );
	}

	/**
	 * The highest sequence number used so far in a year.
	 *
	 * @param string $year Four-digit year.
	 */
	private function last_sequence( string $year ): int {
		global $wpdb;

		$table = Schema::leads_table();

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(CAST(SUBSTRING(reference, 9) AS UNSIGNED)) FROM {$table} WHERE reference LIKE %s", $wpdb->esc_like( 'AF-' . $year . '-' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; the name comes from Schema.
	}

	/**
	 * Encodes array values of JSON columns.
	 *
	 * @param array<string, mixed> $values Column values.
	 * @return array<string, mixed>
	 */
	private function encode( array $values ): array {
		foreach ( self::JSON_COLUMNS as $column ) {
			if ( isset( $values[ $column ] ) && is_array( $values[ $column ] ) ) {
				$values[ $column ] = wp_json_encode( $values[ $column ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			}
		}

		return $values;
	}

	/**
	 * $wpdb formats for the given columns.
	 *
	 * @param array<string, mixed> $values Column values.
	 * @return list<string>
	 */
	private function formats( array $values ): array {
		return array_values( array_map( static fn( string $column ): string => in_array( $column, self::INT_COLUMNS, true ) ? '%d' : '%s', array_keys( $values ) ) );
	}

	/**
	 * Turns a database row into a typed lead.
	 *
	 * @param array<string, mixed> $row Database row.
	 * @return Lead
	 */
	private function hydrate( array $row ): array {
		$text = static fn( string $column ): string => isset( $row[ $column ] ) ? (string) $row[ $column ] : '';

		return array(
			'id'               => (int) $row['id'],
			'reference'        => $text( 'reference' ),
			'token_hash'       => $text( 'token_hash' ),
			'created_at'       => $text( 'created_at' ),
			'updated_at'       => $text( 'updated_at' ),
			'status'           => $text( 'status' ),
			'project_type'     => $text( 'project_type' ),
			'description'      => $text( 'description' ),
			'home_built'       => $text( 'home_built' ),
			'start_window'     => $text( 'start_window' ),
			'zip'              => $text( 'zip' ),
			'finish'           => $text( 'finish' ),
			'name'             => $text( 'name' ),
			'email'            => $text( 'email' ),
			'phone'            => $text( 'phone' ),
			'answers'          => '' !== $text( 'answers' ) ? $text( 'answers' ) : '{}',
			'estimate'         => isset( $row['estimate'] ) ? (string) $row['estimate'] : null,
			'estimate_low'     => isset( $row['estimate_low'] ) ? (int) $row['estimate_low'] : null,
			'estimate_high'    => isset( $row['estimate_high'] ) ? (int) $row['estimate_high'] : null,
			'pricing'          => $text( 'pricing' ),
			'pricing_reason'   => $text( 'pricing_reason' ),
			'ai_meta'          => '' !== $text( 'ai_meta' ) ? $text( 'ai_meta' ) : '{}',
			'webhook_status'   => $text( 'webhook_status' ),
			'webhook_attempts' => (int) ( $row['webhook_attempts'] ?? 0 ),
			'notes'            => $text( 'notes' ),
			'consent_at'       => $text( 'consent_at' ),
			'visitor_hash'     => $text( 'visitor_hash' ),
		);
	}
}
