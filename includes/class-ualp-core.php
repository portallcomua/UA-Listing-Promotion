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
        add_filter('plugin_action_links_' . UALP_BASENAME, array($this, 'plugin_action_links'));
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

    public function plugin_action_links($links) {
        $url = admin_url('edit.php?post_type=hp_listing&page=ualp-settings');
        array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'ua-listing-promotion') . '</a>');
        return $links;
    }

    public function plugin_row_meta($links, $file) {
        if (UALP_BASENAME !== $file) { return $links; }
        $links[] = '<a href="https://uaserver.pp.ua/" target="_blank" rel="noopener noreferrer">' .
            esc_html__('More UAServer projects', 'ua-listing-promotion') . '</a>';
        return $links;
    }

    public function admin_footer_links() {
        if (!current_user_can('manage_options')) { return; }
        echo '<div class="ualp-admin-promo" style="text-align:center;margin:18px 0 8px;padding:12px 16px;border:1px solid #dcdcde;border-radius:6px;background:#fff;color:#50575e;font-size:13px;">' .
            '<strong>' . esc_html__('UA Listing Promotion by UAServer', 'ua-listing-promotion') . '</strong> &mdash; ' .
            esc_html__('Discover tools for WordPress marketplaces and business automation.', 'ua-listing-promotion') . ' ' .
            '<a href="https://uaserver.pp.ua/" target="_blank" rel="noopener noreferrer">' .
            esc_html__('Explore UAServer solutions', 'ua-listing-promotion') . '</a></div>';
    }
}
