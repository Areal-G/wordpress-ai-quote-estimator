<?php
/**
 * Estimates → Price book.
 *
 * @package AlderFinch\Estimates
 */

declare( strict_types=1 );

namespace AlderFinch\Estimates\Admin;

use AlderFinch\Estimates\Csv;
use AlderFinch\Estimates\Labels;
use AlderFinch\Estimates\Money;
use AlderFinch\Estimates\Plugin;
use AlderFinch\Estimates\Pricing\Price_Book;
use AlderFinch\Estimates\Pricing\Price_Book_Csv;
use AlderFinch\Estimates\Pricing\Price_Book_Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Lists, adds, edits and deletes price book items, sets project management and rounding, and imports and exports
 * the items as CSV. Forms post back to this page; a failed form is drawn again with its messages, and a saved one
 * redirects with a notice.
 *
 * @phpstan-import-type Item from Price_Book
 */
final class Price_Book_Page {

	public const SAVE_ITEM   = 'af_estimates_save_item';
	public const DELETE_ITEM = 'af_estimates_delete_item';
	public const SAVE_TOTALS = 'af_estimates_save_totals';
	public const IMPORT_CSV  = 'af_estimates_import_price_book';
	public const EXPORT_CSV  = 'af_estimates_export_price_book';

	public const MAX_UPLOAD_BYTES = 512000;

	/**
	 * User meta holding a refused form's messages and values until the page draws it again.
	 */
	public const FORM_META = 'af_estimates_price_book_form';

	/**
	 * The plugin's services.
	 *
	 * @var Plugin
	 */
	private Plugin $plugin;

	/**
	 * Messages for the form being drawn again, keyed by field.
	 *
	 * @var array<string, string>
	 */
	private array $errors = array();

	/**
	 * What was submitted, for drawing the form again.
	 *
	 * @var array<string, mixed>
	 */
	private array $submitted = array();

	/**
	 * Problems in an imported file, with their row numbers.
	 *
	 * @var list<string>
	 */
	private array $import_errors = array();

	/**
	 * Creates the page.
	 *
	 * @param Plugin $plugin The plugin's services.
	 */
	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Registers the form handlers on admin-post.php.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::SAVE_ITEM, array( $this, 'save_item' ) );
		add_action( 'admin_post_' . self::DELETE_ITEM, array( $this, 'delete_item' ) );
		add_action( 'admin_post_' . self::SAVE_TOTALS, array( $this, 'save_totals' ) );
		add_action( 'admin_post_' . self::IMPORT_CSV, array( $this, 'import_csv' ) );
		add_action( 'admin_post_' . self::EXPORT_CSV, array( $this, 'export_csv' ) );
	}

	/**
	 * Runs before the page is drawn: picks up the messages and values of a form that was just refused, so it is drawn
	 * again as it was sent.
	 */
	public function load(): void {
		$user_id = get_current_user_id();

		if ( $user_id < 1 ) {
			return;
		}

		$kept = get_user_meta( $user_id, self::FORM_META, true );
		delete_user_meta( $user_id, self::FORM_META );

		if ( ! is_array( $kept ) ) {
			return;
		}

		$this->errors        = array_filter( is_array( $kept['errors'] ?? null ) ? $kept['errors'] : array(), 'is_string' );
		$this->submitted     = is_array( $kept['submitted'] ?? null ) ? $kept['submitted'] : array();
		$this->import_errors = array_values( array_filter( is_array( $kept['import_errors'] ?? null ) ? $kept['import_errors'] : array(), 'is_string' ) );
	}

	/**
	 * Adds or updates an item.
	 */
	public function save_item(): void {
		Admin::authorize( self::SAVE_ITEM );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked in Admin::authorize().
		$original = isset( $_POST['original_key'] ) ? sanitize_text_field( wp_unslash( $_POST['original_key'] ) ) : '';
		$raw      = array(
			'key'          => isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '',
			'label'        => isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
			'unit'         => isset( $_POST['unit'] ) ? sanitize_key( wp_unslash( $_POST['unit'] ) ) : '',
			'low'          => isset( $_POST['low'] ) ? sanitize_text_field( wp_unslash( $_POST['low'] ) ) : '',
			'high'         => isset( $_POST['high'] ) ? sanitize_text_field( wp_unslash( $_POST['high'] ) ) : '',
			'used_for'     => isset( $_POST['used_for'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['used_for'] ) ) : array(),
			'max_quantity' => isset( $_POST['max_quantity'] ) ? sanitize_text_field( wp_unslash( $_POST['max_quantity'] ) ) : '',
		);
		// phpcs:enable

		$book  = $this->plugin->price_book();
		$items = $book->items();

		if ( '' !== $original && ! isset( $items[ $original ] ) ) {
			Notices::add( esc_html__( 'That item no longer exists. Add it again if you still need it.', 'af-estimates' ), 'error' );
			$this->redirect();
		}

		$taken  = array_values( array_diff( array_map( 'strval', array_keys( $items ) ), array( $original ) ) );
		$result = ( new Price_Book_Validator( array_keys( $book->project_types() ) ) )->validate_item( $raw, $taken );

		if ( null === $result['item'] ) {
			$this->errors                    = $result['errors'];
			$this->submitted                 = $raw;
			$this->submitted['original_key'] = $original;
			$this->refuse( array( 'edit' => '' !== $original ? $original : 'new' ) );
		}

		$saved = array();
		$added = '' === $original;

		foreach ( $items as $key => $item ) {
			$saved[] = (string) $key === $original ? $result['item'] : $item;
		}

		if ( $added ) {
			$saved[] = $result['item'];
		}

		$book->with_items( $saved )->save();

		Notices::add(
			esc_html(
				sprintf(
					/* translators: %s: item name. */
					$added ? __( '“%s” added to the price book.', 'af-estimates' ) : __( '“%s” saved.', 'af-estimates' ),
					$result['item']['label']
				)
			)
		);
		$this->redirect();
	}

	/**
	 * Deletes an item after the confirmation screen.
	 */
	public function delete_item(): void {
		Admin::authorize( self::DELETE_ITEM );

		$key   = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in Admin::authorize().
		$book  = $this->plugin->price_book();
		$items = $book->items();

		if ( ! isset( $items[ $key ] ) ) {
			Notices::add( esc_html__( 'That item was already deleted.', 'af-estimates' ), 'error' );
			$this->redirect();
		}

		if ( 1 === count( $items ) ) {
			Notices::add( esc_html__( 'The price book needs at least one item, so the last one can’t be deleted.', 'af-estimates' ), 'error' );
			$this->redirect();
		}

		$label = $items[ $key ]['label'];
		unset( $items[ $key ] );
		$book->with_items( array_values( $items ) )->save();

		/* translators: %s: item name. */
		Notices::add( esc_html( sprintf( __( '“%s” deleted from the price book.', 'af-estimates' ), $label ) ) );
		$this->redirect();
	}

	/**
	 * Saves project management and rounding.
	 */
	public function save_totals(): void {
		Admin::authorize( self::SAVE_TOTALS );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked in Admin::authorize().
		$percent  = isset( $_POST['management_percent'] ) ? filter_var( wp_unslash( $_POST['management_percent'] ), FILTER_VALIDATE_INT ) : false;
		$round_to = isset( $_POST['round_to'] ) ? filter_var( wp_unslash( $_POST['round_to'] ), FILTER_VALIDATE_INT ) : false;
		// phpcs:enable

		if ( false === $percent || $percent < 0 || $percent > 50 ) {
			$this->errors['management_percent'] = __( 'Project management must be a whole number from 0 to 50.', 'af-estimates' );
		}

		if ( ! in_array( $round_to, Price_Book::ROUNDING, true ) ) {
			$this->errors['round_to'] = __( 'Choose a rounding step from the list.', 'af-estimates' );
		}

		if ( array() !== $this->errors || false === $percent || ! is_int( $round_to ) ) {
			$this->submitted = array(
				'management_percent' => isset( $_POST['management_percent'] ) ? sanitize_text_field( wp_unslash( $_POST['management_percent'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in Admin::authorize().
			);
			$this->refuse();
		}

		$this->plugin->price_book()->with_totals( $percent, $round_to )->save();

		Notices::add( esc_html__( 'Project management and rounding saved.', 'af-estimates' ) );
		$this->redirect();
	}

	/**
	 * Replaces the items with an uploaded CSV file, only when every row is valid.
	 */
	public function import_csv(): void {
		Admin::authorize( self::IMPORT_CSV );

		$file = $_FILES['price_book_csv'] ?? null; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Checked in Admin::authorize(); the file is read as text and every cell is validated.

		if ( ! is_array( $file ) || UPLOAD_ERR_OK !== ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || ! is_string( $file['tmp_name'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			$this->import_errors = array( __( 'Choose a CSV file to import.', 'af-estimates' ) );
			$this->refuse();
		}

		if ( (int) ( $file['size'] ?? 0 ) > self::MAX_UPLOAD_BYTES ) {
			/* translators: %s: size limit, such as 500 KB. */
			$this->import_errors = array( sprintf( __( 'The file is too large. Keep it under %s.', 'af-estimates' ), size_format( self::MAX_UPLOAD_BYTES ) ) );
			$this->refuse();
		}

		$csv = (string) file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading an uploaded temporary file.

		if ( $this->import( $csv ) ) {
			$this->redirect();
		}

		$this->refuse();
	}

	/**
	 * Imports CSV text: every row is checked, and nothing is saved if any row fails.
	 *
	 * @param string $csv CSV text.
	 * @return bool Whether the items were replaced.
	 */
	public function import( string $csv ): bool {
		$book   = $this->plugin->price_book();
		$result = ( new Price_Book_Csv() )->parse( $csv, array_keys( $book->project_types() ) );

		if ( array() !== $result['errors'] ) {
			$this->import_errors = $result['errors'];
			return false;
		}

		$book->with_items( $result['items'] )->save();

		/* translators: %s: number of items. */
		Notices::add( esc_html( sprintf( _n( 'Imported %s item. The price book now holds only the items in the file.', 'Imported %s items. The price book now holds only the items in the file.', count( $result['items'] ), 'af-estimates' ), number_format_i18n( count( $result['items'] ) ) ) ) );

		return true;
	}

	/**
	 * Downloads the items as CSV.
	 */
	public function export_csv(): void {
		Admin::authorize( self::EXPORT_CSV, false );

		Csv::download( 'price-book-' . wp_date( 'Y-m-d' ) . '.csv', ( new Price_Book_Csv() )->export( $this->plugin->price_book() ) );
	}

	/**
	 * Messages for the form being drawn again.
	 *
	 * @return array<string, string>
	 */
	public function errors(): array {
		return $this->errors;
	}

	/**
	 * Problems found in the last import.
	 *
	 * @return list<string>
	 */
	public function import_errors(): array {
		return $this->import_errors;
	}

	/**
	 * Draws the list, the item form or the delete confirmation.
	 */
	public function render(): void {
		if ( ! current_user_can( Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage estimates.', 'af-estimates' ), '', array( 'response' => 403 ) );
		}

		$book = $this->plugin->price_book();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Choosing what to show; nothing changes.
		$edit   = isset( $_GET['edit'] ) ? sanitize_text_field( wp_unslash( $_GET['edit'] ) ) : '';
		$delete = isset( $_GET['delete'] ) ? sanitize_text_field( wp_unslash( $_GET['delete'] ) ) : '';
		// phpcs:enable

		if ( array() !== $this->submitted && isset( $this->submitted['key'] ) ) {
			$this->render_item_form( $book, $this->submitted );
			return;
		}

		if ( '' !== $edit ) {
			$item = 'new' === $edit ? null : $book->item( $edit );

			if ( 'new' === $edit || null !== $item ) {
				$this->render_item_form( $book, null === $item ? array() : $item + array( 'original_key' => $item['key'] ) );
				return;
			}
		}

		if ( '' !== $delete && null !== $book->item( $delete ) ) {
			$this->render_delete_confirmation( (array) $book->item( $delete ) );
			return;
		}

		$this->render_list( $book );
	}

	/**
	 * The items, totals settings and CSV tools.
	 *
	 * @param Price_Book $book Price book.
	 */
	private function render_list( Price_Book $book ): void {
		$types = $book->project_types();
		?>
		<div class="wrap af-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Price book', 'af-estimates' ); ?></h1>
			<a href="<?php echo esc_url( Admin::url( Admin::PRICE_BOOK, array( 'edit' => 'new' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add item', 'af-estimates' ); ?></a>
			<a href="<?php echo esc_url( Admin::action_url( self::EXPORT_CSV ) ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'af-estimates' ); ?></a>
			<hr class="wp-header-end">
			<?php Notices::render(); ?>
			<p><?php esc_html_e( 'Every estimate is priced from this list. The assistant picks items and amounts; the prices and sums always come from here.', 'af-estimates' ); ?></p>

			<table class="wp-list-table widefat striped af-price-book">
				<caption class="screen-reader-text"><?php esc_html_e( 'Price book items', 'af-estimates' ); ?></caption>
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Key', 'af-estimates' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Item', 'af-estimates' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Unit', 'af-estimates' ); ?></th>
						<th scope="col" class="af-num"><?php esc_html_e( 'Low', 'af-estimates' ); ?></th>
						<th scope="col" class="af-num"><?php esc_html_e( 'High', 'af-estimates' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Used for', 'af-estimates' ); ?></th>
						<th scope="col" class="af-num"><?php esc_html_e( 'Most per estimate', 'af-estimates' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'af-estimates' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $book->items() as $item ) : ?>
						<tr>
							<td><code><?php echo esc_html( $item['key'] ); ?></code></td>
							<td><?php echo esc_html( $item['label'] ); ?></td>
							<td><?php echo esc_html( Labels::of( Labels::units(), $item['unit'] ) ); ?></td>
							<td class="af-num"><?php echo esc_html( Money::format( $item['low'] ) ); ?></td>
							<td class="af-num"><?php echo esc_html( Money::format( $item['high'] ) ); ?></td>
							<td><?php echo esc_html( self::used_for_text( $item['used_for'], $types ) ); ?></td>
							<td class="af-num"><?php echo esc_html( number_format_i18n( $item['max_quantity'] ) ); ?></td>
							<td class="af-row-links">
								<a href="<?php echo esc_url( Admin::url( Admin::PRICE_BOOK, array( 'edit' => $item['key'] ) ) ); ?>">
									<?php esc_html_e( 'Edit', 'af-estimates' ); ?><span class="screen-reader-text"> <?php echo esc_html( $item['label'] ); ?></span>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<div class="af-columns af-columns--two">
				<?php
				$this->render_totals_form( $book );
				$this->render_import_form();
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * The project types an item is used for: "All" when it is used for every type.
	 *
	 * @param list<string>          $used_for Project type slugs.
	 * @param array<string, string> $types    Every project type, slug to name.
	 */
	public static function used_for_text( array $used_for, array $types ): string {
		if ( array() !== $types && array() === array_diff( array_keys( $types ), $used_for ) ) {
			return __( 'All', 'af-estimates' );
		}

		return implode( ', ', array_map( static fn( string $slug ): string => $types[ $slug ] ?? $slug, $used_for ) );
	}

	/**
	 * Project management and rounding.
	 *
	 * @param Price_Book $book Price book.
	 */
	private function render_totals_form( Price_Book $book ): void {
		$percent = isset( $this->submitted['management_percent'] ) && is_string( $this->submitted['management_percent'] ) ? $this->submitted['management_percent'] : (string) $book->management_percent();
		?>
		<section class="af-box" aria-labelledby="af-totals-heading">
			<h2 class="af-box__header" id="af-totals-heading"><?php esc_html_e( 'Totals', 'af-estimates' ); ?></h2>
			<form class="af-box__body" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" novalidate>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_TOTALS ); ?>">
				<?php wp_nonce_field( self::SAVE_TOTALS ); ?>
				<p>
					<label for="af-management"><?php esc_html_e( 'Project management', 'af-estimates' ); ?></label>
					<input type="number" id="af-management" class="small-text" name="management_percent" min="0" max="50" step="1" value="<?php echo esc_attr( $percent ); ?>" <?php $this->describe( 'management_percent', 'af-management-unit' ); ?>>
					<span id="af-management-unit"><?php esc_html_e( '% added to every estimate', 'af-estimates' ); ?></span>
					<?php $this->field_error( 'management_percent' ); ?>
				</p>
				<p>
					<label for="af-round-to"><?php esc_html_e( 'Round totals to', 'af-estimates' ); ?></label>
					<select id="af-round-to" name="round_to" <?php $this->describe( 'round_to' ); ?>>
						<?php foreach ( Price_Book::ROUNDING as $step ) : ?>
							<option value="<?php echo esc_attr( (string) $step ); ?>" <?php selected( $book->round_to(), $step ); ?>><?php echo esc_html( Money::format( $step ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php $this->field_error( 'round_to' ); ?>
				</p>
				<?php submit_button( __( 'Save changes', 'af-estimates' ), 'primary', 'submit', false ); ?>
			</form>
		</section>
		<?php
	}

	/**
	 * CSV import, with any row errors.
	 */
	private function render_import_form(): void {
		?>
		<section class="af-box" aria-labelledby="af-import-heading">
			<h2 class="af-box__header" id="af-import-heading"><?php esc_html_e( 'Import CSV', 'af-estimates' ); ?></h2>
			<form class="af-box__body" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::IMPORT_CSV ); ?>">
				<?php wp_nonce_field( self::IMPORT_CSV ); ?>
				<?php if ( array() !== $this->import_errors ) : ?>
					<div class="notice notice-error inline" role="alert" id="af-import-errors">
						<p><?php esc_html_e( 'Nothing was imported. Fix these rows and try again:', 'af-estimates' ); ?></p>
						<ul class="af-plain-list">
							<?php foreach ( $this->import_errors as $message ) : ?>
								<li><?php echo esc_html( $message ); ?></li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>
				<p>
					<label for="af-import-file"><?php esc_html_e( 'CSV file', 'af-estimates' ); ?></label>
					<input type="file" id="af-import-file" name="price_book_csv" accept=".csv,text/csv" aria-describedby="af-import-description">
				</p>
				<p class="description" id="af-import-description">
					<?php
					/* translators: %s: column names. */
					echo esc_html( sprintf( __( 'Columns: %s. Separate project types in "used_for" with |. The file replaces every item, and only if every row is valid.', 'af-estimates' ), implode( ', ', Price_Book_Csv::COLUMNS ) ) );
					?>
				</p>
				<?php submit_button( __( 'Import CSV', 'af-estimates' ), 'secondary', 'submit', false ); ?>
			</form>
		</section>
		<?php
	}

	/**
	 * The add/edit form.
	 *
	 * @param Price_Book           $book   Price book.
	 * @param array<string, mixed> $values Field values.
	 */
	private function render_item_form( Price_Book $book, array $values ): void {
		$original = is_string( $values['original_key'] ?? null ) ? $values['original_key'] : '';
		$text     = static fn( string $field ): string => isset( $values[ $field ] ) && is_scalar( $values[ $field ] ) ? (string) $values[ $field ] : '';
		$used_for = is_array( $values['used_for'] ?? null ) ? $values['used_for'] : array();
		?>
		<div class="wrap af-admin">
			<p class="af-back"><a href="<?php echo esc_url( Admin::url( Admin::PRICE_BOOK ) ); ?>"><?php esc_html_e( '← Price book', 'af-estimates' ); ?></a></p>
			<h1><?php echo esc_html( '' === $original ? __( 'Add item', 'af-estimates' ) : __( 'Edit item', 'af-estimates' ) ); ?></h1>
			<?php if ( array() !== $this->errors ) : ?>
				<div class="notice notice-error" role="alert"><p><?php esc_html_e( 'The item wasn’t saved. Fix the fields marked below.', 'af-estimates' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" novalidate>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ITEM ); ?>">
				<input type="hidden" name="original_key" value="<?php echo esc_attr( $original ); ?>">
				<?php wp_nonce_field( self::SAVE_ITEM ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="af-item-key"><?php esc_html_e( 'Key', 'af-estimates' ); ?></label></th>
						<td>
							<input type="text" id="af-item-key" class="regular-text code" name="key" value="<?php echo esc_attr( $text( 'key' ) ); ?>" maxlength="<?php echo esc_attr( (string) Price_Book_Validator::MAX_KEY_LENGTH ); ?>" spellcheck="false" <?php $this->describe( 'key', 'af-item-key-description' ); ?>>
							<?php $this->field_error( 'key' ); ?>
							<p class="description" id="af-item-key-description"><?php esc_html_e( 'Lower-case letters, digits and dots, such as tile.floor. The assistant chooses items by this key.', 'af-estimates' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="af-item-label"><?php esc_html_e( 'Item', 'af-estimates' ); ?></label></th>
						<td>
							<input type="text" id="af-item-label" class="regular-text" name="label" value="<?php echo esc_attr( $text( 'label' ) ); ?>" maxlength="<?php echo esc_attr( (string) Price_Book_Validator::MAX_LABEL_LENGTH ); ?>" <?php $this->describe( 'label' ); ?>>
							<?php $this->field_error( 'label' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="af-item-unit"><?php esc_html_e( 'Unit', 'af-estimates' ); ?></label></th>
						<td>
							<select id="af-item-unit" name="unit" <?php $this->describe( 'unit' ); ?>>
								<?php foreach ( Labels::units() as $unit => $label ) : ?>
									<option value="<?php echo esc_attr( $unit ); ?>" <?php selected( $text( 'unit' ), $unit ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<?php $this->field_error( 'unit' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Used for', 'af-estimates' ); ?></th>
						<td>
							<fieldset <?php $this->describe( 'used_for' ); ?>>
								<legend class="screen-reader-text"><?php esc_html_e( 'Used for', 'af-estimates' ); ?></legend>
								<?php foreach ( $book->project_types() as $slug => $label ) : ?>
									<label class="af-inline-check">
										<input type="checkbox" name="used_for[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $used_for, true ) ); ?>>
										<?php echo esc_html( $label ); ?>
									</label>
								<?php endforeach; ?>
							</fieldset>
							<?php $this->field_error( 'used_for' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="af-item-max"><?php esc_html_e( 'Most per estimate', 'af-estimates' ); ?></label></th>
						<td>
							<input type="number" id="af-item-max" class="small-text" name="max_quantity" min="1" step="1" value="<?php echo esc_attr( $text( 'max_quantity' ) ); ?>" <?php $this->describe( 'max_quantity', 'af-item-max-description' ); ?>>
							<?php $this->field_error( 'max_quantity' ); ?>
							<p class="description" id="af-item-max-description"><?php esc_html_e( 'The largest quantity one estimate may use, in the item’s unit. Larger amounts are dropped.', 'af-estimates' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="af-item-low"><?php esc_html_e( 'Low', 'af-estimates' ); ?></label></th>
						<td>
							<span class="af-money-input">$ <input type="number" id="af-item-low" class="small-text" name="low" min="1" step="1" value="<?php echo esc_attr( $text( 'low' ) ); ?>" <?php $this->describe( 'low' ); ?>></span>
							<?php $this->field_error( 'low' ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="af-item-high"><?php esc_html_e( 'High', 'af-estimates' ); ?></label></th>
						<td>
							<span class="af-money-input">$ <input type="number" id="af-item-high" class="small-text" name="high" min="1" step="1" value="<?php echo esc_attr( $text( 'high' ) ); ?>" <?php $this->describe( 'high', 'af-item-price-description' ); ?>></span>
							<?php $this->field_error( 'high' ); ?>
							<p class="description" id="af-item-price-description"><?php esc_html_e( 'Whole dollars per unit, installed.', 'af-estimates' ); ?></p>
						</td>
					</tr>
				</table>
				<p class="submit">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save item', 'af-estimates' ); ?></button>
					<a class="button" href="<?php echo esc_url( Admin::url( Admin::PRICE_BOOK ) ); ?>"><?php esc_html_e( 'Cancel', 'af-estimates' ); ?></a>
					<?php if ( '' !== $original ) : ?>
						<a class="af-delete-link" href="<?php echo esc_url( Admin::url( Admin::PRICE_BOOK, array( 'delete' => $original ) ) ); ?>"><?php esc_html_e( 'Delete item', 'af-estimates' ); ?></a>
					<?php endif; ?>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Asks before deleting an item.
	 *
	 * @param array<string, mixed> $item Item.
	 */
	private function render_delete_confirmation( array $item ): void {
		?>
		<div class="wrap af-admin">
			<h1><?php esc_html_e( 'Delete this item?', 'af-estimates' ); ?></h1>
			<?php /* translators: 1: item name, 2: key. */ ?>
			<p><?php echo esc_html( sprintf( __( '“%1$s” (%2$s) will no longer be used in new estimates. Estimates already made keep their prices.', 'af-estimates' ), (string) ( $item['label'] ?? '' ), (string) ( $item['key'] ?? '' ) ) ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::DELETE_ITEM ); ?>">
				<input type="hidden" name="key" value="<?php echo esc_attr( (string) ( $item['key'] ?? '' ) ); ?>">
				<?php wp_nonce_field( self::DELETE_ITEM ); ?>
				<p>
					<button type="submit" class="button button-primary af-button-danger"><?php esc_html_e( 'Delete item', 'af-estimates' ); ?></button>
					<a class="button" href="<?php echo esc_url( Admin::url( Admin::PRICE_BOOK ) ); ?>"><?php esc_html_e( 'Keep it', 'af-estimates' ); ?></a>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Prints aria-invalid and aria-describedby for a field.
	 *
	 * @param string $field          Field name.
	 * @param string $description_id Id of the field's description, if any.
	 */
	private function describe( string $field, string $description_id = '' ): void {
		$ids = array();

		if ( isset( $this->errors[ $field ] ) ) {
			$ids[] = 'af-error-' . $field;
			echo 'aria-invalid="true" ';
		}

		if ( '' !== $description_id ) {
			$ids[] = $description_id;
		}

		if ( array() !== $ids ) {
			echo 'aria-describedby="' . esc_attr( implode( ' ', $ids ) ) . '"';
		}
	}

	/**
	 * Prints a field's message.
	 *
	 * @param string $field Field name.
	 */
	private function field_error( string $field ): void {
		if ( isset( $this->errors[ $field ] ) ) {
			printf( '<p class="af-field-error" id="%1$s">%2$s</p>', esc_attr( 'af-error-' . $field ), esc_html( $this->errors[ $field ] ) );
		}
	}

	/**
	 * Back to the page, and ends the request.
	 *
	 * @param array<string, string> $args Query arguments, such as the item to edit.
	 */
	private function redirect( array $args = array() ): never {
		wp_safe_redirect( Admin::url( Admin::PRICE_BOOK, $args ) );
		exit;
	}

	/**
	 * Keeps the refused form's messages and values for the next page view, then goes back to the form.
	 *
	 * @param array<string, string> $args Query arguments of the page with the form.
	 */
	private function refuse( array $args = array() ): never {
		update_user_meta(
			get_current_user_id(),
			self::FORM_META,
			array(
				'errors'        => $this->errors,
				'submitted'     => $this->submitted,
				'import_errors' => $this->import_errors,
			)
		);

		$this->redirect( $args );
	}
}
