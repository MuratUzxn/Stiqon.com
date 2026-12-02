<?php

namespace Stiqon\Shop\Content;

use Stiqon\Shop\Catalog\Areas;
use WeakMap;
use WP_Comment;
use WP_Post;
use WP_Query;
use WP_REST_Comments_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Terms_Controller;
use WP_Taxonomy;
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

    /** Marks a query of the designs' terms a visitor makes in the interface (restTerms(), byShownCount()). */
    private const SHOWN_COUNT = 'stiqon_shown_count';

    /**
     * A number no post and no term has: what WordPress is asked about instead
     * of one the visitor must not learn of (byNumber(), restUnknown()). Not
     * 0, which WordPress takes for "none" in places – a list of terms with
     * ?post=0 is the whole list, and an embed of post 0 is one of the page
     * that asks.
     */
    private const NOWHERE = PHP_INT_MAX;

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

    /**
     * What restUnknown() pointed a request of the interface elsewhere from, per
     * request: argument => [the visitor's own value, the one WordPress was
     * asked about instead]. Kept as long as the request is (restOwnWords()).
     *
     * @var WeakMap<WP_REST_Request, array<string, array{0: mixed, 1: mixed}>>|null
     */
    private static ?WeakMap $asked = null;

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
        add_filter('rest_'.self::TYPE.'_query', [self::class, 'restQuery']);
        add_filter('rest_post_search_query', [self::class, 'restSearch']);
        add_filter('rest_attachment_query', [self::class, 'restMedia']);
        add_filter('rest_prepare_attachment', [self::class, 'restPicture'], 10, 2);
        add_filter('rest_comment_query', [self::class, 'restComments']);
        add_filter('rest_request_before_callbacks', [self::class, 'restUnknown'], 10, 3);
        // After WordPress' own answer to OPTIONS (rest_handle_options_request(), priority 10).
        add_filter('rest_pre_dispatch', [self::class, 'restUnknownOptions'], 11, 3);
        add_filter('rest_request_after_callbacks', [self::class, 'restOwnWords'], 10, 3);

        foreach (self::FILTERS as $taxonomy) {
            add_filter('rest_'.$taxonomy.'_query', [self::class, 'restTerms']);
            add_filter('rest_prepare_'.$taxonomy, [self::class, 'restTermCount'], 10, 2);
        }

        add_filter('get_terms_orderby', [self::class, 'byShownCount'], 10, 2);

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
    private static function unknown(int $id): bool
    {
        $post = $id > 0 ? get_post($id) : null;

        if ($post instanceof WP_Post && $post->post_type === 'revision') {
            $post = $post->post_parent > 0 ? get_post($post->post_parent) : null;
        }

        return $post instanceof WP_Post && self::isHidden($post) && ! current_user_can('edit_post', $post->ID);
    }

    /**
     * Whether the visitor must not learn of a Werbemittel or Anlass by its
     * number: one that no shown design carries – unless they may edit it.
     */
    private static function unknownTerm(int $id, string $taxonomy): bool
    {
        $carried = get_terms(['taxonomy' => $taxonomy, 'object_ids' => self::shownIds() ?: [0], 'fields' => 'ids', 'hide_empty' => false]);

        return ! in_array($id, array_map('intval', is_array($carried) ? $carried : []), true) && ! current_user_can('edit_term', $id);
    }

    /** Whether the visitor may see what the shop keeps back, in WordPress' interface: those who edit. */
    private static function seesAll(): bool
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
     * need it, and with one slash where there are several. WordPress hands the
     * request over with its octets in lower case (%2c), and adds the slash at
     * the end or takes it away by the kind of page; so both go here.
     */
    private static function tidied(string $path): string
    {
        global $wp_rewrite;

        // WordPress' own list, in its order (canonical.php); it reads only the octets in capitals.
        $punctuation = implode('|', array_map(static fn (string $mark): string => preg_quote($mark, '#'), [
            ' ', '%20', '!', '%21', '"', '%22', "'", '%27', '(', '%28', ')', '%29', ',', '%2C', '.', '%2E', ';', '%3B', '{', '%7B', '}', '%7D', '%E2%80%9C', '%E2%80%9D',
        ]));
        $index = preg_quote($wp_rewrite->index, '#');

        $path = (string) preg_replace_callback('/%[0-9a-f]{2}/i', static fn (array $octet): string => strtolower($octet[0]), $path);
        $path = (string) preg_replace('#(%c2%a0)+$#', '', $path);
        $path = (string) preg_replace('#/'.$index.'/*$#', '/', $path);
        $path = (string) preg_replace('#('.$punctuation.')+$#i', '', $path);

        if (! $wp_rewrite->using_index_permalinks()) {
            $path = str_replace('/'.$wp_rewrite->index.'/', '/', $path);
        }

        return untrailingslashit((string) preg_replace('#/+#', '/', $path));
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
     * doors: the number that does not exist (NOWHERE) where the visitor must
     * not learn of the post, otherwise the visitor's own.
     */
    private static function asked(mixed $id): mixed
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
     */
    public static function commentByNumber(): void
    {
        if (($GLOBALS['pagenow'] ?? '') === 'wp-comments-post.php') {
            self::askedInForm('comment_post_ID');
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
     * none, as a comment that does not exist (ajaxByNumber()).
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
     * WordPress' interface lists designs, too (the editor needs it). To visitors
     * it lists what the shop shows and nothing else – of what they ask for
     * (?include=…), and without what they leave out (?exclude=…), which
     * WordPress lets go of once the list names posts.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function restQuery(array $arguments): array
    {
        if (! self::seesAll()) {
            $asked = array_map('intval', (array) ($arguments['post__in'] ?? []));
            $shown = $asked === [] ? self::shownIds() : array_values(array_intersect($asked, self::shownIds()));
            $arguments['post__in'] = array_values(array_diff($shown, array_map('intval', (array) ($arguments['post__not_in'] ?? [])))) ?: [0];
        }

        return $arguments;
    }

    /**
     * The interface's search (/wp/v2/search) looks through every public type
     * itself, past the designs' own endpoint.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function restSearch(array $arguments): array
    {
        return self::seesAll() ? $arguments : self::without($arguments, self::hidden()['designs']);
    }

    /**
     * The media library (/wp/v2/media) shows a picture to anybody whose post is
     * published – a design waiting for its release included – and any picture
     * of the library that no post was uploaded for. It also lists the pictures
     * of a post by its number (?parent=…, ?parent_exclude=…): a design that is
     * not shown is asked about there as the number that does not exist – a
     * picture a shown design took from it is listed under its number no more.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function restMedia(array $arguments): array
    {
        if (self::seesAll()) {
            return $arguments;
        }

        foreach (['post_parent__in', 'post_parent__not_in'] as $key) {
            if (! empty($arguments[$key])) {
                $arguments[$key] = array_map(static fn (mixed $id): int => (int) self::asked((int) $id), (array) $arguments[$key]);
            }
        }

        return self::without($arguments, self::hidden()['images']);
    }

    /**
     * A picture a shown design took from one that is not shown – uploaded for
     * it – names that one in the interface: its number as the picture's post,
     * and a link to it. To whoever may not learn of that design, the picture
     * has no post, as WordPress tells of one uploaded for none, and no link
     * leads there; its address is its own (pictureAddress()).
     *
     * @param  mixed  $response
     * @param  mixed  $post  the picture
     * @return mixed
     */
    public static function restPicture($response, $post)
    {
        if (! $response instanceof WP_REST_Response || ! $post instanceof WP_Post || $post->post_parent <= 0 || self::seesAll() || ! self::unknown($post->post_parent)) {
            return $response;
        }

        $data = $response->get_data();

        if (is_array($data) && array_key_exists('post', $data)) {
            $data['post'] = null;
            $response->set_data($data);
        }

        $up = rest_url(rest_get_route_for_post($post->post_parent));

        foreach ($response->get_links() as $relation => $links) {
            if (in_array($up, array_column($links, 'href'), true)) {
                $response->remove_link($relation, $up);
            }
        }

        return $response;
    }

    /**
     * The interface's list of comments (/wp/v2/comments) shows anybody the
     * comments of a post they may read – a picture whose design waits for its
     * release counts as published – and counts every comment it finds. No
     * comment can be written for what the shop does not show (restUnknown(),
     * commentByNumber()), but one may have been there before, or come from
     * staff: it is left out of the list and its count, as the media library
     * leaves out such a picture.
     *
     * @param  array<string, mixed>  $arguments  the arguments of the query of comments
     * @return array<string, mixed>
     */
    public static function restComments(array $arguments): array
    {
        // Asked for the comments of posts (?post=…), the list holds none of them: restUnknown() asked about
        // the number that does not exist instead of any such post.
        if (self::seesAll() || ! empty($arguments['post__in'])) {
            return $arguments;
        }

        $hidden = self::hidden();
        // Unlike WordPress' query of posts, its query of comments heeds this beside ?post=….
        $arguments['post__not_in'] = [...array_map('intval', (array) ($arguments['post__not_in'] ?? [])), ...$hidden['designs'], ...$hidden['images']];

        return $arguments;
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
     * Single items of the interface that the lists above leave out, asked for
     * by their number: a design that is not shown, a picture of one, and a
     * Werbemittel or Anlass no shown design carries. By any method, on the item
     * and on the addresses below it (a design's autosaves, the processing of a
     * picture); a design or a picture also as the post whose terms ?post=…
     * asks for – of any taxonomy –, whose comments ?post=… lists, or that a
     * new comment is written for; and a comment of one, by its own number.
     * Unknown – not "forbidden", which would say that it exists: WordPress is
     * asked about a number that does not exist instead, so the answer is its
     * own for one that is not there in every detail – status, code, message in
     * the site's language, and the methods it says the address allows
     * ("Allow"). Whoever may edit the item is answered as always.
     *
     * Which item a request names is read from the route WordPress matched –
     * it matches them without regard to case: /wp/v2/MEDIA/<id> – and its
     * number as the controller reads it, where a query argument comes before
     * the address: /wp/v2/media/<shown>?id=<hidden>. A list of comments takes
     * several posts (?post=1,2); each is asked about as it is.
     *
     * @param  mixed  $response  an error of the request's arguments, or null
     * @param  mixed  $handler  the matched route's handler
     * @param  mixed  $request
     * @return mixed
     */
    public static function restUnknown($response, $handler, $request)
    {
        if ($response !== null || ! $request instanceof WP_REST_Request || ! is_array($handler) || self::seesAll()) {
            return $response;
        }

        foreach (self::restNames($handler['callback'] ?? null, $request) as $argument => $what) {
            $own = $request->get_param($argument);
            $unknown = static fn (mixed $id): bool => is_numeric($id) && match ($what) {
                'post' => self::unknown((int) $id),
                'comment' => self::unknown((int) get_comment((int) $id)?->comment_post_ID),
                default => self::unknownTerm((int) $id, $what),
            };
            $asked = is_array($own)
                ? array_map(static fn (mixed $id): mixed => $unknown($id) ? self::NOWHERE : $id, $own)
                : ($unknown($own) ? self::NOWHERE : $own);

            if ($asked !== $own) {
                $request->set_param($argument, $asked);
                self::$asked ??= new WeakMap();
                self::$asked[$request] = [$argument => [$own, $asked]] + (self::$asked[$request] ?? []);
            }
        }

        return $response;
    }

    /**
     * WordPress repeats the request in its answer where a list goes on over
     * more pages: the "Link" header leads to the pages before and after with
     * the request's own arguments – for a number that does not exist as well
     * (comments?post=<number>&page=2). Where restUnknown() asked about the
     * number that does not exist instead, it would show there. So the
     * visitor's own number goes back in, as WordPress repeats theirs for a
     * number that does not exist; nothing else of the answer changes.
     *
     * @param  mixed  $response  the answer of the route
     * @param  mixed  $handler
     * @param  mixed  $request
     * @return mixed
     */
    public static function restOwnWords($response, $handler, $request)
    {
        $asked = $request instanceof WP_REST_Request && self::$asked !== null ? (self::$asked[$request] ?? []) : [];
        $links = $response instanceof WP_REST_Response ? ($response->get_headers()['Link'] ?? null) : null;

        if ($asked === [] || ! is_string($links)) {
            return $response;
        }

        foreach ($asked as $argument => [$own, $instead]) {
            // Written as WordPress writes the request into an address (add_query_arg()), and only as a whole argument.
            $written = static fn (mixed $value): string => build_query(urlencode_deep([$argument => $value]));
            $links = (string) preg_replace_callback('/(?<=[?&])'.preg_quote($written($instead), '/').'(?=[&>])/', static fn (): string => $written($own), $links);
        }

        $response->header('Link', $links);

        return $response;
    }

    /**
     * OPTIONS asks which methods an address allows. WordPress answers it before
     * any handler runs, past restUnknown(), and lists the methods whose
     * permission check lets the request through – for a hidden picture "GET",
     * for a number that does not exist none. The request is pointed at no item
     * in the same way; WordPress leaves a handler of the route with it.
     *
     * @param  mixed  $result  the answer so far: for OPTIONS, WordPress' own
     * @param  mixed  $server
     * @param  mixed  $request
     * @return mixed
     */
    public static function restUnknownOptions($result, $server, $request)
    {
        if ($result instanceof WP_REST_Response && $request instanceof WP_REST_Request && $request->get_method() === 'OPTIONS') {
            self::restUnknown(null, $request->get_attributes(), $request);
        }

        return $result;
    }

    /**
     * What the arguments of a request name, on the routes of designs, of their
     * autosaves, of pictures, of every list of terms and of comments – told by
     * the controller WordPress made for each –: argument => "post" for a
     * design or a picture, "comment", or the taxonomy of a term. The item is in
     * the address ("id", and "parent" of an autosave). Every list of terms
     * takes the post whose terms it lists (?post=…), and the two of the
     * designs' own terms a term in the address. Comments name their post in
     * ?post=… of the list and in what a new one is sent with; the address
     * names a comment.
     *
     * @return array<string, string>
     */
    private static function restNames(mixed $callback, WP_REST_Request $request): array
    {
        $controller = is_array($callback) ? ($callback[0] ?? null) : null;
        $address = array_keys($request->get_url_params());
        $type = get_post_type_object(self::TYPE);
        $media = get_post_type_object('attachment');

        if (! is_object($controller)) {
            return [];
        }

        if ($controller instanceof DesignsRest || $controller === $type?->get_autosave_rest_controller() || $controller === $media?->get_rest_controller()) {
            return array_fill_keys($address, 'post');
        }

        if ($controller instanceof WP_REST_Comments_Controller) {
            return array_fill_keys($address, 'comment') + ['post' => 'post'];
        }

        if (! $controller instanceof WP_REST_Terms_Controller) {
            return [];
        }

        foreach (self::FILTERS as $taxonomy) {
            $object = get_taxonomy($taxonomy);

            if ($object instanceof WP_Taxonomy && $controller === $object->get_rest_controller()) {
                return array_fill_keys($address, $taxonomy) + ['post' => 'post'];
            }
        }

        return ['post' => 'post'];
    }

    /**
     * Werbemittel and Anlässe in the interface: to visitors those of shown
     * designs only, as the list's filters offer them, and ordered by the
     * count of shown designs where they ask for ?orderby=count (byShownCount()).
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function restTerms(array $arguments): array
    {
        if (! self::seesAll()) {
            $arguments['object_ids'] = self::shownIds() ?: [0];
            $arguments[self::SHOWN_COUNT] = true;
        }

        return $arguments;
    }

    /**
     * WordPress orders a list of terms by count (?orderby=count) by its own
     * count of each, which takes in every published design – a visitor is told
     * the count of shown ones (restTermCount()). Ordered by WordPress' count, a
     * term a design they do not see carries would stand before one with the
     * same count, or a higher one, in one order and behind it in the other. So
     * their list is ordered by the count they are told, and terms with the same
     * count by their number: the database would put those in an order of its
     * own, which changes with rows they do not see.
     *
     * @param  mixed  $orderby  what the database orders by: "tt.count" for ?orderby=count
     * @param  mixed  $arguments  the arguments of the query of terms
     * @return mixed
     */
    public static function byShownCount(mixed $orderby, mixed $arguments): mixed
    {
        global $wpdb;

        if ($orderby !== 'tt.count' || ! is_array($arguments) || empty($arguments[self::SHOWN_COUNT])) {
            return $orderby;
        }

        $shown = implode(', ', array_map('intval', self::shownIds() ?: [0]));
        // The direction WordPress puts after the last of these (WP_Term_Query::parse_order()).
        $order = $arguments['order'] ?? null;
        $direction = is_string($order) && strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';

        return "(SELECT COUNT(*) FROM {$wpdb->term_relationships} AS shown WHERE shown.term_taxonomy_id = tt.term_taxonomy_id AND shown.object_id IN ({$shown})) {$direction}, t.term_id";
    }

    /**
     * WordPress counts every published design of a term; visitors are told the
     * shown ones.
     *
     * @param  WP_REST_Response  $response
     */
    public static function restTermCount($response, WP_Term $term)
    {
        if (! self::seesAll() && $response instanceof WP_REST_Response) {
            $data = $response->get_data();
            $objects = get_objects_in_term($term->term_id, $term->taxonomy);
            $data['count'] = is_array($objects) ? count(array_intersect(array_map('intval', $objects), self::shownIds())) : 0;
            $response->set_data($data);
        }

        return $response;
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
