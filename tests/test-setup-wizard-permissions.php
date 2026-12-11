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
		delete_option( 'feedzy_wizard_job_id' );
		delete_option( 'feedzy_wizard_page_id' );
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
	 * An Author cannot replace the site-wide wizard feed through step 2.
	 */
	public function test_step_2_denies_author_and_keeps_wizard_feed() {
		add_filter( 'pre_http_request', array( $this, 'mock_feed_response' ), 10, 3 );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$_POST    = array(
			'security'       => wp_create_nonce( FEEDZY_BASEFILE ),
			'step'           => 'step_2',
			'feed'           => 'https://author.example.com/feed',
			'integrate_with' => '',
		);
		$admin    = new Feedzy_Rss_Feeds_Admin( 'feedzy-rss-feeds', Feedzy_Rss_Feeds::get_version() );
		$response = $this->run_handler( array( $admin, 'feedzy_wizard_step_process' ) );

		remove_filter( 'pre_http_request', array( $this, 'mock_feed_response' ) );

		$this->assertSame( array( 'status' => 0 ), $response );
		$this->assertSame( array( 'feed' => 'https://example.com/feed' ), get_option( 'feedzy_wizard_data' ) );
	}

	/**
	 * A user who can open the wizard but cannot create pages cannot create the Feedzy Demo Page.
	 */
	public function test_create_draft_page_denies_user_without_page_creation() {
		add_role( 'feedzy_options_only', 'Options only', array( 'read' => true, 'manage_options' => true ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'feedzy_options_only' ) ) );
		$response = $this->create_draft_page();
		remove_role( 'feedzy_options_only' );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 0, (int) post_exists( 'Feedzy Demo Page', '', '', 'page' ) );
	}

	/**
	 * An Administrator can still rebuild the Feedzy Demo Page the wizard created.
	 */
	public function test_create_draft_page_allows_admin() {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$page_id  = $this->create_demo_page( self::factory()->user->create( array( 'role' => 'editor' ) ), 'draft' );
		update_option( 'feedzy_wizard_page_id', $page_id );

		wp_set_current_user( $admin_id );
		$response = $this->create_draft_page();

		$this->assertSame( $page_id, $response['status'] );
		$this->assertSame( '[feedzy-rss feeds="https://example.com/feed"]', get_post_field( 'post_content', $page_id ) );
		$this->assertSame( 'draft', get_post_status( $page_id ) );
	}

	/**
	 * An Author cannot run the wizard import step, even on a Setup Wizard import they own.
	 */
	public function test_wizard_import_feed_denies_author() {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$import_id = $this->create_wizard_import( $author_id );

		wp_set_current_user( $author_id );
		$response = $this->wizard_import_feed();

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'https://admin.example.com/feed', get_post_meta( $import_id, 'source', true ) );
		$this->assertSame( array( 'feed' => 'https://example.com/feed' ), get_option( 'feedzy_wizard_data' ) );
	}

	/**
	 * An Administrator can run the wizard import step on the import the wizard created.
	 */
	public function test_wizard_import_feed_allows_admin() {
		$admin_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$import_id = $this->create_wizard_import( $admin_id, 'draft' );
		update_option( 'feedzy_wizard_job_id', $import_id );

		wp_set_current_user( $admin_id );
		$response = $this->wizard_import_feed();

		$this->assertTrue( $response['status'] );
		$this->assertSame( 'https://example.com/feed', get_post_meta( $import_id, 'source', true ) );
		$this->assertSame( 'post', get_post_meta( $import_id, 'import_post_type', true ) );
	}

	/**
	 * The wizard leaves a page that only shares the Feedzy Demo Page title and builds its own.
	 */
	public function test_1055_create_draft_page_ignores_page_matched_by_title() {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$page_id  = $this->create_demo_page( $admin_id );

		wp_set_current_user( $admin_id );
		$response = $this->create_draft_page();

		$this->assertSame( 'publish', get_post_status( $page_id ) );
		$this->assertSame( 'Original content', get_post_field( 'post_content', $page_id ) );
		$this->assertNotSame( $page_id, $response['status'] );
		$this->assertSame( $response['status'], (int) get_option( 'feedzy_wizard_page_id' ) );
	}

	/**
	 * The wizard leaves an import that only shares the Setup Wizard title, then reuses the one it created.
	 */
	public function test_1055_wizard_import_feed_ignores_import_matched_by_title() {
		$admin_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$import_id = $this->create_wizard_import( $admin_id );

		wp_set_current_user( $admin_id );
		$this->wizard_import_feed();
		$job_id = (int) get_option( 'feedzy_wizard_job_id' );
		$this->wizard_import_feed();

		$this->assertSame( 'https://admin.example.com/feed', get_post_meta( $import_id, 'source', true ) );
		$this->assertNotSame( 0, $job_id );
		$this->assertNotSame( $import_id, $job_id );
		$this->assertSame( $job_id, (int) get_option( 'feedzy_wizard_job_id' ) );
		$this->assertSame( 'https://example.com/feed', get_post_meta( $job_id, 'source', true ) );
	}

	/**
	 * A re-run leaves the demo page the user renamed and published, and builds a new one.
	 */
	public function test_1055_create_draft_page_leaves_renamed_published_page() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$page_id = $this->create_draft_page()['status'];
		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_title'   => 'About Us',
				'post_content' => 'About content',
				'post_status'  => 'publish',
			)
		);
		update_post_meta( $page_id, 'about_meta', 'kept' );

		$response = $this->create_draft_page();

		$this->assertSame( 'About Us', get_post_field( 'post_title', $page_id ) );
		$this->assertSame( 'About content', get_post_field( 'post_content', $page_id ) );
		$this->assertSame( 'publish', get_post_status( $page_id ) );
		$this->assertSame( 'kept', get_post_meta( $page_id, 'about_meta', true ) );
		$this->assertNotSame( $page_id, $response['status'] );
		$this->assertSame( $response['status'], (int) get_option( 'feedzy_wizard_page_id' ) );
	}

	/**
	 * A re-run leaves the wizard import the user renamed and configured, and creates a new one.
	 */
	public function test_1055_wizard_import_feed_leaves_renamed_import() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->wizard_import_feed();
		$job_id = (int) get_option( 'feedzy_wizard_job_id' );
		wp_update_post(
			array(
				'ID'         => $job_id,
				'post_title' => 'News import',
			)
		);
		update_post_meta( $job_id, 'source', 'https://admin.example.com/news' );

		$this->wizard_import_feed();

		$this->assertSame( 'https://admin.example.com/news', get_post_meta( $job_id, 'source', true ) );
		$this->assertNotSame( $job_id, (int) get_option( 'feedzy_wizard_job_id' ) );
	}

	/**
	 * Serve a one-item RSS feed instead of making a network request.
	 *
	 * @param false|array<string, mixed>|WP_Error $response    Preempted response.
	 * @param array<string, mixed>                $parsed_args Request arguments.
	 * @param string                              $url         Request URL.
	 * @return array{headers: array<string, string>, body: string, response: array{code: int, message: string}, cookies: array<int, mixed>}
	 */
	public function mock_feed_response( $response, $parsed_args, $url ): array {
		return array(
			'headers'  => array( 'content-type' => 'application/rss+xml' ),
			'body'     => '<?xml version="1.0"?><rss version="2.0"><channel><title>Author feed</title><link>https://author.example.com/</link><description>d</description><item><title>Item</title><link>https://author.example.com/1</link></item></channel></rss>',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Create a Feedzy Demo Page.
	 *
	 * @param int    $owner_id Page author.
	 * @param string $status   Page status.
	 * @return int Page ID.
	 */
	private function create_demo_page( int $owner_id, string $status = 'publish' ): int {
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_title'   => 'Feedzy Demo Page',
				'post_content' => 'Original content',
				'post_status'  => $status,
				'post_author'  => $owner_id,
			)
		);

		return $page_id;
	}

	/**
	 * Create a Setup Wizard import with a source.
	 *
	 * @param int    $owner_id Import author.
	 * @param string $status   Import status.
	 * @return int Import ID.
	 */
	private function create_wizard_import( int $owner_id, string $status = 'publish' ): int {
		$import_id = self::factory()->post->create(
			array(
				'post_type'   => 'feedzy_imports',
				'post_title'  => 'Setup Wizard',
				'post_status' => $status,
				'post_author' => $owner_id,
			)
		);
		update_post_meta( $import_id, 'source', 'https://admin.example.com/feed' );

		return $import_id;
	}

	/**
	 * Run the create_draft_page wizard step with a basic shortcode.
	 *
	 * @return array<string, mixed>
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
	 * @return array<string, mixed>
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
