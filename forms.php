<?php
/*
Plugin Name: Dynamic Checkout Forms for Products
Description: Attach custom forms to products, collect user input before checkout, and send purchase links upon admin approval.
Version: 1.0
Author: Salin Team
Author URI: https://salinteam.com
*/

// Register CPT for product forms
add_action('init', function () {
    register_post_type('product_form', [
        'labels' => [
            'name' => 'فرم‌های محصولات',
            'singular_name' => 'فرم محصول'
        ],
        'public' => false,
        'show_ui' => true,
        'supports' => ['title'],
        'menu_icon' => 'dashicons-forms'
    ]);
});

// Add meta boxes
add_action('add_meta_boxes', function () {
    add_meta_box('form_fields', 'فیلدهای فرم', 'dcf_form_fields_meta_box', 'product_form');
    add_meta_box('linked_product', 'محصول مرتبط', 'dcf_product_meta_box', 'product_form');
});

function dcf_form_fields_meta_box($post) {
    $fields = get_post_meta($post->ID, '_dcf_fields', true);
    if (!is_array($fields)) $fields = [];
    ?>
    <div id="dcf-fields-wrapper" style="direction: rtl;">
        <?php foreach ($fields as $index => $field) : ?>
            <div class="dcf-field">
                <select name="dcf_fields[<?= $index ?>][type]">
                    <option value="text" <?= $field['type'] === 'text' ? 'selected' : '' ?>>متن</option>
                </select>
                <input type="text" name="dcf_fields[<?= $index ?>][label]" placeholder="عنوان" value="<?= esc_attr($field['label']) ?>">
                <input type="text" name="dcf_fields[<?= $index ?>][name]" placeholder="name" value="<?= esc_attr($field['name']) ?>">
                <label><input type="checkbox" name="dcf_fields[<?= $index ?>][required]" value="1" <?= !empty($field['required']) ? 'checked' : '' ?>> الزامی</label>
                <button class="remove-field button button-small">❌ حذف</button>
            </div>
        <?php endforeach; ?>
    </div>
    <button type="button" id="add-dcf-field" class="button button-primary">➕ افزودن فیلد</button>
    <style>
        .dcf-field {
            margin-bottom: 10px;
            background: #f9f9f9;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 5px;
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }
        .dcf-field input[type="text"], .dcf-field select {
            min-width: 120px;
            padding: 5px;
            border: 1px solid #ccc;
            border-radius: 3px;
        }
    </style>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const wrapper = document.getElementById('dcf-fields-wrapper');
            const addBtn = document.getElementById('add-dcf-field');
            let fieldCount = wrapper.querySelectorAll('.dcf-field').length;

function addField(label = '', name = '', required = false) {
    const index = Date.now(); // استفاده از timestamp برای یکتایی
    const div = document.createElement('div');
    div.className = 'dcf-field';
    div.innerHTML = `
        <select name="dcf_fields[${index}][type]">
            <option value="text">متن</option>
        </select>
        <input type="text" name="dcf_fields[${index}][label]" placeholder="عنوان" value="${label}">
        <input type="text" name="dcf_fields[${index}][name]" placeholder="name" value="${name}">
        <label><input type="checkbox" name="dcf_fields[${index}][required]" value="1" ${required ? 'checked' : ''}> الزامی</label>
        <button class="remove-field button button-small">❌ حذف</button>
    `;
    wrapper.appendChild(div);
}


            addBtn.addEventListener('click', () => {
                addField();
            });

            wrapper.addEventListener('click', function (e) {
                if (e.target.classList.contains('remove-field')) {
                    e.preventDefault();
                    e.target.closest('.dcf-field').remove();
                }
            });
        });
    </script>
    <?php
}

function dcf_product_meta_box($post) {
    $product_id = get_post_meta($post->ID, '_linked_product_id', true);
    $products = get_posts(['post_type' => 'product', 'numberposts' => -1]);
    echo '<select name="linked_product_id" style="width:100%; max-width:300px;">';
    echo '<option value="">انتخاب محصول</option>';
    foreach ($products as $product) {
        echo '<option value="' . $product->ID . '"' . selected($product_id, $product->ID, false) . '>' . esc_html($product->post_title) . '</option>';
    }
    echo '</select>';
}

add_action('save_post', function ($post_id) {
    if (isset($_POST['linked_product_id'])) {
        $product_id = intval($_POST['linked_product_id']);
        update_post_meta($post_id, '_linked_product_id', $product_id);

        // ذخیره قیمت محصول همزمان با ذخیره فرم
        $product = wc_get_product($product_id);
        if ($product) {
            update_post_meta($post_id, '_linked_product_price', $product->get_price());
        }
    }
    if (isset($_POST['dcf_fields']) && is_array($_POST['dcf_fields'])) {
        $cleaned = array_filter($_POST['dcf_fields'], function($f) {
            return !empty($f['label']) && !empty($f['name']);
        });
        update_post_meta($post_id, '_dcf_fields', array_values($cleaned));
    }
});

// نمایش فرم در صفحه checkout
add_action('woocommerce_before_checkout_form', function () {
    if (!is_user_logged_in()) return; // ❌ اگر کاربر لاگین نکرده، هیچی نشون نده

    if (isset($_GET['dcf_submitted'])) {
        echo '<div style="background:#dff0d8;padding:15px;margin:15px 0;border:1px solid #d0e9c6; direction:rtl; text-align:right;">فرم ارسال شد. پس از تأیید، لینک خرید برای شما ارسال می‌شود.</div>';
    }

    if (WC()->cart->is_empty()) return;

    $items = WC()->cart->get_cart();
    foreach ($items as $item) {
        $product_id = $item['product_id'];
        $forms = get_posts([
            'post_type' => 'product_form',
            'meta_query' => [[
                'key' => '_linked_product_id',
                'value' => $product_id,
                'compare' => '='
            ]],
            'numberposts' => 1
        ]);

        if (!empty($forms)) {
            $fields = get_post_meta($forms[0]->ID, '_dcf_fields', true);
            echo '<div class="product-form" style="direction:rtl; text-align:right; margin-top:30px;">
            <h3 class="dcf-user-form-title">لطفاً فرم زیر را تکمیل کنید:</h3>
            <p class="dcf-user-form-text">
            لطفا جهت ثبت نام در دوره اطلاعات خود را وارد نمایید، لینک پرداخت پس از تایید برایتان ارسال خواهد شد.
            </p>
            <form method="post" class="dcf-user-form">';
            foreach ($fields as $field) {
                $required = !empty($field['required']) ? 'required' : '';
                echo '<p><label>' . esc_html($field['label']) . '<br>';
                echo '<input type="text" name="' . esc_attr($field['name']) . '" ' . $required . ' style="width:100%; padding:6px; margin-top:4px;  border-radius:4px;">';
                echo '</label></p>';
            }
            echo '<input type="hidden" name="dcf_form_product_id" value="' . esc_attr($product_id) . '">';
            echo '<button type="submit" name="dcf_form_submit" style="background:#007cba;color:#fff;padding:10px 20px;border:none;border-radius:5px;cursor:pointer;">ارسال فرم</button>';
            echo '</form></div>';
        }
    }
});


// ذخیره فرم ارسال شده و جلوگیری از ادامه خرید
add_action('template_redirect', function () {
    if (isset($_POST['dcf_form_submit'])) {
        $product_id = intval($_POST['dcf_form_product_id']);
        $user_email = wp_get_current_user()->user_email;
        $form_data = json_encode($_POST);

        global $wpdb;
        $table = $wpdb->prefix . 'dcf_submissions';
        $wpdb->insert($table, [
            'product_id' => $product_id,
            'email' => $user_email,
            'data' => $form_data,
            'approved' => 0,
            'created_at' => current_time('mysql')
        ]);

        wp_redirect(add_query_arg('dcf_submitted', '1', wc_get_checkout_url()));
        exit;
    }
});
/**** */
// Register CPT for product forms
add_action('init', function () {
    register_post_type('product_form', [
        'labels' => [
            'name' => 'فرم‌های محصولات',
            'singular_name' => 'فرم محصول'
        ],
        'public' => false,
        'show_ui' => true,
        'supports' => ['title'],
        'menu_icon' => 'dashicons-forms'
    ]);
});

// Create DB table for submissions
register_activation_hook(__FILE__, function () {
    global $wpdb;
    $table = $wpdb->prefix . 'dcf_submissions';
    $charset = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE IF NOT EXISTS $table (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        product_id BIGINT UNSIGNED,
        email VARCHAR(190),
        data LONGTEXT,
        approved TINYINT DEFAULT 0,
        payment_link TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $charset;";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
});

// Add submenu for admin to view submissions
add_action('admin_menu', function () {
    add_submenu_page('edit.php?post_type=product_form', 'ارسال‌های فرم', '📥 ارسال‌ها', 'manage_options', 'dcf-submissions', 'dcf_render_submissions_page');
});

function dcf_render_submissions_page() {
    global $wpdb;
    $table = $wpdb->prefix . 'dcf_submissions';
    $rows = $wpdb->get_results("SELECT * FROM $table ORDER BY created_at DESC");

    echo '<div class="wrap"><h1>📥 فرم‌های ارسال‌شده</h1><table class="widefat fixed striped"><thead><tr><th>محصول</th><th>اطلاعات کاربر</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>';
    
    foreach ($rows as $row) {
        $product = get_post($row->product_id);
        $data = json_decode($row->data, true);

        // فیلتر فیلدهای سیستمی
        unset($data['dcf_form_product_id'], $data['dcf_form_submit']);

        // گرفتن labelها از فرم محصول
        $form = get_posts([
            'post_type' => 'product_form',
            'meta_query' => [[
                'key' => '_linked_product_id',
                'value' => $row->product_id,
                'compare' => '='
            ]],
            'numberposts' => 1
        ]);

        $field_labels = [];
        if (!empty($form)) {
            $fields = get_post_meta($form[0]->ID, '_dcf_fields', true);
            foreach ($fields as $f) {
                $field_labels[$f['name']] = $f['label'];
            }
        }

        // ساخت جدول اطلاعات کاربر
        $info = '<table>';
        foreach ($data as $key => $value) {
            $label = isset($field_labels[$key]) ? $field_labels[$key] : ucfirst(str_replace('_', ' ', $key));
            $info .= '<tr><td style="font-weight:bold">' . esc_html($label) . '</td><td>' . esc_html($value) . '</td></tr>';
        }
        $info .= '</table>';

        // ساخت سطر جدول مدیریت
        echo '<tr>';
        echo '<td>' . ($product ? esc_html($product->post_title) : '-') . '</td>';
        echo '<td>' . $info . '</td>';
        echo '<td>' . ($row->approved ? '✅ تایید شده' : '⏳ در انتظار') . '</td>';
        echo '<td>';

        if (!$row->approved) {
            $approve_url = wp_nonce_url(admin_url('admin-post.php?action=dcf_approve&id=' . $row->id), 'dcf_approve_' . $row->id);
            echo '<a class="button button-primary" href="' . esc_url($approve_url) . '">ارسال لینک خرید</a>';
        }

        // اگر لینک پرداخت موجود بود، نمایش بده
        if (!empty($row->payment_link)) {
            echo '<div style="margin-top:10px;"><input type="text" readonly value="' . esc_url($row->payment_link) . '" style="width:100%;font-size:12px;"></div>';
        }

        echo '</td>';
        echo '</tr>';
    }

    echo '</tbody></table></div>';
}


add_action('admin_post_dcf_approve', function () {
    if (!isset($_GET['id']) || !current_user_can('manage_options')) wp_die('دسترسی غیرمجاز');
    $id = intval($_GET['id']);
    check_admin_referer('dcf_approve_' . $id);

    global $wpdb;
    $table = $wpdb->prefix . 'dcf_submissions';
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id));
    if (!$row || $row->approved) {
        wp_redirect(admin_url('edit.php?post_type=product_form&page=dcf-submissions'));
        exit;
    }

    // ساخت سفارش جدید برای کاربر
    $user = get_user_by('email', $row->email);
    $user_id = $user ? $user->ID : 0;

    $order = wc_create_order(['customer_id' => $user_id]);
    $order->add_product(wc_get_product($row->product_id), 1); // یک عدد از محصول
    $order->set_address([], 'billing'); // آدرس الزامی نیست
    $order->calculate_totals();

    // ← اول لینک پرداخت رو بساز، بعد استفاده کن
    $payment_url = $order->get_checkout_payment_url();

    // ثبت در متای سفارش
    update_post_meta($order->get_id(), '_dcf_manual_payment_link', $payment_url);

    // ارسال ایمیل به کاربر
    // ایمیل با قالب HTML
    $to = $row->email;
    $subject = 'لینک پرداخت سفارش شما';
    $message = '
        <div style="direction:rtl; font-family:tahoma; line-height:1.8;">
            <p>کاربر گرامی،</p>
            <p>لینک پرداخت سفارش شما آماده است. برای پرداخت، روی دکمه زیر کلیک کنید:</p>
            <p><a href="' . esc_url($payment_url) . '" style="background:#2271b1;color:#fff;padding:10px 20px;text-decoration:none;border-radius:5px;">پرداخت سفارش</a></p>
            <p>در صورت مشکل می‌توانید از لینک زیر هم استفاده کنید:</p>
            <p><a href="' . esc_url($payment_url) . '">' . esc_html($payment_url) . '</a></p>
            <hr>
            <p>با تشکر،<br>تیم پشتیبانی سایت</p>
        </div>
    ';

    $headers = ['Content-Type: text/html; charset=UTF-8'];

    wp_mail($to, $subject, $message, $headers);


    // ثبت به عنوان تأیید شده
    $wpdb->update($table, [
        'approved' => 1,
        'payment_link' => $payment_url
    ], ['id' => $id]);

    wp_redirect(admin_url('edit.php?post_type=product_form&page=dcf-submissions'));
    exit;
});


add_action('wp_head', function () {
    ?>
    <style>
    .dcf-user-form {
        width: 50%;
        max-width: 600px;
        margin: 30px auto;
        padding: 20px;
        border: 2px solid rgba(0, 0, 0, 0.1);
        border-radius: 10px;
        background-color: #fafafa;
        box-shadow: 0 4px 10px rgba(0,0,0,0.05);
        direction: rtl;
        text-align: right;
    }

    .dcf-user-form-title {
        text-align: center;
        font-size: 24px;
    }
    .dcf-user-form-text {
        text-align: center;
        margin-top: 10px;
    }

    .dcf-user-form p {
        margin-bottom: 15px;
    }

    .dcf-user-form label {
        display: block;
        font-weight: bold;
        margin-bottom: 5px;
    }

    .dcf-user-form input[type="text"],
    .dcf-user-form input[type="email"],
    .dcf-user-form input[type="tel"] {
        width: 100%;
        padding: 10px;
        border-radius: 6px;
        border: 1px solid #ccc;
        font-size: 15px;
    }

    .dcf-user-form button {
        background-color: #0073aa;
        color: white;
        padding: 10px 20px;
        border: none;
        border-radius: 6px;
        font-size: 16px;
        cursor: pointer;
    }

    .dcf-user-form button:hover {
        background-color: #005a87;
    }

    @media (max-width: 768px) {
        .dcf-user-form {
            width: 90%;
            padding: 15px;
        }
        .dcf-user-form-title {
            font-size: 16px;
        }
        .dcf-user-form-text {
            font-size: 14px;
            padding: 10px;
        }
    }
    </style>
    <?php
});

// حذف فرم checkout پیش‌فرض ووکامرس
add_action('template_redirect', function () {
    if (is_checkout()) {
        remove_all_actions('woocommerce_checkout_order_review');
        remove_all_actions('woocommerce_checkout_before_customer_details');
        remove_all_actions('woocommerce_checkout_billing');
        remove_all_actions('woocommerce_checkout_shipping');
        remove_all_actions('woocommerce_checkout_after_customer_details');
        remove_all_actions('woocommerce_checkout_before_order_review');
        remove_all_actions('woocommerce_checkout_after_order_review');
        remove_all_actions('woocommerce_checkout_order_review');
        remove_all_actions('woocommerce_checkout_terms_and_conditions');
        remove_all_actions('woocommerce_checkout_payment');
    }
});
add_filter('woocommerce_order_button_html', '__return_empty_string');

/* */
function dcf_custom_form_exists_for_cart() {
    $items = WC()->cart->get_cart();
    foreach ($items as $item) {
        $product_id = $item['product_id'];
        $forms = get_posts([
            'post_type' => 'product_form',
            'meta_query' => [[
                'key' => '_linked_product_id',
                'value' => $product_id,
                'compare' => '='
            ]],
            'numberposts' => 1
        ]);
        if (!empty($forms)) {
            return true;
        }
    }
    return false;
}
add_action('wp_head', function () {
    if (is_checkout() && dcf_custom_form_exists_for_cart()) {
        echo '<style>
            .woocommerce-billing-fields,
            .woocommerce-additional-fields,
            .woocommerce-checkout-review-order,
            .woocommerce-checkout-payment,
            .woocommerce #customer_details,
            form.checkout .col2-set {
                display: none !important;
            }
        </style>';
    }
});


