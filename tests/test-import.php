<?php
/**
 * WordPress unit test plugin.
 *
 * @package     feedzy-rss-feeds-pro
 * @subpackage  Tests
 * @copyright   Copyright (c) 2017, Bogdan Preda
 * @license     http://opensource.org/licenses/gpl-2.0.php GNU Public License
 * @since       1.2.0
 */
class Test_Feedzy_Import extends WP_UnitTestCase {

	private $import_limit = 1;

	private $original_dates = array();

	/**
	 * Sets up the test methods.
	 */
	public function setUp(): void {
		parent::setUp();
		 // avoids error - readfile(/src/wp-includes/js/wp-emoji-loader.js): failed to open stream: No such file or directory
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	}

	/**
	 * Stops a failed feed URL filter before the import tries to read feed data.
	 */
	public function test_import_stops_when_feed_url_filter_returns_error() {
		$owner_id  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$import_id = $this->create_import( $owner_id );

		update_post_meta( $import_id, 'source', 'https://example.com/feed' );
		update_post_meta( $import_id, 'import_post_title', '[#item_title]' );
		update_post_meta( $import_id, 'import_post_content', '[#item_content]' );

		$feed_error = function () {
			return new WP_Error( 'feedzy_test_error', 'The feed is unavailable.' );
		};
		add_filter( 'feedzy_import_feed_url', $feed_error );

		$import = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', '1.2.0' );
		$method = new ReflectionMethod( $import, 'run_job_logic' );
		$method->setAccessible( true );
		$result = $method->invoke( $import, get_post( $import_id ), 1 );

		remove_filter( 'feedzy_import_feed_url', $feed_error );

		$this->assertSame( 0, $result );
		$this->assertSame( '0', get_post_meta( $import_id, 'imported_items_count', true ) );
		$this->assertNotEmpty( get_post_meta( $import_id, 'import_errors', true ) );
	}

	/**
	 * Test method to check Feedzy Imports
	 *
	 * @requires PHP 5.4
	 * @test
	 * @since   1.2.0
	 * @access  public
	 * @dataProvider importDataProvider
	 */
	public function test_feedzy_imports( $random_name1, $random_name2, $urls, $magic_tags = '[#item_content]', $use_filter = false, $type = 'post', $check_duplicate = false ) {
		do_action( 'init' );

		$num_items = $this->import_limit;
		$user_id       = $this->factory->user->create(
			array(
				'role' => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		$p = $this->factory->post->create_and_get(
			array(
				'post_title'  => $random_name1,
				'post_type'   => 'feedzy_categories',
				'post_author' => $user_id,
			)
		);

		$category_id    = wp_create_category( 'some name' );

		$_POST['id']                             = $p->ID;
		$_POST['post_type']                      = 'feedzy_categories';
		$_POST['feedzy_category_feed']           = $urls;
		$_POST['feedzy_category_meta_noncename'] = wp_create_nonce( FEEDZY_BASEFILE );

		// Test Create Feedzy Category
		do_action( 'save_post', $p->ID, $p );
		$post = get_post( $p->ID );
		$slug = $post->post_name;

		$user_id       = $this->factory->user->create(
			array(
				'role' => 'administrator',
			)
		);
		wp_set_current_user( $user_id );
		$p = $this->factory->post->create_and_get(
			array(
				'post_title'  => $random_name2,
				'post_type'   => 'feedzy_imports',
				'post_author' => $user_id,
			)
		);

		$_POST['feedzy_category_meta_noncename']    = wp_create_nonce( FEEDZY_BASEFILE );
		$_POST['feedzy_post_nonce']                 = wp_create_nonce( 'feedzy_post_nonce' );
		$_POST['post_type']                      = 'feedzy_imports';
		$_POST['feedzy_meta_data']['source']                           = $slug;
		$_POST['feedzy_meta_data']['import_post_type']                 = $type;
		$_POST['feedzy_meta_data']['import_post_term']                 = 'category_' . $category_id;
		$_POST['feedzy_meta_data']['import_post_status']               = 'publish';
		$_POST['feedzy_meta_data']['inc_key']                          = '';
		$_POST['feedzy_meta_data']['exc_key']                          = '';
		$_POST['feedzy_meta_data']['import_post_title']                = '[#item_title]';
		$_POST['feedzy_meta_data']['import_post_date']                 = '[#item_date]';
		$_POST['feedzy_meta_data']['import_post_content']              = "{$magic_tags}";
		$_POST['feedzy_meta_data']['import_post_featured_img']         = '[#item_image]';
		$_POST['feedzy_meta_data']['import_feed_limit']         = $num_items;
		$_POST['custom_vars_key']                                    = array();
		$_POST['custom_vars_value']                                  = array();

		if ( $check_duplicate ) {
			$_POST['feedzy_meta_data']['import_remove_duplicates'] = 'yes';
			$_POST['feedzy_meta_data']['mark_duplicate_tag']       = '[#item_author]';
		}

		do_action( 'save_post_feedzy_imports', $p->ID, $p );
		$this->assertEquals( $p->post_title, $random_name2 );
		$this->assertEquals( $p->post_type, 'feedzy_imports' );

		$import_post_type     = get_post_meta( $p->ID, 'import_post_type', true );
		$import_post_term     = get_post_meta( $p->ID, 'import_post_term', true );
		$import_post_status   = get_post_meta( $p->ID, 'import_post_status', true );
		$source               = get_post_meta( $p->ID, 'source', true );
		$inc_key              = get_post_meta( $p->ID, 'inc_key', true );
		$exc_key              = get_post_meta( $p->ID, 'exc_key', true );
		$import_title         = get_post_meta( $p->ID, 'import_post_title', true );
		$import_date          = get_post_meta( $p->ID, 'import_post_date', true );
		$import_content       = get_post_meta( $p->ID, 'import_post_content', true );
		$import_featured_img  = get_post_meta( $p->ID, 'import_post_featured_img', true );
		$import_custom_fields = get_post_meta( $p->ID, 'imports_custom_fields', true );
		$import_feed_limit    = get_post_meta( $p->ID, 'import_feed_limit', true );

		// The import_post_content goes through escape_html_to_tag() which converts HTML tags to JSON format
		$expected_content = escape_html_to_tag( $magic_tags );

		if ( $check_duplicate ) {
			$remove_duplicates  = get_post_meta( $p->ID, 'import_remove_duplicates', true );
			$mark_duplicate_tag = get_post_meta( $p->ID, 'mark_duplicate_tag', true );
		}

		$this->assertEquals( $type, $import_post_type );
		$this->assertEquals( 'category_' . $category_id, $import_post_term );
		$this->assertEquals( 'publish', $import_post_status );
		$this->assertEquals( $slug, $source );
		$this->assertEquals( '', $inc_key );
		$this->assertEquals( '', $exc_key );
		$this->assertEquals( '[#item_title]', $import_title );
		$this->assertEquals( '[#item_date]', $import_date );
		$this->assertEquals( $expected_content, $import_content );
		$this->assertEquals( '[#item_image]', $import_featured_img );
		$this->assertEquals( '', $import_custom_fields );
		$this->assertEquals( $num_items, $import_feed_limit );

		if ( $check_duplicate ) {
			$this->assertEquals( 'yes', $remove_duplicates );
			$this->assertEquals( '[#item_author]', $mark_duplicate_tag );
		}

		$feed_src = str_replace( PHP_EOL, '', $urls );

		// Do Cron
		$options = array(
			// Import Job ID.
			'__jobID'        => $p->ID,
			'feeds'          => $source,
			// comma separated feeds url
			'max'            => $import_feed_limit,
			// number of feeds items (0 for unlimited)
			'feed_title'     => 'no',
			// display feed title yes/no
			'target'         => '_blank',
			// _blank, _self
			'title'          => '',
			// strip title after X char
			'meta'           => 'yes',
			// yes, no
			'summary'        => 'yes',
			// strip title
			'summarylength'  => '',
			// strip summary after X char
			'thumb'          => 'auto',
			// yes, no, auto
			'default'        => '',
			// default thumb URL if no image found (only if thumb is set to yes or auto)
			'size'           => '250',
			// thumbs pixel size
			'keywords_title' => $inc_key,
			'keywords_ban'   => $exc_key,
			'columns'        => 1,
			'offset'        => 0,
			'multiple_meta'        => 'no',
		);

		$expected_created_posts = $num_items;

		if ( 'title' === $use_filter ) {
			$expected_created_posts = 0;
			add_filter(
				'feedzy_insert_post_args', function( $args ) {
					$args['post_title'] = '';
					return $args;
				}, 10, 1
			);
		} elseif ( $use_filter ) {
			$expected_created_posts = 0;
			add_filter(
				'feedzy_insert_post_args', function( $args ) {
					// empty title and content
					$args['post_title'] = '';
					$args['post_content'] = '';
					return $args;
				}, 10, 1
			);
		}

		$admin = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', '1.2.0' );
		$test = $admin->get_job_feed( $options, $import_content );
		$this->assertGreaterThan( 0, count( $test ), sprintf( 'Problematic URLs: %s', print_r( $urls, true ) ) );

		do_action( 'feedzy_cron', '1' );

		/**
		 * We bail for non post types as the subsequent tests might not apply.
		 */
		if ( $type !== 'post' ) {
			return;
		}

		$created = get_posts(
			array(
				'numberposts' => $num_items,
				'orderby' => 'date',
				'order' => 'DESC',
				'post_status' => 'publish',
			)
		);

		$this->assertEquals( $expected_created_posts, count( $created ) );

		// stop tests if the number of posts created (as expected) was 0.
		if ( $expected_created_posts === 0 ) {
			return;
		}

		// get categories of the post
		$categories = wp_get_post_categories(
			$created[0]->ID,
			array(
				'fields'  => 'ids',
			)
		);
		$this->assertEquals( $test[0]['item_url_title'], $created[0]->post_title );
		$this->assertEquals( 'post', $created[0]->post_type );
		$this->assertStringNotContainsString( '[#item_full_content]', $created[0]->post_content );
		$item_content   = ! empty( $test[0]['item_content'] ) ? $test[0]['item_content'] : $test[0]['item_description'];
		if ( '[#item_categories]' === $magic_tags ) {
			$item_content   = ! empty( $test[0]['item_categories'] ) ? $test[0]['item_categories'] : '';
			$this->assertArrayNotHasKey( 'item_full_content', $test[0] );
			$this->assertEquals( strip_tags( $item_content ), strip_tags( $created[0]->post_content ) );
			if ( strpos( $created[0]->post_content, 'Infrastructure (Public Works)' ) !== false ) {
				$this->assertStringContainsString( 'Infrastructure (Public Works)', $created[0]->post_content );
			}
			if ( strpos( $created[0]->post_content, 'Newark Watershed Conservation and Development Corp' ) !== false ) {
				$this->assertStringContainsString( 'Newark Watershed Conservation and Development Corp', $created[0]->post_content );
			}
		} else {
			$this->assertArrayNotHasKey( 'item_full_content', $test[0] );
			$this->assertEquals( strip_tags( $item_content ), strip_tags( $created[0]->post_content ) );
		}

		$this->assertEquals( 1, count( $categories ) );
		$this->assertEquals( $category_id, $categories[0] );
		$this->assertEquals( 1, get_post_meta( $created[0]->ID, 'feedzy', true ) );
		$this->assertNotEmpty( get_post_meta( $created[0]->ID, 'feedzy_item_url', true ) );

		// Check found duplicates items.
		if ( $check_duplicate ) {
			$this->assertNotEmpty( get_post_meta( $created[0]->ID, 'feedzy_mark_duplicate', true ) );
		}

		// Check Post Delete
		$this->assertNotEquals( false, wp_delete_post( $p->ID ) );
		return $created[0];
	}


	/**
	 * Test canonical URLs.
	 *
	 * @requires PHP 5.4
	 * @test
	 * @depends test_feedzy_imports
	 * @access public
	 */
	public function test_canonical_url( $post ) {
		if ( ! $post ) {
			// we should not need this but because the depends annotation is not working, this is a workaround.
			$post = $this->test_feedzy_imports( $this->get_rand_name(), $this->get_rand_name(), $this->get_two_rand_feeds(), '[#item_content]' );
		}

		// switch off canonical urls.
		$settings = get_option( 'feedzy-settings' );
		update_option( 'feedzy-settings', $settings );

		$url    = get_permalink( $post->ID );
		$item_url = get_post_meta( $post->ID, 'feedzy_item_url', true );
		$links = $this->parse_html( $url, array( 'link' ) );
		$canonical_url = null;
		foreach ( $links as $link ) {
			if ( 'canonical' === $link['rel'] ) {
				$canonical_url = $link['href'];
				break;
			}
		}
		$this->assertNotEquals( $item_url, $canonical_url, 'Canonical URLs are equal' );

		// switch on canonical urls.
		$settings = get_option( 'feedzy-settings' );
		$settings['canonical'] = 1;
		update_option( 'feedzy-settings', $settings );

		$url    = get_permalink( $post->ID );
		$item_url = get_post_meta( $post->ID, 'feedzy_item_url', true );
		$links = $this->parse_html( $url, array( 'link' ) );
		$canonical_url = null;
		foreach ( $links as $link ) {
			if ( 'canonical' === $link['rel'] ) {
				$canonical_url = $link['href'];
				break;
			}
		}
		$this->assertEquals( $item_url, htmlspecialchars( $canonical_url ), 'Canonical URLs are not equal' );

	}

	/**
	 * Test that an item whose processed title ends up empty is skipped (#1330).
	 *
	 * The content stays populated, so WordPress itself would happily create an
	 * untitled post; the importer has to reject the item on its own.
	 */
	public function test_import_skips_item_with_empty_title_1330() {
		$this->test_feedzy_imports( $this->get_rand_name(), $this->get_rand_name(), $this->get_two_rand_feeds(), '[#item_content]', 'title' );

		$created = get_posts(
			array(
				'numberposts' => -1,
				'post_type'   => 'post',
				'post_status' => 'any',
			)
		);
		$this->assertCount( 0, $created );
	}

	/**
	 * Test the attachment import works and the mime type is correct.
	 */
	public function test_attachement_import() {
		$this->test_feedzy_imports( $this->get_rand_name(), $this->get_rand_name(), $this->get_two_rand_feeds(), '[#item_content]', false, 'attachment' );
		$args = array(
			'post_type' =>'attachment',
			'numberposts' => -1,
			'orderby' => 'date',
			'order' => 'DESC',
		);
		$attachments = get_posts($args);
		$this->assertEquals( $this->import_limit, count( $attachments ) );

		$this->assertTrue( isset( $attachments[0]->post_mime_type ) );
		$this->assertTrue( $attachments[0]->post_mime_type === 'image/jpeg' );
	}

	/**
	 * Utility method to capture feed dates before import.
	 *
	 * @param array $feed_items The feed items.
	 * @param array $options The options.
	 * @param mixed $feed The feed.
	 * @param string $feedURL The feed URL.
	 * @param int $sizes The sizes.
	 *
	 * @return array
	 */
	public function mock_feed_dates( $feed_items, $options, $feed, $feedURL, $sizes ) {
		$formated_date = date( 'Y-m-d H:i:s', $feed_items[0]['item_date'] );
		$this->original_dates[] = $formated_date;
		return $feed_items;
	}

	/**
	 * Test date import with UTC zero.
	 */
	public function test_date_import_with_utc_zero() {
		update_option( 'gmt_offset', 0 ); // ensure UTC is 0

		add_filter( 'feedzy_get_feed_array', [ $this, 'mock_feed_dates' ], 10, 5 );

		$post = $this->test_feedzy_imports( $this->get_rand_name(), $this->get_rand_name(), $this->get_two_rand_feeds(), '[#item_content]', false, 'post' );

		$imported_date = $post->post_date;

		// check if the date is in the original dates
		$this->assertTrue( in_array( $imported_date, $this->original_dates, true ) );

		remove_filter( 'feedzy_get_feed_array', [ $this, 'mock_feed_dates' ], 10, 5 );
	}

	/**
	 * Test date import with UTC +2.
	 */
	public function test_date_import_with_utc_plus_two() {
		update_option( 'gmt_offset', 2 ); // ensure UTC is +2

		add_filter( 'feedzy_get_feed_array', [ $this, 'mock_feed_dates' ], 10, 5 );

		$post = $this->test_feedzy_imports( $this->get_rand_name(), $this->get_rand_name(), $this->get_two_rand_feeds(), '[#item_content]', false, 'post' );

		$imported_date = $post->post_date;

		// check if the date is not in the original dates
		$this->assertTrue( ! in_array( $imported_date, $this->original_dates, true ) );

		// shift original dates by 2 hours
		$shifted_dates = array_map(
			function( $date ) {
				return date( 'Y-m-d H:i:s', strtotime( $date . ' +2 hours' ) );
			},
			$this->original_dates
		);

		// check if the imported date is in the shifted dates
		$this->assertTrue( in_array( $imported_date, $shifted_dates, true ) );

		remove_filter( 'feedzy_get_feed_array', [ $this, 'mock_feed_dates' ], 10, 5 );
		update_option( 'gmt_offset', 0 ); // reset UTC
	}

	/**
	 * Test check duplicate.
	 */
	public function test_check_duplicate() {
		define( 'FEEDZY_PRO_ABSPATH', '' );
		add_filter(
			'product_feedzy_license_status',
			function () {
				return 'valid';
			},
			99
		);

		$post = $this->test_feedzy_imports( $this->get_rand_name(), $this->get_rand_name(), $this->get_two_rand_feeds(), '[#item_content]', false, 'post', true );

		$this->assertNotEmpty( $post );
	}

	/**
	 * Utility method to generate a random 5 char string.
	 *
	 * @since   1.2.0
	 * @access  private
	 * @return string
	 */
	private function get_rand_name() {
		$characters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
		$result     = '';
		for ( $i = 0; $i < 5; $i ++ ) {
			$result .= $characters[ mt_rand( 0, 61 ) ];
		}

		return $result;
	}

	/**
	 * Utility method to generate a random feed urls.
	 *
	 * @since   1.2.0
	 * @access  private
	 * @return string
	 */
	private function get_two_rand_feeds() {
		return 'http://s3.amazonaws.com/verti-utils/sample-feed-import.xml';
	}

	/**
	 * Provide the data for testing
	 *
	 * @access public
	 */
	public function importDataProvider() {
		return array(
			array(
				$this->get_rand_name(),
				$this->get_rand_name(),
				$this->get_two_rand_feeds(),
				'<span></span>[#item_content]',
			),
			array(
				$this->get_rand_name(),
				$this->get_rand_name(),
				$this->get_two_rand_feeds(),
				'[#item_categories]',
			),
			array(
				$this->get_rand_name(),
				$this->get_rand_name(),
				$this->get_two_rand_feeds(),
				'<span></span>[#item_content]',
				true,
			),
		);
	}

	/**
	 * Rejects a non-owner Author from changing another user's import status via `import_status` AJAX.
	 */
	public function test_import_status_ajax_denies_non_owner_author() {
		$owner_id  = $this->factory->user->create( array( 'role' => 'editor' ) );
		$author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id = $this->create_import( $owner_id );

		wp_set_current_user( $author_id );
		$response = $this->do_feedzy_ajax(
			array(
				'_action' => 'import_status',
				'id'      => $import_id,
				'status'  => 'false',
			)
		);

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'publish', get_post_status( $import_id ) );
	}

	/**
	 * Allows the owner of an import to change its status via `import_status` AJAX.
	 */
	public function test_import_status_ajax_allows_owner() {
		$owner_id  = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id = $this->create_import( $owner_id );

		wp_set_current_user( $owner_id );
		$response = $this->do_feedzy_ajax(
			array(
				'_action' => 'import_status',
				'id'      => $import_id,
				'status'  => 'false',
			)
		);

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'draft', get_post_status( $import_id ) );
	}

	/**
	 * An administrator can change the status of another user's import.
	 */
	public function test_import_status_ajax_allows_admin_on_others_import() {
		$owner_id  = $this->factory->user->create( array( 'role' => 'editor' ) );
		$admin_id  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$import_id = $this->create_import( $owner_id );

		wp_set_current_user( $admin_id );
		$response = $this->do_feedzy_ajax(
			array(
				'_action' => 'import_status',
				'id'      => $import_id,
				'status'  => 'false',
			)
		);

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'draft', get_post_status( $import_id ) );
	}

	/**
	 * Rejects a non-owner Author from running another user's import job, and leaves the
	 * job and its cron schedule untouched. This endpoint triggers the import itself, so a
	 * denied request must not run it or disturb its recurring schedule.
	 */
	public function test_run_now_ajax_denies_non_owner_author() {
		$owner_id  = $this->factory->user->create( array( 'role' => 'editor' ) );
		$author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id = $this->create_import( $owner_id );

		$cron_args = array( 100, $import_id );
		Feedzy_Rss_Feeds_Util_Scheduler::schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'feedzy_cron', $cron_args );
		$this->assertNotFalse( Feedzy_Rss_Feeds_Util_Scheduler::is_scheduled( 'feedzy_cron', $cron_args ) );

		wp_set_current_user( $author_id );
		$response = $this->do_feedzy_ajax(
			array(
				'_action' => 'run_now',
				'id'      => $import_id,
			)
		);

		$this->assertFalse( $response['success'] );
		$this->assertEmpty( get_post_meta( $import_id, 'last_run', true ) );
		$this->assertNotFalse( Feedzy_Rss_Feeds_Util_Scheduler::is_scheduled( 'feedzy_cron', $cron_args ) );
	}

	/**
	 * Rejects a non-owner Author from purging another user's import, leaving its metadata
	 * and any already-imported posts untouched. This is a destructive path, so the ownership
	 * check must hold independently of the status and clear-log checks.
	 */
	public function test_purge_ajax_denies_non_owner_author() {
		$owner_id  = $this->factory->user->create( array( 'role' => 'editor' ) );
		$author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id = $this->create_import( $owner_id );
		update_post_meta( $import_id, 'import_post_type', 'post' );
		update_post_meta( $import_id, 'last_run', time() );
		update_post_meta( $import_id, 'imported_items_hash', array( 'some-hash' ) );

		$imported_post_id = $this->factory->post->create( array( 'post_author' => $owner_id ) );
		update_post_meta( $imported_post_id, 'feedzy_job', $import_id );

		wp_set_current_user( $author_id );
		$response = $this->do_feedzy_ajax(
			array(
				'_action'            => 'purge',
				'id'                 => $import_id,
				'del_imported_posts' => 'true',
			)
		);

		$this->assertFalse( $response['success'] );
		$this->assertNotEmpty( get_post_meta( $import_id, 'last_run', true ) );
		$this->assertNotEmpty( get_post_meta( $import_id, 'imported_items_hash', true ) );
		$this->assertInstanceOf( 'WP_Post', get_post( $imported_post_id ) );
	}

	public function test_duplicate_removal_keeps_posts_the_job_owner_cannot_delete(): void {
		$admin_id  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id = $this->create_import( $author_id );
		$feed_url  = 'https://93.184.215.14/feedzy-fixture/duplicate-removal?test=' . wp_generate_uuid4();
		update_post_meta( $import_id, 'source', $feed_url );
		update_post_meta( $import_id, 'import_post_type', 'post' );
		update_post_meta( $import_id, 'import_post_title', '[#item_title]' );
		update_post_meta( $import_id, 'import_post_content', '[#item_content]' );
		update_post_meta( $import_id, 'import_remove_duplicates', 'yes' );

		$admin_post_id = $this->factory->post->create( array( 'post_author' => $admin_id ) );
		update_post_meta( $admin_post_id, 'feedzy_item_url', 'https://tests.example.com/alpha' );
		$author_post_id = $this->factory->post->create( array( 'post_author' => $author_id ) );
		update_post_meta( $author_post_id, 'feedzy_item_url', 'https://tests.example.com/beta' );

		$this->run_fixture_import( $import_id );

		$this->assertInstanceOf( WP_Post::class, get_post( $admin_post_id ) );
		$this->assertNull( get_post( $author_post_id ) );
		$alpha_copies = get_posts(
			array(
				'post_type'  => 'post',
				'fields'     => 'ids',
				'meta_key'   => 'feedzy_item_url',
				'meta_value' => 'https://tests.example.com/alpha',
			)
		);
		$this->assertSame( array( $admin_post_id ), $alpha_copies );
	}

	public function test_wizard_import_leaves_another_users_wizard_import_unchanged(): void {
		$admin_id  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id = $this->factory->post->create(
			array(
				'post_type'   => 'feedzy_imports',
				'post_title'  => 'Setup Wizard',
				'post_status' => 'publish',
				'post_author' => $admin_id,
			)
		);
		update_post_meta( $import_id, 'source', 'https://example.com/admin-feed' );
		update_option( 'feedzy_wizard_data', array( 'feed' => 'https://example.com/author-feed' ) );

		wp_set_current_user( $author_id );
		$response = $this->do_feedzy_ajax(
			array(
				'_action'     => 'wizard_import_feed',
				'post_type'   => 'post',
				'post_status' => 'publish',
			)
		);

		$this->assertSame( 'https://example.com/admin-feed', get_post_meta( $import_id, 'source', true ) );
		$this->assertFalse( $response['success'] );
	}

	/**
	 * Rejects a non-owner Author from clearing another user's import error logs.
	 */
	public function test_clear_error_logs_ajax_denies_non_owner_author() {
		$owner_id  = $this->factory->user->create( array( 'role' => 'editor' ) );
		$author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id = $this->create_import( $owner_id );
		update_post_meta( $import_id, 'import_errors', array( 'Some error' ) );

		wp_set_current_user( $author_id );
		$response = $this->do_feedzy_ajax(
			array(
				'_action' => 'clear_error_logs',
				'id'      => $import_id,
			)
		);

		$this->assertFalse( $response['success'] );
		$this->assertNotEmpty( get_post_meta( $import_id, 'import_errors', true ) );
	}

	/**
	 * Owner can clear their own import's error logs.
	 */
	public function test_clear_error_logs_ajax_allows_owner() {
		$owner_id  = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id = $this->create_import( $owner_id );
		update_post_meta( $import_id, 'import_errors', array( 'Some error' ) );

		wp_set_current_user( $owner_id );
		$response = $this->do_feedzy_ajax(
			array(
				'_action' => 'clear_error_logs',
				'id'      => $import_id,
			)
		);

		$this->assertEquals( 1, $response['status'] );
		$this->assertEmpty( get_post_meta( $import_id, 'import_errors', true ) );
	}

	/**
	 * Stored import info of a run, and the Status cell expected once its errors are cleared.
	 *
	 * @return array<string, array{0: array<string, array<string, string>>, 1: array{classes: string, value: int, icon: string}}>
	 */
	public function cleared_run_statuses(): array {
		return array(
			'run stopped before import' => array(
				array(),
				array(
					'classes' => '',
					'value'   => -1,
					'icon'    => '-',
				),
			),
			'run that processed items'  => array(
				array(
					'total'      => array(),
					'duplicates' => array(),
				),
				array(
					'classes' => 'import-success',
					'value'   => 1,
					'icon'    => '<i class="dashicons dashicons-yes-alt"></i>',
				),
			),
		);
	}

	/**
	 * Clearing the error logs returns the Status cell the Imports list renders after the clear.
	 *
	 * @dataProvider cleared_run_statuses
	 *
	 * @param array<string, array<string, string>>          $import_info Stored import info of the last run.
	 * @param array{classes: string, value: int, icon: string} $expected    Status cell after the clear.
	 */
	public function test_clear_error_logs_returns_the_cleared_run_status( array $import_info, array $expected ): void {
		$owner_id  = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id = $this->create_import( $owner_id );
		update_post_meta( $import_id, 'import_errors', array( 'Some error' ) );
		if ( $import_info ) {
			update_post_meta( $import_id, 'import_info', $import_info );
		}

		wp_set_current_user( $owner_id );
		$response = $this->do_feedzy_ajax(
			array(
				'_action' => 'clear_error_logs',
				'id'      => $import_id,
			)
		);

		$this->assertSame( $expected, $response['run_status'] );
		$this->assertStringContainsString(
			sprintf( '<td class="feedzy-error-status %s" data-value="%d"><a class="feedzy-popup-details feedzy-dialog-open" data-dialog="feedzy-errors-found-%d" title="View the errors">%s</a></td>', $expected['classes'], $expected['value'], $import_id, $expected['icon'] ),
			$this->render_last_run_column( $import_id )
		);
	}

	/**
	 * An Author cannot clone another user's import.
	 */
	public function test_clone_import_denies_non_owner_author() {
		$owner_id  = $this->factory->user->create( array( 'role' => 'editor' ) );
		$author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id = $this->create_import( $owner_id );

		wp_set_current_user( $author_id );

		$this->assertSame( 'You do not have permission to do this.', $this->clone_import( $import_id ) );
		$this->assertSame( 0, $this->count_posts_by( $author_id ) );
	}

	/**
	 * Only feedzy_imports posts can be cloned, even by a user who can edit the source.
	 */
	public function test_clone_import_denies_private_post_of_other_type() {
		$owner_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		$admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$page_id  = $this->factory->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'private',
				'post_author' => $owner_id,
			)
		);

		wp_set_current_user( $admin_id );

		$this->assertSame( 'You do not have permission to do this.', $this->clone_import( $page_id ) );
		$this->assertSame( 0, $this->count_posts_by( $admin_id ) );
	}

	/**
	 * A user who can edit the import but cannot create imports cannot clone it.
	 */
	public function test_clone_import_denies_user_without_create_capability() {
		$owner_id          = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id         = $this->create_import( $owner_id );
		$cap               = get_post_type_object( 'feedzy_imports' )->cap;
		$create_posts      = $cap->create_posts;
		$cap->create_posts = 'feedzy_create_imports_test';

		wp_set_current_user( $owner_id );

		try {
			$message = $this->clone_import( $import_id );
		} finally {
			$cap->create_posts = $create_posts;
		}

		$this->assertSame( 'You do not have permission to do this.', $message );
		$this->assertSame( 1, $this->count_posts_by( $owner_id ) );
	}

	/**
	 * The owner of an import can clone it into a new draft.
	 */
	public function test_clone_import_allows_owner() {
		$owner_id  = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id = $this->create_import( $owner_id );
		update_post_meta( $import_id, 'source', 'https://example.com/feed' );

		wp_set_current_user( $owner_id );

		$this->assertSame( 'redirect', $this->clone_import( $import_id ) );

		$clones = get_posts(
			array(
				'post_type'   => 'feedzy_imports',
				'post_status' => 'draft',
				'author'      => $owner_id,
			)
		);
		$this->assertCount( 1, $clones );
		$this->assertSame( 'https://example.com/feed', get_post_meta( $clones[0]->ID, 'source', true ) );
	}

	/**
	 * Saving without the taxonomy selector having loaded keeps the saved Post Taxonomy (#1385).
	 */
	public function test_save_keeps_post_terms_when_selector_not_loaded_1385() {
		$import_id = $this->create_import_with_post_terms_1385();

		$this->save_import_without_post_terms_1385( $import_id, false );

		$this->assertEquals( '[#auto_categories],category_1', get_post_meta( $import_id, 'import_post_term', true ) );
	}

	/**
	 * Deselecting every term once the taxonomy selector has loaded still clears the saved Post Taxonomy (#1385).
	 */
	public function test_save_clears_post_terms_when_selector_loaded_1385() {
		$import_id = $this->create_import_with_post_terms_1385();

		$this->save_import_without_post_terms_1385( $import_id, true );

		$this->assertFalse( metadata_exists( 'post', $import_id, 'import_post_term' ) );
	}

	/**
	 * Creates an import owned by an administrator with a saved Post Taxonomy selection.
	 *
	 * @return int The import post ID.
	 */
	private function create_import_with_post_terms_1385(): int {
		$admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );
		$import_id = $this->create_import( $admin_id );
		update_post_meta( $import_id, 'import_post_term', '[#auto_categories],category_1' );

		return $import_id;
	}

	/**
	 * Submits the import editor form with no Post Taxonomy option selected.
	 *
	 * @param int  $import_id       The import post ID.
	 * @param bool $selector_loaded Whether the taxonomy selector finished loading its options.
	 */
	private function save_import_without_post_terms_1385( int $import_id, bool $selector_loaded ): void {
		$_POST = array(
			'feedzy_post_nonce' => wp_create_nonce( 'feedzy_post_nonce' ),
			'post_type'         => 'feedzy_imports',
			'feedzy_meta_data'  => array(
				'import_post_type'   => 'post',
				'import_post_status' => 'publish',
			),
		);
		if ( $selector_loaded ) {
			$_POST['feedzy_post_terms_loaded'] = '1';
		}

		do_action( 'save_post_feedzy_imports', $import_id, get_post( $import_id ) );
	}

	/**
	 * Saved terms past the taxonomy limit are still returned, so the selector keeps them selected.
	 */
	public function test_get_taxonomies_returns_saved_terms_past_limit(): void {
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$first_id = $this->factory->category->create( array( 'name' => 'AAA first' ) );
		$saved_id = $this->factory->category->create( array( 'name' => 'ZZZ saved' ) );
		$limit    = static function (): int {
			return 1;
		};
		add_filter( 'feedzy_post_taxonomy_limit', $limit );

		try {
			$response = $this->get_taxonomies_response( 'post', array( '[#auto_categories]', 'category_' . $saved_id, 'post_tag_' . $saved_id ) );
		} finally {
			remove_filter( 'feedzy_post_taxonomy_limit', $limit );
		}

		$this->assertSame(
			array(
				$first_id => 'AAA first',
				$saved_id => 'ZZZ saved',
			),
			$response['category']
		);
		$this->assertSame( array(), $response['post_tag'] );
	}

	/**
	 * Runs the get_taxonomies AJAX action.
	 *
	 * @param string       $post_type Post type to list taxonomies for.
	 * @param list<string> $selected  Saved Post Taxonomy values.
	 *
	 * @return array<string, array<int, string>> Term names keyed by taxonomy and term ID.
	 */
	private function get_taxonomies_response( string $post_type, array $selected ): array {
		$_POST                = array(
			'security'  => wp_create_nonce( FEEDZY_BASEFILE ),
			'post_type' => $post_type,
			'selected'  => $selected,
		);
		$_REQUEST['security'] = $_POST['security'];
		$import               = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', '1.2.0' );
		$method               = new ReflectionMethod( $import, 'get_taxonomies' );
		$method->setAccessible( true );

		ob_start();
		try {
			$method->invoke( $import );
		} catch ( WPDieException $e ) {
			// wp_die() ends the AJAX response.
		} finally {
			$output = (string) ob_get_clean();
			unset( $_REQUEST['security'] );
		}

		return json_decode( $output, true );
	}

	/**
	 * Parses the given XML and returns the nodes requested as key value pairs.
	 */
	private function parse_xml( $string, $key, $value ) {
		libxml_use_internal_errors( true );
		$xml = simplexml_load_string( $string );

		$array = array();
		foreach ( $xml->channel->item as $item ) {
			$array[] = array(
				$key   => iconv( 'UTF-8', 'ASCII//IGNORE', trim( (string) $item->$key ) ),
				$value => iconv( 'UTF-8', 'ASCII//IGNORE', trim( (string) $item->$value ) ),
			);
		}
		return $array;
	}

	/**
	 * Generates the HTML source of the given link.
	 */
	private function get_page_source( $link ) {
		$html = '<html>';
		$this->go_to( $link );
		ob_start();
		do_action( 'wp_head' );
		$html .= '<head>' . ob_get_clean() . '</head>';

		ob_start();
		do_action( 'wp_footer' );
		$html .= '<body>' . /* somehow get the body too?? */ ob_get_clean() . '</body>';
		return $html . '</html>';
	}

	/**
	 * Creates the HTML of the given link and returns the nodes requested.
	 */
	private function parse_html( $link, $tags = array(), $debug = false ) {
		$html = $this->get_page_source( $link );
		if ( $debug ) {
			error_log( "$link === $html" );
		}
		return $this->parse_content( $html, $tags );
	}

	/**
	 * Parses the HTML of the given link and returns the nodes requested.
	 */
	private function parse_content( $html, $tags = array() ) {
		libxml_use_internal_errors( true );
		$dom = new DOMDocument();
		$dom->loadHTML( $html );

		$array = array();
		foreach ( $tags as $tag ) {
			foreach ( $dom->getElementsByTagName( $tag ) as $node ) {
				$array[] = $this->get_node_as_array( $node );
			}
		}
		return $array;
	}

	// @codingStandardsIgnoreStart WordPress.NamingConventions.ValidVariableName.NotSnakeCase
	/**
	 * Extracts the node from the HTML source.
	 */
	private function get_node_as_array( $node ) {
		$array = false;

		if ( $node->hasAttributes() ) {
			foreach ( $node->attributes as $attr ) {
				$array[ $attr->nodeName ] = $attr->nodeValue;
			}
		}

		if ( $node->hasChildNodes() ) {
			if ( $node->childNodes->length == 1 ) {
				$array[ $node->firstChild->nodeName ] = $node->firstChild->nodeValue;
			} else {
				foreach ( $node->childNodes as $childNode ) {
					if ( $childNode->nodeType != XML_TEXT_NODE ) {
						$array[ $childNode->nodeName ][] = $this->get_node_as_array( $childNode );
					}
				}
			}
		}

		return $array;
	}

	/**
	 * Creates a `feedzy_imports` post owned by the given user.
	 *
	 * @param int $owner_id The post_author for the new import.
	 * @return int The new import post ID.
	 */
	private function create_import( $owner_id ) {
		return $this->factory->post->create(
			array(
				'post_type'   => 'feedzy_imports',
				'post_status' => 'publish',
				'post_author' => $owner_id,
			)
		);
	}

	/**
	 * Runs the clone action for a post as the current user.
	 *
	 * @param int $post_id The post to clone.
	 * @return string The wp_die() message, or 'redirect' when the clone succeeded.
	 */
	private function clone_import( int $post_id ): string {
		$_GET = array(
			'feedzy_job_id' => $post_id,
			'clone_import'  => wp_create_nonce( FEEDZY_BASENAME ),
		);

		$stop_redirect = static function () {
			throw new WPDieException( 'redirect' );
		};
		add_filter( 'wp_redirect', $stop_redirect );

		$import = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', '1.2.0' );
		try {
			$import->feedzy_clone_import_job();
			$message = '';
		} catch ( WPDieException $e ) {
			$message = $e->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $stop_redirect );
			$_GET = array();
		}

		return $message;
	}

	/**
	 * Counts the imports, posts and pages owned by a user, in any status.
	 *
	 * @param int $user_id The author.
	 * @return int The number of posts.
	 */
	private function count_posts_by( int $user_id ): int {
		return count(
			get_posts(
				array(
					'post_type'   => array( 'feedzy_imports', 'post', 'page' ),
					'post_status' => 'any',
					'author'      => $user_id,
					'fields'      => 'ids',
				)
			)
		);
	}

	/**
	 * An import cannot publish a post type its author cannot create.
	 */
	public function test_1053_run_skips_post_type_the_job_author_cannot_create(): void {
		$author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id = $this->create_target_import_1053( $author_id, 'page', 0 );

		$this->assertSame( 0, $this->run_fixture_import( $import_id ) );
		$this->assertSame( array(), get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'fields' => 'ids' ) ) );
		$this->assertNotEmpty( get_post_meta( $import_id, 'import_errors', true ) );
	}

	/**
	 * The Imports list shows the errors of a run that stopped before processing any item.
	 */
	public function test_run_stopped_before_import_shows_error_status(): void {
		$import_id = $this->create_target_import_1053( $this->factory->user->create( array( 'role' => 'author' ) ), 'page', 0 );
		$this->run_fixture_import( $import_id );

		$html = $this->render_last_run_column( $import_id );

		$this->assertStringContainsString( '<td class="feedzy-error-status feedzy-has-popup import-error" data-value="0">', $html );
		$this->assertStringContainsString( 'feedzy-errors-found-' . $import_id . ' feedzy-errors-dialog', $html );
	}

	/**
	 * An import cannot attribute posts to another user unless its author may edit others' posts.
	 */
	public function test_1053_run_skips_other_post_author_without_edit_others_posts(): void {
		$admin_id  = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id = $this->create_target_import_1053( $author_id, 'post', $admin_id );

		$this->assertSame( 0, $this->run_fixture_import( $import_id ) );
		$this->assertSame( 0, $this->count_posts_by( $admin_id ) );
	}

	/**
	 * An editor's import still creates pages attributed to another user.
	 */
	public function test_1053_run_allows_target_the_job_author_may_use(): void {
		$author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$editor_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		$import_id = $this->create_target_import_1053( $editor_id, 'page', $author_id );

		$this->assertGreaterThan( 0, $this->run_fixture_import( $import_id ) );
		$this->assertNotEmpty( get_posts( array( 'post_type' => 'page', 'author' => $author_id, 'fields' => 'ids' ) ) );
	}

	/**
	 * Saving the import form does not store a post type, status or author the job author may not use.
	 */
	public function test_1053_save_keeps_target_the_job_author_may_use(): void {
		$author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$admin     = get_userdata( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$import_id = $this->create_target_import_1053( $author_id, 'post', 0 );
		wp_set_current_user( $author_id );

		$_POST = array(
			'feedzy_post_nonce' => wp_create_nonce( 'feedzy_post_nonce' ),
			'post_type'         => 'feedzy_imports',
			'feedzy_meta_data'  => array(
				'import_post_type'   => 'page',
				'import_post_status' => 'publish',
				'import_post_author' => $admin->user_login,
			),
		);
		do_action( 'save_post_feedzy_imports', $import_id, get_post( $import_id ) );

		$this->assertSame( 'post', get_post_meta( $import_id, 'import_post_type', true ) );
		$this->assertSame( '', get_post_meta( $import_id, 'import_post_author', true ) );
	}

	/**
	 * Saving the import form keeps a page target and another post author for an editor's import.
	 */
	public function test_1053_save_stores_target_the_job_author_may_use(): void {
		$author    = get_userdata( $this->factory->user->create( array( 'role' => 'author' ) ) );
		$editor_id = $this->factory->user->create( array( 'role' => 'editor' ) );
		$import_id = $this->create_target_import_1053( $editor_id, 'post', 0 );
		wp_set_current_user( $editor_id );

		$_POST = array(
			'feedzy_post_nonce' => wp_create_nonce( 'feedzy_post_nonce' ),
			'post_type'         => 'feedzy_imports',
			'feedzy_meta_data'  => array(
				'import_post_type'   => 'page',
				'import_post_status' => 'publish',
				'import_post_author' => $author->user_login,
			),
		);
		do_action( 'save_post_feedzy_imports', $import_id, get_post( $import_id ) );

		$this->assertSame( 'page', get_post_meta( $import_id, 'import_post_type', true ) );
		$this->assertSame( (string) $author->ID, get_post_meta( $import_id, 'import_post_author', true ) );
	}

	/**
	 * The update-import ability checks the import author's capabilities, not the caller's.
	 */
	public function test_1053_update_import_ability_checks_the_job_author(): void {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The WordPress Abilities API is unavailable.' );
		}
		$import_id = $this->create_target_import_1053( $this->factory->user->create( array( 'role' => 'author' ) ), 'post', 0 );
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'editor' ) ) );

		$result = wp_get_ability( 'feedzy/update-import' )->execute(
			array(
				'id'               => $import_id,
				'import_post_type' => 'page',
			)
		);

		$this->assertSame( 'feedzy_import_target_forbidden', $result['error']['code'] ?? '', wp_json_encode( $result ) );
		$this->assertSame( 'post', get_post_meta( $import_id, 'import_post_type', true ) );
	}

	/**
	 * The create-import ability rejects a post type the caller cannot create.
	 */
	public function test_1053_create_import_ability_rejects_forbidden_post_type(): void {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The WordPress Abilities API is unavailable.' );
		}
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'author' ) ) );

		$result = wp_get_ability( 'feedzy/create-import' )->execute(
			array(
				'title'              => 'Pages',
				'source'             => 'https://example.com/feed',
				'import_post_type'   => 'page',
				'import_post_status' => 'publish',
			)
		);

		$this->assertSame( 'feedzy_import_target_forbidden', $result['error']['code'] ?? '', wp_json_encode( $result ) );
		$this->assertSame( 0, (int) wp_count_posts( 'feedzy_imports' )->publish );
	}

	/**
	 * Targets checked for a contributor who owns the import.
	 *
	 * @return array<string, array{0: string, 1: string, 2: bool, 3: bool}>
	 */
	public function contributor_import_targets_1053(): array {
		return array(
			'draft'                    => array( 'post', 'draft', false, true ),
			'pending'                  => array( 'post', 'pending', false, true ),
			'publish'                  => array( 'post', 'publish', false, false ),
			'private'                  => array( 'post', 'private', false, false ),
			'future'                   => array( 'post', 'future', false, false ),
			'empty type and status'    => array( '', '', false, true ),
			'owner as the post author' => array( 'post', 'draft', true, true ),
		);
	}

	/**
	 * The status rules allow a contributor drafts and pending posts only.
	 *
	 * @dataProvider contributor_import_targets_1053
	 *
	 * @param string $post_type   Post type of the imported posts.
	 * @param string $post_status Status of the imported posts.
	 * @param bool   $owner_named Whether the owner is set as the imported-post author.
	 * @param bool   $allowed     Expected result.
	 */
	public function test_1053_can_import_as_applies_status_rules( string $post_type, string $post_status, bool $owner_named, bool $allowed ): void {
		$owner_id = $this->factory->user->create( array( 'role' => 'contributor' ) );

		$this->assertSame( $allowed, feedzy_can_import_as( $owner_id, $post_type, $post_status, $owner_named ? $owner_id : 0 ) );
	}

	/**
	 * Stored statuses of a contributor's import and whether update-import accepts the job.
	 *
	 * @return array<string, array{0: string|null, 1: bool}>
	 */
	public function stored_statuses_1053(): array {
		return array(
			'stored empty status runs as draft' => array( '', true ),
			'missing status runs as publish'    => array( null, false ),
		);
	}

	/**
	 * The update-import ability checks the status the import run will use.
	 *
	 * @dataProvider stored_statuses_1053
	 *
	 * @param string|null $stored  Stored `import_post_status`, or null when none is stored.
	 * @param bool        $allowed Whether the update is accepted.
	 */
	public function test_1053_update_import_ability_checks_status_the_run_uses( ?string $stored, bool $allowed ): void {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The WordPress Abilities API is unavailable.' );
		}
		add_filter(
			'feedzy_admin_menu_capability',
			function () {
				return 'edit_posts';
			}
		);
		$owner_id  = $this->factory->user->create( array( 'role' => 'contributor' ) );
		$import_id = $this->factory->post->create(
			array(
				'post_type'   => 'feedzy_imports',
				'post_status' => 'draft',
				'post_author' => $owner_id,
			)
		);
		update_post_meta( $import_id, 'import_post_type', 'post' );
		if ( null !== $stored ) {
			update_post_meta( $import_id, 'import_post_status', $stored );
		}
		wp_set_current_user( $owner_id );

		$result = wp_get_ability( 'feedzy/update-import' )->execute(
			array(
				'id'    => $import_id,
				'title' => 'Renamed',
			)
		);

		$this->assertSame( $allowed, $result['success'], wp_json_encode( $result ) );
	}

	/**
	 * Saving the import form with an empty status checks the `publish` status the run then uses.
	 */
	public function test_1053_save_checks_empty_status_as_publish(): void {
		add_filter(
			'feedzy_admin_menu_capability',
			function () {
				return 'edit_posts';
			}
		);
		$owner_id  = $this->factory->user->create( array( 'role' => 'contributor' ) );
		$import_id = $this->factory->post->create(
			array(
				'post_type'   => 'feedzy_imports',
				'post_status' => 'draft',
				'post_author' => $owner_id,
			)
		);
		wp_set_current_user( $owner_id );

		$_POST = array(
			'feedzy_post_nonce' => wp_create_nonce( 'feedzy_post_nonce' ),
			'post_type'         => 'feedzy_imports',
			'feedzy_meta_data'  => array(
				'import_post_type'   => 'post',
				'import_post_status' => '',
			),
		);
		do_action( 'save_post_feedzy_imports', $import_id, get_post( $import_id ) );

		$this->assertFalse( metadata_exists( 'post', $import_id, 'import_post_type' ) );
	}

	/**
	 * The import_status AJAX action does not activate an import for a user who cannot publish imports.
	 */
	public function test_1053_ajax_activation_requires_publish_capability(): void {
		$import_id = $this->create_contributor_draft_import_1053();

		$response = $this->do_feedzy_ajax(
			array(
				'_action' => 'import_status',
				'id'      => $import_id,
				'status'  => 'true',
			)
		);

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'draft', get_post_status( $import_id ) );
	}

	/**
	 * Saving the import form with Publish does not activate an import for a user who cannot publish imports.
	 */
	public function test_1053_form_activation_requires_publish_capability(): void {
		$import_id = $this->create_contributor_draft_import_1053();

		$_POST = array(
			'feedzy_post_nonce'  => wp_create_nonce( 'feedzy_post_nonce' ),
			'post_type'          => 'feedzy_imports',
			'custom_post_status' => 'Publish',
			'feedzy_meta_data'   => array(
				'source'             => 'https://example.com/feed',
				'import_post_type'   => 'post',
				'import_post_status' => 'draft',
			),
		);
		do_action( 'save_post_feedzy_imports', $import_id, get_post( $import_id ) );

		$this->assertSame( 'draft', get_post_status( $import_id ) );
	}

	/**
	 * The create-import ability does not create an active import for a user who cannot publish imports.
	 */
	public function test_1053_create_import_ability_requires_publish_capability(): void {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The WordPress Abilities API is unavailable.' );
		}
		$this->log_in_feedzy_contributor_1053();

		$result = wp_get_ability( 'feedzy/create-import' )->execute(
			array(
				'title'              => 'Active import',
				'source'             => 'https://example.com/feed',
				'import_post_status' => 'draft',
			)
		);

		$this->assertSame( 'feedzy_forbidden', $result['error']['code'] ?? '', wp_json_encode( $result ) );
		$this->assertSame( 0, (int) wp_count_posts( 'feedzy_imports' )->publish );
	}

	/**
	 * Logs in a contributor allowed into Feedzy, whose import sources all count as valid.
	 *
	 * @return int The contributor's user ID.
	 */
	private function log_in_feedzy_contributor_1053(): int {
		add_filter(
			'feedzy_admin_menu_capability',
			function () {
				return 'edit_posts';
			}
		);
		add_filter( 'feedzy_check_source_validity', '__return_empty_array' );
		$owner_id = $this->factory->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $owner_id );

		return $owner_id;
	}

	/**
	 * Creates a draft import with a source, owned by a contributor allowed into Feedzy.
	 *
	 * @return int The import post ID.
	 */
	private function create_contributor_draft_import_1053(): int {
		$import_id = $this->factory->post->create(
			array(
				'post_type'   => 'feedzy_imports',
				'post_status' => 'draft',
				'post_author' => $this->log_in_feedzy_contributor_1053(),
			)
		);
		update_post_meta( $import_id, 'source', 'https://example.com/feed' );

		return $import_id;
	}

	/**
	 * Running a refused import with wait reports the refusal.
	 */
	public function test_1053_run_import_ability_reports_refused_run(): void {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The WordPress Abilities API is unavailable.' );
		}
		$author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id = $this->create_target_import_1053( $author_id, 'page', 0 );
		wp_set_current_user( $author_id );

		$result = wp_get_ability( 'feedzy/run-import' )->execute(
			array(
				'id'   => $import_id,
				'wait' => true,
			)
		);

		$this->assertTrue( $result['success'], wp_json_encode( $result ) );
		$this->assertFalse( $result['data']['import_success'] );
		$this->assertNotEmpty( $result['data']['errors'] );
	}

	/**
	 * An import assigns only terms of taxonomies its author may assign.
	 */
	public function test_1053_run_skips_terms_the_job_author_cannot_assign(): void {
		register_taxonomy( 'fz_restricted', 'post', array( 'capabilities' => array( 'assign_terms' => 'manage_options' ) ) );
		$restricted_id = $this->factory->term->create( array( 'taxonomy' => 'fz_restricted' ) );
		$category_id   = $this->factory->category->create();
		$author_id     = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id     = $this->create_target_import_1053( $author_id, 'post', 0 );
		update_post_meta( $import_id, 'import_post_term', 'fz_restricted_' . $restricted_id . ',category_' . $category_id );

		try {
			$this->assertGreaterThan( 0, $this->run_fixture_import( $import_id ) );

			$imported = get_posts( array( 'author' => $author_id, 'fields' => 'ids' ) );
			$this->assertNotEmpty( $imported );
			$this->assertSame( array(), wp_get_object_terms( $imported, 'fz_restricted', array( 'fields' => 'ids' ) ) );
			$this->assertContains( $category_id, wp_get_object_terms( $imported, 'category', array( 'fields' => 'ids' ) ) );
		} finally {
			unregister_taxonomy( 'fz_restricted' );
		}
	}

	/**
	 * A refused default category does not lead the import to remove the default category WordPress assigned.
	 */
	public function test_1053_run_keeps_default_category_the_job_author_cannot_change(): void {
		$category_caps = get_taxonomy( 'category' )->cap;
		$assign_terms  = $category_caps->assign_terms;
		$default_id    = (int) get_option( 'default_category' );
		$author_id     = $this->factory->user->create( array( 'role' => 'author' ) );
		$import_id     = $this->create_target_import_1053( $author_id, 'post', 0 );
		update_post_meta( $import_id, 'import_post_term', 'category_' . $default_id );

		$category_caps->assign_terms = 'manage_options';
		try {
			$this->assertGreaterThan( 0, $this->run_fixture_import( $import_id ) );

			$imported = get_posts( array( 'author' => $author_id, 'fields' => 'ids' ) );
			$this->assertNotEmpty( $imported );
			foreach ( $imported as $post_id ) {
				$this->assertSame( array( $default_id ), wp_get_object_terms( $post_id, 'category', array( 'fields' => 'ids' ) ) );
			}
		} finally {
			$category_caps->assign_terms = $assign_terms;
		}
	}

	/**
	 * Creates an import that maps a fixture feed to the given post type and post author.
	 *
	 * @param int    $owner_id    The import author.
	 * @param string $post_type   Post type of the imported posts.
	 * @param int    $post_author Author of the imported posts, or 0 for the import author.
	 * @return int The import post ID.
	 */
	private function create_target_import_1053( int $owner_id, string $post_type, int $post_author ): int {
		$import_id = $this->create_import( $owner_id );
		update_post_meta( $import_id, 'source', 'https://93.184.215.14/feedzy-fixture/1053?test=' . wp_generate_uuid4() );
		update_post_meta( $import_id, 'import_post_type', $post_type );
		update_post_meta( $import_id, 'import_post_status', 'publish' );
		update_post_meta( $import_id, 'import_post_title', '[#item_title]' );
		update_post_meta( $import_id, 'import_post_content', '[#item_content]' );
		if ( $post_author ) {
			update_post_meta( $import_id, 'import_post_author', (string) $post_author );
		}

		return $import_id;
	}

	/**
	 * Runs an import with the sample feed fixture served at its source URL.
	 *
	 * @param int $import_id The import post ID.
	 * @return int The number of imported items.
	 */
	private function run_fixture_import( int $import_id ): int {
		$feed_url  = get_post_meta( $import_id, 'source', true );
		$mock_feed = function ( $preempt, $args, $url ) use ( $feed_url ) {
			if ( $url !== $feed_url ) {
				return $preempt;
			}
			return array(
				'headers'  => array( 'content-type' => 'application/rss+xml; charset=UTF-8' ),
				'body'     => file_get_contents( __DIR__ . '/fixtures/sample-feed.xml' ),
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
				'filename' => '',
			);
		};
		add_filter( 'pre_http_request', $mock_feed, 10, 3 );

		$import = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', '1.2.0' );
		$method = new ReflectionMethod( $import, 'run_job_logic' );
		$method->setAccessible( true );
		$count = $method->invoke( $import, get_post( $import_id ), 10 );

		remove_filter( 'pre_http_request', $mock_feed, 10 );

		return $count;
	}

	/**
	 * Renders the Imports list "Last Run" column of an import.
	 *
	 * @param int $import_id The import post ID.
	 * @return string The column HTML.
	 */
	private function render_last_run_column( int $import_id ): string {
		$original_post   = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = get_post( $import_id );
		ob_start();
		try {
			( new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', '1.2.0' ) )->manage_feedzy_import_columns( 'feedzy-last_run', $import_id );
		} finally {
			$html            = (string) ob_get_clean();
			$GLOBALS['post'] = $original_post;
		}

		return $html;
	}

	/**
	 * Simulates a `feedzy` AJAX request and returns the decoded response body.
	 *
	 * @param array $post The `$_POST` payload; `security` is added automatically.
	 * @return array The decoded response body.
	 */
	private function do_feedzy_ajax( $post ) {
		$_POST = array_merge(
			$post,
			array( 'security' => wp_create_nonce( FEEDZY_BASEFILE ) )
		);
		// check_ajax_referer() reads the nonce from $_REQUEST, not $_POST directly.
		$_REQUEST = array_merge( $_REQUEST, $_POST );

		$ajax_die_handler = function () {
			return function ( $message ) {
				throw new WPAjaxDieContinueException( is_scalar( $message ) ? (string) $message : '' );
			};
		};

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $ajax_die_handler );

		ob_start();
		try {
			do_action( 'wp_ajax_feedzy' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}
		$body = ob_get_clean();

		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', $ajax_die_handler );

		return json_decode( $body, true );
	}
	// @codingStandardsIgnoreEnd WordPress.NamingConventions.ValidVariableName.NotSnakeCase
}
