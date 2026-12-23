<?php
/**
 * Unit tests for Wiro_AI_Catalog.
 *
 * @package WiroAI
 */

use PHPUnit\Framework\TestCase;

/**
 * Model lists, model details and the price line.
 */
final class CatalogTest extends TestCase {

	/**
	 * Every test starts with the first key and nothing kept.
	 */
	protected function setUp(): void {
		$GLOBALS['wiro_ai_test_transients'] = array();
		Wiro_AI_Settings::$key              = 'key-a';
		Wiro_AI_Settings::$secret           = '';
		Wiro_AI_Client::$reads              = 0;
	}

	/**
	 * A model list as models() returns it.
	 *
	 * @return array
	 */
	private static function model_list() {
		$entry = array(
			'value' => 'openai/gpt-image-2',
			'label' => 'openai/gpt-image-2 · from $0.003',
			'title' => 'GPT Image 2',
			'price' => 'from $0.003',
		);
		return array(
			'recommended' => array( $entry ),
			'all'         => array(),
			'complete'    => true,
		);
	}

	/**
	 * A kept answer comes back as it was, and nothing kept is nothing to use.
	 */
	public function test_kept_answer_is_used() {
		$this->assertNull( Wiro_AI_Catalog::kept( 'wiro_ai_models_image' ) );
		Wiro_AI_Catalog::keep( 'wiro_ai_models_image', self::model_list() );
		$this->assertSame( self::model_list(), Wiro_AI_Catalog::kept( 'wiro_ai_models_image' ) );
	}

	/**
	 * An answer of another version is not used: a list holds the price texts
	 * of that version. Versions up to 1.1.4 kept no version, 1.1.5 no account.
	 */
	public function test_answer_of_another_version_is_not_used() {
		Wiro_AI_Catalog::keep( 'wiro_ai_models_image', self::model_list() );
		$answer = get_transient( 'wiro_ai_models_image' );

		set_transient( 'wiro_ai_models_image', array_merge( $answer, array( 'version' => '1.1.5' ) ) );
		$this->assertNull( Wiro_AI_Catalog::kept( 'wiro_ai_models_image' ) );
		set_transient( 'wiro_ai_models_image', array_merge( self::model_list(), array( 'version' => WIRO_AI_VERSION ) ) );
		$this->assertNull( Wiro_AI_Catalog::kept( 'wiro_ai_models_image' ) );
		set_transient( 'wiro_ai_models_image', self::model_list() );
		$this->assertNull( Wiro_AI_Catalog::kept( 'wiro_ai_models_image' ) );
	}

	/**
	 * An answer read with another key or secret is not used, and neither is
	 * kept beside it.
	 */
	public function test_answer_of_another_account_is_not_used() {
		Wiro_AI_Settings::$secret = 'secret-a';
		Wiro_AI_Catalog::keep( 'wiro_ai_models_image', self::model_list() );
		$this->assertStringNotContainsString( 'key-a', implode( ' ', array_filter( get_transient( 'wiro_ai_models_image' ), 'is_string' ) ) );
		$this->assertStringNotContainsString( 'secret-a', implode( ' ', array_filter( get_transient( 'wiro_ai_models_image' ), 'is_string' ) ) );

		Wiro_AI_Settings::$key = 'key-b';
		$this->assertNull( Wiro_AI_Catalog::kept( 'wiro_ai_models_image' ) );
		Wiro_AI_Settings::$key    = 'key-a';
		Wiro_AI_Settings::$secret = 'secret-b';
		$this->assertNull( Wiro_AI_Catalog::kept( 'wiro_ai_models_image' ) );
		Wiro_AI_Settings::$secret = 'secret-a';
		$this->assertSame( self::model_list(), Wiro_AI_Catalog::kept( 'wiro_ai_models_image' ) );
	}

	/**
	 * A discount belongs to the account, so another key reads the model again.
	 */
	public function test_detail_is_read_again_with_another_key() {
		$tool                  = array(
			'title'        => 'Example',
			'dynamicprice' => '[{"inputs":{},"price":0.1,"priceMethod":"per-run"}]',
		);
		Wiro_AI_Client::$tools = array(
			'key-a' => array( 'wiro/example' => array_merge( $tool, array( 'discount' => 50 ) ) ),
			'key-b' => array( 'wiro/example' => $tool ),
		);

		$this->assertSame( 50.0, Wiro_AI_Catalog::detail( 'wiro/example' )['discount'] );
		$this->assertSame( 50.0, Wiro_AI_Catalog::detail( 'wiro/example' )['discount'] );
		$this->assertSame( 1, Wiro_AI_Client::$reads );

		Wiro_AI_Settings::$key = 'key-b';
		$this->assertSame( 0.0, Wiro_AI_Catalog::detail( 'wiro/example' )['discount'] );
		$this->assertSame( 2, Wiro_AI_Client::$reads );
	}

	/**
	 * A Tool/Detail record with one group of settings.
	 *
	 * @param string $prices "dynamicprice".
	 * @param array  $items  Settings: id => type and default.
	 * @return array
	 */
	private static function tool( $prices, array $items ) {
		$fields = array();
		foreach ( $items as $id => list( $type, $default ) ) {
			$fields[] = array(
				'id'           => $id,
				'type'         => $type,
				'required'     => 'prompt' === $id,
				'defaultvalue' => $default,
			);
		}
		return array(
			'dynamicprice' => $prices,
			'parameters'   => array( array( 'items' => $fields ) ),
		);
	}

	/**
	 * A price can hang on a setting the run leaves out. Wiro AI then uses the
	 * model's default, and so does the price line.
	 */
	public function test_quote_uses_the_defaults_of_settings_left_out() {
		Wiro_AI_Client::$tools = array(
			'key-a' => array(
				'google/nano-banana-pro' => self::tool(
					'[{"inputs":{"resolution":"1K"},"price":0.14,"priceMethod":"per-output-file"},{"inputs":{"resolution":"4K"},"price":0.24,"priceMethod":"per-output-file"}]',
					array(
						'inputImage' => array( 'combinefileinput', 'https://cdn.wiro.ai/sample.png' ),
						'prompt'     => array( 'textarea', 'A sample' ),
						'resolution' => array( 'select', '1K' ),
					)
				),
			),
		);
		foreach ( array( 'image', 'edit' ) as $task ) {
			$quote = Wiro_AI_Catalog::quote( $task, 'google/nano-banana-pro', array( 'ratio' => '16:9' ) );
			$this->assertSame( array( 0.14, false, '$0.14' ), array( $quote['amount'], $quote['approximate'], $quote['label'] ), $task );
		}
	}

	/**
	 * Where the size of the input image counts, it comes from the Media Library.
	 */
	public function test_quote_counts_the_blocks_of_the_image() {
		Wiro_AI_Client::$tools               = array(
			'key-a' => array(
				'black-forest-labs/flux-2-pro' => self::tool(
					'[{"inputs":{"inputImage":"QUANTITY:0"},"price":0.03,"priceExtra":0.015,"priceInput":0,"priceMethod":"per-output-megapixel"},{"inputs":{"inputImage":"QUANTITY:1"},"price":0.03,"priceExtra":0.015,"priceInput":0.015,"priceMethod":"per-output-megapixel"}]',
					array(
						'inputImage' => array( 'combinefileinput', '' ),
						'prompt'     => array( 'textarea', '' ),
						'width'      => array( 'number', '1024' ),
						'height'     => array( 'number', '1024' ),
					)
				),
			),
		);
		$GLOBALS['wiro_ai_test_attachments'] = array(
			7 => array(
				'width'  => 1600,
				'height' => 1200,
			),
		);
		$slug                                = 'black-forest-labs/flux-2-pro';
		$this->assertSame( '$0.06', Wiro_AI_Catalog::quote( 'edit', $slug, array(), array( 'attachment_id' => 7 ) )['label'] );
		$this->assertSame( 'from $0.045', Wiro_AI_Catalog::quote( 'edit', $slug, array(), array( 'attachment_id' => 8 ) )['label'] );
		$this->assertSame( 'from $0.045', Wiro_AI_Catalog::quote( 'edit', $slug, array() )['label'] );
		$this->assertSame( '$0.03', Wiro_AI_Catalog::quote( 'image', $slug, array( 'ratio' => '16:9' ) )['label'] );
	}

	/**
	 * Models that work on videos, or that need more than an image and a
	 * prompt, stay out of the menus.
	 */
	public function test_models_that_cannot_do_the_task_are_not_listed() {
		$record                = static function ( $slug, array $categories ) {
			list( $owner, $project ) = explode( '/', $slug );
			return array(
				'cleanslugowner'   => $owner,
				'cleanslugproject' => $project,
				'title'            => $slug,
				'categories'       => $categories,
				'dynamicprice'     => '[{"inputs":{},"price":0.01,"priceMethod":"per-run"}]',
			);
		};
		Wiro_AI_Client::$lists = array(
			'upscale'            => array(
				$record( 'kopper/recavsr', array( 'video-to-video', 'upscale' ) ),
				$record( 'nightmareai/real-esrgan', array( 'image-to-image', 'upscale' ) ),
			),
			'background-removal' => array(
				$record( 'pramallc/ben3-video', array( 'video-to-video', 'background-removal' ) ),
				$record( 'pramallc/ben3', array( 'image-to-image', 'background-removal' ) ),
			),
			'image-editing'      => array(
				$record( 'wiro/smart-resize', array( 'image-editing' ) ),
				$record( 'wiro/flux-kontext-dev-with-2-image', array( 'image-editing' ) ),
				$record( 'wiro/flux-kontext-dev', array( 'image-editing' ) ),
			),
		);
		$expected              = array(
			'upscale'    => array( 'nightmareai/real-esrgan' ),
			'background' => array( 'pramallc/ben3' ),
			'edit'       => array( 'wiro/flux-kontext-dev' ),
		);
		foreach ( $expected as $task => $slugs ) {
			$this->assertSame( $slugs, array_column( Wiro_AI_Catalog::models( $task )['all'], 'value' ), $task );
		}
	}
}
