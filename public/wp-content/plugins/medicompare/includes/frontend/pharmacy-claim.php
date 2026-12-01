<?php

if (!defined('ABSPATH')) exit;

class MediCompare_Pharmacy_Claim {

    public function __construct() {
        // Generate tokens when pharmacies are created via CSV
        add_action('mc_csv_pharmacy_imported', [$this, 'generate_claim_token_after_csv'], 10, 1);
        // Generate tokens when pharmacies are create via admin - Pharmacies Add New section
        add_action( 'mc_admin_pharmacy_created', [$this, 'generate_claim_token_after_admin'], 10, 1 );

        // Front-end claim flow
        add_shortcode('mc_pharmacy_claim', [$this, 'render_claim_form']);
        add_action('init', [$this, 'handle_claim_submission']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_recaptcha_assets']);
    }

    //enqueue the recaptcha script
    public function enqueue_recaptcha_assets() { 
        if ( !is_page([ 'complete-registration', 'pharmacy-registration' ]) ) { 
            return; 
        } 
        wp_enqueue_script( 'google-recaptcha', 'https://www.google.com/recaptcha/api.js', [], null, true ); 
    }

    /* ---------------------------------------------------------
       SECURE TOKEN
    --------------------------------------------------------- */
    private function create_secure_token() {
        return bin2hex(random_bytes(32)); // 64-char secure token
    }

    private function get_pharmacy_by_token($token) {
        if (!$token) return null;

        $q = new WP_Query([
            'post_type'      => 'mc_pharmacy',
            'posts_per_page' => 1,
            'meta_query'     => [
                [
                    'key'   => '_mc_claim_token',
                    'value' => $token,
                ]
            ]
        ]);

        if (!$q->have_posts()) return null;

        $post   = $q->posts[0];
        $expiry = (int) get_post_meta($post->ID, '_mc_claim_token_expiry', true);

        if (!$expiry || $expiry < time()) {
            return null;
        }

        return $post;
    }

    /* ---------------------------------------------------------
       WHEN PHARMACY CREATED IN ADMIN
    --------------------------------------------------------- */
    public function generate_claim_token($post_id, $post, $update) {

        error_log("MC CLAIM: generate_claim_token() fired for post_id={$post_id}, update=" . ($update ? 'true' : 'false') . ", post_type={$post->post_type}");

        if ($post->post_type !== 'mc_pharmacy') {
            error_log("MC CLAIM: exiting because post_type is {$post->post_type}, not mc_pharmacy");
            return;
        }

        // If token already exists, do nothing
        $existing = get_post_meta($post_id, '_mc_claim_token', true);
        if ($existing) {
            error_log("MC CLAIM: token already exists, skipping");
            return;
        }

        $email = get_post_meta($post_id, '_mc_email', true);
        error_log("MC CLAIM: email meta for post_id={$post_id} is: " . var_export($email, true));

        if (!$email) {
            error_log("MC CLAIM: exiting because email is empty");
            return;
        }

        $token  = $this->create_secure_token();
        $expiry = time() + (48 * 60 * 60); // 48 hours

        update_post_meta($post_id, '_mc_claim_token', $token);
        update_post_meta($post_id, '_mc_claim_token_expiry', $expiry);

        error_log("MC CLAIM: token generated for post_id={$post_id}: {$token}");

        // Setup email (admin-created or CSV-imported pharmacy)
        $this->send_claim_email($email, $token);
    }

    /* ---------------------------------------------------------
       WHEN PHARMACY IMPORTED VIA CSV
    --------------------------------------------------------- */
    public function generate_claim_token_after_csv($post_id) {
        $email = get_post_meta($post_id, '_mc_email', true);
        if (!$email) return;

        $token  = $this->create_secure_token();
        $expiry = time() + (48 * 60 * 60);

        update_post_meta($post_id, '_mc_claim_token', $token);
        update_post_meta($post_id, '_mc_claim_token_expiry', $expiry);

        // Setup email for CSV-imported pharmacy
        $this->send_claim_email($email, $token);
    }
    
    /* ----------------------------------------------------------
        WHEN PHARMACY IS CREATED VIA THE ADMIN PHARMACIES ADD NEW SCREEN
    -------------------------------------------------------------*/ 
    public function generate_claim_token_after_admin($post_id) {
        error_log( 'MC ADMIN CLAIM RECEIVED: ' . $post_id );
         $email = get_post_meta( $post_id, '_mc_email', true );
         error_log( 'MC ADMIN CLAIM EMAIL: ' . $email );
        if (!$email) {
             return; 
        } 
           
        if (email_exists($email)) {
             return; 
        } 
        
        $token = $this->create_secure_token();
        $expiry = time() + (48 * 60 * 60);

        update_post_meta( $post_id, '_mc_claim_token', $token );
        update_post_meta( $post_id, '_mc_claim_token_expiry', $expiry );
        
        $this->send_claim_email( $email, $token );
    }

    /* ---------------------------------------------------------
       SEND CLAIM EMAIL (SETUP EMAIL)
    --------------------------------------------------------- */
    private function send_claim_email($email, $token) {
          $link = site_url('/pharmacy/complete-registration/?token=' . urlencode($token));
          $logo_url = plugin_dir_url(dirname(__FILE__, 2)) . 'assets/img/logo.png';
          $subject = 'Complete Your Source Med Pharma Registration'; 
          $message = ' <!DOCTYPE html> 
            <html> 
            <body style="font-family:Arial,sans-serif;background:#f5f7f8;margin:0;padding:0;">
             <table width="100%" cellpadding="0" cellspacing="0" border="0"> 
             <tr>
              <td align="center" style="padding:40px 20px;">
               <table width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:700px;background:#ffffff;border:1px solid #dce8ea;">
                <tr>
                 <td align="center" style="padding:30px 30px 24px;border-bottom:1px solid #dce8ea;"> 
                    <img src="' . esc_url($logo_url) . '" alt="Source Med Pharma" width="360" style="display:block;width:100%;max-width:360px;height:auto;border:0;" >
                 </td>
                </tr>
                <tr>
                 <td style="padding:30px;">
                  <p>Hello,</p>
                  <p> Your pharmacy has been added to Source Med Pharma. </p>
                  <p> Please complete your registration using the secure link below: </p>
                  <p> <a href="' . esc_url($link) . '"> Complete Registration </a> </p>
                  <p> This link will expire in 48 hours. </p>
                  <p> Regards,<br> Source Med Pharma Team </p>
                 </td>
                </tr>
               </table>
              </td>
             </tr>
            </table>
            </body>
            </html> ';
            $headers = [ 'Content-Type: text/html; charset=UTF-8' ];
            wp_mail( $email, $subject, $message, $headers ); 
    }

    /* ---------------------------------------------------------
       ADMIN NOTIFICATION EMAIL (AFTER CLAIM COMPLETED)
    --------------------------------------------------------- */
    private function send_admin_notification_email($post_id) {
        // TODO: wire this to your real admin email
        $admin_email = get_option('admin_email');

        $pharmacy_name = get_the_title($post_id);
        $subject = "New Pharmacy Awaiting Verification";
        $message  = "Hello,\n\n";
        $message .= "A pharmacy has completed its registration and is awaiting verification.\n\n";
        $message .= "Pharmacy: " . $pharmacy_name . "\n";
        $message .= "View in admin: " . admin_url('post.php?post=' . $post_id . '&action=edit') . "\n\n";
        $message .= "Regards,\nSource Med Pharma System";

        wp_mail($admin_email, $subject, $message);
    }

   /* ---------------------------------------------------------
   RENDER CLAIM FORM
--------------------------------------------------------- */
public function render_claim_form() {

    if (is_admin()) {
        return '<div class="mc-admin-preview">Pharmacy Claim Preview</div>';
    }

    $token = isset($_GET['token']) ? sanitize_text_field($_GET['token']) : '';

    ob_start();

    ?>

    <script>
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({
        event: 'pharmacy_claim_view'
    });
    </script>

    <?php

    /* ⭐ ADD HEADER + ASSET PATH HERE */
    $mc_assets = plugin_dir_url(dirname(__FILE__, 2)) . 'assets/img/';
    include dirname(__FILE__, 3) . '/templates/header-pharmacy.php';
    /* ⭐ END HEADER */

    mc_render_hero([
        'kicker'      => 'ACCOUNT ACTIVATION',
        'title'       => 'Complete Pharmacy Registration',
        'description' => 'Review your pharmacy details, create your password and activate your pharmacy account.',
    ]);


    if (isset($_GET['claimed']) && $_GET['claimed'] == '1') {

        ?>
        <script>
        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push({
            event: 'pharmacy_claim_completed'
        });
        </script>
        <?php

        echo '<div class="mc-success">Your account has been created. You can now log in once verified.</div>';

        return ob_get_clean();
    }

    if (!$token) {
        echo '<div class="mc-error">Invalid or missing token.</div>';
        return ob_get_clean();
    }

    $pharmacy = $this->get_pharmacy_by_token($token);

    if (!$pharmacy) {
        echo '<div class="mc-error">This registration link is invalid or has expired.</div>';
        return ob_get_clean();
    }

    $post_id = $pharmacy->ID;

    $pharmacy_name  = get_the_title($post_id);
    $email          = get_post_meta($post_id, '_mc_email', true);
    $phone          = get_post_meta($post_id, '_mc_phone', true);
    $address1       = get_post_meta($post_id, '_mc_address_line_1', true);
    $address2       = get_post_meta($post_id, '_mc_address_line_2', true);
    $city           = get_post_meta($post_id, '_mc_city', true);
    $postcode       = get_post_meta($post_id, '_mc_postcode', true);
    $gphc           = get_post_meta($post_id, '_mc_gphc_number', true);
    $contact_name   = get_post_meta($post_id, '_mc_contact_name', true);
    ?>

    <div class="mc-registration-wrapper">

    <div class="mc-registration-card">

        <div class="mc-registration-introduction">

            <p class="mc-registration-eyebrow">
                ACCOUNT ACTIVATION
            </p>

            <h2 class="mc-registration-title">
                Complete Your Registration
            </h2>

            <p>
                Review the information below and create your password to activate your pharmacy account.
            </p>

        </div>

        <form method="post" class="mc-register-form">
        <?php wp_nonce_field('mc_pharmacy_claim', 'mc_pharmacy_claim_nonce'); ?>

    <div class="mc-registration-grid">
        <input type="hidden" name="mc_claim_token" value="<?php echo esc_attr($token); ?>">
        <input type="hidden" name="mc_pharmacy_id" value="<?php echo esc_attr($post_id); ?>">

        <div class="mc-register-form-row">
            <label>Pharmacy Name</label>
            <input type="text" name="mc_pharmacy_name" value="<?php echo esc_attr($pharmacy_name); ?>" required>
        </div>

        <div class="mc-register-form-row">
            <label>Email</label>
            <input type="email" name="mc_email" value="<?php echo esc_attr($email); ?>" readonly>
        </div>

        <div class="mc-register-form-row">
            <label>Phone</label>
            <input type="text" name="mc_phone" value="<?php echo esc_attr($phone); ?>">
        </div>

        <div class="mc-register-form-row">
            <label>Address Line 1</label>
            <input type="text" name="mc_address_line_1" value="<?php echo esc_attr($address1); ?>" required>
        </div>

        <div class="mc-register-form-row">
            <label>Address Line 2</label>
            <input type="text" name="mc_address_line_2" value="<?php echo esc_attr($address2); ?>">
        </div>

        <div class="mc-register-form-row">
            <label>City</label>
            <input type="text" name="mc_city" value="<?php echo esc_attr($city); ?>" required>
        </div>

        <div class="mc-register-form-row">
            <label>Postcode</label>
            <input type="text" name="mc_postcode" value="<?php echo esc_attr($postcode); ?>" required>
        </div>

        <div class="mc-register-form-row">
            <label>GPhC Number</label>
            <input type="text" name="mc_gphc_number" value="<?php echo esc_attr($gphc); ?>">
        </div>

        <div class="mc-register-form-row">
            <label>Contact Name</label>
            <input type="text" name="mc_contact_name" value="<?php echo esc_attr($contact_name); ?>" required>
        </div>

        <div class="mc-register-form-row">
            <label>Password</label>
            <input type="password" name="mc_password" required>
        </div>

        <div class="mc-register-form-row">
            <label>Confirm Password</label>
            <input type="password" name="mc_password_confirm" required>
        </div>
    </div>
        <div class="mc-register-captcha">
            <div class="g-recaptcha" data-sitekey="6LeaBgstAAAAAKApstMhgvBj8zMYO9gxOv0cs7Yc"></div>
        </div>

        <div class="mc-register-submit-row">

        <button type="submit" name="mc_claim_submit">Activate Account</button>
 </div>
</form>

    </div>

</div>

    <?php

    return ob_get_clean();
  }

    /* ---------------------------------------------------------
       HANDLE CLAIM SUBMISSION
    --------------------------------------------------------- */
    public function handle_claim_submission() {
        if (!isset($_POST['mc_claim_submit'])) return;

        if (!isset($_POST['mc_pharmacy_claim_nonce']) ||
            !wp_verify_nonce($_POST['mc_pharmacy_claim_nonce'], 'mc_pharmacy_claim')) {
            return;
        }

        $token   = isset($_POST['mc_claim_token']) ? sanitize_text_field($_POST['mc_claim_token']) : '';
        $post_id = isset($_POST['mc_pharmacy_id']) ? (int) $_POST['mc_pharmacy_id'] : 0;

        if (!$token || !$post_id) {
            wp_die('Invalid request.');
        }

        $pharmacy = $this->get_pharmacy_by_token($token);
        if (!$pharmacy || $pharmacy->ID != $post_id) {
            wp_die('This registration link is invalid or has expired.');
        }

        // Validate passwords
        if ($_POST['mc_password'] !== $_POST['mc_password_confirm']) {
            wp_die('Passwords do not match.');
        }

        $email = sanitize_email($_POST['mc_email']);

        // Ensure no existing WP user with this email
        if (email_exists($email)) {
            wp_die('An account with this email already exists.');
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

        // CREATE USER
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

        // UPDATE PHARMACY META FROM FORM
        update_post_meta($post_id, '_mc_email', $email);
        update_post_meta($post_id, '_mc_phone', sanitize_text_field($_POST['mc_phone']));
        update_post_meta($post_id, '_mc_address_line_1', sanitize_text_field($_POST['mc_address_line_1']));
        update_post_meta($post_id, '_mc_address_line_2', sanitize_text_field($_POST['mc_address_line_2']));
        update_post_meta($post_id, '_mc_city', sanitize_text_field($_POST['mc_city']));
        update_post_meta($post_id, '_mc_postcode', sanitize_text_field($_POST['mc_postcode']));
        update_post_meta($post_id, '_mc_gphc_number', sanitize_text_field($_POST['mc_gphc_number']));
        update_post_meta($post_id, '_mc_contact_name', sanitize_text_field($_POST['mc_contact_name']));

        // Status: move to pending_verification (trial will start on admin verification)
        update_post_meta($post_id, '_mc_status', 'pending_verification');

        // Link user → pharmacy
        update_user_meta($user_id, '_mc_pharmacy_id', $post_id);

        // Invalidate token
        delete_post_meta($post_id, '_mc_claim_token');
        delete_post_meta($post_id, '_mc_claim_token_expiry');

        // Notify admin that a pharmacy is awaiting verification
        $this->send_admin_notification_email($post_id);

        // Redirect
        wp_redirect(add_query_arg('claimed', '1', remove_query_arg(['token'])));
        exit;
    }
}

new MediCompare_Pharmacy_Claim();
