<?php
/**
 * Tests for sanitizing feed-derived data stored on imported featured images.
 *
 * @package    feedzy-rss-feeds
 */
class Test_Import_Attachment_Sanitize extends WP_UnitTestCase {

	/**
	 * Importer under test.
	 *
	 * @var Feedzy_Rss_Feeds_Import
	 */
	private $import;

	/**
	 * Attachments created by a test, deleted with their files in tear_down().
	 *
	 * @var list<int>
	 */
	private $attachment_ids = array();

	/**
	 * Run as an administrator so kses is removed, as a manual "Run Now" does.
	 *
	 * @access public
	 */
	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->import = new Feedzy_Rss_Feeds_Import( 'feedzy-rss-feeds', '1.2.0' );
	}

	/**
	 * Delete created attachment files and restore the anonymous user.
	 *
	 * @access public
	 */
	public function tear_down(): void {
		foreach ( $this->attachment_ids as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}
		$this->attachment_ids = array();
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	/**
	 * Feed item titles carrying markup.
	 *
	 * @return array<string, array{string}>
	 */
	public function markup_title_provider(): array {
		return array(
			'svg handler' => array( '<svg onload=alert(document.domain)>Breaking news' ),
			'iframe'      => array( '<iframe src="https://evil.example/embed"></iframe>Breaking news' ),
			'link'        => array( '<a href="https://evil.example/">Breaking</a> news' ),
		);
	}

	/**
	 * A feed item title with markup is stored as a plain attachment title.
	 *
	 * @dataProvider markup_title_provider
	 *
	 * @param string $title Feed item title.
	 */
	public function test_featured_image_title_strips_markup( string $title ): void {
		$this->assertFalse( has_filter( 'title_save_pre', 'wp_filter_kses' ), 'Core kses must be off, as for an administrator running the import.' );

		$attachment = $this->save_featured_image( $title );

		$this->assertSame( 'Breaking news', $attachment->post_title );
	}

	/**
	 * An attachment-type import strips markup from the post title it passes as attachment fields.
	 */
	public function test_attachment_import_post_data_title_strips_markup(): void {
		$method = new ReflectionMethod( $this->import, 'try_save_featured_image' );
		$method->setAccessible( true );

		$import_info   = array();
		$post_data     = array( 'post_title' => '<a href="https://evil.example/">Breaking</a> news' );
		$attachment_id = $method->invokeArgs( $this->import, array( 'data:image/jpeg;base64,' . base64_encode( $this->jpeg_bytes() ), 0, 'Item title', &$import_info, $post_data ) );

		$this->assertIsInt( $attachment_id );
		$this->attachment_ids[] = $attachment_id;
		$this->assertSame( 'Breaking news', get_post_field( 'post_title', $attachment_id ) );
	}

	/**
	 * A feed title with markup reuses the attachment stored under its plain title.
	 */
	public function test_featured_image_reuses_attachment_for_same_feed_title(): void {
		$existing_id = $this->upload_attachment( 'Breaking news' );
		$post_id     = self::factory()->post->create();
		$result      = false;

		$this->assertTrue( $this->import->try_reuse_existing_featured_image( $result, '<svg onload=alert(document.domain)>Breaking news', $post_id ) );
		$this->assertSame( $existing_id, (int) get_post_thumbnail_id( $post_id ) );
	}

	/**
	 * A title made only of markup never reuses an unrelated attachment.
	 */
	public function test_markup_only_title_does_not_reuse_unrelated_attachment(): void {
		$unrelated_id = $this->upload_attachment( 'Unrelated image' );
		$title        = '<img src="x.jpg">';
		$post_id      = self::factory()->post->create();
		$result       = false;

		$this->assertFalse( $this->import->try_reuse_existing_featured_image( $result, $title, $post_id ) );
		$this->assertSame( 0, (int) get_post_thumbnail_id( $post_id ) );
		$this->assertNotSame( $unrelated_id, $this->save_featured_image( $title )->ID );
	}

	/**
	 * A literal less-than sign in a title is kept as text, so distinct titles stay distinct.
	 */
	public function test_featured_image_title_keeps_literal_less_than(): void {
		$attachment = $this->save_featured_image( 'Price <$10 deals' );
		$post_id    = self::factory()->post->create();
		$result     = false;

		$this->assertSame( 'Price &lt;$10 deals', $attachment->post_title );
		$this->assertFalse( $this->import->try_reuse_existing_featured_image( $result, 'Price <$20 deals', $post_id ) );
	}

	/**
	 * An attachment-type import does not turn another user's attachment with the same title into its record.
	 */
	public function test_attachment_import_does_not_reuse_attachment_its_author_cannot_edit(): void {
		$existing_id = $this->upload_attachment( 'Shared title' );
		$author_id   = self::factory()->user->create( array( 'role' => 'author' ) );

		$attachment_id = $this->save_attachment_record( 'Shared title', $author_id, $author_id );

		$this->assertNotSame( $existing_id, $attachment_id );
		$this->assertSame( $author_id, (int) get_post_field( 'post_author', $attachment_id ) );
	}

	/**
	 * An attachment-type import still reuses an attachment with the same title that its author may edit.
	 */
	public function test_attachment_import_reuses_attachment_its_author_can_edit(): void {
		$existing_id = $this->upload_attachment( 'Shared title' );

		$this->assertSame( $existing_id, $this->save_attachment_record( 'Shared title', get_current_user_id(), get_current_user_id() ) );
	}

	/**
	 * Reuse is decided by the import author, even when the record is imported under another user's name.
	 */
	public function test_attachment_import_checks_the_job_author_not_the_record_author(): void {
		$owner_id    = self::factory()->user->create( array( 'role' => 'author' ) );
		$existing_id = $this->upload_attachment( 'Shared title' );
		wp_update_post(
			array(
				'ID'          => $existing_id,
				'post_author' => $owner_id,
				'post_status' => 'private',
			)
		);
		$editor = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$editor->add_cap( 'edit_private_posts', false );

		$this->assertTrue( user_can( $owner_id, 'edit_post', $existing_id ) );
		$this->assertFalse( user_can( $editor, 'edit_post', $existing_id ) );
		$this->assertNotSame( $existing_id, $this->save_attachment_record( 'Shared title', $owner_id, $editor->ID ) );
	}

	/**
	 * Upload a test image as an attachment with the given title.
	 *
	 * @param string $title Attachment title.
	 *
	 * @return int Attachment ID.
	 */
	private function upload_attachment( string $title ): int {
		$attachment_id          = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->attachment_ids[] = $attachment_id;

		wp_update_post(
			array(
				'ID'         => $attachment_id,
				'post_title' => $title,
			)
		);

		return $attachment_id;
	}

	/**
	 * Save a generated JPEG as a new post's featured image and return the attachment.
	 *
	 * @param string $title Feed item title passed to the importer.
	 *
	 * @return WP_Post
	 */
	private function save_featured_image( string $title ): WP_Post {
		$post_id = self::factory()->post->create();
		$method  = new ReflectionMethod( $this->import, 'try_save_featured_image' );
		$method->setAccessible( true );

		$import_info = array();
		$this->assertNotFalse( $method->invokeArgs( $this->import, array( 'data:image/jpeg;base64,' . base64_encode( $this->jpeg_bytes() ), $post_id, $title, &$import_info ) ) );

		$attachment_id          = (int) get_post_thumbnail_id( $post_id );
		$this->attachment_ids[] = $attachment_id;

		$attachment = get_post( $attachment_id );
		$this->assertInstanceOf( WP_Post::class, $attachment );

		return $attachment;
	}

	/**
	 * Save a generated JPEG as the record of an attachment-type import.
	 *
	 * @param string $title       Feed item title passed to the importer.
	 * @param int    $post_author Author of the imported record.
	 * @param int    $job_author  Author of the import job.
	 *
	 * @return int Attachment ID.
	 */
	private function save_attachment_record( string $title, int $post_author, int $job_author ): int {
		$method = new ReflectionMethod( $this->import, 'try_save_featured_image' );
		$method->setAccessible( true );

		$import_info   = array();
		$post_data     = array(
			'post_title'  => $title,
			'post_author' => $post_author,
		);
		$attachment_id = $method->invokeArgs( $this->import, array( 'data:image/jpeg;base64,' . base64_encode( $this->jpeg_bytes() ), 0, $title, &$import_info, $post_data, $job_author ) );

		$this->assertIsInt( $attachment_id );
		$this->attachment_ids[] = $attachment_id;

		return $attachment_id;
	}

	/**
	 * Build a small JPEG.
	 *
	 * @return string JPEG bytes.
	 */
	private function jpeg_bytes(): string {
		ob_start();
		imagejpeg( imagecreatetruecolor( 8, 8 ) );

		return (string) ob_get_clean();
	}
}
