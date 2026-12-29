<?php
/**
 * Images taken from the source article when the feed item has none.
 *
 * @package feedzy-rss-feeds
 */

class Test_Import_Article_Image extends WP_Ajax_UnitTestCase {

	private const FEED_IMAGE    = 'https://example.org/images/feed.png';
	private const SERVICE_IMAGE = 'https://example.org/images/service.png';
	private const CONTENT_IMAGE = 'https://example.org/images/content.png';
	private const BASE64_IMAGE  = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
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
	 * Whether the feed also has an item with its own image.
	 *
	 * @var bool
	 */
	private $has_illustrated_item = false;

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
		remove_filter( 'product_feedzy_license_plan', array( $this, 'license_plan' ) );
		remove_all_filters( 'feedzy_parse_custom_tags' );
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
			$type        = 'application/rss+xml; charset=UTF-8';
			$illustrated = $this->has_illustrated_item ? '<item><title>Illustrated item</title><link>https://example.org/illustrated</link><description><![CDATA[<img src="' . self::FEED_IMAGE . '">]]></description><pubDate>Mon, 01 Jan 2024 09:00:00 +0000</pubDate></item>' : '';
			$body        = '<?xml version="1.0"?><rss version="2.0"><channel><title>Feed</title><link>https://example.org</link><description>Feed</description><item><title>Article image item</title><link>https://example.org/article</link><description>Summary only.</description><pubDate>Mon, 01 Jan 2024 10:00:00 +0000</pubDate></item>' . $illustrated . '</channel></rss>';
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
	 * Without Pro the service URL is not defined.
	 *
	 * Runs first: the constant cannot be removed once another test defines it.
	 */
	public function test_import_without_image_service_uses_full_content_image(): void {
		if ( defined( 'FEEDZY_PRO_FETCH_ITEM_IMG_URL' ) ) {
			$this->markTestSkipped( 'The image service is available.' );
		}
		$this->full_content = '<img src="' . self::CONTENT_IMAGE . '">';

		$this->assertTrue( has_post_thumbnail( $this->run_import( $this->create_import() ) ) );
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

	public function test_scheduled_import_falls_back_to_full_content_image(): void {
		$this->define_service();
		add_filter( 'wp_doing_cron', '__return_true' );
		$this->service_answer = '{"url":""}';
		$this->full_content   = '<img src="' . self::CONTENT_IMAGE . '">';

		$import_id = $this->create_import();
		$import    = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', Feedzy_Rss_Feeds::get_version() );
		$import->run_cron( 100, $import_id );

		$posts = $this->get_imported_posts( $import_id );
		$this->assertCount( 1, $posts );
		$this->assertTrue( has_post_thumbnail( $posts[0] ) );
		$this->assertContains( self::SERVICE_URL, $this->requests );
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

	public function test_uppercase_image_markup_in_full_content_is_used(): void {
		$this->define_service();
		$this->service_answer = '{"url":""}';
		$this->full_content   = '<IMG ALT="Photo" SRC="' . self::CONTENT_IMAGE . '">';

		$this->assertTrue( has_post_thumbnail( $this->run_import( $this->create_import() ) ) );
		$this->assertContains( self::CONTENT_IMAGE, $this->requests );
	}

	public function test_service_is_asked_only_for_the_item_without_feed_image(): void {
		$this->define_service();
		$this->has_illustrated_item = true;
		$this->service_answer       = $this->service_json( self::SERVICE_IMAGE );

		$import_id = $this->create_import();
		$this->run_import( $import_id, 2 );

		$this->assertSame( 1, $this->count_service_requests() );
		$this->assertContains( self::FEED_IMAGE, $this->requests );
		$this->assertContains( self::SERVICE_IMAGE, $this->requests );
	}

	public function test_attachment_import_uses_article_image(): void {
		$this->define_service();
		$this->service_answer = $this->service_json( self::SERVICE_IMAGE );

		$import_id = $this->create_import();
		update_post_meta( $import_id, 'import_post_type', 'attachment' );
		$attachment_id = $this->run_import( $import_id );

		$this->assertTrue( wp_attachment_is_image( $attachment_id ) );
		$this->assertSame( 1, $this->count_service_requests() );
		$this->assert_image_error( $import_id, false );
	}

	public function test_content_template_uses_article_image(): void {
		$this->define_service();
		$this->service_answer = $this->service_json( self::SERVICE_IMAGE );

		$import_id = $this->create_import();
		update_post_meta( $import_id, 'import_post_content', '[#item_image][#item_content]' );
		update_post_meta( $import_id, 'import_post_featured_img', '' );
		$post_id = $this->run_import( $import_id );

		$this->assertStringContainsString( 'src="' . self::SERVICE_IMAGE . '"', get_post( $post_id )->post_content );
		$this->assertFalse( has_post_thumbnail( $post_id ) );
		$this->assertSame( 1, $this->count_service_requests() );

		// An import that uses the image in neither template does not ask the service.
		$import_id = $this->create_import();
		update_post_meta( $import_id, 'import_post_featured_img', '' );
		$this->run_import( $import_id );

		$this->assertSame( 1, $this->count_service_requests() );
	}

	public function test_import_and_every_preview_use_the_article_image(): void {
		$this->define_service();
		$this->service_answer = $this->service_json( self::SERVICE_IMAGE );
		$import_id            = $this->create_import();

		$this->assertSame( array( self::SERVICE_IMAGE ), $this->dry_run_images( array( 'job_id' => $import_id ) ) );
		$this->assertSame( array( self::SERVICE_IMAGE ), $this->dry_run_images( array( 'source' => $this->feed_url ) ) );
		$this->assertStringNotContainsString( 'Unable to find image', $this->preview() );
		$this->assertSame( 3, $this->count_service_requests() );

		$this->assertTrue( has_post_thumbnail( $this->run_import( $import_id ) ) );
		$this->assertContains( self::SERVICE_IMAGE, $this->requests );
	}

	public function test_import_and_every_preview_report_a_missing_image(): void {
		$this->define_service();
		$this->service_answer = '{"url":""}';
		$import_id            = $this->create_import();

		$this->assertSame( array( '' ), $this->dry_run_images( array( 'job_id' => $import_id ) ) );
		$this->assertSame( array( '' ), $this->dry_run_images( array( 'source' => $this->feed_url ) ) );
		$this->assertStringContainsString( 'Unable to find image', $this->preview() );

		$this->assertFalse( has_post_thumbnail( $this->run_import( $import_id ) ) );
	}

	/**
	 * Values of a custom image tag and the image the import uses.
	 *
	 * @return array<string, array{string, string, int}>
	 */
	public function custom_tag_values(): array {
		return array(
			'empty tag' => array( '', self::SERVICE_IMAGE, 1 ),
			'image tag' => array( self::FEED_IMAGE, self::FEED_IMAGE, 0 ),
		);
	}

	/**
	 * @dataProvider custom_tag_values
	 *
	 * @param string $value            Value of the custom tag.
	 * @param string $expected         Image the import uses.
	 * @param int    $service_requests Requests one path sends to the image service.
	 */
	public function test_every_path_resolves_a_custom_featured_image_tag( string $value, string $expected, int $service_requests ): void {
		$this->define_service();
		$this->add_custom_tag( $value );
		$this->service_answer = $this->service_json( self::SERVICE_IMAGE );
		$import_id            = $this->create_import();
		update_post_meta( $import_id, 'import_post_featured_img', '[#item_custom_image]' );
		$attachment_import_id = $this->create_import();
		update_post_meta( $attachment_import_id, 'import_post_featured_img', '[#item_custom_image]' );
		update_post_meta( $attachment_import_id, 'import_post_type', 'attachment' );
		update_post_meta( $attachment_import_id, 'import_post_title', 'Attachment [#item_title]' );

		$this->assertSame( array( $expected ), $this->dry_run_images( array( 'job_id' => $import_id ) ) );
		$output = $this->preview( '[#item_custom_image]' );
		$this->assertStringContainsString( 'dashicons-yes pass"></i>Image', $output );
		$this->assertTrue( has_post_thumbnail( $this->run_import( $import_id ) ) );
		$this->assertTrue( wp_attachment_is_image( $this->run_import( $attachment_import_id ) ) );
		$this->assertContains( $expected, $this->requests );
		$this->assertSame( 4 * $service_requests, $this->count_service_requests() );
	}

	public function test_attachment_import_and_previews_keep_a_fixed_base64_image(): void {
		$this->define_service();
		$this->service_answer = $this->service_json( self::SERVICE_IMAGE );
		$import_id            = $this->create_import();
		update_post_meta( $import_id, 'import_post_featured_img', self::BASE64_IMAGE );
		update_post_meta( $import_id, 'import_post_type', 'attachment' );
		update_post_meta( $import_id, 'import_post_title', 'Attachment [#item_title]' );

		$this->assertSame( array( '[base64 data]' ), $this->dry_run_images( array( 'job_id' => $import_id ) ) );
		$output = $this->preview( self::BASE64_IMAGE, '[#item_content]', 'attachment' );
		$this->assertStringContainsString( 'dashicons-yes pass"></i>Image', $output );

		$attachment_id = $this->run_import( $import_id );

		$this->assertSame(
			base64_decode( explode( ',', self::BASE64_IMAGE )[1] ),
			file_get_contents( (string) get_attached_file( $attachment_id ) )
		);
		$this->assert_image_error( $import_id, false );
		$this->assertSame( 0, $this->count_service_requests() );
	}

	public function test_post_import_and_ability_replace_an_invalid_fixed_image_with_the_article_image(): void {
		$this->define_service();
		$this->service_answer = $this->service_json( self::SERVICE_IMAGE );
		$import_id            = $this->create_import();
		update_post_meta( $import_id, 'import_post_featured_img', 'placeholder' );

		$this->assertSame( array( self::SERVICE_IMAGE ), $this->dry_run_images( array( 'job_id' => $import_id ) ) );
		$this->assertTrue( has_post_thumbnail( $this->run_import( $import_id ) ) );
		$this->assertContains( self::SERVICE_IMAGE, $this->requests );
	}

	public function test_previews_read_a_custom_tag_from_the_original_item(): void {
		$this->define_service();
		$this->service_answer = '{"url":""}';
		$this->add_custom_tag( self::FEED_IMAGE );
		$full_content = static function ( $url, $content ) {
			if ( '[#item_content]' !== $content ) {
				add_filter( 'feedzy_item_filter', array( self::class, 'mark_full_content_item' ) );
			} else {
				remove_filter( 'feedzy_item_filter', array( self::class, 'mark_full_content_item' ) );
			}
			return $url;
		};
		add_filter( 'feedzy_import_feed_url', $full_content, 10, 2 );
		$import_id = $this->create_import();
		update_post_meta( $import_id, 'import_post_content', '[#item_full_content]' );
		update_post_meta( $import_id, 'import_post_featured_img', '[#item_custom_image]' );

		try {
			$this->assertSame( array( self::FEED_IMAGE ), $this->dry_run_images( array( 'job_id' => $import_id ) ) );
			$this->assertStringNotContainsString( 'Unable to find image', $this->preview( '[#item_custom_image]', '[#item_full_content]' ) );
		} finally {
			remove_filter( 'feedzy_import_feed_url', $full_content, 10 );
			remove_filter( 'feedzy_item_filter', array( self::class, 'mark_full_content_item' ) );
		}
	}

	/**
	 * Mark an item read from the full content feed.
	 *
	 * @param array<string, mixed> $item Feed item.
	 *
	 * @return array<string, mixed>
	 */
	public static function mark_full_content_item( array $item ): array {
		$item['item_full_content'] = '<p>Text</p>';
		return $item;
	}

	public function test_previews_use_the_image_set_by_the_retrieve_image_filter(): void {
		$this->define_service();
		$filter = static function (): string {
			return self::FEED_IMAGE;
		};
		add_filter( 'feedzy_retrieve_image', $filter );

		try {
			$this->assertSame( array( self::FEED_IMAGE ), $this->dry_run_images( array( 'source' => $this->feed_url ) ) );
			$this->assertStringNotContainsString( 'Unable to find image', $this->preview() );
		} finally {
			remove_filter( 'feedzy_retrieve_image', $filter );
		}

		$this->assertSame( 0, $this->count_service_requests() );
	}

	/**
	 * Preview answers for an item without a feed image.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public function preview_images(): array {
		return array(
			'service image'      => array( self::SERVICE_IMAGE, '', self::SERVICE_IMAGE ),
			'full content image' => array( '', '<img src="' . self::CONTENT_IMAGE . '">', self::CONTENT_IMAGE ),
		);
	}

	/**
	 * @dataProvider preview_images
	 *
	 * @param string $service_image Image known to the service.
	 * @param string $content       Extracted article content.
	 */
	public function test_preview_finds_article_image( string $service_image, string $content ): void {
		$this->define_service();
		$this->service_answer = $this->service_json( $service_image );
		$this->full_content   = $content;

		$output = $this->preview();

		$this->assertStringContainsString( 'Article image item', $output );
		$this->assertStringContainsString( 'dashicons-yes pass"></i>Image', $output );
		$this->assertStringNotContainsString( 'Unable to find image', $output );
	}

	public function test_preview_reports_items_without_any_image(): void {
		$this->define_service();
		$this->has_illustrated_item = true;
		$this->service_answer       = '{"url":""}';

		$output = $this->preview();

		$this->assertSame( 1, substr_count( $output, 'Unable to find image' ) );
		$this->assertSame( 1, $this->count_service_requests() );
	}

	/**
	 * @dataProvider preview_images
	 *
	 * @param string $service_image Image known to the service.
	 * @param string $content       Extracted article content.
	 * @param string $expected      Image the import would use.
	 */
	public function test_dry_run_ability_reports_article_image( string $service_image, string $content, string $expected ): void {
		$this->define_service();
		$this->service_answer = $this->service_json( $service_image );
		$this->full_content   = $content;

		$this->assertSame( array( $expected ), $this->dry_run_images( array( 'job_id' => $this->create_import() ) ) );
		$this->assertNotContains( $expected, $this->requests );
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
		$this->assertSame( 1, $this->count_service_requests() );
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
	 * Run the import manually and return the first imported post.
	 */
	private function run_import( int $import_id, int $expected_count = 1 ): int {
		$import = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', Feedzy_Rss_Feeds::get_version() );
		$method = new ReflectionMethod( $import, 'run_job' );
		$method->setAccessible( true );
		$this->assertSame( $expected_count, $method->invoke( $import, get_post( $import_id ), 100 ) );

		$posts = $this->get_imported_posts( $import_id );
		$this->assertCount( $expected_count, $posts );
		return $posts[0];
	}

	/**
	 * @return list<int>
	 */
	private function get_imported_posts( int $import_id ): array {
		return get_posts(
			array(
				'post_type'   => array( 'post', 'attachment' ),
				'post_status' => 'any',
				'meta_key'    => 'feedzy_job',
				'meta_value'  => $import_id,
				'fields'      => 'ids',
			)
		);
	}

	/**
	 * Preview the import from its edit screen and return the markup.
	 */
	private function preview( string $featured_img = '[#item_image]', string $content = '[#item_content]', string $post_type = 'post' ): string {
		// sanitize_url() prefixes the first field with http://, so the import data comes second.
		$fields = array(
			'post_title'       => 'Article image import',
			'feedzy_meta_data' => array(
				'source'                   => $this->feed_url,
				'import_post_content'      => $content,
				'import_post_featured_img' => $featured_img,
				'import_post_type'         => $post_type,
			),
		);

		$_POST['security']    = wp_create_nonce( FEEDZY_BASEFILE );
		$_POST['fields']      = http_build_query( $fields );
		$_REQUEST['security'] = $_POST['security'];

		$import = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', Feedzy_Rss_Feeds::get_version() );
		$method = new ReflectionMethod( $import, 'dry_run' );
		$method->setAccessible( true );

		// The ajax die handler collects the response from the output buffer.
		ob_start();
		try {
			$method->invoke( $import );
			ob_end_clean();
		} catch ( WPAjaxDieContinueException $e ) {
			// wp_send_json_success() ends the request; the response is in _last_response.
		}

		return json_decode( $this->_last_response, true )['data']['output'];
	}

	/**
	 * Run the dry-run ability and return the image it reports for each item.
	 *
	 * @param array{job_id: int}|array{source: string} $input Import to dry run.
	 *
	 * @return list<string>
	 */
	private function dry_run_images( array $input ): array {
		$result = wp_get_ability( 'feedzy/dry-run-import' )->execute( $input + array( 'include_html' => false ) );

		$this->assertNotWPError( $result );
		$this->assertTrue( $result['success'], (string) wp_json_encode( $result ) );
		return wp_list_pluck( $result['data']['items'], 'image' );
	}

	/**
	 * Resolve the custom image tag from the original feed item, as Pro does.
	 */
	private function add_custom_tag( string $value ): void {
		add_filter( 'product_feedzy_license_plan', array( $this, 'license_plan' ) );
		add_filter(
			'feedzy_parse_custom_tags',
			static function ( string $content, array $item ) use ( $value ): string {
				return str_replace( '[#item_custom_image]', isset( $item['item_full_content'] ) ? '' : $value, $content );
			},
			10,
			2
		);
	}

	public function license_plan(): int {
		return 2;
	}

	private function count_service_requests(): int {
		return count( array_keys( $this->requests, self::SERVICE_URL, true ) );
	}

	private function assert_image_error( int $import_id, bool $expected ): void {
		$errors = wp_json_encode( get_post_meta( $import_id, 'import_errors', true ) );
		$this->assertSame( $expected, false !== strpos( (string) $errors, 'Unable to find an image' ), (string) $errors );
	}
}
