<?php
/**
 * Abilities API stubs (WordPress 6.9+).
 *
 * Lets PHPStan resolve the Abilities API until the bundled WordPress stubs include it.
 *
 * @package feedzy-rss-feeds
 */

if ( ! class_exists( 'WP_Ability' ) ) {
	/**
	 * Stub of the core WP_Ability class.
	 */
	class WP_Ability {

		/**
		 * Constructor.
		 *
		 * @param string               $name The ability name.
		 * @param array<string, mixed> $args The ability arguments.
		 */
		public function __construct( $name, $args ) {}

		/**
		 * Applies the input schema default and the `wp_ability_normalize_input` filter.
		 *
		 * @param mixed $input The raw ability input.
		 * @return mixed
		 */
		public function normalize_input( $input = null ) {}

		/**
		 * Retrieves the input schema for the ability.
		 *
		 * @return array<string, mixed>
		 */
		public function get_input_schema(): array {}
	}
}
