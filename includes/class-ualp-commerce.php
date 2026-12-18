<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Front-end purchase flow, payment callbacks and durable transaction ledger.
 * Freemius activations are accepted only from signed production webhooks.
 * Privat Konvert follows the agreed trust-based instant activation flow and
 * is explicitly marked for later administrator reconciliation.
 */
final class UALP_Commerce {
    const TABLE_SUFFIX = 'ualp_transactions';
    const OPTION = 'ualp_payment_settings';

    public static function init() {
        add_shortcode('ualp_packages', array(__CLASS__, 'packages_shortcode'));
        add_shortcode('ualp_my_promotions', array(__CLASS__, 'dashboard_shortcode'));
        add_action('admin_menu', array(__CLASS__, 'admin_menu'), 30);
        add_action('admin_post_ualp_purchase', array(__CLASS__, 'purchase'));
        add_action('admin_post_ualp_whitelist_activate', array(__CLASS__, 'whitelist_activate'));
        add_action('admin_post_ualp_reconcile', array(__CLASS__, 'reconcile'));
        add_action('admin_post_ualp_save_payment_settings', array(__CLASS__, 'save_settings'));
        add_action('rest_api_init', array(__CLASS__, 'routes'));
        add_action('init', array(__CLASS__, 'maybe_install'), 1);
    }

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_SUFFIX;
    }

    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $collate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_key varchar(64) NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            user_email varchar(190) NOT NULL,
            listing_id bigint(20) unsigned NOT NULL,
            package_id varchar(100) NOT NULL,
            package_name varchar(190) NOT NULL,
            promotion_types text NOT NULL,
            duration int(10) unsigned NOT NULL,
            amount decimal(18,2) NOT NULL DEFAULT 0,
            currency varchar(10) NOT NULL DEFAULT '',
            gateway varchar(30) NOT NULL,
            gateway_ref varchar(190) NOT NULL DEFAULT '',
            status varchar(30) NOT NULL,
            notes text NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY order_key (order_key),
            KEY user_id (user_id),
            KEY listing_id (listing_id),
            KEY gateway_ref (gateway_ref),
            KEY status (status)
        ) {$collate};";
        dbDelta($sql);
        update_option('ualp_commerce_db_version', UALP_VERSION, false);
    }

    public static function maybe_install() {
        if (get_option('ualp_commerce_db_version') !== UALP_VERSION) { self::activate(); }
    }

    public static function settings() {
        $settings = wp_parse_args(get_option(self::OPTION, array()), array(
            'freemius_product_id' => '',
            'freemius_secret_key' => '',
            'freemius_checkout_url' => '',
            'privat_url' => '',
            'privat_payee' => '',
            'privat_details' => '',
            'currency' => 'UAH',
            'whitelist_emails' => '',
            'whitelist_domains' => '',
        ));
        // Reuse the existing UAPM Pay Box service when it is available; the plugin remains standalone.
        if (class_exists('UAPM\\PayBox\\UPB_Services')) {
            $service_class = 'UAPM\\PayBox\\UPB_Services';
            if (is_callable(array($service_class, 'by_slug'))) {
                $service = call_user_func(array($service_class, 'by_slug'), 'ua-listing-promotion');
                if (is_array($service)) {
                    $mode = sanitize_key($service['payment_mode'] ?? 'both');
                    if (in_array($mode, array('freemius', 'both'), true)) {
                        foreach (array('freemius_product_id', 'freemius_secret_key', 'freemius_checkout_url') as $key) {
                            if (!empty($service[$key])) { $settings[$key] = $service[$key]; }
                        }
                    } else {
                        $settings['freemius_product_id'] = '';
                        $settings['freemius_secret_key'] = '';
                    }
                    if (in_array($mode, array('privat', 'both'), true) && !empty($service['privat_konvert_enabled'])) {
                        foreach (array('privat_url' => 'privat_konvert_url', 'privat_payee' => 'privat_konvert_payee', 'privat_details' => 'privat_konvert_details') as $target => $source) {
                            if (!empty($service[$source])) { $settings[$target] = $service[$source]; }
                        }
                    } else {
                        $settings['privat_url'] = '';
                    }
                    foreach (array('whitelist_emails', 'whitelist_domains') as $key) {
                        if (!empty($service[$key])) { $settings[$key] = $service[$key]; }
                    }
                }
            }
        }
        return $settings;
    }

    public static function admin_menu() {
        add_submenu_page('edit.php?post_type=hp_listing', __('Payments & transactions', 'ua-listing-promotion'), __('Payments', 'ua-listing-promotion'), 'manage_options', 'ualp-payments', array(__CLASS__, 'admin_page'));
    }

    public static function save_settings() {
        if (!current_user_can('manage_options')) { wp_die(esc_html__('Permission denied.', 'ua-listing-promotion')); }
        check_admin_referer('ualp_save_payment_settings');
        $in = isset($_POST['settings']) && is_array($_POST['settings']) ? wp_unslash($_POST['settings']) : array();
        $s = array(
            'freemius_product_id' => sanitize_text_field($in['freemius_product_id'] ?? ''),
            'freemius_secret_key' => sanitize_text_field($in['freemius_secret_key'] ?? ''),
            'freemius_checkout_url' => esc_url_raw($in['freemius_checkout_url'] ?? ''),
            'privat_url' => esc_url_raw($in['privat_url'] ?? ''),
            'privat_payee' => sanitize_text_field($in['privat_payee'] ?? ''),
            'privat_details' => sanitize_textarea_field($in['privat_details'] ?? ''),
            'currency' => strtoupper(sanitize_text_field($in['currency'] ?? 'UAH')),
            'whitelist_emails' => sanitize_textarea_field($in['whitelist_emails'] ?? ''),
            'whitelist_domains' => sanitize_textarea_field($in['whitelist_domains'] ?? ''),
        );
        update_option(self::OPTION, $s, false);
        $plan_map = isset($_POST['plans']) && is_array($_POST['plans']) ? wp_unslash($_POST['plans']) : array();
        $plans = array();
        foreach ($plan_map as $id => $plan) {
            $id = sanitize_key($id);
            $plan = sanitize_text_field($plan);
            if ($id && $plan) { $plans[$id] = $plan; }
        }
        update_option('ualp_freemius_plan_map', $plans, false);
        wp_safe_redirect(add_query_arg(array('post_type'=>'hp_listing','page'=>'ualp-payments','saved'=>'1'), admin_url('edit.php')));
        exit;
    }

    public static function admin_page() {
        if (!current_user_can('manage_options')) { return; }
        $s = self::settings();
        $packages = UALP_Admin::packages();
        $plans = get_option('ualp_freemius_plan_map', array());
        global $wpdb;
        $rows = $wpdb->get_results("SELECT * FROM " . self::table() . " ORDER BY id DESC LIMIT 100");
        ?>
        <div class="wrap"><h1><?php esc_html_e('UA Listing Promotion — payments', 'ua-listing-promotion'); ?></h1>
        <?php if (!empty($_GET['saved'])) : ?><div class="notice notice-success"><p><?php esc_html_e('Settings saved.', 'ua-listing-promotion'); ?></p></div><?php endif; ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="ualp_save_payment_settings"><?php wp_nonce_field('ualp_save_payment_settings'); ?>
            <h2><?php esc_html_e('Freemius', 'ua-listing-promotion'); ?></h2>
            <table class="form-table">
                <tr><th><label for="ualp-fs-product"><?php esc_html_e('Product / plugin ID', 'ua-listing-promotion'); ?></label></th><td><input id="ualp-fs-product" class="regular-text" name="settings[freemius_product_id]" value="<?php echo esc_attr($s['freemius_product_id']); ?>"></td></tr>
                <tr><th><label for="ualp-fs-secret"><?php esc_html_e('Webhook secret key', 'ua-listing-promotion'); ?></label></th><td><input id="ualp-fs-secret" type="password" autocomplete="new-password" class="regular-text" name="settings[freemius_secret_key]" value="<?php echo esc_attr($s['freemius_secret_key']); ?>"><p class="description"><?php esc_html_e('Used to verify the x-signature header. Never exposed to visitors.', 'ua-listing-promotion'); ?></p></td></tr>
                <tr><th><label for="ualp-fs-url"><?php esc_html_e('Checkout URL (optional)', 'ua-listing-promotion'); ?></label></th><td><input id="ualp-fs-url" type="url" class="regular-text" name="settings[freemius_checkout_url]" value="<?php echo esc_attr($s['freemius_checkout_url']); ?>"></td></tr>
            </table>
            <h3><?php esc_html_e('Freemius plan ID per package', 'ua-listing-promotion'); ?></h3>
            <table class="widefat striped"><thead><tr><th><?php esc_html_e('Package', 'ua-listing-promotion'); ?></th><th><?php esc_html_e('Plan ID', 'ua-listing-promotion'); ?></th></tr></thead><tbody>
            <?php foreach ($packages as $p) : ?><tr><td><?php echo esc_html($p['name']); ?></td><td><input class="regular-text" name="plans[<?php echo esc_attr($p['id']); ?>]" value="<?php echo esc_attr($plans[$p['id']] ?? ''); ?>"></td></tr><?php endforeach; ?>
            </tbody></table>
            <h2><?php esc_html_e('Privat Konvert', 'ua-listing-promotion'); ?></h2>
            <table class="form-table">
                <tr><th><label for="ualp-pk-url"><?php esc_html_e('Payment link', 'ua-listing-promotion'); ?></label></th><td><input id="ualp-pk-url" type="url" class="regular-text" name="settings[privat_url]" value="<?php echo esc_attr($s['privat_url']); ?>"></td></tr>
                <tr><th><label for="ualp-pk-payee"><?php esc_html_e('Payee', 'ua-listing-promotion'); ?></label></th><td><input id="ualp-pk-payee" class="regular-text" name="settings[privat_payee]" value="<?php echo esc_attr($s['privat_payee']); ?>"></td></tr>
                <tr><th><label for="ualp-pk-details"><?php esc_html_e('Payment instructions', 'ua-listing-promotion'); ?></label></th><td><textarea id="ualp-pk-details" class="large-text" rows="3" name="settings[privat_details]"><?php echo esc_textarea($s['privat_details']); ?></textarea></td></tr>
                <tr><th><label for="ualp-currency"><?php esc_html_e('Currency', 'ua-listing-promotion'); ?></label></th><td><input id="ualp-currency" class="small-text" name="settings[currency]" value="<?php echo esc_attr($s['currency']); ?>"></td></tr>
            </table>
            <h2><?php esc_html_e('Whitelist', 'ua-listing-promotion'); ?></h2>
            <table class="form-table">
                <tr><th><label for="ualp-emails"><?php esc_html_e('Email addresses (one per line)', 'ua-listing-promotion'); ?></label></th><td><textarea id="ualp-emails" class="large-text" rows="4" name="settings[whitelist_emails]"><?php echo esc_textarea($s['whitelist_emails']); ?></textarea></td></tr>
                <tr><th><label for="ualp-domains"><?php esc_html_e('Domains (one per line)', 'ua-listing-promotion'); ?></label></th><td><textarea id="ualp-domains" class="large-text" rows="4" name="settings[whitelist_domains]"><?php echo esc_textarea($s['whitelist_domains']); ?></textarea></td></tr>
            </table><?php submit_button(__('Save payment settings', 'ua-listing-promotion')); ?>
        </form>
        <hr><h2><?php esc_html_e('Recent transactions', 'ua-listing-promotion'); ?></h2>
        <table class="widefat striped"><thead><tr><th>ID</th><th><?php esc_html_e('Date', 'ua-listing-promotion'); ?></th><th><?php esc_html_e('User', 'ua-listing-promotion'); ?></th><th><?php esc_html_e('Listing', 'ua-listing-promotion'); ?></th><th><?php esc_html_e('Package', 'ua-listing-promotion'); ?></th><th><?php esc_html_e('Amount', 'ua-listing-promotion'); ?></th><th><?php esc_html_e('Gateway / status', 'ua-listing-promotion'); ?></th><th><?php esc_html_e('Action', 'ua-listing-promotion'); ?></th></tr></thead><tbody>
        <?php if ($rows) : foreach ($rows as $row) : ?><tr><td><?php echo (int) $row->id; ?></td><td><?php echo esc_html($row->created_at); ?></td><td><?php echo esc_html($row->user_email); ?></td><td><a href="<?php echo esc_url(get_edit_post_link($row->listing_id)); ?>">#<?php echo (int) $row->listing_id; ?></a></td><td><?php echo esc_html($row->package_name); ?></td><td><?php echo esc_html($row->amount . ' ' . $row->currency); ?></td><td><?php echo esc_html($row->gateway . ' / ' . $row->status); ?></td><td>
        <?php if (in_array($row->status, array('trust_pending','active'), true)) : ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="ualp_reconcile"><input type="hidden" name="id" value="<?php echo (int) $row->id; ?>"><?php wp_nonce_field('ualp_reconcile_' . $row->id); ?><select name="decision"><option value="confirmed"><?php esc_html_e('Confirm', 'ua-listing-promotion'); ?></option><option value="refunded"><?php esc_html_e('Refund / revoke', 'ua-listing-promotion'); ?></option></select><button class="button"><?php esc_html_e('Apply', 'ua-listing-promotion'); ?></button></form><?php else : echo '&mdash;'; endif; ?>
        </td></tr><?php endforeach; else : ?><tr><td colspan="8"><?php esc_html_e('No transactions yet.', 'ua-listing-promotion'); ?></td></tr><?php endif; ?>
        </tbody></table></div>
        <?php
    }

    private static function whitelist_match($email) {
        $s = self::settings();
        $email = strtolower(trim($email));
        $emails = preg_split('/[\s,;]+/', strtolower($s['whitelist_emails']), -1, PREG_SPLIT_NO_EMPTY);
        if (in_array($email, $emails, true)) { return true; }
        $domain = substr(strrchr($email, '@') ?: '', 1);
        $domains = preg_split('/[\s,;]+/', strtolower($s['whitelist_domains']), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($domains as $allowed) {
            $allowed = ltrim($allowed, '@.');
            if ($domain && ($domain === $allowed || substr($domain, -strlen('.'.$allowed)) === '.'.$allowed)) { return true; }
        }
        return false;
    }

    private static function user_listings($user_id) {
        return get_posts(array('post_type'=>'hp_listing','post_status'=>array('publish','pending','draft'),'author'=>(int)$user_id,'numberposts'=>-1,'orderby'=>'date','order'=>'DESC'));
    }

    public static function packages_shortcode() {
        if (!is_user_logged_in()) { return '<p>' . esc_html__('Please sign in to promote your listings.', 'ua-listing-promotion') . '</p>'; }
        $user = wp_get_current_user();
        $s = self::settings();
        $packages = UALP_Admin::packages();
        $plans = get_option('ualp_freemius_plan_map', array());
        $uapm_plan = '';
        if (class_exists('UAPM\\PayBox\\UPB_Services')) {
            $svc = call_user_func(array('UAPM\\PayBox\\UPB_Services', 'by_slug'), 'ua-listing-promotion');
            $uapm_plan = is_array($svc) ? sanitize_text_field($svc['freemius_plan_id'] ?? '') : '';
        }
        $listings = self::user_listings($user->ID);
        if (!$listings) { return '<p>' . esc_html__('You do not have any listings yet.', 'ua-listing-promotion') . '</p>'; }
        ob_start(); ?>
        <div class="ualp-store"><h3><?php esc_html_e('Promote your listing', 'ua-listing-promotion'); ?></h3>
        <?php foreach ($packages as $p) : if (empty($p['enabled'])) { continue; } $plan_id = sanitize_text_field($plans[$p['id']] ?? $uapm_plan); $fs_on = !empty($s['freemius_product_id']) && !empty($s['freemius_secret_key']) && !empty($plan_id) && (float)$p['price'] > 0; $pk_on = !empty($s['privat_url']) && (float)$p['price'] > 0; ?>
            <div class="ualp-package"><h4><?php echo esc_html($p['name']); ?></h4><p><?php echo esc_html($p['price'] . ' ' . $s['currency'] . ' · ' . (int)$p['duration'] . ' ' . __('days', 'ua-listing-promotion')); ?></p>
            <?php if ($fs_on || $pk_on) : ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="ualp_purchase"><input type="hidden" name="package_id" value="<?php echo esc_attr($p['id']); ?>"><?php wp_nonce_field('ualp_purchase_' . $p['id']); ?>
            <label><?php esc_html_e('Your listing', 'ua-listing-promotion'); ?> <select name="listing_id" required><?php foreach ($listings as $listing) : ?><option value="<?php echo (int)$listing->ID; ?>"><?php echo esc_html($listing->post_title); ?></option><?php endforeach; ?></select></label>
            <?php if ($fs_on && $pk_on) : ?><label><?php esc_html_e('Payment method', 'ua-listing-promotion'); ?> <select name="gateway"><option value="freemius">Freemius</option><option value="privat">Privat Konvert</option></select></label><?php elseif ($fs_on) : ?><input type="hidden" name="gateway" value="freemius"><?php else : ?><input type="hidden" name="gateway" value="privat"><?php endif; ?>
            <button type="submit"><?php esc_html_e('Continue to payment', 'ua-listing-promotion'); ?></button></form><?php else : ?><p><?php esc_html_e('Payment options are not configured for this package yet.', 'ua-listing-promotion'); ?></p><?php endif; ?></div>
        <?php endforeach; ?>
        <?php if (self::whitelist_match($user->user_email)) : ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="ualp_whitelist_activate"><?php wp_nonce_field('ualp_whitelist_activate'); ?><label><?php esc_html_e('Whitelist activation — select listing', 'ua-listing-promotion'); ?> <select name="listing_id"><?php foreach ($listings as $listing) : ?><option value="<?php echo (int)$listing->ID; ?>"><?php echo esc_html($listing->post_title); ?></option><?php endforeach; ?></select></label><select name="package_id"><?php foreach ($packages as $p) : if (!empty($p['enabled'])) : ?><option value="<?php echo esc_attr($p['id']); ?>"><?php echo esc_html($p['name']); ?></option><?php endif; endforeach; ?></select><button type="submit"><?php esc_html_e('Activate from whitelist', 'ua-listing-promotion'); ?></button></form><?php endif; ?>
        </div><?php return ob_get_clean();
    }

    public static function dashboard_shortcode() {
        if (!is_user_logged_in()) { return '<p>' . esc_html__('Please sign in to view your promotions.', 'ua-listing-promotion') . '</p>'; }
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE user_id=%d ORDER BY id DESC LIMIT 100', get_current_user_id()));
        ob_start(); ?><div class="ualp-dashboard"><h3><?php esc_html_e('My promotion history', 'ua-listing-promotion'); ?></h3><table><thead><tr><th><?php esc_html_e('Listing', 'ua-listing-promotion'); ?></th><th><?php esc_html_e('Package', 'ua-listing-promotion'); ?></th><th><?php esc_html_e('Date', 'ua-listing-promotion'); ?></th><th><?php esc_html_e('Payment', 'ua-listing-promotion'); ?></th><th><?php esc_html_e('Status', 'ua-listing-promotion'); ?></th></tr></thead><tbody>
        <?php foreach ($rows as $r) : $types = (array) json_decode($r->promotion_types, true); $still_active = false; foreach ($types as $type) { if (UALP_Engine::has_type((int) $r->listing_id, $type)) { $still_active = true; break; } } $display_status = in_array($r->status, array('active','confirmed','trust_pending'), true) ? ($still_active ? $r->status : 'expired') : $r->status; ?><tr><td><?php echo esc_html(get_the_title($r->listing_id)); ?></td><td><?php echo esc_html($r->package_name); ?></td><td><?php echo esc_html($r->created_at); ?></td><td><?php echo esc_html($r->gateway . ' — ' . $r->amount . ' ' . $r->currency); ?></td><td><?php echo esc_html($display_status); ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php return ob_get_clean();
    }

    private static function package_by_id($id) {
        foreach (UALP_Admin::packages() as $p) { if (!empty($p['enabled']) && isset($p['id']) && (string)$p['id'] === (string)$id) { return $p; } }
        return null;
    }

    private static function owns_listing($listing_id, $user_id) {
        $post = get_post(absint($listing_id));
        return $post && 'hp_listing' === $post->post_type && (int)$post->post_author === (int)$user_id;
    }

    private static function insert_transaction($data) {
        global $wpdb;
        $now = current_time('mysql', true);
        $row = array_merge(array(
            'order_key' => wp_generate_password(48, false, false),
            'user_id' => 0, 'user_email' => '', 'listing_id' => 0, 'package_id' => '',
            'package_name' => '', 'promotion_types' => '', 'duration' => 0, 'amount' => 0,
            'currency' => 'UAH', 'gateway' => '', 'gateway_ref' => '', 'status' => 'pending',
            'notes' => '', 'created_at' => $now, 'updated_at' => $now,
        ), $data);
        $wpdb->insert(self::table(), $row);
        return $wpdb->insert_id ? $row : false;
    }

    public static function purchase() {
        if (!is_user_logged_in()) { auth_redirect(); }
        $uid = get_current_user_id();
        $package_id = sanitize_key(wp_unslash($_POST['package_id'] ?? ''));
        check_admin_referer('ualp_purchase_' . $package_id);
        $listing_id = absint($_POST['listing_id'] ?? 0);
        $gateway = sanitize_key(wp_unslash($_POST['gateway'] ?? ''));
        $package = self::package_by_id($package_id);
        if (!$package || (float)($package['price'] ?? 0) <= 0 || !self::owns_listing($listing_id, $uid) || !in_array($gateway, array('freemius','privat'), true)) { wp_die(esc_html__('Invalid purchase request.', 'ua-listing-promotion')); }
        if (class_exists('UALP_Frontend')) { delete_user_meta($uid, UALP_Frontend::OFFER_META); }
        $user = wp_get_current_user();
        $s = self::settings();
        $tx = self::insert_transaction(array(
            'user_id'=>$uid,'user_email'=>sanitize_email($user->user_email),'listing_id'=>$listing_id,
            'package_id'=>$package_id,'package_name'=>$package['name'],'promotion_types'=>wp_json_encode($package['types']),
            'duration'=>(int)$package['duration'],'amount'=>(float)$package['price'],'currency'=>$s['currency'],'gateway'=>$gateway,
            'status'=>'pending','notes'=>'Created from inline listing promotion offer or owner listing actions.',
        ));
        if (!$tx) { wp_die(esc_html__('Could not create transaction.', 'ua-listing-promotion')); }
        global $wpdb;
        $order_key = $tx['order_key'];
        if ('privat' === $gateway) {
            if (empty($s['privat_url'])) { wp_die(esc_html__('Privat Konvert payment link is not configured.', 'ua-listing-promotion')); }
            foreach ((array)$package['types'] as $type) { UALP_Engine::grant($listing_id, $type, (int)$package['duration'], 'privat-trust', $order_key); }
            $wpdb->update(self::table(), array('status'=>'trust_pending','updated_at'=>current_time('mysql',true),'notes'=>'Activated immediately by agreed trust-based Privat Konvert flow; administrator reconciliation required.'), array('order_key'=>$order_key));
            $url = add_query_arg(array('amount'=>$package['price'],'comment'=>$user->user_email), $s['privat_url']);
            wp_redirect(esc_url_raw($url)); exit;
        }
        $plans = get_option('ualp_freemius_plan_map', array());
        $plan = isset($plans[$package_id]) ? sanitize_text_field($plans[$package_id]) : '';
        if (!$plan && class_exists('UAPM\\PayBox\\UPB_Services')) { $svc = call_user_func(array('UAPM\\PayBox\\UPB_Services', 'by_slug'), 'ua-listing-promotion'); $plan = is_array($svc) ? sanitize_text_field($svc['freemius_plan_id'] ?? '') : ''; }
        if (empty($s['freemius_product_id']) || empty($s['freemius_secret_key']) || !$plan) {
            wp_die(esc_html__('Freemius product, webhook secret and a plan ID for this package must be configured first.', 'ua-listing-promotion'));
        }
        $base = $s['freemius_checkout_url'] ? $s['freemius_checkout_url'] : 'https://checkout.freemius.com/plugin/' . rawurlencode($s['freemius_product_id']) . '/plan/' . rawurlencode($plan) . '/';
        $url = add_query_arg(array('user_email'=>$user->user_email,'readonly_user'=>'true','success_url'=>add_query_arg(array('ualp_order'=>$order_key), home_url('/'))), $base);
        wp_redirect(esc_url_raw($url)); exit;
    }

    public static function whitelist_activate() {
        if (!is_user_logged_in()) { auth_redirect(); }
        check_admin_referer('ualp_whitelist_activate');
        $uid = get_current_user_id();
        $user = wp_get_current_user();
        if (!self::whitelist_match($user->user_email)) { wp_die(esc_html__('This account is not on the whitelist.', 'ua-listing-promotion')); }
        $listing_id = absint($_POST['listing_id'] ?? 0);
        $package = self::package_by_id(sanitize_key(wp_unslash($_POST['package_id'] ?? '')));
        if (!$package || !self::owns_listing($listing_id, $uid)) { wp_die(esc_html__('Invalid listing or package.', 'ua-listing-promotion')); }
        $tx = self::insert_transaction(array('user_id'=>$uid,'user_email'=>$user->user_email,'listing_id'=>$listing_id,'package_id'=>$package['id'],'package_name'=>$package['name'],'promotion_types'=>wp_json_encode($package['types']),'duration'=>(int)$package['duration'],'amount'=>0,'currency'=>self::settings()['currency'],'gateway'=>'whitelist','status'=>'active','notes'=>'Whitelist activation.'));
        foreach ((array)$package['types'] as $type) { UALP_Engine::grant($listing_id, $type, (int)$package['duration'], 'whitelist', $tx['order_key']); }
        wp_safe_redirect(wp_get_referer() ?: home_url('/')); exit;
    }

    public static function routes() {
        register_rest_route('ualp/v1', '/freemius/webhook', array('methods'=>'POST','permission_callback'=>'__return_true','callback'=>array(__CLASS__,'freemius_webhook')));
    }

    private static function value($a, $path, $default = '') {
        foreach (explode('.', $path) as $part) { if (!is_array($a) || !array_key_exists($part,$a)) { return $default; } $a=$a[$part]; }
        return $a;
    }

    public static function freemius_webhook($request) {
        $s = self::settings();
        if (empty($s['freemius_secret_key'])) { return new WP_REST_Response(array('error'=>'Webhook is not configured.'), 404); }
        $raw = $request->get_body();
        $sig = preg_replace('/^sha256=/i','',trim((string)$request->get_header('x-signature')));
        $expected = hash_hmac('sha256',$raw,$s['freemius_secret_key']);
        if (!$sig || !hash_equals($expected,$sig)) { return new WP_REST_Response(array('error'=>'Invalid signature.'),401); }
        $data = json_decode($raw,true);
        if (!is_array($data)) { return new WP_REST_Response(array('error'=>'Invalid JSON.'),400); }
        $event = strtolower((string)self::value($data,'type',self::value($data,'event.type',self::value($data,'action',''))));
        $event_data = is_array($data['data'] ?? null) ? $data['data'] : array();
        $objects = is_array($data['objects'] ?? null) ? $data['objects'] : array();
        $payment = is_array($event_data['payment'] ?? null) ? $event_data['payment'] : (is_array($objects['payment'] ?? null) ? $objects['payment'] : array());
        $license = is_array($event_data['license'] ?? null) ? $event_data['license'] : (is_array($objects['license'] ?? null) ? $objects['license'] : array());
        $user = is_array($event_data['user'] ?? null) ? $event_data['user'] : (is_array($objects['user'] ?? null) ? $objects['user'] : array());
        foreach ($objects as $object) {
            if (!is_array($object)) { continue; }
            if (!$payment && isset($object['license_id'], $object['plan_id'])) { $payment = $object; }
            if (!$license && isset($object['secret_key'], $object['id'])) { $license = $object; }
            if (!$user && !empty($object['email'])) { $user = $object; }
        }
        $product = (string)self::value($data,'plugin_id',self::value($license,'plugin_id',''));
        $plan = (string)self::value($license,'plan_id',self::value($event_data,'plan_id',self::value($payment,'plan_id',self::value($data,'plan_id',''))));
        $email = sanitize_email((string)self::value($user,'email',self::value($data,'user.email',self::value($event_data,'email',self::value($license,'email','')))));
        if (!$product || $product !== (string)$s['freemius_product_id']) { return new WP_REST_Response(array('error'=>'Product mismatch.'),403); }
        $sandbox = !empty($data['is_sandbox']) || !empty($event_data['is_sandbox']) || !empty($payment['is_sandbox']) || strtolower((string)self::value($data,'environment','')) === 'sandbox';
        if ($sandbox) { return new WP_REST_Response(array('received'=>true,'ignored'=>'sandbox'),200); }
        $plans = get_option('ualp_freemius_plan_map',array());
        $package_id = '';
        foreach ($plans as $pid=>$configured) { if ((string)$configured === $plan) { $package_id = (string)$pid; break; } }
        if (!$package_id || !$email) { return new WP_REST_Response(array('error'=>'No matching plan or purchaser email.'),400); }
        $payment_id = (string)self::value($payment,'id',self::value($data,'id',self::value($license,'id','')));
        if (!$payment_id) { return new WP_REST_Response(array('error'=>'Missing payment identifier.'),400); }
        global $wpdb;
        $table = self::table();
        if (in_array($event, array('payment.refund','payment.dispute.closed','payment.dispute.lost','license.cancelled','license.canceled','license.deactivated','license.expired','license.deleted'), true)) {
            $ref = (string)self::value($payment,'id',self::value($data,'id',''));
            $old = $ref ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE gateway='freemius' AND gateway_ref=%s",$ref)) : null;
            if (!$old && $package_id && $email) {
                $old = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE gateway='freemius' AND package_id=%s AND LOWER(user_email)=LOWER(%s) AND status='active' ORDER BY id DESC LIMIT 1",$package_id,$email));
            }
            if ($old) {
                foreach ((array)json_decode($old->promotion_types,true) as $type) { UALP_Engine::revoke((int)$old->listing_id,$type); }
                $wpdb->update($table,array('status'=>'refunded','updated_at'=>current_time('mysql',true),'notes'=>'Promotion revoked by signed Freemius refund/revocation webhook.'),array('id'=>(int)$old->id));
            }
            return new WP_REST_Response(array('received'=>true,'revoked'=>(bool)$old),200);
        }
        $existing = $wpdb->get_row($wpdb->prepare("SELECT id,status FROM {$table} WHERE gateway='freemius' AND gateway_ref=%s",$payment_id));
        if ($existing) { return new WP_REST_Response(array('received'=>true,'duplicate'=>true),200); }
        $matches = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE gateway='freemius' AND status='pending' AND package_id=%s AND LOWER(user_email)=LOWER(%s) ORDER BY id DESC LIMIT 2",$package_id,$email));
        if (!$matches) { return new WP_REST_Response(array('error'=>'No pending order matches this payment.'),404); }
        if (count($matches) !== 1) { return new WP_REST_Response(array('error'=>'More than one pending order matches this payment. Cancel duplicate checkouts and retry.'),409); }
        $tx = $matches[0];
        $amount = (float)self::value($payment,'gross',self::value($payment,'amount',0));
        if ('payment.created' !== $event || $amount <= 0) { return new WP_REST_Response(array('received'=>true,'ignored'=>true),200); }
        $types = json_decode($tx->promotion_types,true);
        foreach ((array)$types as $type) { UALP_Engine::grant((int)$tx->listing_id,$type,(int)$tx->duration,'freemius',$payment_id); }
        $wpdb->update($table,array('status'=>'active','gateway_ref'=>sanitize_text_field($payment_id),'amount'=>$amount,'currency'=>sanitize_text_field((string)self::value($payment,'currency',$tx->currency)),'updated_at'=>current_time('mysql',true),'notes'=>'Activated by verified production Freemius payment.created webhook.'),array('id'=>(int)$tx->id));
        return new WP_REST_Response(array('received'=>true,'activated'=>true),200);
    }

    public static function reconcile() {
        if (!current_user_can('manage_options')) { wp_die(esc_html__('Permission denied.', 'ua-listing-promotion')); }
        $id = absint($_POST['id'] ?? 0); check_admin_referer('ualp_reconcile_' . $id);
        $decision = sanitize_key(wp_unslash($_POST['decision'] ?? ''));
        global $wpdb; $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE id=%d',$id));
        if (!$row) { wp_die(esc_html__('Transaction not found.', 'ua-listing-promotion')); }
        if ('confirmed' === $decision) {
            $wpdb->update(self::table(),array('status'=>'confirmed','updated_at'=>current_time('mysql',true),'notes'=>$row->notes . ' Admin confirmed payment.'),array('id'=>$id));
        } elseif ('refunded' === $decision) {
            $types = json_decode($row->promotion_types,true);
            foreach ((array)$types as $type) { UALP_Engine::revoke((int)$row->listing_id,$type); }
            $wpdb->update(self::table(),array('status'=>'refunded','updated_at'=>current_time('mysql',true),'notes'=>$row->notes . ' Admin marked refunded and revoked promotion.'),array('id'=>$id));
        }
        wp_safe_redirect(wp_get_referer() ?: admin_url('edit.php?post_type=hp_listing&page=ualp-payments')); exit;
    }
}
