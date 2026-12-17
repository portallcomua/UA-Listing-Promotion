<?php
if (!defined('ABSPATH')) { exit; }

final class UALP_Admin {
    const OPTION = 'ualp_packages';

    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_ualp_save_packages', array(__CLASS__, 'save_packages'));
        add_action('add_meta_boxes_hp_listing', array(__CLASS__, 'add_listing_box'));
        add_action('admin_post_ualp_admin_grant', array(__CLASS__, 'admin_grant'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
    }

    public static function defaults() {
        return array(
            array('id' => 'featured-7', 'name' => __('Featured for 7 days', 'ua-listing-promotion'), 'price' => '100', 'duration' => 7, 'types' => array('featured'), 'enabled' => 1),
            array('id' => 'top-3', 'name' => __('Top placement for 3 days', 'ua-listing-promotion'), 'price' => '75', 'duration' => 3, 'types' => array('top'), 'enabled' => 1),
            array('id' => 'vip-7', 'name' => __('VIP for 7 days', 'ua-listing-promotion'), 'price' => '150', 'duration' => 7, 'types' => array('vip', 'featured', 'highlight'), 'enabled' => 1),
        );
    }

    public static function packages() {
        $packages = get_option(self::OPTION, null);
        return is_array($packages) ? $packages : self::defaults();
    }

    public static function menu() {
        add_submenu_page(
            'edit.php?post_type=hp_listing',
            __('Listing Promotion', 'ua-listing-promotion'),
            __('Promotion', 'ua-listing-promotion'),
            'manage_options',
            'ualp-settings',
            array(__CLASS__, 'render')
        );
    }

    public static function render() {
        if (!current_user_can('manage_options')) { return; }
        $packages = self::packages();
        ?>
        <div class="wrap ualp-admin">
            <h1><?php esc_html_e('UA Listing Promotion', 'ua-listing-promotion'); ?></h1>
            <p><?php esc_html_e('Configure the promotion packages shown to marketplace users. Prices are stored in the site currency; payment gateways are configured separately.', 'ua-listing-promotion'); ?></p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="ualp_save_packages">
                <?php wp_nonce_field('ualp_save_packages'); ?>
                <table class="widefat striped">
                    <thead><tr>
                        <th><?php esc_html_e('Package name', 'ua-listing-promotion'); ?></th>
                        <th><?php esc_html_e('Price', 'ua-listing-promotion'); ?></th>
                        <th><?php esc_html_e('Days', 'ua-listing-promotion'); ?></th>
                        <th><?php esc_html_e('Promotion types', 'ua-listing-promotion'); ?></th>
                        <th><?php esc_html_e('Enabled', 'ua-listing-promotion'); ?></th>
                    </tr></thead>
                    <tbody id="ualp-package-rows">
                    <?php foreach ($packages as $index => $package) : ?>
                        <tr>
                            <td><input type="hidden" name="packages[<?php echo esc_attr($index); ?>][id]" value="<?php echo esc_attr($package['id'] ?? ''); ?>"><input class="regular-text" required name="packages[<?php echo esc_attr($index); ?>][name]" value="<?php echo esc_attr($package['name'] ?? ''); ?>"></td>
                            <td><input type="number" min="0" step="0.01" required name="packages[<?php echo esc_attr($index); ?>][price]" value="<?php echo esc_attr($package['price'] ?? '0'); ?>"></td>
                            <td><input type="number" min="1" max="3650" required name="packages[<?php echo esc_attr($index); ?>][duration]" value="<?php echo esc_attr($package['duration'] ?? 7); ?>"></td>
                            <td>
                                <?php foreach (array('featured' => __('Featured', 'ua-listing-promotion'), 'top' => __('Top', 'ua-listing-promotion'), 'highlight' => __('Highlight', 'ua-listing-promotion'), 'vip' => __('VIP', 'ua-listing-promotion')) as $type => $label) : ?>
                                    <label class="ualp-type"><input type="checkbox" name="packages[<?php echo esc_attr($index); ?>][types][]" value="<?php echo esc_attr($type); ?>" <?php checked(in_array($type, (array) ($package['types'] ?? array()), true)); ?>> <?php echo esc_html($label); ?></label>
                                <?php endforeach; ?>
                            </td>
                            <td><input type="checkbox" name="packages[<?php echo esc_attr($index); ?>][enabled]" value="1" <?php checked(!empty($package['enabled'])); ?>></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p><button type="button" class="button" id="ualp-add-package"><?php esc_html_e('Add package', 'ua-listing-promotion'); ?></button></p>
                <?php submit_button(__('Save packages', 'ua-listing-promotion')); ?>
            </form>
            <hr>
            <h2><?php esc_html_e('Shortcodes', 'ua-listing-promotion'); ?></h2>
            <p><code>[ualp_packages]</code> — <?php esc_html_e('display available packages on a page.', 'ua-listing-promotion'); ?></p>
            <p><code>[ualp_my_promotions]</code> — <?php esc_html_e('display the signed-in user’s active listing promotions.', 'ua-listing-promotion'); ?></p>
            <p class="description"><?php esc_html_e('Paid checkout is not enabled until a payment provider is configured. Do not advertise package sales before payment verification is connected.', 'ua-listing-promotion'); ?></p>
        </div>
        <?php
    }

    public static function save_packages() {
        if (!current_user_can('manage_options')) { wp_die(esc_html__('Permission denied.', 'ua-listing-promotion')); }
        check_admin_referer('ualp_save_packages');
        $input = isset($_POST['packages']) && is_array($_POST['packages']) ? wp_unslash($_POST['packages']) : array();
        $clean = array();
        $allowed = array('featured', 'top', 'highlight', 'vip');
        foreach ($input as $row) {
            if (!is_array($row)) { continue; }
            $name = sanitize_text_field($row['name'] ?? '');
            $duration = min(3650, absint($row['duration'] ?? 0));
            $price = isset($row['price']) ? (string) max(0, (float) $row['price']) : '0';
            $types = array_values(array_intersect($allowed, array_map('sanitize_key', (array) ($row['types'] ?? array()))));
            if (!$name || !$duration || !$types) { continue; }
            $clean[] = array(
                'id' => sanitize_key($row['id'] ?? wp_generate_uuid4()),
                'name' => $name,
                'price' => $price,
                'duration' => $duration,
                'types' => $types,
                'enabled' => !empty($row['enabled']) ? 1 : 0,
            );
        }
        update_option(self::OPTION, $clean, false);
        wp_safe_redirect(add_query_arg(array('page' => 'ualp-settings', 'updated' => '1'), admin_url('edit.php?post_type=hp_listing')));
        exit;
    }

    public static function add_listing_box() {
        add_meta_box('ualp_listing_promotions', __('Listing promotions', 'ua-listing-promotion'), array(__CLASS__, 'render_listing_box'), 'hp_listing', 'side', 'high');
    }

    public static function render_listing_box($post) {
        if (!current_user_can('manage_options')) { return; }
        $active = UALP_Engine::get_promotions($post->ID, true);
        wp_nonce_field('ualp_admin_grant_' . $post->ID, 'ualp_admin_nonce');
        echo '<p><strong>' . esc_html__('Active promotions', 'ua-listing-promotion') . '</strong></p>';
        if ($active) {
            foreach ($active as $item) {
                echo '<p>' . esc_html(ucfirst($item['type'])) . ' — ' . esc_html(wp_date(get_option('date_format'), (int) $item['expires_at'])) . '</p>';
            }
        } else {
            echo '<p>' . esc_html__('No active promotions.', 'ua-listing-promotion') . '</p>';
        }
        echo '<p><label>' . esc_html__('Promotion type', 'ua-listing-promotion') . '<br><select name="ualp_type">';
        foreach (array('featured', 'top', 'highlight', 'vip') as $type) {
            echo '<option value="' . esc_attr($type) . '">' . esc_html(ucfirst($type)) . '</option>';
        }
        echo '</select></label></p>';
        echo '<p><label>' . esc_html__('Duration (days)', 'ua-listing-promotion') . '<br><input type="number" min="1" max="3650" name="ualp_duration" value="7"></label></p>';
        echo '<p><button class="button button-primary" type="submit" formaction="' . esc_url(admin_url('admin-post.php?action=ualp_admin_grant&listing_id=' . $post->ID)) . '">' . esc_html__('Grant promotion', 'ua-listing-promotion') . '</button></p>';
        echo '<p class="description">' . esc_html__('Administrator-only manual grant. Customer payments are not simulated.', 'ua-listing-promotion') . '</p>';
    }

    public static function admin_grant() {
        $listing_id = absint($_GET['listing_id'] ?? 0);
        if (!current_user_can('manage_options') || !$listing_id) { wp_die(esc_html__('Permission denied.', 'ua-listing-promotion')); }
        check_admin_referer('ualp_admin_grant_' . $listing_id, 'ualp_admin_nonce');
        $type = sanitize_key($_POST['ualp_type'] ?? '');
        $duration = absint($_POST['ualp_duration'] ?? 0);
        $result = UALP_Engine::grant($listing_id, $type, $duration, 'admin');
        $url = get_edit_post_link($listing_id, 'url');
        if (is_wp_error($result)) {
            $url = add_query_arg('ualp_error', rawurlencode($result->get_error_message()), $url);
        } else {
            $url = add_query_arg('ualp_granted', '1', $url);
        }
        wp_safe_redirect($url);
        exit;
    }

    public static function assets($hook) {
        if (false === strpos((string) $hook, 'ualp-settings')) { return; }
        wp_enqueue_style('ualp-admin', UALP_URL . 'assets/css/admin.css', array(), UALP_VERSION);
        wp_enqueue_script('ualp-admin', UALP_URL . 'assets/js/admin.js', array(), UALP_VERSION, true);
    }
}
