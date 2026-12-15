<?php
/**
 * Stores a lead's history.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Webhook attempts, status changes and emails, one row each, shown on the lead page.
 *
 * @phpstan-type Event array{id: int, lead_id: int, type: string, data: array<string, mixed>, created_at: string}
 */
final class Event_Repository {

	public const TYPES = array( 'webhook_attempt', 'status_change', 'email' );

	/**
	 * Records an event.
	 *
	 * @param int                  $lead_id    Lead id.
	 * @param string               $type       One of TYPES.
	 * @param array<string, mixed> $data       Details, stored as JSON.
	 * @param string               $created_at When it happened, 'Y-m-d H:i:s' in UTC; now when empty.
	 * @return int The new event's id.
	 *
	 * @throws \InvalidArgumentException When the type is not one of TYPES.
	 */
	public function add( int $lead_id, string $type, array $data, string $created_at = '' ): int {
		global $wpdb;

		if ( ! in_array( $type, self::TYPES, true ) ) {
			throw new \InvalidArgumentException( sprintf( 'Unknown lead event type "%s".', esc_html( $type ) ) );
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
			Schema::events_table(),
			array(
				'lead_id'    => $lead_id,
				'type'       => $type,
				'data'       => wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
				'created_at' => '' !== $created_at ? $created_at : gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%s', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * A lead's events, oldest first, optionally of one type.
	 *
	 * @param int    $lead_id Lead id.
	 * @param string $type    Only events of this type; all when empty.
	 * @return list<Event>
	 */
	public function for_lead( int $lead_id, string $type = '' ): array {
		global $wpdb;

		$table = Schema::events_table();

		if ( '' === $type ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE lead_id = %d ORDER BY created_at ASC, id ASC", $lead_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; the name comes from Schema.
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE lead_id = %d AND type = %s ORDER BY created_at ASC, id ASC", $lead_id, $type ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; the name comes from Schema.
		}

		return array_values( array_map( array( $this, 'hydrate' ), is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * The most recent event of a type, or null.
	 *
	 * @param int    $lead_id Lead id.
	 * @param string $type    Event type.
	 * @return Event|null
	 */
	public function latest( int $lead_id, string $type ): ?array {
		global $wpdb;

		$table = Schema::events_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE lead_id = %d AND type = %s ORDER BY created_at DESC, id DESC LIMIT 1", $lead_id, $type ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; the name comes from Schema.

		return is_array( $row ) ? $this->hydrate( $row ) : null;
	}

	/**
	 * Deletes every event of the given leads.
	 *
	 * @param list<int> $lead_ids Lead ids.
	 */
	public function delete_for_leads( array $lead_ids ): void {
		global $wpdb;

		if ( array() === $lead_ids ) {
			return;
		}

		$table        = Schema::events_table();
		$placeholders = implode( ',', array_fill( 0, count( $lead_ids ), '%d' ) );

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE lead_id IN ({$placeholders})", $lead_ids ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Custom table; one %d per id.
	}

	/**
	 * Turns a database row into an event.
	 *
	 * @param array<string, mixed> $row Database row.
	 * @return Event
	 */
	private function hydrate( array $row ): array {
		$data = json_decode( (string) ( $row['data'] ?? '' ), true );

		return array(
			'id'         => (int) ( $row['id'] ?? 0 ),
			'lead_id'    => (int) ( $row['lead_id'] ?? 0 ),
			'type'       => (string) ( $row['type'] ?? '' ),
			'data'       => is_array( $data ) ? $data : array(),
			'created_at' => (string) ( $row['created_at'] ?? '' ),
		);
	}
}
