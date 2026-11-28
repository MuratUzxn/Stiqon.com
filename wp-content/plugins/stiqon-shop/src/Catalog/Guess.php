<?php

namespace Stiqon\Shop\Catalog;

use Stiqon\Shop\Mockup\Flyer;
use Stiqon\Shop\Mockup\Kinds;
use Stiqon\Shop\Mockup\Sticker;

/**
 * Reads from names what a product looks like.
 *
 * Products and their options arrive from elsewhere – typed in by the owner or
 * imported by a supplier's plugin – and say nothing about how to draw them. Most
 * of the time the names do: "Runde Sticker", "Transparente Folie", "Flyer DIN
 * lang", "Tassen", "Schwarz". What cannot be read here is left out, and the
 * drawing falls back to its defaults; the owner can always set it by hand.
 *
 * Which words mean what is said by each kind of drawing (Mockup\Kind::names())
 * and, for the kind itself, by Mockup\Kinds. Names are read the way they are
 * typed: with or without umlauts ("Briefumschläge", "Briefumschlaege"), with a
 * no-break space between number and unit ("0,5 l") or an entity WordPress
 * keeps in a term's name ("&nbsp;").
 */
final class Guess
{
    /** Umlauts written out, the way names without them spell them. */
    private const UMLAUTS = ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss'];

    /**
     * How the patterns' spellings of umlauts read a text with the umlauts
     * written out: "gl[aä]nz" finds "glanz" and "glaenzend", "weiß" finds "weiss".
     */
    private const DIGRAPHS = [
        '[a-zäöüß]' => '[a-z]',
        '[aä]' => '(?:ae?)',
        '[oö]' => '(?:oe?)',
        '[uü]' => '(?:ue?)',
        '[sß]' => '(?:ss?)',
    ] + self::UMLAUTS;

    /**
     * The kind of product ("sticker", "card", …), or null when none of the
     * texts says. Pass the product's name first, then the names of its
     * categories: the first text that names a kind decides, so "Tassen" in
     * the category "Werbeartikel" are mugs, and "Etiketten" in the category
     * "Sticker" are stickers.
     *
     * Within a text the first word that names a kind decides, as names say the
     * product first and its parts after: "Broschüre mit Umschlag" is a
     * brochure, "Tassen mit Geschenkbox" are mugs. Within one word – German
     * joins words into one, "Plakatständer" – the order of Mockup\Kinds decides.
     */
    public static function type(string ...$texts): ?string
    {
        foreach ($texts as $text) {
            $text = self::fold($text);
            $found = null;
            $first = PHP_INT_MAX;

            foreach (Kinds::types() as $type) {
                $word = self::word($text, Kinds::pattern($type));

                if ($word !== null && $word < $first) {
                    $found = $type;
                    $first = $word;
                }
            }

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * What a product's name says about its drawing: the value of the kind's
     * form ("shape" for a sticker, "format" for a flyer …).
     *
     * @return array<string, string>
     */
    public static function product(string $type, string $name): array
    {
        $kind = Kinds::of($type);
        $form = self::first($kind::names()['form'], self::fold($name));

        return $form !== null ? [$kind::form()['key'] => $form] : [];
    }

    /**
     * What else a product's name says, beyond its form: the values and
     * switches its options would otherwise say. A "Klappkarte" is folded,
     * "Broschüren mit Klebebindung" are perfect-bound, "Transparente Sticker"
     * are on clear film, "Poster auf Fotopapier" glossy. Products imported
     * from a supplier say such things in their names rather than in an
     * option; a chosen option still has the last word (see Spec::resolve()).
     *
     * @return array<string, string|bool>
     */
    public static function named(string $type, string $name): array
    {
        $name = self::fold($name);
        $kind = Kinds::of($type);
        $form = $kind::form()['key'];
        $says = [];

        foreach ($kind::names()['options'] as $key => $patterns) {
            // The form is read by product() – with the patterns made for product names.
            $value = $key === $form ? null : self::first($patterns, $name);

            if ($value !== null) {
                $says[$key] = $value;
            }
        }

        foreach ($kind::names()['switches'] as $key => [$on, $off]) {
            if (self::has($name, $on)) {
                $says[$key] = true;
            } elseif (self::has($name, $off)) {
                $says[$key] = false;
            }
        }

        return self::unshining($type, $says);
    }

    /**
     * What the name of a chosen option says: a material, a finish, a paper, a colour.
     *
     * @return array<string, string|bool>
     */
    public static function option(string $type, string $name): array
    {
        $name = self::fold($name);
        $kind = Kinds::of($type);
        $names = $kind::names();
        $says = [];

        // Paper from 250 g/m² is drawn as the stiffer sheet, by every kind that can draw one.
        if (array_key_exists('heavy', $kind::keys()) && preg_match('/(\d{2,3})\s?g(?![a-zäöü])/u', $name, $grams) === 1) {
            $says['heavy'] = (int) $grams[1] >= 250;
        }

        foreach ($names['options'] as $key => $patterns) {
            $value = self::first($patterns, $name);

            if ($value !== null) {
                $says[$key] = $value;
            }
        }

        foreach ($names['switches'] as $key => [$on, $off]) {
            if (self::has($name, $on)) {
                $says[$key] = true;
            } elseif (self::has($name, $off)) {
                $says[$key] = false;
            }
        }

        return self::unshining($type, $says);
    }

    /**
     * A sample motif for a product that names none. The same name always gets
     * the same motif, so a page does not change between two visits.
     */
    public static function motif(string $type, string $name, ?string $shape = null): string
    {
        $motifs = match (true) {
            $type === 'flyer' => Flyer::motifs(),
            $type === 'sticker' && $shape === 'contour' => Sticker::CONTOUR_MOTIFS,
            $type === 'sticker' => array_values(array_diff(Sticker::motifs(), Sticker::CONTOUR_MOTIFS)),
            default => Kinds::of($type)::motifs(),
        };

        // Counted from the name as typed, only lower-cased, not as fold() reads it:
        // reading names better must not give a product another motif.
        return $motifs[crc32(mb_strtolower(trim($name), 'UTF-8')) % count($motifs)];
    }

    /**
     * Kraft paper does not shine: a sticker on it is matte, unless the same
     * name says it is glossy.
     *
     * @param  array<string, string|bool>  $says
     * @return array<string, string|bool>
     */
    private static function unshining(string $type, array $says): array
    {
        if ($type === 'sticker' && ($says['material'] ?? null) === 'kraft') {
            $says['finish'] ??= 'matte';
        }

        return $says;
    }

    /**
     * A text as the patterns read it: lower-case, with entities decoded, every
     * run of white space as one space and umlauts written out.
     */
    private static function fold(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return strtr(mb_strtolower($text, 'UTF-8'), self::UMLAUTS);
    }

    private static function has(string $text, string $pattern): bool
    {
        return preg_match(self::regex($pattern), $text) === 1;
    }

    /**
     * Which word of a folded text a pattern first matches in, counted from 0;
     * null when it matches nowhere.
     */
    private static function word(string $text, string $pattern): ?int
    {
        if (preg_match(self::regex($pattern), $text, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        return substr_count($text, ' ', 0, $match[0][1]);
    }

    /**
     * A pattern as it is matched against a folded text. A word may continue
     * after the match ("rund" in "Runde") but not start before it:
     * "abgerundet" is not "rund", "Mattlack" is "matt".
     */
    private static function regex(string $pattern): string
    {
        return '/(?<![a-z])(?:'.strtr($pattern, self::DIGRAPHS).')/u';
    }

    /**
     * @param  array<string, string>  $patterns
     */
    private static function first(array $patterns, string $text): ?string
    {
        foreach ($patterns as $value => $pattern) {
            if (self::has($text, $pattern)) {
                return (string) $value;
            }
        }

        return null;
    }
}
