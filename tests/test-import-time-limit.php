<?php
/**
 * Import compatibility with restricted execution-time functions.
 *
 * @package feedzy-rss-feeds
 */

// WP_UnitTestCase::set_up() calls set_time_limit(), preventing tests with that function disabled.
class Test_Import_Time_Limit extends \PHPUnit\Framework\TestCase {

	private $original_limit;

	protected function setUp(): void {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		$this->original_limit = (int) ini_get( 'max_execution_time' );
	}

	protected function tearDown(): void {
		global $wpdb;
		$wpdb->query( 'ROLLBACK' );
		wp_cache_flush();
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( $this->original_limit );
		}
	}

	public static function import_configurations(): array {
		return array(
			'job with default limit'        => array( false, null ),
			'cron with default limit'       => array( true, null ),
			'job with custom limit'         => array( false, 123 ),
			'cron with custom limit'        => array( true, 123 ),
			'job with unlimited execution'  => array( false, 0 ),
			'cron with unlimited execution' => array( true, 0 ),
		);
	}

	/**
	 * @dataProvider import_configurations
	 */
	public function test_import_processes_items_with_host_time_limits( bool $scheduled, ?int $limit ): void {
		$import_id = wp_insert_post(
			array(
				'post_type'   => 'feedzy_imports',
				'post_status' => 'publish',
				'post_title'  => 'Execution time import',
				'post_author' => get_current_user_id(),
			)
		);
		$this->assertGreaterThan( 0, $import_id );
		update_post_meta( $import_id, 'source', 'https://example.org/feedzy-fixture/time-limit.xml' );
		update_post_meta( $import_id, 'import_post_type', 'post' );
		update_post_meta( $import_id, 'import_post_status', 'publish' );
		update_post_meta( $import_id, 'import_post_title', '[#item_title]' );
		update_post_meta( $import_id, 'import_post_content', '[#item_content]' );

		$feed = function () {
			return array(
				'headers'  => array( 'content-type' => 'application/rss+xml; charset=UTF-8' ),
				'body'     => file_get_contents( __DIR__ . '/fixtures/sample-feed.xml' ),
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
			);
		};
		$execution_time = function () use ( $limit ) {
			return $limit;
		};
		add_filter( 'pre_http_request', $feed );
		if ( null !== $limit ) {
			add_filter( 'feedzy_max_execution_time', $execution_time );
		}

		try {
			$import = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', Feedzy_Rss_Feeds::get_version() );
			if ( $scheduled ) {
				$import->run_cron( 5, $import_id );
			} else {
				$method = new ReflectionMethod( $import, 'run_job' );
				$method->setAccessible( true );
				$this->assertSame( 5, $method->invoke( $import, get_post( $import_id ), 5 ) );
			}

			$this->assertSame( '5', get_post_meta( $import_id, 'imported_items_count', true ) );
			$this->assertCount( 5, get_posts( array( 'post_type' => 'post', 'numberposts' => -1 ) ) );
			$this->assertSame(
				function_exists( 'set_time_limit' ) ? ( $limit ?? 500 ) : $this->original_limit,
				(int) ini_get( 'max_execution_time' )
			);
		} finally {
			remove_filter( 'pre_http_request', $feed );
			remove_filter( 'feedzy_max_execution_time', $execution_time );
		}
	}
}
