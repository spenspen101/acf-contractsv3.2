<?php

// --- Get the webhook URL from options, or use localhost URL as default ---
function oussou_get_webhook_url() {
    // Always use localhost URL for now until moving to production
    $localhost_url = 'http://localhost:5678/webhook/contracts/status-update';
    
    // For development, use the localhost URL
    return $localhost_url;
    
    /* 
    // The following code is preserved but commented out until ready for production
    // Production webhook URL
    $production_url = 'https://n8n.bar-oussou.com/webhook/contracts';
    
    // Get the webhook URL from options
    $webhook_url = get_option('oussou_webhook_url', $production_url);
    
    // If somehow the option is empty, use production URL
    if (empty($webhook_url)) {
        $webhook_url = $production_url;
    }
    
    return $webhook_url;
    */
}

// --- Send contract data to budget sheet via webhook on ACF save ---
add_action('acf/save_post', 'oussou_send_to_budget_sheet', 20);
function oussou_send_to_budget_sheet($post_id) {
    // Avoid processing on autosave, revisions, or non-contract posts
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        error_log('Skipping webhook: DOING_AUTOSAVE');
        return;
    }
    if (wp_is_post_revision($post_id)) {
        error_log('Skipping webhook: is revision');
        return;
    }
    if (get_post_type($post_id) !== 'contract') {
        error_log('Skipping webhook: not a contract post type');
        return;
    }

    // Get contract status (with fallback to 'Draft')
    $status = get_field('contract_status', $post_id) ?: 'Draft';
    error_log('Webhook - Contract status: ' . $status);
    
    // Only process specific statuses
    if (!in_array($status, ['Proposed', 'Confirmed', 'Draft'])) {
        error_log('Skipping webhook: status not in allowed list');
        return;
    }

    // Set spreadsheet page/sheet name based on status
    switch ($status) {
        case 'Proposed':
            $sheet_name = 'Proposed Contracts';
            break;
        case 'Confirmed':
            $sheet_name = 'Confirmed Contracts';
            break;
        case 'Draft':
            $sheet_name = 'Draft Contracts';
            break;
        default:
            $sheet_name = 'Other Contracts';
    }

    // Get payment amount (check both field names to be safe)
    $payment = get_field('payment_amount', $post_id);
    if (empty($payment)) {
        $payment = get_field('amount_proposed', $post_id);
    }
    
    // Format event date if it exists
    $event_date = get_field('event_date', $post_id);
    $formatted_date = !empty($event_date) ? date('Y-m-d', strtotime($event_date)) : '';
    
    // Get day of week from date if not already set
    $day_of_week = get_field('day_of_week', $post_id);
    if (empty($day_of_week) && !empty($event_date)) {
        $day_of_week = date('l', strtotime($event_date));
        // Optionally update the field if it's empty
        update_field('day_of_week', $day_of_week, $post_id);
    }

    // Gather contract fields
    $payload = [
        'contract_id'   => $post_id,
        'artist_name'   => get_field('artist_name', $post_id) ?: 'Unknown Artist',
        'event_date'    => $formatted_date,
        'amount'        => $payment ?: 0,
        'status'        => $status,
        'sheet_name'    => $sheet_name,
        'event_name'    => get_the_title($post_id),
        'day'           => $day_of_week ?: '',
        'notes'         => get_field('notes', $post_id) ?: '',
        'last_updated'  => current_time('mysql'),
        'budgeted_amount' => get_field('budgeted_amount', $post_id) ?: $payment ?: 0,
    ];

    error_log('Sending contract webhook data: ' . json_encode($payload));

    // Get the webhook URL - always prefer production
    $webhook_url = oussou_get_webhook_url();
    error_log('Using webhook URL: ' . $webhook_url);

    // Send the data to the webhook
    $response = wp_remote_post($webhook_url, [
        'method' => 'POST',
        'timeout' => 15,
        'redirection' => 5,
        'httpversion' => '1.1',
        'blocking' => true,
        'headers' => [
            'Content-Type' => 'application/json',
        ],
        'body' => json_encode($payload),
        'cookies' => []
    ]);

    // Handle the response
    if (is_wp_error($response)) {
        $error_message = $response->get_error_message();
        error_log('Webhook error: ' . $error_message);
        update_post_meta($post_id, '_webhook_error', $error_message);
        update_post_meta($post_id, '_webhook_status', 'failed');
    } else {
        $status_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        
        error_log('Webhook response code: ' . $status_code);
        error_log('Webhook response body: ' . $response_body);
        
        if ($status_code >= 200 && $status_code < 300) {
            update_post_meta($post_id, '_webhook_status', 'success');
            update_post_meta($post_id, '_webhook_response', $response_body);
            update_post_meta($post_id, '_webhook_sent_date', current_time('mysql'));
        } else {
            update_post_meta($post_id, '_webhook_status', 'failed');
            update_post_meta($post_id, '_webhook_error', 'HTTP Error: ' . $status_code);
            update_post_meta($post_id, '_webhook_response', $response_body);
        }
    }
}

// Add settings page for webhook configuration
add_action('admin_menu', 'oussou_add_webhook_settings_page');
function oussou_add_webhook_settings_page() {
    add_submenu_page(
        'edit.php?post_type=contract',
        'Webhook Settings',
        'Webhook Settings',
        'manage_options',
        'oussou-webhook-settings',
        'oussou_webhook_settings_page'
    );
}

// Register settings
add_action('admin_init', 'oussou_register_webhook_settings');
function oussou_register_webhook_settings() {
    register_setting('oussou_webhook_settings', 'oussou_webhook_url');
}

// Settings page content
function oussou_webhook_settings_page() {
    // Production webhook URL
    $production_url = 'https://n8n.bar-oussou.com/webhook/contracts';
    ?>
    <div class="wrap">
        <h1>Contract Webhook Settings</h1>
        <form method="post" action="options.php">
            <?php settings_fields('oussou_webhook_settings'); ?>
            <?php do_settings_sections('oussou_webhook_settings'); ?>
            
            <table class="form-table">
                <tr valign="top">
                <th scope="row">n8n Webhook URL</th>
                <td>
                    <input type="text" name="oussou_webhook_url" class="regular-text"
                           value="<?php echo esc_attr(get_option('oussou_webhook_url', $production_url)); ?>" />
                    <p class="description">Enter the URL where contract data should be sent (n8n webhook endpoint)</p>
                    <p><strong>Production URL:</strong> <?php echo esc_html($production_url); ?></p>
                </td>
                </tr>
            </table>
            
            <?php submit_button(); ?>
        </form>
        
        <hr>
        
        <h2>Test Webhook</h2>
        <form method="post" action="">
            <?php wp_nonce_field('oussou_test_webhook', 'oussou_test_webhook_nonce'); ?>
            <input type="hidden" name="action" value="test_webhook">
            <p>Send a test payload to verify your webhook configuration is working correctly.</p>
            <?php submit_button('Send Test Data', 'secondary', 'test_webhook'); ?>
        </form>
        
        <?php
        // Handle test webhook submission
        if (isset($_POST['test_webhook']) && isset($_POST['oussou_test_webhook_nonce']) && 
            wp_verify_nonce($_POST['oussou_test_webhook_nonce'], 'oussou_test_webhook')) {
            
            $test_payload = [
                'contract_id' => 999999,
                'artist_name' => 'Test Artist',
                'event_date' => date('Y-m-d', strtotime('+1 week')),
                'amount' => 500,
                'status' => 'Proposed',
                'sheet_name' => 'Test Sheet',
                'event_name' => 'Test Contract',
                'day' => date('l', strtotime('+1 week')),
                'notes' => 'This is a test contract from the webhook settings page',
                'last_updated' => current_time('mysql'),
                'test' => true,
            ];
            
            // Always use production URL for tests too
            $webhook_url = oussou_get_webhook_url();
            
            $response = wp_remote_post($webhook_url, [
                'method' => 'POST',
                'timeout' => 15,
                'redirection' => 5,
                'httpversion' => '1.1',
                'blocking' => true,
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
                'body' => json_encode($test_payload),
                'cookies' => []
            ]);
            
            echo '<div class="notice notice-info"><p>Test webhook sent to: ' . esc_html($webhook_url) . '</p>';
            
            if (is_wp_error($response)) {
                echo '<p>Error: ' . esc_html($response->get_error_message()) . '</p>';
            } else {
                $status_code = wp_remote_retrieve_response_code($response);
                $response_body = wp_remote_retrieve_body($response);
                
                echo '<p>Response code: ' . esc_html($status_code) . '</p>';
                echo '<p>Response: ' . esc_html($response_body) . '</p>';
            }
            
            echo '</div>';
        }
        ?>
    </div>
    <?php
}

// Add webhook status meta box to contract post type
add_action('add_meta_boxes', 'oussou_add_webhook_status_meta_box');
function oussou_add_webhook_status_meta_box() {
    add_meta_box(
        'oussou_webhook_status',
        'Webhook Status',
        'oussou_webhook_status_meta_box_callback',
        'contract',
        'side',
        'default'
    );
}

// Webhook status meta box callback
function oussou_webhook_status_meta_box_callback($post) {
    $webhook_status = get_post_meta($post->ID, '_webhook_status', true);
    $webhook_sent_date = get_post_meta($post->ID, '_webhook_sent_date', true);
    $webhook_error = get_post_meta($post->ID, '_webhook_error', true);
    
    if (empty($webhook_status)) {
        echo '<p>This contract has not been sent to the budget sheet yet.</p>';
    } else {
        if ($webhook_status === 'success') {
            echo '<p style="color: green;">✓ Successfully sent to budget sheet</p>';
            if (!empty($webhook_sent_date)) {
                echo '<p>Sent on: ' . date('F j, Y, g:i a', strtotime($webhook_sent_date)) . '</p>';
            }
        } else {
            echo '<p style="color: red;">✗ Failed to send to budget sheet</p>';
            if (!empty($webhook_error)) {
                echo '<p>Error: ' . esc_html($webhook_error) . '</p>';
            }
        }
    }
    
    // Add manual resend button
    wp_nonce_field('oussou_resend_webhook', 'oussou_resend_webhook_nonce');
    echo '<button type="button" class="button" id="resend-webhook" data-post-id="' . $post->ID . '">Resend to Budget Sheet</button>';
    echo '<span id="resend-webhook-response" style="display:block; margin-top: 5px;"></span>';
    
    // Add JavaScript to handle AJAX resend
    ?>
    <script>
    jQuery(document).ready(function($) {
        $('#resend-webhook').on('click', function() {
            var postId = $(this).data('post-id');
            var nonce = $('#oussou_resend_webhook_nonce').val();
            
            $('#resend-webhook-response').html('Sending...');
            
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'oussou_resend_webhook',
                    post_id: postId,
                    nonce: nonce
                },
                success: function(response) {
                    if (response.success) {
                        $('#resend-webhook-response').html('<span style="color:green;">Successfully sent!</span>');
                        setTimeout(function() {
                            location.reload();
                        }, 1500);
                    } else {
                        $('#resend-webhook-response').html('<span style="color:red;">Error: ' + response.data + '</span>');
                    }
                },
                error: function() {
                    $('#resend-webhook-response').html('<span style="color:red;">AJAX error occurred</span>');
                }
            });
        });
    });
    </script>
    <?php
}

// AJAX handler for resending webhook
add_action('wp_ajax_oussou_resend_webhook', 'oussou_ajax_resend_webhook');
function oussou_ajax_resend_webhook() {
    // Verify nonce
    if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'oussou_resend_webhook')) {
        wp_send_json_error('Security check failed');
    }
    
    // Get post ID
    $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    
    if (!$post_id || get_post_type($post_id) !== 'contract') {
        wp_send_json_error('Invalid contract ID');
    }
    
    // Manually trigger the webhook function
    oussou_send_to_budget_sheet($post_id);
    
    // Check if it was successful
    $webhook_status = get_post_meta($post_id, '_webhook_status', true);
    
    if ($webhook_status === 'success') {
        wp_send_json_success('Contract data sent to budget sheet');
    } else {
        $error = get_post_meta($post_id, '_webhook_error', true) ?: 'Unknown error';
        wp_send_json_error($error);
    }
}