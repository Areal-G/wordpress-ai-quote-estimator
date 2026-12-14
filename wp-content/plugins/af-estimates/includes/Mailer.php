<?php
/**
 * Emails about leads.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

use AlderFinch\Estimates\Data\Event_Repository;
use AlderFinch\Estimates\Data\Lead_Repository;
use AlderFinch\Estimates\Pricing\Price_Book;

defined( 'ABSPATH' ) || exit;

/**
 * Plain-text emails: the owner's new-lead notice, and the visitor's copy of the estimate (or the receipt for a
 * request priced by hand). Every send is logged on the lead.
 *
 * @phpstan-import-type Lead from Lead_Repository
 */
final class Mailer {

	public const OWNER_NOTICE    = 'owner_notice';
	public const VISITOR_COPY    = 'visitor_copy';
	public const VISITOR_RECEIPT = 'visitor_receipt';

	/**
	 * The owner's settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Project type names and units.
	 *
	 * @var Price_Book
	 */
	private Price_Book $book;

	/**
	 * Where sends are logged.
	 *
	 * @var Event_Repository
	 */
	private Event_Repository $events;

	/**
	 * Creates the mailer.
	 *
	 * @param Settings         $settings The owner's settings.
	 * @param Price_Book       $book     Project type names and units.
	 * @param Event_Repository $events   Where sends are logged.
	 */
	public function __construct( Settings $settings, Price_Book $book, Event_Repository $events ) {
		$this->settings = $settings;
		$this->book     = $book;
		$this->events   = $events;
	}

	/**
	 * Tells the owner about a new lead.
	 *
	 * @param Lead $lead The new lead.
	 */
	public function notify_owner( array $lead ): bool {
		$project = $this->book->project_type_label( $lead['project_type'] );

		if ( 'ai' === $lead['pricing'] && null !== $lead['estimate_low'] && null !== $lead['estimate_high'] ) {
			/* translators: 1: visitor's name, 2: project type, 3: price range. */
			$subject = sprintf( __( 'New lead: %1$s, %2$s, %3$s', 'af-estimates' ), $lead['name'], $project, Money::range( $lead['estimate_low'], $lead['estimate_high'] ) );
		} else {
			/* translators: 1: visitor's name, 2: project type. */
			$subject = sprintf( __( 'New lead to price by hand: %1$s, %2$s', 'af-estimates' ), $lead['name'], $project );
		}

		$lines = array(
			/* translators: %s: lead reference. */
			sprintf( __( 'Reference: %s', 'af-estimates' ), $lead['reference'] ),
			/* translators: %s: visitor's name. */
			sprintf( __( 'Name: %s', 'af-estimates' ), $lead['name'] ),
			/* translators: %s: email address. */
			sprintf( __( 'Email: %s', 'af-estimates' ), $lead['email'] ),
			/* translators: %s: phone number. */
			sprintf( __( 'Phone: %s', 'af-estimates' ), '' !== $lead['phone'] ? $lead['phone'] : __( 'Not given', 'af-estimates' ) ),
			/* translators: %s: ZIP code. */
			sprintf( __( 'ZIP: %s', 'af-estimates' ), $lead['zip'] ),
			/* translators: %s: project type. */
			sprintf( __( 'Project: %s', 'af-estimates' ), $project ),
			/* translators: %s: when the home was built. */
			sprintf( __( 'Home built: %s', 'af-estimates' ), Labels::of( Labels::home_built(), $lead['home_built'] ) ),
			/* translators: %s: when the visitor wants to start. */
			sprintf( __( 'Start: %s', 'af-estimates' ), Labels::of( Labels::start(), $lead['start_window'] ) ),
			/* translators: %s: finish level. */
			sprintf( __( 'Finishes: %s', 'af-estimates' ), Labels::of( Labels::finish(), $lead['finish'] ) ),
			'',
			$lead['description'],
			'',
		);

		if ( 'by_hand' === $lead['pricing'] ) {
			/* translators: %s: why the lead needs pricing by hand. */
			$lines[] = sprintf( __( 'Price this one by hand: %s.', 'af-estimates' ), Labels::of( Labels::pricing_reasons(), $lead['pricing_reason'] ) );
			/* translators: %s: date and time. */
			$lines[] = sprintf( __( 'The visitor was told to expect a reply by %s.', 'af-estimates' ), $this->reply_by_text( $lead['pricing_reason'] ) );
			$lines[] = '';
		}

		/* translators: %s: link to the lead in the dashboard. */
		$lines[] = sprintf( __( 'Open the lead: %s', 'af-estimates' ), admin_url( 'admin.php?page=af-estimates&lead=' . $lead['id'] ) );

		$headers = array( sprintf( 'Reply-To: %s <%s>', $this->header_text( $lead['name'] ), $lead['email'] ) );

		return $this->send( $lead['id'], self::OWNER_NOTICE, $this->settings->notify_email(), $subject, $lines, $headers );
	}

	/**
	 * Emails the visitor their estimate, or a receipt when the lead is priced by hand.
	 *
	 * @param Lead $lead The lead.
	 */
	public function send_visitor_copy( array $lead ): bool {
		$estimate = Lead_Repository::decode( $lead['estimate'] );

		if ( 'ai' === $lead['pricing'] && array() !== $estimate ) {
			return $this->send( $lead['id'], self::VISITOR_COPY, $lead['email'], $this->estimate_subject( $lead ), $this->estimate_lines( $lead, $estimate ) );
		}

		return $this->send( $lead['id'], self::VISITOR_RECEIPT, $lead['email'], $this->receipt_subject( $lead ), $this->receipt_lines( $lead ) );
	}

	/**
	 * When the visitor was last emailed successfully, as a Unix time, or null.
	 *
	 * @param int $lead_id Lead id.
	 */
	public function last_visitor_email_time( int $lead_id ): ?int {
		$last = null;

		foreach ( $this->events->for_lead( $lead_id, 'email' ) as $event ) {
			if ( in_array( $event['data']['kind'] ?? '', array( self::VISITOR_COPY, self::VISITOR_RECEIPT ), true ) && true === ( $event['data']['sent'] ?? false ) ) {
				$last = (int) strtotime( $event['created_at'] . ' UTC' );
			}
		}

		return $last;
	}

	/**
	 * Subject of the estimate email.
	 *
	 * @param Lead $lead The lead.
	 */
	private function estimate_subject( array $lead ): string {
		/* translators: 1: business name, 2: lead reference. */
		return sprintf( __( 'Your estimate from %1$s (%2$s)', 'af-estimates' ), $this->company(), $lead['reference'] );
	}

	/**
	 * Body of the estimate email.
	 *
	 * @param Lead         $lead     The lead.
	 * @param array<mixed> $estimate Stored estimate.
	 * @return list<string>
	 */
	private function estimate_lines( array $lead, array $estimate ): array {
		$units = Labels::units();
		$lines = array(
			/* translators: %s: visitor's first name. */
			sprintf( __( 'Hi %s,', 'af-estimates' ), $this->first_name( $lead['name'] ) ),
			'',
			/* translators: %s: project type in lower case, for example kitchen. */
			sprintf( __( 'Thanks for telling us about your %s project. Here is the estimate we put together from your description.', 'af-estimates' ), strtolower( $this->book->project_type_label( $lead['project_type'] ) ) ),
			'',
			/* translators: 1: lead reference, 2: price range. */
			sprintf( __( 'Estimate %1$s: %2$s', 'af-estimates' ), $lead['reference'], Money::range( (int) ( $estimate['low'] ?? 0 ), (int) ( $estimate['high'] ?? 0 ), ' – ' ) ),
			'',
			__( 'What it covers:', 'af-estimates' ),
		);

		foreach ( is_array( $estimate['items'] ?? null ) ? $estimate['items'] : array() as $item ) {
			$unit = 'each' === $item['unit'] ? '' : ' ' . Labels::of( $units, (string) $item['unit'] );
			/* translators: 1: item name, 2: quantity with unit, 3: price range. */
			$lines[] = sprintf( __( '- %1$s (%2$s): %3$s', 'af-estimates' ), $item['label'], number_format_i18n( (int) $item['quantity'] ) . $unit, Money::range( (int) $item['low'], (int) $item['high'] ) );
		}

		$management = is_array( $estimate['management'] ?? null ) ? $estimate['management'] : array();
		/* translators: 1: percent, 2: price range. */
		$lines[] = sprintf( __( '- Project management (%1$d%%): %2$s', 'af-estimates' ), (int) ( $management['percent'] ?? 0 ), Money::range( (int) ( $management['low'] ?? 0 ), (int) ( $management['high'] ?? 0 ) ) );
		/* translators: %s: rounding step, for example $100. */
		$lines[] = sprintf( __( 'Totals are rounded to the nearest %s.', 'af-estimates' ), Money::format( (int) ( $estimate['round_to'] ?? 1 ) ) );

		$this->append_list( $lines, __( 'We assumed:', 'af-estimates' ), is_array( $estimate['assumptions'] ?? null ) ? $estimate['assumptions'] : array() );

		$excluded = array();
		foreach ( is_array( $estimate['not_included'] ?? null ) ? $estimate['not_included'] : array() as $exclusion ) {
			$excluded[] = isset( $exclusion['low'], $exclusion['high'] )
				? sprintf( '%s (%s)', $exclusion['label'], Money::range( (int) $exclusion['low'], (int) $exclusion['high'] ) )
				: (string) $exclusion['label'];
		}
		$this->append_list( $lines, __( 'Not included:', 'af-estimates' ), $excluded );

		$questions = array_map( static fn( array $question ): string => (string) $question['question'], is_array( $estimate['questions'] ?? null ) ? $estimate['questions'] : array() );
		$this->append_list( $lines, __( 'Answer these to narrow the range:', 'af-estimates' ), $questions );

		array_push(
			$lines,
			'',
			/* translators: %d: number of days. */
			sprintf( __( 'This estimate is valid for %d days. The next step is a site visit, where we measure and confirm the price:', 'af-estimates' ), Estimate_Presenter::VALID_DAYS ),
			$this->settings->booking_url(),
			'',
			$this->contact_line(),
			'',
			Estimate_Presenter::disclosure(),
			'',
			$this->company()
		);

		return $lines;
	}

	/**
	 * Subject of the receipt for a request priced by hand.
	 *
	 * @param Lead $lead The lead.
	 */
	private function receipt_subject( array $lead ): string {
		/* translators: 1: business name, 2: lead reference. */
		return sprintf( __( 'We have your request, %1$s (%2$s)', 'af-estimates' ), $this->company(), $lead['reference'] );
	}

	/**
	 * Body of the receipt for a request priced by hand.
	 *
	 * @param Lead $lead The lead.
	 * @return list<string>
	 */
	private function receipt_lines( array $lead ): array {
		$reasons = array(
			'outside_area' => __( 'Your ZIP code is outside the area we usually work in, so a person on our team will look at your request and let you know if we can help.', 'af-estimates' ),
			'site_limit'   => __( 'We’ve had a lot of requests in the last hour, so a person on our team will price yours by hand.', 'af-estimates' ),
			'unavailable'  => __( 'Our estimating assistant couldn’t price it just now, so a person on our team will price it by hand.', 'af-estimates' ),
		);

		return array(
			/* translators: %s: visitor's first name. */
			sprintf( __( 'Hi %s,', 'af-estimates' ), $this->first_name( $lead['name'] ) ),
			'',
			/* translators: 1: project type in lower case, 2: lead reference. */
			sprintf( __( 'Thanks for telling us about your %1$s project. Your reference is %2$s.', 'af-estimates' ), strtolower( $this->book->project_type_label( $lead['project_type'] ) ), $lead['reference'] ),
			'',
			$reasons[ $lead['pricing_reason'] ] ?? $reasons['unavailable'],
			/* translators: %s: date and time. */
			sprintf( __( 'You’ll hear from us by %s.', 'af-estimates' ), $this->reply_by_text( $lead['pricing_reason'] ) ),
			'',
			$this->contact_line(),
			'',
			$this->company(),
		);
	}

	/**
	 * Adds a heading and a bulleted list, when the list has entries.
	 *
	 * @param list<string> $lines   Email lines.
	 * @param string       $heading List heading.
	 * @param array<mixed> $entries List entries.
	 */
	private function append_list( array &$lines, string $heading, array $entries ): void {
		if ( array() === $entries ) {
			return;
		}

		$lines[] = '';
		$lines[] = $heading;

		foreach ( $entries as $entry ) {
			$lines[] = '- ' . (string) $entry;
		}
	}

	/**
	 * "Questions? Call us at … or reply to this email."
	 */
	private function contact_line(): string {
		$phone = $this->settings->phone();

		return '' !== $phone
			/* translators: %s: phone number. */
			? sprintf( __( 'Questions? Call us at %s or reply to this email.', 'af-estimates' ), $phone )
			: __( 'Questions? Reply to this email.', 'af-estimates' );
	}

	/**
	 * The reply-by time in words, for example "Tuesday 15 December, 12:00 pm".
	 *
	 * @param string $reason Why the lead is priced by hand.
	 */
	private function reply_by_text( string $reason ): string {
		return (string) wp_date( __( 'l j F, g:i a', 'af-estimates' ), (int) strtotime( Submissions::reply_by( $reason ) ) );
	}

	/**
	 * The site name, decoded for plain text.
	 */
	private function company(): string {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * The first word of a name, for the greeting.
	 *
	 * @param string $name Full name.
	 */
	private function first_name( string $name ): string {
		$parts = preg_split( '/\s+/', trim( $name ) );

		return is_array( $parts ) && '' !== $parts[0] ? $parts[0] : $name;
	}

	/**
	 * Text safe for an email header: no line breaks, quotes or angle brackets.
	 *
	 * @param string $text Text.
	 */
	private function header_text( string $text ): string {
		return trim( (string) preg_replace( '/[\r\n"<>]+/', ' ', $text ) );
	}

	/**
	 * Sends one email and logs it on the lead.
	 *
	 * @param int          $lead_id Lead id.
	 * @param string       $kind    One of the class constants.
	 * @param string       $to      Recipient.
	 * @param string       $subject Subject.
	 * @param list<string> $lines   Body lines.
	 * @param list<string> $headers Extra headers.
	 */
	private function send( int $lead_id, string $kind, string $to, string $subject, array $lines, array $headers = array() ): bool {
		$sent = '' !== $to && wp_mail( $to, $subject, implode( "\n", $lines ), $headers );

		$this->events->add(
			$lead_id,
			'email',
			array(
				'kind' => $kind,
				'to'   => $to,
				'sent' => $sent,
			)
		);

		return $sent;
	}
}
