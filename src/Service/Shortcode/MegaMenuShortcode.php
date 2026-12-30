<?php

namespace Bvi\Plugin\MegaMenu\Service\Shortcode;

use Bvi\Plugin\MegaMenu\Blocks\Menus\Helper;
use Bvi\Plugin\MegaMenu\Blocks\Menus\Renderer;
use Bvi\Plugin\MegaMenu\Blocks\Menus\Walker;

/**
 * [mega_menu] shortcode for classic theme support.
 *
 * Kept for sites that still use `[mega_menu menu="some-slug"]` in template
 * files or post content. The FSE/block replacement is `bvi/mega-menu` with a
 * `menuSlug` attribute.
 *
 * Accepted attributes:
 *   menu                       — classic menu slug or numeric id.
 *   theme_location             — registered theme location; its assigned menu is used when `menu` is empty.
 *   ajax                       — parent menu item id; renders only that item's dropdown panel.
 *   mobile_mode                — 'none', 'dropdown', or 'popup'.
 *   mobile_breakpoint          — px width below which the mobile menu engages.
 *   dropdown_trigger           — 'hover' or 'click'.
 *   dropdown_panel_alignment   — 'left', 'center', or 'right'.
 *   mobile_dropdown_alignment  — 'left', 'right', or 'viewport'.
 *
 * @package bvi-mega-menu
 */
class MegaMenuShortcode
{
    public function __construct()
    {
        add_shortcode('mega_menu', [$this, 'render']);
    }

    /**
     * Render the mega menu shortcode.
     *
     * @param array $atts Shortcode attributes.
     * @return string Rendered HTML.
     */
    public function render($atts = []): string
    {
        $atts = (array) $atts;

        $args = (object) shortcode_atts(
            [
                'menu' => '',
                'theme_location' => '',
                'ajax' => 0,
                'before' => '',
                'after' => '',
                'link_before' => '',
                'link_after' => '',
                'mobile_mode' => 'none',
                'mobile_breakpoint' => 960,
                'dropdown_trigger' => 'hover',
                'close_delay' => 300,
                'dropdown_span_parent' => false,
                'dropdown_panel_alignment' => 'left',
                'mobile_dropdown_alignment' => 'viewport',
                'mobile_levels' => 1,
            ],
            $atts,
            'mega_menu',
        );

        $menu_slug = (string) $args->menu;
        $theme_location = (string) $args->theme_location;

        // nothing to show without a menu or a theme location to read one from
        if ($menu_slug === '' && $theme_location === '') {
            return '';
        }

        $menu_object = Helper::resolve_classic_menu($menu_slug, $theme_location);
        if ($menu_object === null) {
            // an unassigned theme location is a normal state; a named menu that is missing is a mistake
            return $menu_slug === '' ? '' : '<!-- [mega_menu] could not find menu "' . esc_html($menu_slug) . '". -->';
        }

        $menu_items = wp_get_nav_menu_items($menu_object->term_id);
        if (empty($menu_items) || is_wp_error($menu_items)) {
            return '';
        }

        // adapt classic menu items to the walker's expected shape
        $menu_items = Helper::prepare_classic_menu_items($menu_items);

        // an ajax request asks for the dropdown panel of a single parent item
        $ajax_parent_id = absint($args->ajax);
        if ($ajax_parent_id > 0) {
            return self::render_panel(Helper::get_descendant_items($menu_items, $ajax_parent_id), $args);
        }

        $id_name = 'mega-menu-' . sanitize_key($menu_object->slug) . '-' . wp_rand(1, 10000);

        // Plugin settings drive the instant-dropdown behaviour.
        $options = defined('BVI_PLUGIN_MEGAMENU_NAMESPACE')
            ? (array) get_option(BVI_PLUGIN_MEGAMENU_NAMESPACE . '_general_database_settings', [])
            : [];
        $args->instant_dropdown = !empty($options['dropdown_val']);

        $html = Renderer::render($id_name, $menu_items, 0, $args);
        $mobile_override = (string) ($options['mobile_override_val'] ?? '');

        if ($mobile_override !== '' && $mobile_override !== '1') {
            $override_menu =
                strpos($mobile_override, 'classic:') === 0
                    ? substr($mobile_override, strlen('classic:'))
                    : $mobile_override;

            $resolved = ctype_digit($override_menu)
                ? wp_get_nav_menu_object((int) $override_menu)
                : wp_get_nav_menu_object($override_menu);

            if (!empty($resolved) && !is_wp_error($resolved)) {
                $mobile_html = wp_nav_menu([
                    'menu' => $resolved->term_id,
                    'menu_class' => 'bvi-mega-menu-custom-mobile-menu',
                    'container' => '',
                    'echo' => false,
                    'fallback_cb' => '__return_empty_string',
                ]);
                if (is_string($mobile_html)) {
                    $html .= $mobile_html;
                }
            }
        }

        return $html;
    }

    /**
     * Render a set of items as a standalone dropdown panel.
     *
     * @since 5.0.1
     *
     * @param array  $menu_items Prepared menu items, re-rooted at the top level.
     * @param object $args       Walker display options.
     * @return string The panel markup, or an empty string when there are no items.
     */
    private static function render_panel(array $menu_items, object $args): string
    {
        if (empty($menu_items)) {
            return '';
        }

        $walker = new Walker();
        $items_html = $walker->walk($menu_items, 0, $args);

        // same wrapper Walker::start_lvl() and Walker::end_lvl() emit around nested items
        return '<div class="bvi-mega-panel"><ul class="bvi-mega-menu-sub-list">' . $items_html . '</ul></div>';
    }
}
