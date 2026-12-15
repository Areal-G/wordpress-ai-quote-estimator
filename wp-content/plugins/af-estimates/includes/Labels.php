<?php
/**
 * Visible names for the plugin's fixed choices.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates;

defined( 'ABSPATH' ) || exit;

/**
 * One place for the words shown next to stored values, so the form, emails, admin screens and exports agree.
 * Project type names live in the price book, because the owner can rename them there.
 */
final class Labels {

	/**
	 * When the home was built.
	 *
	 * @return array<string, string>
	 */
	public static function home_built(): array {
		return array(
			'before-1960' => __( 'Before 1960', 'af-estimates' ),
			'1960-1990'   => __( '1960 to 1990', 'af-estimates' ),
			'after-1990'  => __( 'After 1990', 'af-estimates' ),
			'unknown'     => __( 'Not sure', 'af-estimates' ),
		);
	}

	/**
	 * When the visitor would like to start.
	 *
	 * @return array<string, string>
	 */
	public static function start(): array {
		return array(
			'asap'     => __( 'As soon as possible', 'af-estimates' ),
			'3-months' => __( 'In the next 3 months', 'af-estimates' ),
			'6-months' => __( 'In 3 to 6 months', 'af-estimates' ),
			'planning' => __( 'Just planning for now', 'af-estimates' ),
		);
	}

	/**
	 * Finish levels.
	 *
	 * @return array<string, string>
	 */
	public static function finish(): array {
		return array(
			'budget'  => __( 'Budget-friendly', 'af-estimates' ),
			'mid'     => __( 'Mid-range', 'af-estimates' ),
			'premium' => __( 'Premium', 'af-estimates' ),
		);
	}

	/**
	 * What each finish level usually means, shown under its name on the form.
	 *
	 * @return array<string, string>
	 */
	public static function finish_hints(): array {
		return array(
			'budget'  => __( 'Stock cabinets, laminate', 'af-estimates' ),
			'mid'     => __( 'Semi-custom, quartz', 'af-estimates' ),
			'premium' => __( 'Custom, stone, built-ins', 'af-estimates' ),
		);
	}

	/**
	 * Where a lead is in the owner's process.
	 *
	 * @return array<string, string>
	 */
	public static function statuses(): array {
		return array(
			'new'          => __( 'New', 'af-estimates' ),
			'contacted'    => __( 'Contacted', 'af-estimates' ),
			'visit_booked' => __( 'Visit booked', 'af-estimates' ),
			'won'          => __( 'Won', 'af-estimates' ),
			'lost'         => __( 'Lost', 'af-estimates' ),
			'not_a_job'    => __( 'Not a job', 'af-estimates' ),
		);
	}

	/**
	 * Webhook delivery states.
	 *
	 * @return array<string, string>
	 */
	public static function webhook_statuses(): array {
		return array(
			'pending'   => __( 'Waiting to send', 'af-estimates' ),
			'delivered' => __( 'Delivered', 'af-estimates' ),
			'retrying'  => __( 'Retrying', 'af-estimates' ),
			'failed'    => __( 'Failed', 'af-estimates' ),
			'not_sent'  => __( 'Not sent', 'af-estimates' ),
		);
	}

	/**
	 * Price book units, as written next to a quantity.
	 *
	 * @return array<string, string>
	 */
	public static function units(): array {
		return array(
			'each'   => __( 'each', 'af-estimates' ),
			'lin_ft' => __( 'lin ft', 'af-estimates' ),
			'sq_ft'  => __( 'sq ft', 'af-estimates' ),
		);
	}

	/**
	 * Why a lead is priced by hand.
	 *
	 * @return array<string, string>
	 */
	public static function pricing_reasons(): array {
		return array(
			'unavailable'  => __( 'Assistant unavailable', 'af-estimates' ),
			'site_limit'   => __( 'Hourly limit reached', 'af-estimates' ),
			'outside_area' => __( 'Outside the service area', 'af-estimates' ),
		);
	}

	/**
	 * What went wrong with the assistant, in the owner's words.
	 *
	 * @return array<string, string>
	 */
	public static function assistant_errors(): array {
		return array(
			'no_key'         => __( 'No API key set', 'af-estimates' ),
			'timeout'        => __( 'Assistant timed out', 'af-estimates' ),
			'connection'     => __( 'Assistant could not be reached', 'af-estimates' ),
			'http_error'     => __( 'Assistant returned an error', 'af-estimates' ),
			'refusal'        => __( 'Assistant declined the request', 'af-estimates' ),
			'max_tokens'     => __( 'Assistant answer was cut off', 'af-estimates' ),
			'invalid_output' => __( 'Assistant answer could not be used', 'af-estimates' ),
		);
	}

	/**
	 * Looks up a label, falling back to the stored value so nothing shows up blank.
	 *
	 * @param array<string, string> $labels Labels keyed by value.
	 * @param string                $value  Stored value.
	 */
	public static function of( array $labels, string $value ): string {
		return $labels[ $value ] ?? $value;
	}
}
