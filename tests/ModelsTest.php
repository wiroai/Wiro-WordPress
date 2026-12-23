<?php
/**
 * Unit tests for Wiro_AI_Models.
 *
 * @package WiroAI
 */

use PHPUnit\Framework\TestCase;

/**
 * Request building, slugs, outputs and URL checks.
 */
final class ModelsTest extends TestCase {

	/**
	 * A parameter field as parameter_items() returns it.
	 *
	 * @param string $id       Parameter ID.
	 * @param string $type     Parameter type.
	 * @param bool   $required Whether the model requires it.
	 * @param string $fallback Default value.
	 * @param array  $options  Menu options.
	 * @return array
	 */
	private static function item( $id, $type, $required = false, $fallback = '', array $options = array() ) {
		return array(
			'id'       => $id,
			'type'     => $type,
			'required' => $required,
			'default'  => $fallback,
			'options'  => $options,
		);
	}

	/**
	 * Slugs and model page URLs become lowercase owner/project slugs.
	 */
	public function test_normalize_slug_accepts_slugs_and_urls() {
		$this->assertSame( 'google/nano-banana-2-1', Wiro_AI_Models::normalize_slug( 'google/nano-banana-2-1' ) );
		$this->assertSame( 'google/nano-banana-2-1', Wiro_AI_Models::normalize_slug( ' Google/Nano-Banana-2-1/ ' ) );
		$this->assertSame( 'bytedance/seedream-v5-lite', Wiro_AI_Models::normalize_slug( 'https://wiro.ai/models/bytedance/seedream-v5-lite' ) );
		$this->assertSame( 'openai/gpt-image-2', Wiro_AI_Models::normalize_slug( 'https://api.wiro.ai/v1/Run/openai/gpt-image-2' ) );
		$this->assertSame( 'pruna/p-image', Wiro_AI_Models::normalize_slug( 'https://wiro.ai/models/pruna/p-image?tab=api#run' ) );
	}

	/**
	 * A model its maker shut down is replaced from its shutdown date on.
	 */
	public function test_current_slug_replaces_shut_down_models() {
		$before = strtotime( '2026-12-10 23:59:59 UTC' );
		$after  = strtotime( '2026-12-11 00:00:00 UTC' );
		$this->assertSame( 'openai/gpt-5-nano', Wiro_AI_Models::current_slug( 'openai/gpt-5-nano', $before ) );
		$this->assertSame( 'openai/gpt-6-luna', Wiro_AI_Models::current_slug( 'openai/gpt-5-nano', $after ) );
		$this->assertSame( 'openai/gpt-6-1-terra', Wiro_AI_Models::current_slug( 'openai/gpt-5-mini', $after ) );
		$this->assertSame( 'openai/gpt-image-2', Wiro_AI_Models::current_slug( 'openai/gpt-image-2', strtotime( '2027-02-09 23:59:59 UTC' ) ) );
		$this->assertSame( 'openai/gpt-image-2-6-sunburst', Wiro_AI_Models::current_slug( 'openai/gpt-image-2', strtotime( '2027-02-10 00:00:00 UTC' ) ) );
		$this->assertSame( 'openai/gpt-image-2-6-sunburst-custom', Wiro_AI_Models::current_slug( 'openai/gpt-image-2-custom', strtotime( '2027-02-10 00:00:00 UTC' ) ) );
		$this->assertSame( 'openai/gpt-5-4-nano', Wiro_AI_Models::current_slug( 'openai/gpt-5-4-nano', strtotime( '2027-03-31 23:59:59 UTC' ) ) );
		$this->assertSame( 'openai/gpt-6-luna', Wiro_AI_Models::current_slug( 'openai/gpt-5-4-nano', strtotime( '2027-04-01 00:00:00 UTC' ) ) );
		$this->assertSame( 'fireredteam/firered-image-edit', Wiro_AI_Models::current_slug( 'fireredteam/firered-image-edit', strtotime( '2026-12-13 23:59:59 UTC' ) ) );
		$this->assertSame( 'fireredteam/firered-image-edit-1-1', Wiro_AI_Models::current_slug( 'fireredteam/firered-image-edit', strtotime( '2026-12-14 00:00:00 UTC' ) ) );
		$this->assertSame( 'kandinskylab/kandinsky-imagesr-2-0', Wiro_AI_Models::current_slug( 'wiroai/flux-upscaler', strtotime( '2026-12-14 00:00:00 UTC' ) ) );
		$this->assertSame( 'black-forest-labs/flux-1-fill-dev', Wiro_AI_Models::current_slug( 'black-forest-labs/flux-1-fill-dev', strtotime( '2026-12-13 23:59:59 UTC' ) ) );
		$this->assertSame( 'fireredteam/firered-image-edit-1-1', Wiro_AI_Models::current_slug( 'black-forest-labs/flux-1-fill-dev', strtotime( '2026-12-14 00:00:00 UTC' ) ) );
		$this->assertSame( 'google/gemini-3-1-tts', Wiro_AI_Models::current_slug( 'google/gemini-3-1-tts', strtotime( '2026-12-16 23:59:59 UTC' ) ) );
		$this->assertSame( 'google/gemini-3-8-flash-tts', Wiro_AI_Models::current_slug( 'google/gemini-3-1-tts', strtotime( '2026-12-17 00:00:00 UTC' ) ) );
		$this->assertSame( 'google/gemini-3-8-flash-tts', Wiro_AI_Models::current_slug( 'google/gemini-2-5-tts', strtotime( '2026-12-17 00:00:00 UTC' ) ) );
		$this->assertSame( 'fireredteam/firered-image-edit-1-1', Wiro_AI_Models::current_slug( 'fireredteam/firered-image-edit-1-1', $after ) );
		$this->assertSame( 'google/nano-banana-2-1', Wiro_AI_Models::current_slug( 'google/nano-banana-2-1', $after ) );
		$this->assertSame( '', Wiro_AI_Models::current_slug( '' ) );
		foreach ( Wiro_AI_Models::REPLACED as $slug => $replacement ) {
			$this->assertSame( $slug, Wiro_AI_Models::normalize_slug( $slug ) );
			$this->assertSame( $replacement[0], Wiro_AI_Models::normalize_slug( $replacement[0] ) );
			$this->assertArrayNotHasKey( $replacement[0], Wiro_AI_Models::REPLACED );
			$this->assertNotFalse( strtotime( $replacement[1] . ' 00:00:00 UTC' ) );
		}
	}

	/**
	 * Anything that is not owner/project is rejected.
	 */
	public function test_normalize_slug_rejects_bad_values() {
		foreach ( array( '', 'nano-banana', 'a/b/c', '../etc', 'owner/mo del', '-owner/model', 'owner/<b>' ) as $value ) {
			$this->assertSame( '', Wiro_AI_Models::normalize_slug( $value ), $value );
		}
	}

	/**
	 * The built-in model list is well formed.
	 */
	public function test_catalog_keys_are_valid_slugs_and_include_the_default() {
		$catalog = Wiro_AI_Models::catalog();
		$this->assertArrayHasKey( Wiro_AI_Models::DEFAULT_MODEL, $catalog );
		foreach ( $catalog as $slug => $model ) {
			$this->assertSame( $slug, Wiro_AI_Models::normalize_slug( $slug ) );
			$this->assertNotEmpty( $model['label'] );
		}
		$this->assertTrue( Wiro_AI_Models::is_ratio( Wiro_AI_Models::DEFAULT_RATIO ) );
	}

	/**
	 * Tool/Detail parameter groups become a flat list.
	 */
	public function test_parameter_items_flattens_groups_and_options() {
		$tool  = array(
			'parameters' => array(
				array(
					'items' => array(
						array(
							'id'           => 'prompt',
							'type'         => 'textarea',
							'required'     => true,
							'defaultvalue' => 'A sample prompt',
						),
						array(
							'id'           => 'aspectRatio',
							'type'         => 'select',
							'required'     => false,
							'defaultvalue' => '16:9',
							'options'      => array(
								array(
									'text'  => '16:9',
									'value' => '16:9',
								),
								array(
									'text'  => '1:1',
									'value' => '1:1',
								),
							),
						),
						'not an item',
					),
				),
				array( 'items' => array( array( 'type' => 'number' ) ) ),
			),
		);
		$items = Wiro_AI_Models::parameter_items( $tool );
		$this->assertCount( 2, $items );
		$this->assertSame( array( '16:9', '1:1' ), $items[1]['options'] );
		$this->assertTrue( $items[0]['required'] );
		$this->assertSame( array(), Wiro_AI_Models::parameter_items( null ) );
	}

	/**
	 * Only required menus, numbers and checkboxes get their defaults.
	 */
	public function test_build_params_fills_required_defaults_only() {
		$items  = array(
			self::item( 'inputImage', 'combinefileinput', false, 'https://cdn.wiro.ai/sample.png' ),
			self::item( 'prompt', 'textarea', true, 'Sample prompt' ),
			self::item( 'resolution', 'select', true, '1K', array( '1K', '2K' ) ),
			self::item( 'samples', 'number', true, '1' ),
			self::item( 'guidance', 'float', true, '3.0' ),
			self::item( 'seed', 'text', true, '42' ),
			self::item( 'steps', 'number', false, '30' ),
		);
		$params = Wiro_AI_Models::build_params( $items, 'A red fox', '16:9' );
		$this->assertSame(
			array(
				'resolution' => '1K',
				'samples'    => 1,
				'guidance'   => 3.0,
				'prompt'     => 'A red fox',
			),
			$params
		);
	}

	/**
	 * A model that needs a negative prompt gets its own; an optional one is left out.
	 */
	public function test_build_params_fills_a_required_negative_prompt() {
		$required = array( self::item( 'prompt', 'textarea', true, 'Sample' ), self::item( 'negativePrompt', 'textarea', true, 'blurry' ) );
		$this->assertSame( 'blurry', Wiro_AI_Models::build_params( $required, 'A red fox', '1:1' )['negativePrompt'] );
		$optional = array( self::item( 'prompt', 'textarea', true, 'Sample' ), self::item( 'negativePrompt', 'textarea', false, 'blurry' ) );
		$this->assertArrayNotHasKey( 'negativePrompt', Wiro_AI_Models::build_params( $optional, 'A red fox', '1:1' ) );
	}

	/**
	 * Wiro AI uses the default of every setting a run leaves out, except the
	 * prompt and the input fields.
	 */
	public function test_with_defaults() {
		$items = array(
			self::item( 'inputImage', 'combinefileinput', false, 'https://cdn.wiro.ai/sample.png' ),
			self::item( 'inputText', 'textarea', false, 'Sample text' ),
			self::item( 'mask', 'fileinput', false, 'sample.png' ),
			self::item( 'prompt', 'textarea', false, 'Sample prompt' ),
			self::item( 'resolution', 'select', false, '1K', array( '1K', '2K' ) ),
			self::item( 'samples', 'number', false, '1' ),
			self::item( 'thinking', 'checkbox', false, '' ),
			self::item( 'search', 'checkbox', false, '--search' ),
		);
		$this->assertSame(
			array(
				'samples'    => 3,
				'resolution' => '1K',
				'thinking'   => 'false',
				'search'     => 'true',
			),
			Wiro_AI_Models::with_defaults( $items, array( 'samples' => 3 ) )
		);
		$this->assertSame( array( 'samples' => 3 ), Wiro_AI_Models::with_defaults( array(), array( 'samples' => 3 ) ) );
	}

	/**
	 * A supported ratio goes straight to the ratio menu.
	 */
	public function test_build_params_uses_the_ratio_menu() {
		$items  = array( self::item( 'ratio', 'select', true, '1:1', array( '1:1', '3:2', '16:9' ) ) );
		$params = Wiro_AI_Models::build_params( $items, 'x', '3:2' );
		$this->assertSame( '3:2', $params['ratio'] );
	}

	/**
	 * An unsupported ratio falls back to the closest option.
	 */
	public function test_build_params_picks_the_closest_ratio() {
		$items = array( self::item( 'aspectRatio', 'select', false, 'auto', array( 'auto', '16:9', '9:16', '1:1' ) ) );
		$this->assertSame( '16:9', Wiro_AI_Models::build_params( $items, 'x', '3:2' )['aspectRatio'] );
		$this->assertSame( '9:16', Wiro_AI_Models::build_params( $items, 'x', '2:3' )['aspectRatio'] );
		$this->assertSame( '1:1', Wiro_AI_Models::build_params( $items, 'x', '1:1' )['aspectRatio'] );
	}

	/**
	 * Models without a ratio menu get a width and height.
	 */
	public function test_build_params_sets_width_and_height_without_a_ratio_menu() {
		$items  = array(
			self::item( 'width', 'number', false, '1024' ),
			self::item( 'height', 'number', false, '1024' ),
		);
		$params = Wiro_AI_Models::build_params( $items, 'x', '16:9' );
		$this->assertSame( 1360, $params['width'] );
		$this->assertSame( 768, $params['height'] );
		foreach ( Wiro_AI_Models::RATIOS as $ratio ) {
			list( $width, $height ) = Wiro_AI_Models::dimensions( $ratio );
			$this->assertSame( 0, $width % 16, $ratio );
			$this->assertSame( 0, $height % 16, $ratio );
			$this->assertLessThanOrEqual( 1024 * 1024, $width * $height, $ratio );
		}
	}

	/**
	 * Presets apply only when the model accepts the value.
	 */
	public function test_build_params_applies_presets_the_model_accepts() {
		$items  = array( self::item( 'quality', 'select', true, 'low', array( 'low', 'medium', 'high' ) ) );
		$params = Wiro_AI_Models::build_params(
			$items,
			'x',
			'1:1',
			array(
				'quality' => 'medium',
				'unknown' => 'value',
			)
		);
		$this->assertSame( 'medium', $params['quality'] );
		$this->assertArrayNotHasKey( 'unknown', $params );

		$params = Wiro_AI_Models::build_params( $items, 'x', '1:1', array( 'quality' => 'ultra' ) );
		$this->assertSame( 'low', $params['quality'] );

		$params = Wiro_AI_Models::build_params( array(), 'x', '1:1', array( 'quality' => 'medium' ) );
		$this->assertSame(
			array(
				'quality' => 'medium',
				'prompt'  => 'x',
			),
			$params
		);
	}

	/**
	 * The first image output is picked.
	 */
	public function test_pick_image_output_skips_text_outputs() {
		$outputs = array(
			array(
				'contenttype' => 'raw',
				'content'     => array( 'raw' => 'text' ),
			),
			array(
				'contenttype' => 'image/png',
				'url'         => 'https://cdn1.wiro.ai/a/b/0.png',
			),
		);
		$this->assertSame(
			array(
				'url'  => 'https://cdn1.wiro.ai/a/b/0.png',
				'type' => 'image/png',
			),
			Wiro_AI_Models::pick_image_output( $outputs )
		);
		$this->assertSame( 'https://cdn1.wiro.ai/x.webp', Wiro_AI_Models::pick_image_output( array( array( 'url' => 'https://cdn1.wiro.ai/x.webp' ) ) )['url'] );
		$this->assertNull( Wiro_AI_Models::pick_image_output( array( array( 'url' => 'https://cdn1.wiro.ai/x.mp4' ) ) ) );
		$this->assertNull( Wiro_AI_Models::pick_image_output( 'nope' ) );
	}

	/**
	 * Only HTTPS Wiro AI hosts are trusted for downloads.
	 */
	public function test_is_wiro_file_url() {
		$this->assertTrue( Wiro_AI_Models::is_wiro_file_url( 'https://cdn1.wiro.ai/uploads/0.png' ) );
		$this->assertTrue( Wiro_AI_Models::is_wiro_file_url( 'https://wiro.ai/file.png' ) );
		foreach ( array(
			'http://cdn1.wiro.ai/0.png',
			'https://wiro.ai.example.com/0.png',
			'https://evilwiro.ai/0.png',
			'https://cdn1.wiro.ai:8443/0.png',
			'https://user@cdn1.wiro.ai/0.png',
			'file:///etc/passwd',
			'',
		) as $url ) {
			$this->assertFalse( Wiro_AI_Models::is_wiro_file_url( $url ), $url );
		}
	}

	/**
	 * The file extension comes from the URL or the content type.
	 */
	public function test_image_extension() {
		$this->assertSame( 'jpg', Wiro_AI_Models::image_extension( 'https://cdn1.wiro.ai/a.jpeg', '' ) );
		$this->assertSame( 'webp', Wiro_AI_Models::image_extension( 'https://cdn1.wiro.ai/a.webp?x=1', 'image/png' ) );
		$this->assertSame( 'png', Wiro_AI_Models::image_extension( 'https://cdn1.wiro.ai/a', 'image/png' ) );
		$this->assertSame( 'jpg', Wiro_AI_Models::image_extension( 'https://cdn1.wiro.ai/a.bin', 'image/jpeg' ) );
		$this->assertSame( 'png', Wiro_AI_Models::image_extension( 'https://cdn1.wiro.ai/a', '' ) );
	}

	/**
	 * Task statuses map to the stages the editor shows.
	 */
	public function test_status_stage() {
		$this->assertSame( 'queued', Wiro_AI_Models::status_stage( 'task_queue' ) );
		$this->assertSame( 'preparing', Wiro_AI_Models::status_stage( 'task_assign' ) );
		$this->assertSame( 'generating', Wiro_AI_Models::status_stage( 'task_start' ) );
		$this->assertSame( 'finishing', Wiro_AI_Models::status_stage( 'task_postprocess_start' ) );
		$this->assertSame( 'done', Wiro_AI_Models::status_stage( 'task_postprocess_end' ) );
		$this->assertSame( 'queued', Wiro_AI_Models::status_stage( 'something_new' ) );
	}

	/**
	 * Common values go to the fields each model has for them.
	 */
	public function test_build_run_params_maps_common_values() {
		$items  = array(
			self::item( 'inputImage', 'combinefileinput' ),
			self::item( 'prompt', 'textarea', true ),
			self::item( 'voice', 'select', true, 'alice', array( 'alice', 'brian' ) ),
			self::item( 'outscale', 'float', false, '2.0' ),
		);
		$params = Wiro_AI_Models::build_run_params(
			$items,
			array(
				'prompt'    => 'Read this',
				'image_url' => 'https://cdn1.wiro.ai/a.png',
				'voice'     => 'brian',
				'scale'     => '4',
			)
		);
		$this->assertSame( array( 'https://cdn1.wiro.ai/a.png' ), $params['inputImage'] );
		$this->assertSame( 'brian', $params['voice'] );
		$this->assertSame( 4.0, $params['outscale'] );
		$this->assertSame( 'Read this', $params['prompt'] );

		$params = Wiro_AI_Models::build_run_params( $items, array( 'voice' => 'nobody' ) );
		$this->assertSame( 'alice', $params['voice'] );
		$this->assertArrayNotHasKey( 'prompt', $params );
	}

	/**
	 * A "scale" menu of factors takes the upscale factor; a guidance scale does not.
	 */
	public function test_build_run_params_scale_menu() {
		$menu = array(
			self::item( 'inputImage', 'combinefileinput', true ),
			self::item( 'scale', 'select', false, '4', array( '4', '2', '1' ) ),
		);
		$this->assertSame( '2', Wiro_AI_Models::build_run_params( $menu, array( 'scale' => '2' ) )['scale'] );
		$this->assertArrayNotHasKey( 'scale', Wiro_AI_Models::build_run_params( $menu, array( 'scale' => '8' ) ) );

		$guidance = array(
			self::item( 'inputImage', 'combinefileinput', true ),
			self::item( 'scale', 'float', false, '3.5' ),
		);
		$this->assertArrayNotHasKey( 'scale', Wiro_AI_Models::build_run_params( $guidance, array( 'scale' => '4' ) ) );

		$both   = array(
			self::item( 'scale', 'select', false, '4', array( '4', '2' ) ),
			self::item( 'outscale', 'float', false, '2.0' ),
		);
		$params = Wiro_AI_Models::build_run_params( $both, array( 'scale' => '4' ) );
		$this->assertSame( 4.0, $params['outscale'] );
		$this->assertArrayNotHasKey( 'scale', $params );
	}

	/**
	 * A voice matches its menu in any case, and a required voice list gets its default.
	 */
	public function test_build_run_params_voice_case_and_list() {
		$items  = array(
			self::item( 'prompt', 'textarea', true ),
			self::item( 'voice', 'multiselect', true, 'achernar', array( 'achernar', 'fenrir' ) ),
			self::item( 'style', 'textarea' ),
		);
		$params = Wiro_AI_Models::build_run_params(
			$items,
			array(
				'prompt' => 'Hello',
				'voice'  => 'Fenrir',
			)
		);
		$this->assertSame(
			array(
				'voice'  => 'fenrir',
				'prompt' => 'Hello',
			),
			$params
		);
		$this->assertSame( 'achernar', Wiro_AI_Models::build_run_params( $items, array( 'prompt' => 'Hello' ) )['voice'] );
		$this->assertSame( 'achernar', Wiro_AI_Models::build_run_params( $items, array( 'voice' => 'nobody' ) )['voice'] );
		$this->assertSame( 'fenrir', Wiro_AI_Models::match_option( 'FENRIR', array( 'achernar', 'fenrir' ) ) );
		$this->assertSame( 'Fenrir', Wiro_AI_Models::match_option( 'Fenrir', array( 'fenrir', 'Fenrir' ) ) );
		$this->assertSame( '', Wiro_AI_Models::match_option( 'nobody', array( 'achernar', 'fenrir' ) ) );
	}

	/**
	 * File URLs follow the type of the file field.
	 */
	public function test_build_run_params_file_types() {
		$url = 'https://cdn1.wiro.ai/a.png';
		$this->assertSame( $url, Wiro_AI_Models::build_run_params( array( self::item( 'inputImage', 'fileinput' ) ), array( 'image_url' => $url ) )['inputImageUrl'] );
		$this->assertSame( $url, Wiro_AI_Models::build_run_params( array( self::item( 'inputImageMultiple', 'multifileinput' ) ), array( 'image_url' => $url ) )['inputImageUrlMultiple'] );
		$picked = Wiro_AI_Models::build_run_params(
			array(
				self::item( 'inputImageMask', 'combinefileinput' ),
				self::item( 'inputImage', 'combinefileinput' ),
			),
			array( 'image_url' => $url )
		);
		$this->assertArrayHasKey( 'inputImage', $picked );
		$this->assertArrayNotHasKey( 'inputImageMask', $picked );
	}

	/**
	 * The prompt goes to the field named for it, or the first required text area.
	 */
	public function test_prompt_id() {
		$this->assertSame( 'text', Wiro_AI_Models::prompt_id( array( self::item( 'text', 'textarea', true ) ) ) );
		$this->assertSame( 'script', Wiro_AI_Models::prompt_id( array( self::item( 'style', 'text' ), self::item( 'script', 'textarea' ) ) ) );
		$this->assertSame( 'body', Wiro_AI_Models::prompt_id( array( self::item( 'body', 'textarea', true ) ) ) );
		$this->assertSame( 'prompt', Wiro_AI_Models::prompt_id( array() ) );
	}

	/**
	 * Voices come from the voice menu.
	 */
	public function test_voices() {
		$voices = Wiro_AI_Models::voices( array( self::item( 'voice', 'select', true, 'alice', array( 'alice', 'brian' ) ) ) );
		$this->assertSame( array( 'alice', 'brian' ), $voices['options'] );
		$this->assertSame( 'alice', $voices['default'] );
		$this->assertSame( array(), Wiro_AI_Models::voices( array() )['options'] );
	}

	/**
	 * Audio outputs are found by type or extension.
	 */
	public function test_pick_audio_output() {
		$outputs = array(
			array(
				'contenttype' => 'application/json',
				'url'         => 'https://cdn1.wiro.ai/a.json',
			),
			array( 'url' => 'https://cdn1.wiro.ai/a.mp3' ),
		);
		$this->assertSame( 'https://cdn1.wiro.ai/a.mp3', Wiro_AI_Models::pick_output( $outputs, 'audio' )['url'] );
		$this->assertNull( Wiro_AI_Models::pick_output( $outputs, 'image' ) );
		$this->assertSame( 'mp3', Wiro_AI_Models::audio_extension( 'https://cdn1.wiro.ai/a', 'audio/mpeg' ) );
		$this->assertSame( 'wav', Wiro_AI_Models::audio_extension( 'https://cdn1.wiro.ai/a.wav', '' ) );
	}
}
