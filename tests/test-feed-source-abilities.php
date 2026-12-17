<?php
/**
 * Feed source ability persistence and output tests.
 *
 * @package feedzy-rss-feeds
 */
class Test_Feed_Source_Abilities extends WP_UnitTestCase {

	private $feeds;
	private $requests;

	public function set_up(): void {
		parent::set_up();
		Feedzy_Rss_Feeds::instance()->get_admin()->register_admin_capabilities();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->feeds    = array(
			'https://93.184.215.14/feedzy-fixture/one',
			'https://93.184.215.14/feedzy-fixture/two',
			'https://93.184.215.14/feedzy-fixture/three',
		);
		$token = wp_generate_uuid4();
		foreach ( $this->feeds as &$feed ) {
			$feed .= '?test=' . $token;
		}
		unset( $feed );
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'mock_feed_request' ), 10, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'mock_feed_request' ), 10 );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	public function mock_feed_request( $preempt, $args, $url ) {
		$this->requests[] = $url;
		if ( ! in_array( $url, $this->feeds, true ) ) {
			return new WP_Error( 'invalid_feed', 'Not a fixture feed.' );
		}
		return array(
			'headers'  => array( 'content-type' => 'application/rss+xml; charset=UTF-8' ),
			'body'     => file_get_contents( __DIR__ . '/fixtures/sample-feed.xml' ),
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
			'filename' => '',
		);
	}

	private function execute_ability( $name, $input ) {
		$ability = wp_get_ability( 'feedzy/' . $name );
		$this->assertInstanceOf( WP_Ability::class, $ability );
		$result = $ability->execute( $input );
		$this->assertNotWPError( $result );
		$this->assertTrue( $result['success'], wp_json_encode( $result ) );
		return $result['data'];
	}

	private function seed_feed_source( $value ) {
		global $wpdb;
		$id = self::factory()->post->create( array( 'post_type' => 'feedzy_categories', 'post_title' => 'Seeded feeds', 'post_status' => 'publish' ) );
		// Seed existing data without consuming the metadata validation hooks for this request.
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $id, 'meta_key' => 'feedzy_category_feed', 'meta_value' => $value ) );
		return $id;
	}

	/**
	 * Issue feedzy-rss-feeds-pro#1053: a user who may edit feed sources but not publish them cannot create an active one.
	 */
	public function test_create_requires_publish_capability_1053(): void {
		$editor = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$editor->add_cap( 'edit_feedzy_categories' );
		wp_set_current_user( $editor->ID );
		$before = get_posts( array( 'post_type' => 'feedzy_categories', 'post_status' => 'any', 'fields' => 'ids' ) );

		$result = wp_get_ability( 'feedzy/create-feed-source' )->execute( array( 'title' => 'Active feeds', 'feeds' => array( $this->feeds[0] ) ) );

		$this->assertSame( 'feedzy_forbidden', $result['error']['code'] ?? '', wp_json_encode( $result ) );
		$this->assertSame( $before, get_posts( array( 'post_type' => 'feedzy_categories', 'post_status' => 'any', 'fields' => 'ids' ) ) );
	}

	public function test_create_preserves_multiple_feeds(): void {
		$data = $this->execute_ability( 'create-feed-source', array( 'title' => 'Multiple feeds', 'feeds' => $this->feeds ) );
		$this->assertSame( $this->feeds, $data['feeds'] );
		$this->assertSame( implode( ', ', $this->feeds ), get_post_meta( $data['id'], 'feedzy_category_feed', true ) );
		$this->assertSame( $this->feeds, array_values( array_unique( $this->requests ) ) );
	}

	public function test_single_feed_and_draft_status_are_preserved(): void {
		$data = $this->execute_ability( 'create-feed-source', array( 'title' => 'Draft feed', 'feeds' => array( $this->feeds[0] ), 'status' => 'draft' ) );
		$this->assertSame( array( $this->feeds[0] ), $data['feeds'] );
		$this->assertSame( 'draft', $data['status'] );
	}

	public function test_update_replaces_multiple_feeds_and_reads_them_back(): void {
		$id      = $this->seed_feed_source( $this->feeds[0] );
		$input   = $this->feeds;
		$input[] = 'https://93.184.215.14/feedzy-fixture/invalid';
		$data    = $this->execute_ability( 'update-feed-source', array( 'id' => $id, 'feeds' => $input ) );
		$this->assertSame( $this->feeds, $data['feeds'] );
		$this->assertSame( implode( ', ', $this->feeds ), get_post_meta( $id, 'feedzy_category_feed', true ) );
		$get = $this->execute_ability( 'get-feed-source', array( 'id' => $id ) );
		$this->assertSame( $this->feeds, $get['feeds'] );
		$list = $this->execute_ability( 'list-feed-sources', array( 'search' => 'Seeded feeds' ) );
		$this->assertCount( 1, $list['feed_sources'] );
		$this->assertSame( $this->feeds, $list['feed_sources'][0]['feeds'] );
	}

	public function test_existing_comma_separated_groups_keep_feeds_on_title_update(): void {
		$id   = $this->seed_feed_source( implode( ', ', $this->feeds ) );
		$data = $this->execute_ability( 'update-feed-source', array( 'id' => $id, 'title' => 'Renamed group' ) );
		$this->assertSame( $this->feeds, $data['feeds'] );
		$this->assertSame( 'Renamed group', $data['title'] );
	}

	public function test_administrator_can_trash_feed_source(): void {
		$id   = $this->seed_feed_source( $this->feeds[0] );
		$data = $this->execute_ability( 'delete-feed-source', array( 'id' => $id ) );
		$this->assertTrue( $data['deleted'] );
		$this->assertTrue( $data['trashed'] );
		$this->assertSame( 'trash', get_post_status( $id ) );
	}

	public function test_editor_cannot_delete_administrator_feed_source(): void {
		$id = $this->seed_feed_source( $this->feeds[0] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->setExpectedIncorrectUsage( 'WP_Ability::execute' );
		$result = wp_get_ability( 'feedzy/delete-feed-source' )->execute( array( 'id' => $id, 'force' => true ) );
		$this->assertWPError( $result );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	public function test_editor_cannot_delete_administrator_feed_source_over_rest(): void {
		$id = $this->seed_feed_source( $this->feeds[0] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$request = new WP_REST_Request( 'DELETE', '/wp/v2/feedzy_categories/' . $id );
		$request->set_param( 'force', true );
		$response = rest_do_request( $request );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	public function test_user_without_edit_rights_cannot_delete_import(): void {
		$id   = self::factory()->post->create( array( 'post_type' => 'feedzy_imports', 'post_status' => 'publish' ) );
		$user = new WP_User( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$user->add_cap( 'edit_others_posts', false );
		wp_set_current_user( $user->ID );
		$this->setExpectedIncorrectUsage( 'WP_Ability::execute' );
		$result = wp_get_ability( 'feedzy/delete-import' )->execute( array( 'id' => $id ) );
		$this->assertWPError( $result );
		$this->assertInstanceOf( WP_Post::class, get_post( $id ) );
	}

	public function test_rest_create_check_survives_post_type_with_null_cap(): void {
		register_post_type(
			'feedzy_null_cap',
			array(
				'show_in_rest' => true,
				'capabilities' => array( 'edit_others_posts' => null ),
			)
		);
		try {
			$request = new WP_REST_Request( 'POST', '/wp/v2/feedzy_null_cap' );
			$request->set_param( 'author', self::factory()->user->create() );
			$result = ( new WP_REST_Posts_Controller( 'feedzy_null_cap' ) )->create_item_permissions_check( $request );
			$this->assertWPError( $result );
			$this->assertSame( 'rest_cannot_edit_others', $result->get_error_code() );
		} finally {
			unregister_post_type( 'feedzy_null_cap' );
		}
	}

	public function test_every_ability_converts_object_input_to_arrays(): void {
		$abilities = array_filter(
			wp_get_abilities(),
			static function ( WP_Ability $ability ): bool {
				return $ability instanceof Feedzy_Rss_Feeds_Ability;
			}
		);
		$this->assertNotEmpty( $abilities );
		$input = (object) array(
			'id'     => 7,
			'nested' => (object) array( 'list' => array( (object) array( 'key' => 'value' ) ) ),
		);
		$serializable = new class() implements JsonSerializable {
			public function jsonSerialize(): array {
				return array( 'id' => 7 );
			}
		};
		foreach ( $abilities as $ability ) {
			$this->assertSame(
				array( 'id' => 7, 'nested' => array( 'list' => array( array( 'key' => 'value' ) ) ) ),
				$ability->normalize_input( $input ),
				$ability->get_name()
			);
			$this->assertSame( array( 'id' => 7 ), $ability->normalize_input( $serializable ), $ability->get_name() );
			$this->assertSame( array(), $ability->normalize_input( '' ), $ability->get_name() );
		}
		$this->assertSame(
			array( 'title' => '' ),
			wp_get_ability( 'feedzy/create-feed-source' )->normalize_input( array( 'title' => '' ) )
		);
	}

	public function test_get_feed_source_accepts_object_input(): void {
		$id   = $this->seed_feed_source( $this->feeds[0] );
		$data = $this->execute_ability( 'get-feed-source', (object) array( 'id' => $id ) );
		$this->assertSame( array( $this->feeds[0] ), $data['feeds'] );
	}

	public function test_editor_object_input_is_denied_before_deleting_administrator_feed_source(): void {
		$id = $this->seed_feed_source( $this->feeds[0] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->setExpectedIncorrectUsage( 'WP_Ability::execute' );
		$result = wp_get_ability( 'feedzy/delete-feed-source' )->execute( (object) array( 'id' => $id, 'force' => true ) );
		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
		$this->assertSame( 'publish', get_post_status( $id ) );
	}

	public function test_invalid_feed_is_filtered_individually(): void {
		$input   = $this->feeds;
		$input[] = 'https://93.184.215.14/feedzy-fixture/invalid';
		$data    = $this->execute_ability( 'create-feed-source', array( 'title' => 'Mixed feeds', 'feeds' => $input ) );
		$this->assertSame( $this->feeds, $data['feeds'] );
	}

	public function test_legacy_newline_metadata_is_read_without_rewriting(): void {
		$id   = $this->seed_feed_source( implode( "\r\n", $this->feeds ) );
		$data = $this->execute_ability( 'get-feed-source', array( 'id' => $id ) );
		$this->assertSame( $this->feeds, $data['feeds'] );
		$this->assertSame( implode( "\r\n", $this->feeds ), get_post_meta( $id, 'feedzy_category_feed', true ) );
		$this->assertSame( $this->feeds, Feedzy_Rss_Feeds_Ability_Helpers::resolve_source_to_urls( get_post_field( 'post_name', $id ) ) );
	}

	public function test_get_reads_existing_comma_separated_groups(): void {
		$id   = $this->seed_feed_source( implode( ', ', $this->feeds ) );
		$data = $this->execute_ability( 'get-feed-source', array( 'id' => $id ) );
		$this->assertSame( $this->feeds, $data['feeds'] );
	}

	public function feed_group_titles(): array {
		return array(
			'ordinary slug' => array( 'Status feeds' ),
			'http in slug'  => array( 'http-status-feeds' ),
		);
	}

	/**
	 * @dataProvider feed_group_titles
	 *
	 * @param string $title Group title.
	 */
	public function test_import_status_reports_each_group_feed_and_its_errors( string $title ): void {
		$feeds = array_slice( $this->feeds, 0, 2 );
		$group = $this->execute_ability( 'create-feed-source', array( 'title' => $title, 'feeds' => $feeds ) );
		$id    = self::factory()->post->create( array( 'post_type' => 'feedzy_imports' ) );
		update_post_meta( $id, 'source', $group['name'] );
		update_post_meta( $id, sanitize_title( $feeds[0] ) . '_errors', array( 'Could not fetch feed.' ) );

		$expected = array(
			array( 'url' => $feeds[0], 'errors' => array( 'Could not fetch feed.' ) ),
			array( 'url' => $feeds[1], 'errors' => array() ),
		);
		foreach ( array( $group['name'], implode( ', ', $feeds ) ) as $source ) {
			update_post_meta( $id, 'source', $source );
			$status = $this->execute_ability( 'get-import-status', array( 'id' => $id ) );
			$this->assertSame( $expected, $status['per_feed'] );
		}
	}
}
