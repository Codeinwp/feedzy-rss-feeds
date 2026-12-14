<?php
/**
 * WordPress unit test plugin.
 *
 * @package     feedzy-rss-feeds
 * @subpackage  Tests
 * @copyright   Copyright (c) 2024, Bogdan Preda
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       4.4.6
 */
class Test_Image_Import extends WP_UnitTestCase {

	/**
	 * Whether the import author can upload files, and whether the item image is then added to the Media Library.
	 *
	 * @return array<string, array{0: bool}>
	 */
	public function upload_capabilities_1053() {
		return array(
			'author can upload'    => array( true ),
			'author cannot upload' => array( false ),
		);
	}

	/**
	 * An import downloads featured images only for an author who may upload files.
	 *
	 * @dataProvider upload_capabilities_1053
	 *
	 * @param bool $can_upload Whether the import author has `upload_files`.
	 */
	public function test_1053_featured_image_requires_upload_files( $can_upload ) {
		$feed_url  = 'https://93.184.215.14/feedzy-fixture/image-1053?test=' . wp_generate_uuid4();
		$image_url = 'https://93.184.215.14/feedzy-fixture/image-1053.jpg';
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $feed_url, $image_url ) {
				if ( $url === $image_url ) {
					ob_start();
					imagejpeg( imagecreatetruecolor( 8, 8 ) );
					file_put_contents( $args['filename'], ob_get_clean() );
					return array(
						'headers'  => array( 'content-type' => 'image/jpeg' ),
						'body'     => '',
						'response' => array( 'code' => 200, 'message' => 'OK' ),
						'cookies'  => array(),
						'filename' => $args['filename'],
					);
				}
				if ( $url !== $feed_url ) {
					return $preempt;
				}
				return array(
					'headers'  => array( 'content-type' => 'application/rss+xml' ),
					'body'     => '<?xml version="1.0" encoding="UTF-8"?>
						<rss version="2.0"><channel><title>Image Feed</title><link>http://feedzy.test</link><description>t</description>
							<item><title>Pictured item</title><link>http://feedzy.test/1</link><description>Text.</description><guid>fz-1053</guid>
								<enclosure url="' . $image_url . '" length="100" type="image/jpeg"/></item>
						</channel></rss>',
					'response' => array( 'code' => 200, 'message' => 'OK' ),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);

		$author = self::factory()->user->create_and_get( array( 'role' => 'author' ) );
		if ( ! $can_upload ) {
			$author->remove_cap( 'upload_files' );
			$author->add_cap( 'upload_files', false );
		}
		$job_id = self::factory()->post->create(
			array(
				'post_type'   => 'feedzy_imports',
				'post_status' => 'publish',
				'post_author' => $author->ID,
			)
		);
		foreach ( array(
			'source'                   => $feed_url,
			'import_post_title'        => '[#item_title]',
			'import_post_content'      => '[#item_content]',
			'import_post_featured_img' => '[#item_image]',
			'import_post_type'         => 'post',
			'import_post_status'       => 'publish',
		) as $key => $value ) {
			update_post_meta( $job_id, $key, $value );
		}

		$import = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', '1.2.0' );
		$method = new ReflectionMethod( $import, 'run_job_logic' );
		$method->setAccessible( true );
		$this->assertSame( 1, $method->invoke( $import, get_post( $job_id ), 10 ) );

		$attachments = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'fields' => 'ids' ) );
		$this->assertCount( $can_upload ? 1 : 0, $attachments );
		foreach ( $attachments as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}
	}

	/**
	 * End-to-end import of a feed whose items have no images: the bundled SVG default
	 * must not be sideloaded, and the configured global fallback thumbnail must be used.
	 * See https://github.com/Codeinwp/feedzy-rss-feeds/issues/1277.
	 */
	public function test_import_without_item_images_uses_fallback_thumbnail() {
		// Serve a two-item, image-less feed for any HTTP request, recording requested URLs.
		$requested_urls = array();
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$requested_urls ) {
				$requested_urls[] = $url;
				return array(
					'headers'  => array( 'content-type' => 'application/rss+xml' ),
					'body'     => '<?xml version="1.0" encoding="UTF-8"?>
						<rss version="2.0"><channel><title>No Image Feed</title><link>http://feedzy.test</link><description>t</description>
							<item><title>Imageless one</title><link>http://feedzy.test/1</link><description>Plain text.</description><guid>fz-1</guid></item>
							<item><title>Imageless two</title><link>http://feedzy.test/2</link><description>Also plain.</description><guid>fz-2</guid></item>
						</channel></rss>',
					'response' => array( 'code' => 200, 'message' => 'OK' ),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);

		// Configure a global fallback thumbnail.
		$fallback_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/2004-07-22-DSC_0007.jpg' );
		$settings    = get_option( 'feedzy-settings', array() );
		$settings['general']['default-thumbnail-id'] = $fallback_id;
		update_option( 'feedzy-settings', $settings );

		// Create the import job.
		$job_id = wp_insert_post(
			array(
				'post_title'  => 'No image import',
				'post_type'   => 'feedzy_imports',
				'post_status' => 'publish',
				'post_author' => self::factory()->user->create( array( 'role' => 'administrator' ) ),
			)
		);
		foreach ( array(
			'source'                    => 'http://feedzy.test/feed.xml',
			'import_post_title'         => '[#item_title]',
			'import_post_date'          => '[#item_date]',
			'import_post_content'       => '[#item_content]',
			'import_post_featured_img'  => '[#item_image]',
			'import_post_type'          => 'post',
			'import_post_status'        => 'publish',
			'import_use_external_image' => 'no',
		) as $key => $value ) {
			update_post_meta( $job_id, $key, $value );
		}

		$attachments_before = count( get_posts( array( 'post_type' => 'attachment', 'numberposts' => -1 ) ) );

		// Fresh instance so free_settings picks up the option; run outside wp-cron/AJAX,
		// like WP-CLI based cron runners (the path that leaked the SVG).
		$import = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', '1.2.0' );
		$import->run_cron( 100, $job_id );

		$created = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => -1 ) );
		$this->assertCount( 2, $created, 'Both feed items should be imported' );

		foreach ( $created as $post ) {
			$this->assertEquals( $fallback_id, get_post_thumbnail_id( $post->ID ), 'Imported post must use the fallback thumbnail' );
		}

		// No sideload happened: the bundled SVG (or anything else) was not uploaded.
		$attachments_after = count( get_posts( array( 'post_type' => 'attachment', 'numberposts' => -1 ) ) );
		$this->assertEquals( $attachments_before, $attachments_after, 'Import must not upload any image to the Media Library' );

		$this->assertEmpty( get_post_meta( $job_id, 'import_errors', true ), 'Import must finish without errors' );

		// No fallback image may be fetched over HTTP during the import: neither the
		// bundled SVG nor the configured fallback attachment (hosted on this site).
		$fallback_requests = array_filter(
			$requested_urls,
			function ( $url ) {
				return false !== strpos( $url, 'feedzy.svg' ) || 0 === strpos( $url, home_url() );
			}
		);
		$this->assertEmpty( $fallback_requests, 'Import must not download any fallback image for imageless items: ' . implode( ', ', $fallback_requests ) );
	}

	/**
	 * Test that the image import allows valid image URLs and logs errors for invalid ones.
	 * Test introduced to cover this issue https://github.com/Codeinwp/feedzy-rss-feeds/issues/917.
	 * @since 4.4.6
	 */
	public function test_image_import_url() {
		$feedzy = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', '1.2.0' );

		$reflector = new ReflectionClass( $feedzy );
		$try_save_featured_image = $reflector->getMethod( 'try_save_featured_image' );
		$try_save_featured_image->setAccessible( true );

		// Check that NON-IMAGE URL returns invalid
		$import_info = array();
		$arguments = array( 'a random string', 0, 'Post Title', &$import_info, array() );
		$response = $try_save_featured_image->invokeArgs( $feedzy, $arguments );

		$this->assertFalse( $response );

		// Check that error was logged for invalid URL
		$logger = Feedzy_Rss_Feeds_Log::get_instance();
		$recent_logs = $logger->get_recent_logs( 5, 'error' );
		$this->assertNotEmpty( $recent_logs );
		
		// Find the error log for invalid image URL
		$found_error = false;
		foreach ( $recent_logs as $log ) {
			if ( strpos( $log['message'], 'Invalid image URL' ) !== false && strpos( $log['message'], 'a random string' ) !== false ) {
				$found_error = true;
				break;
			}
		}
		$this->assertTrue( $found_error, 'Expected error log for invalid image URL not found' );

		// For the next test, we will use a valid URL, but the image does not exist. We will check that the error is logged and is the expected one.
		add_filter( 'themeisle_log_event', function( $product, $message, $type, $file, $line ) {
			if ( $type === 'error' ) {
				$this->assertTrue( strpos( $message, 'Unable to download file' ) !== false );
			}
		}, 10, 5 );

		$import_info = array();
		$arguments = array( 'https://example.com/path_to_image/image.jpeg', 0, 'Post Title', &$import_info, array() );
		$response = $try_save_featured_image->invokeArgs( $feedzy, $arguments );

		// expected response is false because the image does not exist, but the URL is valid so no errors should be logged for URL validation
		$this->assertFalse( $response );

		$import_info = array();
		$arguments = array( 'https://example.com/path_to_image/image w space in name.jpeg', 0, 'Post Title', &$import_info, array() );
		$response = $try_save_featured_image->invokeArgs( $feedzy, $arguments );

		// expected response is false because the image does not exist, but the URL is valid so no errors should be logged for URL validation
		$this->assertFalse( $response );
	}

	public function test_import_image_special_characters() {
		$feedzy = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', '1.2.0' );

		$reflector = new ReflectionClass( $feedzy );
		$try_save_featured_image = $reflector->getMethod( 'try_save_featured_image' );
		$try_save_featured_image->setAccessible( true );

		$import_info = array();

		$arguments = array( 'https://example.com/path_to_image/çöp.jpg?itok=ZYU_ihPB', 0, 'Post Title', &$import_info, array() );
		$response = $try_save_featured_image->invokeArgs( $feedzy, $arguments );

		// expected response is false because the image does not exist, but the URL is valid so no $import_errors should be set.
		$this->assertFalse( $response );
		$this->assertTrue( empty( $import_errors ) );

	}

	/**
	 * Internationalized image URLs must be converted to their ASCII representation so that
	 * FILTER_VALIDATE_URL accepts them.
	 */
	public function test_convert_url_to_ascii_converts_internationalized_urls() {
		$feedzy    = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', '1.2.0' );
		$reflector = new ReflectionClass( $feedzy );
		$convert   = $reflector->getMethod( 'convert_url_to_ascii' );
		$convert->setAccessible( true );

		$cases = array(
			// ASCII URLs are left untouched.
			'https://example.com/wp-content/uploads/image.jpg' => 'https://example.com/wp-content/uploads/image.jpg',
			// The host is punycoded and the path is percent encoded.
			'https://bücher.example.com/path/ïmage.jpg'        => 'https://xn--bcher-kva.example.com/path/%C3%AFmage.jpg',
			// Already punycoded hosts stay as they are.
			'https://xn--bcher-kva.example.com/image.jpg'      => 'https://xn--bcher-kva.example.com/image.jpg',
			// Ports and query strings are preserved.
			'https://münchen.de:8080/image.jpg?itok=ZYU_ihPB'  => 'https://xn--mnchen-3ya.de:8080/image.jpg?itok=ZYU_ihPB',
		);

		foreach ( $cases as $url => $expected ) {
			$actual = $convert->invoke( $feedzy, $url );
			$this->assertSame( $expected, $actual, 'Unexpected ASCII conversion for ' . $url );
			$this->assertNotFalse( filter_var( $actual, FILTER_VALIDATE_URL ), 'Converted URL should validate: ' . $actual );
		}

		// Protocol relative URLs keep their host.
		$this->assertStringContainsString( 'xn--bcher-kva.example.com', $convert->invoke( $feedzy, '//bücher.example.com/image.jpg' ) );
	}

	/**
	 * `idn_to_ascii()` belongs to the optional `intl` extension, so the conversion must not
	 * depend on it. The punycode fallback bundled with WordPress has to return the same host,
	 * and an unconvertible host must degrade gracefully instead of raising a fatal error.
	 * See https://github.com/Codeinwp/feedzy-rss-feeds/issues/1289.
	 */
	public function test_convert_host_to_ascii_without_intl_extension() {
		$feedzy    = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', '1.2.0' );
		$reflector = new ReflectionClass( $feedzy );

		// The fallback used when `idn_to_ascii()` is undefined.
		$fallback = $reflector->getMethod( 'punycode_encode_host' );
		$fallback->setAccessible( true );

		$this->assertSame( 'xn--bcher-kva.example.com', $fallback->invoke( $feedzy, 'bücher.example.com' ) );
		$this->assertSame( 'xn--r8jz45g.xn--zckzah', $fallback->invoke( $feedzy, '例え.テスト' ) );

		// A host that cannot be encoded yields an empty string rather than an uncaught exception.
		$unconvertible = str_repeat( 'ä', 200 ) . '.com';
		$this->assertSame( '', $fallback->invoke( $feedzy, $unconvertible ) );

		$convert_host = $reflector->getMethod( 'convert_host_to_ascii' );
		$convert_host->setAccessible( true );

		// ASCII hosts need no conversion at all, so no extension is involved.
		$this->assertSame( 'example.com', $convert_host->invoke( $feedzy, 'example.com' ) );
		$this->assertSame( '', $convert_host->invoke( $feedzy, '' ) );

		// When neither path can convert the host it is returned unchanged.
		$this->assertSame( $unconvertible, $convert_host->invoke( $feedzy, $unconvertible ) );
	}

	/**
	 * The featured image cron must keep running when an internationalized URL is imported,
	 * no matter whether the `intl` extension is installed.
	 */
	public function test_try_save_featured_image_with_internationalized_url() {
		$feedzy    = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', '1.2.0' );
		$reflector = new ReflectionClass( $feedzy );

		$try_save_featured_image = $reflector->getMethod( 'try_save_featured_image' );
		$try_save_featured_image->setAccessible( true );

		$requested_urls = array();
		add_filter(
			'pre_http_request',
			function ( $preempt, $request_args, $url ) use ( &$requested_urls ) {
				$requested_urls[] = $url;
				return new WP_Error( 'test_download_failure', 'Expected test download failure.' );
			},
			10,
			3
		);

		$import_info = array();
		$arguments   = array( 'https://bücher.example.com/path_to_image/ïmage.jpg', 0, 'Post Title', &$import_info, array() );
		$response    = $try_save_featured_image->invokeArgs( $feedzy, $arguments );

		// The image does not exist, so the download fails, but the URL itself must pass validation.
		$this->assertFalse( $response );

		$this->assertNotEmpty( $requested_urls, 'Internationalized URL should pass validation and reach the HTTP layer.' );
	}
}
