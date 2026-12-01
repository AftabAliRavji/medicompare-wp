<?php

if (!defined('ABSPATH')) exit;

class MediCompare_Pharmacy_Registration {

    public function __construct() {
        add_shortcode('mc_pharmacy_register', [$this, 'render_registration_form']);
        add_action('init', [$this, 'handle_registration']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_recaptcha_assets']);
    }

    /* ---------------------------------------------------------
       AUTO-GENERATE PHARMACY CODE
    --------------------------------------------------------- */
    private function generate_pharmacy_code() {
        $last = (int) get_option('mc_last_pharmacy_code', 0);
        $next = $last + 1;

        update_option('mc_last_pharmacy_code', $next);

        return 'PHARM-' . str_pad($next, 5, '0', STR_PAD_LEFT);
    }
    
    //enqueue the reCAPTHCA script needed
    public function enqueue_recaptcha_assets() {
         if (!is_page('pharmacy-registration')) {
             return; 
         } 
         wp_enqueue_script( 'google-recaptcha', 'https://www.google.com/recaptcha/api.js', [], null, true ); 
    }

    private function find_pharmacy_by_email($email) {
        if (!$email) return null;

        $q = new WP_Query([
            'post_type'      => 'mc_pharmacy',
            'posts_per_page' => 1,
            'meta_query'     => [
                [
                    'key'   => '_mc_email',
                    'value' => $email,
                ]
            ]
        ]);

        if (!$q->have_posts()) return null;

        return $q->posts[0];
    }

    /* ---------------------------------------------------------
       RENDER FORM
    --------------------------------------------------------- */
    public function render_registration_form() {

        if (is_admin()) {
            return '<div class="mc-admin-preview">Pharmacy Registeration Preview</div>';
        }

        ob_start();

        ?>

    <script>
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({
        event: 'registration_view'
    });
    </script>

    <?php

        /* ⭐ ADD HEADER + ASSET PATH HERE */
        $mc_assets = plugin_dir_url(dirname(__FILE__, 2)) . 'assets/img/';
        include dirname(__FILE__, 3) . '/templates/header-pharmacy.php';
        /* ⭐ END HEADER */

        if (!empty($_GET['registered'])) {
            ?>
                <script>
                window.dataLayer = window.dataLayer || [];
                window.dataLayer.push({
                    event: 'pharmacy_registration_completed'
                });
                </script>
            <?php
            echo '<div class="mc-success">Registration successful! Please wait for verification.</div>';
            return ob_get_clean();
        }

        ?>
        <?php
            mc_render_hero([
                'kicker'      => 'PHARMACY REGISTRATION',
                'title'       => 'Join Source Med Pharma',
                'description' => 'Register your pharmacy to compare prices, manage orders and access supplier pricing from one platform.',
            ]);

        ?>

        <div class="mc-registration-wrapper">

            <div class="mc-registration-card">

                <div class="mc-registration-introduction">

                    <p class="mc-registration-eyebrow">
                        PHARMACY PORTAL
                    </p>

                    <h2 class="mc-registration-title">
                        Register Your Pharmacy
                    </h2>

                    <p>
                        Complete the details below and our onboarding team will review your registration.
                    </p>

                </div>

                <form method="post" class="mc-register-form">

                    <?php wp_nonce_field('mc_pharmacy_register', 'mc_pharmacy_register_nonce'); ?>

                    <div class="mc-registration-grid">

                        <div class="mc-register-form-row">
                            <label>Pharmacy Name</label>
                            <input
                                type="text"
                                name="mc_pharmacy_name"
                                placeholder="Enter pharmacy name"
                                required
                            >
                        </div>

                        <div class="mc-register-form-row">
                            <label>Email Address</label>
                            <input
                                type="email"
                                name="mc_email"
                                placeholder="Enter email address"
                                required
                            >
                        </div>

                        <div class="mc-register-form-row">
                            <label>Phone Number</label>
                            <input
                                type="text"
                                name="mc_phone"
                                placeholder="Enter phone number"
                            >
                        </div>

                        <div class="mc-register-form-row">
                            <label>GPhC Number</label>
                            <input
                                type="text"
                                name="mc_gphc_number"
                                placeholder="Enter GPhC number"
                            >
                        </div>

                        <div class="mc-register-form-row">
                            <label>Address Line 1</label>
                            <input
                                type="text"
                                name="mc_address_line_1"
                                placeholder="Enter address line 1"
                                required
                            >
                        </div>

                        <div class="mc-register-form-row">
                            <label>Address Line 2</label>
                            <input
                                type="text"
                                name="mc_address_line_2"
                                placeholder="Enter address line 2"
                            >
                        </div>

                        <div class="mc-register-form-row">
                            <label>City</label>
                            <input
                                type="text"
                                name="mc_city"
                                placeholder="Enter city"
                                required
                            >
                        </div>

                        <div class="mc-register-form-row">
                            <label>Postcode</label>
                            <input
                                type="text"
                                name="mc_postcode"
                                placeholder="Enter postcode"
                                required
                            >
                        </div>

                        <div class="mc-register-form-row">
                            <label>Contact Name</label>
                            <input
                                type="text"
                                name="mc_contact_name"
                                placeholder="Enter contact name"
                                required
                            >
                        </div>

                        <div class="mc-register-form-row">
                            <label>Password</label>
                            <input
                                type="password"
                                name="mc_password"
                                placeholder="Create password"
                                required
                            >
                        </div>

                        <div class="mc-register-form-row">
                            <label>Confirm Password</label>
                            <input
                                type="password"
                                name="mc_password_confirm"
                                placeholder="Confirm password"
                                required
                            >
                        </div>

                    </div>

                    <div class="mc-register-captcha">
                        <div
                            class="g-recaptcha"
                            data-sitekey="6LeaBgstAAAAAKApstMhgvBj8zMYO9gxOv0cs7Yc">
                        </div>
                    </div>

                    <div class="mc-register-submit-row">

                        <button
                            type="submit"
                            name="mc_register_submit">

                            Register Pharmacy

                        </button>

                    </div>

                </form>

            </div>

        </div>

        <?php

        return ob_get_clean();
    }

    /* ---------------------------------------------------------
       HANDLE REGISTRATION
    --------------------------------------------------------- */
    public function handle_registration() {

        if (!isset($_POST['mc_register_submit'])) return;

        if (!isset($_POST['mc_pharmacy_register_nonce']) ||
            !wp_verify_nonce($_POST['mc_pharmacy_register_nonce'], 'mc_pharmacy_register')) {
            return;
        }

        $email = sanitize_email($_POST['mc_email']);

        // Validate passwords
        if ($_POST['mc_password'] !== $_POST['mc_password_confirm']) {
            wp_die('Passwords do not match.');
        }

        // Validate email uniqueness at WP user level
        if (email_exists($email)) {
            wp_die('Email already registered.');
        }

        // Validate reCAPTCHA
        $response = wp_remote_post("https://www.google.com/recaptcha/api/siteverify", [
            'body' => [
                'secret'   => '6LeaBgstAAAAAJze9-SGJTKvqoHUDCkjlHEYbIyM',
                'response' => isset($_POST['g-recaptcha-response']) ? $_POST['g-recaptcha-response'] : '',
            ]
        ]);

        if (is_wp_error($response)) {
            wp_die('reCAPTCHA request failed.');
        }

        $result = json_decode(wp_remote_retrieve_body($response));
        if (empty($result->success)) {
            wp_die('reCAPTCHA failed.');
        }

        /* ---------------------------------------------------------
           CREATE USER
        --------------------------------------------------------- */
        $user_id = wp_create_user(
            $email,
            sanitize_text_field($_POST['mc_password']),
            $email
        );

        if (is_wp_error($user_id)) {
            wp_die('Could not create user.');
        }

        wp_update_user([
            'ID'   => $user_id,
            'role' => 'pharmacy_user'
        ]);

        /* ---------------------------------------------------------
           FIND OR CREATE PHARMACY CPT ENTRY (MATCH BY EMAIL)
        --------------------------------------------------------- */
        $existing = $this->find_pharmacy_by_email($email);

        if ($existing) {
            $post_id = $existing->ID;
            $pharmacy_code = get_post_meta($post_id, '_mc_pharmacy_code', true);
            if (!$pharmacy_code) {
                $pharmacy_code = $this->generate_pharmacy_code();
                update_post_meta($post_id, '_mc_pharmacy_code', $pharmacy_code);
            }
        } else {
            $pharmacy_code = $this->generate_pharmacy_code();

            $post_id = wp_insert_post([
                'post_title'  => sanitize_text_field($_POST['mc_pharmacy_name']),
                'post_type'   => 'mc_pharmacy',
                'post_status' => 'publish'
            ]);

            update_post_meta($post_id, '_mc_pharmacy_code', $pharmacy_code);
        }

        // Update / set meta from form
        update_post_meta($post_id, '_mc_email', $email);
        update_post_meta($post_id, '_mc_phone', sanitize_text_field($_POST['mc_phone']));
        update_post_meta($post_id, '_mc_address_line_1', sanitize_text_field($_POST['mc_address_line_1']));
        update_post_meta($post_id, '_mc_address_line_2', sanitize_text_field($_POST['mc_address_line_2']));
        update_post_meta($post_id, '_mc_city', sanitize_text_field($_POST['mc_city']));
        update_post_meta($post_id, '_mc_postcode', sanitize_text_field($_POST['mc_postcode']));
        update_post_meta($post_id, '_mc_gphc_number', sanitize_text_field($_POST['mc_gphc_number']));
        update_post_meta($post_id, '_mc_contact_name', sanitize_text_field($_POST['mc_contact_name']));

        // Status + trial (only if not already set)
        $status = get_post_meta($post_id, '_mc_status', true);
        if (!$status) {
            update_post_meta($post_id, '_mc_status', 'pending_verification');
        }

        $trial_start = get_post_meta($post_id, '_mc_trial_start', true);
        $trial_end   = get_post_meta($post_id, '_mc_trial_end', true);

        if (!$trial_start) {
            update_post_meta($post_id, '_mc_trial_start', time());
        }
        if (!$trial_end) {
            update_post_meta($post_id, '_mc_trial_end', strtotime('+30 days'));
        }

        // Link user → pharmacy
        update_user_meta($user_id, '_mc_pharmacy_id', $post_id);

        /* ---------------------------------------------------------
        SEND ADMIN NOTIFICATION EMAIL
        --------------------------------------------------------- */
        $admin_email = get_option('admin_email');

        $subject = 'New Pharmacy Registration – Verification Required';

        $message  = "Hello Admin,\n\n";
        $message .= "A new pharmacy has registered and is awaiting verification.\n\n";
        $message .= "Pharmacy Name: " . sanitize_text_field($_POST['mc_pharmacy_name']) . "\n";
        $message .= "Email: " . $email . "\n";
        $message .= "GPhC Number: " . sanitize_text_field($_POST['mc_gphc_number']) . "\n\n";
        $message .= "View in admin:\n";
        $message .= admin_url("post.php?post={$post_id}&action=edit") . "\n\n";
        $message .= "Regards,\nSource Med Pharma System";

        wp_mail($admin_email, $subject, $message);

        // Redirect
        wp_redirect(add_query_arg('registered', '1', wp_get_referer()));
        exit;
    }
}

new MediCompare_Pharmacy_Registration();
