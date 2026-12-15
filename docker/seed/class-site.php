<?php
/**
 * The site's pages and settings, shared by the Docker seed and the WordPress Playground demo.
 *
 * @package AlderFinch\Seed
 */

declare( strict_types=1 );

namespace AlderFinch\Seed;

use AlderFinch\Estimates\Settings;
use RuntimeException;
use WP_Block_Patterns_Registry;
use WP_Post;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Creates or updates the pages, the front and privacy pages, the owner's name and the plugin settings.
 *
 * Every step looks for what is already there first, so running it again changes nothing.
 */
final class Site {

	/**
	 * The pages, each built from one theme pattern. A page whose pattern has no lead paragraph gets an excerpt,
	 * which the theme prints as its meta description.
	 *
	 * Most pages keep a reference to their pattern, so the prices and projects in them stay in step with the price
	 * book and the theme. A page marked `copy` gets the pattern's blocks instead, so the owner edits them in place:
	 * the estimate page's form settings are then in the block's own sidebar, not behind "Edit pattern".
	 *
	 * @var list<array{slug: string, title: string, pattern: string, copy?: bool, template?: string, excerpt?: string}>
	 */
	public const PAGES = array(
		array(
			'slug'    => 'kitchen-remodels',
			'title'   => 'Kitchen remodels',
			'pattern' => 'alder-finch/service-kitchen',
		),
		array(
			'slug'    => 'bathroom-remodels',
			'title'   => 'Bathroom remodels',
			'pattern' => 'alder-finch/service-bathroom',
		),
		array(
			'slug'    => 'whole-home-renovations',
			'title'   => 'Whole-home renovations',
			'pattern' => 'alder-finch/service-whole-home',
		),
		array(
			'slug'    => 'our-work',
			'title'   => 'Our work',
			'pattern' => 'alder-finch/our-work',
		),
		array(
			'slug'    => 'prices',
			'title'   => 'Prices',
			'pattern' => 'alder-finch/prices',
		),
		array(
			'slug'    => 'about',
			'title'   => 'About',
			'pattern' => 'alder-finch/about',
		),
		array(
			'slug'     => 'get-an-estimate',
			'title'    => 'Get an estimate',
			'pattern'  => 'alder-finch/estimate',
			'copy'     => true,
			'template' => 'estimate',
			'excerpt'  => 'Describe your kitchen, bathroom or whole-home project and see a price range in about a minute, line by line from our own price book. No phone call needed.',
		),
	);

	public const OWNER_EMAIL = 'sam@alderfinch.example';

	/**
	 * WordPress's own first post and page, which the site does not use.
	 */
	private const STARTER_CONTENT = array(
		array( 'hello-world', 'post' ),
		array( 'sample-page', 'page' ),
	);

	/**
	 * Sets the site's name, tagline, time zone and pretty permalinks.
	 */
	public static function configure_wordpress(): void {
		global $wp_rewrite;

		update_option( 'blogname', 'Alder & Finch Renovation' );
		update_option( 'blogdescription', 'Kitchen and bathroom remodels in Tacoma, WA' );
		update_option( 'timezone_string', 'America/Los_Angeles' );

		$wp_rewrite->set_permalink_structure( '/%postname%/' );
		flush_rewrite_rules( false );
	}

	/**
	 * Builds the pages and the reading and privacy settings.
	 *
	 * @param int $author_id The owner, shown as each page's author (otherwise the editor says "no author").
	 */
	public static function build_pages( int $author_id ): void {
		foreach ( self::STARTER_CONTENT as list( $slug, $post_type ) ) {
			$starter = get_page_by_path( $slug, OBJECT, $post_type );
			if ( $starter instanceof WP_Post ) {
				wp_delete_post( $starter->ID, true );
			}
		}

		foreach ( self::PAGES as $page ) {
			self::upsert_page(
				$author_id,
				$page['slug'],
				$page['title'],
				( $page['copy'] ?? false )
					? self::pattern_blocks( $page['pattern'] )
					: sprintf( '<!-- wp:pattern %s /-->', wp_json_encode( array( 'slug' => $page['pattern'] ), JSON_UNESCAPED_SLASHES ) ),
				$page['template'] ?? '',
				$page['excerpt'] ?? ''
			);
		}

		self::edit_pages_in_their_template( $author_id );

		$front_page = self::upsert_page( $author_id, 'home', 'Home', '' );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front_page );

		$privacy_page = self::upsert_page(
			$author_id,
			'privacy-policy',
			'Privacy policy',
			self::privacy_policy(),
			'',
			'What we keep when you ask for an estimate, how Claude helps draft it, how long we keep your details and how to get a copy or have them deleted.'
		);
		update_option( 'wp_page_for_privacy_policy', $privacy_page );
	}

	/**
	 * Gives the owner's account Sam Ortega's name, as the admin screens greet him.
	 *
	 * @param string $login The owner's user name.
	 * @return int The owner's user ID.
	 * @throws RuntimeException When there is no such user.
	 */
	public static function name_owner( string $login ): int {
		$user = get_user_by( 'login', $login );
		if ( ! $user instanceof WP_User ) {
			throw new RuntimeException( sprintf( 'There is no user called "%s" to name as the owner.', esc_html( $login ) ) );
		}

		$updated = wp_update_user(
			array(
				'ID'           => $user->ID,
				'first_name'   => 'Sam',
				'last_name'    => 'Ortega',
				'nickname'     => 'Sam',
				'display_name' => 'Sam Ortega',
			)
		);
		if ( is_wp_error( $updated ) ) {
			throw new RuntimeException( 'Could not name the owner: ' . esc_html( $updated->get_error_message() ) );
		}

		return $user->ID;
	}

	/**
	 * Stores where leads go: the webhook and its secret, the booking page and the owner's email, and what the
	 * assistant is told about the business: its work and the ZIP prefixes it serves.
	 *
	 * @param string $webhook_url    The lead intake.
	 * @param string $webhook_secret The shared secret that signs every lead (stored encrypted by the plugin).
	 * @throws RuntimeException When the estimate plugin is not active.
	 */
	public static function configure_estimates( string $webhook_url, string $webhook_secret ): void {
		if ( ! class_exists( Settings::class ) ) {
			throw new RuntimeException( 'Activate the af-estimates plugin before its settings are seeded.' );
		}

		$stored = get_option( Settings::OPTION, array() );

		update_option(
			Settings::OPTION,
			array_merge(
				is_array( $stored ) ? $stored : array(),
				array(
					'webhook_url'    => $webhook_url,
					'webhook_secret' => $webhook_secret,
					'webhook_auth'   => Settings::WEBHOOK_AUTH_SIGNED,
					'booking_url'    => home_url( '/about/#visit' ),
					'notify_email'   => self::OWNER_EMAIL,
					'business'       => 'Kitchen and bathroom remodels in Pierce County, WA. We don\'t do roofing, decks or new builds. Typical jobs run $16k to $110k.',
					'service_area'   => array( '984', '983' ),
				)
			)
		);
	}

	/**
	 * Creates a published page, or brings the existing one with that slug up to date.
	 *
	 * @param int    $author_id The page's author.
	 * @param string $slug     Page slug.
	 * @param string $title    Page title.
	 * @param string $content  Block markup.
	 * @param string $template Block template slug, or '' for the default.
	 * @param string $excerpt  The page's meta description, or '' to use its lead paragraph.
	 * @return int The page ID.
	 * @throws RuntimeException When WordPress refuses the page.
	 */
	private static function upsert_page( int $author_id, string $slug, string $title, string $content, string $template = '', string $excerpt = '' ): int {
		$page = array(
			'post_type'    => 'page',
			'post_author'  => $author_id,
			'post_status'  => 'publish',
			'post_name'    => $slug,
			'post_title'   => $title,
			'post_content' => $content,
			'post_excerpt' => $excerpt,
		);

		$existing = get_page_by_path( $slug, OBJECT, 'page' );
		if ( $existing instanceof WP_Post ) {
			$page['ID'] = $existing->ID;
		}

		$page_id = wp_insert_post( wp_slash( $page ), true );
		if ( is_wp_error( $page_id ) ) {
			throw new RuntimeException( sprintf( 'Could not save the page "%s": %s', esc_html( $slug ), esc_html( $page_id->get_error_message() ) ) );
		}

		// Set directly: wp_insert_post() only accepts templates it can list, and a block theme's custom templates
		// are not listed until the theme is fully loaded.
		if ( '' !== $template ) {
			update_post_meta( $page_id, '_wp_page_template', $template );
		} else {
			delete_post_meta( $page_id, '_wp_page_template' );
		}

		return $page_id;
	}

	/**
	 * Opens the owner's pages in the editor inside their template, as the visitor sees them. Otherwise the editor
	 * draws the page title in a narrow column above full-width content, and on the estimate page that title sits on
	 * top of the form's own heading. The setting is the editor's "Show template" choice, saved for this theme.
	 *
	 * @param int $user_id The owner.
	 */
	private static function edit_pages_in_their_template( int $user_id ): void {
		global $wpdb;

		$meta_key    = $wpdb->get_blog_prefix() . 'persisted_preferences';
		$preferences = get_user_meta( $user_id, $meta_key, true );
		$preferences = is_array( $preferences ) ? $preferences : array();

		$preferences['core']['renderingModes'][ get_stylesheet() ]['page'] = 'template-locked';
		$preferences['_modified'] = gmdate( 'Y-m-d\TH:i:s.v\Z' );

		update_user_meta( $user_id, $meta_key, $preferences );
	}

	/**
	 * The blocks of a registered theme pattern.
	 *
	 * @param string $slug Pattern slug.
	 * @return string Block markup.
	 * @throws RuntimeException When the theme has not registered the pattern.
	 */
	private static function pattern_blocks( string $slug ): string {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );
		if ( null === $pattern || '' === trim( (string) $pattern['content'] ) ) {
			throw new RuntimeException( sprintf( 'The theme has no "%s" pattern: activate alder-finch before the pages are built.', esc_html( $slug ) ) );
		}

		return trim( (string) $pattern['content'] );
	}

	/**
	 * The privacy policy, in plain words.
	 *
	 * @return string Block markup.
	 */
	private static function privacy_policy(): string {
		$sections = array(
			'Who we are'                   => array(
				'Alder & Finch Renovation, 2104 N 30th St, Tacoma, WA 98403. You can reach us at hello@alderfinch.example or (253) 555-0142.',
			),
			'What we collect'              => array(
				'When you ask for an estimate, we keep what you type into the form: your name, email address, phone number if you give one, ZIP code and the description of your project, with your answers to any follow-up questions.',
				'We do not use tracking or advertising cookies. If you sign in to this site, WordPress sets the cookies it needs to keep you signed in.',
			),
			'How your estimate is drafted' => array(
				'Your project description is sent to Claude, an AI model made by Anthropic, which suggests which items from our price book fit the job. Every price comes from our own price book, and a person checks the estimate before your visit.',
				'Anthropic receives your project details and ZIP code, never your name, email address or phone number.',
			),
			'What we do with your details' => array(
				'We use them to send you the estimate, to call or email you about your project and to book a site visit. Your request is also passed to the system we use to keep track of inquiries. We never sell your details or use them for advertising.',
			),
			'How long we keep them'        => array(
				'Estimate requests are deleted 12 months after they arrive, unless we are working on your project.',
			),
			'Your choices'                 => array(
				'You can ask for a copy of everything we hold about you, ask us to correct it or ask us to delete it. Email hello@alderfinch.example and we will reply within a week.',
			),
		);

		$blocks = array();
		foreach ( $sections as $heading => $paragraphs ) {
			$blocks[] = sprintf( "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">%s</h2>\n<!-- /wp:heading -->", esc_html( $heading ) );
			foreach ( $paragraphs as $paragraph ) {
				$blocks[] = sprintf( "<!-- wp:paragraph -->\n<p>%s</p>\n<!-- /wp:paragraph -->", esc_html( $paragraph ) );
			}
		}

		return implode( "\n\n", $blocks );
	}
}
