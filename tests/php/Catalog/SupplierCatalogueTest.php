<?php

namespace Stiqon\Shop\Tests\Catalog;

use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Catalog\Guess;
use Stiqon\Shop\Catalog\SupplierCatalogue;

/**
 * Drafts of the suppliers' families: filed in the shop's areas, and drawn
 * after their family, not after their supplier's name.
 */
final class SupplierCatalogueTest extends TestCase
{
    public function test_every_family_is_filed_in_one_of_the_shops_areas_or_in_none(): void
    {
        $areas = array_keys(self::assortment()['areas']);

        foreach (SupplierCatalogue::PROVIDERS as $provider => $catalogue) {
            foreach (array_keys($catalogue['families']) as $family) {
                $area = SupplierCatalogue::area($provider, $family);

                $this->assertTrue($area === null || in_array($area, $areas, true), "{$provider}:{$family} goes to {$area}, which is no area.");
            }
        }
    }

    public function test_a_family_goes_to_its_area_whatever_its_key(): void
    {
        $this->assertSame('verpackungen', SupplierCatalogue::area('flyeralarm-pro', 'verpackung'));
        $this->assertSame('broschueren', SupplierCatalogue::area('print-com', 'buecher'));
        $this->assertSame('werbeartikel', SupplierCatalogue::area('maxilia', 'trinkgefaesse'));
        $this->assertSame('werbeartikel', SupplierCatalogue::area('shirtigo', 'tassen'));
        $this->assertSame('textilien', SupplierCatalogue::area('shirtigo', 'shirts'));
        $this->assertSame('textilien', SupplierCatalogue::area('printful', 'bekleidung'));
        $this->assertSame('textilien', SupplierCatalogue::area('gelato', 'taschen'));
        $this->assertSame('werbetechnik', SupplierCatalogue::area('probo', 'banner'));
        $this->assertSame('plakate', SupplierCatalogue::area('gelato', 'wandkunst'));
        $this->assertSame('sticker', SupplierCatalogue::area('probo', 'sticker'));
        // The same key may mean something else with another supplier.
        $this->assertSame('briefpapier', SupplierCatalogue::area('saxoprint', 'buero'));
        $this->assertSame('werbeartikel', SupplierCatalogue::area('maxilia', 'buero'));
        // What fits no area is filed by the owner.
        $this->assertNull(SupplierCatalogue::area('print-com', 'gastronomie'));
        $this->assertNull(SupplierCatalogue::area('kein-anbieter', 'gibt-es-nicht'));
    }

    public function test_a_draft_is_read_without_its_suppliers_name(): void
    {
        $this->assertSame('Plakate', SupplierCatalogue::name('Plakate (FLYERALARM PRO)', 'flyeralarm-pro'));
        $this->assertSame('Holzprodukte', SupplierCatalogue::name('Holzprodukte (Shirtigo)', 'shirtigo'));
        // Only a supplier's own drafts lose only its own name.
        $this->assertSame('Plakate (FLYERALARM PRO)', SupplierCatalogue::name('Plakate (FLYERALARM PRO)', ''));
        $this->assertSame('Plakate (FLYERALARM PRO)', SupplierCatalogue::name('Plakate (FLYERALARM PRO)', 'shirtigo'));
        $this->assertSame('Plakate von FLYERALARM PRO', SupplierCatalogue::name('Plakate von FLYERALARM PRO', 'flyeralarm-pro'));

        foreach (SupplierCatalogue::PROVIDERS as $provider => $catalogue) {
            foreach ($catalogue['families'] as $title) {
                $this->assertSame($title, SupplierCatalogue::name($title.' ('.$catalogue['name'].')', $provider), $provider);
            }
        }
    }

    public function test_a_draft_is_drawn_as_its_family_or_its_area_says(): void
    {
        $areas = self::assortment()['areas'];
        $kind = static function (string $provider, string $family) use ($areas): ?string {
            $catalogue = SupplierCatalogue::PROVIDERS[$provider];
            $area = SupplierCatalogue::area($provider, $family);
            $name = SupplierCatalogue::name($catalogue['families'][$family].' ('.$catalogue['name'].')', $provider);

            return Guess::type($name, ...($area !== null ? [$areas[$area]] : []));
        };

        // "FLYERALARM PRO" says flyer and "Shirtigo" shirt, but neither is what these drafts are.
        $this->assertSame('poster', $kind('flyeralarm-pro', 'plakate'));
        $this->assertSame('box', $kind('flyeralarm-pro', 'verpackung'));
        $this->assertSame('brochure', $kind('flyeralarm-pro', 'broschueren'));
        $this->assertNull($kind('flyeralarm-pro', 'textilien'));
        $this->assertNull($kind('flyeralarm-pro', 'werbeartikel'));
        $this->assertSame('mug', $kind('shirtigo', 'tassen'));
        $this->assertSame('tote', $kind('shirtigo', 'taschen'));
        $this->assertNull($kind('shirtigo', 'holzprodukte'));
        $this->assertNull($kind('shirtigo', 'fussmatten'));
        // Where the family names no kind, its area may.
        $this->assertSame('letter', $kind('print-com', 'buero'));
        $this->assertSame('calendar', $kind('gelato', 'kalender'));
    }

    /**
     * @return array{areas: array<string, string>}
     */
    private static function assortment(): array
    {
        return require dirname(__DIR__, 3).'/tools/dev/example-assortment.php';
    }
}
