<?php
/**
 * Timeout of outbound feed requests.
 *
 * @package feedzy-rss-feeds
 */
class Test_Feed_Request_Timeout extends WP_UnitTestCase {

	/**
	 * Timeout sent per requested URL.
	 *
	 * @var array<string, float>
	 */
	private $sent_timeouts = array();

	/**
	 * Capture outbound requests.
	 */
	public function set_up(): void {
		parent::set_up();

		add_filter( 'pre_http_request', array( $this, 'capture_request' ), 1, 3 );
	}

	/**
	 * Remove the request capture and any request context the test set.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'capture_request' ), 1 );
		remove_filter( 'wp_doing_cron', '__return_true' );
		unset( $GLOBALS['current_screen'] );

		parent::tear_down();
	}

	/**
	 * Record the timeout of a request and serve the fixture feed.
	 *
	 * @param false|array<string, mixed>|WP_Error $preempt Response to short-circuit with.
	 * @param array<string, mixed>                $args    Request arguments.
	 * @param string                              $url     Request URL.
	 *
	 * @return array{headers: array{content-type: string}, body: string, response: array{code: int, message: string}, cookies: array{}, filename: null}
	 */
	public function capture_request( $preempt, array $args, string $url ): array {
		$this->sent_timeouts[ $url ] = (float) $args['timeout'];

		return array(
			'headers'  => array( 'content-type' => 'application/rss+xml; charset=UTF-8' ),
			'body'     => (string) file_get_contents( __DIR__ . '/fixtures/sample-feed.xml' ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Fetch a feed from a URL no cache has seen.
	 *
	 * @return string The feed URL.
	 */
	private function fetch_uncached_feed(): string {
		$url = 'https://example.com/feedzy-timeout/feed?test=' . wp_generate_uuid4();

		Feedzy_Rss_Feeds::instance()->get_admin()->fetch_feed( $url, '1_hours', array() );

		return $url;
	}

	/**
	 * Test a feed fetched while rendering a page keeps the feed reader's own timeout.
	 */
	public function test_page_view_feed_request_keeps_its_own_timeout(): void {
		$url = $this->fetch_uncached_feed();

		$this->assertSame( array( $url => 10.0 ), $this->sent_timeouts );
	}

	/**
	 * Test a feed fetched by a scheduled import may wait for a slow source.
	 */
	public function test_cron_feed_request_waits_for_slow_source(): void {
		add_filter( 'wp_doing_cron', '__return_true' );

		$url = $this->fetch_uncached_feed();

		$this->assertSame( array( $url => 300.0 ), $this->sent_timeouts );
	}

	/**
	 * Test a feed fetched from an admin request, such as Run Now, may wait for a slow source.
	 */
	public function test_admin_feed_request_waits_for_slow_source(): void {
		set_current_screen( 'edit-feedzy_imports' );

		$url = $this->fetch_uncached_feed();

		$this->assertSame( array( $url => 300.0 ), $this->sent_timeouts );
	}

	/**
	 * Test a request made after a feed fetch keeps the timeout it asked for.
	 */
	public function test_request_after_feed_fetch_keeps_its_timeout(): void {
		add_filter( 'wp_doing_cron', '__return_true' );
		$this->fetch_uncached_feed();

		$other_url = 'https://example.com/feedzy-timeout/other';
		wp_remote_get( $other_url, array( 'timeout' => 7 ) );

		$this->assertSame( 7.0, $this->sent_timeouts[ $other_url ] );
	}
}
