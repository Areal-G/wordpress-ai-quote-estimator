<?php
/**
 * One-time admin notices.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Carries a message across the redirect that follows every form post, for the current user only.
 */
final class Notices {

	private const PREFIX = 'af_estimates_notices_';

	/**
	 * Tags allowed in a notice.
	 */
	private const ALLOWED_HTML = array(
		'strong' => array(),
		'code'   => array(),
		'ul'     => array(),
		'li'     => array(),
		'p'      => array(),
	);

	/**
	 * Queues a notice. The message is HTML: escape anything that came from input before passing it.
	 *
	 * @param string $html Message.
	 * @param string $type success, error, warning or info.
	 */
	public static function add( string $html, string $type = 'success' ): void {
		$notices   = self::stored();
		$notices[] = array(
			'type' => in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ? $type : 'info',
			'html' => $html,
		);

		set_transient( self::key(), $notices, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Prints and forgets the queued notices.
	 */
	public static function render(): void {
		$notices = self::stored();

		delete_transient( self::key() );

		foreach ( $notices as $notice ) {
			$role = 'error' === $notice['type'] ? 'alert' : 'status';
			$html = wp_kses( $notice['html'], self::ALLOWED_HTML );

			printf(
				'<div class="notice notice-%1$s is-dismissible" role="%2$s">%3$s</div>',
				esc_attr( $notice['type'] ),
				esc_attr( $role ),
				str_starts_with( $html, '<p>' ) ? $html : '<p>' . $html . '</p>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered by wp_kses above.
			);
		}
	}

	/**
	 * The queued notices.
	 *
	 * @return list<array{type: string, html: string}>
	 */
	private static function stored(): array {
		$stored  = get_transient( self::key() );
		$notices = array();

		foreach ( is_array( $stored ) ? $stored : array() as $notice ) {
			if ( is_array( $notice ) && is_string( $notice['type'] ?? null ) && is_string( $notice['html'] ?? null ) ) {
				$notices[] = array(
					'type' => $notice['type'],
					'html' => $notice['html'],
				);
			}
		}

		return $notices;
	}

	/**
	 * The transient for the current user.
	 */
	private static function key(): string {
		return self::PREFIX . get_current_user_id();
	}
}
