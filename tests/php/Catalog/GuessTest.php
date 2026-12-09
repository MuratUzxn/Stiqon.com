<?php

namespace Stiqon\Shop\Tests\Catalog;

use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Catalog\Guess;
use Stiqon\Shop\Catalog\Spec;
use Stiqon\Shop\Mockup\Kinds;

/**
 * Names are read the way people type them: the product first and its parts
 * after, with or without umlauts, with a no-break space between number and
 * unit, or with an entity WordPress keeps in a term's name.
 */
final class GuessTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function namesThatSayMore(): iterable
    {
        // The product comes first; what it comes with, in or as, after.
        yield 'a brochure with a cover' => ['Broschüre mit Umschlag', 'brochure'];
        yield 'mugs in a gift box' => ['Tassen mit Geschenkbox', 'mug'];
        yield 'a bottle in gift wrap' => ['Trinkflasche in Geschenkverpackung', 'bottle'];
        yield 'beer mats of board' => ['Bierdeckel aus Karton', 'coaster'];
        yield 'posters, not folded' => ['Plakate A1 ungefalzt', 'poster'];
        yield 'flyers, not folded' => ['Flyer ungefalzt', 'flyer'];
        yield 'unfolded flyers' => ['Ungefalzte Flyer', 'flyer'];
        yield 'envelopes for postcards' => ['Briefumschläge für Postkarten', 'envelope'];
        yield 'a roll-up called a banner' => ['Roll Up Banner 85 x 200 cm', 'rollup'];
        // Words joined by a hyphen are one word: there the order of Kinds decides.
        yield 'a cotton carrier bag' => ['Baumwoll-Tragetasche', 'tote'];
        yield 'a hoodie of cotton' => ['Baumwoll-Hoodie mit Kängurubeutel', 'shirt'];
    }

    /**
     * @dataProvider namesThatSayMore
     */
    public function test_the_first_word_that_names_a_kind_decides(string $name, string $type): void
    {
        $this->assertSame($type, Guess::type($name));
    }

    /**
     * @return iterable<string, array{0: string, 1: ?string}>
     */
    public static function umlautsWrittenOut(): iterable
    {
        foreach ([
            'Plakatstaender A1' => 'standee',
            'Briefumschlaege DIN lang' => 'envelope',
            'Faltblaetter DIN lang' => 'leaflet',
            'Flugblaetter A5' => 'flyer',
            'Broschueren A4' => 'brochure',
            'Briefboegen A4' => 'letter',
            'Schreibbloecke A5' => 'notepad',
            'Papiertueten' => 'bag',
            'Gruesskarten' => 'card',
            'Praesentationsmappen' => 'folder',
            'Geschaeftspapier' => 'letter',
            'Briefhuellen' => 'envelope',
        ] as $name => $type) {
            yield $name => [$name, $type];
        }

        // Words that hold these letters of their own read as before.
        foreach (['Mappe' => 'folder', 'Poster' => 'poster', 'Faltblatt' => 'leaflet', 'Bierdeckel' => 'coaster', 'Kuvert' => 'envelope', 'Tasse' => 'mug', 'Klasse' => null, 'Erste Klasse' => null] as $name => $type) {
            yield $name => [$name, $type];
        }
    }

    /**
     * @dataProvider umlautsWrittenOut
     */
    public function test_a_name_reads_the_same_with_its_umlauts_written_out(string $name, ?string $type): void
    {
        $this->assertSame($type, Guess::type($name));
    }

    public function test_options_read_the_same_with_their_umlauts_written_out(): void
    {
        $this->assertSame(['gloss' => true], Guess::option('card', '300 g Bilderdruck glaenzend'));
        $this->assertSame(['color' => 'white'], Guess::option('shirt', 'Weiss'));
        $this->assertSame(['size' => 'large'], Guess::option('bag', 'Gross (32 × 12 × 41 cm)'));
        $this->assertSame(['binding' => 'staple'], Guess::option('brochure', 'Rueckstichheftung'));
        $this->assertSame(['finish' => 'gold'], Guess::option('card', 'Heissfolienpraegung Gold'));
        $this->assertSame(['shape' => 'square', 'material' => 'clear'], Guess::option('sticker', 'Quadratisch, durchsichtig'));
    }

    public function test_a_no_break_space_or_an_entity_reads_as_a_space(): void
    {
        $this->assertSame(['size' => '500'], Guess::option('bottle', "0,5\u{a0}l"));
        $this->assertSame(['size' => '500'], Guess::option('bottle', "500\u{a0}ml"));
        $this->assertSame(['size' => '750'], Guess::option('bottle', "0,75\u{202f}l"));
        $this->assertSame(['size' => '500'], Guess::option('bottle', '500&nbsp;ml'));
        $this->assertSame(['format' => '85x200'], Guess::option('rollup', "85\u{a0}×\u{a0}200\u{a0}cm"));
        $this->assertSame(['format' => '200x100'], Guess::option('banner', "200\u{a0}x\u{a0}100\u{a0}cm"));
        $this->assertSame(['window' => true], Guess::option('envelope', 'mit&nbsp;Fenster'));
        $this->assertSame('sticker', Guess::type('Rund, 5 cm', 'Sticker &amp; Etiketten'));
    }

    public function test_a_count_is_no_format(): void
    {
        $this->assertSame(['format' => 'a6'], Guess::product('notepad', 'Notizblöcke A6 a 50 Blatt'));
        $this->assertSame(['format' => 'a6'], Guess::product('notepad', 'Notizblöcke A6 à 50 Blatt'));
        $this->assertSame(['format' => 'a5'], Guess::product('brochure', 'Broschüren A5 a 40 Seiten'));
        $this->assertSame([], Guess::product('letter', 'Briefbogen, Pack a 50'));
        $this->assertSame(['format' => 'a1'], Guess::product('poster', 'Plakate A1 a 25 Stück'));
        $this->assertSame(['format' => 'a0'], Guess::product('standee', 'Kundenstopper A0 a 10 Stück'));
        $this->assertSame([], Guess::option('poster', 'a 25 Stück'));
    }

    public function test_a_stickers_name_says_its_finish(): void
    {
        $spec = static fn (string $name, string ...$options): array => Spec::resolve(
            ['name' => $name],
            array_map(static fn (string $option): array => ['name' => $option], $options),
        )['spec'];

        // Kraft paper does not shine, whether the name or an option says it.
        $this->assertSame('matte', $spec('Sticker aus Kraftpapier')['finish']);
        $this->assertSame('matte', $spec('Runde Sticker', 'Kraftpapier')['finish']);
        $this->assertSame('matte', $spec('Matte Sticker')['finish']);
        $this->assertSame('gloss', $spec('Glänzende Sticker')['finish']);
        $this->assertSame('gloss', $spec('Sticker aus Kraftpapier, hochglänzend')['finish']);
        // A chosen option still has the last word.
        $this->assertSame('gloss', $spec('Sticker aus Kraftpapier', 'Glänzend')['finish']);
        $this->assertArrayNotHasKey('finish', $spec('Runde Sticker', 'Weißes Vinyl'));
    }

    public function test_the_motif_of_a_name_stays_as_it_was(): void
    {
        // Reading names better must not hand a product another sample motif: it is
        // still counted from the name as typed, only lower-cased – "präsentationsmappen",
        // not "praesentationsmappen", which would give each of these another one.
        foreach (['folder' => 'Präsentationsmappen', 'card' => 'Grußkarten', 'bag' => 'Papiertüten', 'notepad' => 'Notizblöcke'] as $type => $name) {
            $motifs = Kinds::of($type)::motifs();

            $this->assertSame($motifs[crc32(mb_strtolower($name, 'UTF-8')) % count($motifs)], Guess::motif($type, $name), $name);
        }
    }
}
