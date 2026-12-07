<?php
/**
 * The colours of the shop's areas. Every area has a tint – one of the six
 * fields of colour of the look (assets/src/css/app.css) – and what belongs to
 * the area lies on it: its cards in a gallery, its product drawn large, its
 * tile on the home page. Neighbours in the navigation differ, and a tint is
 * chosen against what an area mostly shows: kraft board on blue, white cloth
 * on lilac.
 */

defined('ABSPATH') || exit;

/**
 * The tint of an area, by the name the plugin's stage knows it under
 * (Mockup\Stage::TONES). An area this list does not know – a new one – lies
 * on the neutral sand until it is given a tint here.
 */
function stiqon_area_tint(?string $slug): string
{
    return [
        'sticker' => 'butter',
        'flyer' => 'peach',
        'visitenkarten' => 'sky',
        'karten' => 'rose',
        'briefpapier' => 'mint',
        'broschueren' => 'lilac',
        'plakate' => 'butter',
        'kalender' => 'mint',
        'werbetechnik' => 'peach',
        'verpackungen' => 'sky',
        'textilien' => 'lilac',
        'werbeartikel' => 'rose',
    ][$slug ?? ''] ?? 'mist';
}

/**
 * The tint of the area a product belongs to; mist for a product of no area.
 */
function stiqon_product_tint(mixed $product): string
{
    if (! $product instanceof WC_Product || ! function_exists('wc_get_product_cat_ids')) {
        return 'mist';
    }

    // A variation (a row of the cart) has no categories of its own; they are its product's.
    if ($product instanceof WC_Product_Variation) {
        $parent = wc_get_product($product->get_parent_id());
        $product = $parent instanceof WC_Product ? $parent : $product;
    }

    return stiqon_area_tint(stiqon_product_area($product)['slug'] ?? null);
}

/**
 * The class that paints a surface in a tint, for markup the theme writes
 * itself. Written out in full: the stylesheet is built from the class names
 * found in these files, and a name put together at run time is not found.
 */
function stiqon_tint_class(string $tint): string
{
    return [
        'butter' => 'bg-butter',
        'peach' => 'bg-peach',
        'sky' => 'bg-sky',
        'mint' => 'bg-mint',
        'lilac' => 'bg-lilac',
        'rose' => 'bg-rose',
    ][$tint] ?? 'bg-mist';
}
