<?php
/**
 * QA only: adds strings to test the translation check (issue #1418). Not loaded anywhere. Do not merge.
 *
 * @package feedzy-rss-feeds
 */

// Close to the existing "Insert Feedzy RSS Feeds Shortcode", so the model should suggest a match.
esc_html__( 'Insert the Feedzy RSS Feed shortcode', 'feedzy-rss-feeds' );
// New wording with no close match.
esc_html__( 'Pause importing when the feed returns no new items', 'feedzy-rss-feeds' );
