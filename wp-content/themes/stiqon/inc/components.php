<?php
/**
 * The theme's building blocks: class and attribute lists, icon, button, filter
 * chips (one, or a row of links) and tabs, the cards of designs, products and
 * references, section heading, motif button, logo.
 *
 * Each function returns finished markup – everything variable is escaped
 * inside – so templates print the result as it is.
 */

defined('ABSPATH') || exit;

/**
 * A class attribute value from a list: plain entries are always used,
 * "class" => condition entries only when the condition holds.
 *
 * @param  array<int|string, string|bool|null>  $classes
 */
function stiqon_classes(array $classes): string
{
    $list = [];

    foreach ($classes as $key => $value) {
        if (is_int($key)) {
            if (is_string($value) && trim($value) !== '') {
                $list[] = trim($value);
            }
        } elseif ($value) {
            $list[] = $key;
        }
    }

    return implode(' ', $list);
}

/**
 * Attributes for a tag, with a leading space. true prints the bare name,
 * false and null leave the attribute out. A name that is not a plain attribute
 * name (it may carry Alpine's colons, dots and @) is left out as well: escaping
 * a name does not stop it from starting a second attribute.
 *
 * @param  array<string, string|int|bool|null>  $attributes
 */
function stiqon_attributes(array $attributes): string
{
    $html = '';

    foreach ($attributes as $name => $value) {
        if ($value === false || $value === null || preg_match('/\A[a-zA-Z_:@][a-zA-Z0-9_:@.-]*\z/', (string) $name) !== 1) {
            continue;
        }

        $html .= ' '.esc_attr($name).($value === true ? '' : '="'.esc_attr((string) $value).'"');
    }

    return $html;
}

/**
 * An icon from a small hand-picked set, drawn on a 24 px grid with round 1.75 px strokes.
 *
 * @param  array<string, string|int|bool|null>  $attributes
 */
function stiqon_icon(string $name, string $class = '', array $attributes = []): string
{
    $paths = [
        'arrow-right' => 'M5 12h14M13 6l6 6-6 6',
        'arrow-left' => 'M19 12H5M11 6l-6 6 6 6',
        'arrow-up-right' => 'M7 17 17 7M8 7h9v9',
        'upload' => 'M12 16V4M7 9l5-5 5 5M5 20h14',
        'image' => 'M4 5h16v14H4zM4 16l4.5-4.5 3.5 3.5 3-3 5 5M9 9.5h.01',
        'check' => 'M5 12.5l4.5 4.5L19 7.5',
        'menu' => 'M4 7h16M4 12h16M4 17h16',
        'x' => 'M6 6l12 12M18 6 6 18',
        'chevron-left' => 'M15 6l-6 6 6 6',
        'chevron-right' => 'M9 6l6 6-6 6',
        'chevron-down' => 'M6 9l6 6 6-6',
        'plus' => 'M12 5v14M5 12h14',
        'search' => 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-4.05-4.05',
        'bag' => 'M6 8h12l1 12H5L6 8zM9 8V7a3 3 0 0 1 6 0v1',
        'user' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4.5 20a7.5 7.5 0 0 1 15 0',
    ];

    if (! isset($paths[$name])) {
        return '';
    }

    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"'
        .' aria-hidden="true" focusable="false" class="'.esc_attr(stiqon_classes(['size-5 shrink-0', $class])).'"'
        .stiqon_attributes($attributes).'><path d="'.esc_attr($paths[$name]).'" /></svg>';
}

/**
 * A pill button, or a link that looks like one when "href" is given.
 *
 * @param  string  $content  inner markup: escaped text, optionally with an icon
 * @param  array{variant?: string, size?: string, href?: ?string, type?: string, class?: string, attributes?: array<string, string|int|bool|null>}  $options  variant: primary, strong, secondary, quiet, on-night, on-night-secondary; size: md (44 px) or sm (36 px)
 */
function stiqon_button(string $content, array $options = []): string
{
    // "aria-disabled" is for buttons that go out of use while they may hold the
    // keyboard focus: unlike "disabled" it does not throw the focus away.
    $base = 'text-action inline-flex shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-full '
        .'transition-colors duration-200 ease-soft disabled:pointer-events-none disabled:opacity-50 '
        .'aria-disabled:pointer-events-none aria-disabled:opacity-50';

    $sizes = [
        'sm' => 'h-9 px-3.5 text-sm',
        'md' => 'h-11 px-4 text-base',
    ];

    // "primary" is the one button a page is about: yellow, with dark lettering. "strong" stands in
    // for it where the ground is yellow itself. "secondary" is a translucent grey, so it reads as a
    // button on paper and on every tint alike.
    $variants = [
        'primary' => 'bg-sun text-ink hover:bg-sun-deep',
        'strong' => 'bg-ink text-paper hover:bg-ink-soft',
        'secondary' => 'bg-ink/8 text-ink hover:bg-ink/14',
        'quiet' => 'text-ink hover:bg-ink/8',
        'on-night' => 'bg-paper text-ink hover:bg-mist-deep',
        'on-night-secondary' => 'bg-white/14 text-on-night hover:bg-white/22',
    ];

    $classes = stiqon_classes([
        $base,
        $sizes[$options['size'] ?? 'md'] ?? $sizes['md'],
        $variants[$options['variant'] ?? 'primary'] ?? $variants['primary'],
        $options['class'] ?? '',
    ]);

    $attributes = stiqon_attributes($options['attributes'] ?? []);

    if (! empty($options['href'])) {
        return '<a href="'.esc_url($options['href']).'" class="'.esc_attr($classes).'"'.$attributes.'>'.$content.'</a>';
    }

    return '<button type="'.esc_attr($options['type'] ?? 'button').'" class="'.esc_attr($classes).'"'.$attributes.'>'.$content.'</button>';
}

/**
 * A filter chip: a link when "href" is given, otherwise a toggle button. Whether
 * it is the chosen one is said by aria-current (or aria-pressed) alone, and the
 * look follows that attribute – so a script only has to change the attribute.
 *
 * The pill keeps the model's 36 px, but a finger gets 44 px: the area that takes
 * a tap reaches 4 px above and below the pill, into half of the 8 px between two
 * rows of chips, so neighbouring chips never share a spot. A chip with a very
 * short name is as wide as that, too.
 *
 * @param  array{active?: bool, href?: ?string, class?: string, attributes?: array<string, string|int|bool|null>}  $options
 */
function stiqon_chip(string $label, array $options = []): string
{
    $active = ! empty($options['active']);
    $link = ! empty($options['href']);

    // Class names are written out in full: the stylesheet is built from the names
    // found in these files, and a name put together at run time is not found.
    $classes = stiqon_classes([
        'text-action relative inline-flex h-9 min-w-11 shrink-0 items-center justify-center gap-2 whitespace-nowrap rounded-full px-3.5 text-sm transition-colors duration-200 ease-soft',
        // The 44 px for a finger (see above). A pseudo-element, not a wrapper: the chip stays the element that carries its text and its state.
        'after:absolute after:inset-x-0 after:-inset-y-1',
        'bg-ink/8 text-ink hover:bg-ink/14',
        'aria-[current=true]:bg-ink aria-[current=true]:text-paper' => $link,
        'aria-pressed:bg-ink aria-pressed:text-paper' => ! $link,
        $options['class'] ?? '',
    ]);

    $attributes = stiqon_attributes($options['attributes'] ?? []);

    if ($link) {
        return '<a href="'.esc_url($options['href']).'" aria-current="'.($active ? 'true' : 'false').'" class="'.esc_attr($classes).'"'.$attributes.'>'.esc_html($label).'</a>';
    }

    return '<button type="button" aria-pressed="'.($active ? 'true' : 'false').'" class="'.esc_attr($classes).'"'.$attributes.'>'.esc_html($label).'</button>';
}

/**
 * Filter chips that are links, as on the area pages, for a choice of more
 * entries than a segmented control holds (the designs' media: up to all of the
 * shop's areas). They wrap rather than scroll, so every entry – the current
 * one above all – stays in sight. The current one carries aria-current="page"
 * and is set in ink, with paper lettering.
 *
 * Its own navigation landmark by default; a filter among others of one list is
 * a labelled group inside that list's navigation instead.
 *
 * @param  list<array{label: string, url: string, current: bool}>  $items
 */
function stiqon_chip_links(array $items, string $label, string $class = '', bool $landmark = true): string
{
    // On a phone the chips are set as words in a line whose breaks the browser evens out (text-wrap: balance):
    // left to wrap at the edge, the last chip stood alone on a second line, the stray label the occasions' tabs
    // avoid one row lower. Wider, a row of flex items as before. A browser without balancing wraps at the edge.
    $html = stiqon_link_group($label, $landmark, stiqon_classes(['flex flex-wrap items-center gap-x-2 max-sm:block max-sm:text-balance', $class]));

    foreach ($items as $item) {
        // The link is as tall as a finger needs (44 px); the chip inside keeps the 36 px of the area pages' chips.
        // Set in a line on a phone, it keeps to the line's top, and its margin stands in for the row's gap.
        // Forced colours paint every ground in the canvas, the current chip's ink too: there it takes the system's
        // colours for a selection and keeps them as its own (forced-color-adjust), with the classes of the phone
        // menu's mark (header.php) – left to the browser, its words would lie on a plate in the canvas colour. The
        // link around it keeps the focus ring the browser gives every link.
        $html .= '<a href="'.esc_url($item['url']).'"'.($item['current'] ? ' aria-current="page"' : '')
            .' class="group/chip text-action inline-flex h-11 shrink-0 items-center whitespace-nowrap rounded-full text-sm text-ink focus-visible:outline-offset-0 max-sm:mr-2 max-sm:align-top">'
            .'<span class="'.esc_attr(stiqon_classes([
                'inline-flex h-9 items-center rounded-full px-3.5 transition-colors duration-200 ease-soft',
                'bg-ink text-paper forced-colors:forced-color-adjust-none forced-colors:bg-[color:Highlight] forced-colors:text-[color:HighlightText]' => $item['current'],
                'bg-ink/8 group-hover/chip:bg-ink/14' => ! $item['current'],
            ])).'">'
            .esc_html($item['label']).'</span></a>';
    }

    return $html.($landmark ? '</nav>' : '</div>');
}

/**
 * Text tabs as on mobbin.com ("Latest | Most popular"): the current one in ink
 * and underlined, the others grey. Links, like the chips above; where there
 * are more than the row holds, they wrap rather than hide.
 *
 * @param  list<array{label: string, url: string, current: bool}>  $items
 */
function stiqon_tabs(array $items, string $label, string $class = '', bool $landmark = true): string
{
    // On a phone a little closer and smaller, so a handful of tabs keeps to one line: a last word alone
    // on a second line reads like a stray label. Wrapping stays for lists longer than a phone holds.
    $html = stiqon_link_group($label, $landmark, stiqon_classes(['flex flex-wrap items-center gap-x-3 sm:gap-x-5', $class]));

    foreach ($items as $item) {
        // The current one's line is a ground of its own (::after), which forced colours paint in the canvas like any
        // other: there it takes the colour of links, as its words do.
        $html .= '<a href="'.esc_url($item['url']).'"'.($item['current'] ? ' aria-current="page"' : '')
            .' class="text-action relative inline-flex h-11 shrink-0 items-center whitespace-nowrap rounded-md text-sm text-muted sm:text-[0.9375rem] transition-colors duration-200 ease-soft hover:text-ink focus-visible:outline-offset-0'
            .' aria-[current=page]:text-ink aria-[current=page]:after:absolute aria-[current=page]:after:inset-x-0 aria-[current=page]:after:bottom-1 aria-[current=page]:after:h-0.5 aria-[current=page]:after:rounded-full aria-[current=page]:after:bg-ink forced-colors:aria-[current=page]:after:bg-[color:LinkText]">'
            .esc_html($item['label']).'</a>';
    }

    return $html.($landmark ? '</nav>' : '</div>');
}

/**
 * Opens the element around chips or tabs: a navigation landmark, or a
 * labelled group within one.
 */
function stiqon_link_group(string $label, bool $landmark, string $class): string
{
    return $landmark
        ? '<nav aria-label="'.esc_attr($label).'" class="'.esc_attr($class).'">'
        : '<div role="group" aria-label="'.esc_attr($label).'" class="'.esc_attr($class).'">';
}

/**
 * One design in a list: its preview fitted into a grey panel, the title, and
 * medium and occasion. As on the product cards, the link is the title alone,
 * stretched over the whole card.
 *
 * @param  array{id: int, title: string, url: string, image: int, medium: ?array{slug: string, name: string}, occasion: ?array{slug: string, name: string}}  $design
 * @param  bool  $first  among the first in the list: its picture is fetched right away
 */
function stiqon_design_card(array $design, bool $first = false): string
{
    // WordPress writes the tag, with the sizes it has of the picture.
    $picture = wp_get_attachment_image($design['image'], 'stiqon-design', false, [
        'class' => 'size-full object-contain',
        'alt' => '',
        'loading' => $first ? 'eager' : 'lazy',
        'sizes' => '(min-width: 64rem) 22rem, 46vw',
    ]);

    $details = array_filter([$design['medium']['name'] ?? null, $design['occasion']['name'] ?? null]);

    return '<li class="group relative">'
        .'<div class="aspect-[4/5] rounded-card bg-mist p-[12%] transition-colors duration-200 ease-soft group-hover:bg-mist-deep">'.$picture.'</div>'
        .'<h3 class="mt-3 font-semibold hyphens-auto wrap-break-word"><a href="'.esc_url($design['url']).'" class="outline-none after:absolute after:inset-0 after:z-10 after:rounded-card focus-visible:after:outline-2 focus-visible:after:outline-offset-4 focus-visible:after:outline-ink">'
        .esc_html($design['title']).'</a></h3>'
        .($details !== [] ? '<p class="text-label text-muted">'.esc_html(implode(' · ', $details)).'</p>' : '')
        .'</li>';
}

/**
 * One card of a gallery: the product, drawn with one of its options, on a card
 * surface, with title, option and lowest price. See stiqon_gallery().
 *
 * The link is the title alone, stretched over the whole card: wrapped around
 * the drawing it would carry the lettering of the sample motif as its text.
 *
 * The card lies on the tint of the product's area, or on the one given as
 * "tint" – an area page gives its own.
 *
 * @param  array{key: string, product: WC_Product, slug: string, title: string, option: ?string, subtitle: ?string, chosen: array<string, string>, url: string, price: ?float, tint?: string}  $card
 */
function stiqon_product_card(array $card, bool $hidden = false): string
{
    $view = stiqon_product_view($card['product'], $card['chosen'], [
        'label' => implode(', ', array_filter([$card['title'], $card['subtitle']])),
    ]);

    $details = array_filter([
        $card['subtitle'] !== null ? '<span data-subtitle>'.esc_html($card['subtitle']).'</span>' : null,
        // wc_price() returns finished markup. The price is a line of its own, in ink: joined to the
        // option with a "·", it broke at the dot in the narrow cards of a phone.
        $card['price'] !== null ? '<span class="block whitespace-nowrap text-ink" data-price>ab '.wc_price($card['price']).'</span>' : null,
    ]);

    // "data-summary" is for the quick view, which shows the card large with a sentence about the product.
    return '<li class="group relative" data-card'.stiqon_attributes([
        'data-key' => $card['key'],
        'data-produkt' => $card['slug'],
        'data-option' => $card['option'] ?? '',
        'data-summary' => $card['summary'] ?? '',
        'hidden' => $hidden,
    ]).'>'
        // The card lies on the tint it is given, else on its area's; under the pointer it darkens a little as a whole.
        .stiqon_stage($view, $card['tint'] ?? stiqon_product_tint($card['product']), 'transition duration-200 ease-soft group-hover:brightness-[0.97]')
        .'<h3 class="mt-3 font-semibold hyphens-auto wrap-break-word"><a href="'.esc_url($card['url']).'" class="outline-none after:absolute after:inset-0 after:z-10 after:rounded-card focus-visible:after:outline-2 focus-visible:after:outline-offset-4 focus-visible:after:outline-ink">'
        .esc_html($card['title']).'</a></h3>'
        .($details !== [] ? '<p class="text-label text-muted">'.implode(' ', $details).'</p>' : '')
        .'</li>';
}

/**
 * One reference: its photo, the customer or the project, and a sentence or two.
 * See stiqon_references().
 *
 * @param  array{id: int, title: string, text: string, image: int}  $reference
 */
function stiqon_reference_card(array $reference): string
{
    // WordPress writes the tag, with the sizes it has of the photo.
    $photo = wp_get_attachment_image($reference['image'], 'stiqon-referenz', false, [
        'class' => 'size-full object-cover',
        'loading' => 'lazy',
        'sizes' => '(min-width: 64rem) 23rem, (min-width: 40rem) 50vw, 100vw',
    ]);

    // Widths for a row that is centred: one, two or three in a line, whatever their number.
    return '<li id="referenz-'.(int) $reference['id'].'" class="w-full scroll-mt-8 sm:w-[calc((100%-1rem)/2)] lg:w-[calc((100%-2rem)/3)]">'
        .'<div class="aspect-[4/3] overflow-hidden rounded-card bg-mist">'.$photo.'</div>'
        .'<h3 class="mt-4 text-lg font-semibold">'.esc_html($reference['title']).'</h3>'
        .($reference['text'] !== '' ? '<p class="mt-1 text-muted">'.esc_html($reference['text']).'</p>' : '')
        .'</li>';
}

/**
 * Title of a page section with an optional small label above and lead paragraph
 * below. Centred by default, as section titles are throughout the site.
 *
 * @param  array{title: string, label?: ?string, id?: ?string, level?: int, lead?: ?string, align?: string, class?: string}  $options
 */
function stiqon_section_heading(array $options): string
{
    $level = max(1, min(6, (int) ($options['level'] ?? 2)));
    $label = $options['label'] ?? null;
    $centred = ($options['align'] ?? 'center') === 'center';

    $html = '<div class="'.esc_attr(stiqon_classes(['max-w-2xl', 'mx-auto text-center' => $centred, $options['class'] ?? ''])).'">';

    if ($label !== null && $label !== '') {
        $html .= '<p class="text-label text-muted">'.esc_html($label).'</p>';
    }

    $html .= '<h'.$level.(empty($options['id']) ? '' : ' id="'.esc_attr($options['id']).'"')
        .' class="'.esc_attr(stiqon_classes(['text-title', 'mt-3' => $label !== null && $label !== ''])).'">'
        .esc_html($options['title']).'</h'.$level.'>';

    if (! empty($options['lead'])) {
        $html .= '<p class="text-lead mt-4 text-muted">'.esc_html($options['lead']).'</p>';
    }

    return $html.'</div>';
}

/**
 * Lets the visitor choose an image. It is only shown on the mockups; nothing is uploaded.
 * Classes passed in apply to the wrapper, so callers can hide or stretch the whole control.
 * The control only works with the page's script, so without script it is not shown at all.
 *
 * @param  array{variant?: string, size?: string, class?: string}  $options
 */
function stiqon_motif_button(string $label = 'Eigenes Motiv ausprobieren', array $options = []): string
{
    $button = stiqon_button(stiqon_icon('image').esc_html($label), [
        'variant' => $options['variant'] ?? 'primary',
        'size' => $options['size'] ?? 'md',
        'class' => 'w-full',
        'attributes' => ['x-on:click' => 'pick', 'data-motif-button' => true],
    ]);

    return '<span x-data="motifPicker" data-needs-script class="'.esc_attr(stiqon_classes(['inline-flex', $options['class'] ?? ''])).'">'
        .$button
        .'<input x-ref="file" x-on:change="chosen" type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" tabindex="-1" aria-hidden="true">'
        .'</span>';
}

/**
 * The wordmark. "dark" is the original for light surfaces; "light" has off-white
 * letters for dark ones. "sizes" is the width the logo is shown at, so phones do
 * not fetch the large file for nothing. "class" replaces the default size classes.
 *
 * @param  array{variant?: string, class?: string, sizes?: string, attributes?: array<string, string|int|bool|null>}  $options
 */
function stiqon_logo(array $options = []): string
{
    $name = ($options['variant'] ?? 'dark') === 'light' ? 'logo-light' : 'logo';
    $small = get_theme_file_uri("assets/brand/{$name}-400.webp");
    $large = get_theme_file_uri("assets/brand/{$name}-800.webp");

    return '<img src="'.esc_url($small).'" srcset="'.esc_url($small).' 400w, '.esc_url($large).' 800w"'
        .' sizes="'.esc_attr($options['sizes'] ?? '104px').'" width="400" height="123" alt="Stiqon" decoding="async"'
        .' class="'.esc_attr(($options['class'] ?? '') !== '' ? $options['class'] : 'h-8 w-auto').'"'
        .stiqon_attributes($options['attributes'] ?? []).'>';
}
