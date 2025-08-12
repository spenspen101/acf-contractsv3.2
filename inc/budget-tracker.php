<?php
// filepath: c:\Program Files\XAMPP\htdocs\Bar_Oussou\wordpress\wp-content\plugins\acf-contracts\inc\budget-tracker.php

/**
 * Contract Budget Tracker
 * 
 * Provides budget tracking functionality for contract payments
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class ACF_Contracts_Budget_Tracker {
    
    // Class instance
    private static $instance = null;
    
    // Default settings
    private $weekly_budget = 3200;
    private $week_starts_on = 'thursday';
    
    /**
     * Get singleton instance
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor - set up hooks
     */
    private function __construct() {
        // Register settings
        add_action('admin_init', array($this, 'register_settings'));
        
        // Add admin menu items
        add_action('admin_menu', array($this, 'add_admin_menu'));
        
        // Add dashboard widget
        add_action('wp_dashboard_setup', array($this, 'add_dashboard_widget'));
        
        // Add admin CSS
        add_action('admin_head', array($this, 'admin_styles'));
    }
    
    /**
     * Register plugin settings
     */
    public function register_settings() {
        register_setting('acf_contracts_budget_options', 'acf_contracts_weekly_budget', 'floatval');
        register_setting('acf_contracts_budget_options', 'acf_contracts_week_starts_on', 'sanitize_text_field');
    }
    
    /**
     * Add admin menu items
     */
    public function add_admin_menu() {
        add_submenu_page(
            'edit.php?post_type=contract',
            'Budget Tracker',
            'Budget Tracker',
            'manage_options',
            'contracts_budget',
            array($this, 'render_budget_page')
        );
        
        add_submenu_page(
            'edit.php?post_type=contract',
            'Budget Settings',
            'Budget Settings',
            'manage_options',
            'contracts_budget_settings',
            array($this, 'render_settings_page')
        );
    }
    
    /**
     * Add dashboard widget
     */
    public function add_dashboard_widget() {
        wp_add_dashboard_widget(
            'acf_contracts_budget_widget',
            'Weekly Budget Tracker',
            array($this, 'render_dashboard_widget')
        );
    }
    
    /**
     * Get weekly budget setting
     */
    private function get_weekly_budget() {
        return get_option('acf_contracts_weekly_budget', $this->weekly_budget);
    }
    
    /**
     * Get week start day setting
     */
    private function get_week_starts_on() {
        return get_option('acf_contracts_week_starts_on', $this->week_starts_on);
    }
    
    /**
     * Get week boundaries for a date
     */
    public function get_week_boundaries($date = null) {
        $week_starts_on = $this->get_week_starts_on();
        
        if ($date === null) {
            $date = current_time('Y-m-d');
        }
        
        $date_obj = new DateTime($date);
        $day_of_week = strtolower($date_obj->format('l'));
        
        // Map of how many days to subtract for each start day
        $days_map = array(
            'monday' => ['monday' => 0, 'tuesday' => 1, 'wednesday' => 2, 'thursday' => 3, 'friday' => 4, 'saturday' => 5, 'sunday' => 6],
            'tuesday' => ['monday' => 6, 'tuesday' => 0, 'wednesday' => 1, 'thursday' => 2, 'friday' => 3, 'saturday' => 4, 'sunday' => 5],
            'wednesday' => ['monday' => 5, 'tuesday' => 6, 'wednesday' => 0, 'thursday' => 1, 'friday' => 2, 'saturday' => 3, 'sunday' => 4],
            'thursday' => ['monday' => 4, 'tuesday' => 5, 'wednesday' => 6, 'thursday' => 0, 'friday' => 1, 'saturday' => 2, 'sunday' => 3],
            'friday' => ['monday' => 3, 'tuesday' => 4, 'wednesday' => 5, 'thursday' => 6, 'friday' => 0, 'saturday' => 1, 'sunday' => 2],
            'saturday' => ['monday' => 2, 'tuesday' => 3, 'wednesday' => 4, 'thursday' => 5, 'friday' => 6, 'saturday' => 0, 'sunday' => 1],
            'sunday' => ['monday' => 1, 'tuesday' => 2, 'wednesday' => 3, 'thursday' => 4, 'friday' => 5, 'saturday' => 6, 'sunday' => 0],
        );
        
        if (!isset($days_map[$week_starts_on][$day_of_week])) {
            // Fallback if something's wrong with the day calculation
            $days_to_subtract = 0;
        } else {
            $days_to_subtract = $days_map[$week_starts_on][$day_of_week];
        }
        
        $week_start = clone $date_obj;
        $week_start->modify("-{$days_to_subtract} days");
        
        $week_end = clone $week_start;
        $week_end->modify('+6 days');
        
        return array(
            'start' => $week_start->format('Y-m-d'),
            'end' => $week_end->format('Y-m-d')
        );
    }
    
    /**
     * Get contracts for a week
     */
    public function get_week_contracts($start_date, $end_date) {
        $args = array(
            'post_type' => 'contract',
            'posts_per_page' => -1,
            'meta_query' => array(
                array(
                    'key' => 'event_date',
                    'value' => array($start_date, $end_date),
                    'compare' => 'BETWEEN',
                    'type' => 'DATE'
                )
            ),
            'meta_key' => 'event_date',
            'orderby' => 'meta_value',
            'order' => 'ASC'
        );
        
        return get_posts($args);
    }
    
    /**
     * Calculate week total from contracts
     */
    public function calculate_week_total($contracts) {
        $total = 0;
        foreach ($contracts as $contract) {
            // Use our improved debug function to get the amount reliably
            $amount = debug_contract_amount($contract->ID);
            
            // If still empty, check if we have a default fee based on schedule
            if (empty($amount)) {
                // Get the day and set number
                $day = get_field('day_of_week', $contract->ID);
                $set_number = get_field('set_number', $contract->ID);
                
                // If set_number is array, use first value
                if (is_array($set_number)) {
                    $set_number = $set_number[0];
                }
                
                // Get default fee from schedule
                $schedule = [
                    'Friday' => [
                        1 => ['fee' => 300],
                        2 => ['fee' => 800],
                    ],
                    'Saturday' => [
                        1 => ['fee' => 300],
                        2 => ['fee' => 800],
                    ],
                    'Wednesday' => [
                        1 => ['fee' => 300],
                        2 => ['fee' => 300],
                    ],
                    'Thursday' => [
                        1 => ['fee' => 300],
                        2 => ['fee' => 300],
                    ],
                    'Sunday' => [
                        1 => ['fee' => 300],
                        2 => ['fee' => 300],
                    ],
                ];
                
                if (!empty($day) && !empty($set_number) && isset($schedule[$day][$set_number]['fee'])) {
                    $amount = $schedule[$day][$set_number]['fee'];
                } else {
                    $amount = 0;
                }
            }
            
            // Ensure amount is numeric
            if (!is_numeric($amount)) {
                $amount = 0;
            }
            
            $total += floatval($amount);
        }
        return $total;
    }
    
    /**
     * Render dashboard widget
     */
    public function render_dashboard_widget() {
        $weekly_budget = $this->get_weekly_budget();
        
        // Get current week boundaries
        $week = $this->get_week_boundaries();
        $week_start = $week['start'];
        $week_end = $week['end'];
        
        // Get contracts for this week
        $contracts = $this->get_week_contracts($week_start, $week_end);
        
        // Calculate totals
        $total_amount = $this->calculate_week_total($contracts);
        $remaining = $weekly_budget - $total_amount;
        $percentage_used = $weekly_budget > 0 ? ($total_amount / $weekly_budget) * 100 : 0;
        $status_class = $remaining >= 0 ? 'green' : 'red';
        
        // Display widget
        ?>
        <style>
            .budget-widget-header { padding-bottom: 12px; margin-bottom: 12px; border-bottom: 1px solid #eee; }
            .budget-progress-bar { height: 20px; background-color: #f0f0f0; border-radius: 3px; margin-bottom: 15px; overflow: hidden; }
            .budget-progress-bar .bar { height: 100%; background-color: #2271b1; }
            .budget-progress-bar .bar.warning { background-color: #f0ad4e; }
            .budget-progress-bar .bar.danger { background-color: #d63638; }
            .budget-summary { display: flex; justify-content: space-between; margin-bottom: 15px; }
            .budget-summary-item { text-align: center; flex: 1; }
            .budget-summary-label { font-size: 12px; color: #646970; }
            .budget-summary-value { font-size: 18px; font-weight: 600; }
            .budget-summary-value.green { color: #00a32a; }
            .budget-summary-value.red { color: #d63638; }
        </style>
        
        <div class="budget-widget-header">
            <h3 style="margin:0">Week of <?php echo date('M j', strtotime($week_start)); ?> - <?php echo date('M j, Y', strtotime($week_end)); ?></h3>
        </div>
        
        <div class="budget-progress-bar">
            <div class="bar <?php echo $percentage_used > 90 ? 'danger' : ($percentage_used > 75 ? 'warning' : ''); ?>" 
                 style="width: <?php echo min(100, $percentage_used); ?>%"></div>
        </div>
        
        <div class="budget-summary">
            <div class="budget-summary-item">
                <div class="budget-summary-label">Budget</div>
                <div class="budget-summary-value">$<?php echo number_format($weekly_budget, 2); ?></div>
            </div>
            <div class="budget-summary-item">
                <div class="budget-summary-label">Spent</div>
                <div class="budget-summary-value">$<?php echo number_format($total_amount, 2); ?></div>
            </div>
            <div class="budget-summary-item">
                <div class="budget-summary-label">Remaining</div>
                <div class="budget-summary-value <?php echo $status_class; ?>">$<?php echo number_format($remaining, 2); ?></div>
            </div>
        </div>
        
        <?php if (count($contracts) > 0): ?>
            <table class="widefat striped" style="border:none;">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Artist</th>
                        <th>Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($contracts as $contract): ?>
                        <?php 
                        // Debug and get the amount
                        $amount = debug_contract_amount($contract->ID);
                        
                        // Completely bypass all caching for amount retrieval
                        wp_cache_flush();
                        $amount = debug_contract_amount($contract->ID);
                        
                        // If amount is still empty, try a final direct approach
                        if (empty($amount)) {
                            global $wpdb;
                            $amount = $wpdb->get_var($wpdb->prepare(
                                "SELECT meta_value FROM {$wpdb->postmeta} 
                                WHERE post_id = %d AND meta_key = 'amount_proposed'",
                                $contract->ID
                            ));
                        }
                        
                        $artist = get_field('artist_name', $contract->ID) ?: 'Unknown';
                        $event_date = get_field('event_date', $contract->ID);
                        ?>
                        <tr>
                            <td><?php echo date('D, M j', strtotime($event_date)); ?></td>
                            <td><a href="<?php echo get_edit_post_link($contract->ID); ?>"><?php echo esc_html($artist); ?></a></td>
                            <td>$<?php 
    // Ensure amount is a number and not empty
    $display_amount = !empty($amount) && is_numeric($amount) ? $amount : 0;
    echo number_format(floatval($display_amount), 2); 
    // Add a debug comment that's only visible in source
    if (WP_DEBUG) echo "<!-- amount debug: " . var_export($amount, true) . " -->"; 
?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p><em>No contracts scheduled for this week.</em></p>
        <?php endif; ?>
        
        <p style="margin-top:12px;">
            <a href="<?php echo admin_url('edit.php?post_type=contract&page=contracts_budget'); ?>">View Full Budget Report</a> |
            <a href="<?php echo admin_url('edit.php?post_type=contract&page=contracts_budget_settings'); ?>">Budget Settings</a>
        </p>
        <?php
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Save settings if submitted
        if (isset($_POST['submit']) && isset($_POST['_wpnonce']) && wp_verify_nonce($_POST['_wpnonce'], 'acf_contracts_budget_settings')) {
            update_option('acf_contracts_weekly_budget', floatval($_POST['weekly_budget']));
            update_option('acf_contracts_week_starts_on', sanitize_text_field($_POST['week_starts_on']));
            echo '<div class="notice notice-success"><p>Budget settings saved.</p></div>';
        }
        
        $weekly_budget = $this->get_weekly_budget();
        $week_starts_on = $this->get_week_starts_on();
        
        ?>
        <div class="wrap">
            <h1>Contract Budget Settings</h1>
            
            <form method="post">
                <?php wp_nonce_field('acf_contracts_budget_settings'); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="weekly_budget">Weekly Budget</label></th>
                        <td>
                            <input name="weekly_budget" type="number" id="weekly_budget" step="0.01" min="0"
                                   value="<?php echo esc_attr($weekly_budget); ?>" class="regular-text">
                            <p class="description">Set your weekly budget for artist contracts.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="week_starts_on">Week Starts On</label></th>
                        <td>
                            <select name="week_starts_on" id="week_starts_on">
                                <option value="monday" <?php selected($week_starts_on, 'monday'); ?>>Monday</option>
                                <option value="tuesday" <?php selected($week_starts_on, 'tuesday'); ?>>Tuesday</option>
                                <option value="wednesday" <?php selected($week_starts_on, 'wednesday'); ?>>Wednesday</option>
                                <option value="thursday" <?php selected($week_starts_on, 'thursday'); ?>>Thursday</option>
                                <option value="friday" <?php selected($week_starts_on, 'friday'); ?>>Friday</option>
                                <option value="saturday" <?php selected($week_starts_on, 'saturday'); ?>>Saturday</option>
                                <option value="sunday" <?php selected($week_starts_on, 'sunday'); ?>>Sunday</option>
                            </select>
                            <p class="description">Select which day your budget week starts on.</p>
                        </td>
                    </tr>
                </table>
                
                <?php submit_button('Save Settings'); ?>
            </form>
        </div>
        <?php
    }
    
    /**
     * Render budget report page
     */
    public function render_budget_page() {
        $weekly_budget = $this->get_weekly_budget();
        
        // Get date parameters
        $target_date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
        
        // Get week boundaries
        $week = $this->get_week_boundaries($target_date);
        $week_start = $week['start'];
        $week_end = $week['end'];
        
        // Navigation dates
        $prev_week = date('Y-m-d', strtotime($week_start . ' -7 days'));
        $next_week = date('Y-m-d', strtotime($week_start . ' +7 days'));
        
        // Get contracts for this week
        $contracts = $this->get_week_contracts($week_start, $week_end);
        
        // Calculate totals
        $total_amount = $this->calculate_week_total($contracts);
        $remaining = $weekly_budget - $total_amount;
        $percentage_used = $weekly_budget > 0 ? ($total_amount / $weekly_budget) * 100 : 0;
        
        // Get previous weeks for historical view
        $weeks = array();
        $current_date = $week_start;
        
        // Add current week
        $weeks[] = array(
            'start' => $week_start,
            'end' => $week_end,
            'contracts' => $contracts,
            'total' => $total_amount,
            'budget' => $weekly_budget,
            'is_current' => true
        );
        
        // Add previous 3 weeks
        for ($i = 0; $i < 3; $i++) {
            $prev_date = date('Y-m-d', strtotime($current_date . ' -7 days'));
            $prev_week = $this->get_week_boundaries($prev_date);
            $prev_contracts = $this->get_week_contracts($prev_week['start'], $prev_week['end']);
            $prev_total = $this->calculate_week_total($prev_contracts);
            
            $weeks[] = array(
                'start' => $prev_week['start'],
                'end' => $prev_week['end'],
                'contracts' => $prev_contracts,
                'total' => $prev_total,
                'budget' => $weekly_budget,
                'is_current' => false
            );
            
            $current_date = $prev_date;
        }
        
        // Sort weeks by start date (newest first)
        usort($weeks, function($a, $b) {
            return strtotime($b['start']) - strtotime($a['start']);
        });
        
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline">Contract Budget Tracker</h1>
            <hr class="wp-header-end">
            
            <div style="display:flex; justify-content:space-between; align-items:center; margin:20px 0;">
                <div>
                    <a href="<?php echo add_query_arg('date', $prev_week); ?>" class="button"><span class="dashicons dashicons-arrow-left-alt" style="margin-top:3px;"></span> Previous Week</a>
                    <a href="<?php echo remove_query_arg('date'); ?>" class="button">Current Week</a>
                    <a href="<?php echo add_query_arg('date', $next_week); ?>" class="button">Next Week <span class="dashicons dashicons-arrow-right-alt" style="margin-top:3px;"></span></a>
                </div>
                <div>
                    <strong>Weekly Budget:</strong> $<?php echo number_format($weekly_budget, 2); ?>
                    <a href="<?php echo admin_url('edit.php?post_type=contract&page=contracts_budget_settings'); ?>" class="button button-small" style="margin-left:10px;">Edit Settings</a>
                </div>
            </div>
            
            <?php foreach ($weeks as $week_data): ?>
                <?php 
                $week_remaining = $week_data['budget'] - $week_data['total']; 
                $week_percentage = $week_data['budget'] > 0 ? ($week_data['total'] / $week_data['budget']) * 100 : 0;
                $background_class = $week_data['is_current'] ? 'background-color:#f7fcff;' : '';
                $border_class = $week_data['is_current'] ? 'border:1px solid #72aee6;' : 'border:1px solid #ddd;';
                ?>
                
                <div style="margin-bottom:30px; <?php echo $border_class; ?> border-radius:3px;">
                    <div style="padding:15px; <?php echo $background_class; ?>">
                        <h2 style="margin-top:0;">
                            <?php if ($week_data['is_current']): ?>
                                <span class="dashicons dashicons-calendar-alt" style="color:#2271b1;"></span> Current Week: 
                            <?php endif; ?>
                            <?php echo date('F j', strtotime($week_data['start'])); ?> - <?php echo date('F j, Y', strtotime($week_data['end'])); ?>
                        </h2>
                        
                        <div style="display:flex; justify-content:space-between; margin-bottom:10px;">
                            <div style="display:flex; gap:20px;">
                                <div>
                                    <strong>Budget:</strong> $<?php echo number_format($week_data['budget'], 2); ?>
                                </div>
                                <div>
                                    <strong>Spent:</strong> $<?php echo number_format($week_data['total'], 2); ?>
                                </div>
                                <div>
                                    <strong>Remaining:</strong> 
                                    <span style="<?php echo $week_remaining < 0 ? 'color:#d63638;font-weight:bold;' : ''; ?>">
                                        $<?php echo number_format($week_remaining, 2); ?>
                                    </span>
                                </div>
                            </div>
                            <div>
                                <strong><?php echo count($week_data['contracts']); ?></strong> contracts
                            </div>
                        </div>
                        
                        <div style="height:12px; background-color:#f0f0f0; border-radius:3px; overflow:hidden;">
                            <div style="height:100%; background-color:<?php echo $week_percentage > 90 ? '#d63638' : ($week_percentage > 75 ? '#f0ad4e' : '#2271b1'); ?>; width:<?php echo min(100, $week_percentage); ?>%;"></div>
                        </div>
                    </div>
                    
                    <?php if (count($week_data['contracts']) > 0): ?>
                        <table class="wp-list-table widefat striped">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Artist</th>
                                    <th>Event</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                // Group by day for easier reading
                                $days = array();
                                foreach ($week_data['contracts'] as $contract) {
                                    $event_date = get_field('event_date', $contract->ID);
                                    if (!isset($days[$event_date])) {
                                        $days[$event_date] = array();
                                    }
                                    $days[$event_date][] = $contract;
                                }
                                ksort($days);
                                
                                foreach ($days as $day => $day_contracts):
                                    $day_total = 0;
                                    foreach ($day_contracts as $contract) {
                                        // Debug and get the amount
                                        $amount = debug_contract_amount($contract->ID);
                                        
                                        // Make sure we have a fallback if debugging doesn't help
                                        if (empty($amount)) {
                                            // If still empty, try direct meta access with field key
                                            $field_key = 'field_' . md5('amount_proposed'); // This is a guess at how ACF might store it
                                            $amount = get_post_meta($contract->ID, $field_key, true);
                                            
                                            if (empty($amount)) {
                                                // Try to find any meta key that might contain the amount
                                                $all_meta = get_post_meta($contract->ID);
                                                foreach ($all_meta as $key => $value) {
                                                    if (is_numeric($value) && $value > 0 && 
                                                        (strpos($key, 'amount') !== false || 
                                                         strpos($key, 'payment') !== false || 
                                                         strpos($key, 'fee') !== false)) {
                                                        $amount = $value;
                                                        error_log("Found potential amount in key: $key = $value");
                                                        break;
                                                    }
                                                }
                                            }
                                        }
                                        
                                        $day_total += floatval($amount);
                                    }
                                ?>
                                    <tr>
                                        <td colspan="5" style="background-color:#f9f9f9;">
                                            <strong><?php echo date('l, F j', strtotime($day)); ?></strong>
                                            <span style="float:right;"><strong>Daily Total:</strong> $<?php echo number_format($day_total, 2); ?></span>
                                        </td>
                                    </tr>
                                    
                                    <?php foreach ($day_contracts as $contract): ?>
                                        <?php
                                        // Debug and get the amount
                                        $amount = debug_contract_amount($contract->ID);
                                        
                                        // Make sure we have a fallback if debugging doesn't help
                                        if (empty($amount)) {
                                            // If still empty, try direct meta access with field key
                                            $field_key = 'field_' . md5('amount_proposed'); // This is a guess at how ACF might store it
                                            $amount = get_post_meta($contract->ID, $field_key, true);
                                            
                                            if (empty($amount)) {
                                                // Try to find any meta key that might contain the amount
                                                $all_meta = get_post_meta($contract->ID);
                                                foreach ($all_meta as $key => $value) {
                                                    if (is_numeric($value) && $value > 0 && 
                                                        (strpos($key, 'amount') !== false || 
                                                         strpos($key, 'payment') !== false || 
                                                         strpos($key, 'fee') !== false)) {
                                                        $amount = $value;
                                                        error_log("Found potential amount in key: $key = $value");
                                                        break;
                                                    }
                                                }
                                            }
                                        }
                                        
                                        $artist = get_field('artist_name', $contract->ID) ?: 'Unknown';
                                        $status = get_field('contract_status', $contract->ID) ?: 'Draft';
                                        ?>
                                        <tr>
                                            <td><?php echo date('g:i a', strtotime(get_field('event_time', $contract->ID) ?: '8:00 pm')); ?></td>
                                            <td><?php echo esc_html($artist); ?></td>
                                            <td><a href="<?php echo get_edit_post_link($contract->ID); ?>"><?php echo esc_html(get_the_title($contract->ID)); ?></a></td>
                                            <td>$<?php 
    // Ensure amount is a number and not empty
    $display_amount = !empty($amount) && is_numeric($amount) ? $amount : 0;
    echo number_format(floatval($display_amount), 2); 
    // Add a debug comment that's only visible in source
    if (WP_DEBUG) echo "<!-- amount debug: " . var_export($amount, true) . " -->"; 
?></td>
                                            <td><?php echo esc_html($status); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th colspan="3" style="text-align:right;">Week Total:</th>
                                    <th colspan="2">$<?php echo number_format($week_data['total'], 2); ?></th>
                                </tr>
                            </tfoot>
                        </table>
                    <?php else: ?>
                        <div style="padding:15px; text-align:center;">
                            <em>No contracts scheduled for this week.</em>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }
    
    /**
     * Add admin styles
     */
    public function admin_styles() {
        echo '<style>
            /* Budget tracker styles */
            .budget-page-title {
                display: flex;
                justify-content: space-between;
                align-items: center;
            }
            .over-budget {
                color: #d63638;
                font-weight: bold;
            }
        </style>';
    }
}

// This function is the key to fixing your issue - improving it to check for both field names
function debug_contract_amount($contract_id) {
    // First clear all caches
    wp_cache_flush();
    if (function_exists('acf_flush_cache')) {
        acf_flush_cache();
    }
    
    // APPROACH 1: Try direct query to the database for all fields that might contain amounts
    global $wpdb;
    
    // Get all potential amount fields directly from the database
    $potential_fields = $wpdb->get_results($wpdb->prepare(
        "SELECT meta_key, meta_value 
        FROM {$wpdb->postmeta} 
        WHERE post_id = %d 
        AND (
            meta_key = 'amount_proposed' 
            OR meta_key = 'payment_amount'
            OR meta_key = 'artist_fee'
            OR meta_key LIKE %s
            OR meta_key LIKE %s
            OR meta_key LIKE %s
        )",
        $contract_id,
        '%amount%',
        '%payment%',
        '%fee%'
    ));
    
    // Check each field to find a valid numeric amount
    foreach ($potential_fields as $field) {
        // Skip ACF internal fields
        if (strpos($field->meta_key, '_') === 0) {
            continue;
        }
        
        // If the value is numeric and greater than 0, use it
        if (is_numeric($field->meta_value) && floatval($field->meta_value) > 0) {
            return floatval($field->meta_value);
        }
    }
    
    // APPROACH 2: Try standard WordPress functions (bypassing ACF)
    $meta_values = [
        get_post_meta($contract_id, 'amount_proposed', true),
        get_post_meta($contract_id, 'payment_amount', true),
        get_post_meta($contract_id, 'artist_fee', true),
        get_post_meta($contract_id, 'fee', true),
        get_post_meta($contract_id, 'contract_amount', true)
    ];
    
    foreach ($meta_values as $value) {
        if (!empty($value) && is_numeric($value) && floatval($value) > 0) {
            return floatval($value);
        }
    }
    
    // APPROACH 3: Check for ACF field keys (the internal IDs ACF uses)
    $acf_field_keys = [
        '_amount_proposed',
        '_payment_amount',
        '_artist_fee'
    ];
    
    foreach ($acf_field_keys as $key_field) {
        $field_key = get_post_meta($contract_id, $key_field, true);
        if (!empty($field_key)) {
            $field_value = get_post_meta($contract_id, $field_key, true);
            if (!empty($field_value) && is_numeric($field_value) && floatval($field_value) > 0) {
                return floatval($field_value);
            }
        }
    }
    
    // APPROACH 4: Try to extract from serialized data (in case ACF is storing it strangely)
    $all_meta = $wpdb->get_results($wpdb->prepare(
        "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d",
        $contract_id
    ));
    
    foreach ($all_meta as $meta) {
        if (is_serialized($meta->meta_value)) {
            $unserialized = maybe_unserialize($meta->meta_value);
            if (is_array($unserialized)) {
                // Search through the array for numeric values
                foreach ($unserialized as $key => $value) {
                    if (is_numeric($value) && floatval($value) > 0 && 
                        (strpos($key, 'amount') !== false || 
                         strpos($key, 'payment') !== false || 
                         strpos($key, 'fee') !== false)) {
                        return floatval($value);
                    }
                }
            }
        }
    }
    
    // APPROACH 5: Try hardcoded values for debugging
    // Uncomment this if you want to test if the issue is with displaying versus retrieving
    // return 500;
    
    // APPROACH 6: Fall back to the schedule-based approach
    $day = get_field('day_of_week', $contract_id);
    $set_number = get_field('set_number', $contract_id);
    
    // If set_number is array, use first value
    if (is_array($set_number)) {
        $set_number = $set_number[0];
    }
    
    // Get default fee from schedule
    $schedule = [
        'Friday' => [
            1 => ['fee' => 300],
            2 => ['fee' => 800],
        ],
        'Saturday' => [
            1 => ['fee' => 300],
            2 => ['fee' => 800],
        ],
        'Wednesday' => [
            1 => ['fee' => 300],
            2 => ['fee' => 300],
        ],
        'Thursday' => [
            1 => ['fee' => 300],
            2 => ['fee' => 300],
        ],
        'Sunday' => [
            1 => ['fee' => 300],
            2 => ['fee' => 300],
        ],
    ];
    
    if (!empty($day) && !empty($set_number) && isset($schedule[$day][$set_number]['fee'])) {
        return floatval($schedule[$day][$set_number]['fee']);
    }
    
    // If all else fails, return zero
    return 0;
}

// Initialize the budget tracker
function acf_contracts_init_budget_tracker() {
    // Only run when ACF is loaded
    if (!function_exists('get_field')) {
        return;
    }
    
    $budget_tracker = ACF_Contracts_Budget_Tracker::get_instance();
}
add_action('plugins_loaded', 'acf_contracts_init_budget_tracker');

// Add this before retrieving contract data
wp_cache_flush();