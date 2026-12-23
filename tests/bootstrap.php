<?php
/**
 * PHPUnit bootstrap. The model helpers are plain PHP, so the tests load them
 * without WordPress. The catalog lists and prices models with the stand-ins.
 *
 * @package WiroAI
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'WIRO_AI_VERSION', '9.9.9' );

require_once __DIR__ . '/stand-ins.php';
require_once dirname( __DIR__ ) . '/includes/class-wiro-ai-models.php';
require_once dirname( __DIR__ ) . '/includes/class-wiro-ai-pricing.php';
require_once dirname( __DIR__ ) . '/includes/class-wiro-ai-media.php';
require_once dirname( __DIR__ ) . '/includes/class-wiro-ai-catalog.php';
