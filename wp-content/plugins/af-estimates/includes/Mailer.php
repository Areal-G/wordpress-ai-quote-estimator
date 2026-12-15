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
 * The owner's new-lead notice, and the visitor's copy of the estimate (or the receipt for a request priced by hand).
 *
 * - Sent from WP-Cron right after the lead is saved (queue()), so the visitor never waits on the mail server. Only
 *   "Email me a copy" sends while the visitor waits, because they asked for it and are told whether it worked.
 * - HTML with a plain-text part, from the business name. Visitor emails reply to the business.
 * - One address gets at most RECIPIENT_DAILY_LIMIT visitor emails a day, so the form cannot be used to flood a
 *   stranger's inbox.
 * - Every send is logged on the lead.
 *
 * @phpstan-import-type Lead from Lead_Repository
 * @phpstan-type Message array{subject: string, lines: list<string>}
 */
final class Mailer {

	public const OWNER_NOTICE    = 'owner_notice';
	public const VISITOR_COPY    = 'visitor_copy';
	public const VISITOR_RECEIPT = 'visitor_receipt';

	public const HOOK                  = 'af_estimates_send_emails';
	public const RECIPIENT_DAILY_LIMIT = 3;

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
	 * Counts visitor emails per address over a day.
	 *
	 * @var Rate_Limiter
	 */
	private Rate_Limiter $recipients;

	/**
	 * Creates the mailer.
	 *
	 * @param Settings          $settings   The owner's settings.
	 * @param Price_Book        $book       Project type names and units.
	 * @param Event_Repository  $events     Where sends are logged.
	 * @param Rate_Limiter|null $recipients Counts visitor emails per address; a one-day limiter when null.
	 */
	public function __construct( Settings $settings, Price_Book $book, Event_Repository $events, ?Rate_Limiter $recipients = null ) {
		$this->settings   = $settings;
		$this->book       = $book;
		$this->events     = $events;
		$this->recipients = $recipients ?? new Rate_Limiter( null, DAY_IN_SECONDS );
	}

	/**
	 * Schedules both emails for a new lead and starts the cron run. The visitor's email counts toward their address's
	 * daily limit now, so the answer can say whether it is on its way: false when the address has had its emails for
	 * the day (the owner is still told about the lead).
	 *
	 * @param Lead $lead The new lead.
	 */
	public function queue( array $lead ): bool {
		$visitor = $this->take_recipient_slot( $lead );

		wp_schedule_single_event( time(), self::HOOK, array( $lead['id'], $visitor ) );

		// As with the webhook: run now rather than on the next page view, unless a system cron runs WP-Cron.
		if ( ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
			spawn_cron();
		}

		return $visitor;
	}

	/**
	 * Sends a new lead's emails: the cron job queue() scheduled.
	 *
	 * @param Lead $lead    The lead.
	 * @param bool $visitor Whether the visitor's email was allowed when the lead was queued.
	 */
	public function send_all( array $lead, bool $visitor ): void {
		$this->notify_owner( $lead );

		if ( $visitor ) {
			$this->send_visitor_copy( $lead, true );
		}
	}

	/**
	 * Whether an address has had all the visitor emails it can get today.
	 *
	 * @param string $email Address.
	 */
	public function recipient_is_full( string $email ): bool {
		return $this->recipients->count( self::recipient_bucket( $email ) ) >= self::RECIPIENT_DAILY_LIMIT;
	}

	/**
	 * Tells the owner about a new lead.
	 *
	 * @param Lead $lead The new lead.
	 */
	public function notify_owner( array $lead ): bool {
		$message = $this->owner_message( $lead );
		$headers = array( sprintf( 'Reply-To: %s <%s>', self::header_text( $lead['name'] ), $lead['email'] ) );

		return $this->send( $lead['id'], self::OWNER_NOTICE, $this->settings->notify_email(), $message, $headers );
	}

	/**
	 * Emails the visitor their estimate, or a receipt when the lead is priced by hand. Nothing is sent once the
	 * address has had its emails for the day.
	 *
	 * @param Lead $lead    The lead.
	 * @param bool $counted Whether the email already counts toward the address's limit (queued with the lead).
	 */
	public function send_visitor_copy( array $lead, bool $counted = false ): bool {
		if ( ! $counted && ! $this->take_recipient_slot( $lead ) ) {
			return false;
		}

		$message  = $this->visitor_message( $lead );
		$reply_to = '' !== $this->settings->business_email() ? $this->settings->business_email() : $this->settings->notify_email();
		$headers  = array( sprintf( 'Reply-To: %s <%s>', self::header_text( $this->settings->business_name() ), $reply_to ) );

		return $this->send( $lead['id'], $this->visitor_kind( $lead ), $lead['email'], $message, $headers );
	}

	/**
	 * Counts one visitor email toward the address's daily limit. When the limit is reached, logs the email as held
	 * back and returns false.
	 *
	 * @param Lead $lead The lead.
	 */
	private function take_recipient_slot( array $lead ): bool {
		if ( 0 === $this->recipients->consume( self::recipient_bucket( $lead['email'] ), self::RECIPIENT_DAILY_LIMIT ) ) {
			return true;
		}

		$this->log( $lead['id'], $this->visitor_kind( $lead ), $lead['email'], false, 'recipient_limit' );

		return false;
	}

	/**
	 * The owner's notice for a lead.
	 *
	 * @param Lead $lead The lead.
	 * @return Message
	 */
	public function owner_message( array $lead ): array {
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

		return array(
			'subject' => $subject,
			'lines'   => $lines,
		);
	}

	/**
	 * The visitor's email for a lead: the estimate, or the receipt for a request priced by hand.
	 *
	 * @param Lead $lead The lead.
	 * @return Message
	 */
	public function visitor_message( array $lead ): array {
		$estimate = Lead_Repository::decode( $lead['estimate'] );

		if ( self::VISITOR_COPY === $this->visitor_kind( $lead ) ) {
			return array(
				/* translators: 1: lead reference, 2: business name. */
				'subject' => sprintf( __( 'Your estimate %1$s from %2$s', 'af-estimates' ), $lead['reference'], $this->settings->business_name() ),
				'lines'   => $this->estimate_lines( $lead, $estimate ),
			);
		}

		return array(
			/* translators: 1: lead reference, 2: business name. */
			'subject' => sprintf( __( 'We have your request (%1$s) · %2$s', 'af-estimates' ), $lead['reference'], $this->settings->business_name() ),
			'lines'   => $this->receipt_lines( $lead ),
		);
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
	 * A message as HTML: blank lines separate paragraphs, lines starting "- " become a list, and web addresses
	 * become links. Everything else is escaped.
	 *
	 * @param list<string> $lines Plain-text lines.
	 */
	public static function html( array $lines ): string {
		$blocks = array();
		$block  = array();

		foreach ( array_merge( $lines, array( '' ) ) as $line ) {
			if ( '' !== $line ) {
				$block[] = $line;
				continue;
			}

			if ( array() !== $block ) {
				$blocks[] = self::html_block( $block );
				$block    = array();
			}
		}

		return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>'
			. '<body style="margin:0;padding:24px;background:#ffffff;color:#1f2a24;font:16px/1.5 -apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">'
			. '<div style="max-width:600px;margin:0 auto;">' . implode( '', $blocks ) . '</div></body></html>';
	}

	/**
	 * One paragraph or list.
	 *
	 * @param list<string> $block Lines of the block.
	 */
	private static function html_block( array $block ): string {
		$html  = '';
		$items = array();
		$text  = array();

		foreach ( $block as $line ) {
			if ( str_starts_with( $line, '- ' ) ) {
				$items[] = '<li>' . self::html_line( substr( $line, 2 ) ) . '</li>';
				continue;
			}

			$text[] = self::html_line( $line );
		}

		if ( array() !== $text ) {
			$html .= '<p style="margin:0 0 16px;">' . implode( '<br>', $text ) . '</p>';
		}

		if ( array() !== $items ) {
			$html .= '<ul style="margin:0 0 16px;padding-left:20px;">' . implode( '', $items ) . '</ul>';
		}

		return $html;
	}

	/**
	 * One line, escaped, with its web addresses linked.
	 *
	 * @param string $line Plain text.
	 */
	private static function html_line( string $line ): string {
		return (string) preg_replace_callback(
			'~https?://[^\s<]+~',
			static fn( array $found ): string => '<a href="' . esc_url( html_entity_decode( $found[0], ENT_QUOTES ) ) . '" style="color:#2f5d46;">' . $found[0] . '</a>',
			esc_html( $line )
		);
	}

	/**
	 * Which visitor email a lead gets.
	 *
	 * @param Lead $lead The lead.
	 */
	private function visitor_kind( array $lead ): string {
		return 'ai' === $lead['pricing'] && array() !== Lead_Repository::decode( $lead['estimate'] ) ? self::VISITOR_COPY : self::VISITOR_RECEIPT;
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
		$lines[] = '';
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

		if ( array() !== $questions ) {
			$this->append_list( $lines, __( 'A few answers would narrow the range:', 'af-estimates' ), $questions );
			$lines[] = '';
			$lines[] = $this->answers_line();
		}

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
			$this->settings->business_name()
		);

		return $lines;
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
			$this->settings->business_name(),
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
	 * "Reply to this email with your answers, or call …".
	 */
	private function answers_line(): string {
		$phone = $this->settings->phone();

		return '' !== $phone
			/* translators: %s: phone number. */
			? sprintf( __( 'Reply to this email with your answers, or call us at %s, and we’ll update the estimate.', 'af-estimates' ), $phone )
			: __( 'Reply to this email with your answers, and we’ll update the estimate.', 'af-estimates' );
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
	 * The reply-by time in words, for example "Tuesday, December 15, 12:00 pm".
	 *
	 * @param string $reason Why the lead is priced by hand.
	 */
	private function reply_by_text( string $reason ): string {
		return (string) wp_date( __( 'l, F j, g:i a', 'af-estimates' ), (int) strtotime( Estimate_Service::reply_by( $reason ) ) );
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
	private static function header_text( string $text ): string {
		return trim( (string) preg_replace( '/[\r\n"<>]+/', ' ', $text ) );
	}

	/**
	 * The limiter bucket for one address: a keyed hash, so the table never holds the address itself.
	 *
	 * @param string $email Address.
	 */
	private static function recipient_bucket( string $email ): string {
		return 'r_' . substr( hash_hmac( 'sha256', strtolower( trim( $email ) ), wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Sends one email as HTML with a plain-text part, from the business name, and logs it on the lead.
	 *
	 * @param int          $lead_id Lead id.
	 * @param string       $kind    One of the class constants.
	 * @param string       $to      Recipient.
	 * @param Message      $message Subject and lines.
	 * @param list<string> $headers Extra headers.
	 */
	private function send( int $lead_id, string $kind, string $to, array $message, array $headers = array() ): bool {
		if ( '' === $to ) {
			$this->log( $lead_id, $kind, $to, false, 'no_address' );
			return false;
		}

		$text      = implode( "\n", $message['lines'] );
		$business  = $this->settings->business_name();
		$from_name = static fn(): string => $business;
		$alt_body  = static function ( \PHPMailer\PHPMailer\PHPMailer $mailer ) use ( $text ): void {
			$mailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's property.
		};

		add_filter( 'wp_mail_from_name', $from_name );
		add_action( 'phpmailer_init', $alt_body );

		try {
			$sent = wp_mail( $to, $message['subject'], self::html( $message['lines'] ), array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), $headers ) );
		} finally {
			remove_filter( 'wp_mail_from_name', $from_name );
			remove_action( 'phpmailer_init', $alt_body );
		}

		$this->log( $lead_id, $kind, $to, $sent );

		return $sent;
	}

	/**
	 * Logs one email on the lead.
	 *
	 * @param int    $lead_id Lead id.
	 * @param string $kind    One of the class constants.
	 * @param string $to      Recipient.
	 * @param bool   $sent    Whether the mail server took it.
	 * @param string $reason  Why it was not sent, when the site held it back.
	 */
	private function log( int $lead_id, string $kind, string $to, bool $sent, string $reason = '' ): void {
		$data = array(
			'kind' => $kind,
			'to'   => $to,
			'sent' => $sent,
		);

		if ( '' !== $reason ) {
			$data['reason'] = $reason;
		}

		$this->events->add( $lead_id, 'email', $data );
	}
}
