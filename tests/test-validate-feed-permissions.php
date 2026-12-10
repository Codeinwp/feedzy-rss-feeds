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
		$admin = new class() extends Feedzy_Rss_Feeds_Admin {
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
				return new WP_Error( 'unexpected', 'fetch_feed() should not run' );
			}
		};

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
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
		$this->assertFalse( $response['success'] );
		$this->assertSame( 'You do not have permission to do this.', $response['data']['message'] );
		$this->assertSame( 0, $admin->fetches );
	}
}
