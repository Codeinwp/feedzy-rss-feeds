<?php
/**
 * Plugin Name: Feedzy E2E Import Owner
 * Description: Test-only REST endpoint that changes the author of an import, so e2e tests can cover imports whose stored target their author may not use.
 *
 * @package feedzy-rss-feeds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'feedzy-e2e/v1',
			'/import-owner',
			array(
				'methods'             => 'POST',
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'args'                => array(
					'id'     => array(
						'type'     => 'integer',
						'required' => true,
					),
					'author' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
				'callback'            => function ( WP_REST_Request $request ) {
					$id = (int) $request->get_param( 'id' );
					if ( 'feedzy_imports' !== get_post_type( $id ) ) {
						return new WP_Error( 'feedzy_e2e_not_import', 'Not an import.', array( 'status' => 404 ) );
					}

					return rest_ensure_response(
						wp_update_post(
							array(
								'ID'          => $id,
								'post_author' => (int) $request->get_param( 'author' ),
							),
							true
						)
					);
				},
			)
		);
	}
);
