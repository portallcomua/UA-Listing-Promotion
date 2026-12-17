<?php
if (!defined('ABSPATH')) { exit; }

final class UALP_Core {
    private static $instance = null;

    public static function instance() {
        if (null === self::$instance) { self::$instance = new self(); }
        return self::$instance;
    }

    private function __construct() {
        add_action('plugins_loaded', array($this, 'load'), 20);
        add_filter('plugin_row_meta', array($this, 'plugin_row_meta'), 10, 2);
        add_action('admin_notices', array($this, 'dependency_notice'));
        add_action('admin_footer', array($this, 'admin_footer_links'));
    }

    public function load() {
        do_action('ualp_loaded', $this);
    }

    public static function activate() {
        if (!get_option('ualp_db_version')) {
            update_option('ualp_db_version', UALP_VERSION, false);
        }
        flush_rewrite_rules();
    }

    public static function deactivate() {
        flush_rewrite_rules();
    }

    public function dependency_notice() {
        if (!is_admin() || !current_user_can('activate_plugins')) { return; }
        if (post_type_exists('hp_listing') || class_exists('HivePress\\Core')) { return; }

        echo '<div class="notice notice-warning"><p><strong>' .
            esc_html__('UA Listing Promotion:', 'ua-listing-promotion') . '</strong> ' .
            esc_html__('HivePress is not detected. Install and activate HivePress to use listing promotion.', 'ua-listing-promotion') .
            '</p></div>';
    }

    public function plugin_row_meta($links, $file) {
        if (UALP_BASENAME !== $file) { return $links; }
        $links[] = '<a href="https://uaserver.pp.ua/" target="_blank" rel="noopener noreferrer">' .
            esc_html__('More UAServer projects', 'ua-listing-promotion') . '</a>';
        $links[] = '<a href="https://github.com/portallcomua/UA-Listing-Promotion" target="_blank" rel="noopener noreferrer">GitHub</a>';
        return $links;
    }

    public function admin_footer_links() {
        if (!current_user_can('manage_options')) { return; }
        echo '<div style="text-align:center;margin:12px 0 6px;color:#777;font-size:12px;">' .
            '<a href="https://uaserver.pp.ua/" target="_blank" rel="noopener noreferrer">' .
            esc_html__('All UAServer projects', 'ua-listing-promotion') . '</a></div>';
    }
}
