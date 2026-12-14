<?php
/**
 * FAQPage structured data for the FAQ block.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the FAQ block's questions into an FAQPage.
 */
final class Faq_Schema {

	/**
	 * The FAQPage document, or null when no item has both a question and an answer.
	 *
	 * @param array<int, mixed> $items Items as the block stores them: question (plain text), answer (HTML).
	 * @return array<string, mixed>|null
	 */
	public static function build( array $items ): ?array {
		$questions = array();
		foreach ( self::valid_items( $items ) as $item ) {
			$questions[] = array(
				'@type'          => 'Question',
				'name'           => Text::plain( $item['question'] ),
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => Text::plain( $item['answer'] ),
				),
			);
		}

		if ( array() === $questions ) {
			return null;
		}

		return array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => $questions,
		);
	}

	/**
	 * Items with a question and an answer, trimmed.
	 *
	 * @param array<int, mixed> $items Items as the block stores them.
	 * @return list<array{question: string, answer: string}>
	 */
	public static function valid_items( array $items ): array {
		$valid = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! is_string( $item['question'] ?? null ) || ! is_string( $item['answer'] ?? null ) ) {
				continue;
			}

			$question = trim( $item['question'] );
			$answer   = trim( $item['answer'] );
			if ( '' === $question || '' === trim( wp_strip_all_tags( $answer ) ) ) {
				continue;
			}

			$valid[] = array(
				'question' => $question,
				'answer'   => $answer,
			);
		}

		return $valid;
	}
}
