<?php
/**
 * What the shop's search found: a field with the query, the areas that fit as
 * links, and the products as cards – the same cards the galleries show. A
 * product stands for all its variants unless one of them was asked for by
 * name ("kraftpapier").
 */

defined('ABSPATH') || exit;

stiqon_declare_lean_page();

$query = stiqon_search_query();
$found = stiqon_search($query);
$listed = count($found['areas']) + count($found['cards']);

get_header();
?>
<section class="wrap pt-8 pb-10 text-center lg:pt-14 lg:pb-12">
    <nav aria-label="Pfad" class="text-label text-muted">
        <ol class="flex items-center justify-center gap-1.5">
            <?php // A small line, but a finger gets 44 px: a pseudo-element around the word, as on the area pages. ?>
            <li><a href="<?php echo esc_url(home_url('/')); ?>" class="relative rounded-sm transition-colors after:absolute after:-inset-x-1.5 after:-inset-y-3.5 hover:text-ink">Start</a></li>
            <li aria-hidden="true">›</li>
            <li aria-current="page" class="text-ink">Suche</li>
        </ol>
    </nav>
    <h1 class="text-title mt-4">Suche</h1>
    <?php echo stiqon_search_form($query, 'mx-auto mt-8 max-w-xl'); ?>
</section>

<section class="wrap pb-16 lg:pb-28" aria-labelledby="treffer">
    <h2 id="treffer" class="sr-only">Treffer</h2>

    <?php if ($query !== '' && $found['total'] > 0) : ?>
        <p class="text-label text-center text-muted">
            <?php echo esc_html(sprintf('%d Treffer für „%s“', $found['total'], $query)); ?>
            <?php echo $found['cards'] !== [] ? '· Preise inkl. MwSt., zzgl. Versand' : ''; ?>
        </p>

        <?php if ($found['areas'] !== []) : ?>
            <?php
            // Each area on its tint, as its cards below; its slug is looked up by its page's address.
            // The count goes with the arrow: where the pill breaks, the arrow does not stand alone.
            ?>
            <?php $slugs = array_column(stiqon_areas(), 'slug', 'url'); ?>
            <ul class="mt-6 flex flex-wrap items-center justify-center gap-2">
                <?php foreach ($found['areas'] as $area) : ?>
                    <li>
                        <?php echo stiqon_area_pill(
                            $slugs[$area['url']] ?? '',
                            $area['url'],
                            esc_html('Bereich '.$area['name']).' <span class="inline-flex items-center gap-2 font-normal">'.esc_html($area['note']).stiqon_icon('arrow-right').'</span>',
                        ); ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if ($found['cards'] !== []) : ?>
            <ul class="mt-8 grid grid-cols-2 gap-x-3 gap-y-8 sm:gap-x-4 md:grid-cols-3 lg:mt-10 lg:grid-cols-4">
                <?php foreach ($found['cards'] as $card) : ?>
                    <?php echo stiqon_product_card($card); ?>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if ($found['total'] > $listed) : ?>
            <p class="text-label mx-auto mt-12 max-w-xl text-center text-muted">
                <?php echo esc_html(sprintf('Angezeigt sind die ersten %d Treffer. Mit einem weiteren Wort wird die Suche genauer.', $listed)); ?>
            </p>
        <?php endif; ?>
    <?php else : ?>
        <?php $areas = stiqon_shop_is_concealed() ? [] : stiqon_areas(); ?>
        <div class="mx-auto max-w-3xl text-center">
            <?php if (stiqon_shop_is_concealed()) : ?>
                <?php // Announced on the pages of the shop only: there is nothing to find yet. ?>
                <p class="text-heading">Der Shop öffnet bald.</p>
                <p class="mx-auto mt-2 max-w-xl text-muted">Bis dahin finden Sie hier noch keine Produkte.</p>
            <?php elseif ($query === '') : ?>
                <p class="text-heading">Wonach suchen Sie?</p>
                <p class="mx-auto mt-2 max-w-xl text-muted">Zum Beispiel nach einem Produkt, einem Format oder einem Material: „Visitenkarten“, „DIN A5“, „Kraftpapier“.</p>
            <?php else : ?>
                <p class="text-heading"><?php echo esc_html(sprintf('Zu „%s“ haben wir nichts gefunden.', $query)); ?></p>
                <p class="mx-auto mt-2 max-w-xl text-muted">Versuchen Sie es mit einem anderen Wort – etwa einem Produkt, einem Format oder einem Material.</p>
            <?php endif; ?>
            <?php if ($areas !== []) : ?>
                <?php // Named by the area alone: "Alle Briefpapier" or "Alle Werbetechnik" is no German. Each on its tint. ?>
                <p class="text-label mt-8 text-muted">Oder sehen Sie sich in einem Bereich um:</p>
                <ul class="mt-4 flex flex-wrap items-center justify-center gap-2">
                    <?php foreach ($areas as $area) : ?>
                        <li><?php echo stiqon_area_pill($area['slug'], $area['url'], esc_html($area['label'])); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>
<?php
get_footer();
