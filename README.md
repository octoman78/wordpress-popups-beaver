////////////////////////////////////////////////////////////
// Popup component installation, behavior, and maintenance //
////////////////////////////////////////////////////////////

FILES
- popups.php: CPT, publication/activation/location rules, assets, shortcode,
  and Status/Location admin columns.
- single-popups.php: single-entry layout, loaded from this component folder.
- popups.js: the only popup controller; displays eligible dialogs in sequence.
- popups.css: dialog styles, animations, and reduced-motion support.
- popups-queue.js: retired compatibility placeholder; do not enqueue it.
- popups-acf-export.json: bundled field definitions for automatic ACF installation.

HOW TO INSTALL

    1. Copy the "popups" folder into the active theme's /components folder.
       The resulting path must be /components/popups/popups.php. Include
       single-popups.php in this same folder; no template in the theme root
       is needed. The component selects it through the single_template filter.

    2. In functions.php, include the component once:

    ////////////////////////////////////////////////////////////
    // Load the Popup component and its registered asset hooks //
    ////////////////////////////////////////////////////////////
    include_once __DIR__ . '/components/popups/popups.php';



    ACF fields install automatically on the first administrator dashboard visit
    after this component and ACF are active. Keep popups-acf-export.json in the
    component folder. The "Popups" group remains editable under ACF > Field Groups.
    An existing group with the bundled group key is preserved. Installation runs
    once per site; later JSON changes do not overwrite your field customizations.
    If you intentionally delete the installed group, restore it with a manual
    JSON import. ACF and Beaver Builder must be installed and activated.

    Beaver Builder support for the Popups post type is enabled automatically
    through the fl_builder_post_types filter. No manual settings step is needed.
    Beaver Builder must still be installed and activated.

    Popups render automatically through wp_footer, before footer scripts.
    Keep the theme's normal wp_footer() call before </body>; no manual popup
    shortcode call in footer.php is required.

    Keep single-popups.php together with popups.php. It will be automatically 
    loaded for the single popup individual pages.
    


DISPLAY RULES
- A popup must have WordPress status Published AND Activate Popup enabled.
- Sitewide on: show everywhere except Location > Excluded Pages.
- Sitewide off: show only on Location > Selected Pages; no selection shows nowhere.
- Selected/excluded pages match exact post/page IDs, not descendants or archives.
- All eligible popups appear sequentially in menu_order ASC, date DESC order.
- Delay is seconds, measured when the preceding popup closes (or from startup
  for the first popup). Empty/invalid/negative values become zero delay.
- Duration is positive whole days; empty/invalid/nonpositive values use 30 days.
- Close button and Accept set separate dismissal/acceptance cookies.
- Escape, backdrop clicks, and modal-bypass controls close without writing cookies.
- Updating a popup's modified timestamp changes its cookie name, allowing it
  to appear again. Browsers may limit cookie lifetimes independently.
- The Status column shows Enabled/Disabled.
- Publication status is
  shown by WordPress next to the title.

////////////////////////////////////////////////////////////
// Preview a saved popup through a private administrator link //
////////////////////////////////////////////////////////////
PREVIEW POPUP
Save/update the popup, then use Preview popup in its Publish box. The signed
link opens only that popup, including disabled entries and saved drafts.
Only logged-in administrators with edit permission can use the link.
Preview bypasses activation, location, delay, and dismissal cookies.
The retired Preview Mode switch is not included in the bundled fields.

////////////////////////////////////////////////////////////
// Add acceptance and temporary bypass buttons in Beaver Builder //
////////////////////////////////////////////////////////////
BUTTON CLASSES
Open the button module's Advanced tab, find the CSS Class field in the
HTML Element section, and enter one of these classes without a leading dot.
Save the module and publish the popup layout.

modal-accept
- Adds data-announcement-accept to the clickable button or link.
- Closes the popup and saves its acceptance cookie for the ACF Duration
  (days). This hides it for that visitor's browser until the cookie expires.
- Does not disable the popup for other visitors. Editing the popup changes
  its versioned cookie name and may make it appear again sooner.

modal-bypass
- Adds data-announcement-bypass to the clickable button or link.
- Acts like Escape: closes this popup without writing an acceptance or
  dismissal cookie, then continues to the next eligible popup in the queue.
- The popup can appear again on a subsequent page load if still eligible.

Both classes work directly on a button/link or on its Beaver Builder module
wrapper; the script applies the attribute to the clickable elements inside.
Buttons added after initialization are recognized when clicked, too.
Link destinations and normal button actions are preserved. For a close-only
control, use a native button with type="button" rather than a navigation link.
Use one action class per button. If both apply, modal-bypass takes precedence
and no cookie is written. The existing X close button still saves a dismissal
cookie; it does not behave like modal-bypass.

DEPLOYMENT AND CHECKS
Deploy the component files with the functions.php include. Make sure you 
"save permalinks" right after the new "popups" CPT is active and working. 
Clear WP Engine/page/CDN caches after changing popup publication, activation,
location, or layout: cached pages may contain old dialog HTML. 

Check a normal page, an excluded page, and a selected page; verify drafts and
disabled popups never render. Test with a fresh browser session if previous
acceptance/dismissal cookies are hiding popups. Check two eligible popups,
close/Escape/backdrop, keyboard focus, scrolling, mobile overflow, and reduced
motion. The ACF export retains existing field keys and settings.
