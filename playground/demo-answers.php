<?php
/**
 * Plugin Name: Alder & Finch demo answers
 * Description: For the WordPress Playground demo only. Answers the estimate plugin's Claude request from the
 *              recorded answers and takes the webhook posts, so the demo works with no API key and no server.
 *
 * Loaded as a must-use plugin by playground/blueprint.json. The rule that picks an answer is the stand-in
 * server's (pickFixture() in docker/stub-ai/lib/messages.mjs); change both together.
 *
 * @package AlderFinch\Demo
 */

declare( strict_types=1 );

namespace AlderFinch\Demo;

defined( 'ABSPATH' ) || exit;

/**
 * Where the demo's settings send leads. Never reached: the post is answered here.
 */
const WEBHOOK_URL = 'https://n8n.alderfinch.example/webhook/lead';

/**
 * Descriptions shorter than this get the "needs more detail" answer.
 */
const NEEDS_DETAIL_BELOW = 60;

/**
 * How long a demo answer takes, so the visitor sees the working state.
 */
const ANSWER_DELAY_MS = 1500;

add_filter( 'pre_http_request', __NAMESPACE__ . '\answer', 10, 3 );

// Playground has no mail server; the demo treats every email as sent.
add_filter( 'pre_wp_mail', '__return_true' );

/**
 * Answers the Messages API call and the webhook post; leaves every other request alone.
 *
 * @param false|array<string, mixed>|\WP_Error $preempt An earlier handler's answer, or false.
 * @param array<string, mixed>                 $args    Request arguments.
 * @param string                               $url     Request URL.
 * @return false|array<string, mixed>|\WP_Error The answer, or $preempt to let the request go ahead.
 */
function answer( false|array|\WP_Error $preempt, array $args, string $url ): false|array|\WP_Error {
	if ( false !== $preempt ) {
		return $preempt;
	}

	if ( WEBHOOK_URL === $url ) {
		return response( 202, '{"accepted":true}' );
	}

	$is_messages_api = 'api.anthropic.com' === wp_parse_url( $url, PHP_URL_HOST )
		&& '/v1/messages' === wp_parse_url( $url, PHP_URL_PATH );

	return $is_messages_api ? messages_answer( $args ) : $preempt;
}

/**
 * The recorded Messages API answer for the visitor's request.
 *
 * @param array<string, mixed> $args Request arguments.
 * @return array<string, mixed> The HTTP response.
 */
function messages_answer( array $args ): array {
	$body    = json_decode( is_string( $args['body'] ?? null ) ? $args['body'] : '', true );
	$request = is_array( $body ) ? visitor_request( $body['messages'] ?? array() ) : null;

	if ( null === $request ) {
		return api_error( 400, 'invalid_request_error', 'The user message has no <request> JSON to answer from.' );
	}

	$recorded = file_get_contents( WP_PLUGIN_DIR . '/af-estimates/tests/fixtures/claude/' . pick_answer( $request ) . '.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file in the plugin.
	if ( false === $recorded ) {
		return api_error( 500, 'api_error', 'The recorded answer could not be read.' );
	}

	$delay_ms = (int) apply_filters( 'alder_finch_demo_answer_delay_ms', ANSWER_DELAY_MS );
	if ( $delay_ms > 0 ) {
		usleep( $delay_ms * 1000 );
	}

	return response( 200, $recorded );
}

/**
 * Finds the visitor's request: the JSON between `<request>` and `</request>` in the latest user message that has one.
 *
 * @param mixed $messages The request's messages.
 * @return array<string, mixed>|null The request, or null.
 */
function visitor_request( mixed $messages ): ?array {
	if ( ! is_array( $messages ) ) {
		return null;
	}

	foreach ( array_reverse( $messages ) as $message ) {
		if ( ! is_array( $message ) || 'user' !== ( $message['role'] ?? '' ) ) {
			continue;
		}

		$text = message_text( $message['content'] ?? '' );
		if ( preg_match_all( '#<request>(.*?)</request>#s', $text, $blocks ) > 0 ) {
			$request = json_decode( (string) end( $blocks[1] ), true );

			return is_array( $request ) ? $request : null;
		}
	}

	return null;
}

/**
 * A message's text, from a string or a list of text blocks.
 *
 * @param mixed $content The message content.
 * @return string Its text.
 */
function message_text( mixed $content ): string {
	if ( is_string( $content ) ) {
		return $content;
	}

	$texts = array();
	foreach ( is_array( $content ) ? $content : array() as $block ) {
		if ( is_array( $block ) && 'text' === ( $block['type'] ?? '' ) && is_string( $block['text'] ?? null ) ) {
			$texts[] = $block['text'];
		}
	}

	return implode( "\n", $texts );
}

/**
 * Picks the recorded answer for a visitor's request. Follow-up answers always get a priced answer.
 *
 * @param array<string, mixed> $request The visitor's request.
 * @return string The recorded answer's file name, without `.json`.
 */
function pick_answer( array $request ): string {
	$description = trim( is_string( $request['description'] ?? null ) ? $request['description'] : '' );
	$answered    = is_array( $request['answers'] ?? null ) && array() !== $request['answers'];

	if ( ! $answered ) {
		if ( 1 === preg_match( '/\b(?:offers?|seo|backlinks?)\b/i', $description ) ) {
			return 'not-a-job';
		}
		if ( mb_strlen( $description ) < NEEDS_DETAIL_BELOW ) {
			return 'needs-detail';
		}
	}

	$is_bathroom = 'bathroom' === ( $request['project_type'] ?? '' ) || 1 === preg_match( '/\bbathroom\b/i', $description );

	return $is_bathroom ? 'bathroom-walk-in' : 'kitchen-galley';
}

/**
 * An error in the Messages API's shape.
 *
 * @param int    $status  HTTP status.
 * @param string $type    Error type.
 * @param string $message What went wrong.
 * @return array<string, mixed> The HTTP response.
 */
function api_error( int $status, string $type, string $message ): array {
	$error = array(
		'type'  => 'error',
		'error' => array(
			'type'    => $type,
			'message' => $message,
		),
	);

	return response( $status, (string) wp_json_encode( $error ) );
}

/**
 * A response in the shape the WordPress HTTP API returns.
 *
 * @param int    $status HTTP status.
 * @param string $body   JSON body.
 * @return array<string, mixed> The HTTP response.
 */
function response( int $status, string $body ): array {
	return array(
		'headers'  => array(
			'content-type' => 'application/json',
			'request-id'   => 'req_demo_' . str_replace( '-', '', wp_generate_uuid4() ),
		),
		'body'     => $body,
		'response' => array(
			'code'    => $status,
			'message' => get_status_header_desc( $status ),
		),
		'cookies'  => array(),
		'filename' => null,
	);
}
