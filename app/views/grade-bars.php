<?php
/**
 * Learners enrolled per grade as horizontal bars (server-drawn SVG: the app
 * runs no scripts). One series, so no legend: each bar is named on the left
 * and its count sits at the bar's end. Hover or focus shows the details;
 * the table below has the same numbers.
 *
 * @var list<array{title:string, enrolled:int, unplaced:int}> $grades
 */
use SmartCampus\App\View;

$grades = array_values(array_filter($grades, static fn (array $g): bool => (int) $g['enrolled'] > 0));
$max = max([1, ...array_map(static fn (array $g): int => (int) $g['enrolled'], $grades)]);
$labelWidth = 96;
$barWidth = 300;
$row = 30;
$bar = 12;
$height = count($grades) * $row;
?>
<?php if ($grades !== []) : ?>
    <figure class="grade-bars">
        <figcaption>Learners enrolled per grade</figcaption>
        <svg class="grade-chart" viewBox="0 0 <?= $labelWidth + $barWidth + 48 ?> <?= $height ?>" role="list" aria-label="Learners enrolled per grade">
            <?php foreach ($grades as $i => $g) : ?>
                <?php
                $n = (int) $g['enrolled'];
                $w = max(2.0, $barWidth * $n / $max);
                $y = $i * $row + ($row - $bar) / 2;
                $r = min(4.0, $w / 2);
                // Rounded only at the data end; square at the baseline.
                $path = sprintf('M%1$.1f %2$.1fh%3$.1fa%4$.1f %4$.1f 0 0 1 %4$.1f %4$.1fv%5$.1fa%4$.1f %4$.1f 0 0 1 -%4$.1f %4$.1fh-%3$.1fz', $labelWidth, $y, $w - $r, $r, $bar - 2 * $r);
                $detail = $g['title'] . ': ' . $n . ' enrolled' . ((int) $g['unplaced'] > 0 ? ', ' . (int) $g['unplaced'] . ' without a section' : '');
                ?>
                <g class="grade-row" role="listitem" tabindex="0" aria-label="<?= View::e($detail) ?>">
                    <title><?= View::e($detail) ?></title>
                    <rect class="grade-hit" x="0" y="<?= $i * $row ?>" width="<?= $labelWidth + $barWidth + 48 ?>" height="<?= $row ?>"/>
                    <text class="grade-label" x="<?= $labelWidth - 8 ?>" y="<?= $i * $row + $row / 2 ?>" text-anchor="end" dominant-baseline="central"><?= View::e($g['title']) ?></text>
                    <path class="grade-bar" d="<?= $path ?>"/>
                    <text class="grade-value" x="<?= sprintf('%.1f', $labelWidth + $w + 6) ?>" y="<?= $i * $row + $row / 2 ?>" dominant-baseline="central"><?= $n ?></text>
                </g>
            <?php endforeach; ?>
        </svg>
    </figure>
<?php endif; ?>
