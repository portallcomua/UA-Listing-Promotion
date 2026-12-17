<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Promotion lifecycle and HivePress integration.
 *
 * Promotion data is stored separately from HivePress listing fields. The
 * native HivePress featured flag is synchronized only while a featured
 * promotion is active, and the original value is restored on expiration.
 */
final class UALP_Engine {
    const META_KEY = '_ualp_promotions';
    const CRON_HOOK = 'ualp_expire_promotions';

    public static function init() {
        add_action(self::CRON_HOOK, array(__CLASS__, 'expire_due'));
        add_action('init', array(__CLASS__, 'schedule_expiration'));
        add_filter('hivepress/v1/templates/listing_view_block/blocks', array(__CLASS__, 'add_listing_badges'), 20, 2);
        add_filter('hivepress/v1/templates/listing_edit_block/blocks', array(__CLASS__, 'add_listing_badges'), 20, 2);
        add_filter('manage_hp_listing_posts_columns', array(__CLASS__, 'admin_column'));
        add_action('manage_hp_listing_posts_custom_column', array(__CLASS__, 'render_admin_column'), 10, 2);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'frontend_assets'));
        add_filter('posts_clauses', array(__CLASS__, 'prioritize_top_listings'), 30, 2);
    }

    public static function frontend_assets() {
        wp_enqueue_style('ualp-frontend', UALP_URL . 'assets/css/frontend.css', array(), UALP_VERSION);
    }

    public static function schedule_expiration() {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::CRON_HOOK);
        }
    }

    public static function activate() {
        self::schedule_expiration();
    }

    public static function deactivate() {
        $timestamp = wp_next_scheduled(self::CRON_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::CRON_HOOK);
        }
    }

    public static function get_promotions($listing_id, $active_only = false) {
        $items = get_post_meta(absint($listing_id), self::META_KEY, true);
        if (!is_array($items)) { $items = array(); }
        $now = time();
        if ($active_only) {
            $items = array_filter($items, function($item) use ($now) {
                return !empty($item['expires_at']) && (int) $item['expires_at'] > $now;
            });
        }
        return array_values($items);
    }

    public static function has_type($listing_id, $type) {
        foreach (self::get_promotions($listing_id, true) as $promotion) {
            if (isset($promotion['type']) && $type === $promotion['type']) { return true; }
        }
        return false;
    }

    /**
     * Grants a promotion. Call only after a trusted payment confirmation or
     * an explicit administrator action.
     */
    public static function grant($listing_id, $type, $duration, $source = 'admin', $reference = '') {
        $listing_id = absint($listing_id);
        $duration = absint($duration);
        $allowed = array('featured', 'top', 'highlight', 'vip');
        $post = get_post($listing_id);

        if (!$post || 'hp_listing' !== $post->post_type || !in_array($type, $allowed, true) || $duration < 1) {
            return new WP_Error('ualp_invalid_promotion', __('Invalid listing, promotion type or duration.', 'ua-listing-promotion'));
        }

        $items = self::get_promotions($listing_id);
        $now = time();
        $expires = $now + ($duration * DAY_IN_SECONDS);

        // Extend an existing active promotion of the same type instead of
        // creating overlapping records.
        foreach ($items as &$item) {
            if (isset($item['type'], $item['expires_at']) && $item['type'] === $type && (int) $item['expires_at'] > $now) {
                $item['expires_at'] = max($now, (int) $item['expires_at']) + ($duration * DAY_IN_SECONDS);
                $item['updated_at'] = $now;
                update_post_meta($listing_id, self::META_KEY, array_values($items));
                self::sync_hivepress_featured($listing_id);
                self::sync_top_meta($listing_id);
                do_action('ualp_promotion_granted', $listing_id, $type, $item);
                return $item;
            }
        }
        unset($item);

        $record = array(
            'id' => wp_generate_uuid4(),
            'type' => $type,
            'started_at' => $now,
            'expires_at' => $expires,
            'source' => sanitize_key($source),
            'reference' => sanitize_text_field($reference),
            'created_by' => get_current_user_id(),
        );
        $items[] = $record;
        update_post_meta($listing_id, self::META_KEY, $items);
        self::sync_hivepress_featured($listing_id);
        self::sync_top_meta($listing_id);
        do_action('ualp_promotion_granted', $listing_id, $type, $record);
        return $record;
    }

    public static function revoke($listing_id, $type = '') {
        $listing_id = absint($listing_id);
        $items = self::get_promotions($listing_id);
        $items = array_values(array_filter($items, function($item) use ($type) {
            return $type ? (!isset($item['type']) || $item['type'] !== $type) : false;
        }));
        update_post_meta($listing_id, self::META_KEY, $items);
        self::sync_hivepress_featured($listing_id);
        self::sync_top_meta($listing_id);
        do_action('ualp_promotion_revoked', $listing_id, $type);
        return true;
    }

    public static function expire_due() {
        $query = new WP_Query(array(
            'post_type' => 'hp_listing',
            'post_status' => array('publish', 'pending', 'draft'),
            'posts_per_page' => 200,
            'fields' => 'ids',
            'meta_query' => array(array('key' => self::META_KEY, 'compare' => 'EXISTS')),
            'no_found_rows' => true,
        ));
        $now = time();
        foreach ($query->posts as $listing_id) {
            $items = self::get_promotions($listing_id);
            $active = array_values(array_filter($items, function($item) use ($now) {
                return !empty($item['expires_at']) && (int) $item['expires_at'] > $now;
            }));
            if (count($active) !== count($items)) {
                update_post_meta($listing_id, self::META_KEY, $active);
                self::sync_hivepress_featured($listing_id);
                self::sync_top_meta($listing_id);
                do_action('ualp_promotions_expired', $listing_id, $items, $active);
            }
        }
        wp_reset_postdata();
    }

    public static function sync_hivepress_featured($listing_id) {
        if (!class_exists('HivePress\\Models\\Listing')) { return; }
        $featured = self::has_type($listing_id, 'featured') || self::has_type($listing_id, 'vip');
        $listing = \HivePress\Models\Listing::query()->get_by_id($listing_id);
        if (!$listing) { return; }
        $original_key = '_ualp_original_featured';
        if ($featured) {
            if (!metadata_exists('post', $listing_id, $original_key)) {
                $original = method_exists($listing, 'get_featured') ? (bool) $listing->get_featured() : false;
                update_post_meta($listing_id, $original_key, $original ? 1 : 0);
            }
            $listing->fill(array('featured' => true))->save(array('featured'));
        } elseif (metadata_exists('post', $listing_id, $original_key)) {
            $original = (bool) get_post_meta($listing_id, $original_key, true);
            $listing->fill(array('featured' => $original))->save(array('featured'));
            delete_post_meta($listing_id, $original_key);
        }
    }

    /** Keep the maximum active top-placement expiry in a sortable meta field. */
    public static function sync_top_meta($listing_id) {
        $until = 0;
        foreach (self::get_promotions($listing_id, true) as $item) {
            if (isset($item['type'], $item['expires_at']) && 'top' === $item['type']) {
                $until = max($until, (int) $item['expires_at']);
            }
        }
        if ($until > time()) {
            update_post_meta($listing_id, '_ualp_top_until', $until);
        } else {
            delete_post_meta($listing_id, '_ualp_top_until');
        }
    }

    /** Pin promoted listings first in native WordPress/HivePress listing archives. */
    public static function prioritize_top_listings($clauses, $query) {
        if (is_admin() || !$query instanceof WP_Query) { return $clauses; }
        $type = $query->get('post_type');
        if ('hp_listing' !== $type && !(is_array($type) && in_array('hp_listing', $type, true))) { return $clauses; }
        global $wpdb;
        if (false === strpos($clauses['join'], 'ualp_top_order')) {
            $clauses['join'] .= " LEFT JOIN {$wpdb->postmeta} AS ualp_top_order ON ({$wpdb->posts}.ID = ualp_top_order.post_id AND ualp_top_order.meta_key = '_ualp_top_until' AND CAST(ualp_top_order.meta_value AS UNSIGNED) > " . (int) time() . ")";
        }
        $existing = trim((string) $clauses['orderby']);
        $clauses['orderby'] = " (ualp_top_order.meta_value IS NOT NULL) DESC, CAST(ualp_top_order.meta_value AS UNSIGNED) DESC" . ($existing ? ', ' . $existing : '');
        return $clauses;
    }

    public static function add_listing_badges($blocks, $template) {
        $listing = is_object($template) && method_exists($template, 'get_context') ? $template->get_context('listing') : null;
        if (!$listing || !method_exists($listing, 'get_id')) { return $blocks; }
        $labels = array();
        $map = array(
            'vip' => __('VIP', 'ua-listing-promotion'),
            'featured' => __('Featured', 'ua-listing-promotion'),
            'top' => __('Top', 'ua-listing-promotion'),
            'highlight' => __('Highlighted', 'ua-listing-promotion'),
        );
        foreach (self::get_promotions($listing->get_id(), true) as $item) {
            if (isset($map[$item['type']])) { $labels[$item['type']] = $map[$item['type']]; }
        }
        if (!$labels) { return $blocks; }

        $html = '<span class="ualp-badges">';
        foreach ($labels as $type => $label) {
            $html .= '<span class="ualp-badge ualp-badge--' . esc_attr($type) . '">' . esc_html($label) . '</span>';
        }
        $html .= '</span>';

        $blocks['listing_container']['blocks']['ualp_badges'] = array(
            'type' => 'content',
            'content' => $html,
            '_order' => 1,
        );
        return $blocks;
    }

    public static function admin_column($columns) {
        $columns['ualp_promotions'] = __('Promotions', 'ua-listing-promotion');
        return $columns;
    }

    public static function render_admin_column($column, $listing_id) {
        if ('ualp_promotions' !== $column) { return; }
        $active = self::get_promotions($listing_id, true);
        if (!$active) { echo '&mdash;'; return; }
        $labels = array();
        foreach ($active as $item) {
            $labels[] = esc_html(ucfirst($item['type'])) . ' — ' . esc_html(wp_date(get_option('date_format'), (int) $item['expires_at']));
        }
        echo wp_kses_post(implode('<br>', $labels));
    }
}
