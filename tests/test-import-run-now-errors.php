<?php
/**
 * Manual import runs that throw.
 *
 * @package feedzy-rss-feeds
 */

class Test_Import_Run_Now_Errors extends WP_Ajax_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Feedzy_Rss_Feeds::instance()->get_admin()->register_admin_capabilities();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		remove_all_filters( 'feedzy_shortcode_options' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	public function test_run_now_reports_and_logs_a_thrown_error(): void {
		$import_id = self::factory()->post->create(
			array(
				'post_type'   => 'feedzy_imports',
				'post_status' => 'publish',
				'post_title'  => 'Throwing import',
			)
		);
		update_post_meta( $import_id, 'source', 'https://example.org/feedzy-fixture/run-now.xml' );

		$reason = 'Run now failure ' . wp_generate_uuid4();
		add_filter(
			'feedzy_shortcode_options',
			function () use ( $reason ): void {
				throw new Error( $reason );
			}
		);

		$_POST['security']    = wp_create_nonce( FEEDZY_BASEFILE );
		$_POST['id']          = (string) $import_id;
		$_REQUEST['security'] = $_POST['security'];

		$import = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', Feedzy_Rss_Feeds::get_version() );
		$method = new ReflectionMethod( $import, 'run_now' );
		$method->setAccessible( true );

		// The ajax die handler collects the response from the output buffer.
		ob_start();
		try {
			$method->invoke( $import );
			ob_end_clean();
		} catch ( WPAjaxDieContinueException $e ) {
			// wp_send_json_error() ends the request; the response is in _last_response.
		}

		$expected = sprintf( 'Error when running "Throwing import": %s', $reason );
		$this->assertSame(
			array(
				'success' => false,
				'data'    => array( 'msg' => $expected ),
			),
			json_decode( $this->_last_response, true )
		);

		$logged = wp_list_pluck( Feedzy_Rss_Feeds_Log::get_instance()->get_recent_logs( 20, 'error' ), 'message' );
		$this->assertContains( $expected, $logged );
	}
}
