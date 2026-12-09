<?php
/**
 * An unknown address, on a field of colour like the home page's stages: the
 * number with a sticker for its 0, what happened in one sentence, the way home
 * and the search – and below the field, the areas.
 *
 * The sticker is a sample without lettering, as in the home page's headline; a
 * visitor's own motif takes its place there and here.
 */

defined('ABSPATH') || exit;

stiqon_declare_lean_page();
get_header();

$sticker = stiqon_sticker(['shape' => 'circle', 'motif' => 'sonne']);
$open = ! stiqon_shop_is_concealed();
$areas = $open ? stiqon_areas() : [];
?>
<section class="wrap pt-2 pb-16 lg:pb-28">
    <div class="rounded-tile bg-peach px-5 py-14 text-center sm:px-8 lg:py-20">
        <?php
        // The home page sets such a sticker among small letters; between two
        // figures, which stand taller, it is raised to their middle.
        ?>
        <p class="text-display"><span aria-hidden="true">4<?php echo $sticker !== '' ? '<span class="inline-mockup relative -top-[0.22em]">'.$sticker.'</span>' : '0'; ?>4</span><span class="sr-only">Fehler 404</span></p>
        <h1 class="text-title mt-6 lg:mt-10">Diese Seite gibt es nicht.</h1>
        <p class="text-lead mx-auto mt-5 max-w-md text-ink-soft">Vielleicht wurde sie verschoben, oder in der Adresse steckt ein Tippfehler.</p>
        <div class="mt-9 flex flex-wrap items-center justify-center gap-2">
            <?php echo stiqon_button('Zur Startseite', ['href' => home_url('/')]); ?>
            <?php if ($open) : ?>
                <?php // Opens the search over the page; without script it leads to the results page. ?>
                <?php echo stiqon_button(stiqon_icon('search').'Im Shop suchen', ['variant' => 'secondary', 'href' => stiqon_search_url(), 'attributes' => ['data-search-open' => true]]); ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($areas !== []) : ?>
        <p class="text-label mt-10 text-center text-muted">Oder sehen Sie sich in einem Bereich um:</p>
        <ul class="mx-auto mt-4 flex max-w-3xl flex-wrap items-center justify-center gap-2">
            <?php foreach ($areas as $area) : ?>
                <li><?php echo stiqon_area_pill($area['slug'], $area['url'], esc_html($area['label'])); ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php
get_footer();
