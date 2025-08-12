<?php

/**
 * Helper: Safely get a field value with optional default.
 */
function acf_contracts_get_field($field_name, $post_id = false, $default = '') {
    $value = function_exists('get_field') ? get_field($field_name, $post_id) : null;
    return ($value !== null && $value !== false && $value !== '') ? $value : $default;
}

/**
 * Helper: Format a date for display.
 */
function acf_contracts_format_date($date_string, $format = 'j M Y') {
    if (!$date_string) return '';
    $timestamp = strtotime($date_string);
    return $timestamp ? date($format, $timestamp) : $date_string;
}

/**
 * Helper: Escape output for HTML attributes.
 */
function acf_contracts_esc_attr($value) {
    return esc_attr($value);
}

/**
 * Helper: Escape output for HTML.
 */
function acf_contracts_esc_html($value) {
    return esc_html($value);
}

// Add this to inc/helpers.php
function bo_delete_contract() {
    // Verify nonce for security
    if (!isset($_GET['nonce']) || !wp_verify_nonce($_GET['nonce'], 'delete_contract_' . $_GET['contract_id'])) {
        wp_die('Security check failed');
    }
    
    // Check user permissions
    if (!current_user_can('edit_posts')) {
        wp_die('You do not have permission to delete contracts');
    }
    
    // Get contract ID
    $contract_id = isset($_GET['contract_id']) ? intval($_GET['contract_id']) : 0;
    
    // Verify it's a contract
    if (!$contract_id || get_post_type($contract_id) !== 'contract') {
        wp_die('Invalid contract ID');
    }
    
    // Trash the contract
    $result = wp_trash_post($contract_id);
    
    // Redirect back to dashboard with message
    $redirect = add_query_arg('deleted', $result ? '1' : '0', home_url('/contract-dashboard/'));
    wp_redirect($redirect);
    exit;
}

// Register the function to an admin action
add_action('admin_post_delete_contract', 'bo_delete_contract');

// Add this to inc/helpers.php
function bo_archive_contract() {
    // Verify nonce for security
    if (!isset($_GET['nonce']) || !wp_verify_nonce($_GET['nonce'], 'archive_contract_' . $_GET['contract_id'])) {
        wp_die('Security check failed');
    }
    
    // Check user permissions
    if (!current_user_can('edit_posts')) {
        wp_die('You do not have permission to archive contracts');
    }
    
    // Get contract ID
    $contract_id = isset($_GET['contract_id']) ? intval($_GET['contract_id']) : 0;
    
    // Verify it's a contract
    if (!$contract_id || get_post_type($contract_id) !== 'contract') {
        wp_die('Invalid contract ID');
    }
    
    // Archive the contract by setting status to private
    $result = wp_update_post([
        'ID' => $contract_id,
        'post_status' => 'private'
    ]);
    
    // Redirect back to dashboard with message
    $redirect = add_query_arg('archived', $result ? '1' : '0', home_url('/contract-dashboard/'));
    wp_redirect($redirect);
    exit;
}

// Register the function to an admin action
add_action('admin_post_archive_contract', 'bo_archive_contract');

// Add to helpers.php
function bo_send_contract_to_budget_tracker($contract_id) {
    // Get contract data
    $contract = get_post($contract_id);
    if (!$contract || $contract->post_type !== 'contract') {
        error_log("Invalid contract ID: $contract_id");
        return false;
    }
    
    // Get all needed data
    $data = array(
        'contract_id' => $contract_id,
        'artist_name' => get_field('artist_name', $contract_id),
        'event_name' => $contract->post_title,
        'event_date' => get_field('event_date', $contract_id),
        'day' => get_field('day_of_week', $contract_id),
        'amount' => get_field('payment_amount', $contract_id),
        'status' => get_field('contract_status', $contract_id) ?: 'Draft'
    );
    
    // Send to n8n webhook
    $response = wp_remote_post('http://localhost:5678/webhook/contracts/status-update', array(
        'headers' => array('Content-Type' => 'application/json'),
        'body' => json_encode($data),
        'timeout' => 15,
        'sslverify' => false // For localhost testing only
    ));
    
    // Log result
    if (is_wp_error($response)) {
        error_log("Error sending contract to budget tracker: " . $response->get_error_message());
        return false;
    } else {
        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        error_log("Contract sent to budget tracker. Response: $code, Body: $body");
        return true;
    }
}