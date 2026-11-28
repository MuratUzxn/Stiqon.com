<?php

namespace Stiqon\Shop\Tests\Search;

use PHPUnit\Framework\TestCase;

/**
 * The search over the page (template-parts/search-panel.php in the theme) and
 * the results page (search.php) are two ways into the same search. When
 * nothing fits, both suggest the same: a product, a format or a material.
 */
final class PanelTest extends TestCase
{
    public function test_when_nothing_fits_the_panel_suggests_what_the_results_page_does(): void
    {
        $theme = dirname(__DIR__, 3).'/wp-content/themes/stiqon';
        $suggestion = 'einem Produkt, einem Format oder einem Material: „Visitenkarten“, „DIN A5“, „Kraftpapier“.';

        $this->assertStringContainsString($suggestion, (string) file_get_contents($theme.'/search.php'), 'The results page suggests something else; the panel should follow it.');
        $this->assertStringContainsString('Versuchen Sie es mit einem anderen Wort – etwa '.$suggestion, (string) file_get_contents($theme.'/template-parts/search-panel.php'));
    }
}
