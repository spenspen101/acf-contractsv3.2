<?php
// filepath: c:\Program Files\XAMPP\htdocs\Bar_Oussou\wordpress\wp-content\plugins\acf-contracts\inc\acf-fields.php

add_action('acf/init', function() {
    if (function_exists('acf_add_local_field_group')) :
        acf_add_local_field_group(array(
            'key' => 'group_contract_fields',
            'title' => 'Contract Details',
            'fields' => array(
                array(
                    'key' => 'field_contract_status',
                    'label' => 'Contract Status',
                    'name' => 'contract_status',
                    'type' => 'select',
                    'instructions' => 'Current status of this contract',
                    'required' => 1,
                    'choices' => array(
                        'Draft'     => 'Draft',
                        'Proposed'  => 'Proposed',
                        'Confirmed' => 'Confirmed',
                        'Completed' => 'Completed',
                        'Cancelled' => 'Cancelled',
                    ),
                    'default_value' => 'Draft',
                ),
                array(
                    'key' => 'field_artist_name',
                    'label' => 'Artist Name',
                    'name' => 'artist_name',
                    'type' => 'text',
                    'required' => 1,
                ),
                array(
                    'key' => 'field_artist_email',
                    'label' => 'Artist Email',
                    'name' => 'artist_email',
                    'type' => 'email',
                ),
                array(
                    'key' => 'field_event_date',
                    'label' => 'Event Date',
                    'name' => 'event_date',
                    'type' => 'date_picker',
                    'required' => 1,
                    'display_format' => 'd/m/Y',
                    'return_format' => 'Y-m-d',
                    'wrapper' => array(
                        'class' => 'datepicker'
                    ),
                ),
                array(
                    'key' => 'field_day_of_week',
                    'label' => 'Day of Week',
                    'name' => 'day_of_week',
                    'type' => 'select',
                    'choices' => array(
                        'Friday'    => 'Friday',
                        'Saturday'  => 'Saturday',
                        'Sunday'    => 'Sunday',
                        'Wednesday' => 'Wednesday',
                        'Thursday'  => 'Thursday',
                    ),
                    'required' => 1,
                ),
                array(
                    'key' => 'field_set_number',
                    'label' => 'Set Number',
                    'name' => 'set_number',
                    'type' => 'select',
                    'choices' => array(
                        1 => 'Set 1',
                        2 => 'Set 2',
                    ),
                    'required' => 1,
                ),
                array(
                    'key' => 'field_payment_amount',
                    'label' => 'Payment Amount',
                    'name' => 'payment_amount',
                    'type' => 'number',
                ),
                array(
                    'key' => 'field_extra_notes',
                    'label' => 'Extra Notes',
                    'name' => 'extra_notes',
                    'type' => 'textarea',
                ),
            ),
            'location' => array(
                array(
                    array(
                        'param' => 'post_type',
                        'operator' => '==',
                        'value' => 'contract',
                    ),
                ),
            ),
        ));
    endif;
});

add_action('wp_enqueue_scripts', function() {
    wp_enqueue_script('jquery-ui-datepicker');
    wp_enqueue_style('jquery-ui-css', 'https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css');
    wp_add_inline_script('jquery-ui-datepicker', "
        jQuery(function($){
            $('input[name=\"acf[field_event_date]\"]').datepicker({
                dateFormat: 'yy-mm-dd'
            });
        });
    ");
});

// Add this line after your query for debugging:
// echo '<p>Found ' . $query->found_posts . ' contracts</p>';

