<?php
/**
 * Plugin Name: UA Listing Promotion
 * Plugin URI: https://github.com/portallcomua/UA-Listing-Promotion
 * Description: Listing promotion for HivePress: featured placement, top boosts, VIP placements and promotion packages.
 * Version: 0.4.0
 * Update URI: https://github.com/portallcomua/UA-Listing-Promotion
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: UAServer
 * Author URI: https://uaserver.pp.ua/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ua-listing-promotion
 * Domain Path: /languages
 */
if (!defined('ABSPATH')) { exit; }

define('UALP_VERSION', '0.4.0');
define('UALP_FILE', __FILE__);
define('UALP_PATH', plugin_dir_path(__FILE__));
define('UALP_URL', plugin_dir_url(__FILE__));
define('UALP_BASENAME', plugin_basename(__FILE__));

if (!defined('UALP_EDITION')) { define('UALP_EDITION', 'pro'); }
if (!defined('UALP_REPO')) { define('UALP_REPO', 'portallcomua/UA-Listing-Promotion'); }

require_once UALP_PATH . 'includes/class-ualp-i18n.php';
require_once UALP_PATH . 'includes/class-ualp-core.php';
require_once UALP_PATH . 'includes/class-ualp-engine.php';
require_once UALP_PATH . 'includes/class-ualp-admin.php';
if (UALP_EDITION !== 'wporg') {
    require_once UALP_PATH . 'includes/class-ualp-commerce.php';
    require_once UALP_PATH . 'includes/class-ualp-frontend.php';
}

UALP_I18n::init();
UALP_Core::instance();
UALP_Engine::init();
UALP_Admin::init();
if (UALP_EDITION !== 'wporg') { UALP_Commerce::init(); UALP_Frontend::init(); }

if (UALP_EDITION !== 'wporg') {
    require_once UALP_PATH . 'includes/class-ualp-updater.php';
    require_once UALP_PATH . 'includes/class-ualp-paybox.php';
    add_action('plugins_loaded', array('UALP_Updater', 'init'), 30);
    add_action('plugins_loaded', array('UALP_PayBox', 'init'), 35);
}

register_activation_hook(__FILE__, array('UALP_Core', 'activate'));
register_activation_hook(__FILE__, array('UALP_Engine', 'activate'));
if (UALP_EDITION !== 'wporg') { register_activation_hook(__FILE__, array('UALP_Commerce', 'activate')); }
register_deactivation_hook(__FILE__, array('UALP_Core', 'deactivate'));
register_deactivation_hook(__FILE__, array('UALP_Engine', 'deactivate'));
