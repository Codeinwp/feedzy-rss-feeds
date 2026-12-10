<?php
/**
 * Requests made after a feed fetch, and import image downloads, stay limited to publicly routable addresses.
 *
 * @package feedzy-rss-feeds
 */
class Test_Request_Url_Guards extends WP_UnitTestCase {

	/**
	 * Arguments of each request that reached the transport, keyed by URL.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $sent = array();

	/**
	 * Whether Feedzy's URL validation was hooked when each request reached the transport, keyed by URL.
	 *
	 * @var array<string, bool>
	 */
	private $guarded = array();

	/**
	 * Sockets Fsockopen was about to open.
	 *
	 * @var list<string>
	 */
	private $sockets = array();

	/**
	 * Capture requests behind Feedzy's URL validation, which runs at priority 10.
	 */
	public function set_up(): void {
		parent::set_up();

		add_filter( 'pre_http_request', array( $this, 'capture_request' ), 11, 3 );
	}

	/**
	 * Remove the request capture.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'capture_request' ), 11 );
		remove_action( 'requests-requests.before_request', array( $this, 'force_fsockopen' ), 1 );
		remove_action( 'requests-fsockopen.remote_socket', array( $this, 'capture_socket' ), 11 );
		Feedzy_Rss_Feeds::instance()->get_admin()->remove_url_guards();

		parent::tear_down();
	}

	/**
	 * Record a request that no earlier filter answered and serve the fixture feed.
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

		$this->sent[ $url ]    = $args;
		$this->guarded[ $url ] = false !== has_filter( 'pre_http_request', array( Feedzy_Rss_Feeds::instance()->get_admin(), 'validate_unsafe_request' ) );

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
	 * Send every Requests call over the Fsockopen transport.
	 *
	 * @param string               $url     Request URL.
	 * @param array<string, string> $headers Request headers.
	 * @param array<string, mixed>|string $data Request body.
	 * @param string               $type    HTTP method.
	 * @param array<string, mixed> $options Requests options.
	 */
	public function force_fsockopen( $url, $headers, $data, $type, &$options ): void {
		$options['transport'] = \WpOrg\Requests\Transport\Fsockopen::class;
	}

	/**
	 * Record the socket Fsockopen is about to open, then point it at a closed local port so no network is used.
	 *
	 * @param string $remote_socket Socket address.
	 */
	public function capture_socket( &$remote_socket ): void {
		$this->sockets[] = $remote_socket;
		$remote_socket   = 'tcp://127.0.0.1:1';
	}

	/**
	 * Call a private method of a fresh import instance.
	 *
	 * @param string       $method    Method name.
	 * @param array<mixed> $arguments Arguments, by reference where the method expects it.
	 *
	 * @return mixed
	 */
	private function invoke_import( string $method, array $arguments ) {
		$import     = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', '1.2.0' );
		$reflection = new ReflectionMethod( $import, $method );
		$reflection->setAccessible( true );

		return $reflection->invokeArgs( $import, $arguments );
	}

	/**
	 * Test a safe request made after a feed fetch keeps WordPress' URL validation and TLS checks.
	 */
	public function test_1059_feed_fetch_does_not_relax_later_requests(): void {
		$feed_url = 'https://93.184.216.34/feedzy-1059/feed?test=' . wp_generate_uuid4();
		Feedzy_Rss_Feeds::instance()->get_admin()->fetch_feed( $feed_url, '1_hours', array() );

		$other_url = 'https://93.184.216.34/feedzy-1059/other';
		wp_safe_remote_get( $other_url );

		$this->assertFalse( $this->sent[ $feed_url ]['reject_unsafe_urls'], 'The feed fetch itself is validated by Feedzy.' );
		$this->assertTrue( $this->sent[ $other_url ]['reject_unsafe_urls'] );
		$this->assertTrue( $this->sent[ $other_url ]['sslverify'] );
	}

	/**
	 * Test an import image on an internal address is never downloaded, even after a feed fetch.
	 */
	public function test_1059_import_image_download_rejects_internal_address(): void {
		Feedzy_Rss_Feeds::instance()->get_admin()->fetch_feed( 'https://93.184.216.34/feedzy-1059/feed?test=' . wp_generate_uuid4(), '1_hours', array() );

		$import_info = array();
		$saved       = $this->invoke_import( 'try_save_featured_image', array( 'http://127.0.0.1/license.txt', 0, 'Post Title', &$import_info, array() ) );

		$this->assertFalse( $saved );
		$this->assertArrayNotHasKey( 'http://127.0.0.1/license.txt', $this->sent );
	}

	/**
	 * Test an import image on a public address is still downloaded, and the guards are lifted afterwards.
	 */
	public function test_1059_import_image_download_allows_public_address(): void {
		$image_url   = 'https://93.184.216.34/feedzy-1059/image.jpg';
		$import_info = array();
		$this->invoke_import( 'try_save_featured_image', array( $image_url, 0, 'Post Title', &$import_info, array() ) );

		$this->assertTrue( $this->guarded[ $image_url ], 'The download must run behind the URL guards.' );
		$this->assertFalse( has_filter( 'pre_http_request', array( Feedzy_Rss_Feeds::instance()->get_admin(), 'validate_unsafe_request' ) ), 'The guards must be lifted after the download.' );
	}

	/**
	 * Test an HTTPS feed, fetched without certificate verification, still opens its socket over Fsockopen.
	 */
	public function test_1059_fsockopen_https_feed_fetch_opens_socket(): void {
		remove_filter( 'pre_http_request', array( $this, 'capture_request' ), 11 );
		add_action( 'requests-requests.before_request', array( $this, 'force_fsockopen' ), 1, 5 );
		add_action( 'requests-fsockopen.remote_socket', array( $this, 'capture_socket' ), 11 );

		Feedzy_Rss_Feeds::instance()->get_admin()->fetch_feed( 'https://93.184.216.34/feedzy-1059/feed?test=' . wp_generate_uuid4(), '1_hours', array() );

		$this->assertContains( 'ssl://93.184.216.34:443', $this->sockets );
	}

	/**
	 * Test a guarded Fsockopen request sent through a proxy keeps the proxy socket.
	 */
	public function test_1059_fsockopen_proxied_request_keeps_proxy_socket(): void {
		Feedzy_Rss_Feeds::instance()->get_admin()->add_url_guards();

		$this->send_fsockopen_hooks( 'http://images.feedzy.test/image.jpg', 'tcp://proxy.feedzy.test:3128', array( 'proxy' => new \WpOrg\Requests\Proxy\Http( 'proxy.feedzy.test:3128' ) ) );

		$this->assertSame( array( 'tcp://proxy.feedzy.test:3128' ), $this->sockets );
	}

	/**
	 * Test a guarded Fsockopen HTTP request connects to the validated address, not to a fresh DNS answer.
	 */
	public function test_1059_fsockopen_http_request_connects_to_validated_address(): void {
		$admin  = Feedzy_Rss_Feeds::instance()->get_admin();
		$pinned = new ReflectionProperty( $admin, 'pinned_resolve' );
		$pinned->setAccessible( true );

		$admin->add_url_guards();
		$pinned->setValue( $admin, array( 'images.feedzy.test:80' => 'images.feedzy.test:80:93.184.216.34' ) );

		$this->send_fsockopen_hooks( 'http://IMAGES.feedzy.test/image.jpg', 'tcp://images.feedzy.test:80' );

		$this->assertSame( array( 'tcp://93.184.216.34:80' ), $this->sockets );
	}

	/**
	 * Test a guarded Fsockopen HTTP request to a host with no validated address is refused.
	 */
	public function test_1059_fsockopen_http_request_to_unpinned_host_is_refused(): void {
		Feedzy_Rss_Feeds::instance()->get_admin()->add_url_guards();

		$this->expectException( \WpOrg\Requests\Exception::class );
		$this->send_fsockopen_hooks( 'http://images.feedzy.test/image.jpg', 'tcp://images.feedzy.test:80' );
	}

	/**
	 * Fire the hooks Requests runs before a Fsockopen request opens its socket.
	 *
	 * @param string               $url     Request URL.
	 * @param string               $socket  Socket Fsockopen built for the request.
	 * @param array<string, mixed> $options Requests options.
	 */
	private function send_fsockopen_hooks( string $url, string $socket, array $options = array() ): void {
		$headers = array();
		$data    = array();
		$type    = 'GET';
		do_action_ref_array( 'requests-requests.before_request', array( &$url, &$headers, &$data, &$type, &$options ) );
		do_action_ref_array( 'requests-fsockopen.before_request', array() );

		add_action( 'requests-fsockopen.remote_socket', array( $this, 'capture_socket' ), 11 );
		do_action_ref_array( 'requests-fsockopen.remote_socket', array( &$socket ) );
	}

	/**
	 * Test the image type lookup never requests an internal address.
	 */
	public function test_1059_image_type_lookup_rejects_internal_address(): void {
		$type = $this->invoke_import( 'get_file_type_by_url', array( 'http://169.254.169.254/latest/meta-data/' ) );

		$this->assertSame( '', $type );
		$this->assertSame( array(), $this->sent );
	}
}
