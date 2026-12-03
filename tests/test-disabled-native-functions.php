<?php
/**
 * Behavior on hosts that disable error_log(), readfile() or glob().
 *
 * CI also runs this class with those functions in disable_functions.
 *
 * @package feedzy-rss-feeds
 */

// WP_UnitTestCase::set_up() calls set_time_limit(), which that CI run disables too.
class Test_Disabled_Native_Functions extends \PHPUnit\Framework\TestCase {

	/**
	 * @var string|false
	 */
	private $original_error_log;

	private string $error_log_file;

	protected function setUp(): void {
		$this->error_log_file     = (string) wp_tempnam( 'feedzy-error-log' );
		$this->original_error_log = ini_set( 'error_log', $this->error_log_file );
	}

	protected function tearDown(): void {
		ini_set( 'error_log', (string) $this->original_error_log );
		wp_delete_file( $this->error_log_file );
		wp_set_current_user( 0 );
	}

	public function test_failed_feed_notice_renders_for_visitors(): void {
		wp_set_current_user( 0 );
		$admin = new Feedzy_Rss_Feeds_Admin( 'feedzy-rss-feeds', Feedzy_Rss_Feeds::get_version() );

		$this->assertSame( '', $admin->feedzy_default_error_notice( 'Feed is gone', null, 'https://example.org/feed' ) );
		$this->assertSame(
			function_exists( 'error_log' ),
			false !== strpos( (string) file_get_contents( $this->error_log_file ), 'Feed is gone' )
		);
	}

	public function test_logging_an_error_does_not_throw(): void {
		$message = 'Disabled natives ' . wp_generate_uuid4();
		Feedzy_Rss_Feeds_Log::error( $message );

		$logged = wp_list_pluck( Feedzy_Rss_Feeds_Log::get_instance()->get_recent_logs( 20, 'error' ), 'message' );
		$this->assertSame( function_exists( 'error_log' ), in_array( $message, $logged, true ) );
	}

	public function test_log_download_reports_missing_readfile(): void {
		if ( function_exists( 'readfile' ) ) {
			$this->markTestSkipped( 'The download streams the file and exits while readfile() is available.' );
		}

		$logger   = Feedzy_Rss_Feeds_Log::get_instance();
		$log_file = $logger->get_log_file_path();
		$existed  = file_exists( $log_file );
		if ( ! $existed ) {
			wp_mkdir_p( dirname( $log_file ) );
			file_put_contents( $log_file, '{"level":"error","message":"fixture"}' . PHP_EOL );
		}

		try {
			$result = $logger->export_logs_endpoint( new WP_REST_Request( 'GET', '/feedzy/v1/logs/download' ) );
		} finally {
			if ( ! $existed ) {
				wp_delete_file( $log_file );
			}
		}

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'readfile_unavailable', $result->get_error_code() );
		$this->assertSame( array( 'status' => 500 ), $result->get_error_data() );
	}

	public function test_ability_classes_load_only_with_glob(): void {
		$method = new ReflectionMethod( Feedzy_Rss_Feeds_Ability_Registrar::class, 'get_ability_classes' );
		$method->setAccessible( true );
		$classes = $method->invoke( new Feedzy_Rss_Feeds_Ability_Registrar() );

		if ( function_exists( 'glob' ) ) {
			$this->assertContains( 'Feedzy_Rss_Feeds_Ability_List_Feed_Sources', $classes );
		} else {
			$this->assertSame( array(), $classes );
		}
	}
}
