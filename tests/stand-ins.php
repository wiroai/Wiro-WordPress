<?php
/**
 * What the catalog needs to list and price models without WordPress: texts as
 * they are, transients and a hash, the size of an attachment, the API key of
 * the settings, and a client that answers from arrays.
 *
 * @package WiroAI
 */

$GLOBALS['wiro_ai_test_transients']  = array();
$GLOBALS['wiro_ai_test_attachments'] = array();

function __( $text ) {
	return $text;
}

function apply_filters( $name, $value ) {
	return $value;
}

function wp_get_attachment_metadata( $id ) {
	return isset( $GLOBALS['wiro_ai_test_attachments'][ $id ] ) ? $GLOBALS['wiro_ai_test_attachments'][ $id ] : false;
}

function get_transient( $key ) {
	return isset( $GLOBALS['wiro_ai_test_transients'][ $key ] ) ? $GLOBALS['wiro_ai_test_transients'][ $key ] : false;
}

function set_transient( $key, $value ) {
	$GLOBALS['wiro_ai_test_transients'][ $key ] = $value;
	return true;
}

function wp_hash( $data ) {
	return hash_hmac( 'md5', $data, 'salt of the test site' );
}

function is_wp_error( $thing ) {
	return false;
}

final class Wiro_AI_Settings {
	public static $key    = 'key-a';
	public static $secret = '';

	public static function api_key() {
		return self::$key;
	}

	public static function api_secret() {
		return self::$secret;
	}

	public static function has_key() {
		return '' !== self::$key;
	}
}

final class Wiro_AI_Client {
	/**
	 * Tool/Detail records by API key and slug.
	 */
	public static $tools = array();

	/**
	 * Number of models read.
	 */
	public static $reads = 0;

	/**
	 * Tool/List records by category.
	 */
	public static $lists = array();

	public static function from_settings() {
		return new self();
	}

	public function tool_list( $category ) {
		return self::$lists[ $category ];
	}

	public function tool_detail( $slug ) {
		++self::$reads;
		return self::$tools[ Wiro_AI_Settings::api_key() ][ $slug ];
	}
}
