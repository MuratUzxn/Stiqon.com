<?php
/**
 * The register of designs is in place: its post type and taxonomies, the
 * addresses under /design/, a medium for every area of the shop, and the
 * example designs of the test site – eight shown, one published without release
 * and one released without its picture (tools/dev/example-designs.php).
 *
 *   tools/dev/wp.sh eval-file tests/integration/designs.php
 */

use Stiqon\Shop\Catalog\Areas;
use Stiqon\Shop\Content\Designs;

require_once ABSPATH.'wp-admin/includes/user.php';

global $wp_rewrite;

$problems = [];

$expect = static function (bool $holds, string $problem) use (&$problems): void {
    if (! $holds) {
        $problems[] = $problem;
    }
};

$type = get_post_type_object(Designs::TYPE);

$expect($type !== null, 'The post type '.Designs::TYPE.' is not registered.');

if ($type !== null) {
    $expect($type->public && $type->show_in_rest, 'Designs are not public, or not in WordPress\' interface (the editor needs it).');
    $expect($type->has_archive === 'design' && ($type->rewrite['slug'] ?? null) === 'design' && empty($type->rewrite['with_front']), 'Designs do not live under /design/.');
    $expect($type->exclude_from_search, 'WordPress\' search looks through designs.');

    foreach (['title', 'editor', 'thumbnail', 'excerpt'] as $feature) {
        $expect(post_type_supports(Designs::TYPE, $feature), "Designs do not support {$feature}.");
    }
}

foreach ([Designs::MEDIUM => 'Werbemittel', Designs::OCCASION => 'Anlass'] as $taxonomy => $label) {
    $object = get_taxonomy($taxonomy);

    $expect($object !== false, "The taxonomy {$taxonomy} is not registered.");

    if ($object !== false) {
        $expect($object->object_type === [Designs::TYPE], "{$label} belongs to ".implode(', ', $object->object_type).'.');
        $expect(! $object->hierarchical && $object->show_in_rest && $object->show_admin_column, "{$label} is not a flat list in the interface and the admin list.");
        // Filtered views are the list with a query argument, not pages of their own.
        $expect(! $object->public && $object->rewrite === false && $object->query_var === false, "{$label} has pages of its own.");
    }
}

// The media are the areas: the plugin learns them from the theme and makes a term for each,
// which the editor offers to tick instead of a box for any word.
$expect(Areas::all() === stiqon_required_pages(), 'The plugin does not know the areas the theme names.');

foreach (Areas::all() as $slug => $name) {
    $expect(get_term_by('slug', $slug, Designs::MEDIUM) instanceof WP_Term, "There is no medium for the area {$name}.");
}

// An editor may delete a medium, or give it another slug, under Designs › Werbemittel. The
// next request makes the area's term again, or the area could never be ticked again.
$calendar = get_term_by('slug', 'kalender', Designs::MEDIUM);

if ($calendar instanceof WP_Term) {
    try {
        wp_delete_term($calendar->term_id, Designs::MEDIUM);
        Designs::media();

        $again = get_term_by('slug', 'kalender', Designs::MEDIUM);

        $expect($again instanceof WP_Term && $again->name === 'Kalender', 'A deleted medium of an area is not made again.');

        if ($again instanceof WP_Term) {
            wp_update_term($again->term_id, Designs::MEDIUM, ['slug' => 'wandkalender']);
            Designs::media();
            $expect(get_term_by('slug', 'kalender', Designs::MEDIUM) instanceof WP_Term, 'A medium of an area that was given another slug is not made again.');
        }
    } finally {
        $renamed = get_term_by('slug', 'wandkalender', Designs::MEDIUM);

        if ($renamed instanceof WP_Term) {
            wp_delete_term($renamed->term_id, Designs::MEDIUM);
        }

        Designs::media();
    }

    $expect(count(get_terms(['taxonomy' => Designs::MEDIUM, 'hide_empty' => false, 'slug' => array_keys(Areas::all())])) === count(Areas::all()), 'After deleting and renaming, the areas do not have one medium each.');
}

$expect(get_taxonomy(Designs::MEDIUM)->meta_box_cb === [Designs::class, 'mediaBox'], 'The editor does not offer the areas to tick as Werbemittel.');

// WordPress answers to the addresses: the list, its pages, and a design.
$rules = $wp_rewrite->wp_rewrite_rules();

$expect(($rules['design/?$'] ?? null) === 'index.php?post_type='.Designs::TYPE, 'WordPress does not answer to /design/.');
$expect(isset($rules['design/page/([0-9]{1,})/?$']), 'WordPress does not answer to /design/page/2/.');
$expect(preg_grep('#^design/\(\[\^/\]\+\)#', array_keys($rules)) !== [], 'WordPress does not answer to /design/<name>/.');
$expect(url_to_postid(home_url('/design/beispiel-konfetti/')) > 0, '/design/beispiel-konfetti/ does not lead to a design.');

// Not in the sitemap for now.
$provider = wp_sitemaps_get_server()->registry->get_provider('posts');
$expect($provider === null || ! array_key_exists(Designs::TYPE, $provider->get_object_subtypes()), 'Designs are in WordPress\' sitemap.');

// The example designs.
$shown = array_map(static fn (int $id): string => get_post_field('post_name', $id), Designs::shownIds());

$expect($shown === ['beispiel-neu-eroeffnet', 'beispiel-grosse-eroeffnung', 'beispiel-konfetti', 'beispiel-gartenfest', 'beispiel-prozente', 'beispiel-wochenangebot', 'beispiel-sommerkonzert', 'beispiel-eroeffnungsteam'], 'The shown designs are: '.implode(', ', $shown ?: ['none']).'.');
$expect(array_column(Designs::terms(Designs::MEDIUM), 'slug') === ['sticker', 'flyer', 'plakate', 'textilien'], 'The media with shown designs are not sticker, flyer, plakate and textilien, in the areas\' order.');
$expect(array_column(Designs::terms(Designs::OCCASION), 'slug') === ['eroeffnung', 'feier', 'rabattaktion'], 'The occasions with shown designs are not the three of the examples.');

foreach (Designs::shownIds() as $id) {
    $expect(get_post_meta($id, '_stiqon_example', true) === '1', get_the_title($id).' is not marked as an example.');
    $expect(wp_attachment_is_image((int) get_post_thumbnail_id($id)), get_the_title($id).' has no picture in the media library.');
}

$kept = static function (string $name): ?WP_Post {
    $posts = get_posts(['post_type' => Designs::TYPE, 'name' => $name, 'post_status' => 'any', 'numberposts' => 1]);

    return $posts[0] ?? null;
};

$unreleased = $kept('beispiel-herbstmarkt');
$imageless = $kept('beispiel-kaffeepause');

$expect($unreleased !== null && $unreleased->post_status === 'publish' && has_post_thumbnail($unreleased) && ! Designs::isShown($unreleased->ID), 'There is no published design with its picture that waits for its release.');
$expect($imageless !== null && $imageless->post_status === 'publish' && get_post_meta($imageless->ID, Designs::RELEASED, true) !== '' && ! has_post_thumbnail($imageless) && ! Designs::isShown($imageless->ID), 'There is no released design that waits for its picture.');

// Any other list of designs alone – a feed of the type, /?post_type[]=stiqon_design – holds the
// shown ones only (Designs::listed()). Feeds are closed (Security\Hardening), so no page shows
// such a list: here it is the main query of a request. Asked for numbers only, WordPress hands
// the list over as its query found it, before Designs::onlyShown() could take anything out.
$main = $GLOBALS['wp_the_query'];
$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'] = new WP_Query();

try {
    $listed = $GLOBALS['wp_query']->query(['post_type' => [Designs::TYPE], 'posts_per_page' => -1, 'fields' => 'ids']);
    $expected = Designs::shownIds();

    sort($listed);
    sort($expected);
    $expect($listed === $expected, 'A list of the type alone holds more than the shown designs: '.implode(', ', $listed).'.');

    // So does a list of designs and other posts, where WordPress counts and pages it: whether a page
    // of it is there must tell nothing of what is left out.
    $posts = count(get_posts(['post_type' => 'post', 'numberposts' => -1, 'fields' => 'ids']));
    $GLOBALS['wp_the_query'] = $GLOBALS['wp_query'] = new WP_Query();
    $GLOBALS['wp_query']->query(['post_type' => [Designs::TYPE, 'post'], 'posts_per_page' => 2, 'fields' => 'ids']);
    $found = $GLOBALS['wp_query']->found_posts;

    $expect($found === count(Designs::shownIds()) + $posts, 'A list of designs and posts counts '.$found.', not the '.count(Designs::shownIds()).' shown designs and '.$posts.' posts.');
} finally {
    $GLOBALS['wp_the_query'] = $GLOBALS['wp_query'] = $main;
}

// A visitor finds nothing of a design that is not shown – in no state – nor of its pictures: the
// preview, also one chosen from the media library, which WordPress counts as published wherever
// it is used, and what was uploaded for it. A picture a shown design uses is out there already.
$made = [];
$picture = static function (string $name, int $parent = 0) use (&$made): int {
    $made[] = $id = (int) wp_insert_attachment(['post_title' => $name, 'post_name' => $name, 'post_mime_type' => 'image/png', 'post_status' => 'inherit'], false, $parent);

    return $id;
};
$design = static function (string $status, int $preview) use (&$made): int {
    $made[] = $id = (int) wp_insert_post(['post_type' => Designs::TYPE, 'post_title' => 'Prüfung '.$status, 'post_status' => $status, 'post_date' => $status === 'future' ? gmdate('Y-m-d H:i:s', time() + YEAR_IN_SECONDS) : '']);
    // As the editor's box stores it; set_post_thumbnail() would want a file behind the picture.
    update_post_meta($id, '_thumbnail_id', (string) $preview);

    return $id;
};
$guest = static function (string $route, array $arguments = []): WP_REST_Response {
    $request = new WP_REST_Request('GET', $route);
    $request->set_query_params($arguments);

    return rest_do_request($request);
};
// Whether WordPress embeds (oEmbed) the post an address of it names.
$embeds = static fn (int $id): bool => (bool) get_oembed_response_data(apply_filters('oembed_request_post_id', $id, ''), 600);
$used = (int) get_post_thumbnail_id(Designs::shownIds()[0]);

try {
    $previews = [];
    $designs = [];

    foreach (['draft', 'pending', 'future', 'private', 'trash', 'auto-draft'] as $status) {
        $previews[$status] = $picture('pruefung-'.$status);
        $designs[$status] = $design($status, $previews[$status]);
    }

    $uploaded = $picture('pruefung-hochgeladen', $designs['draft']);
    $shared = $design('draft', $used);
    Designs::forgetShown();
    wp_set_current_user(0);

    foreach ($designs as $status => $id) {
        $expect(get_post_status($id) === $status && in_array($id, Designs::hidden()['designs'], true), "A design in the state {$status} is not kept back.");
        $expect(in_array($previews[$status], Designs::hidden()['images'], true), "The preview of a design in the state {$status}, chosen from the media library, is not kept back.");
        $expect($guest('/wp/v2/media/'.$previews[$status])->get_status() === 404 && $guest('/wp/v2/media', ['include' => [$previews[$status]]])->get_data() === [], "The interface hands out the preview of a design in the state {$status}.");
        $expect(! $embeds($previews[$status]), "The preview of a design in the state {$status} is embedded.");
    }

    $expect(in_array($uploaded, Designs::hidden()['images'], true), 'A picture uploaded for a draft is not kept back.');
    $expect(in_array($shared, Designs::hidden()['designs'], true) && ! in_array($used, Designs::hidden()['images'], true), 'The preview of a shown design is kept back because a draft uses it as well.');
    $expect($guest('/wp/v2/media/'.$used)->get_status() === 200, 'The preview of a shown design is no longer in the media library.');
} finally {
    foreach (array_reverse($made) as $id) {
        wp_delete_post($id, true);
    }

    Designs::forgetShown();
}

// Staff who may edit designs, but not this one – a contributor –, are told about a design that is
// not shown what visitors are told: as about a number that does not exist.
$login = 'pruefung-mitarbeit-'.strtolower(wp_generate_password(8, false, false));
$contributor = wp_insert_user(['user_login' => $login, 'user_pass' => wp_generate_password(24, false, false), 'user_email' => $login.'@example.com', 'role' => 'contributor']);
$read = static function (int $id): array {
    $response = rest_do_request(new WP_REST_Request('GET', '/wp/v2/'.Designs::TYPE.'/'.$id));

    return [$response->get_status(), $response->get_data()];
};

if (is_wp_error($contributor)) {
    $problems[] = 'Could not create a contributor: '.$contributor->get_error_message();
} else {
    try {
        wp_set_current_user($contributor);

        foreach (array_filter([$unreleased, $imageless]) as $post) {
            $expect($read($post->ID) === $read(999999999), 'A contributor is told that "'.$post->post_title.'" exists: '.wp_json_encode($read($post->ID)).'.');
        }
    } finally {
        wp_set_current_user(0);
        wp_delete_user($contributor);
    }
}

// Nor do the routes that name such a design, or its picture, as the post of something else: the list of
// its comments – also further pages, whose addresses repeat the visitor's own number –, a comment written
// for it, and the terms of any taxonomy asked for it. WordPress would answer that the post may not be
// read, so that it exists; it answers as for one that does not exist, to visitors and customers alike.
$login = 'pruefung-kunde-'.strtolower(wp_generate_password(8, false, false));
$customer = wp_insert_user(['user_login' => $login, 'user_pass' => wp_generate_password(24, false, false), 'user_email' => $login.'@example.com', 'role' => 'customer']);
$about = static fn (int $id): array => [
    ['GET', '/wp/v2/comments', ['post' => (string) $id]],
    ['GET', '/wp/v2/comments', ['post' => (string) $id, 'page' => '2']],
    ['GET', '/wp/v2/comments', ['post' => $id.',999999998', 'page' => '3', 'per_page' => '1']],
    ['POST', '/wp/v2/comments', ['post' => $id, 'content' => 'Prüfung']],
    ['GET', '/wp/v2/categories', ['post' => (string) $id]],
    ['GET', '/wp/v2/tags', ['post' => (string) $id]],
    ['GET', '/wp/v2/product_cat', ['post' => (string) $id]],
];
$ask = static function (string $method, string $route, array $arguments, int $own): array {
    $request = new WP_REST_Request($method, $route);
    $method === 'GET' ? $request->set_query_params($arguments) : $request->set_body_params($arguments);
    $response = rest_do_request($request);

    // The number asked for comes back in the addresses of further pages, as one that does not exist does.
    return [$response->get_status(), $response->get_data(), preg_replace('/='.$own.'(?![0-9])/', '=<asked>', (string) wp_json_encode($response->get_headers()))];
};
// Not that a comment could come of it: none is written while this runs.
$unwritten = static fn (): WP_Error => new WP_Error('pruefung', 'Die Prüfung schreibt keine Kommentare.');

if (is_wp_error($customer)) {
    $problems[] = 'Could not create a customer: '.$customer->get_error_message();
} else {
    add_filter('rest_pre_insert_comment', $unwritten);

    try {
        foreach (array_filter([$unreleased, $imageless]) as $post) {
            foreach (array_filter([$post->ID, (int) get_post_thumbnail_id($post)]) as $id) {
                foreach (['a visitor' => 0, 'a customer' => $customer] as $who => $user) {
                    wp_set_current_user($user);

                    foreach ($about($id) as $index => [$method, $route, $arguments]) {
                        $told = $ask($method, $route, $arguments, $id);
                        $none = $ask($method, $route, $about(999999999)[$index][2], 999999999);

                        $expect($told === $none, "{$method} {$route} tells {$who} that {$id} (\"{$post->post_title}\") exists: ".wp_json_encode($told).' against '.wp_json_encode($none).'.');
                    }
                }
            }
        }

        // A shown design is a post like any other there: its comments may be read, and are closed.
        wp_set_current_user($customer);
        $expect($ask('POST', '/wp/v2/comments', ['post' => Designs::shownIds()[0], 'content' => 'Prüfung'], 0)[1]['code'] === 'rest_comment_closed', 'A customer is no longer told that a shown design takes no comments.');
    } finally {
        remove_filter('rest_pre_insert_comment', $unwritten);
        wp_set_current_user(0);
        wp_delete_user($customer);
    }
}

// None can be written for such a design or its picture any more, but one may be older than its wait, or
// come from staff: the interface's list of comments neither shows nor counts it, and asked for by its own
// number, it is a comment that does not exist. Staff see it.
if ($unreleased !== null) {
    $comments = static function (string $route): array {
        $response = rest_do_request(new WP_REST_Request('GET', $route));

        return [$response->get_status(), $response->get_data(), $response->get_headers()];
    };
    $unwrittenList = $comments('/wp/v2/comments');
    $written = [];

    try {
        foreach ([$unreleased->ID, (int) get_post_thumbnail_id($unreleased)] as $post) {
            $written[$post] = (int) wp_insert_comment(['comment_post_ID' => $post, 'comment_content' => 'Prüfung', 'comment_approved' => 1, 'comment_author' => 'Prüfung']);
        }

        $expect($comments('/wp/v2/comments') === $unwrittenList, 'The interface lists, or counts, visitors the comments of a design that is not shown, or of its picture: '.wp_json_encode($comments('/wp/v2/comments')[2]).'.');

        foreach ($written as $post => $comment) {
            $expect(array_slice($comments('/wp/v2/comments/'.$comment), 0, 2) === array_slice($comments('/wp/v2/comments/999999999'), 0, 2), "The interface hands visitors comment {$comment} of {$post}: ".wp_json_encode($comments('/wp/v2/comments/'.$comment)[1]).'.');
        }

        $moderator = get_users(['role' => 'administrator', 'number' => 1])[0] ?? null;

        if ($moderator instanceof WP_User) {
            wp_set_current_user($moderator->ID);
            $expect(array_diff($written, array_column($comments('/wp/v2/comments')[1], 'id')) === [], 'Staff no longer see the comments of a design that is not shown.');
        }
    } finally {
        wp_set_current_user(0);

        foreach ($written as $comment) {
            wp_delete_comment($comment, true);
        }
    }
}

// The interface's lists of media and occasions ordered by count follow the counts visitors are told –
// both ways round, and whatever designs they do not see carry, also where two counts are the same.
$ordered = static function (string $taxonomy, string $order): array {
    $request = new WP_REST_Request('GET', '/wp/v2/'.$taxonomy);
    $request->set_query_params(['orderby' => 'count', 'order' => $order, 'per_page' => 100]);

    return array_map(static fn (array $term): array => [$term['slug'], $term['count']], (array) rest_do_request($request)->get_data());
};
$lists = static fn (): array => array_map(static fn (string $taxonomy): array => [$ordered($taxonomy, 'desc'), $ordered($taxonomy, 'asc')], [Designs::MEDIUM => Designs::MEDIUM, Designs::OCCASION => Designs::OCCASION]);
$before = $lists();
$added = [];

try {
    // The designs no one sees carry a medium and an occasion more, which WordPress counts.
    foreach (array_filter([$unreleased, $imageless]) as $post) {
        foreach ([Designs::MEDIUM => 'textilien', Designs::OCCASION => 'rabattaktion'] as $taxonomy => $slug) {
            if (! has_term($slug, $taxonomy, $post)) {
                wp_set_object_terms($post->ID, $slug, $taxonomy, true);
                $added[] = [$post->ID, $slug, $taxonomy];
            }
        }
    }

    $expect($added !== [], 'The designs no one sees carry textilien and rabattaktion already, so nothing tests the order by count.');

    foreach ($lists() as $taxonomy => [$desc, $asc]) {
        $counts = array_column($desc, 1);
        $sorted = $counts;
        rsort($sorted);
        // The terms of shown designs, all of them – an empty list would be in any order.
        $slugs = array_column($desc, 0);
        $offered = array_column(Designs::terms($taxonomy), 'slug');
        sort($slugs);
        sort($offered);

        $expect($offered !== [] && $slugs === $offered, "Ordered by count, {$taxonomy} does not list the terms of shown designs: ".wp_json_encode($slugs).'.');
        $expect($counts === $sorted && $asc === array_reverse($desc), "Ordered by count, {$taxonomy} is not in the order of the counts visitors are told, both ways: ".wp_json_encode([$desc, $asc]).'.');
        $expect([$desc, $asc] === $before[$taxonomy], "Designs visitors do not see weigh in the order of {$taxonomy} by count: ".wp_json_encode([$desc, $asc]).' against '.wp_json_encode($before[$taxonomy]).'.');
    }

    // Staff are told WordPress' own counts, of every design, and the list is ordered by them.
    $admin = get_users(['role' => 'administrator', 'number' => 1])[0] ?? null;

    if ($admin instanceof WP_User) {
        wp_set_current_user($admin->ID);

        foreach ([Designs::MEDIUM, Designs::OCCASION] as $taxonomy) {
            $desc = $ordered($taxonomy, 'desc');
            $stored = array_map(static fn (string $slug): int => (int) get_term_by('slug', $slug, $taxonomy)->count, array_column($desc, 0));
            $sorted = $stored;
            rsort($sorted);

            $expect($desc !== [] && array_column($desc, 1) === $stored && $stored === $sorted, "Staff are no longer told {$taxonomy} in WordPress' order by count: ".wp_json_encode($desc).'.');
        }

        wp_set_current_user(0);
    }
} finally {
    wp_set_current_user(0);

    foreach ($added as [$id, $slug, $taxonomy]) {
        wp_remove_object_terms($id, $slug, $taxonomy);
    }
}

// WordPress forwards from the old address of a renamed post, and embeds the post an address
// names – neither names what the shop does not show. Staff, who may edit it, are still forwarded.
if ($unreleased !== null) {
    $waiting = (int) get_post_thumbnail_id($unreleased);

    $expect(apply_filters('old_slug_redirect_post_id', $unreleased->ID) === 0 && apply_filters('old_slug_redirect_post_id', $waiting) === 0, 'The old address of a design that is not shown, or of its picture, leads to the new one.');
    $expect(apply_filters('old_slug_redirect_post_id', Designs::shownIds()[0]) === Designs::shownIds()[0], 'The old address of a shown design no longer leads to the new one.');
    $expect(! $embeds($waiting) && $embeds($used), 'Embeds of pictures do not follow what the shop shows.');

    $administrator = get_users(['role' => 'administrator', 'number' => 1])[0] ?? null;

    if ($administrator instanceof WP_User) {
        wp_set_current_user($administrator->ID);
        $expect(apply_filters('old_slug_redirect_post_id', $unreleased->ID) === $unreleased->ID, 'Staff are not forwarded from the old address of a design that waits for its release.');
        wp_set_current_user(0);
    }

    // An embed of what the shop does not show is one of nothing – not of the post of the page that
    // asks, which WordPress takes for post 0.
    $GLOBALS['post'] = get_post(Designs::shownIds()[0]);

    try {
        $request = new WP_REST_Request('GET', '/oembed/1.0/embed');
        $request->set_query_params(['url' => get_permalink($unreleased)]);
        $embedded = rest_do_request($request);

        $expect($embedded->get_status() === 404, 'An embed of a design that is not shown is one of the page that asks for it: '.wp_json_encode($embedded->get_data()).'.');
    } finally {
        $GLOBALS['post'] = null;
    }

    // Asked for by number on the shop's pages – the design, its picture –, it is asked for as a number
    // that does not exist (Designs::byNumber()). Staff, who may edit it, are answered as always.
    $asked = static fn (): array => apply_filters('request', ['p' => (string) $unreleased->ID, 'attachment_id' => (string) $waiting, 'page_id' => (string) Designs::shownIds()[0]]);
    $vars = $asked();

    $expect(get_post((int) $vars['p']) === null && get_post((int) $vars['attachment_id']) === null && $vars['page_id'] === (string) Designs::shownIds()[0], 'The shop\'s pages look for a design that is not shown, or its picture, by number: '.wp_json_encode($vars).'.');

    if ($administrator instanceof WP_User) {
        wp_set_current_user($administrator->ID);
        $expect($asked()['p'] === (string) $unreleased->ID && $asked()['attachment_id'] === (string) $waiting, 'Staff no longer find a design that waits for its release by number.');
        wp_set_current_user(0);
    }

    // A redirect to the design's address is none, also where uploads live at the root of a host of
    // their own (a CDN), so that every path begins like the address of a file.
    $root = static fn (array $dir): array => ['baseurl' => 'https://cdn.example.test'] + $dir;

    add_filter('upload_dir', $root);

    try {
        $expect(Designs::noWayToHidden(get_permalink($unreleased), home_url('/?p=1')) === false, 'With uploads at the root of a host of their own, WordPress forwards to a design that is not shown.');
    } finally {
        remove_filter('upload_dir', $root);
    }

    // A picture a shown design took from one that is not shown – uploaded for it – would lead through
    // that design's address (/design/<design>/<picture>/). Visitors are given the picture's own, in its
    // embed and the interface as well; staff the real one. Here the first shown design takes it.
    $taker = Designs::shownIds()[0];
    $took = static fn (mixed $value, mixed $id, mixed $key, mixed $single): mixed => (int) $id === $taker && in_array($key, ['_thumbnail_id', Designs::RELEASED], true) ? ($single ? (string) $waiting : [(string) $waiting]) : $value;
    $away = '/'.Designs::ARCHIVE.'/'.$unreleased->post_name.'/';

    add_filter('get_post_metadata', $took, 10, 4);
    Designs::forgetShown();

    // In the interface such a picture has no post, as WordPress tells of one uploaded for none, no link of
    // it leads to that design, and the list of that design's pictures is one of a number that does not exist.
    $up = '/wp/v2/'.Designs::TYPE.'/'.$unreleased->ID;
    $hrefs = static fn (WP_REST_Response $response): array => array_merge([], ...array_map(static fn (array $links): array => array_column($links, 'href'), array_values($response->get_links())));
    $leads = static fn (WP_REST_Response $response): bool => array_filter($hrefs($response), static fn (string $href): bool => str_contains($href, $up)) !== [];
    $listed = static fn (int $parent): array => array_column((array) $guest('/wp/v2/media', ['parent' => [$parent]])->get_data(), 'id');

    try {
        $own = home_url('/?attachment_id='.$waiting);
        $embed = get_oembed_response_data($waiting, 600);
        $response = $guest('/wp/v2/media/'.$waiting);
        $media = $response->get_data();

        $expect(in_array($taker, Designs::shownIds(), true) && ! in_array($waiting, Designs::hidden()['images'], true), 'A design that took the picture of one that is not shown is not shown with it.');
        $expect(get_permalink($waiting) === $own, 'A picture a shown design took from one that is not shown leads visitors through that one: '.get_permalink($waiting).'.');
        $expect(is_array($embed) && ! str_contains((string) $embed['html'], $away), 'The embed of a picture a shown design took from one that is not shown names that one.');
        $expect(($media['link'] ?? null) === $own, 'The interface gives visitors the address of a picture a shown design took from one that is not shown through that one: '.wp_json_encode($media['link'] ?? null).'.');
        $expect(array_key_exists('post', $media) && $media['post'] === null, 'The interface tells visitors the post of a picture a shown design took from one that is not shown: '.wp_json_encode($media['post'] ?? 'none').'.');
        $expect(! $leads($response), 'A link of a picture a shown design took from one that is not shown leads visitors to that one: '.implode(', ', $hrefs($response)).'.');
        $expect($listed($unreleased->ID) === [] && $listed($unreleased->ID) === $listed(999999999), 'The interface lists visitors the pictures of a design that is not shown: '.implode(', ', $listed($unreleased->ID)).'.');

        if ($administrator instanceof WP_User) {
            wp_set_current_user($administrator->ID);
            // The same requests, made by staff.
            $staff = $guest('/wp/v2/media/'.$waiting);

            $expect(str_contains((string) get_permalink($waiting), $away), 'Staff are no longer given the real address of a picture.');
            $expect(($staff->get_data()['post'] ?? null) === $unreleased->ID && $leads($staff) && in_array($waiting, $listed($unreleased->ID), true), 'Staff are no longer told the post of a picture in the interface.');
        }
    } finally {
        wp_set_current_user(0);
        remove_filter('get_post_metadata', $took, 10);
        Designs::forgetShown();
    }
}

// A design leads only to an area whose page is published, as the navigation does: with the
// posters' page withdrawn, a poster leads to the products, a design for posters and shirts to the shirts.
$posters = get_page_by_path('plakate');
$medium = static fn (string $slug): array => ['slug' => $slug, 'name' => Areas::all()[$slug]];

$expect(stiqon_design_area(['medium' => $medium('plakate'), 'media' => [$medium('plakate')]]) === ['url' => stiqon_page_url('plakate'), 'label' => 'Plakate ansehen'], 'A poster design does not lead to the posters.');

if ($posters instanceof WP_Post) {
    try {
        wp_update_post(['ID' => $posters->ID, 'post_status' => 'draft']);

        $expect(stiqon_design_area(['medium' => $medium('plakate'), 'media' => [$medium('plakate')]]) === ['url' => home_url('/'), 'label' => 'Zu den Produkten'], 'With the posters\' page withdrawn, a poster design still leads there.');
        $expect(stiqon_design_area(['medium' => $medium('plakate'), 'media' => [$medium('plakate'), $medium('textilien')]])['label'] === 'Textilien ansehen', 'With the posters\' page withdrawn, a design for posters and shirts does not lead to the shirts.');
        $expect(! in_array('plakate', array_column(stiqon_areas(), 'slug'), true), 'With the posters\' page withdrawn, the navigation still names them.');
    } finally {
        wp_update_post(['ID' => $posters->ID, 'post_status' => 'publish']);
    }
}

// The header names both registers.
$expect(array_column(stiqon_registers(), 'slug') === ['design', 'produkte'], 'The header does not name the registers Design and Produkte.');

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success('The designs are in place: 8 shown, 2 kept back, a medium for each of the '.count(Areas::all()).' areas.');
