<?php
/**
 * PHPUnit bootstrap. The model helpers are plain PHP, so the tests load them
 * without WordPress.
 *
 * @package WiroAI
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'WIRO_AI_VERSION', '9.9.9' );

require_once dirname( __DIR__ ) . '/includes/class-wiro-ai-models.php';
require_once dirname( __DIR__ ) . '/includes/class-wiro-ai-pricing.php';
require_once dirname( __DIR__ ) . '/includes/class-wiro-ai-catalog.php';
