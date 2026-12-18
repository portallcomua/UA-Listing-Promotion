<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Optional UA Project Manager bridge.
 * Registers this product for UAPM administration only. Promotion purchases and
 * their transaction ledger will remain independent from UAPM.
 */
final class UALP_PayBox {
    const SERVICE_SLUG = 'ua-listing-promotion';
    const SERVICE_NAME = 'UA Listing Promotion';

    public static function init() {
        if (!class_exists('UAPM\\PayBox\\UPB_Services')) { return; }
        self::register_service();
    }

    public static function register_service() {
        $class = 'UAPM\\PayBox\\UPB_Services';
        if (!class_exists($class) || !is_callable(array($class, 'by_slug')) || !is_callable(array($class, 'register'))) {
            return 0;
        }

        $existing = call_user_func(array($class, 'by_slug'), self::SERVICE_SLUG);
        if (is_array($existing) && !empty($existing['id'])) {
            // Earlier versions registered this service as disabled; enable it
            // without overwriting the payment credentials configured in UAPM.
            if (empty($existing['enabled']) && is_callable(array($class, 'save'))) {
                $existing['enabled'] = 1;
                $existing['service_type'] = 'license';
                $existing['slug'] = self::SERVICE_SLUG;
                $existing['name'] = self::SERVICE_NAME;
                call_user_func(array($class, 'save'), (int) $existing['id'], $existing);
            }
            return (int) $existing['id'];
        }

        return (int) call_user_func(array($class, 'register'), self::SERVICE_SLUG, self::SERVICE_NAME, array(
            'service_type' => 'license',
            'description'  => 'UA Listing Promotion PRO plugin service.',
            'enabled'      => 1,
            'payment_mode' => 'both',
        ));
    }
}
