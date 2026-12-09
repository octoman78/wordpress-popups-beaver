<?php

defined('ABSPATH') || exit;

////////////////////////////////////////////////////////////
// Register the Beaver Builder Popup custom post type //
////////////////////////////////////////////////////////////
function cpt_register_popups() {
    register_post_type('popups', array(
        'labels' => array(
            'name' => __('Popups'),
            'singular_name' => __('Popup'),
            'add_new_item' => __('Add New Popup'),
        ),
        'public' => true,
        'show_ui' => true,
        'show_in_admin_bar' => true,
        'exclude_from_search' => true,
        // Keep single views available for Beaver Builder editing.
        'publicly_queryable' => true,
        'menu_position' => 3,
        'menu_icon' => 'dashicons-external',
        'has_archive' => false,
        'rewrite' => array('slug' => 'popups'),
        'supports' => array('title', 'thumbnail'),
        'show_in_rest' => true,
        'hierarchical' => true,
    ));
}

////////////////////////////////////////////////////////////
// Enable Beaver Builder for Popups without manual settings //
////////////////////////////////////////////////////////////
function mysite_enable_popup_beaver_builder($post_types) {
    $post_types = is_array($post_types) ? $post_types : array();
    if (!in_array('popups', $post_types, true)) {
        $post_types[] = 'popups';
    }
    return $post_types;
}

////////////////////////////////////////////////////////////
// Install editable Popup ACF fields once on administrator visits //
////////////////////////////////////////////////////////////
function mysite_install_popup_acf_fields() {
    if (!current_user_can('manage_options')
        || !function_exists('acf_import_field_group') || !function_exists('acf_get_field_group')
        || get_option('mysite_popup_acf_installed')) {
        return;
    }

    $group_key = 'group_6abad09910cc7';
    // Preserve existing groups and any field customizations made in ACF.
    if (acf_get_field_group($group_key)) {
        update_option('mysite_popup_acf_installed', 1, false);
        return;
    }

    $file = __DIR__ . '/popups-acf-export.json';
    if (!is_readable($file)) {
        return;
    }
    $groups = json_decode(file_get_contents($file), true);
    if (!is_array($groups)) {
        return;
    }
    foreach ($groups as $group) {
        if (!is_array($group) || ($group['key'] ?? '') !== $group_key
            || empty($group['fields']) || !is_array($group['fields'])) {
            continue;
        }
        $imported = acf_import_field_group($group);
        if (is_array($imported) && !empty($imported['ID'])) {
            // Do not recreate a group intentionally deleted after installation.
            update_option('mysite_popup_acf_installed', 1, false);
        }
        return;
    }
}

////////////////////////////////////////////////////////////
// Load the Popup single template from this component folder //
////////////////////////////////////////////////////////////
function mysite_popup_single_template($template) {
    $popup_template = __DIR__ . '/single-popups.php';
    if (is_singular('popups') && is_readable($popup_template)) {
        return $popup_template;
    }

    return $template;
}

////////////////////////////////////////////////////////////
// Detect Beaver Builder editing before displaying popups //
////////////////////////////////////////////////////////////
function mysite_is_beaver_builder_editing() {
    return is_callable(array('FLBuilderModel', 'is_builder_active'))
        && FLBuilderModel::is_builder_active();
}

////////////////////////////////////////////////////////////
// Read popup fields safely when ACF is unavailable //
////////////////////////////////////////////////////////////
function mysite_get_popup_field($name, $popup_id) {
    return function_exists('get_field')
        ? get_field($name, $popup_id)
        : get_post_meta($popup_id, $name, true);
}

////////////////////////////////////////////////////////////
// Read the Location group and its stored ACF subfields //
////////////////////////////////////////////////////////////
function mysite_get_popup_location($popup_id) {
    if (function_exists('get_field')) {
        $location = get_field('location', $popup_id);
        return is_array($location) ? $location : array();
    }

    return array(
        'location_sitewide' => get_post_meta($popup_id, 'location_location_sitewide', true),
        'location_pages_selected' => get_post_meta($popup_id, 'location_location_pages_selected', true),
        'location_pages_excluded' => get_post_meta($popup_id, 'location_location_pages_excluded', true),
    );
}

////////////////////////////////////////////////////////////
// Normalize ACF page IDs and Post Objects into unique IDs //
////////////////////////////////////////////////////////////
function mysite_normalize_popup_page_ids($pages) {
    $pages = is_array($pages) ? $pages : array($pages);
    $ids = array();

    foreach ($pages as $page) {
        $id = $page instanceof WP_Post ? (int) $page->ID : (is_numeric($page) ? (int) $page : 0);
        if ($id > 0) {
            $ids[] = $id;
        }
    }

    return array_values(array_unique($ids));
}

////////////////////////////////////////////////////////////
// Match popup location settings against the current page //
////////////////////////////////////////////////////////////
function mysite_popup_matches_location($popup_id) {
    $location = mysite_get_popup_location($popup_id);
    $sitewide = !empty($location['location_sitewide']);
    $pages = $sitewide
        ? ($location['location_pages_excluded'] ?? array())
        : ($location['location_pages_selected'] ?? array());
    $page_ids = mysite_normalize_popup_page_ids($pages);
    // Archive and taxonomy IDs must not match post/page IDs.
    $current_id = is_singular() ? (int) get_queried_object_id() : 0;
    $matches = $current_id > 0 && in_array($current_id, $page_ids, true);

    return $sitewide ? !$matches : $matches;
}

////////////////////////////////////////////////////////////
// Query published popups in their existing display order //
////////////////////////////////////////////////////////////
function mysite_get_popup_ids() {
    return get_posts(array(
        'post_type' => 'popups',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'orderby' => array('menu_order' => 'ASC', 'date' => 'DESC'),
        'fields' => 'ids',
        'no_found_rows' => true,
    ));
}

////////////////////////////////////////////////////////////
// Validate administrator-only links for a single popup preview //
////////////////////////////////////////////////////////////
function mysite_get_popup_preview_id() {
    $id = isset($_GET['loop_popup_preview']) && is_scalar($_GET['loop_popup_preview'])
        ? absint($_GET['loop_popup_preview']) : 0;
    $nonce = isset($_GET['_wpnonce']) && is_string($_GET['_wpnonce'])
        ? wp_unslash($_GET['_wpnonce']) : '';
    return $id && is_user_logged_in() && current_user_can('manage_options')
        && current_user_can('edit_post', $id) && 'popups' === get_post_type($id)
        && !in_array(get_post_status($id), array('trash', 'auto-draft'), true)
        && wp_verify_nonce($nonce, 'loop_popup_preview_' . $id) ? $id : 0;
}

////////////////////////////////////////////////////////////
// Require publication, activation, and location outside preview //
////////////////////////////////////////////////////////////
function mysite_popup_can_display($popup_id) {
    if (mysite_get_popup_preview_id() === (int) $popup_id) {
        return true;
    }
    return 'popups' === get_post_type($popup_id)
        && 'publish' === get_post_status($popup_id)
        && (bool) mysite_get_popup_field('activate_popup', $popup_id)
        && mysite_popup_matches_location($popup_id);
}

////////////////////////////////////////////////////////////
// Collect eligible popups outside admin and builder mode //
////////////////////////////////////////////////////////////
function mysite_get_displayable_popup_ids() {
    if (is_admin() || is_feed() || mysite_is_beaver_builder_editing()
        || !is_callable(array('FLBuilder', 'render_content_by_id'))) {
        return array();
    }

    if (isset($_GET['loop_popup_preview'])) {
        $preview_id = mysite_get_popup_preview_id();
        return $preview_id ? array($preview_id) : array();
    }
    return array_values(array_filter(mysite_get_popup_ids(), 'mysite_popup_can_display'));
}

////////////////////////////////////////////////////////////
// Protect preview pages and prevent caching or search indexing //
////////////////////////////////////////////////////////////
function mysite_protect_popup_preview() {
    if (!isset($_GET['loop_popup_preview'])) {
        return;
    }
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    nocache_headers();
    header('X-Robots-Tag: noindex, nofollow', true);
    if (!mysite_get_popup_preview_id()) {
        wp_die('This popup preview requires a valid link and an administrator account.', 'Popup preview', array('response' => 403));
    }
    if (!is_callable(array('FLBuilder', 'render_content_by_id'))) {
        wp_die('Activate Beaver Builder to preview this popup.', 'Popup preview', array('response' => 503));
    }
    status_header(200);
    // Prevent canonical redirects from dropping the signed preview parameters.
    remove_action('template_redirect', 'redirect_canonical');
}

////////////////////////////////////////////////////////////
// Use a dedicated component template for authorized popup previews //
////////////////////////////////////////////////////////////
function mysite_popup_preview_template($template) {
    return mysite_get_popup_preview_id() ? __DIR__ . '/preview-popups.php' : $template;
}

////////////////////////////////////////////////////////////
// Add a private Preview popup link to each popup edit screen //
////////////////////////////////////////////////////////////
function mysite_popup_preview_button($post) {
    if (!$post || 'popups' !== $post->post_type || !current_user_can('manage_options')
        || !current_user_can('edit_post', $post->ID)
        || in_array($post->post_status, array('trash', 'auto-draft'), true)) {
        return;
    }
    $url = wp_nonce_url(add_query_arg('loop_popup_preview', $post->ID, home_url('/')), 'loop_popup_preview_' . $post->ID);
    echo '<div class="misc-pub-section"><a class="button" target="_blank" rel="noopener" href="' . esc_url($url) . '">Preview popup</a><p class="description">Save your changes first. Opens this popup even when disabled.</p></div>';
}

////////////////////////////////////////////////////////////
// Load popup and Builder assets before the page head //
////////////////////////////////////////////////////////////
function mysite_enqueue_popup_assets() {
    $popup_ids = mysite_get_displayable_popup_ids();
    if (!$popup_ids && !is_singular('popups')) {
        return;
    }

    $base_path = get_stylesheet_directory() . '/components/popups/';
    $base_url = get_stylesheet_directory_uri() . '/components/popups/';
    wp_enqueue_style('popups', $base_url . 'popups.css', array(), (string) filemtime($base_path . 'popups.css'));

    ////////////////////////////////////////////////////////////
    // Load single Popup styles even when no modal is eligible //
    ////////////////////////////////////////////////////////////
    if (!$popup_ids) {
        return;
    }
    wp_enqueue_script('popups', $base_url . 'popups.js', array(), (string) filemtime($base_path . 'popups.js'), true);

    if (is_callable(array('FLBuilder', 'enqueue_layout_styles_scripts_by_id'))) {
        foreach ($popup_ids as $popup_id) {
            FLBuilder::enqueue_layout_styles_scripts_by_id($popup_id);
        }
    }
}

////////////////////////////////////////////////////////////
// Render eligible dialogs once for automatic or shortcode output //
////////////////////////////////////////////////////////////
function render_popup_modal() {
    static $rendered = false;
    if ($rendered) {
        return '';
    }
    $popup_ids = mysite_get_displayable_popup_ids();
    if (!$popup_ids) {
        return '';
    }
    // Prevent duplicate IDs and recursion inside Beaver Builder layouts.
    $rendered = true;
    ob_start();

    foreach ($popup_ids as $popup_id) {
        if (!mysite_popup_can_display($popup_id)) {
            continue;
        }

        $version = get_post_modified_time('U', true, $popup_id);
        $cookie_name = 'site_announcement_' . $popup_id . '_' . $version;
        $duration = filter_var(mysite_get_popup_field('duration', $popup_id), FILTER_VALIDATE_INT);
        $duration = $duration !== false && $duration > 0 ? $duration : 30;
        $delay = mysite_get_popup_field('delay', $popup_id);
        $delay = is_numeric($delay) && is_finite((float) $delay)
            ? (int) min(2147483647, max(0, (float) $delay * 1000)) : 0;
        $is_preview = mysite_get_popup_preview_id() === (int) $popup_id;
        $delay = $is_preview ? 0 : $delay;
        $title = get_the_title($popup_id);
        ?>
        <dialog
            id="site-announcement-<?php echo esc_attr($popup_id); ?>"
            class="site-announcement-dialog"
            data-announcement-modal
            data-popup-preview="<?php echo $is_preview ? 'true' : 'false'; ?>"
            data-cookie-name="<?php echo esc_attr($cookie_name); ?>"
            data-cookie-days="<?php echo esc_attr($duration); ?>"
            data-open-delay="<?php echo esc_attr($delay); ?>"
            aria-label="<?php echo esc_attr($title !== '' ? $title : 'Announcement'); ?>"
        >
            <div class="site-announcement__content">
                <button type="button" class="hidefocus" data-announcement-dismiss aria-label="Close announcement">&times;</button>
                <button type="button" class="site-announcement-default-accept" data-announcement-accept>Accept</button>
                <?php FLBuilder::render_content_by_id($popup_id, 'div', array()); ?>
            </div>
        </dialog>
        <?php
    }

    return ob_get_clean();
}

////////////////////////////////////////////////////////////
// Output popup dialogs automatically before footer scripts //
////////////////////////////////////////////////////////////
function mysite_render_popup_footer() {
    echo render_popup_modal();
}

////////////////////////////////////////////////////////////
// Add Status and Location after Title in the Popups list //
////////////////////////////////////////////////////////////
function mysite_popup_admin_columns($columns) {
    unset($columns['activate_popup'], $columns['popup_location']);
    $new_columns = array();
    foreach ($columns as $key => $label) {
        $new_columns[$key] = $label;
        if ('title' === $key) {
            $new_columns['activate_popup'] = 'Status';
            $new_columns['popup_location'] = 'Location';
        }
    }
    return $new_columns;
}

////////////////////////////////////////////////////////////
// Display activation, selected pages, and excluded pages //
////////////////////////////////////////////////////////////
function mysite_popup_admin_column_content($column, $post_id) {
    if ('activate_popup' === $column) {
        echo mysite_get_popup_field('activate_popup', $post_id)
            ? '<span style="color:green"><strong>Enabled</strong></span>'
            : '<span style="color:gray">Disabled</span>';

        return;
    }
    if ('popup_location' !== $column) {
        return;
    }

    $location = mysite_get_popup_location($post_id);
    $sitewide = !empty($location['location_sitewide']);
    $pages = $sitewide
        ? ($location['location_pages_excluded'] ?? array())
        : ($location['location_pages_selected'] ?? array());
    $titles = array();
    foreach (mysite_normalize_popup_page_ids($pages) as $page_id) {
        if (get_post($page_id)) {
            $title = get_the_title($page_id);
            $titles[] = $title !== '' ? $title : '(no title)';
        }
    }

    if ($sitewide) {
        echo 'Sitewide';
        if ($titles) {
            echo '<br><span class="description">Excluded: ' . esc_html(implode(', ', $titles)) . '</span>';
        }
        return;
    }
    echo $titles ? esc_html(implode(', ', $titles)) : '&mdash;';
}

////////////////////////////////////////////////////////////
// Connect popup registration, assets, shortcode, and columns //
////////////////////////////////////////////////////////////
add_action('init', 'cpt_register_popups');
add_filter('fl_builder_post_types', 'mysite_enable_popup_beaver_builder');
add_action('admin_init', 'mysite_install_popup_acf_fields');
add_filter('single_template', 'mysite_popup_single_template');
add_action('template_redirect', 'mysite_protect_popup_preview', 0);
add_filter('template_include', 'mysite_popup_preview_template', 99);
add_action('post_submitbox_misc_actions', 'mysite_popup_preview_button');
add_action('wp_enqueue_scripts', 'mysite_enqueue_popup_assets', 20);
add_action('wp_footer', 'mysite_render_popup_footer', 5);
add_shortcode('render_popup_modal', 'render_popup_modal');
add_filter('manage_popups_posts_columns', 'mysite_popup_admin_columns');
add_action('manage_popups_posts_custom_column', 'mysite_popup_admin_column_content', 10, 2);
