<?php
if (!defined('ABSPATH')) { exit; }

/** GitHub Releases updater for the PRO package. */
final class UALP_Updater {
    const CACHE = 'ualp_github_release_v2';

    public static function init() {
        add_filter('update_plugins_github.com', array(__CLASS__, 'update_uri'), 10, 4);
        add_filter('pre_set_site_transient_update_plugins', array(__CLASS__, 'inject_update'));
        add_filter('site_transient_update_plugins', array(__CLASS__, 'inject_update'));
        add_action('load-plugins.php', array(__CLASS__, 'clear_release_cache'));
        add_filter('plugins_api', array(__CLASS__, 'plugin_info'), 20, 3);
        add_filter('upgrader_source_selection', array(__CLASS__, 'fix_directory'), 10, 4);
        add_action('upgrader_process_complete', array(__CLASS__, 'clear_cache'), 10, 2);
    }

    public static function clear_release_cache() {
        delete_site_transient(self::CACHE);
    }

    public static function clear_cache($upgrader = null, $options = array()) {
        if (is_array($options) && !empty($options['type']) && 'plugin' !== $options['type']) { return; }
        delete_site_transient(self::CACHE);
    }

    private static function release() {
        $cached = get_site_transient(self::CACHE);
        if (false !== $cached) { return $cached; }

        $response = wp_remote_get('https://api.github.com/repos/' . UALP_REPO . '/releases/latest', array(
            'timeout' => 20,
            'headers' => array('Accept' => 'application/vnd.github+json', 'User-Agent' => 'UA-Listing-Promotion-Updater/' . UALP_VERSION),
        ));
        if (is_wp_error($response) || 200 !== (int) wp_remote_retrieve_response_code($response)) { return array(); }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($data) || empty($data['tag_name'])) { return array(); }
        set_site_transient(self::CACHE, $data, 15 * MINUTE_IN_SECONDS);
        return $data;
    }

    private static function package($release) {
        foreach ((array) ($release['assets'] ?? array()) as $asset) {
            if ('ua-listing-promotion-pro.zip' === ($asset['name'] ?? '') && !empty($asset['browser_download_url'])) {
                return esc_url_raw($asset['browser_download_url']);
            }
        }
        return '';
    }

    private static function payload($release) {
        $version = ltrim((string) ($release['tag_name'] ?? ''), 'vV ');
        $package = self::package($release);
        if (!$version || !$package || !preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', $version)) { return null; }

        return (object) array(
            'id' => 'https://github.com/' . UALP_REPO,
            'slug' => 'ua-listing-promotion',
            'plugin' => UALP_BASENAME,
            'new_version' => $version,
            'url' => 'https://uaserver.pp.ua/',
            'package' => $package,
            'requires' => '6.0',
            'requires_php' => '7.4',
        );
    }

    public static function update_uri($update, $plugin_data, $plugin_file, $locales = array()) {
        if (UALP_BASENAME !== $plugin_file) { return $update; }
        $uri = isset($plugin_data['UpdateURI']) ? (string) $plugin_data['UpdateURI'] : '';
        if (strtolower((string) wp_parse_url($uri, PHP_URL_HOST)) !== 'github.com') { return $update; }
        if (strcasecmp(trim((string) wp_parse_url($uri, PHP_URL_PATH), '/'), UALP_REPO) !== 0) { return $update; }

        $payload = self::payload(self::release());
        if (!$payload) { return $update; }

        // WordPress' update_plugins_{hostname} filter requires "version".
        // The transient updater uses "new_version", so provide both fields.
        $payload->version = $payload->new_version;
        if (!version_compare($payload->version, UALP_VERSION, '>')) { return false; }
        return $payload;
    }

    public static function inject_update($transient) {
        if (!is_object($transient)) { return $transient; }
        if (!isset($transient->response) || !is_array($transient->response)) { $transient->response = array(); }
        if (!isset($transient->no_update) || !is_array($transient->no_update)) { $transient->no_update = array(); }
        $update = self::payload(self::release());
        if (!$update) { return $transient; }

        if (version_compare($update->new_version, UALP_VERSION, '>')) {
            $transient->response[UALP_BASENAME] = $update;
            unset($transient->no_update[UALP_BASENAME]);
        } else {
            unset($transient->response[UALP_BASENAME]);
            $transient->no_update[UALP_BASENAME] = $update;
        }
        return $transient;
    }

    public static function plugin_info($result, $action, $args) {
        if ('plugin_information' !== $action || empty($args->slug) || 'ua-listing-promotion' !== $args->slug) { return $result; }
        $release = self::release();
        $update = self::payload($release);
        if (!$update) { return $result; }

        return (object) array(
            'name' => 'UA Listing Promotion',
            'slug' => 'ua-listing-promotion',
            'version' => $update->new_version,
            'author' => '<a href="https://uaserver.pp.ua/">UAServer</a>',
            'homepage' => 'https://uaserver.pp.ua/',
            'requires' => '6.0',
            'requires_php' => '7.4',
            'download_link' => $update->package,
            'sections' => array(
                'description' => esc_html__('HivePress listing promotion tools by UAServer.', 'ua-listing-promotion'),
                'changelog' => !empty($release['body']) ? wp_kses_post(nl2br(esc_html($release['body']))) : '',
            ),
        );
    }

    public static function fix_directory($source, $remote_source, $upgrader, $hook_extra) {
        $is_ours = !empty($hook_extra['plugin']) && UALP_BASENAME === $hook_extra['plugin'];
        if (!$is_ours && !empty($hook_extra['type']) && 'plugin' === $hook_extra['type']) {
            $is_ours = file_exists(trailingslashit($source) . 'ua-listing-promotion.php');
        }
        if (!$is_ours) { return $source; }

        $folder = dirname(UALP_BASENAME);
        if ('.' === $folder || '' === $folder || '/' === $folder) { return $source; }
        $desired = trailingslashit($remote_source) . $folder;
        if (basename(untrailingslashit($source)) === basename($desired)) { return $source; }

        global $wp_filesystem;
        if ($wp_filesystem && $wp_filesystem->move($source, $desired, true)) { return trailingslashit($desired); }
        return $source;
    }
}
