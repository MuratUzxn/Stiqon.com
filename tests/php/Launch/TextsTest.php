<?php

namespace Stiqon\Shop\Tests\Launch;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Launch\Texts;

/**
 * How the check before opening tells what still has to be replaced.
 */
final class TextsTest extends TestCase
{
    public function test_a_placeholder_page_is_recognised_as_one(): void
    {
        // As tools/dev/shop-settings.php writes them.
        $this->assertTrue(Texts::isPlaceholder('<!-- wp:paragraph --><p><strong>Platzhalter.</strong> Hier steht vor dem Start des Shops das Impressum – geprüft von einer Anwältin.</p><!-- /wp:paragraph -->'));
        $this->assertTrue(Texts::isPlaceholder(''));
        $this->assertTrue(Texts::isPlaceholder("<!-- wp:paragraph -->\n<p></p>\n<!-- /wp:paragraph -->"));
    }

    public function test_what_germanizeds_wizard_puts_on_its_pages_is_no_text_yet(): void
    {
        // Its imprint: the notice on dispute resolution, nothing else. Its page of payment methods: the list.
        $this->assertTrue(Texts::isPlaceholder("\n[gzd_complaints]"));
        $this->assertTrue(Texts::isPlaceholder('<!-- wp:shortcode -->[payment_methods_info]<!-- /wp:shortcode -->'));
        $this->assertFalse(Texts::isPlaceholder("<p>Stiqon GmbH, Hauptstraße 5, 10115 Berlin</p>\n[gzd_complaints]"));
    }

    public function test_wordpress_own_privacy_template_is_no_text_yet(): void
    {
        // As WordPress drafts it (WP_Privacy_Policy_Content::get_default_content()): each section with its
        // suggestion, marked as such – published unchanged, it is still nobody's privacy policy.
        $template = '<!-- wp:heading --><h2 class="wp-block-heading">Wer wir sind</h2><!-- /wp:heading -->'
            .'<!-- wp:paragraph {"className":"privacy-policy-tutorial"} --><p class="privacy-policy-tutorial">In diesem Abschnitt solltest du die URL deiner Website angeben.</p><!-- /wp:paragraph -->'
            .'<!-- wp:paragraph --><p><strong class="privacy-policy-tutorial">Textvorschlag: </strong>Die Adresse unserer Website ist: https://stiqon.de.</p><!-- /wp:paragraph -->';

        $this->assertTrue(Texts::isPlaceholder($template));
        $this->assertFalse(Texts::isPlaceholder('<h2>Wer wir sind</h2><p>Die Adresse unserer Website ist https://stiqon.de.</p>'));
    }

    public function test_a_real_text_is_not_a_placeholder_even_where_it_says_the_word(): void
    {
        $this->assertFalse(Texts::isPlaceholder('<h2>Impressum</h2><p>Stiqon GmbH, Hauptstraße 5, 10115 Berlin</p>'));
        $this->assertFalse(Texts::isPlaceholder('<p>Angaben gemäß § 5 DDG. Platzhalter. für spätere Ergänzungen</p>'));
    }

    #[DataProvider('examples')]
    public function test_the_examples_of_the_local_setup_are_recognised(string $value): void
    {
        $this->assertTrue(Texts::looksLikeExample($value), $value);
    }

    public static function examples(): array
    {
        return [
            'street' => ['Beispielstraße 1'],
            'city' => ['Beispielstadt'],
            'account' => ['Stiqon (Beispielkonto)'],
            'bank' => ['Beispielbank'],
            'bic of placeholders' => ['XXXXDEXX'],
            'shipping' => ['Standardversand (Beispielpreis)'],
            'delivery time' => ['3–5 Werktage (Beispiel)'],
            'mail address of the local sites' => ['admin@example.test'],
            'documentation domain' => ['shop@example.com'],
        ];
    }

    #[DataProvider('realValues')]
    public function test_real_values_are_not_taken_for_examples(string $value): void
    {
        $this->assertFalse(Texts::looksLikeExample($value), $value);
    }

    public static function realValues(): array
    {
        return [
            'street' => ['Hauptstraße 5'],
            'iban' => ['DE89 3704 0044 0532 0130 00'],
            'bic' => ['COBADEFFXXX'],
            'shipping' => ['DHL Paket'],
            'delivery time' => ['3–5 Werktage'],
            'mail address' => ['info@stiqon.com'],
            'nothing' => [''],
            // "Muster" is no marker of the setup, and real names have it.
            'street with muster' => ['Am Mustergarten 3'],
            'account holder' => ['Stoffmuster Lena Kraus'],
            'company domain' => ['bestellung@mustermann-druck.de'],
            'a person' => ['Max Mustermann'],
            // "Beispiel" inside a word is no example either.
            'word with beispiel inside' => ['Spielbeispielverlag'],
        ];
    }

    public function test_an_iban_is_one_only_with_fitting_check_digits(): void
    {
        $this->assertTrue(Texts::isIban('DE89 3704 0044 0532 0130 00'));
        $this->assertTrue(Texts::isIban('de89370400440532013000'));
        $this->assertTrue(Texts::isIban('AT61 1904 3002 3457 3201'));

        // The local setup's example, a typo in one digit, words, nothing.
        $this->assertFalse(Texts::isIban('DE00 0000 0000 0000 0000 00'));
        $this->assertFalse(Texts::isIban('DE89 3704 0044 0532 0130 01'));
        $this->assertFalse(Texts::isIban('hier IBAN eintragen'));
        $this->assertFalse(Texts::isIban(''));
    }

    public function test_the_shop_opens_only_when_every_required_check_is_met(): void
    {
        $met = ['required' => true, 'ok' => true];
        $open = ['required' => true, 'ok' => false];
        $recommendation = ['required' => false, 'ok' => false];

        $this->assertTrue(Texts::canOpen([]));
        $this->assertTrue(Texts::canOpen([$met, $recommendation]));
        $this->assertFalse(Texts::canOpen([$met, $open, $recommendation]));
    }
}
