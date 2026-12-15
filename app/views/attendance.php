<?php
/**
 * @var list<array{title:string, state_code:string, sessions:int}> $totals
 * @var list<array{date:string, code:string, state_code:string, subject:string, period:string, comment:string}> $exceptions
 */
use SmartCampus\App\StudentRecords;
use SmartCampus\App\View;
?>
<h1>Attendance</h1>
<p class="muted">Counted per class, for this school year so far.</p>

<?php if ($totals === []) : ?>
    <div class="panel empty">
        <p>No attendance has been recorded for you yet this school year.</p>
    </div>
<?php else : ?>
    <ul class="stats">
        <?php foreach ($totals as $total) : ?>
            <li class="stat<?= $total['state_code'] === 'A' ? ' stat-alert' : '' ?>">
                <span class="stat-value"><?= View::e((string) $total['sessions']) ?></span>
                <span class="stat-label"><?= View::e($total['title']) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>

    <h2>Absences and late arrivals</h2>
    <?php if ($exceptions === []) : ?>
        <p class="muted">None recorded so far.</p>
    <?php else : ?>
        <ul class="list">
            <?php foreach ($exceptions as $entry) : ?>
                <li>
                    <span class="tag<?= $entry['state_code'] === 'A' ? ' tag-alert' : '' ?>"><?= View::e($entry['code']) ?></span>
                    <strong><?= View::e($entry['date']) ?></strong>
                    <span class="muted small">
                        <?= View::e(implode(' · ', array_filter([$entry['subject'], $entry['period']]))) ?>
                    </span>
                    <?php if ($entry['comment'] !== '') : ?>
                        <p><?= View::e($entry['comment']) ?></p>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (count($exceptions) >= StudentRecords::EXCEPTIONS_SHOWN) : ?>
            <p class="muted small">Showing the <?= StudentRecords::EXCEPTIONS_SHOWN ?> most recent.</p>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
