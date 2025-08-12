<?php
/*
Plugin Name: Bar Oussou Contracts Automation
Description: Handles contract field registration, admin workflow, and front-end forms for Bar Oussou contracts.
Version: 3.2
Author: Spencer Hughes
*/

// Check if we're running directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin path constants if not already defined
if (!defined('ACF_CONTRACTS_PATH')) {
    define('ACF_CONTRACTS_PATH', plugin_dir_path(__FILE__));
}

// IMPORTANT: Use this to check if ACF is active
function acf_contracts_has_acf() {
    return class_exists('ACF');
}

// Add missing ACF notice
function acf_contracts_missing_notice() {
    ?>
    <div class="error">
        <p>Bar Oussou Contracts requires Advanced Custom Fields PRO to be installed and activated.</p>
    </div>
    <?php
}

// Load non-ACF dependent files first
require_once ACF_CONTRACTS_PATH . 'inc/shortcodes.php';
require_once ACF_CONTRACTS_PATH . 'inc/webhook.php';
require_once ACF_CONTRACTS_PATH . 'inc/helpers.php';

// Load budget tracker functionality
require_once ACF_CONTRACTS_PATH . 'inc/budget-tracker.php';

// Load event creation functionality
require_once ACF_CONTRACTS_PATH . 'inc/event-creation.php';

// Register any custom post types
function acf_contracts_register_post_types() {
    // Register contract post type
    register_post_type('contract', array(
        'labels' => array(
            'name' => 'Contracts',
            'singular_name' => 'Contract'
        ),
        'public' => true,
        'has_archive' => false,
        'menu_icon' => 'dashicons-media-text',
        'supports' => array('title', 'editor', 'author')
    ));
}
add_action('init', 'acf_contracts_register_post_types');

// Only run ACF-specific code when ACF is loaded
function acf_contracts_init() {
    // Check if ACF exists, and if not, show admin notice
    if (!acf_contracts_has_acf()) {
        add_action('admin_notices', 'acf_contracts_missing_notice');
        return;
    }
    
    // Now we know ACF is available, so we can use ACF functions
    
    // Add ACF fields here
    if (function_exists('acf_add_local_field_group')) {
        // Your field group registrations go here
    }
}

// Hook into ACF initialization
add_action('acf/init', 'acf_contracts_init');

// ACF Form Head for frontend forms - make sure this runs early
function acf_contracts_form_head() {
    if (function_exists('acf_form_head')) {
        error_log('ACF form head loaded');
        acf_form_head();
    } else {
        error_log('ACF form_head function not available');
    }
}
// Use a higher priority (lower number) to ensure this runs early
add_action('wp_head', 'acf_contracts_form_head', 5);

// Check ACF availability on init
function acf_contracts_check_acf() {
    if (acf_contracts_has_acf()) {
        error_log('ACF is available');
    } else {
        error_log('ACF is NOT available');
    }
}
add_action('init', 'acf_contracts_check_acf', 5);

// Add debugging for form submissions - both ACF and regular forms
function acf_contracts_track_form_submissions() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        error_log('POST request detected on: ' . $_SERVER['REQUEST_URI']);
        
        // Check if this looks like an ACF form submission
        if (isset($_POST['acf']) && is_array($_POST['acf'])) {
            error_log('ACF form data detected in POST');
        }
    }
}
add_action('init', 'acf_contracts_track_form_submissions', 1);

// Prevent redirect loops by tracking redirects
function acf_contracts_track_redirects() {
    // Only run this once per page load
    static $already_run = false;
    if ($already_run) return;
    $already_run = true;
    
    // If this is a POST request that looks like an ACF form submission
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acf'])) {
        // Set a cookie to track redirect count
        $redirect_count = isset($_COOKIE['acf_redirect_count']) ? intval($_COOKIE['acf_redirect_count']) : 0;
        setcookie('acf_redirect_count', strval($redirect_count + 1), time() + 300, '/');
        error_log('Setting redirect cookie: ' . ($redirect_count + 1));
    }
    
    // If we're viewing a page and not submitting
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Reset the redirect counter cookie
        if (isset($_COOKIE['acf_redirect_count']) && $_COOKIE['acf_redirect_count'] > 0) {
            setcookie('acf_redirect_count', '0', time() + 300, '/');
            error_log('Resetting redirect cookie');
        }
    }
}
add_action('init', 'acf_contracts_track_redirects', 1); // Run very early

// Debug every redirect
function acf_contracts_debug_all_redirects($location, $status) {
    error_log('WordPress redirect: Status: ' . $status . ', Location: ' . $location);
    
    // Check if this is a potential ACF form redirect loop
    if (strpos($location, 'contract-email-preview') !== false) {
        $redirect_count = isset($_COOKIE['acf_redirect_count']) ? intval($_COOKIE['acf_redirect_count']) : 0;
        error_log('Contract email preview redirect, count: ' . $redirect_count);
        
        // If we've redirected too many times, break the loop
        if ($redirect_count > 3) {
            error_log('Breaking redirect loop by sending to dashboard');
            // Send to dashboard instead
            return home_url('/contract-dashboard/?error=too_many_redirects');
        }
    }
    
    // Make sure we're not preventing the redirect
    return $location;
}
add_filter('wp_redirect', 'acf_contracts_debug_all_redirects', 10, 2);

// Remove the old redirect filter if it exists elsewhere in your code
remove_filter('wp_redirect', 'acf_contracts_debug_all_redirects', 10);

// Add this function to your plugin file
function acf_contracts_debug_save_post($post_id) {
    // Only run for contract post type
    if (get_post_type($post_id) !== 'contract') {
        return;
    }
    
    error_log('--- CONTRACT SAVE DEBUG ---');
    error_log('Post ID: ' . $post_id);
    
    // Debug ACF field data
    if (function_exists('get_field')) {
        $event_date = get_field('event_date', $post_id);
        error_log('Event Date saved as: ' . $event_date);
        
        // Check raw meta value
        $raw_date = get_post_meta($post_id, 'event_date', true);
        error_log('Raw meta value: ' . $raw_date);
    }
    
    // Debug POST data
    if (isset($_POST['acf'])) {
        error_log('ACF POST data exists');
    }
}
add_action('acf/save_post', 'acf_contracts_debug_save_post', 20);

// Add this function to ensure correct date format for your event_date field
function acf_contracts_fix_date_format($field) {
    // Only modify the event_date field
    if ($field['name'] === 'event_date') {
        // Ensure correct date formats
        $field['display_format'] = 'Y-m-d'; // Format shown to users
        $field['return_format'] = 'Y-m-d';  // Format saved to database
        $field['required'] = true;          // Make date field required
        
        error_log('Modified date field settings to enforce Y-m-d format');
    }
    
    return $field;
}
add_filter('acf/load_field', 'acf_contracts_fix_date_format');