<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Inline promotion offer after listing submission and quick actions in the
 * HivePress listing-management menu.
 */
final class UALP_Frontend {
    const OFFER_META = 'ualp_pending_promotion_offer';

    public static function init() {
        add_action('hivepress/v1/models/listing/update_status', array(__CLASS__, 'capture_submission'), 10, 4);
        add_filter('hivepress/v1/menus/listing_manage/items', array(__CLASS__, 'listing_manage_items'), 20, 2);
        add_action('wp_footer', array(__CLASS__, 'render_offer_modal'), 99);
        add_action('wp_ajax_ualp_dismiss_offer', array(__CLASS__, 'dismiss_offer'));
    }

    /**
     * HivePress fires this after a listing status change.
     * Only the first transition from a draft into a submitted state triggers
     * the offer, so later moderation or edits do not repeatedly show it.
     */
    public static function capture_submission($listing_id, $new_status, $old_status, $listing) {
        $listing_id = absint($listing_id);
        if (!$listing_id || !in_array($new_status, array('publish', 'pending'), true) ||
            !in_array($old_status, array('auto-draft', 'draft'), true)) {
            return;
        }

        if (get_post_meta($listing_id, '_ualp_promotion_offer_prompted', true)) {
            return;
        }

        $post = get_post($listing_id);
        if (!$post || 'hp_listing' !== $post->post_type || !$post->post_author) {
            return;
        }

        update_post_meta($listing_id, '_ualp_promotion_offer_prompted', 1);
        update_user_meta((int) $post->post_author, self::OFFER_META, $listing_id);
    }

    /**
     * Add quick promotion links to each listing's native management menu.
     */
    public static function listing_manage_items($items, $menu) {
        if (!is_user_logged_in() || !is_object($menu) || !method_exists($menu, 'get_context')) {
            return $items;
        }

        $listing = $menu->get_context('listing');
        if (!$listing || !method_exists($listing, 'get_id')) {
            return $items;
        }

        $listing_id = absint($listing->get_id());
        $owner_id = method_exists($listing, 'get_user__id') ? absint($listing->get_user__id()) : 0;
        if (!$listing_id || get_current_user_id() !== $owner_id) {
            return $items;
        }

        $current_url = function_exists('hivepress') && isset(hivepress()->router)
            ? hivepress()->router->get_current_url()
            : home_url('/account/listings/');

        foreach (array(
            'highlight' => __('Highlight', 'ua-listing-promotion'),
            'top'       => __('Move to top', 'ua-listing-promotion'),
        ) as $type => $label) {
            $items['ualp_' . $type] = array(
                'label' => $label,
                'url'   => add_query_arg(
                    array('ualp_promote' => $listing_id, 'ualp_preset' => $type),
                    remove_query_arg(array('ualp_promote', 'ualp_preset'), $current_url)
                ),
                '_order' => 850 + ('top' === $type ? 1 : 0),
            );
        }

        return $items;
    }

    private static function requested_listing_id() {
        if (!is_user_logged_in()) {
            return 0;
        }

        $listing_id = absint(get_user_meta(get_current_user_id(), self::OFFER_META, true));
        if (!$listing_id && isset($_GET['ualp_promote'])) {
            $listing_id = absint(wp_unslash($_GET['ualp_promote']));
        }

        $post = get_post($listing_id);
        if (!$post || 'hp_listing' !== $post->post_type || (int) $post->post_author !== get_current_user_id()) {
            return 0;
        }

        return $listing_id;
    }

    private static function package_supports_preset($package, $preset) {
        if (!$preset) { return true; }
        $map = array(
            'highlight' => array('highlight', 'vip'),
            'top'       => array('top', 'vip'),
        );
        return isset($map[$preset]) && (bool) array_intersect((array) ($package['types'] ?? array()), $map[$preset]);
    }

    public static function render_offer_modal() {
        if (is_admin() || !is_user_logged_in()) { return; }

        $listing_id = self::requested_listing_id();
        if (!$listing_id) { return; }

        $listing_title = get_the_title($listing_id);
        $settings = UALP_Commerce::settings();
        $packages = UALP_Admin::packages();
        $plans = get_option('ualp_freemius_plan_map', array());
        $preset = isset($_GET['ualp_preset']) ? sanitize_key(wp_unslash($_GET['ualp_preset'])) : '';
        $uapm_plan = '';

        if (class_exists('UAPM\\PayBox\\UPB_Services')) {
            $service_class = 'UAPM\\PayBox\\UPB_Services';
            if (is_callable(array($service_class, 'by_slug'))) {
                $service = call_user_func(array($service_class, 'by_slug'), 'ua-listing-promotion');
                $uapm_plan = is_array($service) ? sanitize_text_field($service['freemius_plan_id'] ?? '') : '';
            }
        }

        $has_packages = false;
        $dismiss_nonce = wp_create_nonce('ualp_dismiss_offer');
        ?>
        <div id="ualp-promotion-modal" class="ualp-modal" role="dialog" aria-modal="true" aria-labelledby="ualp-modal-title">
            <div class="ualp-modal__backdrop"></div>
            <div class="ualp-modal__panel">
                <button type="button" class="ualp-modal__close" aria-label="<?php esc_attr_e('Close', 'ua-listing-promotion'); ?>">&times;</button>
                <h2 id="ualp-modal-title"><?php esc_html_e('Your listing is submitted!', 'ua-listing-promotion'); ?></h2>
                <p><?php echo esc_html(sprintf(__('Would you like to promote “%s” and attract more attention?', 'ua-listing-promotion'), $listing_title)); ?></p>
                <div class="ualp-modal__packages">
                    <?php foreach ($packages as $package) :
                        if (empty($package['enabled']) || (float) ($package['price'] ?? 0) <= 0 ||
                            !self::package_supports_preset($package, $preset)) { continue; }

                        $plan_id = sanitize_text_field($plans[$package['id']] ?? $uapm_plan);
                        $freemius_on = !empty($settings['freemius_product_id']) && !empty($settings['freemius_secret_key']) && !empty($plan_id);
                        $privat_on = !empty($settings['privat_url']);
                        if (!$freemius_on && !$privat_on) { continue; }
                        $has_packages = true;
                        ?>
                        <div class="ualp-modal__package">
                            <h3><?php echo esc_html($package['name']); ?></h3>
                            <p class="ualp-modal__price"><?php echo esc_html($package['price'] . ' ' . $settings['currency']); ?></p>
                            <p><?php echo esc_html((int) $package['duration'] . ' ' . __('days', 'ua-listing-promotion')); ?></p>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <input type="hidden" name="action" value="ualp_purchase">
                                <input type="hidden" name="package_id" value="<?php echo esc_attr($package['id']); ?>">
                                <input type="hidden" name="listing_id" value="<?php echo (int) $listing_id; ?>">
                                <?php wp_nonce_field('ualp_purchase_' . $package['id']); ?>
                                <?php if ($freemius_on && $privat_on) : ?>
                                    <label><?php esc_html_e('Payment method', 'ua-listing-promotion'); ?>
                                        <select name="gateway">
                                            <option value="freemius">Freemius</option>
                                            <option value="privat">Privat Konvert</option>
                                        </select>
                                    </label>
                                <?php elseif ($freemius_on) : ?>
                                    <input type="hidden" name="gateway" value="freemius">
                                <?php else : ?>
                                    <input type="hidden" name="gateway" value="privat">
                                <?php endif; ?>
                                <button type="submit" class="button button-primary"><?php esc_html_e('Promote listing', 'ua-listing-promotion'); ?></button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if (!$has_packages) : ?>
                    <p><?php esc_html_e('Promotion packages are not configured for online payment yet. You can continue using your listing normally.', 'ua-listing-promotion'); ?></p>
                <?php endif; ?>
                <button type="button" class="ualp-modal__skip"><?php esc_html_e('No, thanks — continue', 'ua-listing-promotion'); ?></button>
            </div>
        </div>
        <style>
            .ualp-modal{position:fixed;inset:0;z-index:999999;display:flex;align-items:center;justify-content:center;padding:18px}
            .ualp-modal__backdrop{position:absolute;inset:0;background:rgba(12,20,32,.72)}
            .ualp-modal__panel{position:relative;width:min(900px,100%);max-height:90vh;overflow:auto;background:#fff;color:#202a36;border-radius:14px;padding:28px;box-shadow:0 18px 70px rgba(0,0,0,.3)}
            .ualp-modal__panel h2{margin:0 42px 8px 0}.ualp-modal__close{position:absolute;right:16px;top:12px;border:0;background:transparent;font-size:30px;cursor:pointer}
            .ualp-modal__packages{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px;margin:22px 0}
            .ualp-modal__package{border:1px solid #dce2e8;border-radius:10px;padding:16px;display:flex;flex-direction:column;gap:8px}
            .ualp-modal__package h3,.ualp-modal__package p{margin:0}.ualp-modal__price{font-size:22px;font-weight:700}
            .ualp-modal__package form{margin-top:auto}.ualp-modal__package label{display:block;margin:10px 0}.ualp-modal__package select{max-width:100%}
            .ualp-modal__skip{border:0;background:transparent;text-decoration:underline;cursor:pointer;padding:8px 0}
            @media(max-width:600px){.ualp-modal__panel{padding:22px 16px}.ualp-modal__packages{grid-template-columns:1fr}}
        </style>
        <script>
        (function(){
            var modal=document.getElementById('ualp-promotion-modal');
            if(!modal)return;
            var close=function(){
                modal.remove();
                var data=new URLSearchParams();
                data.set('action','ualp_dismiss_offer');
                data.set('_ajax_nonce',<?php echo wp_json_encode($dismiss_nonce); ?>);
                if(window.fetch){fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:data.toString()});}
            };
            modal.querySelectorAll('.ualp-modal__close,.ualp-modal__skip,.ualp-modal__backdrop').forEach(function(el){el.addEventListener('click',close);});
            document.addEventListener('keydown',function(e){if(e.key==='Escape'&&document.getElementById('ualp-promotion-modal'))close();});
        })();
        </script>
        <?php
    }

    public static function dismiss_offer() {
        check_ajax_referer('ualp_dismiss_offer');
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => 'not_logged_in'), 403);
        }
        delete_user_meta(get_current_user_id(), self::OFFER_META);
        wp_send_json_success();
    }
}
