<?php

namespace Stiqon\Shop\Mockup;

use InvalidArgumentException;
use Stiqon\Shop\Html;

/**
 * The surface a mockup lies on: one card of the gallery grid.
 */
final class Stage
{
    /**
     * A neutral sand, paper and the dark of the footer – and six tints, the fields
     * of colour the theme lays the products of an area on. Class names are written
     * out in full: the stylesheet is built from the names found in these files.
     */
    public const TONES = [
        'mist' => 'bg-mist',
        'paper' => 'bg-paper',
        'night' => 'bg-night',
        'butter' => 'bg-butter',
        'peach' => 'bg-peach',
        'sky' => 'bg-sky',
        'mint' => 'bg-mint',
        'lilac' => 'bg-lilac',
        'rose' => 'bg-rose',
    ];

    public const RATIOS = [
        'square' => 'aspect-square',
        'portrait' => 'aspect-[4/5]',
        'landscape' => 'aspect-[5/4]',
    ];

    /**
     * @param  string  $content  markup of the mockup (already escaped where needed)
     */
    public static function render(string $content, string $tone = 'mist', string $class = '', string $ratio = 'square'): string
    {
        if (! isset(self::TONES[$tone])) {
            throw new InvalidArgumentException("Unknown stage tone [{$tone}].");
        }

        if (! isset(self::RATIOS[$ratio])) {
            throw new InvalidArgumentException("Unknown stage ratio [{$ratio}].");
        }

        $classes = Html::classes([
            'relative flex items-center justify-center overflow-hidden rounded-card',
            self::TONES[$tone],
            self::RATIOS[$ratio],
            $class,
        ]);

        return '<div class="'.esc_attr($classes).'">'.$content.'</div>';
    }
}
