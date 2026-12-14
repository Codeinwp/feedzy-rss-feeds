<?php
/**
 * User agent of outbound feed requests.
 *
 * @package feedzy-rss-feeds
 */
class Test_Feed_User_Agent extends WP_UnitTestCase {

	/**
	 * Visitor user agent of a crawler.
	 */
	const CRAWLER_AGENT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

	/**
	 * Feedzy instance under test.
	 *
	 * @var Feedzy_Rss_Feeds_Admin_Abstract
	 */
	private $feedzy;

	/**
	 * User agent sent per requested URL.
	 *
	 * @var array<string, string>
	 */
	private $sent_agents = array();

	/**
	 * Visitor user agent before the test, null when unset.
	 *
	 * @var string|null
	 */
	private $original_agent;

	/**
	 * Set up a crawler visit and capture outbound feed requests.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->feedzy = new class() extends Feedzy_Rss_Feeds_Admin_Abstract {
			/**
			 * Plugin name.
			 *
			 * @var string
			 */
			protected $plugin_name = 'feedzy-rss-feeds';
		};

		$this->original_agent       = $_SERVER['HTTP_USER_AGENT'] ?? null;
		$_SERVER['HTTP_USER_AGENT'] = self::CRAWLER_AGENT;

		add_filter( 'pre_http_request', array( $this, 'capture_feed_request' ), 1, 3 );
	}

	/**
	 * Restore the visitor user agent and remove the request capture.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'capture_feed_request' ), 1 );

		if ( null === $this->original_agent ) {
			unset( $_SERVER['HTTP_USER_AGENT'] );
		} else {
			$_SERVER['HTTP_USER_AGENT'] = $this->original_agent;
		}

		parent::tear_down();
	}

	/**
	 * Record the user agent of a feed request and serve the fixture feed.
	 *
	 * @param false|array<string, mixed>|WP_Error $preempt Response to short-circuit with.
	 * @param array<string, mixed>                $args    Request arguments.
	 * @param string                              $url     Request URL.
	 *
	 * @return array{headers: array{content-type: string}, body: string, response: array{code: int, message: string}, cookies: array{}, filename: null}
	 */
	public function capture_feed_request( $preempt, array $args, string $url ): array {
		$this->sent_agents[ $url ] = (string) $args['user-agent'];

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
	 * WordPress's own user agent for outbound requests.
	 *
	 * @return string
	 */
	private function wordpress_agent(): string {
		return 'WordPress/' . get_bloginfo( 'version' ) . '; ' . get_bloginfo( 'url' );
	}

	/**
	 * Test a single feed is fetched as WordPress, not as the visiting crawler.
	 */
	public function test_single_feed_request_does_not_send_visitor_agent(): void {
		$url = 'https://example.com/feedzy-agent/single?test=' . wp_generate_uuid4();

		$this->feedzy->fetch_feed( $url, '1_hours', array() );

		$this->assertSame( array( $url => $this->wordpress_agent() ), $this->sent_agents );
	}

	/**
	 * Test each source of a multiple feed is fetched with its own default agent, not as the visiting crawler.
	 */
	public function test_multiple_feed_requests_use_source_default_agent(): void {
		$token  = wp_generate_uuid4();
		$url    = 'https://example.com/feedzy-agent/multiple?test=' . $token;
		$medium = 'https://medium.com/feed/@feedzy-agent?test=' . $token;

		$this->feedzy->fetch_feed( array( $url, $medium ), '1_hours', array() );

		$this->assertSame(
			array(
				$url    => $this->wordpress_agent(),
				$medium => FEEDZY_USER_AGENT,
			),
			$this->sent_agents
		);
	}
}
