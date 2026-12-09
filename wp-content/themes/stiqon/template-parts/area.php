<?php
/**
 * An area of the shop (Sticker, Visitenkarten, Plakate …): path, large centred
 * title and a sentence on a stage in the area's tint, filters as pills, then a
 * dense grid of cards on the same tint – one per product and per option that can
 * be seen in the drawing (a sticker's material, a flyer's paper, a shirt's
 * colour). The related area closes the page on a field of its own tint.
 *
 * @var array{name: string, lead: string, category: string, other: array{label: string, url: string, name: string, tint: string}|null} $args
 */

defined('ABSPATH') || exit;

$gallery = stiqon_gallery($args['category']);
$selection = $gallery['selection'];
$axis = $gallery['axis'];
$parameter = $axis['parameter'] ?? null;
$page = (string) get_permalink();
// The title stands on the area's tint, as the home page's stands on sky. On butter a yellow
// button would be yellow on yellow; the dark one stands in there (README, "Gestaltung").
$tint = stiqon_area_tint($args['category']);

/** Address of this page with one filter changed; an empty value takes the filter away. */
$with = static function (string $filter, string $value) use ($selection, $parameter, $page): string {
    $query = array_filter([
        'produkt' => $filter === 'produkt' ? $value : $selection['produkt'],
        (string) $parameter => $filter === 'option' ? $value : $selection['option'],
    ], static fn (?string $chosen): bool => $chosen !== null && $chosen !== '');

    return $query === [] ? $page : add_query_arg(array_map('rawurlencode', $query), $page);
};

$matches = static fn (array $card): bool => ($selection['produkt'] === null || $card['slug'] === $selection['produkt'])
    && ($selection['option'] === null || $card['option'] === $selection['option']);

$total = count($gallery['cards']);
$shown = count(array_filter($gallery['cards'], $matches));
// The noun follows the total: "1 Ausführung", "1 von 7 Ausführungen". The page's script writes the same (gallery.js).
$noun = $total === 1 ? 'Ausführung' : 'Ausführungen';
$count = $shown === $total ? sprintf('%d %s', $total, $noun) : sprintf('%d von %d %s', $shown, $total, $noun);
?>
<section class="wrap pt-2 pb-10 lg:pb-12">
    <div class="<?php echo esc_attr('rounded-tile px-4 pt-8 pb-10 text-center sm:px-8 lg:pt-14 lg:pb-12 '.stiqon_tint_class($tint)); ?>">
    <nav aria-label="Pfad" class="text-label text-muted">
        <ol class="flex items-center justify-center gap-1.5">
            <?php // A small line, but a finger gets 44 px: a pseudo-element around the word, as on the filter chips. ?>
            <li><a href="<?php echo esc_url(home_url('/')); ?>" class="relative rounded-sm transition-colors after:absolute after:-inset-x-1.5 after:-inset-y-3.5 hover:text-ink">Start</a></li>
            <li aria-hidden="true">›</li>
            <li aria-current="page" class="text-ink"><?php echo esc_html($args['name']); ?></li>
        </ol>
    </nav>
    <h1 class="text-display mt-4 hyphens-auto wrap-break-word"><?php echo esc_html($args['name']); ?></h1>
    <p class="text-lead mx-auto mt-6 max-w-xl text-ink-soft"><?php echo esc_html($args['lead']); ?></p>
    <?php echo stiqon_motif_button('Motiv wählen', ['variant' => $tint === 'butter' ? 'strong' : 'primary', 'class' => 'mt-8']); ?>
    </div>
</section>

<?php if ($total === 0) : ?>
    <section class="wrap pb-16 lg:pb-28">
        <p class="mx-auto max-w-xl rounded-card bg-mist px-6 py-5 text-center text-muted">
            Hier erscheinen die Produkte, sobald sie im Shop angelegt sind.
        </p>
    </section>
<?php else : ?>
    <?php // The filters work as plain links; with the script they filter in place. ?>
    <section class="wrap pb-16 lg:pb-28" aria-labelledby="galerie" x-data="galleryFilter" data-page="<?php echo esc_url($page); ?>" data-option-parameter="<?php echo esc_attr((string) $parameter); ?>">
        <h2 id="galerie" class="sr-only">Alle Ausführungen</h2>

        <?php
        // On a phone each group of filters is one row that scrolls sideways, out to both edges
        // of the screen: wrapped, the pills of two groups filled the first screen before a single product.
        // A finger swipes a row; from 40rem on, where a mouse may be at work, the pills wrap.
        // The padding keeps a pill's focus ring – and the room around it a finger may tap – inside the row.
        $row = 'flex items-center gap-2 max-sm:bleed-row max-sm:fade-edges max-sm:-mx-[clamp(1.25rem,4vw,2rem)] max-sm:-my-1.5 max-sm:self-stretch max-sm:py-1.5 sm:flex-wrap sm:justify-center';
        ?>
        <div class="flex flex-col items-center gap-3">
            <div class="<?php echo esc_attr($row); ?>" role="group" aria-label="Nach Produkt filtern">
                <?php echo stiqon_chip('Alle', ['href' => $with('produkt', ''), 'active' => $selection['produkt'] === null, 'attributes' => ['data-filter' => 'produkt', 'data-value' => '', 'x-on:click' => 'choose']]); ?>
                <?php foreach ($gallery['products'] as $product) : ?>
                    <?php echo stiqon_chip($product['name'], ['href' => $with('produkt', $product['slug']), 'active' => $selection['produkt'] === $product['slug'], 'attributes' => ['data-filter' => 'produkt', 'data-value' => $product['slug'], 'x-on:click' => 'choose']]); ?>
                <?php endforeach; ?>
            </div>

            <?php if ($axis !== null) : ?>
                <div class="<?php echo esc_attr($row); ?>" role="group" aria-label="<?php echo esc_attr('Nach '.$axis['label'].' filtern'); ?>">
                    <?php // "Jedes Material" was right for neuter labels only: "Jedes Farbe", "Jedes Größe". ?>
                    <?php echo stiqon_chip($axis['label'].': alle', ['href' => $with('option', ''), 'active' => $selection['option'] === null, 'attributes' => ['data-filter' => 'option', 'data-value' => '', 'x-on:click' => 'choose']]); ?>
                    <?php foreach ($axis['options'] as $option) : ?>
                        <?php echo stiqon_chip($option['name'], ['href' => $with('option', $option['slug']), 'active' => $selection['option'] === $option['slug'], 'attributes' => ['data-filter' => 'option', 'data-value' => $option['slug'], 'x-on:click' => 'choose']]); ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php // Two parts that wrap as wholes: joined by a "·", a phone broke the line inside the second and left "Versand" alone. ?>
        <p class="text-label mt-6 flex flex-wrap justify-center gap-x-3 text-muted">
            <span role="status" data-count class="font-semibold text-ink"><?php echo esc_html($count); ?></span>
            <span>Preise inkl. MwSt., zzgl. Versand</span>
        </p>

        <ul class="mt-8 grid grid-cols-2 gap-x-3 gap-y-8 sm:gap-x-4 md:grid-cols-3 lg:mt-10 lg:grid-cols-4" data-cards x-on:click="open">
            <?php // On the page's tint, as the stage above and the quick view – also a product that lies on another area's tint elsewhere, being in two. ?>
            <?php foreach ($gallery['cards'] as $card) : ?>
                <?php echo stiqon_product_card($card + ['tint' => $tint], ! $matches($card)); ?>
            <?php endforeach; ?>
        </ul>

        <p class="mx-auto mt-10 max-w-xl rounded-card bg-mist px-6 py-5 text-center text-muted" data-empty<?php echo $shown > 0 ? ' hidden' : ''; ?>>
            Zu dieser Auswahl gibt es keine Ausführung.
            <a href="<?php echo esc_url($page); ?>" class="font-semibold text-ink underline underline-offset-4">Alle anzeigen</a>
        </p>

        <?php get_template_part('template-parts/quick-view'); ?>

        <?php if ($gallery['examples']) : ?>
            <p class="text-label mx-auto mt-12 max-w-xl text-center text-muted">
                Beispielsortiment mit Beispielpreisen. Auswahl und Preise kommen später vom Drucklieferanten.
            </p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($args['other'] !== null) : ?>
    <?php // The related area closes the page on its own tint, in place of a second button beside the one in the stage. ?>
    <section class="wrap pb-16 lg:pb-24">
        <div class="<?php echo esc_attr('rounded-tile px-5 py-12 text-center lg:py-16 '.stiqon_tint_class($args['other']['tint'])); ?>">
            <h2 class="text-title">Passend dazu: <?php echo esc_html($args['other']['name']); ?></h2>
            <?php echo stiqon_button(esc_html($args['other']['label']).' '.stiqon_icon('arrow-right'), ['variant' => 'secondary', 'href' => $args['other']['url'], 'class' => 'mt-7']); ?>
        </div>
    </section>
<?php endif; ?>
