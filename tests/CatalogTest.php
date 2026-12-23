<?php
/**
 * Unit tests for Wiro_AI_Catalog.
 *
 * @package WiroAI
 */

use PHPUnit\Framework\TestCase;

/**
 * The stored model lists.
 */
final class CatalogTest extends TestCase {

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
	 * A list this version stored is used, without the version beside it.
	 */
	public function test_stored_list_of_this_version_is_used() {
		$stored = array_merge( self::model_list(), array( 'version' => WIRO_AI_VERSION ) );
		$this->assertSame( self::model_list(), Wiro_AI_Catalog::stored_list( $stored ) );
	}

	/**
	 * A list of another version is not used: its labels hold the price texts
	 * of that version. Versions up to 1.1.4 stored no version.
	 */
	public function test_stored_list_of_another_version_is_not_used() {
		$this->assertNull( Wiro_AI_Catalog::stored_list( self::model_list() ) );
		$this->assertNull( Wiro_AI_Catalog::stored_list( array_merge( self::model_list(), array( 'version' => '1.1.4' ) ) ) );
		$this->assertNull( Wiro_AI_Catalog::stored_list( false ) );
	}
}
