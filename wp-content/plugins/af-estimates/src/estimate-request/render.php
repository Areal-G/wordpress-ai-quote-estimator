<?php
/**
 * Server render for the estimate request block.
 *
 * Prints the whole form, so it is readable, labelled and usable before the view
 * script loads; the script then adds checks, the progress view and the result.
 * Renders nothing when the plugin's configuration is unavailable.
 *
 * @package AlderFinch\Estimates
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var string               $content    Rendered inner blocks (extras for the side column).
 */

declare( strict_types=1 );

use AlderFinch\Estimates\Labels;
use AlderFinch\Estimates\Request_Validator;

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'AlderFinch\Estimates\block_config' ) ) {
	return;
}

$af_config     = \AlderFinch\Estimates\block_config();
$af_variant    = 'compact' === ( $attributes['variant'] ?? '' ) ? 'compact' : 'full';
$af_id         = wp_unique_id( 'af-estimate-' );
$af_all_types  = array_map( 'strval', (array) ( $af_config['project_types'] ?? array() ) );
$af_chosen     = array_filter( (array) ( $attributes['projectTypes'] ?? array() ), 'is_string' );
$af_types      = $af_chosen ? array_intersect_key( $af_all_types, array_flip( $af_chosen ) ) : $af_all_types;
$af_types      = $af_types ? $af_types : $af_all_types;
$af_selected   = (string) ( $attributes['selectedType'] ?? '' );
$af_max_chars  = max( 1, (int) ( $af_config['max_description'] ?? 2000 ) );
$af_min_chars  = max( 0, (int) ( $af_config['min_description'] ?? 30 ) );
$af_level      = (int) ( $attributes['headingLevel'] ?? 1 );
$af_level      = in_array( $af_level, array( 1, 2, 3 ), true ) ? $af_level : 1;
$af_heading    = 'h' . $af_level;
$af_subheading = 'h' . ( $af_level + 1 );

if ( ! $af_types ) {
	return;
}

/**
 * Loads one of the block's front-end bundles, built next to this file. The hero card and the full form load
 * different files, so a page with only the card never downloads the form's script, translations or styles.
 * Scripts go in the footer and are deferred, so nothing here blocks the page from drawing.
 *
 * @param string $bundle     `handoff` or `form`.
 * @param bool   $with_style Whether the bundle has its own stylesheet.
 */
$af_load_bundle = static function ( string $bundle, bool $with_style ): void {
	$handle = 'af-estimates-' . $bundle;

	if ( ! wp_script_is( $handle, 'registered' ) ) {
		/**
		 * The bundle's dependencies and version, written by the build next to it.
		 *
		 * @var array{dependencies: list<non-empty-string>, version: string} $asset
		 */
		$asset = require __DIR__ . '/' . $bundle . '.asset.php';
		/**
		 * Never empty: the URL always ends in the file name.
		 *
		 * @var non-empty-string $src
		 */
		$src = plugins_url( $bundle . '.js', __FILE__ );

		wp_register_script(
			$handle,
			$src,
			$asset['dependencies'],
			$asset['version'],
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		// Translations make wp-i18n a dependency, so only bundles with text of their own ask for them.
		if ( in_array( 'wp-i18n', $asset['dependencies'], true ) ) {
			wp_set_script_translations( $handle, 'af-estimates' );
		}

		if ( $with_style ) {
			// After the block's own stylesheet, whose rules the form's build on.
			$base_style = generate_block_asset_handle( 'af-estimates/estimate-request', 'style' );
			wp_register_style( $handle, plugins_url( $bundle . '.css', __FILE__ ), array( $base_style ), $asset['version'] );
			wp_style_add_data( $handle, 'rtl', 'replace' );
			// With a path WordPress can print the file inline, within the site's inline-styles budget.
			wp_style_add_data( $handle, 'path', __DIR__ . '/' . $bundle . '.css' );
		}
	}

	wp_enqueue_script( $handle );
	if ( $with_style ) {
		wp_enqueue_style( $handle );
	}
};

if ( 'compact' === $af_variant ) {
	$af_page_url = (string) ( $attributes['estimatePageUrl'] ?? '' );
	if ( '' === $af_page_url ) {
		return;
	}
	$af_load_bundle( 'handoff', false );
	?>
	<div <?php echo get_block_wrapper_attributes( array( 'class' => 'af-estimate af-estimate--compact' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core escapes every attribute. ?>>
		<form class="af-estimate__card" action="<?php echo esc_url( $af_page_url ); ?>" method="get" data-af-handoff>
			<?php if ( 1 === count( $af_types ) ) : ?>
				<?php /* A card on a kitchen page is about a kitchen: no question to ask. */ ?>
				<input type="hidden" name="project_type" value="<?php echo esc_attr( (string) array_key_first( $af_types ) ); ?>">
			<?php else : ?>
				<fieldset class="af-estimate__field">
					<legend class="af-estimate__label"><?php esc_html_e( 'What are we renovating?', 'af-estimates' ); ?></legend>
					<div class="af-estimate__chips">
						<?php foreach ( $af_types as $af_key => $af_label ) : ?>
							<label class="af-estimate__chip">
								<input type="radio" name="project_type" value="<?php echo esc_attr( (string) $af_key ); ?>" <?php checked( $af_selected, (string) $af_key ); ?>>
								<span><?php echo esc_html( $af_label ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				</fieldset>
			<?php endif; ?>
			<div class="af-estimate__field">
				<label class="af-estimate__label" for="<?php echo esc_attr( $af_id . '-description' ); ?>"><?php esc_html_e( 'Describe the job in your own words', 'af-estimates' ); ?></label>
				<?php /* No name on purpose: the text travels in sessionStorage, never in the page address. */ ?>
				<textarea class="af-estimate__input" id="<?php echo esc_attr( $af_id . '-description' ); ?>" rows="3" maxlength="<?php echo esc_attr( (string) $af_max_chars ); ?>" data-af-handoff-description></textarea>
			</div>
			<div class="af-estimate__actions">
				<button type="submit" class="af-estimate__button af-estimate__button--primary"><?php esc_html_e( 'Get my price range', 'af-estimates' ); ?></button>
				<p class="af-estimate__hint"><?php esc_html_e( 'Free, no phone call needed', 'af-estimates' ); ?></p>
			</div>
		</form>
	</div>
	<?php
	return;
}

$af_load_bundle( 'form', true );

$af_heading_text = trim( (string) ( $attributes['heading'] ?? '' ) );
$af_heading_text = '' !== $af_heading_text ? $af_heading_text : __( 'Tell us about the job', 'af-estimates' );
$af_show_aside   = (bool) ( $attributes['showAside'] ?? true );
$af_months       = max( 1, (int) ( $af_config['retention_months'] ?? 12 ) );
$af_privacy_url  = (string) ( $af_config['privacy_url'] ?? '' );

$af_home_built = Labels::home_built();
$af_start      = Labels::start();
$af_finishes   = Labels::finish();
$af_hints      = method_exists( Labels::class, 'finish_hints' ) // @phpstan-ignore function.impossibleType
	? Labels::finish_hints()
	: array(
		'budget'  => __( 'Stock cabinets, laminate', 'af-estimates' ),
		'mid'     => __( 'Semi-custom, quartz', 'af-estimates' ),
		'premium' => __( 'Custom, stone, built-ins', 'af-estimates' ),
	);

$af_client_config = array(
	'restUrl'        => esc_url_raw( (string) ( $af_config['rest_url'] ?? '' ) ),
	'bookingUrl'     => esc_url_raw( (string) ( $af_config['booking_url'] ?? '' ) ),
	'homeUrl'        => home_url( '/' ),
	'phone'          => (string) ( $af_config['phone'] ?? '' ),
	'projectTypes'   => array_map( 'strval', array_keys( $af_types ) ),
	'minDescription' => $af_min_chars,
	'maxDescription' => $af_max_chars,
	'maxName'        => Request_Validator::MAX_NAME,
	'maxPhone'       => Request_Validator::MAX_PHONE,
	'homeBuilt'      => array_map( 'strval', array_keys( $af_home_built ) ),
	'start'          => array_map( 'strval', array_keys( $af_start ) ),
	'finish'         => array_map( 'strval', array_keys( $af_finishes ) ),
	'headingLevel'   => $af_level,
);

// Only signed-in users get a nonce: a page cache must never hand a visitor someone's expired one.
if ( '' !== (string) ( $af_config['nonce'] ?? '' ) ) {
	$af_client_config['nonce'] = (string) $af_config['nonce'];
}

$af_wrapper = get_block_wrapper_attributes(
	array(
		'class'          => 'af-estimate af-estimate--full' . ( $af_show_aside ? ' has-aside' : '' ),
		'data-af-config' => (string) wp_json_encode( $af_client_config ),
		'data-af-view'   => 'form',
	)
);

/**
 * Prints a field's hidden error line; the view script fills and shows it.
 *
 * Written as a closure so a page with two estimate blocks doesn't declare it twice.
 *
 * @param string $field Field name.
 */
$af_error = static function ( string $field ) use ( $af_id ): void {
	?>
	<p class="af-estimate__error" id="<?php echo esc_attr( $af_id . '-' . $field . '-error' ); ?>" data-af-error="<?php echo esc_attr( $field ); ?>" hidden>
		<svg class="af-estimate__error-icon" width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" focusable="false"><circle cx="10" cy="10" r="10" fill="currentColor"/><path d="M10 5v6M10 14v1" stroke-width="2.2" stroke-linecap="round"/></svg>
		<span data-af-error-text></span>
	</p>
	<?php
};
?>
<div <?php echo $af_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core escapes every attribute. ?>>
	<div class="af-estimate__layout">
		<div class="af-estimate__header">
			<ol class="af-estimate__steps" aria-label="<?php esc_attr_e( 'Steps', 'af-estimates' ); ?>">
				<li data-af-step="project" aria-current="step"><?php esc_html_e( '1 Your project', 'af-estimates' ); ?></li>
				<li data-af-step="estimate"><?php esc_html_e( '2 Your estimate', 'af-estimates' ); ?></li>
				<li data-af-step="visit"><?php esc_html_e( '3 Site visit', 'af-estimates' ); ?></li>
			</ol>
			<<?php echo tag_escape( $af_heading ); ?> class="af-estimate__title" tabindex="-1" data-af-title><?php echo esc_html( $af_heading_text ); ?></<?php echo tag_escape( $af_heading ); ?>>
			<p class="af-estimate__lead" data-af-lead><?php esc_html_e( "Write it the way you'd explain it to a friend. The more you say, the tighter your range.", 'af-estimates' ); ?></p>
		</div>

		<div class="af-estimate__body">
			<div class="af-estimate__notice-area" data-af-notice></div>

			<div class="af-estimate__summary" data-af-summary tabindex="-1" hidden></div>

			<form class="af-estimate__form" method="post" novalidate data-af-form>
				<fieldset class="af-estimate__field" aria-describedby="<?php echo esc_attr( $af_id . '-project_type-hint' ); ?>" data-af-field="project_type">
					<legend class="af-estimate__label"><?php esc_html_e( 'Type of project', 'af-estimates' ); ?></legend>
					<p class="af-estimate__sr-only" id="<?php echo esc_attr( $af_id . '-project_type-hint' ); ?>"><?php esc_html_e( 'Required. Choose one.', 'af-estimates' ); ?></p>
					<div class="af-estimate__chips">
						<?php foreach ( $af_types as $af_key => $af_label ) : ?>
							<label class="af-estimate__chip">
								<input type="radio" name="project_type" value="<?php echo esc_attr( (string) $af_key ); ?>" required <?php checked( $af_selected, (string) $af_key ); ?>>
								<span><?php echo esc_html( $af_label ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
					<?php $af_error( 'project_type' ); ?>
				</fieldset>

				<div class="af-estimate__field" data-af-field="description">
					<label class="af-estimate__label" for="<?php echo esc_attr( $af_id . '-description' ); ?>"><?php esc_html_e( 'Describe the job', 'af-estimates' ); ?></label>
					<textarea class="af-estimate__input" id="<?php echo esc_attr( $af_id . '-description' ); ?>" name="description" rows="5" required minlength="<?php echo esc_attr( (string) $af_min_chars ); ?>" maxlength="<?php echo esc_attr( (string) $af_max_chars ); ?>" aria-describedby="<?php echo esc_attr( $af_id . '-description-hint ' . $af_id . '-description-count' ); ?>"></textarea>
					<div class="af-estimate__field-foot">
						<p class="af-estimate__hint" id="<?php echo esc_attr( $af_id . '-description-hint' ); ?>"><?php esc_html_e( 'Room size, what stays, what moves, any finishes you have in mind.', 'af-estimates' ); ?></p>
						<p class="af-estimate__hint af-estimate__count" id="<?php echo esc_attr( $af_id . '-description-count' ); ?>">
							<?php
							printf(
								/* translators: 1: characters typed so far, 2: the most characters allowed. */
								esc_html__( '%1$s / %2$s', 'af-estimates' ),
								'<span data-af-count>0</span>',
								esc_html( number_format_i18n( $af_max_chars ) )
							);
							?>
							<span class="af-estimate__sr-only"><?php esc_html_e( 'characters', 'af-estimates' ); ?></span>
						</p>
					</div>
					<?php $af_error( 'description' ); ?>
				</div>

				<div class="af-estimate__row af-estimate__row--3">
					<div class="af-estimate__field" data-af-field="home_built">
						<label class="af-estimate__label" for="<?php echo esc_attr( $af_id . '-home_built' ); ?>"><?php esc_html_e( 'Home built', 'af-estimates' ); ?></label>
						<select class="af-estimate__input" id="<?php echo esc_attr( $af_id . '-home_built' ); ?>" name="home_built" required>
							<option value=""><?php esc_html_e( 'Choose one', 'af-estimates' ); ?></option>
							<?php foreach ( $af_home_built as $af_value => $af_label ) : ?>
								<option value="<?php echo esc_attr( (string) $af_value ); ?>"><?php echo esc_html( $af_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php $af_error( 'home_built' ); ?>
					</div>
					<div class="af-estimate__field" data-af-field="start">
						<label class="af-estimate__label" for="<?php echo esc_attr( $af_id . '-start' ); ?>"><?php esc_html_e( 'Start', 'af-estimates' ); ?></label>
						<select class="af-estimate__input" id="<?php echo esc_attr( $af_id . '-start' ); ?>" name="start" required>
							<option value=""><?php esc_html_e( 'Choose one', 'af-estimates' ); ?></option>
							<?php foreach ( $af_start as $af_value => $af_label ) : ?>
								<option value="<?php echo esc_attr( (string) $af_value ); ?>"><?php echo esc_html( $af_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php $af_error( 'start' ); ?>
					</div>
					<div class="af-estimate__field" data-af-field="zip">
						<label class="af-estimate__label" for="<?php echo esc_attr( $af_id . '-zip' ); ?>"><?php esc_html_e( 'ZIP code', 'af-estimates' ); ?></label>
						<input class="af-estimate__input" id="<?php echo esc_attr( $af_id . '-zip' ); ?>" name="zip" type="text" inputmode="numeric" autocomplete="postal-code" maxlength="5" pattern="[0-9]{5}" required>
						<?php $af_error( 'zip' ); ?>
					</div>
				</div>

				<fieldset class="af-estimate__field" data-af-field="finish">
					<legend class="af-estimate__label"><?php esc_html_e( 'Finishes', 'af-estimates' ); ?></legend>
					<div class="af-estimate__row af-estimate__row--3">
						<?php foreach ( $af_finishes as $af_value => $af_finish ) : ?>
							<label class="af-estimate__option-card">
								<input type="radio" name="finish" value="<?php echo esc_attr( (string) $af_value ); ?>" required>
								<span>
									<strong><?php echo esc_html( $af_finish ); ?></strong>
									<?php if ( isset( $af_hints[ $af_value ] ) ) : ?>
										<?php /* Non-breaking hyphens keep words such as "built-ins" whole in the narrow cards. */ ?>
										<span class="af-estimate__hint"><?php echo esc_html( str_replace( '-', "\u{2011}", $af_hints[ $af_value ] ) ); ?></span>
									<?php endif; ?>
								</span>
							</label>
						<?php endforeach; ?>
					</div>
					<?php $af_error( 'finish' ); ?>
				</fieldset>

				<div class="af-estimate__row af-estimate__row--2 af-estimate__contact">
					<div class="af-estimate__field" data-af-field="name">
						<label class="af-estimate__label" for="<?php echo esc_attr( $af_id . '-name' ); ?>"><?php esc_html_e( 'Your name', 'af-estimates' ); ?></label>
						<input class="af-estimate__input" id="<?php echo esc_attr( $af_id . '-name' ); ?>" name="name" type="text" autocomplete="name" maxlength="<?php echo esc_attr( (string) Request_Validator::MAX_NAME ); ?>" required>
						<?php $af_error( 'name' ); ?>
					</div>
					<div class="af-estimate__field" data-af-field="email">
						<label class="af-estimate__label" for="<?php echo esc_attr( $af_id . '-email' ); ?>"><?php esc_html_e( 'Email', 'af-estimates' ); ?></label>
						<input class="af-estimate__input" id="<?php echo esc_attr( $af_id . '-email' ); ?>" name="email" type="email" autocomplete="email" required>
						<?php $af_error( 'email' ); ?>
					</div>
					<div class="af-estimate__field" data-af-field="phone">
						<label class="af-estimate__label" for="<?php echo esc_attr( $af_id . '-phone' ); ?>">
							<?php esc_html_e( 'Phone', 'af-estimates' ); ?>
							<span class="af-estimate__optional"><?php esc_html_e( '(optional)', 'af-estimates' ); ?></span>
						</label>
						<input class="af-estimate__input" id="<?php echo esc_attr( $af_id . '-phone' ); ?>" name="phone" type="tel" autocomplete="tel" maxlength="<?php echo esc_attr( (string) Request_Validator::MAX_PHONE ); ?>">
						<?php $af_error( 'phone' ); ?>
					</div>
				</div>

				<div class="af-estimate__trap" aria-hidden="true">
					<label for="<?php echo esc_attr( $af_id . '-website' ); ?>"><?php esc_html_e( 'Leave this empty', 'af-estimates' ); ?></label>
					<input id="<?php echo esc_attr( $af_id . '-website' ); ?>" name="website" type="text" tabindex="-1" autocomplete="off">
				</div>

				<div class="af-estimate__field" data-af-field="consent">
					<label class="af-estimate__consent">
						<input type="checkbox" name="consent" value="1" required>
						<span>
							<?php
							printf(
								esc_html(
									/* translators: 1: how many months details are kept, 2: link to the privacy notice. */
									_n(
										'Send my description to our estimating assistant to draft the price range. It runs on Claude, an AI model by Anthropic. We keep your details for %1$s month. %2$s',
										'Send my description to our estimating assistant to draft the price range. It runs on Claude, an AI model by Anthropic. We keep your details for %1$s months. %2$s',
										$af_months,
										'af-estimates'
									)
								),
								esc_html( number_format_i18n( $af_months ) ),
								'' !== $af_privacy_url ? '<a href="' . esc_url( $af_privacy_url ) . '">' . esc_html__( 'Privacy notice', 'af-estimates' ) . '</a>' : ''
							);
							?>
						</span>
					</label>
					<?php $af_error( 'consent' ); ?>
				</div>

				<div class="af-estimate__actions">
					<button type="submit" class="af-estimate__button af-estimate__button--primary"><?php esc_html_e( 'Get my price range', 'af-estimates' ); ?></button>
					<p class="af-estimate__hint"><?php esc_html_e( 'Takes about a minute. Nobody will call unless you ask.', 'af-estimates' ); ?></p>
				</div>
			</form>

			<div class="af-estimate__working" data-af-working hidden></div>
			<div class="af-estimate__result" data-af-result hidden></div>
		</div>

		<?php if ( $af_show_aside ) : ?>
			<aside class="af-estimate__aside" aria-label="<?php esc_attr_e( 'About your estimate', 'af-estimates' ); ?>">
				<div class="af-estimate__panel">
					<<?php echo tag_escape( $af_subheading ); ?> class="af-estimate__panel-title"><?php esc_html_e( "What you'll get", 'af-estimates' ); ?></<?php echo tag_escape( $af_subheading ); ?>>
					<ol class="af-estimate__benefits">
						<li><?php esc_html_e( 'A price range for the whole job', 'af-estimates' ); ?></li>
						<li><?php esc_html_e( 'Every line priced from our own price book', 'af-estimates' ); ?></li>
						<li><?php esc_html_e( 'The questions that would narrow it down', 'af-estimates' ); ?></li>
					</ol>
				</div>
				<div class="af-estimate__note">
					<strong><?php esc_html_e( 'A guide price, not a contract', 'af-estimates' ); ?></strong>
					<p><?php esc_html_e( 'Your project lead checks every estimate and fixes the price after measuring at your home.', 'af-estimates' ); ?></p>
				</div>
				<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- inner blocks escape their own output. ?>
			</aside>
		<?php endif; ?>
	</div>
	<?php /* Outside the parts marked busy while the estimate is worked out, so each progress step is read out. */ ?>
	<p class="af-estimate__sr-only" aria-live="polite" data-af-live></p>
</div>
