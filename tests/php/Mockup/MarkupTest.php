<?php

namespace Stiqon\Shop\Tests\Mockup;

use PHPUnit\Framework\TestCase;
use Stiqon\Shop\Mockup\Kinds;
use Stiqon\Shop\Mockup\Uid;

/**
 * What a drawing writes into the page: only what it uses, and numbers no
 * longer than they need to be. A page holds dozens of drawings, so leftovers
 * add up – a gradient for a gloss that is not there, a coordinate worked out
 * in millimetres to a dozen decimals.
 */
final class MarkupTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function kinds(): iterable
    {
        foreach (Kinds::types() as $type) {
            yield $type => [$type];
        }
    }

    /**
     * @dataProvider kinds
     */
    public function test_a_drawing_defines_only_what_it_uses(string $type): void
    {
        foreach (self::drawings($type) as $what => $svg) {
            preg_match_all('/\sid="([^"]+)"/', $svg, $ids);

            foreach ($ids[1] as $id) {
                $this->assertMatchesRegularExpression('/(?:url\(#|href="#)'.preg_quote($id, '/').'[)"]/', $svg, "{$what}: nothing uses #{$id}.");
            }
        }
    }

    /**
     * @dataProvider kinds
     */
    public function test_numbers_are_rounded(string $type): void
    {
        // Coordinates to a hundredth, the factors of a transform to four places.
        foreach (self::drawings($type) as $what => $svg) {
            preg_match_all('/\d\.\d{5,}/', $svg, $long);

            $this->assertSame([], $long[0], "{$what}: numbers with more than four decimals.");
        }
    }

    /**
     * A kind drawn in every combination of its values, and in each of its motifs.
     *
     * @return iterable<string, string>
     */
    private static function drawings(string $type): iterable
    {
        $keys = Kinds::of($type)::keys();
        $motifs = $keys['motif'];
        unset($keys['motif']);
        $specs = [[]];

        foreach ($keys as $key => $values) {
            $next = [];

            foreach ($specs as $spec) {
                foreach ($values ?? [false, true] as $value) {
                    $next[] = $spec + [$key => $value];
                }
            }

            $specs = $next;
        }

        foreach ([...$specs, ...array_map(static fn (string $motif): array => ['motif' => $motif], $motifs)] as $spec) {
            Uid::reset();

            yield $type.' '.json_encode($spec) => Kinds::draw($type, $spec);
        }
    }
}
