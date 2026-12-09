<?php
/**
 * The home page: a stage in colour with the headline – small product views set
 * between its words – and products that rise from its lower edge; a two-tone
 * statement over a row of large cards; labelled tiles, each on the tint of its
 * area; every area in a picture; three steps on fields of colour; questions;
 * and a closing call on a field of its own.
 */

defined('ABSPATH') || exit;

$assortment = home_url('/#werbemittel');

// The newest work the shop has to show; empty until the first reference is published.
$references = stiqon_references(3);

/**
 * A product view set into a line of headline type. Decorative: the words carry
 * the meaning. Only motifs without lettering are used here – text inside the
 * drawing would become part of the heading's text for search engines, reader
 * views and copy and paste. Without the plugin there is no view, and no gap in
 * the line either.
 */
$inline = static function (array $spec): string {
    $view = stiqon_sticker($spec);

    return $view === '' ? '' : '<span class="inline-mockup" aria-hidden="true">'.$view.'</span>';
};

// What rises from the lower edge of the stage: three kinds of product at a glance.
// Each stands a little askew, as things lie on a printer's table.
$stage = [
    ['type' => 'card', 'spec' => ['format' => 'visitenkarte', 'stack' => true], 'class' => 'w-[30%] max-w-80 -rotate-6 translate-y-[14%] max-sm:w-[48%]'],
    ['type' => 'flyer', 'spec' => ['format' => 'a5', 'motif' => 'eroeffnung', 'stack' => true], 'class' => 'w-[24%] max-w-64 rotate-3 translate-y-[22%] max-sm:w-[40%]'],
    ['type' => 'sticker', 'spec' => ['shape' => 'contour', 'motif' => 'sprechblase'], 'class' => 'w-[26%] max-w-72 rotate-6 translate-y-[12%] max-sm:hidden'],
];

// Each on the tint of the area it comes from (inc/look.php).
$row = [
    ['type' => 'sticker', 'area' => 'sticker', 'spec' => ['shape' => 'rect', 'motif' => 'wellen']],
    ['type' => 'card', 'area' => 'karten', 'spec' => ['format' => 'postkarte', 'fold' => true, 'motif' => 'cafe']],
    ['type' => 'shirt', 'area' => 'textilien', 'spec' => ['cut' => 'tshirt', 'color' => 'black', 'motif' => 'sonne']],
    ['type' => 'calendar', 'area' => 'kalender', 'spec' => ['variant' => 'wall', 'motif' => 'blatt']],
    ['type' => 'flyer', 'area' => 'flyer', 'spec' => ['format' => 'a4', 'motif' => 'karte', 'heavy' => true]],
    ['type' => 'mug', 'area' => 'werbeartikel', 'spec' => ['style' => 'classic', 'motif' => 'monogramm']],
];

// A few products from different areas; each tile leads to its area, if its page is there.
// A compound's label carries a soft hyphen where its parts meet (the tiles below say why).
$tiles = [
    ['label' => 'Runde Sticker', 'area' => 'sticker', 'type' => 'sticker', 'spec' => ['shape' => 'circle', 'motif' => 'aktion'], 'width' => 'w-[92%]'],
    ['label' => "Visiten\u{AD}karten", 'area' => 'visitenkarten', 'type' => 'card', 'spec' => ['format' => 'visitenkarte', 'finish' => 'gold', 'motif' => 'kanzlei'], 'width' => 'w-[88%]'],
    // The course plan keeps its title in the narrow DIN lang crop; the sale motif is the roll-up's.
    ['label' => 'Flyer DIN lang', 'area' => 'flyer', 'type' => 'flyer', 'spec' => ['format' => 'lang', 'motif' => 'kursplan', 'gloss' => true], 'width' => 'w-[74%]'],
    ['label' => 'Plakate', 'area' => 'plakate', 'type' => 'poster', 'spec' => ['format' => 'a2', 'motif' => 'fest'], 'width' => 'w-[86%]'],
    ['label' => 'Roll-ups', 'area' => 'werbetechnik', 'type' => 'rollup', 'spec' => ['format' => '85x200', 'motif' => 'prozent'], 'width' => 'w-[86%]'],
    ['label' => "Baumwoll\u{AD}taschen", 'area' => 'textilien', 'type' => 'tote', 'spec' => ['handles' => 'long', 'motif' => 'raster'], 'width' => 'w-[88%]'],
];
$tiles = array_values(array_map(
    static fn (array $tile): array => $tile + ['url' => stiqon_page_url($tile['area'])],
    array_filter($tiles, static fn (array $tile): bool => stiqon_page_published($tile['area'])),
));

$steps = [
    ['title' => 'Produkt wählen', 'text' => 'Format, Material und Auflage – von der Visitenkarte bis zum T‑Shirt.', 'tint' => 'bg-butter'],
    ['title' => 'Motiv hinzufügen', 'text' => 'Ein eigenes Bild wählen – ein Logo, ein Foto oder eine Grafik.', 'tint' => 'bg-peach'],
    ['title' => 'Vorschau prüfen', 'text' => 'Sie sehen Ihr Motiv auf dem Produkt, bevor es in den Druck geht.', 'tint' => 'bg-mint'],
];

$questions = [
    ['question' => 'Sehe ich mein Motiv, bevor ich bestelle?', 'answer' => 'Ja. Sobald Sie ein Bild wählen, erscheint es auf jeder Produktansicht – hier und in allen Bereichen des Shops, in jedem Format und auf jedem Material. Die Fotos im Sortiment zeigen Muster mit unserem Logo.'],
    ['question' => 'Wird mein Bild dabei hochgeladen?', 'answer' => 'Nein. Für die Vorschau bleibt das Bild in Ihrem Browser. Es verlässt Ihr Gerät nicht.'],
    ['question' => 'Welche Dateien eignen sich für die Vorschau?', 'answer' => 'Bilder im Format PNG, JPEG oder WebP. Ein freigestelltes PNG zeigt am besten, wie ein Sticker mit Konturschnitt wirkt.'],
    ['question' => 'Welche Produkte zeigt die Vorschau?', 'answer' => 'Alle: Sticker in fünf Formen und auf vier Materialien, Flyer und Faltblätter, Visitenkarten und Karten, Briefpapier, Broschüren, Plakate, Kalender, Roll-ups, Banner und Kundenstopper, Versandkartons und Tragetaschen, T-Shirts, Hoodies und Taschen, Tassen, Trinkflaschen und Bierdeckel.'],
];

// Asked only while WooCommerce announces the shop; once it is open, the answer is the shop.
if (get_option('woocommerce_coming_soon') === 'yes') {
    $questions[] = ['question' => 'Kann ich schon bestellen?', 'answer' => 'Noch nicht. Der Shop wird gerade aufgebaut; die Bestellung folgt.'];
}

$mockup = static fn (array $card, string $class = ''): string => stiqon_mockup($card['type'], $card['spec'], $class);

stiqon_declare_lean_page();
get_header();
?>
<?php // The stage: the headline and one action on a field of colour, products rising from its lower edge ?>
<section class="wrap pt-2 pb-16 lg:pb-24">
    <div class="overflow-hidden rounded-tile bg-sky px-5 pt-12 text-center sm:px-8 lg:pt-20">
        <?php
        // Two lines on wide screens, three on a phone from 334 px – with the views between the words either
        // way. On a phone the square goes with "bleiben.": after "haften" it found no room from 321 to 375 px
        // and stood on a line of its own. Where the first word is wider than the headline – below 334 px, and
        // with text spaced wider (WCAG 1.4.12) below 438 px – it breaks at its joint. Unbroken, it ran off the
        // middle, and with the wider spacing past the stage, which cuts off what goes past its edges.
        ?>
        <h1 class="text-display">
            Werbe&shy;mittel,<br class="sm:hidden">
            <?php echo $inline(['shape' => 'circle', 'motif' => 'sonne']); ?> die<br class="max-sm:hidden">
            haften<br class="sm:hidden">
            <?php echo $inline(['shape' => 'square', 'motif' => 'wellen']); ?>
            bleiben.
        </h1>
        <p class="text-lead mx-auto mt-7 max-w-md text-ink-soft lg:mt-9">
            Wählen Sie Ihr Motiv und sehen Sie es sofort auf jedem Produkt – vom Sticker bis zum Roll-up.
        </p>
        <div class="mt-9 flex flex-wrap items-center justify-center gap-2 lg:mt-11">
            <?php echo stiqon_motif_button('Motiv wählen'); ?>
            <?php echo stiqon_button('Sortiment ansehen', ['variant' => 'secondary', 'href' => $assortment]); ?>
        </div>
        <p class="text-label mt-5 text-muted" data-needs-script>Ihr Bild bleibt in Ihrem Browser – es wird nichts hochgeladen.</p>

        <?php // Decoration: what the shop prints is named everywhere below. ?>
        <div class="mt-8 flex items-end justify-center gap-[5%] lg:mt-10" aria-hidden="true">
            <?php foreach ($stage as $piece) : ?>
                <?php echo $mockup($piece, $piece['class']); ?>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php // The promise, in two tones, over a row of large cards ?>
<section class="pb-16 lg:pb-28" aria-labelledby="versprechen" x-data="cardRow">
    <div class="wrap flex flex-wrap items-end justify-between gap-x-8 gap-y-6">
        <div class="max-w-3xl">
            <h2 id="versprechen" class="text-title">Erst ansehen, dann bestellen.</h2>
            <p class="text-title text-muted">
                Ein Bild genügt. Es erscheint auf jedem Produkt – auf Visitenkarte und Plakat, T‑Shirt und Tasse.
            </p>
        </div>
        <?php
        // A finger swipes the row. A mouse cannot – the row hides its scrollbar – so the
        // buttons are there for it at every window width. They are shown once the script
        // runs, and at either end they go out of use without losing the keyboard focus.
        ?>
        <div class="flex shrink-0 gap-2 pointer-coarse:hidden" x-cloak>
            <?php echo stiqon_button(stiqon_icon('arrow-left'), ['variant' => 'secondary', 'class' => 'w-11 !px-0', 'attributes' => ['aria-label' => 'Vorherige Beispiele', 'x-on:click' => 'previous', 'x-bind:aria-disabled' => 'atStart']]); ?>
            <?php echo stiqon_button(stiqon_icon('arrow-right'), ['variant' => 'secondary', 'class' => 'w-11 !px-0', 'attributes' => ['aria-label' => 'Weitere Beispiele', 'x-on:click' => 'next', 'x-bind:aria-disabled' => 'atEnd']]); ?>
        </div>
    </div>
    <div
        class="bleed-row mt-10 gap-3 sm:gap-4 lg:mt-14"
        role="region" aria-label="Beispiele: Motive auf unseren Produkten" tabindex="0"
        x-ref="row" x-on:scroll.passive="update"
    >
        <?php foreach ($row as $card) : ?>
            <?php echo stiqon_stage($mockup($card), stiqon_area_tint($card['area']), 'w-[70vw] max-w-[22rem] shrink-0 snap-start'); ?>
        <?php endforeach; ?>
    </div>
</section>

<?php // A look at the assortment ?>
<section class="wrap pb-16 lg:pb-28" aria-labelledby="sortiment">
    <?php // Products, not areas: the areas follow right below, under "Unser Sortiment". ?>
    <?php echo stiqon_section_heading(['id' => 'sortiment', 'title' => 'Beliebte Produkte']); ?>
    <ul class="mt-10 grid grid-cols-2 gap-3 sm:gap-4 lg:mt-14 lg:grid-cols-3">
        <?php foreach ($tiles as $tile) : ?>
            <?php
            // The link is the title alone, stretched over the whole tile. Wrapped around
            // the drawing, it would carry the lettering of the sample motif as link text.
            // A title wider than the tile breaks at the soft hyphen of its label: on a small phone the
            // tile cut "Baumwolltaschen" at both ends, and a browser's own hyphenation made "Baumwollta-schen"
            // of it. max-w-full and wrap-break-word hold every title to the inside of its tile all the same: one
            // without a soft hyphen, or a part too wide by itself, breaks inside the word – "Baumwoll-" with text
            // spaced wider (WCAG 1.4.12) at 320 px, more with larger type. With larger type the tile would
            // otherwise cut them off: at 150 % "Baumwoll-" by 8 px.
            ?>
            <li class="<?php echo esc_attr('group relative flex aspect-[4/5] flex-col items-center overflow-hidden rounded-tile px-4 pt-6 text-center transition duration-200 ease-soft hover:brightness-[0.97] sm:aspect-square sm:pt-8 '.stiqon_tint_class(stiqon_area_tint($tile['area']))); ?>">
                <a
                    href="<?php echo esc_url($tile['url']); ?>"
                    class="text-heading max-w-full wrap-break-word outline-none after:absolute after:inset-0 after:z-10 after:rounded-tile focus-visible:after:outline-2 focus-visible:after:-outline-offset-4 focus-visible:after:outline-ink"
                ><?php echo esc_html($tile['label']); ?></a>
                <span class="<?php echo esc_attr($tile['width']); ?> mt-auto translate-y-[14%] transition-transform duration-300 ease-soft group-hover:translate-y-[9%]" aria-hidden="true">
                    <?php echo $mockup($tile); ?>
                </span>
            </li>
        <?php endforeach; ?>
    </ul>
</section>

<?php // Every area of the shop, in the pictures Stiqon supplied ?>
<?php get_template_part('template-parts/assortment'); ?>

<?php // How it works: three steps, each on a field of its own, counted in the headlines' face ?>
<section class="wrap pb-16 lg:pb-28" aria-labelledby="ablauf">
    <?php echo stiqon_section_heading(['id' => 'ablauf', 'title' => 'In drei Schritten zum fertigen Werbemittel']); ?>
    <ol class="mt-10 grid gap-3 sm:gap-4 md:grid-cols-3 lg:mt-14">
        <?php foreach ($steps as $index => $step) : ?>
            <li class="<?php echo esc_attr('flex flex-col gap-8 rounded-card p-7 md:min-h-56 '.$step['tint']); ?>">
                <span class="text-title" aria-hidden="true"><?php echo esc_html((string) ($index + 1)); ?></span>
                <div>
                    <h3 class="text-heading"><?php echo esc_html($step['title']); ?></h3>
                    <p class="mt-2 text-ink-soft"><?php echo esc_html($step['text']); ?></p>
                </div>
            </li>
        <?php endforeach; ?>
    </ol>
</section>

<?php // References – only once there are any to show ?>
<?php if ($references !== []) : ?>
    <section class="wrap pb-16 lg:pb-28" aria-labelledby="referenzen">
        <?php echo stiqon_section_heading(['id' => 'referenzen', 'title' => 'So sieht es bei anderen aus']); ?>
        <ul class="mt-10 flex flex-wrap justify-center gap-x-4 gap-y-10 lg:mt-14">
            <?php foreach ($references as $reference) : ?>
                <?php echo stiqon_reference_card($reference); ?>
            <?php endforeach; ?>
        </ul>
        <div class="mt-10 text-center">
            <?php echo stiqon_button('Alle Referenzen '.stiqon_icon('arrow-right'), ['variant' => 'secondary', 'href' => (string) stiqon_references_url()]); ?>
        </div>
    </section>
<?php endif; ?>

<?php // Questions ?>
<section class="wrap pb-16 lg:pb-28" aria-labelledby="fragen">
    <?php echo stiqon_section_heading(['id' => 'fragen', 'title' => 'Gut zu wissen']); ?>
    <div class="mx-auto mt-10 grid max-w-3xl gap-2 lg:mt-14">
        <?php foreach ($questions as $item) : ?>
            <details class="group rounded-card bg-mist">
                <summary class="text-heading flex cursor-pointer list-none items-center justify-between gap-6 rounded-card px-6 py-5 [&::-webkit-details-marker]:hidden">
                    <?php echo esc_html($item['question']); ?>
                    <?php echo stiqon_icon('plus', 'transition-transform duration-200 ease-soft group-open:rotate-45'); ?>
                </summary>
                <p class="max-w-2xl px-6 pb-6 text-muted"><?php echo esc_html($item['answer']); ?></p>
            </details>
        <?php endforeach; ?>
    </div>
</section>

<?php // Closing call, on a field of its own ?>
<section class="wrap pb-16 lg:pb-24" aria-labelledby="abschluss">
    <div class="rounded-tile bg-peach px-5 py-14 text-center lg:py-24">
        <h2 id="abschluss" class="text-cta">Zeigen Sie uns<br>Ihr Motiv.</h2>
        <p class="mx-auto mt-6 max-w-sm text-ink-soft">
            Ein Bild genügt, um zu sehen, wie es auf Visitenkarte, Plakat oder T‑Shirt wirkt.
        </p>
        <div class="mt-9 flex flex-wrap items-center justify-center gap-2">
            <?php echo stiqon_motif_button('Motiv wählen'); ?>
            <?php echo stiqon_button('Sortiment ansehen '.stiqon_icon('arrow-right'), ['variant' => 'secondary', 'href' => $assortment]); ?>
        </div>
    </div>
</section>
<?php
get_footer();
