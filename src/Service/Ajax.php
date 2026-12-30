<?php

namespace Bvi\Plugin\MegaMenu\Service;

use Bvi\Plugin\MegaMenu\Service\Shortcode\MegaMenuShortcode;

/**
 * Handles AJAX requests for mega menu dropdown content.
 *
 * Registers a custom rewrite rule so dropdowns can be loaded via
 * /ajax_mega_menu/{theme_location}/{parent_id}.
 *
 * @package bvi-mega-menu
 */
class Ajax
{
    /** @var array<int, string> Shortcode attributes a request may set through the query string. */
    private const QUERY_ATTRIBUTES = [
        'mobile_mode',
        'mobile_breakpoint',
        'dropdown_trigger',
        'close_delay',
        'dropdown_span_parent',
        'dropdown_panel_alignment',
        'mobile_dropdown_alignment',
        'mobile_levels',
    ];

    public function __construct()
    {
        add_filter('rewrite_rules_array', [$this, 'add_rewrite_rules']);
        add_action('parse_request', [$this, 'handle_request']);
    }

    /**
     * Add the AJAX rewrite rule.
     *
     * @param array $rules Existing rewrite rules.
     * @return array Modified rewrite rules.
     */
    public function add_rewrite_rules(array $rules): array
    {
        $new_rules = [
            '^ajax_mega_menu/([^/]+)/([0-9]+)' =>
                'index.php?mega_menu_ajax=true&theme_location=$matches[1]&parent=$matches[2]',
        ];

        return array_merge($new_rules, $rules);
    }

    /**
     * Handle an AJAX mega menu request.
     *
     * @param \WP $wp The WordPress environment instance.
     * @return void
     */
    public function handle_request(\WP $wp): void
    {
        parse_str($wp->matched_query ?? '', $query);

        if (!isset($query['mega_menu_ajax']) || $query['mega_menu_ajax'] !== 'true') {
            return;
        }

        if (empty($query['theme_location']) && empty($query['parent'])) {
            status_header(400);
            echo 'Error: bad request.';
            die();
        }

        $charset = get_bloginfo('charset');
        header('Content-Type: text/html; charset=' . $charset);
        header('Expires: ' . gmdate(DATE_RFC1123, strtotime('+1 hour')));
        header('Cache-Control: public, must-revalidate, proxy-revalidate');
        header('Pragma: public');

        $shortcode = new MegaMenuShortcode();

        // the first url segment is a theme location, or a menu slug when no location matches it
        $menu_source = sanitize_text_field(rawurldecode((string) ($query['theme_location'] ?? '')));
        $source_key = array_key_exists($menu_source, get_nav_menu_locations()) ? 'theme_location' : 'menu';

        // only display options may come from the query string; the markup attributes
        // (before, after, link_before, link_after) are output unescaped and stay shortcode-only
        $atts = [];
        foreach (self::QUERY_ATTRIBUTES as $attribute) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public, read-only request
            if (isset($_GET[$attribute]) && is_scalar($_GET[$attribute])) {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public, read-only request
                $atts[$attribute] = sanitize_text_field(wp_unslash((string) $_GET[$attribute]));
            }
        }

        $atts[$source_key] = $menu_source;
        $atts['ajax'] = absint($query['parent'] ?? 0);

        // render() returns the plugin's own menu markup, escaped as it is built.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted plugin-generated markup
        echo $shortcode->render($atts);

        die();
    }
}
