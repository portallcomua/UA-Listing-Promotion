<?php
if (!defined('ABSPATH')) { exit; }

final class UALP_I18n {
    public static function init() {
        add_action('init', array(__CLASS__, 'load_textdomain'), 1);
    }

    public static function load_textdomain() {
        load_plugin_textdomain('ua-listing-promotion', false, dirname(UALP_BASENAME) . '/languages');
    }
}
