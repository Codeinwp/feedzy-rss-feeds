<?php
/**
 * Tests that the setup wizard only writes to posts the user may edit or create.
 *
 * @package feedzy-rss-feeds
 */
class Test_Setup_Wizard_Permissions extends WP_UnitTestCase {

	/**
	 * Return AJAX responses through an exception instead of exiting.
	 */
	public function set_up(): void {
		parent::set_up();

		update_option( 'feedzy_wizard_data', array( 'feed' => 'https://example.com/feed' ) );
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, 'get_die_handler' ) );
	}

	/**
	 * Restore request data, options and filters.
	 */
	public function tear_down(): void {
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', array( $this, 'get_die_handler' ) );
		delete_option( 'feedzy_wizard_data' );
		$_POST    = array();
		$_REQUEST = array();

		parent::tear_down();
	}

	/**
	 * Return the test die handler.
	 *
	 * @return callable(string): void
	 */
	public function get_die_handler(): callable {
		return static function ( $message ) {
			throw new WPAjaxDieContinueException( is_scalar( $message ) ? (string) $message : '' );
		};
	}

	/**
	 * An Author cannot overwrite an Administrator's Feedzy Demo Page.
	 */
	public function test_create_draft_page_denies_author_on_others_page() {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$page_id  = $this->create_demo_page( $admin_id );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$response = $this->create_draft_page();

		$this->assertSame( 0, $response['status'] );
		$this->assertSame( 'Original content', get_post_field( 'post_content', $page_id ) );
		$this->assertSame( 'publish', get_post_status( $page_id ) );
		$this->assertSame( 'kept', get_post_meta( $page_id, '_feedzy_test_meta', true ) );
	}

	/**
	 * An Author, who cannot create pages, cannot create the Feedzy Demo Page.
	 */
	public function test_create_draft_page_denies_author_without_page_creation() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$response = $this->create_draft_page();

		$this->assertSame( 0, $response['status'] );
		$this->assertSame( 0, (int) post_exists( 'Feedzy Demo Page', '', '', 'page' ) );
	}

	/**
	 * An Administrator can still rebuild an existing Feedzy Demo Page.
	 */
	public function test_create_draft_page_allows_admin() {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$page_id  = $this->create_demo_page( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		wp_set_current_user( $admin_id );
		$response = $this->create_draft_page();

		$this->assertSame( $page_id, $response['status'] );
		$this->assertSame( '[feedzy-rss feeds="https://example.com/feed"]', get_post_field( 'post_content', $page_id ) );
		$this->assertSame( 'draft', get_post_status( $page_id ) );
	}

	/**
	 * An Author cannot overwrite an Administrator's Setup Wizard import.
	 */
	public function test_wizard_import_feed_denies_author_on_others_import() {
		$admin_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$import_id = $this->create_wizard_import( $admin_id );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$response = $this->wizard_import_feed();

		$this->assertSame( 0, $response['status'] );
		$this->assertSame( 'https://admin.example.com/feed', get_post_meta( $import_id, 'source', true ) );
		$this->assertSame( 'kept', get_post_meta( $import_id, '_feedzy_test_meta', true ) );
		$this->assertSame( '', get_post_meta( $import_id, 'import_post_type', true ) );
	}

	/**
	 * An Author can still run the wizard on their own Setup Wizard import.
	 */
	public function test_wizard_import_feed_allows_owner_author() {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$import_id = $this->create_wizard_import( $author_id );

		wp_set_current_user( $author_id );
		$response = $this->wizard_import_feed();

		$this->assertTrue( $response['status'] );
		$this->assertSame( 'https://example.com/feed', get_post_meta( $import_id, 'source', true ) );
		$this->assertSame( 'post', get_post_meta( $import_id, 'import_post_type', true ) );
	}

	/**
	 * Create a published Feedzy Demo Page with content and meta.
	 *
	 * @param int $owner_id Page author.
	 * @return int Page ID.
	 */
	private function create_demo_page( int $owner_id ): int {
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Feedzy Demo Page',
				'post_content' => 'Original content',
				'post_status'  => 'publish',
				'post_author'  => $owner_id,
			)
		);
		update_post_meta( $page_id, '_feedzy_test_meta', 'kept' );

		return $page_id;
	}

	/**
	 * Create a Setup Wizard import with a source and extra meta.
	 *
	 * @param int $owner_id Import author.
	 * @return int Import ID.
	 */
	private function create_wizard_import( int $owner_id ): int {
		$import_id = self::factory()->post->create(
			array(
				'post_type'   => 'feedzy_imports',
				'post_title'  => 'Setup Wizard',
				'post_status' => 'publish',
				'post_author' => $owner_id,
			)
		);
		update_post_meta( $import_id, 'source', 'https://admin.example.com/feed' );
		update_post_meta( $import_id, '_feedzy_test_meta', 'kept' );

		return $import_id;
	}

	/**
	 * Run the create_draft_page wizard step with a basic shortcode.
	 *
	 * @return array{status: int, message?: string}
	 */
	private function create_draft_page(): array {
		$_POST = array(
			'security'            => wp_create_nonce( FEEDZY_BASEFILE ),
			'step'                => 'create_draft_page',
			'add_basic_shortcode' => 'true',
			'basic_shortcode'     => '[feedzy-rss feeds="https://example.com/feed"]',
		);

		$admin = new Feedzy_Rss_Feeds_Admin( 'feedzy-rss-feeds', Feedzy_Rss_Feeds::get_version() );

		return $this->run_handler( array( $admin, 'feedzy_wizard_step_process' ) );
	}

	/**
	 * Run the wizard_import_feed action.
	 *
	 * @return array{status: int|bool, message?: string}
	 */
	private function wizard_import_feed(): array {
		$_POST = array(
			'security'    => wp_create_nonce( FEEDZY_BASEFILE ),
			'_action'     => 'wizard_import_feed',
			'post_type'   => 'post',
			'post_status' => 'publish',
		);

		$import = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', Feedzy_Rss_Feeds::get_version() );

		return $this->run_handler( array( $import, 'ajax' ) );
	}

	/**
	 * Call an AJAX handler and decode its JSON response.
	 *
	 * @param callable(): void $handler The handler to run.
	 * @return array<string, mixed>
	 */
	private function run_handler( callable $handler ): array {
		$_REQUEST = $_POST;

		ob_start();
		try {
			$handler();
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}
		$output   = (string) ob_get_clean();
		$response = json_decode( $output, true );
		$this->assertIsArray( $response, 'Expected a JSON response, got: ' . $output );

		return $response;
	}
}
