<?php
/**
 * Personal data tools and the privacy policy text.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

use AlderFinch\Estimates\Data\Lead_Repository;
use AlderFinch\Estimates\Pricing\Price_Book;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks leads into Tools → Export Personal Data and Erase Personal Data, and suggests a privacy policy section.
 *
 * @phpstan-import-type Lead from Lead_Repository
 */
final class Privacy {

	public const GROUP_ID = 'af-estimates-leads';
	public const PER_PAGE = 20;

	/**
	 * Stores leads.
	 *
	 * @var Lead_Repository
	 */
	private Lead_Repository $leads;

	/**
	 * Project type names.
	 *
	 * @var Price_Book
	 */
	private Price_Book $book;

	/**
	 * Months leads are kept.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Creates the privacy tools.
	 *
	 * @param Lead_Repository $leads    Stores leads.
	 * @param Price_Book      $book     Project type names.
	 * @param Settings        $settings Months leads are kept.
	 */
	public function __construct( Lead_Repository $leads, Price_Book $book, Settings $settings ) {
		$this->leads    = $leads;
		$this->book     = $book;
		$this->settings = $settings;
	}

	/**
	 * Adds the exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Registered exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_exporter( array $exporters ): array {
		$exporters['af-estimates'] = array(
			'exporter_friendly_name' => __( 'Estimate requests', 'af-estimates' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Adds the eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Registered erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_eraser( array $erasers ): array {
		$erasers['af-estimates'] = array(
			'eraser_friendly_name' => __( 'Estimate requests', 'af-estimates' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Exports the leads sent from an email address, one page at a time.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page number, from 1.
	 * @return array{data: list<array{group_id: string, group_label: string, item_id: string, data: list<array{name: string, value: string}>}>, done: bool}
	 */
	public function export( string $email, int $page = 1 ): array {
		$leads = $this->leads->find_by_email( $email, self::PER_PAGE, ( max( 1, $page ) - 1 ) * self::PER_PAGE );
		$items = array();

		foreach ( $leads as $lead ) {
			$items[] = array(
				'group_id'    => self::GROUP_ID,
				'group_label' => __( 'Estimate requests', 'af-estimates' ),
				'item_id'     => 'af-lead-' . $lead['reference'],
				'data'        => $this->export_fields( $lead ),
			);
		}

		return array(
			'data' => $items,
			'done' => count( $leads ) < self::PER_PAGE,
		);
	}

	/**
	 * The fields exported for one lead.
	 *
	 * @param Lead $lead The lead.
	 * @return list<array{name: string, value: string}>
	 */
	public function export_fields( array $lead ): array {
		$answers = array();
		foreach ( Lead_Repository::decode( $lead['answers'] ) as $question => $answer ) {
			$answers[] = $question . ' ' . (string) $answer;
		}

		$fields = array(
			__( 'Reference', 'af-estimates' )     => $lead['reference'],
			__( 'Received', 'af-estimates' )      => self::local_time( $lead['created_at'] ),
			__( 'Name', 'af-estimates' )          => $lead['name'],
			__( 'Email', 'af-estimates' )         => $lead['email'],
			__( 'Phone', 'af-estimates' )         => $lead['phone'],
			__( 'ZIP', 'af-estimates' )           => $lead['zip'],
			__( 'Project', 'af-estimates' )       => $this->book->project_type_label( $lead['project_type'] ),
			__( 'Description', 'af-estimates' )   => $lead['description'],
			__( 'Home built', 'af-estimates' )    => Labels::of( Labels::home_built(), $lead['home_built'] ),
			__( 'Start', 'af-estimates' )         => Labels::of( Labels::start(), $lead['start_window'] ),
			__( 'Finishes', 'af-estimates' )      => Labels::of( Labels::finish(), $lead['finish'] ),
			__( 'Answers', 'af-estimates' )       => implode( "\n", $answers ),
			__( 'Estimate', 'af-estimates' )      => null !== $lead['estimate_low'] && null !== $lead['estimate_high'] ? Money::range( $lead['estimate_low'], $lead['estimate_high'] ) : '',
			__( 'Consent given', 'af-estimates' ) => self::local_time( $lead['consent_at'] ),
		);

		$data = array();
		foreach ( $fields as $name => $value ) {
			if ( '' !== $value ) {
				$data[] = array(
					'name'  => (string) $name,
					'value' => $value,
				);
			}
		}

		return $data;
	}

	/**
	 * Deletes the leads sent from an email address, with their history.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page number; every call deletes the next batch.
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public function erase( string $email, int $page = 1 ): array {
		unset( $page ); // Each call deletes from the start, because the previous batch is gone.

		$leads   = $this->leads->find_by_email( $email, self::PER_PAGE );
		$removed = $this->leads->delete( array_map( static fn( array $lead ): int => $lead['id'], $leads ) );

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $leads ) < self::PER_PAGE,
		);
	}

	/**
	 * Suggests a section for the site's privacy policy.
	 */
	public function add_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$months = $this->settings->retention_months();
		$text   = '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text for the estimate form:', 'af-estimates' ) . '</p>'
			. '<strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'af-estimates' ) . ' </strong>'
			. '<p>' . esc_html__( 'When you ask for an estimate, we keep your name, email address, phone number (if you give one), ZIP code and the description of your project, together with the estimate we send you.', 'af-estimates' ) . '</p>'
			. '<p>' . esc_html__( 'With your consent, your description and project details (not your name, email or phone) are sent to Anthropic’s Claude API, which suggests items from our price book. Every price comes from our own price book.', 'af-estimates' ) . '</p>'
			. '<p>' . esc_html__( 'Your request is also sent to our customer management system so we can follow up.', 'af-estimates' ) . '</p>'
			/* translators: %d: number of months. */
			. '<p>' . esc_html( sprintf( _n( 'We delete estimate requests %d month after they arrive. You can ask us for a copy of your data, or to delete it sooner, at any time.', 'We delete estimate requests %d months after they arrive. You can ask us for a copy of your data, or to delete it sooner, at any time.', $months, 'af-estimates' ), $months ) ) . '</p>';

		wp_add_privacy_policy_content( __( 'Alder & Finch Estimates', 'af-estimates' ), wp_kses_post( $text ) );
	}

	/**
	 * A stored UTC time in the site's time zone.
	 *
	 * @param string $utc 'Y-m-d H:i:s' in UTC.
	 */
	public static function local_time( string $utc ): string {
		$timestamp = strtotime( $utc . ' UTC' );

		return false === $timestamp ? '' : (string) wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $timestamp );
	}
}
