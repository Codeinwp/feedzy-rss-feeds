<?php
/**
 * Requests 1.x stubs (WordPress < 6.2).
 *
 * Lets PHPStan resolve the pre-namespace Requests classes, which the bundled WordPress stubs no longer include.
 *
 * @package feedzy-rss-feeds
 */

if ( ! class_exists( 'Requests_Exception' ) ) {
	/**
	 * Stub of the Requests 1.x exception.
	 */
	class Requests_Exception extends Exception {

		/**
		 * Constructor.
		 *
		 * @param string     $message Exception message.
		 * @param string     $type    Exception type.
		 * @param mixed|null $data    Associated data.
		 * @param int        $code    Exception numerical code.
		 */
		public function __construct( $message, $type, $data = null, $code = 0 ) {
			parent::__construct( $message, $code );
		}
	}
}
