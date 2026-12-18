<?php
/**
 * Functions the theme's templates call. They return markup that is ready to print.
 */

use Stiqon\Shop\Catalog\Choice;
use Stiqon\Shop\Catalog\Gallery;
use Stiqon\Shop\Catalog\ProductView;
use Stiqon\Shop\Content\Designs;
use Stiqon\Shop\Content\References;
use Stiqon\Shop\Mockup\Flyer;
use Stiqon\Shop\Mockup\Kinds;
use Stiqon\Shop\Mockup\Stage;
use Stiqon\Shop\Mockup\Sticker;
use Stiqon\Shop\Plugin;
use Stiqon\Shop\Search\Index;

defined('ABSPATH') || exit;

/**
 * A sticker as inline SVG.
 *
 * @param  array{shape?: string, material?: string, finish?: string, motif?: string, peel?: bool, label?: ?string}  $spec
 * @param  string  $class  extra classes; a width class replaces the full-width default
 */
function stiqon_sticker(array $spec = [], string $class = ''): string
{
    return stiqon_shop_render(static fn (): string => Sticker::fromArray($spec)->render($class));
}

/**
 * A flyer as inline SVG.
 *
 * @param  array{format?: string, motif?: string, stack?: bool, heavy?: bool, gloss?: bool, label?: ?string}  $spec
 * @param  string  $class  extra classes; a width class replaces the full-width default
 */
function stiqon_flyer(array $spec = [], string $class = ''): string
{
    return stiqon_shop_render(static fn (): string => Flyer::fromArray($spec)->render($class));
}

/**
 * Any kind of product the shop draws, as inline SVG: "sticker", "flyer",
 * "card", "mug" … (see Mockup\Kinds). An unknown kind is treated like an
 * unknown shape: in development the page stops, on a live shop the drawing is
 * left out.
 *
 * @param  array<string, mixed>  $spec  what the kind understands (see Mockup\Kind::keys()), and "label" for screen readers
 * @param  string  $class  extra classes; a width class replaces the full-width default
 */
function stiqon_mockup(string $type, array $spec = [], string $class = ''): string
{
    return stiqon_shop_render(static fn (): string => Kinds::draw($type, $spec, $class));
}

/**
 * A product of the shop as inline SVG, with a choice of its options – drawn as
 * whatever kind of product it is. Empty when nothing says what kind that is.
 *
 * @param  array<string, string>  $chosen  attribute => chosen value, as in a request ("attribute_pa_material" => "kraftpapier")
 * @param  array{class?: string, label?: string, peel?: bool, stack?: bool}  $options  "label" names the drawing for screen readers
 */
function stiqon_product_view(WC_Product $product, array $chosen = [], array $options = []): string
{
    $resolved = ProductView::resolve($product, $chosen);

    if ($resolved === null) {
        return '';
    }

    $spec = array_intersect_key($options, ['peel' => true, 'stack' => true]) + $resolved['spec'];
    // Named after the product: a variation's own name may repeat its options.
    $spec['label'] = $options['label'] ?? implode(', ', array_filter([$resolved['name'], $resolved['options'][0] ?? null]));

    return stiqon_mockup($resolved['type'], $spec, $options['class'] ?? '');
}

/**
 * A product drawn once for each value of the option a visitor can see in the
 * drawing (a sticker on each material), for a product page that switches
 * between them. A product that always looks the same comes back as one view.
 *
 * The shop draws the values that can be bought. With $ticked, every value set
 * on the product is drawn – for its editor, where variations may not exist yet.
 *
 * @return array{key: ?string, views: list<array{value: string, name: string, html: string}>}  "key" names the option as in a request ("attribute_pa_material")
 */
function stiqon_product_views(WC_Product $product, bool $ticked = false): array
{
    $visible = ProductView::visible($product, $ticked);

    if ($visible === null) {
        return ['key' => null, 'views' => [['value' => '', 'name' => '', 'html' => stiqon_product_view($product)]]];
    }

    $key = 'attribute_'.$visible['key'];
    $views = [];

    foreach ($visible['options'] as $option) {
        $views[] = [
            'value' => $option['slug'],
            'name' => $option['name'],
            'html' => stiqon_product_view($product, [$key => $option['slug']], ['label' => $product->get_name().', '.$option['name']]),
        ];
    }

    return ['key' => $key, 'views' => $views];
}

/**
 * Which options of a product the current request chooses – always a complete
 * choice, see Catalog\Choice – the variation that makes, and what the product
 * offers per option ("pa_material" => values that can be bought).
 *
 * @return array{chosen: array<string, string>, variation: ?WC_Product_Variation, offered: array<string, list<string>>}
 */
function stiqon_product_choice(WC_Product $product): array
{
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- options of a public page; values are only compared with what the product offers.
    $chosen = Choice::of($product, wp_unslash($_REQUEST));

    return ['chosen' => $chosen, 'variation' => Choice::variation($product, $chosen), 'offered' => Choice::offered($product)];
}

/**
 * The cards of an area of the shop ("sticker", "visitenkarten" …), with what its filters
 * offer and which of them the current request asks for. See Catalog\Gallery.
 *
 * @return array{products: list<array{slug: string, name: string}>, axis: ?array, cards: list<array>, selection: array{produkt: ?string, option: ?string}}
 */
function stiqon_gallery(string $category): array
{
    $gallery = Gallery::of($category);

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filters of a public page; values are only compared with known ones.
    return $gallery + ['selection' => Gallery::selection($gallery, wp_unslash($_GET))];
}

/**
 * How many products an area's page lists – those it shows, not every product
 * filed under its category (hidden ones, ones behind a password).
 */
function stiqon_area_count(string $category): int
{
    return Gallery::count($category);
}

/**
 * Other products of the same area, each as its first card – for "more of
 * these" on a product page. Cards as stiqon_gallery() returns them.
 *
 * @return list<array>
 */
function stiqon_products_beside(WC_Product $product, string $category, int $limit = 4): array
{
    return Gallery::beside($product, $category, $limit);
}

/**
 * What the shop's search finds for a query, best first: areas of the shop, and
 * cards as stiqon_gallery() returns them – a product, or a product with one of
 * its options chosen when that option was asked for. See Search\Index.
 *
 * @return array{query: string, total: int, areas: list<array{name: string, note: string, url: string}>, cards: list<array>}  "total" counts everything found, also beyond $limit
 */
function stiqon_search(string $query, int $limit = 48): array
{
    return Index::find($query, $limit);
}

/**
 * Address from which a page's script fetches what search looks through.
 */
function stiqon_search_index_url(): string
{
    return rest_url(Index::REST_NAMESPACE.Index::REST_ROUTE);
}

/**
 * The references the shop shows, in their order: work it has delivered. See
 * Content\References.
 *
 * @return list<array{id: int, title: string, text: string, image: int}>  "image": id of the photo in the media library, 0 without one
 */
function stiqon_references(int $limit = -1): array
{
    return References::all($limit);
}

/**
 * Address of the list of references – null while there is none to show, and
 * then the address does not exist either.
 */
function stiqon_references_url(): ?string
{
    return References::url();
}

/**
 * What the list of designs offers and shows: the media and occasions that have
 * a shown design within the other filter's choice (for the explore block and
 * the filters; the current ones always), which of them the
 * request asks for, the designs of this page of the list, and whether they are
 * examples of a local site. See Content\Designs.
 *
 * @return array{media: list<array{slug: string, name: string}>, occasions: list<array{slug: string, name: string}>, selection: array{werbemittel: ?string, anlass: ?string}, designs: list<array>, any: bool, examples: bool}
 */
function stiqon_designs(): array
{
    global $wp_query;

    // The list and the header both ask; the request's list is built once.
    static $designs = null;

    if ($designs !== null) {
        return $designs;
    }

    $posts = $wp_query instanceof WP_Query && $wp_query->is_post_type_archive(Designs::TYPE) ? $wp_query->posts : [];
    $posts = array_filter($posts, static fn (mixed $post): bool => $post instanceof WP_Post);

    Designs::primeImages($posts);

    $selection = Designs::selection();

    return $designs = [
        // Within the other filter's choice: no entry leads to an empty list (the explore block, unfiltered, has them all).
        'media' => Designs::offered(Designs::MEDIUM, $selection),
        'occasions' => Designs::offered(Designs::OCCASION, $selection),
        'selection' => $selection,
        'designs' => array_map([Designs::class, 'card'], array_values($posts)),
        'any' => Designs::shownIds() !== [],
        'examples' => Designs::examples(),
    ];
}

/**
 * Address of the list of designs, optionally filtered.
 *
 * @param  array{werbemittel?: ?string, anlass?: ?string}  $filters
 */
function stiqon_designs_url(array $filters = []): string
{
    return Designs::url($filters);
}

/**
 * One design, as the theme shows it, and other shown designs for the same medium.
 *
 * @return array{design: array, beside: list<array>}
 */
function stiqon_design(WP_Post $post, int $beside = 3): array
{
    return ['design' => Designs::card($post), 'beside' => Designs::beside($post->ID, $beside)];
}

/**
 * The card surface around a mockup.
 *
 * @param  string  $content  markup from stiqon_mockup(), stiqon_sticker() or stiqon_flyer()
 */
function stiqon_stage(string $content, string $tone = 'mist', string $class = '', string $ratio = 'square'): string
{
    return stiqon_shop_render(
        static fn (): string => Stage::render($content, $tone, $class, $ratio),
        // A card in the standard look still shows its content; an empty string would lose it.
        static fn (): string => Stage::render($content, class: $class),
    );
}

/**
 * Runs a renderer. A name the plugin does not know – a shape, a motif, a card
 * tone – is a mistake in a template, or data on a product that has gone stale
 * (theme and plugin are updated separately). While developing, that stops the
 * page so it is noticed. On a live shop the one view is left out, or replaced
 * by $fallback, and the reason goes to the error log.
 *
 * @param  callable(): string  $render
 * @param  (callable(): string)|null  $fallback
 */
function stiqon_shop_render(callable $render, ?callable $fallback = null): string
{
    static $reported = [];

    try {
        return $render();
    } catch (InvalidArgumentException $exception) {
        if (Plugin::strict()) {
            throw $exception;
        }

        // A gallery repeats the same mistake on every card; one line per page is enough.
        if (! isset($reported[$exception->getMessage()])) {
            $reported[$exception->getMessage()] = true;

            error_log('Stiqon Shop-Funktionen: '.$exception->getMessage());
        }

        return $fallback !== null ? $fallback() : '';
    }
}
