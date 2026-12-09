<?php

defined('ABSPATH') || exit;

////////////////////////////////////////////////////////////
// Render the private preview page with normal theme assets //
////////////////////////////////////////////////////////////
if (!mysite_get_popup_preview_id()) {
    wp_die('This popup preview is unavailable.', 'Popup preview', array('response' => 403));
}
get_header();
?>
<main class="fl-content-full container">
    <h1>Popup preview</h1>
    <p><?php echo esc_html(get_the_title(mysite_get_popup_preview_id())); ?></p>
    <p>Reload this page to open the popup again. Preview uses your saved changes.</p>
</main>
<?php get_footer(); ?>
