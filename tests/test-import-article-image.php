<?php
/**
 * Featured images taken from the source article when the feed item has none.
 *
 * @package feedzy-rss-feeds
 */

class Test_Import_Article_Image extends WP_UnitTestCase {

	private const FEED_IMAGE    = 'https://example.org/images/feed.png';
	private const SERVICE_IMAGE = 'https://example.org/images/service.png';
	private const CONTENT_IMAGE = 'https://example.org/images/content.png';
	private const SERVICE_URL   = 'https://image-service.invalid/item/image/';

	/**
	 * Feed URL, new for each test because fetched feeds stay cached after it.
	 *
	 * @var string
	 */
	private $feed_url = '';

	/**
	 * Answer of the image service.
	 *
	 * @var string|WP_Error
	 */
	private $service_answer = '';

	/**
	 * Extracted article content of the item; null when Pro does not provide it.
	 *
	 * @var string|null
	 */
	private $full_content = null;

	/**
	 * Description of the feed item.
	 *
	 * @var string
	 */
	private $description = 'Summary only.';

	/**
	 * Requested URLs, in order.
	 *
	 * @var list<string>
	 */
	private $requests = array();

	public function set_up(): void {
		parent::set_up();
		$this->feed_url = 'https://example.org/feedzy-fixture/' . wp_generate_uuid4() . '.xml';
		Feedzy_Rss_Feeds::instance()->get_admin()->register_admin_capabilities();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'pre_http_request', array( $this, 'mock_request' ), 10, 3 );
		add_filter( 'feedzy_item_filter', array( $this, 'add_full_content' ) );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'mock_request' ), 10 );
		remove_filter( 'feedzy_item_filter', array( $this, 'add_full_content' ) );
		remove_filter( 'wp_doing_cron', '__return_true' );
		foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Serve the feed, the image service and the images.
	 *
	 * @param false|array<string, mixed>|WP_Error  $preempt Response to short-circuit with.
	 * @param array{filename?: string|null, ...}   $args    Request arguments.
	 * @param string                               $url     Request URL.
	 *
	 * @return array{headers: array{content-type: string}, body: string, response: array{code: 200, message: 'OK'}, cookies: array{}, filename: string|null}|WP_Error
	 */
	public function mock_request( $preempt, array $args, string $url ) {
		$this->requests[] = $url;

		if ( $this->feed_url === $url ) {
			$type = 'application/rss+xml; charset=UTF-8';
			$body = '<?xml version="1.0"?><rss version="2.0"><channel><title>Feed</title><link>https://example.org</link><description>Feed</description><item><title>Article image item</title><link>https://example.org/article</link><description><![CDATA[' . $this->description . ']]></description><pubDate>Mon, 01 Jan 2024 10:00:00 +0000</pubDate></item></channel></rss>';
		} elseif ( self::SERVICE_URL === $url ) {
			if ( is_wp_error( $this->service_answer ) ) {
				return $this->service_answer;
			}
			$type = 'application/json';
			$body = $this->service_answer;
		} elseif ( in_array( $url, array( self::FEED_IMAGE, self::SERVICE_IMAGE, self::CONTENT_IMAGE ), true ) ) {
			$type = 'image/png';
			$body = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
		} else {
			return new WP_Error( 'unexpected_request', $url );
		}

		if ( ! empty( $args['filename'] ) ) {
			file_put_contents( $args['filename'], $body );
		}

		return array(
			'headers'  => array( 'content-type' => $type ),
			'body'     => $body,
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => $args['filename'] ?? null,
		);
	}

	/**
	 * Add the extracted article content, as Pro does.
	 *
	 * @param array<string, mixed> $item Feed item.
	 *
	 * @return array<string, mixed>
	 */
	public function add_full_content( array $item ): array {
		if ( null !== $this->full_content ) {
			$item['item_full_content'] = $this->full_content;
		}
		return $item;
	}

	/**
	 * Without Pro the service URL is not defined, on a manual run or on cron.
	 *
	 * Runs first: the constant cannot be removed once another test defines it.
	 */
	public function test_import_without_image_service_completes(): void {
		if ( defined( 'FEEDZY_PRO_FETCH_ITEM_IMG_URL' ) ) {
			$this->markTestSkipped( 'The image service is available.' );
		}
		add_filter( 'wp_doing_cron', '__return_true' );

		$import_id = $this->create_import();
		$post_id   = $this->run_import( $import_id );

		$this->assertFalse( has_post_thumbnail( $post_id ) );
		$this->assert_image_error( $import_id, true );
	}

	public function test_manual_import_uses_service_image(): void {
		$this->define_service();
		$this->service_answer = $this->service_json( self::SERVICE_IMAGE );
		$this->full_content   = '<p><img src="' . self::CONTENT_IMAGE . '"></p>';

		$import_id = $this->create_import();
		$post_id   = $this->run_import( $import_id );

		$this->assertTrue( has_post_thumbnail( $post_id ) );
		$this->assertContains( self::SERVICE_IMAGE, $this->requests );
		$this->assertNotContains( self::CONTENT_IMAGE, $this->requests );
		$this->assert_image_error( $import_id, false );
	}

	public function test_scheduled_import_uses_service_image(): void {
		add_filter( 'wp_doing_cron', '__return_true' );
		$this->test_manual_import_uses_service_image();
	}

	/**
	 * Service answers that carry no image URL.
	 *
	 * @return array<string, array{string|WP_Error}>
	 */
	public function unusable_service_answers(): array {
		return array(
			'request error'  => array( new WP_Error( 'http_request_failed', 'Timed out.' ) ),
			'empty url'      => array( '{"url":""}' ),
			'non-string url' => array( '{"url":["https://example.org/images/service.png"]}' ),
			'license error'  => array( '{"code":"feedzy_invalid_license","message":"Invalid license"}' ),
			'not json'       => array( '<html>Bad gateway</html>' ),
		);
	}

	/**
	 * The extracted article content is used when the service has no image.
	 *
	 * @dataProvider unusable_service_answers
	 *
	 * @param string|WP_Error $answer Answer of the image service.
	 */
	public function test_manual_import_falls_back_to_full_content_image( $answer ): void {
		$this->define_service();
		$this->service_answer = $answer;
		$this->full_content   = '<p>Text</p><img src="' . self::CONTENT_IMAGE . '">';

		$import_id = $this->create_import();
		$post_id   = $this->run_import( $import_id );

		$this->assertTrue( has_post_thumbnail( $post_id ) );
		$this->assertContains( self::CONTENT_IMAGE, $this->requests );
		$this->assert_image_error( $import_id, false );
	}

	public function test_feed_image_is_used_without_asking_the_service(): void {
		$this->define_service();
		$this->description    = '<img src="' . self::FEED_IMAGE . '">';
		$this->service_answer = $this->service_json( self::SERVICE_IMAGE );
		$this->full_content   = '<img src="' . self::CONTENT_IMAGE . '">';

		$post_id = $this->run_import( $this->create_import() );

		$this->assertTrue( has_post_thumbnail( $post_id ) );
		$this->assertContains( self::FEED_IMAGE, $this->requests );
		$this->assertNotContains( self::SERVICE_URL, $this->requests );
		$this->assertNotContains( self::CONTENT_IMAGE, $this->requests );
	}

	/**
	 * Article content without an image that can be downloaded.
	 *
	 * @return array<string, array{string|null}>
	 */
	public function contents_without_usable_image(): array {
		return array(
			'no full content'   => array( null ),
			'no image'          => array( '<p>Text</p>' ),
			'relative url'      => array( '<img src="/images/content.png">' ),
			'protocol relative' => array( '<img src="//example.org/images/content.png">' ),
			'data uri'          => array( '<img src="data:image/gif;base64,R0lGODlhAQABAAAAACw=">' ),
		);
	}

	/**
	 * @dataProvider contents_without_usable_image
	 *
	 * @param string|null $content Extracted article content.
	 */
	public function test_import_without_any_image_reports_an_image_error( ?string $content ): void {
		$this->define_service();
		$this->service_answer = '{"url":""}';
		$this->full_content   = $content;

		$import_id = $this->create_import();
		$post_id   = $this->run_import( $import_id );

		$this->assertFalse( has_post_thumbnail( $post_id ) );
		$this->assert_image_error( $import_id, true );
	}

	public function test_external_article_image_is_not_replaced_by_the_default_thumbnail(): void {
		$this->define_service();
		$this->service_answer = $this->service_json( self::SERVICE_IMAGE );
		$default_id           = self::factory()->attachment->create( array( 'post_title' => 'Default thumbnail' ) );

		$import_id = $this->create_import();
		update_post_meta( $import_id, 'import_use_external_image', 'yes' );
		update_post_meta( $import_id, 'default_thumbnail_id', $default_id );
		$post_id = $this->run_import( $import_id );

		$this->assertSame( self::SERVICE_IMAGE, get_post_meta( $post_id, 'feedzy_item_external_url', true ) );
		$this->assertSame( '', get_post_meta( $post_id, '_thumbnail_id', true ) );
		$this->assert_image_error( $import_id, false );
	}

	/**
	 * Define the service URL as Pro does. It stays defined for the rest of the run, so its host never resolves.
	 */
	private function define_service(): void {
		if ( ! defined( 'FEEDZY_PRO_FETCH_ITEM_IMG_URL' ) ) {
			define( 'FEEDZY_PRO_FETCH_ITEM_IMG_URL', self::SERVICE_URL );
		}
	}

	private function service_json( string $image_url ): string {
		return (string) wp_json_encode( array( 'url' => $image_url ) );
	}

	private function create_import(): int {
		$import_id = self::factory()->post->create(
			array(
				'post_type'   => 'feedzy_imports',
				'post_status' => 'publish',
				'post_title'  => 'Article image import',
				'post_author' => get_current_user_id(),
			)
		);
		$meta      = array(
			'source'                   => $this->feed_url,
			'import_post_type'         => 'post',
			'import_post_status'       => 'publish',
			'import_post_title'        => '[#item_title]',
			'import_post_content'      => '[#item_content]',
			'import_post_featured_img' => '[#item_image]',
		);
		foreach ( $meta as $key => $value ) {
			update_post_meta( $import_id, $key, $value );
		}
		return $import_id;
	}

	/**
	 * Run the import and return the imported post.
	 */
	private function run_import( int $import_id ): int {
		$import = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', Feedzy_Rss_Feeds::get_version() );
		$method = new ReflectionMethod( $import, 'run_job' );
		$method->setAccessible( true );
		$this->assertSame( 1, $method->invoke( $import, get_post( $import_id ), 100 ) );

		$posts = get_posts( array( 'meta_key' => 'feedzy_job', 'meta_value' => $import_id, 'fields' => 'ids' ) );
		$this->assertCount( 1, $posts );
		return $posts[0];
	}

	private function assert_image_error( int $import_id, bool $expected ): void {
		$errors = wp_json_encode( get_post_meta( $import_id, 'import_errors', true ) );
		$this->assertSame( $expected, false !== strpos( (string) $errors, 'Unable to find an image' ), (string) $errors );
	}
}
