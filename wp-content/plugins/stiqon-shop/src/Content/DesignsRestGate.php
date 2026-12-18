<?php

namespace Stiqon\Shop\Content;

use WeakMap;
use WP_Post;
use WP_REST_Comments_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Terms_Controller;
use WP_Taxonomy;
use WP_Term;

/**
 * What WordPress' interface (/wp-json/…) tells a visitor of what the shop keeps
 * back: a design that is not shown, its pictures and comments, and the
 * Werbemittel and Anlässe no shown design carries (Designs::hidden(),
 * Designs::unknown()). Its lists leave them out – of designs, the search, the
 * media library, comments and terms –; asked for by number, on any route that
 * would tell it from a number that does not exist, it is one that does not
 * exist (byNumber()); and a shown picture that was uploaded for such a design
 * does not lead there (picture()). The designs' own route answers so by
 * itself (DesignsRest). Staff, who may write posts (Designs::seesAll()), are
 * answered as always.
 */
final class DesignsRestGate
{
    /** Marks a query of the designs' terms a visitor makes in the interface (termList(), byShownCount()). */
    private const SHOWN_COUNT = 'stiqon_shown_count';

    /**
     * What byNumber() pointed a request elsewhere from, per request: argument
     * => [the visitor's own value, the one WordPress was asked about instead].
     * Kept as long as the request is (linksAsAsked()).
     *
     * @var WeakMap<WP_REST_Request, array<string, array{0: mixed, 1: mixed}>>|null
     */
    private static ?WeakMap $asked = null;

    public static function register(): void
    {
        add_filter('rest_'.Designs::TYPE.'_query', [self::class, 'designList']);
        add_filter('rest_post_search_query', [self::class, 'searchList']);
        add_filter('rest_attachment_query', [self::class, 'mediaList']);
        add_filter('rest_prepare_attachment', [self::class, 'picture'], 10, 2);
        add_filter('rest_comment_query', [self::class, 'commentList']);
        add_filter('rest_request_before_callbacks', [self::class, 'byNumber'], 10, 3);
        // After WordPress' own answer to OPTIONS (rest_handle_options_request(), priority 10).
        add_filter('rest_pre_dispatch', [self::class, 'optionsByNumber'], 11, 3);
        add_filter('rest_request_after_callbacks', [self::class, 'linksAsAsked'], 10, 3);

        foreach (Designs::FILTERS as $taxonomy) {
            add_filter('rest_'.$taxonomy.'_query', [self::class, 'termList']);
            add_filter('rest_prepare_'.$taxonomy, [self::class, 'termCount'], 10, 2);
        }

        add_filter('get_terms_orderby', [self::class, 'byShownCount'], 10, 2);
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
    public static function designList(array $arguments): array
    {
        if (! Designs::seesAll()) {
            $asked = array_map('intval', (array) ($arguments['post__in'] ?? []));
            $shown = $asked === [] ? Designs::shownIds() : array_values(array_intersect($asked, Designs::shownIds()));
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
    public static function searchList(array $arguments): array
    {
        return Designs::seesAll() ? $arguments : Designs::without($arguments, Designs::hidden()['designs']);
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
    public static function mediaList(array $arguments): array
    {
        if (Designs::seesAll()) {
            return $arguments;
        }

        foreach (['post_parent__in', 'post_parent__not_in'] as $key) {
            if (! empty($arguments[$key])) {
                $arguments[$key] = array_map(static fn (mixed $id): int => (int) Designs::asked((int) $id), (array) $arguments[$key]);
            }
        }

        return Designs::without($arguments, Designs::hidden()['images']);
    }

    /**
     * A picture a shown design took from one that is not shown – uploaded for
     * it – names that one in the interface: its number as the picture's post,
     * and a link to it. To whoever may not learn of that design, the picture
     * has no post, as WordPress tells of one uploaded for none, and no link
     * leads there; its address is its own (Designs::pictureAddress()).
     *
     * @param  mixed  $response
     * @param  mixed  $post  the picture
     * @return mixed
     */
    public static function picture($response, $post)
    {
        if (! $response instanceof WP_REST_Response || ! $post instanceof WP_Post || $post->post_parent <= 0 || Designs::seesAll() || ! Designs::unknown($post->post_parent)) {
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
     * comment can be written for what the shop does not show (byNumber(),
     * Designs::commentByNumber()), but one may have been there before, or come
     * from staff: it is left out of the list and its count, as the media
     * library leaves out such a picture.
     *
     * @param  array<string, mixed>  $arguments  the arguments of the query of comments
     * @return array<string, mixed>
     */
    public static function commentList(array $arguments): array
    {
        // Asked for the comments of posts (?post=…), the list holds none of them: byNumber() asked about
        // the number that does not exist instead of any such post.
        if (Designs::seesAll() || ! empty($arguments['post__in'])) {
            return $arguments;
        }

        $hidden = Designs::hidden();
        // Unlike WordPress' query of posts, its query of comments heeds this beside ?post=….
        $arguments['post__not_in'] = [...array_map('intval', (array) ($arguments['post__not_in'] ?? [])), ...$hidden['designs'], ...$hidden['images']];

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
    public static function byNumber($response, $handler, $request)
    {
        if ($response !== null || ! $request instanceof WP_REST_Request || ! is_array($handler) || Designs::seesAll()) {
            return $response;
        }

        foreach (self::names($handler['callback'] ?? null, $request) as $argument => $what) {
            $own = $request->get_param($argument);
            $unknown = static fn (mixed $id): bool => is_numeric($id) && match ($what) {
                'post' => Designs::unknown((int) $id),
                'comment' => Designs::unknown((int) get_comment((int) $id)?->comment_post_ID),
                default => self::unknownTerm((int) $id, $what),
            };
            $asked = is_array($own)
                ? array_map(static fn (mixed $id): mixed => $unknown($id) ? Designs::NOWHERE : $id, $own)
                : ($unknown($own) ? Designs::NOWHERE : $own);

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
     * (comments?post=<number>&page=2). Where byNumber() asked about the
     * number that does not exist instead, it would show there. So the
     * visitor's own number goes back in, as WordPress repeats theirs for a
     * number that does not exist; nothing else of the answer changes.
     *
     * @param  mixed  $response  the answer of the route
     * @param  mixed  $handler
     * @param  mixed  $request
     * @return mixed
     */
    public static function linksAsAsked($response, $handler, $request)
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
     * any handler runs, past byNumber(), and lists the methods whose
     * permission check lets the request through – for a hidden picture "GET",
     * for a number that does not exist none. The request is pointed at no item
     * in the same way; WordPress leaves a handler of the route with it.
     *
     * @param  mixed  $result  the answer so far: for OPTIONS, WordPress' own
     * @param  mixed  $server
     * @param  mixed  $request
     * @return mixed
     */
    public static function optionsByNumber($result, $server, $request)
    {
        if ($result instanceof WP_REST_Response && $request instanceof WP_REST_Request && $request->get_method() === 'OPTIONS') {
            self::byNumber(null, $request->get_attributes(), $request);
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
    private static function names(mixed $callback, WP_REST_Request $request): array
    {
        $controller = is_array($callback) ? ($callback[0] ?? null) : null;
        $address = array_keys($request->get_url_params());
        $type = get_post_type_object(Designs::TYPE);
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

        foreach (Designs::FILTERS as $taxonomy) {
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
    public static function termList(array $arguments): array
    {
        if (! Designs::seesAll()) {
            $arguments['object_ids'] = Designs::shownIds() ?: [0];
            $arguments[self::SHOWN_COUNT] = true;
        }

        return $arguments;
    }

    /**
     * WordPress orders a list of terms by count (?orderby=count) by its own
     * count of each, which takes in every published design – a visitor is told
     * the count of shown ones (termCount()). Ordered by WordPress' count, a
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

        $shown = implode(', ', array_map('intval', Designs::shownIds() ?: [0]));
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
    public static function termCount($response, WP_Term $term)
    {
        if (! Designs::seesAll() && $response instanceof WP_REST_Response) {
            $data = $response->get_data();
            $objects = get_objects_in_term($term->term_id, $term->taxonomy);
            $data['count'] = is_array($objects) ? count(array_intersect(array_map('intval', $objects), Designs::shownIds())) : 0;
            $response->set_data($data);
        }

        return $response;
    }

    /**
     * Whether the visitor must not learn of a Werbemittel or Anlass by its
     * number: one that no shown design carries – unless they may edit it.
     */
    private static function unknownTerm(int $id, string $taxonomy): bool
    {
        $carried = get_terms(['taxonomy' => $taxonomy, 'object_ids' => Designs::shownIds() ?: [0], 'fields' => 'ids', 'hide_empty' => false]);

        return ! in_array($id, array_map('intval', is_array($carried) ? $carried : []), true) && ! current_user_can('edit_term', $id);
    }
}
