<?php

namespace Bvi\Plugin\MegaMenu\Service\Shortcode;

use Bvi\Plugin\MegaMenu\Blocks\RelatedLinks;

/**
 * [related_links] shortcode for classic theme support.
 *
 * Also used by the Related Links block for building related link output via
 * the static {@see self::get_custom_related_links()} helper.
 *
 * The classic shortcode delegates rendering to the `bvi/related-links` block
 * so both classic and block themes share a single code path.
 *
 * @package bvi-mega-menu
 */
class RelatedLinksShortcode
{
    public function __construct()
    {
        add_shortcode('related_links', [$this, 'render']);
    }

    /**
     * Render the related links shortcode.
     *
     * Accepts the same options as the block: `menu` (classic slug or
     * `wp_navigation:{id}`). Leaving `menu` empty falls through to the
     * block's auto-detect → default-settings resolution chain.
     *
     * @param array $atts Shortcode attributes.
     * @return string Rendered HTML.
     */
    public function render($atts = []): string
    {
        $atts = (array) $atts;

        $args = shortcode_atts(
            [
                'menu' => '',
            ],
            $atts,
            'related_links',
        );

        $block = new RelatedLinks();

        return $block->render(
            [
                'menuSlug' => (string) $args['menu'],
            ],
            '',
        );
    }

    /**
     * Get custom related links for a specific post.
     *
     * Used by the Related Links block to check for per-page overrides.
     *
     * @param int $post_id The post ID.
     * @return array Array of custom link objects, or empty array.
     */
    public static function get_custom_related_links(int $post_id): array
    {
        // rows saved by the Related Links overrides metabox are nested under the composite field id
        $saved = get_post_meta($post_id, '_' . BVI_PLUGIN_MEGAMENU_NAMESPACE . '_related_links_links', true);
        $items = self::build_custom_link_items($post_id, is_array($saved) ? $saved['link_items'] ?? [] : []);

        // pages that have no metabox rows keep the flat list stored before the 5.0 rewrite
        return $items ?: self::build_custom_link_items($post_id, get_post_meta($post_id, '_bvi_related_links', true));
    }

    /**
     * Convert stored title/URL rows into related link item objects.
     *
     * @since 5.0.1
     *
     * @param int   $post_id      The post ID the rows belong to.
     * @param mixed $custom_links Stored rows, each with title, url, and an optional target.
     * @return array Array of custom link objects, or empty array.
     */
    private static function build_custom_link_items(int $post_id, $custom_links): array
    {
        if (empty($custom_links) || !is_array($custom_links)) {
            return [];
        }

        $items = [];
        foreach ($custom_links as $index => $link) {
            if (!is_array($link) || (empty($link['url']) && empty($link['title']))) {
                continue;
            }

            $item = (object) [
                'ID' => $post_id . '-' . $index,
                'post_id' => 0,
                'post_title' => $link['title'] ?? '',
                'parent_id' => 0,
                'position' => $index,
                'url' => $link['url'] ?? '',
                'classes' => ['menu-item-custom'],
                'type' => 'custom',
                'object' => 'custom',
                'target' => $link['target'] ?? '',
                'attr_title' => '',
                'xfn' => '',
            ];

            $items[] = $item;
        }

        return $items;
    }
}
