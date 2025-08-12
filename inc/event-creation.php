<?php
/**
 * Contract Event Creation
 * 
 * Automatically creates calendar events when contracts are created
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class ACF_Contracts_Event_Creation {
    
    /**
     * Constructor - set up hooks
     */
    public function __construct() {
        // Hook into contract creation/update
        add_action('save_post_contract', array($this, 'create_event_from_contract'), 10, 3);
        
        // Add metabox to show linked event
        add_action('add_meta_boxes', array($this, 'add_linked_event_metabox'));
    }
    
    /**
     * Create or update event when contract is saved
     */
    public function create_event_from_contract($post_id, $post, $update) {
        // Don't run when doing autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        
        // Only run if this is being done by a user who can edit events
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        
        // Check if this post is a revision
        if (wp_is_post_revision($post_id)) {
            return;
        }
        
        // Get the linked event ID if it exists
        $linked_event_id = get_post_meta($post_id, '_linked_event_id', true);
        
        // Get contract details
        $artist_name = get_field('artist_name', $post_id) ?: '';
        $event_date = get_field('event_date', $post_id) ?: '';
        $event_time = get_field('event_time', $post_id) ?: '';
        $event_description = get_field('event_description', $post_id) ?: '';
        
        // If we don't have essential details, don't create an event
        if (empty($artist_name) || empty($event_date)) {
            return;
        }
        
        // Set up the event title
        $event_title = $artist_name . ' - ' . date('F j, Y', strtotime($event_date));
        
        // Format full event start date/time
        $event_start = $event_date . ' ' . $event_time;
        if (empty($event_time)) {
            $event_start = $event_date . ' 20:00:00'; // Default to 8:00 PM
        }
        
        // End time - default to 2 hours after start
        $event_end = date('Y-m-d H:i:s', strtotime($event_start . ' +2 hours'));
        
        // Set up the event post data
        $event_data = array(
            'post_title'    => $event_title,
            'post_content'  => $event_description,
            'post_status'   => 'publish',
            'post_type'     => 'event', // Change this to your event post type
            'meta_input'    => array(
                '_contract_id' => $post_id,
                'event_start_date' => $event_start,
                'event_end_date' => $event_end,
                'event_artist' => $artist_name
            )
        );
        
        // If we have a linked event, update it - otherwise create a new one
        if (!empty($linked_event_id) && get_post_type($linked_event_id) === 'event') {
            $event_data['ID'] = $linked_event_id;
            $event_id = wp_update_post($event_data);
        } else {
            $event_id = wp_insert_post($event_data);
            
            // Store the link back to the contract
            if ($event_id && !is_wp_error($event_id)) {
                update_post_meta($post_id, '_linked_event_id', $event_id);
            }
        }
        
        // If the event post type uses ACF, update fields
        if ($event_id && !is_wp_error($event_id) && function_exists('update_field')) {
            // Update ACF fields - adjust field names to match your event post type
            update_field('event_date', $event_date, $event_id);
            update_field('event_time', $event_time, $event_id);
            update_field('performer', $artist_name, $event_id);
            
            // Copy additional fields from contract to event
            $venue = get_field('venue', $post_id);
            if (!empty($venue)) {
                update_field('venue', $venue, $event_id);
            }
            
            $genre = get_field('genre', $post_id);
            if (!empty($genre)) {
                update_field('genre', $genre, $event_id);
            }
        }
        
        // Log that we created/updated an event
        error_log("Created/updated event #{$event_id} from contract #{$post_id}");
    }
    
    /**
     * Add metabox to show linked event
     */
    public function add_linked_event_metabox() {
        add_meta_box(
            'contract_linked_event',
            'Linked Event',
            array($this, 'render_linked_event_metabox'),
            'contract',
            'side',
            'default'
        );
    }
    
    /**
     * Render linked event metabox
     */
    public function render_linked_event_metabox($post) {
        $linked_event_id = get_post_meta($post->ID, '_linked_event_id', true);
        
        if (!empty($linked_event_id) && get_post_type($linked_event_id) === 'event') {
            $event = get_post($linked_event_id);
            echo '<p>This contract is linked to:</p>';
            echo '<p><strong><a href="' . get_edit_post_link($linked_event_id) . '">' . 
                 esc_html($event->post_title) . '</a></strong></p>';
            echo '<p><a href="' . get_permalink($linked_event_id) . '" target="_blank" class="button">View Event</a></p>';
        } else {
            echo '<p>No event is linked to this contract yet.</p>';
            echo '<p>An event will be created automatically when you save this contract with an artist name and event date.</p>';
        }
    }
}

// Initialize the event creation class
function acf_contracts_init_event_creation() {
    // Only run when ACF is loaded
    if (!function_exists('get_field')) {
        return;
    }
    
    new ACF_Contracts_Event_Creation();
}
add_action('plugins_loaded', 'acf_contracts_init_event_creation');