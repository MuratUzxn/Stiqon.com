<?php
/**
 * Opens every page: document head, skip link and the header with the two
 * registers of the site – "Design" and "Produkte", as mobbin.com has "Apps" and
 * "Sites" – the search, the motif button, account, cart and the menu for small
 * screens. Below it, on wide screens and on the pages of "Produkte", the row of
 * the shop's areas. On phones the registers have a row of their own below the
 * bar, and the menu lists the areas under "Produkte".
 */

defined('ABSPATH') || exit;

$registers = stiqon_registers();
$areas = stiqon_areas();
// The references belong to neither register: in the menu they come after the areas, not among them.
$references = array_values(array_filter(stiqon_navigation(), static fn (array $item): bool => $item['slug'] === 'referenzen'))[0] ?? null;
$cart = stiqon_cart_link();

// As on the model: plain words, the current register in ink, the other in grey – no underline, no pill.
$register = static fn (array $item): string => '<a href="'.esc_url($item['url']).'"'.($item['current'] !== null ? ' aria-current="'.esc_attr($item['current']).'"' : '')
    .' class="'.esc_attr(stiqon_classes(['text-action inline-flex h-11 items-center rounded-full px-2.5 text-[1.0625rem] transition-colors duration-200 ease-soft', 'text-ink' => $item['current'] !== null, 'text-muted hover:text-ink' => $item['current'] === null])).'">'
    .esc_html($item['label']).'</a>';

// The areas' row: plain words like the registers, only smaller; the current area – or a product's – is underlined.
// The row shows from 768 px up, where tablets are tapped with a finger: the link keeps its 40 px, a pseudo-element
// takes a tap 2 px above and below it (44 px), as on the filter chips, so the header keeps its height.
$link = 'text-action relative inline-flex h-10 items-center rounded-full px-2.5 text-[0.9375rem] whitespace-nowrap underline-offset-[6px] decoration-2 transition-opacity duration-200 after:absolute after:inset-x-0 after:-inset-y-0.5 hover:opacity-60';
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
    <?php // Controls that only work with the page's script are not offered without it. ?>
    <?php // What stands in for them is shown only then (data-without-script, otherwise hidden by an inline style). ?>
    <noscript><style>[data-needs-script] { display: none !important; } [data-without-script] { display: revert !important; }</style></noscript>
</head>
<body <?php body_class('flex min-h-screen flex-col'); ?>>
<?php wp_body_open(); ?>
<a
    href="#inhalt"
    class="text-action sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-full focus:bg-ink focus:px-5 focus:py-3 focus:text-paper"
>Zum Inhalt springen</a>

<?php // How tall the header is on a phone – the bar (h-18) and the register row below it (-mt-2 h-12): 4.5 + 3 − 0.5 rem. ?>
<?php // The menu's panel opens below both and takes the rest of the window; change the three together. ?>
<?php // Logged in, WordPress' own bar stands above the header: on a phone 46 px, which the panel leaves to it as well. ?>
<header class="relative z-40 bg-paper [--phone-header:7rem] in-[.admin-bar]:[--phone-header:calc(7rem+46px)]">
    <div class="wrap flex h-18 items-center gap-3 lg:h-23 lg:gap-6">
        <a href="<?php echo esc_url(home_url('/')); ?>" class="shrink-0 rounded-sm" aria-label="Stiqon – zur Startseite">
            <?php echo stiqon_logo(['class' => 'h-8 w-auto']); ?>
        </a>

        <nav aria-label="Hauptnavigation" class="hidden items-center gap-1 md:flex lg:ml-2">
            <?php echo implode('', array_map($register, $registers)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $register ?>
        </nav>

        <div class="ml-auto flex items-center gap-2">
            <?php // Search: a link to the results page. The page's script opens the search over the page instead. ?>
            <a
                href="<?php echo esc_url(stiqon_search_url()); ?>" data-search-open
                class="group/search text-action inline-flex h-11 shrink-0 items-center gap-2 rounded-full transition-colors duration-200 ease-soft max-lg:size-11 max-lg:justify-center max-lg:hover:bg-ink/8 lg:w-48 lg:bg-mist lg:px-4 lg:hover:bg-mist-deep"
            >
                <?php echo stiqon_icon('search'); ?>
                <span class="max-lg:sr-only lg:font-medium lg:text-muted lg:group-hover/search:text-ink">Suche</span>
                <kbd class="ml-auto rounded-md bg-paper px-1.5 py-0.5 font-sans text-xs font-semibold text-muted max-lg:hidden pointer-coarse:hidden" aria-hidden="true" data-search-shortcut data-needs-script>Strg K</kbd>
            </a>
            <?php echo stiqon_motif_button('Eigenes Motiv', ['variant' => 'secondary', 'class' => 'max-sm:hidden']); ?>

            <?php if (($account = stiqon_account_url()) !== null) : ?>
                <a href="<?php echo esc_url($account); ?>" aria-label="Kundenkonto" class="inline-flex size-11 shrink-0 items-center justify-center rounded-full transition-colors duration-200 ease-soft hover:bg-ink/8 max-md:hidden">
                    <?php echo stiqon_icon('user'); ?>
                </a>
            <?php endif; ?>

            <?php // Announced on the pages of the shop only, a visitor's cart would lead to the announcement. ?>
            <?php if ($cart !== null && ! stiqon_shop_is_concealed()) : ?>
                <a
                    href="<?php echo esc_url($cart['url']); ?>" aria-label="<?php echo esc_attr($cart['label']); ?>" data-cart-count="<?php echo esc_attr((string) $cart['count']); ?>"
                    data-cart-hash="<?php echo esc_attr($cart['hash']); ?>" data-cart-source="<?php echo esc_url($cart['source']); ?>"
                    class="relative inline-flex size-11 shrink-0 items-center justify-center rounded-full transition-colors duration-200 ease-soft hover:bg-ink/8"
                >
                    <?php echo stiqon_icon('bag'); ?>
                    <?php // Always there, so the page's script can keep it in step where the cart changes without a new page. ?>
                    <span class="absolute top-1 right-0 inline-flex h-4.5 min-w-4.5 items-center justify-center rounded-full bg-ink px-1 text-[0.6875rem] leading-none font-semibold text-paper [&[hidden]]:hidden" aria-hidden="true"<?php echo $cart['count'] > 0 ? '' : ' hidden'; ?>><?php echo esc_html((string) $cart['count']); ?></span>
                </a>
            <?php endif; ?>

            <?php // The menu for small screens is a plain disclosure: it opens without any script. With it, it also closes as a menu does (app.js). ?>
            <details class="group/menu md:hidden" data-menu>
                <summary class="inline-flex size-11 cursor-pointer list-none items-center justify-center rounded-full text-ink transition-colors hover:bg-ink/8 [&::-webkit-details-marker]:hidden">
                    <span class="sr-only">Menü</span>
                    <?php echo stiqon_icon('menu', 'group-open/menu:hidden'); ?>
                    <?php echo stiqon_icon('x', 'hidden group-open/menu:block'); ?>
                </summary>
                <?php // As high as the window below the header allows (--phone-header, see above); a longer list scrolls inside. ?>
                <div class="absolute inset-x-0 top-full max-h-[calc(100dvh-var(--phone-header))] overflow-y-auto overscroll-contain rounded-b-card bg-paper pb-2 shadow-[0_24px_32px_-16px_rgb(0_0_0/0.18)]">
                    <?php // Named after the control that opens it; "Hauptnavigation" is the registers' row, at every width. ?>
                    <nav aria-label="Menü" class="wrap flex flex-col gap-1 pt-1 pb-4">
                        <?php // The registers first, large, as in the header – both in ink here, the current one marked by a dot; ?>
                        <?php // a grey "Produkte" above its own areas would look as if it were out of use. ?>
                        <?php // The areas follow in two columns below "Produkte", to which they belong; then what lies beside. ?>
                        <?php foreach ($registers as $item) : ?>
                            <a
                                href="<?php echo esc_url($item['url']); ?>"<?php echo $item['current'] !== null ? ' aria-current="'.esc_attr($item['current']).'"' : ''; ?>
                                class="text-heading relative flex h-13 items-center rounded-control px-4 text-[1.625rem] text-ink hover:bg-mist"
                            ><?php if ($item['current'] !== null) : ?><span class="absolute top-1/2 left-1.5 size-1.5 -translate-y-1/2 rounded-full bg-ink" aria-hidden="true"></span><?php endif; ?><?php echo esc_html($item['label']); ?></a>
                            <?php if ($item['slug'] === 'produkte' && $areas !== []) : ?>
                                <ul class="mb-2 grid grid-cols-2 gap-1 pl-4">
                                    <?php foreach ($areas as $area) : ?>
                                        <li>
                                            <a
                                                href="<?php echo esc_url($area['url']); ?>"<?php echo $area['current'] !== null ? ' aria-current="'.esc_attr($area['current']).'"' : ''; ?>
                                                class="<?php echo esc_attr(stiqon_classes(['text-action flex h-12 items-center rounded-control px-4 text-lg', 'bg-mist' => $area['current'] !== null, 'hover:bg-mist' => $area['current'] === null])); ?>"
                                            ><?php echo esc_html($area['label']); ?></a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php if ($references !== null) : ?>
                            <a
                                href="<?php echo esc_url($references['url']); ?>"<?php echo $references['current'] ? ' aria-current="page"' : ''; ?>
                                class="<?php echo esc_attr(stiqon_classes(['text-action flex h-12 items-center rounded-control px-4 text-lg', 'bg-mist' => $references['current'], 'hover:bg-mist' => ! $references['current']])); ?>"
                            ><?php echo esc_html($references['label']); ?></a>
                        <?php endif; ?>
                        <?php if ($account !== null) : ?>
                            <a href="<?php echo esc_url($account); ?>" class="text-action flex h-12 items-center rounded-control px-4 text-lg hover:bg-mist">Kundenkonto</a>
                        <?php endif; ?>
                        <?php echo stiqon_motif_button('Eigenes Motiv ausprobieren', ['variant' => 'secondary', 'class' => 'mt-3 w-full sm:hidden']); ?>
                    </nav>
                </div>
            </details>
        </div>
    </div>

    <?php // Below 768 px the registers do not fit beside search, cart and menu with room to tap: a row of their own, so every page names them. ?>
    <?php // Its height is part of --phone-header on the header: the menu's panel ends at the window's edge only while the two agree. ?>
    <?php // The same navigation as the bar's, by the same name: only one of the two is shown at a width. ?>
    <nav aria-label="Hauptnavigation" class="wrap -mt-2 flex h-12 items-start md:hidden">
        <div class="-ml-2.5 flex items-center gap-1">
            <?php echo implode('', array_map($register, $registers)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $register ?>
        </div>
    </nav>

    <?php
    // The areas are what lies within "Produkte": on wide screens they are the register's
    // second row, as the model's "iOS | Web" belong to "Apps". One row under the logo;
    // where the window is too narrow for all twelve they take a second line rather than a
    // row that scrolls sideways – a mouse could not reach the ones beyond the edge. Two
    // even lines, about half the areas each: left to wrap at the window's edge, the last
    // area stood alone below a full line, like a stray link. From 74rem the one line fits
    // with a few pixels to spare – at 73rem it had none, and a font a fraction wider would
    // have scrolled. Under "Design" and on pages of no register the first row stands alone.
    ?>
    <?php // A shop without a published area page yet has no row: an empty navigation would still be announced. ?>
    <?php if (stiqon_current_register() === 'produkte' && $areas !== []) : ?>
        <nav aria-label="Bereiche" class="hidden md:block">
            <?php // The first word lines up with the logo and the last with the cart; the padding above keeps the focus ring inside the row. ?>
            <?php // Two lines keep 4 px between them, so the tap areas of the links above and below meet without overlapping. ?>
            <?php // 40rem of words to a line (inside the padding) gives the two even lines; the twelve take about 70rem. ?>
            <ul class="bleed-row fade-edges -mt-3.5 pt-1.5 pb-3 pl-[calc(var(--bleed-gutter)-0.625rem)] pr-[calc(var(--bleed-gutter)-0.625rem)] max-[74rem]:max-w-[calc(40rem+2*var(--bleed-gutter)-1.25rem)] max-[74rem]:flex-wrap max-[74rem]:gap-y-1 lg:-mt-5.5">
                <?php foreach ($areas as $area) : ?>
                    <li class="shrink-0">
                        <a
                            href="<?php echo esc_url($area['url']); ?>"<?php echo $area['current'] !== null ? ' aria-current="'.esc_attr($area['current']).'"' : ''; ?>
                            class="<?php echo esc_attr(stiqon_classes([$link, 'underline' => $area['current'] !== null])); ?>"
                        ><?php echo esc_html($area['label']); ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
    <?php endif; ?>
</header>

<main id="inhalt" class="flex-1">
