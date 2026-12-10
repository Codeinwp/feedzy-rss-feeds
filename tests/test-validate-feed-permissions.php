<?php
/**
 * Tests for the feedzy_validate_feed AJAX authorization.
 *
 * @package feedzy-rss-feeds
 */
class Test_Validate_Feed_Permissions extends WP_UnitTestCase {

	/**
	 * Output sent before the first wp_die() call.
	 *
	 * @var string|null
	 */
	private $first_response = null;

	/**
	 * Halt AJAX responses with an exception instead of exiting.
	 */
	public function set_up(): void {
		parent::set_up();

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', array( $this, 'get_die_handler' ), 1 );
	}

	/**
	 * Restore request data and filters after each test.
	 */
	public function tear_down(): void {
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', array( $this, 'get_die_handler' ), 1 );
		$_POST = array();

		parent::tear_down();
	}

	/**
	 * Return the test die handler.
	 *
	 * @return callable(string): void
	 */
	public function get_die_handler(): callable {
		return array( $this, 'halt_response' );
	}

	/**
	 * Keep the first response and stop execution like wp_die() would.
	 *
	 * @param string $message Die message.
	 *
	 * @throws WPDieException Always.
	 */
	public function halt_response( $message ): void {
		if ( null === $this->first_response ) {
			$this->first_response = (string) ob_get_contents();
		}
		throw new WPDieException( (string) $message );
	}

	/**
	 * Issue #1057: a valid nonce without edit_posts must not trigger a fetch.
	 */
	public function test_1057_user_without_edit_posts_cannot_validate_feed(): void {
		$admin    = $this->get_admin();
		$response = $this->validate_as( self::factory()->user->create( array( 'role' => 'subscriber' ) ), $admin );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'You do not have permission to do this.', $response['data']['message'] );
		$this->assertSame( 0, $admin->fetches );
	}

	/**
	 * Issue #1057: Widgets editor users (edit_theme_options only) can still validate feeds.
	 */
	public function test_1057_widgets_editor_user_can_validate_feed(): void {
		add_role( 'feedzy_widgets_only', 'Widgets only', array( 'read' => true, 'edit_theme_options' => true ) );

		$admin    = $this->get_admin();
		$user_id  = self::factory()->user->create( array( 'role' => 'feedzy_widgets_only' ) );
		$response = $this->validate_as( $user_id, $admin );

		remove_role( 'feedzy_widgets_only' );

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'success', $response['data']['results'][0]['status'] );
		$this->assertSame( 1, $admin->fetches );
	}

	/**
	 * Admin instance whose fetch_feed() returns a one-item stub feed and counts calls.
	 *
	 * @return Feedzy_Rss_Feeds_Admin&object{fetches: int}
	 */
	private function get_admin() {
		return new class() extends Feedzy_Rss_Feeds_Admin {
			/**
			 * Number of fetch_feed() calls.
			 *
			 * @var int
			 */
			public $fetches = 0;

			public function __construct() {
				parent::__construct( 'feedzy-rss-feeds', Feedzy_Rss_Feeds::get_version() );
			}

			public function fetch_feed( $feed_url, $cache = '12_hours', $sc = '' ) {
				++$this->fetches;
				return new class() {
					public function get_item_quantity(): int {
						return 1;
					}

					public function get_title(): string {
						return 'Example';
					}

					public function error() {
						return null;
					}
				};
			}
		};
	}

	/**
	 * Run validate_feed() as the given user and decode the first JSON response.
	 *
	 * @param int                    $user_id User to run the request as.
	 * @param Feedzy_Rss_Feeds_Admin $admin   Admin instance to call.
	 *
	 * @return array{success: bool, data: array<string, mixed>}
	 */
	private function validate_as( int $user_id, Feedzy_Rss_Feeds_Admin $admin ): array {
		wp_set_current_user( $user_id );
		$_POST['nonce']    = wp_create_nonce( FEEDZY_BASEFILE );
		$_POST['feed_url'] = 'https://example.com/feed';

		ob_start();
		try {
			$admin->validate_feed();
		} catch ( WPDieException $e ) {
			unset( $e );
		}
		ob_end_clean();

		$response = json_decode( (string) $this->first_response, true );
		$this->assertIsArray( $response, 'Expected a JSON response, got: ' . $this->first_response );

		return $response;
	}
}
