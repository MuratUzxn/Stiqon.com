<?php
/**
 * The theme draws its product views with the plugin "Stiqon Shop-Funktionen".
 * Without it, pages still render – without the views – and the administration
 * says what is missing.
 */

defined('ABSPATH') || exit;

/**
 * Stand-ins for the plugin's functions, defined only while a page of the shop is
 * being rendered. In the administration they must not exist: activating the
 * plugin there loads the real functions in the same request.
 */
add_action('template_redirect', function (): void {
    // Each on its own: theme and plugin are updated separately, and an older plugin
    // lacks what a newer theme calls – stiqon_mockup() came long after stiqon_sticker().
    if (! function_exists('stiqon_sticker')) {
        function stiqon_sticker(array $spec = [], string $class = ''): string
        {
            return '';
        }
    }

    if (! function_exists('stiqon_flyer')) {
        function stiqon_flyer(array $spec = [], string $class = ''): string
        {
            return '';
        }
    }

    if (! function_exists('stiqon_mockup')) {
        function stiqon_mockup(string $type, array $spec = [], string $class = ''): string
        {
            return '';
        }
    }

    if (! function_exists('stiqon_stage')) {
        function stiqon_stage(string $content, string $tone = 'mist', string $class = '', string $ratio = 'square'): string
        {
            return '';
        }
    }

    if (! function_exists('stiqon_product_view')) {
        function stiqon_product_view(WC_Product $product, array $chosen = [], array $options = []): string
        {
            return '';
        }
    }

    if (! function_exists('stiqon_product_views')) {
        function stiqon_product_views(WC_Product $product, bool $ticked = false): array
        {
            return ['key' => null, 'views' => []];
        }
    }

    if (! function_exists('stiqon_product_choice')) {
        function stiqon_product_choice(WC_Product $product): array
        {
            return ['chosen' => [], 'variation' => null, 'offered' => null];
        }
    }

    if (! function_exists('stiqon_gallery')) {
        function stiqon_gallery(string $category): array
        {
            return ['products' => [], 'axis' => null, 'cards' => [], 'examples' => false, 'selection' => ['produkt' => null, 'option' => null]];
        }
    }

    if (! function_exists('stiqon_area_count')) {
        function stiqon_area_count(string $category): int
        {
            return 0;
        }
    }

    if (! function_exists('stiqon_products_beside')) {
        function stiqon_products_beside(WC_Product $product, string $category, int $limit = 4): array
        {
            return [];
        }
    }

    if (! function_exists('stiqon_search')) {
        function stiqon_search(string $query, int $limit = 48): array
        {
            return ['query' => $query, 'total' => 0, 'areas' => [], 'cards' => []];
        }
    }

    if (! function_exists('stiqon_search_index_url')) {
        function stiqon_search_index_url(): string
        {
            return '';
        }
    }

    if (! function_exists('stiqon_references')) {
        function stiqon_references(int $limit = -1): array
        {
            return [];
        }
    }

    if (! function_exists('stiqon_references_url')) {
        function stiqon_references_url(): ?string
        {
            return null;
        }
    }

    if (! function_exists('stiqon_designs')) {
        function stiqon_designs(): array
        {
            return ['media' => [], 'occasions' => [], 'selection' => ['werbemittel' => null, 'anlass' => null], 'designs' => [], 'any' => false, 'examples' => false];
        }
    }

    if (! function_exists('stiqon_designs_url')) {
        function stiqon_designs_url(array $filters = []): string
        {
            return home_url('/design/');
        }
    }

    if (! function_exists('stiqon_design')) {
        function stiqon_design(WP_Post $post, int $beside = 3): array
        {
            return ['design' => ['id' => $post->ID, 'title' => get_the_title($post), 'url' => (string) get_permalink($post), 'image' => 0, 'text' => '', 'medium' => null, 'media' => [], 'occasion' => null, 'example' => false], 'beside' => []];
        }
    }
}, 0);

add_action('admin_notices', function (): void {
    if (function_exists('stiqon_sticker')) {
        return;
    }

    echo '<div class="notice notice-error"><p>Das Theme „Stiqon“ braucht das Plugin „Stiqon Shop-Funktionen“. Bitte aktivieren Sie es unter Plugins.</p></div>';
});
