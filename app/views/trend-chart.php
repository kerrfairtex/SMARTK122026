<?php
/**
 * New applications per week or month: line chart with a CSS-only hover and
 * focus readout (no scripts allowed by the CSP), plus a table view.
 *
 * @var array<string,mixed>|null $trend TrendChart::build() result, or null if it failed to load.
 * @var 'week'|'month' $unit
 * @var int $periods
 * @var array<string,string> $keep Query values to keep in the range links.
 */
use SmartCampus\App\TeacherPages;
use SmartCampus\App\TrendChart;
use SmartCampus\App\View;

$ranges = ['week' => 'Last ' . $periods . ' weeks', 'month' => 'Last ' . $periods . ' months'];
$span = $unit === 'week' ? $periods . ' weeks' : $periods . ' months';
?>
<section class="panel trend" aria-labelledby="trend-title">
    <h2 id="trend-title">New applications</h2>

    <nav aria-label="Chart range">
        <ul class="tabs tabs-small">
            <?php foreach ($ranges as $value => $label) : ?>
                <li><a href="<?= View::e(TeacherPages::url('enrollment', $keep + ['trend' => $value === 'week' ? '' : $value])) ?>" <?= $unit === $value ? 'aria-current="page"' : '' ?>><?= View::e($label) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </nav>

    <?php if ($trend === null) : ?>
        <p class="muted">The chart could not be loaded. The list of applications below is not affected.</p>
    <?php elseif ($trend['total'] === 0) : ?>
        <p class="muted">No applications in the last <?= View::e($span) ?>.</p>
    <?php else :
        $plot = $trend['plot'];
        $last = end($trend['points']);
        ?>
        <p class="trend-total"><strong><?= number_format($trend['total']) ?></strong> in the last <?= View::e($span) ?></p>

        <svg class="trend-chart" viewBox="0 0 <?= TrendChart::WIDTH ?> <?= TrendChart::HEIGHT ?>" role="group" aria-labelledby="trend-title">
            <g aria-hidden="true">
                <?php foreach ($trend['ticks'] as $tick) : ?>
                    <line class="trend-grid" x1="<?= $plot['left'] ?>" x2="<?= $plot['right'] ?>" y1="<?= $tick['y'] ?>" y2="<?= $tick['y'] ?>"/>
                    <text class="trend-axis" x="<?= $plot['left'] - 6 ?>" y="<?= $tick['y'] ?>" text-anchor="end" dominant-baseline="middle"><?= View::e($tick['label']) ?></text>
                <?php endforeach; ?>
                <?php foreach ($trend['points'] as $point) : ?>
                    <?php if ($point['axis'] !== null) : ?>
                        <text class="trend-axis" x="<?= $point['x'] ?>" y="<?= $plot['bottom'] + 18 ?>" text-anchor="middle"><?= View::e($point['axis']) ?></text>
                    <?php endif; ?>
                <?php endforeach; ?>

                <path class="trend-area" d="<?= View::e($trend['area']) ?>"/>
                <path class="trend-line" d="<?= View::e($trend['line']) ?>"/>
                <circle class="trend-dot" cx="<?= $last['x'] ?>" cy="<?= $last['y'] ?>" r="4"/>
                <text class="trend-end" x="<?= $last['x'] + 8 ?>" y="<?= $last['y'] ?>" dominant-baseline="middle"><?= $last['n'] ?></text>
            </g>

            <?php foreach ($trend['points'] as $point) :
                $tip = $point['tip'];
                ?>
                <g class="trend-point" tabindex="0" role="img" aria-label="<?= View::e($point['period'] . ': ' . $tip['value']) ?>">
                    <rect class="trend-hit" x="<?= $point['hit']['x'] ?>" y="0" width="<?= $point['hit']['width'] ?>" height="<?= $plot['bottom'] ?>"/>
                    <g class="trend-readout" aria-hidden="true">
                        <line class="trend-crosshair" x1="<?= $point['x'] ?>" x2="<?= $point['x'] ?>" y1="<?= $plot['top'] ?>" y2="<?= $plot['bottom'] ?>"/>
                        <circle class="trend-dot" cx="<?= $point['x'] ?>" cy="<?= $point['y'] ?>" r="4"/>
                        <rect class="trend-tip" x="<?= $tip['x'] ?>" y="<?= $tip['y'] ?>" width="<?= $tip['width'] ?>" height="<?= TrendChart::TIP_HEIGHT ?>" rx="6"/>
                        <text class="trend-tip-value" x="<?= $tip['x'] + 8 ?>" y="<?= $tip['y'] + 19 ?>"><?= View::e($tip['value']) ?></text>
                        <text class="trend-tip-period" x="<?= $tip['x'] + 8 ?>" y="<?= $tip['y'] + 37 ?>"><?= View::e($tip['period']) ?></text>
                    </g>
                </g>
            <?php endforeach; ?>
        </svg>

        <details class="trend-table">
            <summary>Show as a table</summary>
            <div class="table-scroll" role="region" aria-label="New applications by <?= $unit ?>" tabindex="0">
                <table class="table">
                    <thead><tr><th scope="col"><?= $unit === 'week' ? 'Week' : 'Month' ?></th><th scope="col" class="num">Applications</th></tr></thead>
                    <tbody>
                        <?php foreach (array_reverse($trend['points']) as $point) : ?>
                            <tr><th scope="row"><?= View::e($point['period']) ?></th><td class="num"><?= $point['n'] ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    <?php endif; ?>
</section>
