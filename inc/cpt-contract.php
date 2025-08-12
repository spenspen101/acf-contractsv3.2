<?php
add_action('init', function() {
    register_post_type('contract', array(
        'label' => 'Contracts',
        'public' => true,
        'show_in_menu' => true,
        'supports' => array('title', 'editor'),
        'has_archive' => true,
        'show_in_admin_bar' => true,
        'show_in_rest' => true,
        'menu_position' => 5,
        'menu_icon' => 'dashicons-media-document',
    ));
});