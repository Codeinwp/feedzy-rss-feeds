<?php
/**
 * The admin abstract class tests.
 *
 * @since      5.0.9
 *
 * @package    feedzy-rss-feeds
 */
class Test_Abstract_Admin extends WP_UnitTestCase {
	
	/**
	 * Instance of the class being tested.
	 */
	private $feedzy_abstract;
	
	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();
		
		// Create a concrete implementation of the abstract class for testing
		$this->feedzy_abstract = new class extends Feedzy_Rss_Feeds_Admin_Abstract {
			protected $plugin_name = 'feedzy-rss-feeds';
		};
		
		// Ensure SimplePie is loaded
		if (!class_exists('SimplePie')) {
			require_once(ABSPATH . WPINC . '/class-simplepie.php');
		}

		// Start as a new page view, so feed URL validation is not skipped for a budget earlier tests spent.
		$used = new ReflectionProperty( Feedzy_Rss_Feeds_Admin_Abstract::class, 'budget_used' );
		$used->setAccessible( true );
		$used->setValue( null, 0.0 );
	}

	/**
	 * Clean up after tests.
	 */
	public function tearDown(): void {
		remove_filter( 'feedzy_feed_fetch_time_budget', '__return_zero' );
		remove_filter( 'wp_doing_cron', '__return_true' );
		parent::tearDown();
	}

	/**
	 * Test feedzy_retrieve_image method with enclosure containing image.
	 */
	public function test_feedzy_retrieve_image_with_enclosure_image() {
		// Create a SimplePie feed with test data
		$feed = new SimplePie();
		$feed->set_raw_data('<?xml version="1.0" encoding="UTF-8"?>
			<rss version="2.0">
				<channel>
					<title>Test Feed</title>
					<item>
						<title>Test Item</title>
						<enclosure url="https://example.com/image.jpg" type="image/jpeg" />
					</item>
				</channel>
			</rss>');
		$feed->init();
		
		$items = $feed->get_items();
		$item = $items[0];
		
		$result = $this->feedzy_abstract->feedzy_retrieve_image($item);
		
		$this->assertEquals('https://example.com/image.jpg', $result);
	}

	/**
	 * Test feedzy_retrieve_image method with enclosure containing image which has query parameters.
	 */
	public function test_feedzy_retrieve_image_with_enclosure_image_and_query_params() {
		// Create a SimplePie feed with test data
		$feed = new SimplePie();
		// Reference: https://heavy.com/author/jgbuck/feed/
		$feed->set_raw_data('<?xml version="1.0" encoding="UTF-8"?>
			<rss version="2.0"
				xmlns:content="http://purl.org/rss/1.0/modules/content/"
				xmlns:wfw="http://wellformedweb.org/CommentAPI/"
				xmlns:dc="http://purl.org/dc/elements/1.1/"
				xmlns:atom="http://www.w3.org/2005/Atom"
				xmlns:sy="http://purl.org/rss/1.0/modules/syndication/"
				xmlns:slash="http://purl.org/rss/1.0/modules/slash/"
				
				xmlns:georss="http://www.georss.org/georss"
				xmlns:geo="http://www.w3.org/2003/01/geo/wgs84_pos#"
				xmlns:media="http://search.yahoo.com/mrss/"
			>
				<channel>
					<title>Test Feed</title>
					<item>
						<title>Test Item</title>
						<media:thumbnail url="https://heavy.com/wp-content/uploads/2025/05/GettyImages-2172500144.jpg?quality=65&#038;strip=all" />
						<media:content url="https://heavy.com/wp-content/uploads/2025/05/GettyImages-2172500144.jpg?quality=65&#038;strip=all" medium="image" type="image/*">
							<media:title type="html">Houston Texans head coach DeMeco Ryans reacts before a game against the Chicago Bears.</media:title>

							<media:credit>Getty</media:credit>
						</media:content>
					</item>
				</channel>
			</rss>');
		$feed->init();
		
		$items = $feed->get_items();

		// Check if we have items before accessing
        $this->assertNotEmpty($items, 'No items found in feed');
		$item = $items[0];
		
		$result = $this->feedzy_abstract->feedzy_retrieve_image($item);
		
		$this->assertEquals('https://heavy.com/wp-content/uploads/2025/05/GettyImages-2172500144.jpg?quality=65&strip=all', $result);
	}

	/**
	 * Test feedzy_retrieve_image method with iTunes podcast image.
	 */
	public function test_feedzy_retrieve_image_with_itunes_image() {
		// Create a SimplePie feed with iTunes namespace
		$feed = new SimplePie();
		$feed->set_raw_data('<?xml version="1.0" encoding="UTF-8"?>
			<rss version="2.0" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd">
				<channel>
					<title>Test Podcast</title>
					<item>
						<title>Test Episode</title>
						<itunes:image href="https://example.com/podcast.jpg" />
					</item>
				</channel>
			</rss>');
		$feed->init();
		
		$items = $feed->get_items();
		$item = $items[0];
		
		$result = $this->feedzy_abstract->feedzy_retrieve_image($item);
		
		$this->assertEquals('https://example.com/podcast.jpg', $result);
	}

	/**
     * Test feedzy_retrieve_image method with content image.
     */
    public function test_feedzy_retrieve_image_with_content_image() {
        // Create a SimplePie feed with image in content
        $feed = new SimplePie();
        $feed->set_raw_data('<?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/">
                <channel>
                    <title>Test Feed</title>
                    <item>
                        <title>Test Item</title>
                        <content:encoded><![CDATA[<p>Some content <img src="https://example.com/content.jpg" alt="test"></p>]]></content:encoded>
                    </item>
                </channel>
            </rss>');
        $feed->init();
        
        $items = $feed->get_items();
        
        // Check if we have items before accessing
        $this->assertNotEmpty($items, 'No items found in feed');
        
        $item = $items[0];
        
        $result = $this->feedzy_abstract->feedzy_retrieve_image($item);
        
        $this->assertEquals('https://example.com/content.jpg', $result);
    }

	/**
	 * Test feedzy_retrieve_image method with description image.
	 */
	public function test_feedzy_retrieve_image_with_description_image() {
		// Create a SimplePie feed with image in description
		$feed = new SimplePie();
		$feed->set_raw_data('<?xml version="1.0" encoding="UTF-8"?>
			<rss version="2.0">
				<channel>
					<title>Test Feed</title>
					<item>
						<title>Test Item</title>
						<description><![CDATA[<p>Description with <img src="https://example.com/desc.jpg" alt="description"></p>]]></description>
					</item>
				</channel>
			</rss>');
		$feed->init();
		
		$items = $feed->get_items();

        // Check if we have items before accessing
        $this->assertNotEmpty($items, 'No items found in feed');

		$item = $items[0];
		
		$result = $this->feedzy_abstract->feedzy_retrieve_image($item);
		
		$this->assertEquals('https://example.com/desc.jpg', $result);
	}

	/**
	 * Test feedzy_retrieve_image method with HTTP to HTTPS conversion.
	 */
	public function test_feedzy_retrieve_image_http_to_https_conversion() {
		// Create a SimplePie feed with HTTP image
		$feed = new SimplePie();
		$feed->set_raw_data('<?xml version="1.0" encoding="UTF-8"?>
			<rss version="2.0">
				<channel>
					<title>Test Feed</title>
					<item>
						<title>Test Item</title>
						<enclosure url="http://example.com/image.jpg" type="image/jpeg" />
					</item>
				</channel>
			</rss>');
		$feed->init();
		
		$items = $feed->get_items();

         // Check if we have items before accessing
        $this->assertNotEmpty($items, 'No items found in feed');

		$item = $items[0];
		
		$sc = array(
			'http' => 'https',
			'feeds' => 'https://example.com/feed'
		);
		
		$result = $this->feedzy_abstract->feedzy_retrieve_image($item, $sc);
		
		$this->assertEquals('https://example.com/image.jpg', $result);
	}

	/**
	 * Test feedzy_retrieve_image method with default image fallback.
	 */
	public function test_feedzy_retrieve_image_with_default_fallback() {
		// Create a SimplePie feed with HTTP image and default setting
		$feed = new SimplePie();
		$feed->set_raw_data('<?xml version="1.0" encoding="UTF-8"?>
			<rss version="2.0">
				<channel>
					<title>Test Feed</title>
					<item>
						<title>Test Item</title>
						<enclosure url="http://example.com/image.jpg" type="image/jpeg" />
					</item>
				</channel>
			</rss>');
		$feed->init();
		
		$items = $feed->get_items();

        // Check if we have items before accessing
        $this->assertNotEmpty($items, 'No items found in feed');

		$item = $items[0];
		
		$sc = array(
			'http' => 'default',
			'default' => 'https://example.com/default.jpg',
			'feeds' => 'https://example.com/feed'
		);
		
		$result = $this->feedzy_abstract->feedzy_retrieve_image($item, $sc);
		
		$this->assertEquals('https://example.com/default.jpg', $result);
	}

    /**
     * Test feedzy_retrieve_image method with no image available.
     */
    public function test_feedzy_retrieve_image_with_no_image() {
        // Create a SimplePie feed without any images
        $feed = new SimplePie();
        $feed->set_raw_data('<?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0">
                <channel>
                    <title>Test Feed</title>
                    <item>
                        <title>Test Item</title>
                        <description><![CDATA[<p>This is just text content without any images.</p>]]></description>
                        <link>https://example.com/post</link>
                    </item>
                </channel>
            </rss>');
        $feed->init();
        
        $items = $feed->get_items();
        $this->assertNotEmpty($items, 'No items found in feed');
        
        $item = $items[0];
        
        // Test without shortcode attributes (no default image)
        $result = $this->feedzy_abstract->feedzy_retrieve_image($item);
        
        // Should return empty string when no image is found and no default is set
        $this->assertEquals('', $result);
    }

    /**
     * Test feedzy_retrieve_image method with no image but with default fallback.
     */
    public function test_feedzy_retrieve_image_with_no_image_uses_default() {
        // Create a SimplePie feed without any images
        $feed = new SimplePie();
        $feed->set_raw_data('<?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0">
                <channel>
                    <title>Test Feed</title>
                    <item>
                        <title>Test Item</title>
                        <description><![CDATA[<p>This is just text content without any images.</p>]]></description>
                        <link>https://example.com/post</link>
                    </item>
                </channel>
            </rss>');
        $feed->init();
        
        $items = $feed->get_items();
        $this->assertNotEmpty($items, 'No items found in feed');
        
        $item = $items[0];
        
        // Test with shortcode attributes including a default image
        $sc = array(
            'default' => 'https://example.com/default-image.jpg',
            'feeds' => 'https://example.com/feed'
        );
        
        // Mock the normalize_urls method to return the feed URL
        $feedzy_abstract = new class extends Feedzy_Rss_Feeds_Admin_Abstract {
            protected $plugin_name = 'feedzy-rss-feeds';
            
            public function normalize_urls($feeds) {
                return 'https://example.com/feed';
            }
        };
        
        // Apply filter to set default image
        add_filter('feedzy_default_image', function($default, $feed_url) use ($sc) {
            return $sc['default'];
        }, 10, 2);
        
        $result = $feedzy_abstract->feedzy_retrieve_image($item, $sc);
        
        // Should return the default image when no image is found in the feed
        $this->assertEquals('https://example.com/default-image.jpg', $result);
        
        // Clean up the filter
        remove_all_filters('feedzy_default_image');
    }

    /**
     * Test feedzy_retrieve_image method with complex content but no valid images.
     */
    public function test_feedzy_retrieve_image_with_blacklisted_images_only() {
        // Create a SimplePie feed with only blacklisted images
        $feed = new SimplePie();
        $feed->set_raw_data('<?xml version="1.0" encoding="UTF-8"?>
            <rss version="2.0">
                <channel>
                    <title>Test Feed</title>
                    <item>
                        <title>Test Item</title>
                        <description><![CDATA[
                            <p>This content has emoticons 
                            <img src="https://example.com/icon_smile.gif" alt=":)">
                            <img src="https://example.com/icon_wink.gif" alt=";)">
                            <img src="https://s.w.org/images/core/emoji/smile.png" alt=":)">
                            but no real images.</p>
                        ]]></description>
                    </item>
                </channel>
            </rss>');
        $feed->init();
        
        $items = $feed->get_items();
        $this->assertNotEmpty($items, 'No items found in feed');
        
        $item = $items[0];
        
        $result = $this->feedzy_abstract->feedzy_retrieve_image($item);
        
        // Should return empty string as all images are blacklisted
        $this->assertEquals('', $result);
    }

	/**
	 * Test feedzy_return_image method with valid image.
	 */
	public function test_feedzy_return_image_with_valid_image() {
		$html = '<p>Content with <img src="https://example.com/valid.jpg" alt="Valid"> image</p>';
		
		$result = $this->feedzy_abstract->feedzy_return_image($html);
		
		$this->assertEquals('https://example.com/valid.jpg', $result);
	}

	/**
	 * Test feedzy_return_image method with blacklisted image.
	 */
	public function test_feedzy_return_image_with_blacklisted_image() {
		$html = '<p>Content with <img src="https://example.com/icon_smile.gif" alt="Smile"></p>';
		
		$result = $this->feedzy_abstract->feedzy_return_image($html);
		
		$this->assertNull($result);
	}

	/**
	 * Test feedzy_return_image method with multiple images.
	 */
	public function test_feedzy_return_image_with_multiple_images() {
		$html = '<p><img src="https://example.com/icon_smile.gif"><img src="https://example.com/valid.jpg"></p>';
		
		$result = $this->feedzy_abstract->feedzy_return_image($html);
		
		$this->assertEquals('https://example.com/valid.jpg', $result);
	}

	/**
	 * Test feedzy_return_image method with no images.
	 */
	public function test_feedzy_return_image_with_no_images() {
		$html = '<p>Content without any images</p>';
		
		$result = $this->feedzy_abstract->feedzy_return_image($html);
		
		$this->assertNull($result);
	}

	/**
	 * Test feedzy_scrape_image method with standard img tag.
	 */
	public function test_feedzy_scrape_image_standard_img_tag() {
		$img_html = '<img src="https://example.com/image.jpg" alt="Test Image">';
		
		$result = $this->feedzy_abstract->feedzy_scrape_image($img_html);
		
		$this->assertEquals('https://example.com/image.jpg', $result);
	}

	/**
	 * Test feedzy_scrape_image method with single quotes.
	 */
	public function test_feedzy_scrape_image_single_quotes() {
		$img_html = "<img src='https://example.com/image.jpg' alt='Test Image'>";
		
		$result = $this->feedzy_abstract->feedzy_scrape_image($img_html);
		
		$this->assertEquals('https://example.com/image.jpg', $result);
	}

	/**
	 * Test feedzy_scrape_image method with no quotes.
	 */
	public function test_feedzy_scrape_image_no_quotes() {
		$img_html = '<img src=https://example.com/image.jpg>';
		
		$result = $this->feedzy_abstract->feedzy_scrape_image($img_html);
		
		$this->assertEquals('https://example.com/image.jpg', $result);
	}

	/**
	 * Test feedzy_scrape_image method with spaces.
	 */
	public function test_feedzy_scrape_image_with_spaces() {
		$img_html = '<  img   src = "https://example.com/image.jpg"  >';
		
		$result = $this->feedzy_abstract->feedzy_scrape_image($img_html);
		
		$this->assertEquals('https://example.com/image.jpg', $result);
	}

	/**
	 * Test feedzy_scrape_image method with invalid HTML.
	 */
	public function test_feedzy_scrape_image_invalid_html() {
		$img_html = '<div>Not an image</div>';
		$default_link = 'https://default.com/image.jpg';
		
		$result = $this->feedzy_abstract->feedzy_scrape_image($img_html, $default_link);
		
		$this->assertEquals($default_link, $result);
	}

	/**
	 * Test is_image_url method with valid image URLs.
	 */
	public function test_is_image_url_valid_urls() {
		$valid_urls = array(
			'https://example.com/image.jpg',
			'https://example.com/image.jpeg',
			'https://example.com/image.png',
			'https://example.com/image.gif',
			'https://example.com/image.webp',
			'https://example.com/image.svg',
			'https://example.com/image.JPG',
			'https://example.com/path/to/image.PNG',
		);
		
		foreach ($valid_urls as $url) {
			$this->assertTrue($this->feedzy_abstract->is_image_url($url), "Failed for URL: $url");
		}
	}

	/**
	 * Test is_image_url method with invalid URLs.
	 */
	public function test_is_image_url_invalid_urls() {
		$invalid_urls = array(
			'https://example.com/document.pdf',
			'https://example.com/video.mp4',
			'https://example.com/no-extension',
			'https://example.com/',
			'not-a-url',
			'',
			null,
			array('not', 'a', 'string'),
		);
		
		foreach ($invalid_urls as $url) {
			$this->assertFalse($this->feedzy_abstract->is_image_url($url), "Failed for URL: " . print_r($url, true));
		}
	}

	/**
	 * Test extract_image_from_enclosure for direct testing.
	 */
	public function test_extract_image_from_enclosure_with_media_thumbnail() {
		// Create a SimplePie feed with media:thumbnail
		$feed = new SimplePie();
		$feed->set_raw_data('<?xml version="1.0" encoding="UTF-8"?>
			<rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/">
				<channel>
					<title>Test Feed</title>
					<item>
						<title>Test Item</title>
						<media:thumbnail url="https://example.com/thumb.jpg" />
					</item>
				</channel>
			</rss>');
		$feed->init();
		
		$items = $feed->get_items();
		$item = $items[0];
		$enclosures = $item->get_enclosures();
		
		if (!empty($enclosures)) {
			$result = $this->feedzy_abstract->extract_image_from_enclosure($enclosures[0]);
			$this->assertEquals('https://example.com/thumb.jpg', $result);
		}
	}

	/**
     * Test feedzy_image_encode method with regular image URLs.
     */
    public function test_feedzy_image_encode_regular_urls() {
        $test_cases = array(
            // [input, expected]
            ['https://example.com/image.jpg', 'https://example.com/image.jpg'],
            ['https://example.com/simple-image.png', 'https://example.com/simple-image.png'],
            ['not-a-valid-url', 'http://not-a-valid-url'], // esc_url adds http://
            ['', ''] // Empty URL
        );
        
        foreach ($test_cases as [$input, $expected]) {
            $result = $this->feedzy_abstract->feedzy_image_encode($input);
            $this->assertEquals($expected, $result, "Failed for URL: $input");
        }
    }

    /**
     * Test feedzy_image_encode method with query parameter extraction.
     */
    public function test_feedzy_image_encode_query_parameter_extraction() {
        $test_cases = array(
            // [input_url, expected_result]
            ['https://example.com/proxy?url=https://cdn.example.com/image.jpg&width=300', 'https://cdn.example.com/image.jpg'],
            ['https://proxy.example.com/image?src=https://secure.example.com/photo.png', 'https://secure.example.com/photo.png'],
            ['https://example.com/proxy?url=http://legacy.example.com/photo.gif', 'http://legacy.example.com/photo.gif'],
            ['https://example.com/proxy?callback=jsonp&url=https://cdn.example.com/uploads/2023/image.jpg&format=json', 'https://cdn.example.com/uploads/2023/image.jpg'],
        );
        
        foreach ($test_cases as [$input, $expected]) {
            $result = $this->feedzy_abstract->feedzy_image_encode($input);
            $this->assertEquals($expected, $result, "Failed for input: $input");
        }
    }

    /**
     * Test feedzy_image_encode method with various image extensions.
     */
    public function test_feedzy_image_encode_image_extensions() {
        $extensions = ['jpeg', 'PNG', 'webp', 'WEBP', 'avif', 'AVIF', 'gif', 'GIF'];
        
        foreach ($extensions as $ext) {
            $url = "https://example.com/proxy?url=https://cdn.example.com/image.$ext";
            $expected = "https://cdn.example.com/image.$ext";
            
            $result = $this->feedzy_abstract->feedzy_image_encode($url);
            $this->assertEquals($expected, $result, "Failed for extension: $ext");
        }
    }

    /**
     * Test feedzy_image_encode method with non-image and edge cases.
     */
    public function test_feedzy_image_encode_edge_cases() {
        $test_cases = array(
            // Non-image URL in query - should return original (with & escaped)
            ['https://example.com/proxy?url=https://example.com/document.pdf&width=300', 'https://example.com/proxy?url=https://example.com/document.pdf&#038;width=300'],
            // URL with image separated by spaces (more realistic test case)
            ['https://example.com/proxy?description=Check this image: https://example.com/image.jpg out', 'https://example.com/image.jpg'],
            // Invalid image format in query (with & escaped)
            ['https://example.com/proxy?url=https://example.com/image&format=jpg', 'https://example.com/proxy?url=https://example.com/image&#038;format=jpg'],
            // URL with special characters - this should extract the image
            ['https://example.com/proxy?url=https://example.com/images/file%20name.jpg', 'https://example.com/images/file%20name.jpg'],
        );
        
        foreach ($test_cases as [$input, $expected]) {
            $result = $this->feedzy_abstract->feedzy_image_encode($input);
            $this->assertEquals($expected, $result, "Failed for input: $input");
        }
    }

	/**
	 * Build a SimplePie item that has no image anywhere (enclosure, media, content, description).
	 */
	private function get_imageless_item() {
		$feed = new SimplePie();
		$feed->set_raw_data('<?xml version="1.0" encoding="UTF-8"?>
			<rss version="2.0">
				<channel>
					<title>Test Feed</title>
					<item>
						<title>Item without image</title>
						<link>https://example.com/article</link>
						<description>Plain text, no image tag.</description>
					</item>
				</channel>
			</rss>');
		$feed->init();
		$items = $feed->get_items();
		return $items[0];
	}

	/**
	 * During an import job the bundled default image (feedzy.svg) must NOT be used as
	 * the item image: WordPress rejects SVG uploads, causing Media Library errors.
	 * See https://github.com/Codeinwp/feedzy-rss-feeds/issues/1277.
	 */
	public function test_feedzy_retrieve_image_import_job_skips_default_image() {
		$sc = array(
			'feeds'    => 'https://example.com/feed',
			'default'  => '',
			'__jobID'  => 42,
		);

		$result = $this->feedzy_abstract->feedzy_retrieve_image( $this->get_imageless_item(), $sc );

		$this->assertSame( '', $result, 'Import jobs must not fall back to the bundled default image' );
	}

	/**
	 * Display contexts (shortcode/block rendering, no __jobID) keep the default image
	 * fallback, where the bundled SVG is fine inside an <img> tag.
	 */
	public function test_feedzy_retrieve_image_display_keeps_default_image() {
		$sc = array(
			'feeds'   => 'https://example.com/feed',
			'default' => '',
		);

		$result = $this->feedzy_abstract->feedzy_retrieve_image( $this->get_imageless_item(), $sc );

		$this->assertSame( FEEDZY_ABSURL . 'img/feedzy.svg', $result, 'Display contexts must keep the default image fallback' );
	}

	/**
	 * The import-job guard must only suppress the fallback, never a real item image.
	 */
	public function test_feedzy_retrieve_image_import_job_keeps_real_item_image() {
		$feed = new SimplePie();
		$feed->set_raw_data('<?xml version="1.0" encoding="UTF-8"?>
			<rss version="2.0">
				<channel>
					<title>Test Feed</title>
					<item>
						<title>Item with image</title>
						<enclosure url="https://example.com/real-image.jpg" type="image/jpeg" />
					</item>
				</channel>
			</rss>');
		$feed->init();
		$items = $feed->get_items();

		$sc = array(
			'feeds'    => 'https://example.com/feed',
			'default'  => '',
			'__jobID'  => 42,
		);

		$result = $this->feedzy_abstract->feedzy_retrieve_image( $items[0], $sc );

		$this->assertSame( 'https://example.com/real-image.jpg', $result, 'Import jobs must still use the real item image' );
	}
	/**
	 * Calls the private is_valid_feed_url() method via reflection.
	 *
	 * @param string $url The URL to validate.
	 *
	 * @return bool
	 */
	private function invoke_is_valid_feed_url( $url ) {
		$reflector = new ReflectionClass( $this->feedzy_abstract );
		$method    = $reflector->getMethod( 'is_valid_feed_url' );
		$method->setAccessible( true );

		return $method->invoke( $this->feedzy_abstract, $url );
	}

	/**
	 * Test is_valid_feed_url method with feed URLs containing HTTP Basic Auth credentials.
	 */
	public function test_is_valid_feed_url_with_basic_auth_credentials() {
		$this->assertTrue( $this->invoke_is_valid_feed_url( 'https://username:password@example.com/feed.xml' ) );
		$this->assertTrue( $this->invoke_is_valid_feed_url( 'https://username:password@example.com:8080/feed.xml' ) );
		$this->assertTrue( $this->invoke_is_valid_feed_url( 'http://user:pass@example.com/feed.xml?a=1#frag' ) );
	}

	/**
	 * Test is_valid_feed_url method still accepts plain feed URLs without credentials.
	 */
	public function test_is_valid_feed_url_without_credentials() {
		$this->assertTrue( $this->invoke_is_valid_feed_url( 'https://example.com/feed.xml' ) );
	}

	/**
	 * Test is_valid_feed_url method still rejects local/private hosts even when credentials are present,
	 * so SSRF protections keep working for authenticated URLs too.
	 */
	public function test_is_valid_feed_url_rejects_local_host_with_credentials() {
		$this->assertFalse( $this->invoke_is_valid_feed_url( 'https://username:password@127.0.0.1/feed.xml' ) );
		$this->assertFalse( $this->invoke_is_valid_feed_url( 'https://username:password@10.0.0.5/feed.xml' ) );
	}

	/**
	 * Test is_valid_feed_url method still rejects local/private hosts without credentials (baseline SSRF check).
	 */
	public function test_is_valid_feed_url_rejects_local_host_without_credentials() {
		$this->assertFalse( $this->invoke_is_valid_feed_url( 'https://127.0.0.1/feed.xml' ) );
	}

	/**
	 * Test is_valid_feed_url method with edge case inputs.
	 */
	public function test_is_valid_feed_url_edge_cases() {
		$this->assertFalse( $this->invoke_is_valid_feed_url( '' ) );
		$this->assertFalse( $this->invoke_is_valid_feed_url( 'not-a-url' ) );
	}

	/**
	 * Test that an "@" in the URL path (not userinfo) is left alone and doesn't affect validation.
	 */
	public function test_is_valid_feed_url_with_at_symbol_in_path() {
		$this->assertTrue( $this->invoke_is_valid_feed_url( 'https://example.com/feed@2x.xml' ) );
	}

	/**
	 * Test normalize_urls() preserves a single feed source URL with HTTP Basic Auth credentials intact.
	 * Regression test: normalize_urls() previously discarded authenticated feed URLs because
	 * wp_http_validate_url() unconditionally rejects any URL containing a user:pass@ userinfo component.
	 */
	public function test_normalize_urls_preserves_basic_auth_credentials() {
		$url    = 'https://username:password@example.com/feed.xml';
		$result = $this->feedzy_abstract->normalize_urls( $url );

		$this->assertEquals( $url, $result );
	}

	/**
	 * Test normalize_urls() preserves credentials for an array of feed source URLs.
	 */
	public function test_normalize_urls_preserves_basic_auth_credentials_in_array() {
		$authenticated_url = 'https://username:password@example.com/feed.xml';
		$plain_url         = 'https://example.org/other-feed.xml';
		$result            = $this->feedzy_abstract->normalize_urls( $authenticated_url . ',' . $plain_url );

		$this->assertIsArray( $result );
		$this->assertContains( $authenticated_url, $result );
		$this->assertContains( $plain_url, $result );
	}

	/**
	 * Test normalize_urls() still rejects an authenticated URL pointing at a local/private host.
	 */
	public function test_normalize_urls_rejects_local_host_with_basic_auth_credentials() {
		$result = $this->feedzy_abstract->normalize_urls( 'https://username:password@127.0.0.1/feed.xml' );

		$this->assertEquals( '', $result );
	}


	/**
	 * A feed item with one entry, optionally carrying a media thumbnail.
	 *
	 * @param string $thumbnail Thumbnail URL, or '' for none.
	 *
	 * @return SimplePie_Item|\SimplePie\Item
	 */
	private function item_with_thumbnail( string $thumbnail ) {
		$media = '' === $thumbnail ? '' : '<media:thumbnail url="' . $thumbnail . '" />';
		$feed  = new SimplePie();
		$feed->set_raw_data(
			'<?xml version="1.0" encoding="UTF-8"?>
			<rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/">
				<channel>
					<title>Test Feed</title>
					<item><title>Test Item</title><description>Test description.</description>' . $media . '</item>
				</channel>
			</rss>'
		);
		$feed->init();

		return $feed->get_items()[0];
	}

	/**
	 * Render the thumbnail of an item for a shortcode, recording the feed URLs the default image filter receives.
	 *
	 * @param SimplePie_Item|\SimplePie\Item $item Feed item.
	 *
	 * @return array{thumbnail: string, feed_urls: list<string|string[]>}
	 */
	private function render_thumbnail( $item ): array {
		$feed_urls = array();
		$normalize = function ( $feeds ) use ( &$feed_urls ) {
			$feed_urls[] = $feeds;
			return $feeds;
		};
		add_filter( 'feedzy_get_feed_url', $normalize, 99 );

		$thumbnail = $this->feedzy_abstract->feedzy_retrieve_image(
			$item,
			array(
				'feeds'   => 'https://93.184.216.34/feed',
				'default' => '',
			)
		);
		remove_filter( 'feedzy_get_feed_url', $normalize, 99 );

		return array(
			'thumbnail' => $thumbnail,
			'feed_urls' => $feed_urls,
		);
	}

	/**
	 * Test an item with its own image does not validate the shortcode's feed URLs, which costs a DNS lookup each.
	 */
	public function test_feedzy_retrieve_image_with_item_image_skips_feed_url_normalization(): void {
		$result = $this->render_thumbnail( $this->item_with_thumbnail( 'https://example.com/thumb.jpg' ) );

		$this->assertSame( 'https://example.com/thumb.jpg', $result['thumbnail'] );
		$this->assertSame( array(), $result['feed_urls'] );
	}

	/**
	 * Test an item without an image still gets the default image for the shortcode's normalized feed URLs.
	 */
	public function test_feedzy_retrieve_image_without_item_image_normalizes_feed_urls(): void {
		$result = $this->render_thumbnail( $this->item_with_thumbnail( '' ) );

		$this->assertCount( 1, $result['feed_urls'] );
	}

	/**
	 * A host name that never resolves, so DNS validation always rejects it.
	 */
	const UNRESOLVABLE_FEED = 'https://feedzy-host.invalid/feed';

	/**
	 * Test feed URL normalization starts no host name lookup once the page view's fetch budget is spent.
	 */
	public function test_normalize_urls_skips_host_lookup_once_page_budget_spent(): void {
		add_filter( 'feedzy_feed_fetch_time_budget', '__return_zero' );

		$this->assertSame( self::UNRESOLVABLE_FEED, $this->feedzy_abstract->normalize_urls( self::UNRESOLVABLE_FEED ) );
	}

	/**
	 * Test the default image fallback starts no host name lookup once the page view's fetch budget is spent.
	 */
	public function test_feedzy_retrieve_image_skips_host_lookup_once_page_budget_spent(): void {
		add_filter( 'feedzy_feed_fetch_time_budget', '__return_zero' );
		$feed_urls = '';
		$record    = function ( $image, $urls ) use ( &$feed_urls ) {
			$feed_urls = $urls;
			return $image;
		};
		add_filter( 'feedzy_default_image', $record, 99, 2 );

		$this->feedzy_abstract->feedzy_retrieve_image(
			$this->item_with_thumbnail( '' ),
			array(
				'feeds'   => self::UNRESOLVABLE_FEED,
				'default' => '',
			)
		);
		remove_filter( 'feedzy_default_image', $record, 99 );

		$this->assertSame( self::UNRESOLVABLE_FEED, $feed_urls );
	}

	/**
	 * Test feed URL normalization still validates host names while the page view has budget left.
	 */
	public function test_normalize_urls_validates_host_while_page_budget_left(): void {
		$this->assertSame( '', $this->feedzy_abstract->normalize_urls( self::UNRESOLVABLE_FEED ) );
	}

	/**
	 * Test an import still validates feed host names, since imports have no page-view budget.
	 */
	public function test_normalize_urls_validates_host_on_import(): void {
		add_filter( 'feedzy_feed_fetch_time_budget', '__return_zero' );
		add_filter( 'wp_doing_cron', '__return_true' );

		$this->assertSame( '', $this->feedzy_abstract->normalize_urls( self::UNRESOLVABLE_FEED ) );
	}

	/**
	 * Test an unsafe port is still rejected once the page view's fetch budget is spent and no lookup is made.
	 */
	public function test_normalize_urls_rejects_unsafe_port_once_page_budget_spent(): void {
		add_filter( 'feedzy_feed_fetch_time_budget', '__return_zero' );

		$this->assertSame( '', $this->feedzy_abstract->normalize_urls( 'http://feedzy-host.invalid:21/feed' ) );
	}

	/**
	 * Test a safe port is kept once the page view's fetch budget is spent.
	 */
	public function test_normalize_urls_keeps_safe_port_once_page_budget_spent(): void {
		add_filter( 'feedzy_feed_fetch_time_budget', '__return_zero' );

		$this->assertSame( 'http://feedzy-host.invalid:8080/feed', $this->feedzy_abstract->normalize_urls( 'http://feedzy-host.invalid:8080/feed' ) );
	}
}
