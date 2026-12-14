<?php
/**
 * Timeout of outbound feed requests.
 *
 * @package feedzy-rss-feeds
 */
class Test_Feed_Request_Timeout extends WP_UnitTestCase {

	/**
	 * Public address, so redirect validation needs no DNS lookup.
	 */
	const REDIRECT_URL = 'https://93.184.216.34/feedzy-timeout/next';

	/**
	 * Timeout sent per requested URL.
	 *
	 * @var array<string, float>
	 */
	private $sent_timeouts = array();

	/**
	 * Seconds each captured request takes to answer.
	 *
	 * @var float
	 */
	private $response_delay = 0.0;

	/**
	 * Seconds a page-view feed fetch may take.
	 *
	 * @var float
	 */
	private $time_budget = 15.0;

	/**
	 * Capture outbound requests.
	 */
	public function set_up(): void {
		parent::set_up();

		add_filter( 'pre_http_request', array( $this, 'capture_request' ), 10, 3 );
		add_filter( 'feedzy_feed_fetch_time_budget', array( $this, 'time_budget' ) );
		$this->reset_page_budget();
	}

	/**
	 * Start each test as a new page view, with none of the shared fetch budget used.
	 */
	private function reset_page_budget(): void {
		$used = new ReflectionProperty( Feedzy_Rss_Feeds_Admin_Abstract::class, 'budget_used' );
		$used->setAccessible( true );
		$used->setValue( null, 0.0 );
	}

	/**
	 * Time budget of the fetch under test.
	 *
	 * @return float
	 */
	public function time_budget(): float {
		return $this->time_budget;
	}

	/**
	 * Remove the request capture and any request context the test set.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'capture_request' ), 10 );
		remove_filter( 'feedzy_feed_fetch_time_budget', array( $this, 'time_budget' ) );
		remove_filter( 'wp_doing_cron', '__return_true' );
		unset( $GLOBALS['current_screen'] );
		Feedzy_Rss_Feeds::instance()->get_admin()->post_http_teardown( self::REDIRECT_URL );
		$this->reset_page_budget();

		parent::tear_down();
	}

	/**
	 * Record the timeout of a request that is sent and serve the fixture feed.
	 *
	 * @param false|array<string, mixed>|WP_Error $preempt Response to short-circuit with.
	 * @param array<string, mixed>                $args    Request arguments.
	 * @param string                              $url     Request URL.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function capture_request( $preempt, array $args, string $url ) {
		if ( false !== $preempt ) {
			return $preempt;
		}

		$this->sent_timeouts[ $url ] = (float) $args['timeout'];
		usleep( (int) ( $this->response_delay * 1000000 ) );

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
	 * Fetch three feeds no cache has seen in one render.
	 *
	 * @return list<string> The feed URLs, in fetch order.
	 */
	private function fetch_uncached_feeds(): array {
		$urls = array();
		for ( $i = 1; $i <= 3; $i++ ) {
			$urls[] = 'https://example.com/feedzy-timeout/feed-' . $i . '?test=' . wp_generate_uuid4();
		}

		Feedzy_Rss_Feeds::instance()->get_admin()->fetch_feed( $urls, '1_hours', array() );

		return $urls;
	}

	/**
	 * Test feeds of one page render share a time budget: each request gets what is left, and none starts after it runs out.
	 */
	public function test_page_view_feeds_share_one_time_budget(): void {
		$this->time_budget    = 1.5;
		$this->response_delay = 1.0;

		$urls = $this->fetch_uncached_feeds();

		$this->assertSame( array( $urls[0], $urls[1] ), array_keys( $this->sent_timeouts ) );
		$this->assertLessThanOrEqual( 1.5, $this->sent_timeouts[ $urls[0] ] );
		$this->assertLessThanOrEqual( 0.5, $this->sent_timeouts[ $urls[1] ] );
	}

	/**
	 * Test a page-view fetch whose budget is spent sends no request.
	 */
	public function test_page_view_fetch_with_spent_budget_sends_no_request(): void {
		$this->time_budget = 0.0;

		$this->fetch_uncached_feeds();

		$this->assertSame( array(), $this->sent_timeouts );
	}

	/**
	 * Test an import fetch is not limited by the page-view time budget.
	 */
	public function test_import_fetch_ignores_time_budget(): void {
		$this->time_budget = 0.0;
		add_filter( 'wp_doing_cron', '__return_true' );

		$urls = $this->fetch_uncached_feeds();

		$this->assertSame( array_fill_keys( $urls, 300.0 ), $this->sent_timeouts );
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

	/**
	 * Fire the redirect hook of a feed request, as Requests does before following a redirect.
	 *
	 * @return float The timeout the redirect hop will use.
	 */
	private function follow_redirect(): float {
		Feedzy_Rss_Feeds::instance()->get_admin()->pre_http_setup( self::REDIRECT_URL );

		$location = self::REDIRECT_URL;
		$headers  = array();
		$data     = array();
		$options  = array(
			'timeout'         => 10.0,
			'connect_timeout' => 10.0,
		);
		do_action_ref_array( 'requests-requests.before_redirect', array( &$location, &$headers, &$data, &$options, null ) );

		return $this->start_request( $location, $options )['timeout'];
	}

	/**
	 * Fire the hook Requests runs before sending a request or redirect hop, once URL validation is done.
	 *
	 * @param string                                        $url     Request URL.
	 * @param array{timeout: float, connect_timeout: float} $options Requests options.
	 *
	 * @return array{timeout: float, connect_timeout: float} The options the transport will use.
	 */
	private function start_request( string $url, array $options ): array {
		$headers = array();
		$data    = array();
		$type    = 'GET';
		do_action_ref_array( 'requests-requests.before_request', array( &$url, &$headers, &$data, &$type, &$options ) );

		return $options;
	}

	/**
	 * Test a page-view redirect hop waits at most what is left of the budget.
	 */
	public function test_page_view_redirect_waits_at_most_remaining_budget(): void {
		$this->time_budget = 2.0;

		$timeout = $this->follow_redirect();

		$this->assertGreaterThan( 0.0, $timeout );
		$this->assertLessThanOrEqual( 2.0, $timeout );
	}

	/**
	 * Test a page-view redirect hop is not followed once the budget is spent.
	 */
	public function test_page_view_redirect_with_spent_budget_is_not_followed(): void {
		$this->time_budget = 0.0;

		$this->expectException( \WpOrg\Requests\Exception::class );
		$this->expectExceptionMessage( 'An error occurred while fetching the feed.' );

		$this->follow_redirect();
	}

	/**
	 * Test an import redirect hop keeps its own timeout.
	 */
	public function test_import_redirect_ignores_time_budget(): void {
		$this->time_budget = 0.0;
		add_filter( 'wp_doing_cron', '__return_true' );

		$this->assertSame( 10.0, $this->follow_redirect() );
	}

	/**
	 * Start a page-view fetch and hand a cURL transfer to a local server that accepts but never answers.
	 *
	 * @param float $validation_time Seconds URL validation takes before the transfer is sent.
	 *
	 * @return float Seconds the transfer waited.
	 */
	private function send_to_silent_server( float $validation_time = 0.0 ): float {
		Feedzy_Rss_Feeds::instance()->get_admin()->pre_http_setup( self::REDIRECT_URL );

		return $this->transfer_to_silent_server( $validation_time );
	}

	/**
	 * Hand a cURL transfer of the active fetch to a local server that accepts but never answers.
	 *
	 * @param float $validation_time Seconds URL validation takes before the transfer is sent.
	 *
	 * @return float Seconds the transfer waited.
	 */
	private function transfer_to_silent_server( float $validation_time ): float {
		$server = stream_socket_server( 'tcp://127.0.0.1:0' );
		$url    = 'http://' . stream_socket_get_name( $server, false ) . '/feed';
		$handle = curl_init( $url );
		curl_setopt( $handle, CURLOPT_RETURNTRANSFER, true );
		curl_setopt( $handle, CURLOPT_TIMEOUT, 10 );

		usleep( (int) ( $validation_time * 1000000 ) );

		$start = microtime( true );
		try {
			do_action_ref_array( 'http_api_curl', array( &$handle, array(), $url ) );
			curl_exec( $handle );
		} finally {
			curl_close( $handle );
			fclose( $server );
		}

		return microtime( true ) - $start;
	}

	/**
	 * Test a page-view transfer waits at most what is left of the budget, not the timeout Requests set.
	 */
	public function test_page_view_transfer_waits_at_most_remaining_budget(): void {
		$this->time_budget = 0.5;

		$this->assertLessThan( 2.0, $this->send_to_silent_server() );
	}

	/**
	 * Test a page-view transfer is not sent when URL validation used up the budget.
	 */
	public function test_page_view_transfer_is_not_sent_after_validation_spends_budget(): void {
		$this->time_budget = 0.2;

		$this->expectException( \WpOrg\Requests\Exception::class );
		$this->expectExceptionMessage( 'An error occurred while fetching the feed.' );

		$this->send_to_silent_server( 0.3 );
	}

	/**
	 * Test a redirect hop is not sent when validating its location used up the budget.
	 */
	public function test_page_view_redirect_is_not_sent_after_validation_spends_budget(): void {
		$this->time_budget = 0.5;
		$this->follow_redirect();

		$this->expectException( \WpOrg\Requests\Exception::class );
		$this->expectExceptionMessage( 'An error occurred while fetching the feed.' );

		$this->transfer_to_silent_server( 0.6 );
	}

	/**
	 * Test an import transfer keeps the timeout Requests set.
	 */
	public function test_import_transfer_ignores_time_budget(): void {
		$this->time_budget = 0.0;
		add_filter( 'wp_doing_cron', '__return_true' );

		$this->assertGreaterThan( 9.0, $this->send_to_silent_server() );
	}

	/**
	 * Test a page-view request waits at most what is left of the budget to connect and to read, whatever the transport.
	 */
	public function test_page_view_request_connects_and_reads_within_remaining_budget(): void {
		$this->time_budget = 2.0;
		Feedzy_Rss_Feeds::instance()->get_admin()->pre_http_setup( self::REDIRECT_URL );

		$options = $this->start_request(
			self::REDIRECT_URL,
			array(
				'timeout'         => 10.0,
				'connect_timeout' => 10.0,
			)
		);

		$this->assertGreaterThan( 0.0, $options['connect_timeout'] );
		$this->assertLessThanOrEqual( 2.0, $options['connect_timeout'] );
		$this->assertLessThanOrEqual( 2.0, $options['timeout'] );
	}

	/**
	 * Test a page-view response that keeps trickling in is cut off once the budget is spent.
	 */
	public function test_page_view_trickling_response_stops_once_budget_spent(): void {
		$this->time_budget = 0.2;
		Feedzy_Rss_Feeds::instance()->get_admin()->pre_http_setup( self::REDIRECT_URL );
		do_action( 'requests-request.progress', '<rss>', 0, false );

		usleep( 300000 );

		$this->expectException( \WpOrg\Requests\Exception::class );
		$this->expectExceptionMessage( 'An error occurred while fetching the feed.' );

		do_action( 'requests-request.progress', '<item>', 5, false );
	}

	/**
	 * Test the feed fetches of one page view share a budget: a later fetch gets only what earlier ones left.
	 */
	public function test_page_view_fetches_share_one_time_budget(): void {
		$this->time_budget    = 1.5;
		$this->response_delay = 1.0;
		$this->fetch_uncached_feed();

		$this->response_delay = 0.0;
		$url                  = $this->fetch_uncached_feed();

		$this->assertLessThanOrEqual( 0.5, $this->sent_timeouts[ $url ] );
	}

	/**
	 * Test time spent validating feed URLs on a page view shortens the budget left for its fetches.
	 */
	public function test_page_view_validation_time_shortens_next_fetch(): void {
		$this->time_budget = 1.0;
		$slow_validation   = function ( $ports ) {
			usleep( 600000 );
			return $ports;
		};
		add_filter( 'http_allowed_safe_ports', $slow_validation );
		Feedzy_Rss_Feeds::instance()->get_admin()->normalize_urls( 'https://93.184.216.34:8080/feed' );
		remove_filter( 'http_allowed_safe_ports', $slow_validation );

		$url = $this->fetch_uncached_feed();

		$this->assertLessThanOrEqual( 0.4, $this->sent_timeouts[ $url ] );
	}

	/**
	 * Test a feed on an unsafe port never reaches the transport, even when the budget filter treats one URL and a feed list differently.
	 */
	public function test_unsafe_port_feed_never_reaches_transport(): void {
		$budget_per_argument = function ( $budget, $url ) {
			return is_array( $url ) ? 15 : 0;
		};
		add_filter( 'feedzy_feed_fetch_time_budget', $budget_per_argument, 11, 2 );

		do_shortcode( '[feedzy-rss feeds="http://feedzy-host.invalid:21/feed, https://93.184.216.34/feed?test=' . wp_generate_uuid4() . '"]' );
		remove_filter( 'feedzy_feed_fetch_time_budget', $budget_per_argument, 11 );

		$this->assertNotEmpty( $this->sent_timeouts );
		$this->assertSame( array(), preg_grep( '#:21/#', array_keys( $this->sent_timeouts ) ) );
	}
}
