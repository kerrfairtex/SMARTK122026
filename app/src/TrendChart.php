<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;

/**
 * Geometry for a single-series line chart drawn as server-side SVG (the app's
 * CSP allows no scripts, so hover is CSS-only). Coordinates are viewBox units.
 */
final class TrendChart
{
    public const WIDTH = 360;
    public const HEIGHT = 200;

    private const LEFT = 32;
    private const RIGHT = 32;
    private const TOP = 12;
    private const BOTTOM = 28;

    /** IBM Plex Mono advance (0.6em) at the largest chart font size, 15 viewBox units. */
    private const CHAR_WIDTH = 9;
    private const TIP_PADDING = 8;
    public const TIP_HEIGHT = 46;

    /**
     * @param list<array{start:string, n:int}> $points Oldest first; the last is the current period.
     * @param 'week'|'month' $unit
     * @return array{
     *     total:int, line:string, area:string,
     *     ticks:list<array{y:float, label:string}>,
     *     points:list<array{x:float, y:float, n:int, period:string, axis:?string, hit:array{x:float, width:float},
     *         tip:array{x:float, y:float, width:float, value:string, period:string}}>,
     *     plot:array{left:float, right:float, top:float, bottom:float}
     * }
     */
    public static function build(array $points, string $unit): array
    {
        $count = count($points);
        $plot = [
            'left' => (float) self::LEFT,
            'right' => (float) (self::WIDTH - self::RIGHT),
            'top' => (float) self::TOP,
            'bottom' => (float) (self::HEIGHT - self::BOTTOM),
        ];
        $values = array_column($points, 'n');
        [$step, $top] = self::scale($values === [] ? 0 : max($values));
        $gap = $count > 1 ? ($plot['right'] - $plot['left']) / ($count - 1) : 0;

        $built = [];

        foreach ($points as $i => $point) {
            $x = $plot['left'] + $i * $gap;
            $y = $plot['bottom'] - ($point['n'] / $top) * ($plot['bottom'] - $plot['top']);
            $current = $i === $count - 1;
            $period = self::period($point['start'], $unit) . ($current ? ' (so far)' : '');
            $value = $point['n'] . ($point['n'] === 1 ? ' application' : ' applications');

            $built[] = [
                'x' => round($x, 1),
                'y' => round($y, 1),
                'n' => $point['n'],
                'period' => $period,
                // Every third label, counted back from the newest, so the latest period is always named.
                'axis' => ($count - 1 - $i) % 3 === 0 ? self::axisLabel($point['start'], $unit) : null,
                'hit' => [
                    'x' => round(max($plot['left'], $x - $gap / 2), 1),
                    'width' => round(min($x + $gap / 2, $plot['right']) - max($plot['left'], $x - $gap / 2), 1),
                ],
                'tip' => self::tip($x, $y, $value, $period, $plot),
            ];
        }

        $ticks = [];

        for ($v = 0; $v <= $top; $v += $step) {
            $ticks[] = [
                'y' => round($plot['bottom'] - ($v / $top) * ($plot['bottom'] - $plot['top']), 1),
                'label' => number_format($v),
            ];
        }

        return [
            'total' => array_sum($values),
            'line' => self::path($built),
            'area' => $built === [] ? '' : self::path($built)
                . sprintf(' L%s %s L%s %s Z', end($built)['x'], $plot['bottom'], $built[0]['x'], $plot['bottom']),
            'ticks' => $ticks,
            'points' => $built,
            'plot' => $plot,
        ];
    }

    /**
     * A clean integer axis with at most four steps above zero.
     *
     * @return array{0:int, 1:int} [step, top]
     */
    public static function scale(int $max): array
    {
        $max = max(1, $max);

        // 1, 2, 5, 10, 20, 50, ...: the first step that needs at most four ticks.
        for ($magnitude = 1; ; $magnitude *= 10) {
            foreach ([1, 2, 5] as $base) {
                $step = $base * $magnitude;

                if ($max <= 4 * $step) {
                    return [$step, $step * (int) ceil($max / $step)];
                }
            }
        }
    }

    /**
     * @param list<array{x:float, y:float}> $points
     */
    private static function path(array $points): string
    {
        $parts = [];

        foreach ($points as $i => $point) {
            $parts[] = ($i === 0 ? 'M' : 'L') . $point['x'] . ' ' . $point['y'];
        }

        return implode(' ', $parts);
    }

    /**
     * Tooltip box beside the crosshair: flipped left near the right edge, and
     * to the bottom of the plot when the point is high, so it never covers its own point.
     *
     * @param array{left:float, right:float, top:float, bottom:float} $plot
     * @return array{x:float, y:float, width:float, value:string, period:string}
     */
    private static function tip(float $x, float $y, string $value, string $period, array $plot): array
    {
        $width = max(strlen($value), mb_strlen($period)) * self::CHAR_WIDTH + 2 * self::TIP_PADDING;
        $left = $x + 6 + $width <= self::WIDTH ? $x + 6 : $x - 6 - $width;
        $high = $y < ($plot['top'] + $plot['bottom']) / 2;

        return [
            'x' => round(max(0, $left), 1),
            'y' => $high ? $plot['bottom'] - self::TIP_HEIGHT : $plot['top'],
            'width' => round($width, 1),
            'value' => $value,
            'period' => $period,
        ];
    }

    /** "2026-11-30" -> "Week of Nov 30" or "November 2026". */
    private static function period(string $start, string $unit): string
    {
        $date = new DateTimeImmutable($start);

        return $unit === 'week' ? 'Week of ' . $date->format('M j') : $date->format('F Y');
    }

    /** Short x-axis label: "Nov 30" for weeks, "Nov" for months ("Jan '27" in January, to show the year). */
    private static function axisLabel(string $start, string $unit): string
    {
        $date = new DateTimeImmutable($start);

        if ($unit === 'week') {
            return $date->format('M j');
        }

        return $date->format('n') === '1' ? $date->format("M 'y") : $date->format('M');
    }
}
