<?php
/**
 * Plugin Name:       Style Variation Switcher
 * Plugin URI:        https://github.com/andersnoren/style-variation-switcher
 * Description:       Try your block theme’s style variations on your site: pick a style, a color preset and a typography preset, and see them combined.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Anders Norén
 * Author URI:        https://andersnoren.se
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       style-variation-switcher
 *
 * @package Style_Variation_Switcher
 */

namespace Anders_Noren\Style_Variation_Switcher;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.0.0';
const FILE    = __FILE__;

require_once __DIR__ . '/includes/class-variations.php';
require_once __DIR__ . '/includes/class-selection.php';
require_once __DIR__ . '/includes/class-switcher.php';
require_once __DIR__ . '/includes/class-checks.php';
require_once __DIR__ . '/includes/class-details.php';
require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/functions.php';

Selection::init();
Switcher::init();
Settings::init();
