<?php
/**
 * Plugin Name:       Reflektit Try-On
 * Plugin URI:        https://reflektit.com
 * Description:       Adds Reflektit's "Try it on" button to WooCommerce product pages. The popup is the same one every Reflektit dashboard website uses.
 * Version:           0.1.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:  11.3
 * Author:            Reflektit
 * License:           GPL-2.0-or-later
 * Text Domain:       reflektit-try-on
 *
 * ADR-0264: a WordPress site is a dashboard website. The plugin only places a button
 * and loads Reflektit's SDK from the Reflektit origin; the popup, consent and every
 * request to Reflektit belong to that SDK. The plugin stores no shopper data.
 */

defined('ABSPATH') || exit;

const REFLEKTIT_OPTION = 'reflektit_try_on';
const REFLEKTIT_VERSION = '0.1.1';

// The plugin reads products only; it never touches orders, the cart or checkout.
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

function reflektit_settings() {
    return wp_parse_args(get_option(REFLEKTIT_OPTION, []), [
        'origin'    => 'https://reflektit.com',
        'website'   => '',
        'category'  => 'glasses',
        'placement' => 'upper_body',
    ]);
}

/* ---------- Settings page ---------- */

add_action('admin_menu', function () {
    add_options_page('Reflektit Try-On', 'Reflektit Try-On', 'manage_options', 'reflektit-try-on', 'reflektit_settings_page');
});

add_action('admin_init', function () {
    register_setting('reflektit_try_on', REFLEKTIT_OPTION, ['sanitize_callback' => 'reflektit_sanitize']);
});

function reflektit_sanitize($input) {
    $old = reflektit_settings();
    $out = $old;
    $origin = untrailingslashit(esc_url_raw(trim($input['origin'] ?? '')));
    $parts = wp_parse_url($origin);
    // The camera and the SDK both need HTTPS; localhost is allowed for development.
    if ($parts && (($parts['scheme'] ?? '') === 'https' || in_array($parts['host'] ?? '', ['localhost', '127.0.0.1'], true)) && empty($parts['path'])) {
        $out['origin'] = $origin;
    } else {
        add_settings_error(REFLEKTIT_OPTION, 'origin', __('The Reflektit address must be an https:// origin with no path.', 'reflektit-try-on'));
    }
    $website = strtolower(trim($input['website'] ?? ''));
    if ($website === '' || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $website)) {
        $out['website'] = $website;
    } else {
        add_settings_error(REFLEKTIT_OPTION, 'website', __('The website ID is the UUID shown in your Reflektit dashboard.', 'reflektit-try-on'));
    }
    $out['category'] = in_array($input['category'] ?? '', ['glasses', 'clothing'], true) ? $input['category'] : $old['category'];
    $out['placement'] = in_array($input['placement'] ?? '', ['upper_body', 'lower_body', 'full_body'], true) ? $input['placement'] : $old['placement'];
    return $out;
}

function reflektit_settings_page() {
    if (!current_user_can('manage_options')) return;
    $s = reflektit_settings();
    $name = REFLEKTIT_OPTION;
    ?>
    <div class="wrap">
      <h1>Reflektit Try-On</h1>
      <p><?php esc_html_e('Register this site in your Reflektit dashboard, switch photo try-on on there, then paste its website ID here.', 'reflektit-try-on'); ?></p>
      <?php if (!class_exists('WooCommerce')) : ?>
        <div class="notice notice-warning inline"><p><?php esc_html_e('WooCommerce is not active. The button appears on WooCommerce product pages only.', 'reflektit-try-on'); ?></p></div>
      <?php endif; ?>
      <?php if ($s['website'] !== '') : ?>
        <p><?php esc_html_e('Each try-on uses previews from your plan. Choose a plan or buy a top-up in your Reflektit dashboard, by card or with your WooCommerce.com account.', 'reflektit-try-on'); ?>
          <a class="button" href="<?php echo esc_url($s['origin'] . '/dashboard/settings/billing'); ?>" target="_blank" rel="noopener"><?php esc_html_e('Choose a plan', 'reflektit-try-on'); ?></a></p>
      <?php endif; ?>
      <form method="post" action="options.php">
        <?php settings_fields('reflektit_try_on'); ?>
        <table class="form-table" role="presentation">
          <tr><th scope="row"><label for="reflektit-website"><?php esc_html_e('Website ID', 'reflektit-try-on'); ?></label></th>
            <td><input id="reflektit-website" class="regular-text code" name="<?php echo esc_attr($name); ?>[website]" value="<?php echo esc_attr($s['website']); ?>" placeholder="00000000-0000-0000-0000-000000000000" />
            <p class="description"><?php esc_html_e('Leave empty to hide the button.', 'reflektit-try-on'); ?></p></td></tr>
          <tr><th scope="row"><label for="reflektit-category"><?php esc_html_e('Products are', 'reflektit-try-on'); ?></label></th>
            <td><select id="reflektit-category" name="<?php echo esc_attr($name); ?>[category]">
              <option value="glasses" <?php selected($s['category'], 'glasses'); ?>><?php esc_html_e('Glasses', 'reflektit-try-on'); ?></option>
              <option value="clothing" <?php selected($s['category'], 'clothing'); ?>><?php esc_html_e('Clothing', 'reflektit-try-on'); ?></option>
            </select></td></tr>
          <tr><th scope="row"><label for="reflektit-placement"><?php esc_html_e('Clothing is worn on', 'reflektit-try-on'); ?></label></th>
            <td><select id="reflektit-placement" name="<?php echo esc_attr($name); ?>[placement]">
              <option value="upper_body" <?php selected($s['placement'], 'upper_body'); ?>><?php esc_html_e('Upper body', 'reflektit-try-on'); ?></option>
              <option value="lower_body" <?php selected($s['placement'], 'lower_body'); ?>><?php esc_html_e('Lower body', 'reflektit-try-on'); ?></option>
              <option value="full_body" <?php selected($s['placement'], 'full_body'); ?>><?php esc_html_e('Full body', 'reflektit-try-on'); ?></option>
            </select></td></tr>
          <tr><th scope="row"><label for="reflektit-origin"><?php esc_html_e('Reflektit address', 'reflektit-try-on'); ?></label></th>
            <td><input id="reflektit-origin" class="regular-text code" name="<?php echo esc_attr($name); ?>[origin]" value="<?php echo esc_attr($s['origin']); ?>" /></td></tr>
        </table>
        <?php submit_button(); ?>
      </form>
    </div>
    <?php
}

/* ---------- Product page button ---------- */

add_action('woocommerce_after_add_to_cart_form', function () {
    global $product;
    $s = reflektit_settings();
    if (!$s['website'] || !$product instanceof WC_Product) return;
    $image = wp_get_attachment_image_url($product->get_image_id(), 'full');
    // Without a product image the popup has nothing to try on.
    if (!$image) return;
    // The shopper's browser reads the image. One on another host (a CDN) may lack CORS
    // headers, so it is served from this site's own address instead.
    if (wp_parse_url($image, PHP_URL_HOST) !== wp_parse_url(home_url(), PHP_URL_HOST)) {
        $image = rest_url('reflektit/v1/image/' . $product->get_id());
    }

    wp_enqueue_script('reflektit-try-on', plugins_url('assets/reflektit-try-on.js', __FILE__), [], REFLEKTIT_VERSION, ['strategy' => 'defer', 'in_footer' => true]);
    wp_localize_script('reflektit-try-on', 'reflektitTryOn', [
        'origin'  => $s['origin'],
        'website' => $s['website'],
        'failed'  => __('Try-on could not start. Please try again.', 'reflektit-try-on'),
    ]);

    $item = [
        'sku'         => $product->get_sku() ?: (string) $product->get_id(),
        'name'        => $product->get_name(),
        'price'       => html_entity_decode(wp_strip_all_tags(wc_price($product->get_price())), ENT_QUOTES, 'UTF-8'),
        'description' => wp_html_excerpt(wp_strip_all_tags($product->get_short_description() ?: $product->get_description()), 300),
        'imageUrl'    => $image,
        'category'    => $s['category'],
        'placement'   => $s['category'] === 'glasses' ? 'face' : $s['placement'],
    ];
    printf(
        '<div class="reflektit-try-on"><button type="button" class="button alt wp-element-button" style="min-height:44px;margin-top:8px" data-reflektit="%s">%s</button><p class="reflektit-try-on-error" role="alert" hidden></p></div>',
        esc_attr(wp_json_encode($item)),
        esc_html__('Try it on', 'reflektit-try-on')
    );
});

/* ---------- Same-origin product image ---------- */

// Serves only the main image of a published product, so it is not an open proxy: the
// address fetched comes from the shop's own media library, never from the request.
add_action('rest_api_init', function () {
    register_rest_route('reflektit/v1', '/image/(?P<id>\d+)', [
        'methods'             => 'GET',
        'permission_callback' => '__return_true',
        'callback'            => 'reflektit_product_image',
    ]);
});

function reflektit_product_image(WP_REST_Request $request) {
    $product = function_exists('wc_get_product') ? wc_get_product((int) $request['id']) : null;
    if (!$product || $product->get_status() !== 'publish' || $product->get_catalog_visibility() === 'hidden' || post_password_required($product->get_id())) {
        return new WP_Error('reflektit_not_found', 'Not found', ['status' => 404]);
    }
    $url = wp_get_attachment_image_url($product->get_image_id(), 'full');
    // wp_safe_remote_get refuses private and local network addresses.
    $response = $url ? wp_safe_remote_get($url, ['timeout' => 10, 'limit_response_size' => 8 * MB_IN_BYTES]) : null;
    $type = $response && !is_wp_error($response) ? wp_remote_retrieve_header($response, 'content-type') : '';
    if (wp_remote_retrieve_response_code($response) !== 200 || !in_array(strtok($type, ';'), ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return new WP_Error('reflektit_image', 'Image unavailable', ['status' => 502]);
    }
    // Raw bytes, not the REST API's JSON.
    header('Content-Type: ' . strtok($type, ';'));
    header('Cache-Control: public, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    echo wp_remote_retrieve_body($response); // phpcs:ignore WordPress.Security.EscapeOutput -- image bytes
    exit;
}
