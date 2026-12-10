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

		$this->sent[ $url ] = $args;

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

		$this->assertArrayHasKey( $image_url, $this->sent );
		$this->assertFalse( has_filter( 'pre_http_request', array( Feedzy_Rss_Feeds::instance()->get_admin(), 'validate_unsafe_request' ) ) );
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
