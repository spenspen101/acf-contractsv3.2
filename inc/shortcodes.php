<?php
error_log('edit_contract_form shortcode loaded');

// --- [contract_proposal_form] Shortcode ---
function bo_contract_proposal_form_shortcode() {
    if (!function_exists('acf_form')) {
        error_log('ACF form function not available');
        return '<p>Error: Advanced Custom Fields not available.</p>';
    }

    // IMPORTANT: Check if we're already in a redirect loop
    $redirect_count = isset($_COOKIE['acf_redirect_count']) ? intval($_COOKIE['acf_redirect_count']) : 0;
    if ($redirect_count > 3) {
        error_log('Detected potential redirect loop, resetting cookie');
        setcookie('acf_redirect_count', '0', time() - 3600, '/'); // Expire the cookie
        return '<div class="error"><p>Error: Too many redirects detected. Please try clearing your cookies and reloading the page.</p></div>';
    }

    // Debug current page URL
    error_log('Contract form page URL: ' . $_SERVER['REQUEST_URI']);
    
    ob_start();
    
    // Add back to dashboard link
    echo '<div style="margin-bottom: 20px;">';
    echo '<a href="' . esc_url(home_url('/contract-dashboard/')) . '" class="button" style="text-decoration: none;">← Back to Contracts Dashboard</a>';
    echo '</div>';
    
    echo '<h2>Create New Contract</h2>';
    
    ?>
    <div class="acf-contract-form">
        <?php
        // Log the form initialization for debugging
        error_log('Initializing contract proposal form with ACF');
        
        // Make sure this matches your actual field group ID
        $field_group_id = 'group_688c091c470e7';
        
        // Check if field group exists
        if (function_exists('acf_get_field_group') && !acf_get_field_group($field_group_id)) {
            error_log('Field group not found: ' . $field_group_id);
            // Try to find the correct field group ID
            $groups = acf_get_field_groups();
            $group_ids = array();
            foreach ($groups as $group) {
                $group_ids[] = $group['key'];
            }
            error_log('Available field groups: ' . implode(', ', $group_ids));
            
            // Use the first available group if we can't find the specified one
            if (!empty($group_ids)) {
                $field_group_id = $group_ids[0];
                error_log('Using alternate field group: ' . $field_group_id);
            }
        }
        
        // IMPORTANT: Change the return URL to use absolute path and ensure it's encoded properly
        $return_url = home_url('/contract-email-preview/');
        
        acf_form(array(
            'post_id' => 'new_post',
            'post_title' => true,
            'post_content' => false,
            'new_post' => array(
                'post_type' => 'contract',
                'post_status' => 'publish', // Change to publish to avoid draft-related redirects
            ),
            'field_groups' => array($field_group_id),
            'submit_value' => 'Submit Contract Proposal',
            // IMPORTANT: Use add_query_arg to properly build the URL
            'return' => add_query_arg('contract_id', '%post_id%', $return_url),
            'html_submit_button' => '<input type="submit" class="acf-button button button-primary button-large" value="%s" />',
            'html_submit_spinner' => '<span class="acf-spinner"></span>',
            'updated_message' => 'Contract submitted successfully. Redirecting...',
            'uploader' => 'wp',
            'form_attributes' => array(
                'id' => 'contract-proposal-form',
                'class' => 'acf-form'
            ),
        ));
        ?>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('contract_proposal_form', 'bo_contract_proposal_form_shortcode');

// --- [contract_dashboard] Shortcode ---
function bo_contract_dashboard_shortcode() {
    try {
        if (!is_user_logged_in()) {
            return '<p>You must be logged in to view contracts.</p>';
        }

        // Process bulk archive if submitted
        $message = '';
        if (isset($_POST['bulk_archive_contracts']) && isset($_POST['contract_ids']) && is_array($_POST['contract_ids'])) {
            // Verify nonce
            if (isset($_POST['bulk_action_nonce']) && wp_verify_nonce($_POST['bulk_action_nonce'], 'bulk_action_contracts')) {
                $archived_count = 0;
                foreach ($_POST['contract_ids'] as $contract_id) {
                    $contract_id = intval($contract_id);
                    if ($contract_id && get_post_type($contract_id) === 'contract') {
                        // Update to private status instead of trashing
                        $result = wp_update_post([
                            'ID' => $contract_id,
                            'post_status' => 'private'
                        ]);
                        
                        if ($result) {
                            $archived_count++;
                        }
                    }
                }
                
                if ($archived_count > 0) {
                    $message = '<div class="success-message" style="background: #dff0d8; color: #3c763d; padding: 10px; margin-bottom: 20px; border-radius: 4px;">Successfully archived ' . $archived_count . ' contract(s).</div>';
                }
            } else {
                $message = '<div class="error-message" style="background: #f2dede; color: #a94442; padding: 10px; margin-bottom: 20px; border-radius: 4px;">Security verification failed.</div>';
            }
        }

        // Show archived status message if present in URL
        if (isset($_GET['archived']) && $_GET['archived'] === '1') {
            $message = '<div class="success-message" style="background: #dff0d8; color: #3c763d; padding: 10px; margin-bottom: 20px; border-radius: 4px;">Contract successfully archived.</div>';
        }

        $args = array(
            'post_type' => 'contract',
            'post_status' => array('publish', 'draft', 'pending'), // Exclude private (archived) contracts
            'posts_per_page' => -1,
            'orderby' => 'date',
            'order' => 'DESC', // Show newest first
        );

        $query = new WP_Query($args);

        ob_start();
        
        // Add navigation links at the top
        echo '<nav style="margin-bottom: 20px; padding-bottom: 15px; border-bottom: 1px solid #eee; display: flex; gap: 10px;">';
        echo '<a href="' . esc_url(home_url('/staff-dashboard/')) . '" class="button">';
        echo '<span class="dashicons dashicons-dashboard" style="margin-top: 3px;"></span> Staff Dashboard';
        echo '</a>';
        echo '<a href="' . esc_url(home_url('/budget-tracker/')) . '" class="button">';
        echo '<span class="dashicons dashicons-chart-line" style="margin-top: 3px;"></span> Budget Tracker';
        echo '</a>';
        echo '</nav>';
        
        // Add "New Contract" button at the top
        echo '<div style="margin-bottom: 20px;">';
        echo '<a href="' . esc_url(home_url('/contract-form/')) . '" class="button" style="background-color: #5cb85c; color: white; padding: 8px 16px; text-decoration: none; border-radius: 4px; font-weight: bold;">+ Create New Contract</a>';
        echo '</div>';

        // Show message if we have one
        if ($message) {
            echo $message;
        }
        
        // Add JavaScript for "Select All" functionality
        ?>
        <script>
        function toggleAllContracts() {
            const checkAll = document.getElementById('select-all-contracts');
            const checkboxes = document.querySelectorAll('input[name="contract_ids[]"]');
            
            checkboxes.forEach(checkbox => {
                checkbox.checked = checkAll.checked;
            });
            
            updateBulkArchiveButton();
        }
        
        function updateBulkArchiveButton() {
            const archiveButton = document.getElementById('bulk-archive-button');
            const checkboxes = document.querySelectorAll('input[name="contract_ids[]"]:checked');
            
            if (checkboxes.length > 0) {
                archiveButton.disabled = false;
                archiveButton.innerText = 'Archive Selected (' + checkboxes.length + ')';
            } else {
                archiveButton.disabled = true;
                archiveButton.innerText = 'Archive Selected';
            }
        }
        </script>
        <?php
        
        if ($query->have_posts()) {
            // Begin form for bulk actions
            echo '<form method="post" id="contracts-form">';
            echo '<input type="hidden" name="bulk_action_nonce" value="' . wp_create_nonce('bulk_action_contracts') . '">';
            
            echo '<div class="bulk-actions" style="margin-bottom: 15px;">';
            echo '<label><input type="checkbox" id="select-all-contracts" onclick="toggleAllContracts()"> Select All</label>';
            echo '<button type="submit" name="bulk_archive_contracts" id="bulk-archive-button" class="button" style="margin-left: 10px; background-color: #5bc0de; color: white; border-color: #46b8da;" disabled onclick="return confirm(\'Are you sure you want to archive the selected contracts? They will no longer appear in the dashboard.\')">Archive Selected</button>';
            echo '</div>';
            
            echo '<ul class="contract-dashboard" style="list-style: none; padding: 0;">';
            while ($query->have_posts()) {
                $query->the_post();
                $contract_id = get_the_ID();

                $event_date_raw = get_field('event_date');
                $event_date = $event_date_raw ? date('j M Y', strtotime($event_date_raw)) : 'No date set';

                $set_number = get_field('set_number');
                if (empty($set_number)) {
                    $set_text = 'No set';
                } else if (is_array($set_number)) {
                    $set_text = 'Set ' . implode(', ', $set_number);
                } else {
                    $set_text = 'Set ' . $set_number;
                }
                $set_text = $set_number_display ? 'Set ' . $set_number_display : 'No set';

                $edit_url = add_query_arg('contract_id', $contract_id, home_url('/edit-contract/'));

                echo '<li style="padding: 8px 0; border-bottom: 1px solid #eee;">';
                echo '<label style="display: flex; align-items: center;">';
                echo '<input type="checkbox" name="contract_ids[]" value="' . $contract_id . '" onclick="updateBulkArchiveButton()" style="margin-right: 10px;">';
                echo '<span style="flex-grow: 1;">';
                echo '<strong>' . esc_html(get_the_title()) . '</strong>';
                echo ' – ' . esc_html($event_date);
                echo ' – ' . esc_html($set_text);
                echo '</span>';
                echo '<span style="white-space: nowrap;">';
                echo '<a href="' . esc_url($edit_url) . '" style="margin-right: 10px; text-decoration: none; color: #0073aa;">Edit</a>';

                // Individual archive link
                $archive_url = admin_url('admin-post.php?action=archive_contract&contract_id=' . $contract_id . '&nonce=' . wp_create_nonce('archive_contract_' . $contract_id));
                echo '<a href="' . esc_url($archive_url) . '" class="archive-contract" style="color: #5bc0de; text-decoration: none;" onclick="return confirm(\'Are you sure you want to archive this contract? It will no longer appear in the dashboard.\');">Archive</a>';
                echo '</span>';
                echo '</label>';
                echo '</li>';
            }
            echo '</ul>';
            echo '</form>';
        } else {
            echo '<p>No active contracts found.</p>';
        }
        wp_reset_postdata();
        
        // Add bottom navigation
        echo '<div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; display: flex; gap: 10px;">';
        echo '<a href="' . esc_url(home_url('/staff-dashboard/')) . '" class="button">';
        echo '<span class="dashicons dashicons-dashboard" style="margin-top: 3px;"></span> Back to Dashboard';
        echo '</a>';
        echo '<a href="' . esc_url(home_url('/budget-tracker/')) . '" class="button">';
        echo '<span class="dashicons dashicons-chart-line" style="margin-top: 3px;"></span> View Budget';
        echo '</a>';
        echo '</div>';

        return ob_get_clean();
    } catch (Exception $e) {
        error_log('Dashboard error: ' . $e->getMessage());
        return '<div class="error-message" style="background: #f2dede; color: #a94442; padding: 10px; margin-bottom: 20px; border-radius: 4px;">
            <p>An error occurred loading the dashboard. Please contact the administrator.</p>
            <p><small>Error: ' . esc_html($e->getMessage()) . '</small></p>
        </div>';
    }
}
add_shortcode('contract_dashboard', 'bo_contract_dashboard_shortcode');

// --- [edit_contract_form] Shortcode ---
function bo_edit_contract_form_shortcode() {
    // Add debugging info
    error_log('EDIT CONTRACT: Starting shortcode function');
    
    if (!is_user_logged_in()) {
        error_log('EDIT CONTRACT: User not logged in');
        return '<p>You must be logged in to edit contracts.</p>';
    }

    if (!function_exists('acf_form')) {
        error_log('EDIT CONTRACT: ACF not active');
        return '<p>ACF is not active.</p>';
    }

    $contract_id = isset($_GET['contract_id']) ? intval($_GET['contract_id']) : 0;
    error_log('EDIT CONTRACT: Contract ID = ' . $contract_id);
    
    if (!$contract_id || get_post_type($contract_id) !== 'contract') {
        error_log('EDIT CONTRACT: Invalid contract ID or post type');
        return '<p>Invalid contract ID.</p>';
    }

    error_log('EDIT CONTRACT: About to render ACF form');
    
    ob_start();
    acf_form(array(
        'post_id' => $contract_id,
        'post_title' => true,
        'post_content' => false,
        'field_groups' => array('group_688c091c470e7'),
        'submit_value' => 'Update Contract',
        'return' => add_query_arg(array('contract_id' => '%post_id%'), home_url('/contract-email-preview/')),
    ));
    $output = ob_get_clean();
    
    error_log('EDIT CONTRACT: Form rendered, output length: ' . strlen($output));
    
    return $output;
}
add_shortcode('edit_contract_form', 'bo_edit_contract_form_shortcode');

// --- [contract_email_preview] Shortcode ---
function contract_email_preview_shortcode($atts = [], $content = '', $tag = '') {
    // Capture all output to prevent blank pages on error
    ob_start();
    
    try {
        $post_id = isset($_GET['contract_id']) ? intval($_GET['contract_id']) : 0;
        error_log('Contract email preview requested for ID: ' . $post_id);
        
        if (!$post_id) {
            error_log('No contract ID provided in URL');
            throw new Exception('No contract ID provided. Please check the URL.');
        }
        
        if (get_post_type($post_id) !== 'contract') {
            error_log('Invalid post type for ID: ' . $post_id . ' (type: ' . get_post_type($post_id) . ')');
            throw new Exception('Invalid contract ID. Please check the URL.');
        }

        // Get all needed fields
        $artist       = get_field('artist_name', $post_id) ?: '[Artist Name]';
        $artist_email = get_field('artist_email', $post_id);
        $event_date   = get_field('event_date', $post_id);
        $day          = get_field('day_of_week', $post_id);
        $set_number   = get_field('set_number', $post_id);
        $payment      = get_field('payment_amount', $post_id);
        $notes        = get_field('extra_notes', $post_id);
        $event_name   = get_the_title($post_id) ?: '[Event Name]';

        // Handle set_number as array if needed
        if (is_array($set_number)) {
            $set_number = $set_number[0]; // Use first selected set
        }

        $schedule = [
            'Friday' => [
                1 => ['loadin'=>'6:00PM','soundcheck'=>'6:30PM','set1'=>'7:00PM','set2'=>'8:00PM','fee'=>300],
                2 => ['loadin'=>'8:30PM','soundcheck'=>'9:00PM','set1'=>'10:00PM','set2'=>'11:30PM','fee'=>800],
            ],
            'Saturday' => [
                1 => ['loadin'=>'6:00PM','soundcheck'=>'6:30PM','set1'=>'7:00PM','set2'=>'8:00PM','fee'=>300],
                2 => ['loadin'=>'8:30PM','soundcheck'=>'9:00PM','set1'=>'10:00PM','set2'=>'11:30PM','fee'=>800],
            ],
            'Wednesday' => [
                1 => ['loadin'=>'7:00PM','soundcheck'=>'7:30PM','set1'=>'8:15PM','set2'=>'9:30PM','fee'=>300],
                2 => ['loadin'=>'6:15PM','soundcheck'=>'6:30PM','set1'=>'7:15PM','set2'=>'8:30PM','fee'=>300],
            ],
            'Thursday' => [
                1 => ['loadin'=>'7:00PM','soundcheck'=>'7:30PM','set1'=>'8:15PM','set2'=>'9:30PM','fee'=>300],
                2 => ['loadin'=>'6:15PM','soundcheck'=>'6:30PM','set1'=>'7:15PM','set2'=>'8:30PM','fee'=>300],
            ],
            'Sunday' => [
                1 => ['loadin'=>'3:30PM','soundcheck'=>'3:45PM','set1'=>'4:00PM','set2'=>'5:15PM','fee'=>300],
                2 => ['loadin'=>'6:15PM','soundcheck'=>'6:30PM','set1'=>'7:15PM','set2'=>'8:30PM','fee'=>300],
            ],
        ];

        // Debug the values we're getting
        error_log("DEBUG - Day: " . $day . ", Set Number: " . $set_number);
        error_log("Day type: " . gettype($day) . ", Set Number type: " . gettype($set_number));
        
        // FALLBACK - Use Friday set 1 if values are invalid
        if (empty($day) || empty($set_number) || !isset($schedule[$day][$set_number])) {
            error_log("Using fallback schedule values");
            $day = "Friday";
            $set_number = 1;
        }

        $times = $schedule[$day][$set_number];
        $fee_to_use = $payment ? $payment : $times['fee'];

        $msg = "Hi $artist,\n\n";
        $msg .= "Here is the artist contract with the gear inventory included. Please fill this Google form: https://forms.gle/HPrkutfFWjnDdmRR9 and we can begin on the event promotion. We are keen to begin the promo as soon as possible.\n\n";
        $msg .= "Your set times will be as follows:\n\n";
        $msg .= "         SET TIMES:\n\n";
        $msg .= "         Load in:  " . $times['loadin'] . "\n";
        $msg .= "         Soundcheck:  " . $times['soundcheck'] . "\n";
        $msg .= "         Set 1: " . $times['set1'] . "\n";
        $msg .= "         Set 2: " . $times['set2'] . "\n\n";
        $msg .= "The Fee is \$$fee_to_use including GST. Please send your invoice to invoices@baroussou.com.au for payment.\n";
        $msg .= "The band is using the space and collecting door sales. These sales are considered the band's sales. If in the case that the estimated amount is not reached, the bar will pay the difference.\n\n";
        $msg .= "Guest spots are very limited to 4/5 people due to the capacity of our venue. Please let the door person know when you arrive.\n\n";
        $msg .= "Our sound engineer will contact you if they have any questions. Once soundcheck has been done, do not turn up any of your amps without speaking to the sound engineer first as we must be mindful of the residential buildings nearby.\n\n";
        $msg .= "Please contact baroussousound@gmail.com for all stage/sound/production queries.\n\n";
        $msg .= "We have plenty of SM58's, SM57's & mic stands.\n";
        $msg .= "6 DIs\n";
        $msg .= "Loads of power boards, extensions, XLR's & instrument cable\n";
        $msg .= "House Drumkit, bass amp, keyboard, guitar amp (must let house engineer know ahead of time if you intend to use this equipment)\n";
        $msg .= "In-ear monitor x1\n";
        $msg .= "2x foldback wedges\n";
        $msg .= "1x Subwoofer\n";
        $msg .= "2x FOH speakers\n";
        $msg .= "12ch stagebox\n";
        $msg .= "Soundcraft UI24R mixing console\n\n";
        $msg .= "Two Complimentary drinks & shared food platter per band member\n\n";
        if ($notes) {
            $msg .= "Notes:\n$notes\n\n";
        }
        $msg .= "Looking forward to having you!\n\nThanks,\n\nSpencer";

        // Encode message for mailto
        $mailto_link = '';
        if ($artist_email) {
            $mailto_body = rawurlencode($msg);
            $subject = rawurlencode("Bar Oussou Artist Contract");
            $mailto_link = "mailto:$artist_email?subject=$subject&body=$mailto_body";
        }
        ?>
        <div style="margin-bottom: 1em;">
            <button onclick="copyEmailText()" style="margin-right: 1em;">📋 Copy to Clipboard</button>
            <?php if ($mailto_link): ?>
                <a href="<?php echo esc_url($mailto_link); ?>" class="button" style="margin-right: 1em;">✉️ Send via Email</a>
            <?php endif; ?>
            <a href="<?php echo esc_url(home_url('/staff-dashboard/')); ?>" class="button" style="margin-right: 1em;">🔁 Return to Staff Dashboard</a>
            <a href="<?php echo esc_url(home_url('/contract-dashboard/')); ?>" class="button">📑 Return to Contracts Dashboard</a>
        </div>

        <pre id="emailContent" style="white-space: pre-wrap; background:#f9f9f9; padding:1rem; border:1px solid #ccc;"><?php echo esc_html($msg); ?></pre>

        <script>
            function copyEmailText() {
                const text = document.getElementById('emailContent').innerText;
                navigator.clipboard.writeText(text).then(() => {
                    alert("Email copied to clipboard!");
                }).catch(err => {
                    alert("Failed to copy text: " + err);
                });
            }
        </script>
        <?php
        
    } catch (Exception $e) {
        echo '<div class="error-message">';
        echo '<p>An error occurred: ' . esc_html($e->getMessage()) . '</p>';
        echo '<p><a href="' . esc_url(home_url('/contract-dashboard/')) . '">Return to Contracts Dashboard</a></p>';
        echo '</div>';
        error_log('Contract email preview error: ' . $e->getMessage());
    }
    
    $output = ob_get_clean();
    return $output;
}
add_shortcode('contract_email_preview', 'contract_email_preview_shortcode');