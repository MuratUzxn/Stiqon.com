<?php
/**
 * What every page needs, it asks the database for once – not once per item:
 * on ordinary hosting each query is a round trip of up to a millisecond, and
 * a page that asks a hundred times too often is a tenth of a second slower.
 * And what it is told is the same as before: each check holds the faster way
 * to the way it replaces.
 *
 *   tools/dev/wp.sh eval-file tests/integration/performance.php
 */

use Stiqon\Shop\Performance\Options;

$problems = [];

$expect = static function (bool $holds, string $problem) use (&$problems): void {
    if (! $holds) {
        $problems[] = $problem;
    }
};

/**
 * The queries a piece of work sends to the database.
 *
 * @return list<string>
 */
$queries = static function (callable $work): array {
    $sent = [];
    $listen = static function (string $query) use (&$sent): string {
        $sent[] = $query;

        return $query;
    };

    add_filter('query', $listen, PHP_INT_MAX);

    try {
        $work();
    } finally {
        remove_filter('query', $listen, PHP_INT_MAX);
    }

    return $sent;
};

/**
 * What this process has read of these settings is forgotten, unless it was read
 * with WordPress's own settings, as on every request: then only what the plugin
 * reads ahead as it is loaded is known.
 *
 * @param  list<string>  $names
 */
$forget = static function (array $names): void {
    $loaded = wp_load_alloptions();
    $missing = (array) wp_cache_get('notoptions', 'options');

    foreach ($names as $name) {
        if (! isset($loaded[$name])) {
            wp_cache_delete($name, 'options');
            unset($missing[$name]);
        }
    }

    wp_cache_set('notoptions', $missing, 'options');
};

// --- Settings ---------------------------------------------------------------------------

$none = new stdClass();
$names = Options::names(! wp_using_ext_object_cache());
$before = [];

// The plugin read them ahead as it was loaded: each is known – a value, or that there is none – before anything asks.
$unknown = array_values(array_filter($names, static function (string $name): bool {
    return ! isset(wp_load_alloptions()[$name]) && wp_cache_get($name, 'options') === false && ! isset(((array) wp_cache_get('notoptions', 'options'))[$name]);
}));

$expect($unknown === [], 'The plugin does not read these settings ahead as it is loaded: '.implode(', ', $unknown));

foreach ($names as $name) {
    $before[$name] = get_option($name, $none);
}

$forget($names);

$primed = count($queries(static fn () => Options::prime()));
$after = [];
$alone = $queries(static function () use ($names, $none, &$after): void {
    foreach ($names as $name) {
        $after[$name] = get_option($name, $none);
    }
});
// Compared by what they hold: a setting stored as an object is read as a new object each time, and one
// stored earlier in this process – a transient that had run out – is held as it was given, a number as a number,
// where the database hands back text.
$held = static fn (mixed $value): string => is_scalar($value) ? (string) $value : serialize($value);
$changed = array_values(array_filter($names, static fn (string $name): bool => ($before[$name] === $none) !== ($after[$name] === $none) || $held($before[$name]) !== $held($after[$name])));

$expect($primed === 1, "Reading the settings ahead takes {$primed} queries instead of one.");
$expect($alone === [], 'Read ahead, settings are still read one by one: '.implode(' | ', $alone));
$expect($changed === [], 'Read ahead, these settings are read as something else: '.implode(', ', $changed));

// A setting that did not exist when it was read ahead and is created later in the request is read as it is.
$late = 'woocommerce_gzd_deposit_packaging_type_font_size';

if ($before[$late] === $none) {
    try {
        add_option($late, '13px', '', false);
        $expect(get_option($late, $none) === '13px', "A setting created after the settings were read ahead ({$late}) is not read as created.");
    } finally {
        delete_option($late);
    }

    $expect(get_option($late, $none) === $none, "A setting deleted after the settings were read ahead ({$late}) is still read.");
}

if ($problems !== []) {
    WP_CLI::error_multi_line($problems);
    WP_CLI::halt(1);
}

WP_CLI::success('Pages ask the database for what they need once, and are told what they were told before.');
