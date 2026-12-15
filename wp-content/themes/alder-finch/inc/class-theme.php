<?php
/**
 * Hooks the theme into WordPress.
 *
 * @package AlderFinch
 */

declare( strict_types=1 );

namespace AlderFinch\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Registers styles, blocks, pattern categories and filters.
 */
final class Theme {

	/**
	 * Theme version, used to bust caches of the global stylesheet.
	 */
	private const VERSION = '1.0.0';

	/**
	 * Fonts preloaded on every page, relative to the theme folder.
	 */
	private const PRELOADED_FONTS = array(
		'assets/fonts/inter-latin-var.woff2',
		'assets/fonts/bricolage-grotesque-latin-var.woff2',
	);

	/**
	 * Adds every hook the theme needs.
	 */
	public function register(): void {
		add_action( 'after_setup_theme', array( $this, 'setup' ) );
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'add_tier_prices_to_editor' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'add_business_to_editor' ) );
		add_action( 'init', array( $this, 'register_pattern_category' ) );
		add_filter( 'block_categories_all', array( $this, 'add_block_category' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_action( 'wp_head', array( $this, 'preload_fonts' ), 1 );
		add_filter( 'styles_inline_size_limit', array( $this, 'inline_size_limit' ) );
		add_action( 'init', array( $this, 'remove_emoji' ) );
		add_filter( 'render_block_core/image', array( Images::class, 'filter_image_block' ), 10, 2 );
		add_filter( 'block_editor_settings_all', array( Images::class, 'editor_settings' ) );
		add_filter( 'render_block_core/post-title', array( Page_Title::class, 'filter_post_title' ), 10, 2 );
		add_filter( 'body_class', array( Page_Title::class, 'filter_body_class' ) );

		Business::register();
		( new Structured_Data() )->register();
		Meta_Description::register();
		Social_Meta::register();
	}

	/**
	 * Declares theme supports and the editor stylesheet.
	 */
	public function setup(): void {
		add_theme_support( 'editor-styles' );
		add_editor_style( 'assets/css/global.css' );
	}

	/**
	 * Registers every block built into build/blocks.
	 */
	public function register_blocks(): void {
		$metadata_files = glob( get_theme_file_path( 'build/blocks/*/block.json' ) );
		if ( false === $metadata_files ) {
			return;
		}

		foreach ( $metadata_files as $metadata_file ) {
			register_block_type( dirname( $metadata_file ) );
		}
	}

	/**
	 * Gives the price-tiers editor the prices each service has in the price book, already worked out by
	 * Services, so the editor shows the same figures the page will.
	 */
	public function add_tier_prices_to_editor(): void {
		$services = array();
		foreach ( Services::all() as $service ) {
			$services[ $service['project_type'] ] = array(
				'title'  => $service['title'],
				'prices' => array_map(
					static fn( array $tier ): array => array(
						'low'  => $tier['low'],
						'high' => $tier['high'],
					),
					$service['tiers']
				),
			);
		}

		wp_add_inline_script(
			generate_block_asset_handle( 'alder-finch/price-tiers', 'editorScript' ),
			'window.alderFinchTierPrices = ' . wp_json_encode( $services, Structured_Data::JSON_FLAGS ) . ';',
			'before'
		);
	}

	/**
	 * Gives the site header's editor preview the name and phone number the page will show, from Business, so the
	 * focused header in the editor reads "Rather talk? (253) 555-0142" like the page.
	 */
	public function add_business_to_editor(): void {
		wp_add_inline_script(
			generate_block_asset_handle( 'alder-finch/site-header', 'editorScript' ),
			'window.alderFinchBusiness = ' . wp_json_encode(
				array(
					'shortName' => Business::short_name(),
					'phone'     => Business::phone(),
				),
				Structured_Data::JSON_FLAGS
			) . ';',
			'before'
		);
	}

	/**
	 * Groups the theme's patterns in the inserter.
	 */
	public function register_pattern_category(): void {
		register_block_pattern_category(
			'alder-finch',
			array( 'label' => __( 'Alder & Finch', 'alder-finch' ) )
		);
	}

	/**
	 * Groups the theme's content blocks in the inserter, ahead of the core groups, so the owner finds them together.
	 * The header, footer and breadcrumbs stay in the core Theme group with the other site blocks.
	 *
	 * @param array<int, array<string, mixed>> $categories Block categories.
	 * @return array<int, array<string, mixed>>
	 */
	public function add_block_category( array $categories ): array {
		array_unshift(
			$categories,
			array(
				'slug'  => 'alder-finch',
				'title' => __( 'Alder & Finch', 'alder-finch' ),
				'icon'  => null,
			)
		);

		return $categories;
	}

	/**
	 * Enqueues the global stylesheet. The path lets WordPress inline it, so it costs no extra request.
	 */
	public function enqueue_styles(): void {
		wp_enqueue_style(
			'alder-finch-global',
			get_theme_file_uri( 'assets/css/global.css' ),
			array(),
			self::VERSION
		);
		wp_style_add_data( 'alder-finch-global', 'path', get_theme_file_path( 'assets/css/global.css' ) );
	}

	/**
	 * Lets WordPress inline the global and block stylesheets, which are small, so no stylesheet blocks the first paint.
	 */
	public function inline_size_limit(): int {
		return 64000;
	}

	/**
	 * Removes the emoji script and its styles: every browser the theme supports draws emoji itself, and the script
	 * runs before the first paint.
	 */
	public function remove_emoji(): void {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
	}

	/**
	 * Preloads the two variable fonts so headings do not swap after the first paint.
	 */
	public function preload_fonts(): void {
		foreach ( self::PRELOADED_FONTS as $font ) {
			printf(
				'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
				esc_url( get_theme_file_uri( $font ) )
			);
		}
	}
}
