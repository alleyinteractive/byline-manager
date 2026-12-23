<?php
/**
 * Byline Meta Tests
 *
 * @package Byline_Manager
 */

declare(strict_types=1);

namespace Byline_Manager;

use Mantle\Testing\Concerns\Refresh_Database;
use Mantle\Testkit\Test_Case;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Test the registered byline post meta.
 */
class Test_Byline_Meta extends Test_Case {
	use Refresh_Database;

	/**
	 * Save byline meta through the posts REST endpoint.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $byline  Byline meta.
	 * @return WP_REST_Response
	 */
	private function save_byline( int $post_id, array $byline ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_param( 'meta', [ 'byline' => $byline ] );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Build byline meta with a single text entry.
	 *
	 * @param string $text Text byline.
	 * @return array
	 */
	private function text_byline( string $text ): array {
		return [
			'profiles' => [
				[
					'type' => 'text',
					'atts' => [ 'text' => $text ],
				],
			],
		];
	}

	public function test_rest_save_removes_disallowed_markup_from_text(): void {
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'editor' ] ) );
		$post_id = static::factory()->post->create();

		$response = $this->save_byline( $post_id, $this->text_byline( '<em>Staff</em> <form>Report</form>' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $this->text_byline( '<em>Staff</em> Report' ), get_post_meta( $post_id, 'byline', true ) );
	}

	public function test_rest_save_keeps_plain_text_as_typed(): void {
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'editor' ] ) );
		$post_id = static::factory()->post->create();
		$byline  = $this->text_byline( "Smith & O'Neil \"Wire\"" );

		$response = $this->save_byline( $post_id, $byline );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $byline, get_post_meta( $post_id, 'byline', true ) );
	}

	public function test_rest_save_requires_permission_to_edit_the_post(): void {
		$post_id = static::factory()->post->create();
		wp_set_current_user( static::factory()->user->create( [ 'role' => 'contributor' ] ) );

		$response = $this->save_byline( $post_id, $this->text_byline( 'Staff' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertFalse( current_user_can( 'edit_post_meta', $post_id, 'byline' ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, 'byline' ) );
	}

	public function test_ids_are_cast_and_additional_data_is_kept(): void {
		$post_id = static::factory()->post->create();

		update_post_meta(
			$post_id,
			'byline',
			[
				'profiles' => [
					[
						'type' => 'byline_id',
						'atts' => [
							'term_id' => '12',
							'post_id' => '34abc',
							'role'    => 'Editor',
						],
					],
				],
				'source'   => 'import',
			]
		);

		$this->assertSame(
			[
				'profiles' => [
					[
						'type' => 'byline_id',
						'atts' => [
							'term_id' => 12,
							'post_id' => 34,
							'role'    => 'Editor',
						],
					],
				],
				'source'   => 'import',
			],
			get_post_meta( $post_id, 'byline', true )
		);
	}

	public function test_non_array_value_is_discarded(): void {
		$post_id = static::factory()->post->create();

		update_post_meta( $post_id, 'byline', 'not a byline' );

		$this->assertSame( [], get_post_meta( $post_id, 'byline', true ) );
	}
}
