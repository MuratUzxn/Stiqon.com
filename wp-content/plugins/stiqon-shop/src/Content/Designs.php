<?php

namespace Stiqon\Shop\Content;

use Stiqon\Shop\Catalog\Areas;
use WP_Comment;
use WP_Post;
use WP_Query;
use WP_Term;

/**
 * Designs: ready-made motifs a visitor can try on the shop's products – the
 * register "Design" beside "Produkte", modelled on mobbin.com's "Apps" and
 * "Sites".
 *
 * Each design has a preview image, a medium it is made for ("Werbemittel":
 * one of the shop's areas – Sticker, Flyer, Plakate … –, the terms carry the
 * slugs of the area pages) and an occasion ("Anlass"). They are listed at /design/, filtered by query arguments
 * (?werbemittel=…&anlass=…) so the filters are plain links, and each has a page
 * of its own at /design/<name>/.
 *
 * Designs are made with an image generator after models found elsewhere. That
 * is why one is shown only once it is published, has its preview image and
 * that very image has been released by a person who checked it is not too close
 * to its models or to anybody's brand (see shown()). Until then it is not
 * listed, not counted in the filters, and its address does not exist.
 */
final class Designs
{
    public const TYPE = 'stiqon_design';

    public const ARCHIVE = 'design';

    /**
     * Werbemittel: one term per area of the shop (Catalog\Areas::all()), with the
     * slug of its page. A term that is no area is kept but counts nowhere.
     */
    public const MEDIUM = 'stiqon_design_medium';

    public const OCCASION = 'stiqon_design_occasion';

    /**
     * The preview image a person checked for similarity and brands and then
     * released: its attachment id. A picture put in afterwards is not the one
     * that was checked, so it needs a release of its own.
     */
    public const RELEASED = '_stiqon_design_released';

    /** Number of the job at Higgsfield the image came from. */
    public const JOB = '_stiqon_design_job';

    /** The models: one per line, an address and its class (A or B). */
    public const MODELS = '_stiqon_design_models';

    /** What the person who checked the design noted. */
    public const REVIEW = '_stiqon_design_review';

    /** Query arguments of the list's filters. */
    public const FILTERS = ['werbemittel' => self::MEDIUM, 'anlass' => self::OCCASION];

    public const PER_PAGE = 24;

    /** Preview of a design: fitted into 4 to 5, never cropped – a motif loses nothing at its edges. */
    public const IMAGE = 'stiqon-design';

    /** Says which addresses WordPress has learnt from this class; changes when they do. */
    private const RULES = 'design-1';

    private const RULES_OPTION = 'stiqon_shop_design_rules';

    /** Which areas the media were last made for; changes when the theme names others. */
    private const MEDIA_OPTION = 'stiqon_shop_design_media';

    private const NONCE = 'stiqon_design_provenance';

    /**
     * A number no post and no term has: what WordPress is asked about instead
     * of one the visitor must not learn of (byNumber(), asked(),
     * DesignsRestGate::byNumber()). Not 0, which WordPress takes for "none" in
     * places – a list of terms with ?post=0 is the whole list, and an embed of
     * post 0 is one of the page that asks.
     */
    public const NOWHERE = PHP_INT_MAX;

    /**
     * The query variables in which a request names a post by its number – also
     * where the permalinks hold numbers, which WordPress reads into them.
     */
    private const NUMBERS = ['p', 'page_id', 'attachment_id', 'subpost_id'];

    /** @var list<int>|null */
    private static ?array $shownIds = null;

    /** @var array{designs: list<int>, images: list<int>}|null */
    private static ?array $hidden = null;

    /** @var list<array<string, list<string>>>|null */
    private static ?array $shownTerms = null;

    public static function register(): void
    {
        add_action('init', [self::class, 'types']);
        add_action('init', [self::class, 'media'], 11);
        add_action('delete_'.self::MEDIUM, [self::class, 'forgetMedia']);
        add_action('edited_'.self::MEDIUM, [self::class, 'forgetMedia']);
        add_action('init', [self::class, 'learnAddresses'], 99);
        add_action('after_setup_theme', [self::class, 'imageSize']);
        add_filter('request', [self::class, 'byNumber']);
        add_filter('the_posts', [self::class, 'onlyShown'], 10, 2);
        add_filter('redirect_canonical', [self::class, 'noWayToHidden'], 10, 2);
        add_filter('old_slug_redirect_post_id', [self::class, 'noOldAddress']);
        add_filter('attachment_link', [self::class, 'pictureAddress'], 10, 2);
        add_action('wp_loaded', [self::class, 'commentByNumber']);
        add_filter('woocommerce_add_to_cart_product_id', [self::class, 'cartByNumber']);
        add_action('admin_init', [self::class, 'ajaxByNumber']);
        add_action('pre_get_posts', [self::class, 'listed']);
        add_action('save_post_'.self::TYPE, [self::class, 'forgetShown']);
        add_action('deleted_post', [self::class, 'forgetShown']);
        add_filter('wp_sitemaps_post_types', [self::class, 'notInSitemap']);
        DesignsRestGate::register();
        add_filter('oembed_request_post_id', [self::class, 'noEmbed']);
        add_filter('use_block_editor_for_post_type', [self::class, 'classicForm'], 10, 2);
        add_action('edit_form_after_title', [self::class, 'hint']);
        add_action('add_meta_boxes_'.self::TYPE, [self::class, 'metaBox']);
        add_action('save_post_'.self::TYPE, [self::class, 'saveProvenance'], 10, 2);
        add_filter('manage_'.self::TYPE.'_posts_columns', [self::class, 'columns']);
        add_action('manage_'.self::TYPE.'_posts_custom_column', [self::class, 'column'], 10, 2);
    }

    public static function types(): void
    {
        register_post_type(self::TYPE, [
            'labels' => [
                'name' => 'Designs',
                'singular_name' => 'Design',
                'menu_name' => 'Designs',
                'add_new' => 'Hinzufügen',
                'add_new_item' => 'Design hinzufügen',
                'edit_item' => 'Design bearbeiten',
                'new_item' => 'Neues Design',
                'view_item' => 'Design ansehen',
                'view_items' => 'Designs ansehen',
                'search_items' => 'Designs durchsuchen',
                'not_found' => 'Noch keine Designs.',
                'not_found_in_trash' => 'Keine Designs im Papierkorb.',
                'all_items' => 'Alle Designs',
                'archives' => 'Designs',
                'featured_image' => 'Vorschaubild',
                'set_featured_image' => 'Vorschaubild festlegen',
                'remove_featured_image' => 'Vorschaubild entfernen',
                'use_featured_image' => 'Als Vorschaubild verwenden',
                'item_published' => 'Design veröffentlicht.',
                'item_updated' => 'Design aktualisiert.',
            ],
            'description' => 'Vorlagen, die Besucher auf den Produkten des Shops ausprobieren.',
            'public' => true,
            // The shop's search looks through the assortment, not through posts (README "Suche").
            'exclude_from_search' => true,
            'show_in_nav_menus' => false,
            'show_in_rest' => true,
            'rest_controller_class' => DesignsRest::class,
            'has_archive' => self::ARCHIVE,
            'rewrite' => ['slug' => self::ARCHIVE, 'with_front' => false, 'feeds' => false],
            'menu_position' => 27,
            'menu_icon' => 'dashicons-art',
            'supports' => ['title', 'editor', 'thumbnail', 'excerpt'],
        ]);

        $taxonomy = static fn (string $plural, string $singular, string $hint): array => [
            'labels' => [
                'name' => $plural,
                'singular_name' => $singular,
                'menu_name' => $plural,
                'all_items' => 'Alle: '.$plural,
                'edit_item' => $singular.' bearbeiten',
                'add_new_item' => $singular.' hinzufügen',
                'search_items' => $plural.' durchsuchen',
                'not_found' => 'Nichts gefunden.',
                'separate_items_with_commas' => $hint,
                'choose_from_most_used' => 'Aus den meistgenutzten wählen',
            ],
            // Filtered views are the list with a query argument; a page per term would be a
            // second, unstyled list of the same designs.
            'public' => false,
            'show_ui' => true,
            'show_in_rest' => true,
            'show_admin_column' => true,
            'hierarchical' => false,
            'rewrite' => false,
            'query_var' => false,
        ];

        register_taxonomy(self::MEDIUM, self::TYPE, [
            // The areas to tick, instead of a box for any word: a medium the shop has no area for leads nowhere.
            'meta_box_cb' => [self::class, 'mediaBox'],
            'meta_box_sanitize_cb' => 'taxonomy_meta_box_sanitize_cb_checkboxes',
            // Quick edit would offer the free box again.
            'show_in_quick_edit' => false,
        ] + $taxonomy('Werbemittel', 'Werbemittel', 'Einer der Bereiche des Shops.'));
        register_taxonomy(self::OCCASION, self::TYPE, $taxonomy('Anlässe', 'Anlass', 'Zum Beispiel „Eröffnung“ oder „Feier“.'));
    }

    /**
     * WordPress keeps the list of addresses it answers to. It has to rebuild
     * that list once after the designs got their addresses – on a new
     * installation as well as after an update of the plugin – and once more
     * when it was rebuilt without them while the plugin was off (Addresses).
     */
    public static function learnAddresses(): void
    {
        Addresses::learn(self::RULES_OPTION, self::RULES, self::ARCHIVE);
    }

    /**
     * There is a medium for every area of the shop, named like the area: the
     * editor offers them to tick. Made once for the areas the theme names, and
     * again when it names others or a medium was deleted or given another slug
     * (forgetMedia()); a medium that was renamed keeps its name.
     */
    public static function media(): void
    {
        $areas = Areas::all();
        $made = md5((string) wp_json_encode($areas));

        if ($areas === [] || get_option(self::MEDIA_OPTION) === $made) {
            return;
        }

        foreach ($areas as $slug => $name) {
            // By slug alone: term_exists() would also take a medium of the same name whose slug was changed.
            if (! get_term_by('slug', $slug, self::MEDIUM) instanceof WP_Term) {
                wp_insert_term($name, self::MEDIUM, ['slug' => $slug]);
            }
        }

        update_option(self::MEDIA_OPTION, $made);
    }

    /**
     * A medium deleted, or given another slug, under Designs › Werbemittel: its
     * area would be missing from every design's box for good, because the terms
     * are made only when the areas change. Forgetting what was made has the next
     * request make it again – under the area's name and slug.
     */
    public static function forgetMedia(): void
    {
        delete_option(self::MEDIA_OPTION);
    }

    /**
     * The terms of a medium that are areas, in the areas' order; others are
     * left out. Without a theme that names areas, every term counts, in the
     * order given.
     *
     * @param  list<array{slug: string, name: string}>  $terms
     * @param  array<string, string>  $areas  slug => name, as Catalog\Areas::all()
     * @return list<array{slug: string, name: string}>
     */
    public static function inAreaOrder(array $terms, array $areas): array
    {
        if ($areas === []) {
            return array_values($terms);
        }

        $bySlug = array_column($terms, null, 'slug');
        $list = [];

        foreach (array_keys($areas) as $slug) {
            if (isset($bySlug[$slug])) {
                $list[] = $bySlug[$slug];
            }
        }

        return $list;
    }

    /**
     * For when the plugin is switched off. WordPress keeps the addresses it has
     * learnt until something makes it rebuild its list: /design/ and every
     * address below it would go on answering – with the front page, as the type
     * is gone – instead of "not found". So the list goes, and WordPress builds
     * it anew, without the plugin, on the next request; switched on again, the
     * plugin teaches the addresses anew.
     *
     * Dropped rather than rebuilt here: a rebuild keeps, for the rest of the
     * request, the addresses below every type registered at the time, and
     * taking a type out afterwards takes out only the address of its list.
     * References::forgetAddresses() has rebuilt the list before this runs (the
     * hooks run in the order Plugin::boot() adds them), while the designs were
     * still registered – a second rebuild would keep /design/<name>/.
     */
    public static function forgetAddresses(): void
    {
        unregister_post_type(self::TYPE);
        delete_option('rewrite_rules');
        delete_option(self::RULES_OPTION);
    }

    public static function imageSize(): void
    {
        add_theme_support('post-thumbnails');
        add_image_size(self::IMAGE, 800, 1000, false);
    }

    /**
     * Whether a design is shown: published, with its preview image, and that
     * image released after the checks for similarity and brands. Everything
     * else about the designs follows this one rule.
     *
     * @param  int  $image  attachment id of the preview image, 0 for none
     * @param  mixed  $released  what RELEASED holds: the id of the image that was released
     */
    public static function shown(string $status, int $image, mixed $released): bool
    {
        return self::reason($status, $image, $released) === null;
    }

    /**
     * Why a design is not shown – for the administration – or null when it is.
     */
    public static function reason(string $status, int $image, mixed $released): ?string
    {
        $released = is_int($released) || is_string($released) ? (string) $released : '';

        return match (true) {
            $status !== 'publish' => 'nicht veröffentlicht',
            $image <= 0 => 'das Vorschaubild fehlt',
            $released === '' => 'nicht freigegeben',
            $released !== (string) $image => 'neues Vorschaubild, nicht freigegeben',
            default => null,
        };
    }

    /**
     * The filter value a visitor asked for, if it is one the list offers; any
     * other – unknown, misspelt, or a term without a shown design – means no filter.
     *
     * @param  list<string>  $offered
     */
    public static function pick(mixed $asked, array $offered): ?string
    {
        return is_string($asked) && $asked !== '' && in_array($asked, $offered, true) ? $asked : null;
    }

    public static function isShown(int $id): bool
    {
        return get_post_type($id) === self::TYPE
            && self::shown((string) get_post_status($id), self::image($id), get_post_meta($id, self::RELEASED, true));
    }

    /** The preview image of a design, 0 for none – read from its fields, without loading the post. */
    private static function image(int $id): int
    {
        $image = get_post_meta($id, '_thumbnail_id', true);

        return is_numeric($image) ? (int) $image : 0;
    }

    /**
     * Ids of all shown designs, newest first. Remembered for the request: the
     * list, its filters and the explore block all ask. A query can only name
     * the candidates – whether the released image is the current one compares
     * two fields – so shown() decides, with the fields of all of them read at once.
     *
     * @return list<int>
     */
    public static function shownIds(): array
    {
        if (self::$shownIds === null) {
            $candidates = array_map('intval', get_posts([
                'post_type' => self::TYPE,
                'post_status' => 'publish',
                'numberposts' => -1,
                'fields' => 'ids',
                'meta_query' => [
                    'relation' => 'AND',
                    ['key' => '_thumbnail_id', 'compare' => 'EXISTS'],
                    ['key' => self::RELEASED, 'compare' => 'EXISTS'],
                ],
            ]));

            if ($candidates !== []) {
                update_meta_cache('post', $candidates);
            }

            self::$shownIds = array_values(array_filter(
                $candidates,
                static fn (int $id): bool => self::shown('publish', self::image($id), get_post_meta($id, self::RELEASED, true)),
            ));
        }

        return self::$shownIds;
    }

    public static function forgetShown(): void
    {
        self::$shownIds = null;
        self::$hidden = null;
        self::$shownTerms = null;
    }

    /**
     * What WordPress would hand out to anybody but the shop does not show: every
     * design that is not shown, whatever its state – published and waiting for
     * its release, a draft, one waiting for review or for its date, a private
     * one, one in the bin –, and the pictures that belong to them alone: the
     * preview of each and what was uploaded for it. A picture still waits for
     * the checks as long as its design does. WordPress itself keeps back only
     * the pictures uploaded for an unpublished post: one chosen from the media
     * library counts as published wherever it is used.
     *
     * Remembered for the request (forgetShown()). Visitors' requests of the
     * interface ask – the media library, the search, the list of comments –,
     * and embeds, the pages of pictures, requests that name a picture by
     * number, a comment of one in the administration's requests, and lists of
     * designs among other posts. One query names the designs with the
     * pictures uploaded for them, one reads their previews.
     *
     * @return array{designs: list<int>, images: list<int>}
     */
    public static function hidden(): array
    {
        global $wpdb;

        if (self::$hidden === null) {
            $shown = array_flip(self::shownIds());
            $designs = [];
            $uploaded = [];

            // A row for each design in any state and each picture uploaded for it – or none.
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT design.ID AS design, picture.ID AS picture FROM {$wpdb->posts} AS design"
                ." LEFT JOIN {$wpdb->posts} AS picture ON picture.post_parent = design.ID AND picture.post_type = 'attachment'"
                .' WHERE design.post_type = %s',
                self::TYPE,
            ));

            foreach (is_array($rows) ? $rows : [] as $row) {
                if (! isset($shown[(int) $row->design])) {
                    $designs[(int) $row->design] = (int) $row->design;

                    if ($row->picture !== null) {
                        $uploaded[] = (int) $row->picture;
                    }
                }
            }

            $designs = array_values($designs);
            $images = [];

            if ($designs !== []) {
                update_meta_cache('post', [...$designs, ...self::shownIds()]);

                $previews = array_map(static fn (int $id): int => self::image($id), $designs);
                // A picture a shown design uses as well is out there already.
                $used = array_map(static fn (int $id): int => self::image($id), self::shownIds());

                $images = array_values(array_diff(array_unique(array_filter([...$uploaded, ...$previews])), $used));
            }

            self::$hidden = ['designs' => $designs, 'images' => $images];
        }

        return self::$hidden;
    }

    /**
     * Whether a post belongs to what the shop does not show: such a design, or
     * a picture of one – for the front end, embeds and the interface alike. On
     * the front end's preview, whoever may edit it may still look at it before
     * releasing it.
     */
    private static function isHidden(WP_Post $post, ?WP_Query $query = null): bool
    {
        $hidden = match ($post->post_type) {
            self::TYPE => ! in_array($post->ID, self::shownIds(), true),
            'attachment' => in_array($post->ID, self::hidden()['images'], true),
            default => false,
        };

        return $hidden && ! ($query !== null && $query->is_preview() && current_user_can('edit_post', $post->ID));
    }

    /**
     * Whether the visitor must not learn of a post by its number: a design the
     * shop does not show, or a picture of one – unless they may edit it. An
     * autosave counts as its design: WordPress forwards from its number to
     * the design's address, and takes comments for one.
     */
    public static function unknown(int $id): bool
    {
        $post = $id > 0 ? get_post($id) : null;

        if ($post instanceof WP_Post && $post->post_type === 'revision') {
            $post = $post->post_parent > 0 ? get_post($post->post_parent) : null;
        }

        return $post instanceof WP_Post && self::isHidden($post) && ! current_user_can('edit_post', $post->ID);
    }

    /**
     * Whether the visitor may see what the shop keeps back in WordPress'
     * interface, in the administration's requests, and in the comment a reply
     * through the comment form answers (comment_parent): those who write.
     */
    public static function seesAll(): bool
    {
        return current_user_can('edit_posts');
    }

    /**
     * Terms of a taxonomy that at least one shown design carries – what the
     * filters and the explore block offer. Media only where they are areas, in
     * the areas' order; occasions by name.
     *
     * @return list<array{slug: string, name: string}>
     */
    public static function terms(string $taxonomy): array
    {
        $ids = self::shownIds();

        if ($ids === []) {
            return [];
        }

        $terms = get_terms([
            'taxonomy' => $taxonomy,
            'object_ids' => $ids,
            'hide_empty' => false,
            'orderby' => $taxonomy === self::MEDIUM ? 'term_id' : 'name',
        ]);

        $list = self::plain(is_array($terms) ? $terms : []);

        return $taxonomy === self::MEDIUM ? self::inAreaOrder($list, Areas::all()) : $list;
    }

    /**
     * The terms of a filter that lead somewhere within the other filter's
     * choice: with an occasion chosen, the media its shown designs are made
     * for, and the other way round. A choice that would show no design is not
     * offered; the current entry always is, so it never vanishes from under the
     * visitor. Read from the terms of all shown designs, fetched once.
     *
     * @param  array{werbemittel?: ?string, anlass?: ?string}  $selection
     * @return list<array{slug: string, name: string}>
     */
    public static function offered(string $taxonomy, array $selection): array
    {
        $argument = array_search($taxonomy, self::FILTERS, true);

        if ($argument === false) {
            return [];
        }

        $other = $argument === 'werbemittel' ? 'anlass' : 'werbemittel';

        // Without a choice in the other filter every term leads somewhere: the unfiltered list, the one
        // visited most, does not pay for the pairs it would not use.
        if (($selection[$other] ?? null) === null) {
            return self::terms($taxonomy);
        }

        return self::within(self::terms($taxonomy), self::shownTerms(), $taxonomy, self::FILTERS[$other], $selection[$other], $selection[$argument] ?? null);
    }

    /**
     * See offered(): the terms that shown designs carry together with the
     * other filter's term, and the current one.
     *
     * @param  list<array{slug: string, name: string}>  $terms  what the filter offers without the other
     * @param  list<array<string, list<string>>>  $designs  the slugs each shown design carries, by taxonomy
     * @param  ?string  $within  the other filter's term; null offers every term
     * @param  ?string  $current  this filter's term
     * @return list<array{slug: string, name: string}>
     */
    public static function within(array $terms, array $designs, string $taxonomy, string $other, ?string $within, ?string $current): array
    {
        if ($within === null) {
            return $terms;
        }

        $carried = [];

        foreach ($designs as $design) {
            if (in_array($within, $design[$other] ?? [], true)) {
                $carried += array_fill_keys($design[$taxonomy] ?? [], true);
            }
        }

        return array_values(array_filter(
            $terms,
            static fn (array $term): bool => isset($carried[$term['slug']]) || $term['slug'] === $current,
        ));
    }

    /**
     * The media and occasions of every shown design, in one query, remembered
     * for the request like shownIds(). Nothing is asked per card.
     *
     * @return list<array<string, list<string>>>  per design: taxonomy => slugs
     */
    private static function shownTerms(): array
    {
        if (self::$shownTerms === null) {
            $ids = self::shownIds();
            $terms = $ids === [] ? [] : wp_get_object_terms($ids, array_values(self::FILTERS), ['fields' => 'all_with_object_id', 'update_term_meta_cache' => false]);
            $designs = [];

            foreach (is_array($terms) ? $terms : [] as $term) {
                if ($term instanceof WP_Term) {
                    $designs[(int) $term->object_id][$term->taxonomy][] = $term->slug;
                }
            }

            self::$shownTerms = array_values($designs);
        }

        return self::$shownTerms;
    }

    /**
     * Terms as the theme gets them, each once.
     *
     * @param  array<int, mixed>  $terms
     * @return list<array{slug: string, name: string}>
     */
    private static function plain(array $terms): array
    {
        $list = [];

        foreach ($terms as $term) {
            if ($term instanceof WP_Term) {
                $list[$term->slug] = ['slug' => $term->slug, 'name' => $term->name];
            }
        }

        return array_values($list);
    }

    /**
     * Which filters the current request asks for, among those the list offers.
     *
     * @return array{werbemittel: ?string, anlass: ?string}
     */
    public static function selection(): array
    {
        $selection = [];

        foreach (self::FILTERS as $argument => $taxonomy) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a filter of a public list; only compared with what it offers.
            $asked = isset($_GET[$argument]) ? wp_unslash($_GET[$argument]) : null;
            $selection[$argument] = self::pick($asked, array_column(self::terms($taxonomy), 'slug'));
        }

        return $selection;
    }

    /**
     * Address of the list, optionally filtered.
     *
     * @param  array{werbemittel?: ?string, anlass?: ?string}  $filters
     */
    public static function url(array $filters = []): string
    {
        $url = get_post_type_archive_link(self::TYPE);
        $url = is_string($url) ? $url : home_url('/'.self::ARCHIVE.'/');
        $query = array_filter(array_intersect_key($filters, self::FILTERS), static fn (?string $value): bool => $value !== null && $value !== '');

        return $query === [] ? $url : add_query_arg(array_map('rawurlencode', $query), $url);
    }

    /**
     * A design as the theme shows it. "media" are all its media that are
     * areas, in the areas' order; "medium" is the first of them.
     *
     * @return array{id: int, title: string, url: string, image: int, text: string, medium: ?array{slug: string, name: string}, media: list<array{slug: string, name: string}>, occasion: ?array{slug: string, name: string}, example: bool}
     */
    public static function card(WP_Post $post): array
    {
        $terms = static function (string $taxonomy) use ($post): array {
            $terms = get_the_terms($post, $taxonomy);

            return self::plain(is_array($terms) ? $terms : []);
        };

        // Made for several media, a design is named by the first area in the shop's order. Where it leads
        // is the theme's to say: the first of them whose page is published (stiqon_design_area()).
        $media = self::inAreaOrder($terms(self::MEDIUM), Areas::all());

        return [
            'id' => $post->ID,
            'title' => get_the_title($post),
            'url' => (string) get_permalink($post),
            'image' => (int) get_post_thumbnail_id($post),
            'text' => trim($post->post_excerpt),
            'medium' => $media[0] ?? null,
            'media' => $media,
            'occasion' => $terms(self::OCCASION)[0] ?? null,
            'example' => get_post_meta($post->ID, '_stiqon_example', true) === '1',
        ];
    }

    /**
     * Other shown designs for the same medium – any of its areas –, newest first.
     *
     * @return list<array>  cards as card() returns them
     */
    public static function beside(int $id, int $limit = 3): array
    {
        $terms = wp_get_object_terms($id, self::MEDIUM);
        $media = array_column(self::inAreaOrder(self::plain(is_array($terms) ? $terms : []), Areas::all()), 'slug');
        $others = array_values(array_diff(self::shownIds(), [$id]));

        if ($others === [] || $media === []) {
            return [];
        }

        $posts = get_posts([
            'post_type' => self::TYPE,
            'post_status' => 'publish',
            'post__in' => $others,
            'numberposts' => $limit,
            'orderby' => 'date',
            'order' => 'DESC',
            'tax_query' => [['taxonomy' => self::MEDIUM, 'field' => 'slug', 'terms' => $media]],
        ]);

        self::primeImages($posts);

        return array_map([self::class, 'card'], $posts);
    }

    /**
     * Reads the preview images of designs about to be shown at once – their
     * posts and sizes –, instead of two queries for every card.
     *
     * @param  array<int, mixed>  $posts
     */
    public static function primeImages(array $posts): void
    {
        $images = [];

        foreach ($posts as $post) {
            if ($post instanceof WP_Post) {
                $images[] = self::image($post->ID);
            }
        }

        $images = array_values(array_unique(array_filter($images)));

        if ($images !== []) {
            _prime_post_caches($images, false, true);
        }
    }

    /**
     * Whether a shown design is one of the examples of a local site. Their
     * fields were read along with shownIds(), so this asks the database nothing.
     */
    public static function examples(): bool
    {
        foreach (self::shownIds() as $id) {
            if (get_post_meta($id, '_stiqon_example', true) === '1') {
                return true;
            }
        }

        return false;
    }

    /**
     * A post asked for by its number is more to WordPress than a page: it
     * forwards to the post's address, or to the file of a picture whose page
     * is switched off – also where the request is for robots.txt or a sitemap,
     * which are never "not found" –, and it tidies up the address of a number
     * that does not exist (?preview=true, a stray "&", /index.php). A design
     * that is not shown, or a picture or an autosave of one, asked for by its
     * number is asked for as the number that does not exist (NOWHERE):
     * WordPress answers as for one in every detail, by itself. Whoever may
     * edit it is answered as always.
     *
     * @param  mixed  $vars  the request's query variables
     * @return mixed
     */
    public static function byNumber(mixed $vars): mixed
    {
        if (! is_array($vars) || is_admin() || ! empty($vars['rest_route'])) {
            return $vars;
        }

        $asked = [];

        foreach (self::NUMBERS as $key) {
            if (isset($vars[$key])) {
                $asked[$key] = self::number($key, $vars[$key]);
            }
        }

        foreach ($asked as $key => $id) {
            if (self::unknown($id)) {
                // A string, as WordPress hands every query variable over.
                $vars[$key] = (string) self::missing($id, $asked);
            }
        }

        return $vars;
    }

    /**
     * The number no post has that WordPress is asked about instead of $id:
     * NOWHERE – unless the request names a larger number beside it. WordPress
     * forwards a request that names a picture and a page to the post of the
     * larger number of the two (redirect_canonical()), and one that does not
     * exist must lose there as $id would: the smallest number no post has, as
     * long as that is smaller.
     *
     * @param  array<string, int>  $asked  the numbers the request names
     */
    private static function missing(int $id, array $asked): int
    {
        global $wpdb;

        $larger = max([0, ...array_values($asked)]);

        if ($larger <= $id) {
            return self::NOWHERE;
        }

        $free = (int) $wpdb->get_var(
            "SELECT MIN(candidate.ID) FROM (SELECT 1 AS ID UNION SELECT ID + 1 FROM {$wpdb->posts}) AS candidate"
            ." LEFT JOIN {$wpdb->posts} AS post ON post.ID = candidate.ID WHERE post.ID IS NULL"
        );

        return $free > 0 && $free < $larger ? $free : self::NOWHERE;
    }

    /**
     * A post's number as WordPress reads it from a query variable
     * (WP_Query::parse_query()): ?p= as it is, where a negative one names
     * none, the others without their sign.
     */
    private static function number(string $key, mixed $value): int
    {
        if (! is_scalar($value)) {
            return 0;
        }

        return $key === 'p' ? (int) $value : absint($value);
    }

    /**
     * A design that is not shown has no address – in no form WordPress has for
     * one: its page, ?p=<id>, its embed (/embed/), a feed, the page of its
     * picture. They all come from the request's main query, so it is taken out
     * of the results there. With nothing left, WordPress answers "not found"
     * by itself. Asked for by its number, it is not even looked for
     * (byNumber()); where WordPress would forward, noWayToHidden() decides.
     *
     * Where the visitor must not learn of such a post, it goes from two more
     * places of the query. One is the post a page's path names (/<name>/,
     * ?pagename=…), which WordPress looks up before the query – a picture of
     * the media library, too – and names in the headers of robots.txt and the
     * sitemaps (shortlink, interface). The other is the number WordPress took
     * from it, from which it forwards to the file of a picture: none, as for
     * a name that leads nowhere.
     *
     * @param  array<int, mixed>  $posts
     * @return array<int, mixed>
     */
    public static function onlyShown(array $posts, WP_Query $query): array
    {
        if (is_admin() || ! $query->is_main_query()) {
            return $posts;
        }

        $shown = [];
        $gone = [];

        foreach ($posts as $post) {
            if ($post instanceof WP_Post && self::isHidden($post, $query)) {
                $gone[] = $post->ID;
            } else {
                $shown[] = $post;
            }
        }

        $named = $query->queried_object ?? null;

        if ($named instanceof WP_Post && self::isHidden($named, $query)) {
            $gone[] = $named->ID;
        }

        foreach (array_filter(array_unique($gone), static fn (int $id): bool => self::unknown($id)) as $id) {
            foreach (self::NUMBERS as $key) {
                if ((int) $query->get($key) === $id) {
                    $query->set($key, 0);
                }
            }

            if ($named instanceof WP_Post && $named->ID === $id) {
                $query->queried_object = null;
                $query->queried_object_id = null;
            }
        }

        return $shown;
    }

    /**
     * Where WordPress forwards a request (redirect_canonical()): to the address
     * of a post asked for by number or by an address that leads nowhere, to the
     * file of a picture whose page is switched off, or to the request's own
     * address, tidied up. A design that is not shown, or a picture of one, is
     * named there only as the request named it – by a number it gave, which
     * WordPress echoes for one that does not exist as well, or by its own path,
     * which WordPress tidies up for one that does not exist as well (tidied()).
     * Any other way to it is none: to its address, or to the file of the
     * picture.
     */
    public static function noWayToHidden(mixed $redirect, mixed $requested = null): mixed
    {
        if (! is_string($redirect) || $redirect === '') {
            return $redirect;
        }

        $requested = is_string($requested) ? $requested : '';

        foreach (array_diff(self::numbers($redirect), self::numbers($requested)) as $id) {
            if (self::unknown($id)) {
                return false;
            }
        }

        $path = (string) wp_parse_url($redirect, PHP_URL_PATH);
        $own = self::tidied((string) wp_parse_url($requested, PHP_URL_PATH));

        // The request's own path, tidied up – most redirects tidy up its query alone –: what it names, it named.
        if (self::tidied($path) === $own) {
            return $redirect;
        }

        // A file only where the media library has one: uploads on a host of their own may have no
        // path, which every address begins with.
        $uploads = wp_get_upload_dir()['baseurl'];
        $files = untrailingslashit((string) wp_parse_url($uploads, PHP_URL_PATH)).'/';
        $file = str_starts_with($path, $files) ? attachment_url_to_postid($uploads.'/'.substr($path, strlen($files))) : 0;

        if ($file > 0) {
            return self::unknown($file) ? false : $redirect;
        }

        $id = self::postAt($path);

        return $id > 0 && self::unknown($id) && self::postAt($own) !== $id ? false : $redirect;
    }

    /**
     * The path of an address as WordPress tidies it up before it forwards there
     * (redirect_canonical()): without non-breaking spaces, "/index.php" and
     * punctuation at its end, without "/index.php/" where the permalinks do not
     * need it, with one slash where there are several – and without the
     * endings of a page of a list, a page of comments or a feed (/page/2/,
     * /comment-page-2/, /feed/, /comments/rss2/ …), which it strips one after
     * the other where the request asks for such a page (?paged=, ?cpage=),
     * robots.txt and the sitemaps' stylesheet included; a feed's name it
     * strips from inside the path as well (/<name>/rss/<more>/comment-page-2/).
     * WordPress hands the request over with its octets in lower case (%2c),
     * and adds the slash at the end or takes it away by the kind of page; so
     * both go here. It does some of these before others, and the rest when it
     * is asked for the address it forwarded to: here each is done until none
     * changes the path. What is left is all the request named.
     */
    private static function tidied(string $path): string
    {
        global $wp_rewrite;

        return self::tidiedPath($path, $wp_rewrite->index, $wp_rewrite->using_index_permalinks(), $wp_rewrite->pagination_base, $wp_rewrite->comments_pagination_base);
    }

    /**
     * tidied() for WordPress' name of the file its addresses start from
     * (index.php), whether the permalinks go through that file, and its names
     * for a further page of a list and of comments (WP_Rewrite).
     *
     * WordPress tidies the end up one layer at a time, and a path can end in
     * thousands of layers ("/!/!/!…", "/page/2!/page/2!…"): a round over the
     * whole path for each of them would take time in proportion to the path's
     * length times its layers, on every redirect of any address. So a round
     * looks at the end alone – no tidy-up of the end reaches back further than
     * its own few characters, a page's number and the slashes after them
     * (endOf()) – and goes over the whole path only while a tidy-up would
     * change its middle as well (untidy()). The path comes out as if every
     * tidy-up went over the whole of it in every round; the tests check this
     * against doing just that.
     */
    public static function tidiedPath(string $path, string $index, bool $throughIndex, string $paging, string $commentsPaging): string
    {
        // The tidy-ups of the end, each with how far back its match reaches before a page's number and the
        // slashes after (endOf()). WordPress' own list of punctuation, in its order (canonical.php); it reads
        // only the octets in capitals.
        $marks = [' ', '%20', '!', '%21', '"', '%22', "'", '%27', '(', '%28', ')', '%29', ',', '%2C', '.', '%2E', ';', '%3B', '{', '%7B', '}', '%7D', '%E2%80%9C', '%E2%80%9D'];
        $punctuation = ['#('.implode('|', array_map(static fn (string $mark): string => preg_quote($mark, '#'), $marks)).')$#i', max(array_map('strlen', $marks))];
        $front = ['#/'.preg_quote($index, '#').'/*$#', strlen('/'.$index)];
        // WordPress' patterns for paging and feeds (canonical.php): it strips while the path ends in one of
        // them, a feed's name wherever it stands.
        $paged = ['#/'.preg_quote($paging, '#').'/?[0-9]+?(/+)?$#', strlen('/'.$paging.'/')];
        $feed = ['#/(comments/?)?(feed|rss2?|rdf|atom)(/+)?$#', strlen('/comments/atom')];
        $commented = ['#/'.preg_quote($commentsPaging, '#').'-[0-9]+?(/+)?$#', strlen('/'.$commentsPaging.'-')];

        $path = (string) preg_replace_callback('/%[0-9a-f]{2}/i', static fn (array $octet): string => strtolower($octet[0]), $path);
        // The path tidied so far is the first $end characters of $path: a tidy-up of the end only cuts it
        // short, and where it puts a slash in place of what it takes, that is the slash it begins with.
        $end = strlen($path);
        [$feedsInside, $indexInside, $doubleSlashes] = self::untidy($path, $index);

        do {
            $before = $end;

            while (self::endsIn($path, $end, '%c2%a0')) {
                $end -= strlen('%c2%a0');
            }

            while (self::endOf($paged, $path, $end) !== null || self::endOf($feed, $path, $end) !== null || self::endOf($commented, $path, $end) !== null) {
                if (($at = self::endOf($paged, $path, $end)) !== null) {
                    $end = $at + 1;
                }

                if ($feedsInside) {
                    $path = (string) preg_replace('#/(comments/?)?(feed|rss2?|rdf|atom)(/+|$)#', '/', substr($path, 0, $end));
                    $end = strlen($path);
                    [$feedsInside, $indexInside, $doubleSlashes] = self::untidy($path, $index);
                } elseif (($at = self::endOf($feed, $path, $end)) !== null) {
                    $end = $at + 1;
                }

                if (($at = self::endOf($commented, $path, $end)) !== null) {
                    $end = $at + 1;
                }
            }

            if (($at = self::endOf($front, $path, $end)) !== null) {
                $end = $at + 1;
            }

            while (($at = self::endOf($punctuation, $path, $end)) !== null) {
                $end = $at;
            }

            // WordPress takes "/index.php/" out wherever it stands. At the end, the tidy-up of the front above
            // has taken it off already; anywhere else – also where an end was cut off it since –,
            // untidy() has seen it.
            if (! $throughIndex && $indexInside) {
                $path = str_replace('/'.$index.'/', '/', substr($path, 0, $end));
                $end = strlen($path);
                [$feedsInside, $indexInside, $doubleSlashes] = self::untidy($path, $index);
            }

            if ($doubleSlashes) {
                $path = (string) preg_replace('#/+#', '/', substr($path, 0, $end));
                $end = strlen($path);
                [$feedsInside, $indexInside, $doubleSlashes] = self::untidy($path, $index);
            }

            // As untrailingslashit().
            $end -= self::trailing($path, $end, '/\\');
        } while ($end < $before);

        return substr($path, 0, $end);
    }

    /**
     * What in the middle of a path a tidy-up would change, not only at its
     * end: a feed's name with more after it, "/index.php/" with more after it,
     * and repeated slashes. A tidy-up of the end cannot bring any of these
     * about; one of the middle goes over the whole path while there is one.
     *
     * @return array{bool, bool, bool}
     */
    private static function untidy(string $path, string $index): array
    {
        return [
            preg_match('#/(comments/?)?(feed|rss2?|rdf|atom)/+[^/]#', $path) === 1,
            str_contains(substr($path, 0, -1), '/'.$index.'/'),
            str_contains($path, '//'),
        ];
    }

    /**
     * Where a tidy-up's pattern, which is anchored at the end, matches the
     * first $end characters of $path: the start of its match, or null. Looked
     * for among the last characters alone – the tidy-up's reach, and a number
     * and the slashes at the end –, which hold every match it can have: a
     * round then takes as long as the end it tidies, however long the path.
     *
     * @param  array{string, int}  $tidy  the pattern, and how far back its match reaches before a number and slashes
     */
    private static function endOf(array $tidy, string $path, int $end): ?int
    {
        [$pattern, $reach] = $tidy;
        $slashes = self::trailing($path, $end, '/');
        $from = max(0, $end - $slashes - self::trailing($path, $end - $slashes, '0123456789') - $reach);

        return preg_match($pattern, substr($path, $from, $end - $from), $match, PREG_OFFSET_CAPTURE) === 1 ? $from + $match[0][1] : null;
    }

    /**
     * Whether the first $end characters of $path end in $text.
     */
    private static function endsIn(string $path, int $end, string $text): bool
    {
        return $end >= strlen($text) && substr_compare($path, $text, $end - strlen($text), strlen($text)) === 0;
    }

    /**
     * How many of the first $end characters of $path, counted from the last,
     * are among $characters.
     */
    private static function trailing(string $path, int $end, string $characters): int
    {
        $count = 0;

        while ($count < $end && str_contains($characters, $path[$end - $count - 1])) {
            $count++;
        }

        return $count;
    }

    /**
     * The numbers of posts the query of an address names, read as WordPress
     * reads them.
     *
     * @return list<int>
     */
    private static function numbers(string $url): array
    {
        parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);

        return array_values(array_filter(array_map(static fn (string $key): int => self::number($key, $query[$key] ?? null), self::NUMBERS)));
    }

    /**
     * The post – a design, a picture, a page … – a path leads to, as
     * WordPress' rules read it: on the shop's own host, whatever host the
     * address names, as WordPress keeps the visitor's in a redirect.
     */
    private static function postAt(string $path): int
    {
        return url_to_postid((string) preg_replace('#^([a-z][a-z0-9+.-]*://[^/]*).*$#i', '$1', home_url()).$path);
    }

    /**
     * WordPress remembers the old address of a published post that was given a
     * new one, and forwards from there (wp_old_slug_redirect(), before the guess
     * above): a design renamed while it waits for its release would give its new
     * address away, and so would its picture.
     */
    public static function noOldAddress(mixed $id): mixed
    {
        return is_numeric($id) && self::unknown((int) $id) ? 0 : $id;
    }

    /**
     * A picture's address leads through the post it was uploaded for:
     * /design/<design>/<picture>/. A picture a shown design uses may have been
     * uploaded for one that is not shown, and its address would give that one
     * away – wherever WordPress names it: a redirect, an embed, the head of its
     * page, the interface. To whoever may not learn of that design, the picture
     * has the address WordPress gives one whose post is not there.
     */
    public static function pictureAddress(mixed $link, mixed $id): mixed
    {
        $post = is_numeric($id) ? get_post((int) $id) : null;

        return $post instanceof WP_Post && self::unknown($post->post_parent) ? home_url('/?attachment_id='.$post->ID) : $link;
    }

    /**
     * A post's number as WordPress is to be asked about it on the shop's side
     * doors and in WordPress' interface: the number that does not exist
     * (NOWHERE) where the visitor must not learn of the post, otherwise the
     * visitor's own.
     */
    public static function asked(mixed $id): mixed
    {
        return is_numeric($id) && self::unknown((int) $id) ? self::NOWHERE : $id;
    }

    /**
     * The same for a field of a form WordPress reads itself ($_POST), read as
     * it reads a number: the field names the number that does not exist
     * instead, before WordPress reads it.
     */
    private static function askedInForm(string $field): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the number is only compared; WordPress checks the form.
        $value = $_POST[$field] ?? null;

        if (is_scalar($value) && self::asked((int) wp_unslash($value)) === self::NOWHERE) {
            $_POST[$field] = (string) self::NOWHERE;
        }
    }

    /**
     * WordPress' form for comments (wp-comments-post.php) names its post by
     * number, and answers for one that exists – a design included – that its
     * comments are closed, for one that does not with nothing. A design that
     * is not shown, or a picture of one, is named as the number that does not
     * exist (NOWHERE) before WordPress reads the form, so it answers as for
     * one by itself. Reviews of products go through the same form, untouched.
     *
     * The comment a reply answers (comment_parent) WordPress looks up before
     * the post, for anybody: one that does not exist it refuses, one that does
     * it lets through. To whoever may not see what the shop keeps back
     * (seesAll()), a comment of such a design or picture is one that does not
     * exist there (commentOfKnown()), as in the administration's requests.
     */
    public static function commentByNumber(): void
    {
        if (($GLOBALS['pagenow'] ?? '') !== 'wp-comments-post.php') {
            return;
        }

        self::askedInForm('comment_post_ID');

        if (! self::seesAll()) {
            add_filter('get_comment', [self::class, 'commentOfKnown']);
        }
    }

    /**
     * WooCommerce's cart takes a product by number, and where it cannot add
     * it, answers with the address of whatever post has that number
     * (?wc-ajax=add_to_cart) – for a number that does not exist with none. A
     * design that is not shown, or a picture of one, is asked about as the
     * number that does not exist (NOWHERE), so WooCommerce answers as for one.
     */
    public static function cartByNumber(mixed $id): mixed
    {
        return self::asked($id);
    }

    /**
     * WordPress' administration answers the requests of its pages
     * (admin-ajax.php) for anybody logged in – a customer as well. Some take a
     * post or a comment by number and look it up before they ask whether the
     * visitor may, and so tell one that exists from one that does not:
     * unlocking a post after editing (wp-remove-post-lock), deleting and
     * approving a comment (delete-comment, dim-comment). To whoever may not see
     * what the shop keeps back (seesAll()), a design that is not shown, or a
     * picture of one, is the number that does not exist there, and a comment
     * of it a comment that does not exist (commentOfKnown()): WordPress
     * answers as for those by itself.
     *
     * The editor's preview of media (parse-media-shortcode) shows any picture
     * by its number, and the pictures uploaded for any post (a gallery), to
     * whoever asks. It is the editor's: to anybody else it is refused, as
     * WordPress refuses a preview it does not make – whatever it names.
     */
    public static function ajaxByNumber(): void
    {
        if (! wp_doing_ajax() || self::seesAll()) {
            return;
        }

        add_filter('get_comment', [self::class, 'commentOfKnown']);

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only compared; WordPress checks the request.
        $action = $_POST['action'] ?? null;

        if ($action === 'wp-remove-post-lock') {
            self::askedInForm('post_ID');
        }

        if ($action === 'parse-media-shortcode') {
            // Where WordPress adds its own handler of the request (admin-ajax.php), and before it.
            add_action('wp_ajax_parse-media-shortcode', static fn () => wp_send_json_error(), 0);
        }
    }

    /**
     * A comment, unless it is one of what the visitor must not learn of: then
     * none, as a comment that does not exist (ajaxByNumber(), commentByNumber()).
     */
    public static function commentOfKnown(mixed $comment): mixed
    {
        return $comment instanceof WP_Comment && self::unknown((int) $comment->comment_post_ID) ? null : $comment;
    }

    /**
     * The list: shown designs only, newest first, 24 to a page, narrowed by
     * the filters the request asks for. Any other list of designs alone (a
     * feed of the type, ?post_type[]=…) holds the shown ones as well, and a
     * list of designs and other posts (?post_type[]=stiqon_design&post_type[]=post)
     * leaves the others out. Both in the query itself, so that WordPress
     * counts and pages what it lists – a page that is there or not tells
     * nothing of what is left out.
     */
    public static function listed(WP_Query $query): void
    {
        if (is_admin() || ! $query->is_main_query() || $query->is_singular()) {
            return;
        }

        $archive = $query->is_post_type_archive(self::TYPE);
        $types = (array) $query->get('post_type');

        if (! $archive && array_values($types) !== [self::TYPE]) {
            if (in_array(self::TYPE, $types, true) || in_array('any', $types, true)) {
                $narrowed = self::without(['post__in' => $query->get('post__in'), 'post__not_in' => $query->get('post__not_in')], self::hidden()['designs']);

                foreach ($narrowed as $key => $value) {
                    $query->set($key, $value);
                }
            }

            return;
        }

        $query->set('post__in', self::shownIds() ?: [0]);

        if (! $archive) {
            return;
        }

        $taxonomies = [];

        foreach (self::selection() as $argument => $slug) {
            if ($slug !== null) {
                $taxonomies[] = ['taxonomy' => self::FILTERS[$argument], 'field' => 'slug', 'terms' => [$slug]];
            }
        }

        $query->set('posts_per_page', self::PER_PAGE);
        $query->set('orderby', ['date' => 'DESC', 'ID' => 'DESC']);

        if ($taxonomies !== []) {
            $query->set('tax_query', ['relation' => 'AND', ...$taxonomies]);
        }
    }

    /**
     * @param  array<string, \WP_Post_Type>  $types
     * @return array<string, \WP_Post_Type>
     */
    public static function notInSitemap(array $types): array
    {
        // Not yet: the first designs are checked one by one, and the list changes while they are.
        unset($types[self::TYPE]);

        return $types;
    }

    /**
     * The arguments of a list for WordPress (WP_Query), without some posts.
     * WordPress ignores "post__not_in" as soon as "post__in" names posts – as
     * the interface's ?include=… does –, so a list that names posts loses them
     * there; with none left, it names the post that does not exist.
     *
     * @param  array<string, mixed>  $arguments
     * @param  list<int>  $ids
     * @return array<string, mixed>
     */
    public static function without(array $arguments, array $ids): array
    {
        if ($ids === []) {
            return $arguments;
        }

        if (! empty($arguments['post__in'])) {
            $arguments['post__in'] = array_values(array_diff(array_map('intval', (array) $arguments['post__in']), $ids)) ?: [0];
        } else {
            $arguments['post__not_in'] = [...array_map('intval', (array) ($arguments['post__not_in'] ?? [])), ...$ids];
        }

        return $arguments;
    }

    /**
     * An embed (oEmbed) would name a design that is not shown and show its
     * picture – asked for by the design's address or by its picture's: its page,
     * ?attachment_id=… or ?p=…. Not for its editors either: an embed is for
     * other pages, which show what the shop shows. It is the embed of the
     * number that does not exist (NOWHERE) – not of 0, for which WordPress
     * embeds the post of the page that asks (get_post()).
     */
    public static function noEmbed(mixed $id): mixed
    {
        $post = is_numeric($id) && (int) $id > 0 ? get_post((int) $id) : null;

        return $post instanceof WP_Post && self::isHidden($post) ? self::NOWHERE : $id;
    }

    /**
     * Title, image, a description, two terms and the provenance: a plain form,
     * no block editor – and with it the hint and the box below the title.
     */
    public static function classicForm(mixed $use, mixed $type): mixed
    {
        return $type === self::TYPE ? false : $use;
    }

    public static function hint(WP_Post $post): void
    {
        if ($post->post_type !== self::TYPE) {
            return;
        }

        echo '<p class="description" style="margin: 12px 0 0">'
            .'Ein Design erscheint im Shop erst, wenn es veröffentlicht ist, ein Vorschaubild hat und dieses Bild unter „Herkunft und Freigabe“ freigegeben ist. Ein neues Vorschaubild braucht eine neue Freigabe. '
            .'Vorschaubild: rechts unter „Vorschaubild“, als PNG, JPEG oder WebP. '
            .esc_html(self::mediaHint())
            .' Anlass: frei, etwa „Eröffnung“.'
            .'</p>';
    }

    /**
     * What the hint says about the medium: the areas by name, as the box offers them.
     */
    public static function mediaHint(): string
    {
        $names = array_values(Areas::all());

        if ($names === []) {
            return 'Werbemittel: wie die Bereichsseiten des Shops.';
        }

        $last = array_pop($names);

        return sprintf(
            'Werbemittel: rechts unter „Werbemittel“ den Bereich des Shops ankreuzen, für den das Design gemacht ist – %s. Bei mehreren führt „Als Motiv ausprobieren“ zum ersten in dieser Reihenfolge.',
            $names === [] ? $last : implode(', ', $names).' oder '.$last,
        );
    }

    /**
     * The box for the medium: one checkbox per area, in the shop's order. A
     * term the design carries that is no area is named – saving takes it away.
     */
    public static function mediaBox(WP_Post $post): void
    {
        $areas = Areas::all();
        $carried = wp_get_object_terms($post->ID, self::MEDIUM);
        $carried = is_array($carried) ? $carried : [];
        $chosen = array_map(static fn (WP_Term $term): int => $term->term_id, array_filter($carried, static fn (mixed $term): bool => $term instanceof WP_Term));

        if ($areas === []) {
            // No theme names the areas: whatever media there are.
            $terms = get_terms(['taxonomy' => self::MEDIUM, 'hide_empty' => false, 'orderby' => 'term_id']);
            $offered = array_values(array_filter(is_array($terms) ? $terms : [], static fn (mixed $term): bool => $term instanceof WP_Term));
        } else {
            $offered = [];

            foreach (array_keys($areas) as $slug) {
                $term = get_term_by('slug', $slug, self::MEDIUM);

                if ($term instanceof WP_Term) {
                    $offered[] = $term;
                }
            }
        }

        // Ticking none and saving takes every medium away; without this field nothing would be sent.
        echo '<input type="hidden" name="tax_input['.esc_attr(self::MEDIUM).'][]" value="0">';
        echo '<fieldset><legend class="screen-reader-text">Werbemittel</legend><ul style="margin: 0">';

        foreach ($offered as $term) {
            echo '<li><label><input type="checkbox" name="tax_input['.esc_attr(self::MEDIUM).'][]" value="'.esc_attr((string) $term->term_id).'"'
                .checked(in_array($term->term_id, $chosen, true), true, false).'> '.esc_html($term->name).'</label></li>';
        }

        echo '</ul></fieldset>';

        $strays = array_filter($carried, static fn (mixed $term): bool => $term instanceof WP_Term && $areas !== [] && ! isset($areas[$term->slug]));

        if ($strays !== []) {
            echo '<p class="description">'.esc_html(sprintf(
                'Kein Bereich des Shops und deshalb ohne Wirkung: %s. Beim Speichern fällt es weg.',
                implode(', ', array_map(static fn (WP_Term $term): string => '„'.$term->name.'“', $strays)),
            )).'</p>';
        }
    }

    public static function metaBox(): void
    {
        add_meta_box('stiqon-design-provenance', 'Herkunft und Freigabe', [self::class, 'provenanceBox'], self::TYPE, 'normal', 'high');
    }

    public static function provenanceBox(WP_Post $post): void
    {
        wp_nonce_field(self::NONCE, self::NONCE);

        $job = (string) get_post_meta($post->ID, self::JOB, true);
        $models = (string) get_post_meta($post->ID, self::MODELS, true);
        $review = (string) get_post_meta($post->ID, self::REVIEW, true);
        $image = self::image($post->ID);
        $release = get_post_meta($post->ID, self::RELEASED, true);
        $release = is_int($release) || is_string($release) ? (string) $release : '';
        // Ticked only for the picture that was released; another one waits for its own check.
        $released = $release !== '' && $release === (string) $image;

        echo '<p><label for="stiqon-design-job"><strong>Higgsfield-Auftragsnummer</strong></label><br>'
            .'<input type="text" class="regular-text" id="stiqon-design-job" name="stiqon_design[job]" value="'.esc_attr($job).'"></p>';

        echo '<p><label for="stiqon-design-models"><strong>Vorbilder</strong></label><br>'
            .'<textarea class="large-text code" rows="4" id="stiqon-design-models" name="stiqon_design[models]" aria-describedby="stiqon-design-models-hint">'.esc_textarea($models).'</textarea>'
            .'<span class="description" id="stiqon-design-models-hint">Eines je Zeile: Adresse und Klasse, etwa „https://example.com/vorlage A“. A: Anregung für Stil oder Aufbau. B: enges Vorbild – dann ist die Prüfung besonders gründlich.</span></p>';

        echo '<p><label for="stiqon-design-review"><strong>Prüfnotiz</strong></label><br>'
            .'<textarea class="large-text" rows="3" id="stiqon-design-review" name="stiqon_design[review]">'.esc_textarea($review).'</textarea></p>';

        echo '<p><label><input type="checkbox" name="stiqon_design[released]" value="1"'.checked($released, true, false).'> '
            .'<strong>Freigegeben: Ähnlichkeits- und Markenprüfung erledigt</strong></label>'
            // Which picture the tick was given for when the form was drawn: one exchanged before saving was not checked.
            .'<input type="hidden" name="stiqon_design[checked]" value="'.esc_attr($released ? (string) $image : '').'"></p>';

        if ($release !== '' && ! $released && $image > 0) {
            echo '<p class="description">Das Vorschaubild ist nicht mehr das freigegebene. Bitte das neue prüfen und dann erneut freigeben.</p>';
        }
    }

    public static function saveProvenance(int $id, WP_Post $post): void
    {
        if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($id) || $post->post_type !== self::TYPE) {
            return;
        }

        $nonce = isset($_POST[self::NONCE]) ? sanitize_text_field(wp_unslash($_POST[self::NONCE])) : '';

        if (! wp_verify_nonce($nonce, self::NONCE) || ! current_user_can('edit_post', $id)) {
            return;
        }

        $sent = isset($_POST['stiqon_design']) && is_array($_POST['stiqon_design']) ? wp_unslash($_POST['stiqon_design']) : [];
        $text = static fn (string $key): string => is_string($sent[$key] ?? null) ? $sent[$key] : '';

        update_post_meta($id, self::JOB, sanitize_text_field($text('job')));
        update_post_meta($id, self::MODELS, sanitize_textarea_field($text('models')));
        update_post_meta($id, self::REVIEW, sanitize_textarea_field($text('review')));

        // The release is given for the picture the design has now, which the person
        // saw beside the box. Only where the box was ticked already when the form was
        // drawn and the picture has been exchanged since does it stay with the old one:
        // the tick was not given for the new picture.
        $image = self::image($id);

        if ($text('released') !== '1') {
            delete_post_meta($id, self::RELEASED);
        } elseif ($text('checked') === '' || $text('checked') === (string) $image) {
            update_post_meta($id, self::RELEASED, (string) $image);
        }

        self::forgetShown();
    }

    /**
     * The list in the administration: preview, the two terms, and whether the
     * shop shows the design – and if not, why.
     *
     * @param  array<string, string>  $columns
     * @return array<string, string>
     */
    public static function columns(array $columns): array
    {
        $ordered = [];

        foreach ($columns as $key => $label) {
            if ($key === 'title') {
                $ordered['stiqon_preview'] = 'Vorschau';
            }

            if ($key === 'date') {
                $ordered['stiqon_release'] = 'Freigabe';
            }

            $ordered[$key] = match ($key) {
                'taxonomy-'.self::MEDIUM => 'Werbemittel',
                'taxonomy-'.self::OCCASION => 'Anlass',
                default => $label,
            };
        }

        return $ordered + (isset($ordered['stiqon_release']) ? [] : ['stiqon_release' => 'Freigabe']);
    }

    public static function column(string $column, int $id): void
    {
        if ($column === 'stiqon_preview') {
            echo get_the_post_thumbnail($id, [48, 60], ['style' => 'width: 48px; height: 60px; object-fit: contain; background: #f3f3f3; border-radius: 6px']);

            return;
        }

        if ($column !== 'stiqon_release') {
            return;
        }

        $reason = self::reason((string) get_post_status($id), self::image($id), get_post_meta($id, self::RELEASED, true));

        echo esc_html($reason === null ? 'Ja – im Shop' : 'Nein – '.$reason);
    }
}
