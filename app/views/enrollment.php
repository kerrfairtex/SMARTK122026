<?php
/**
 * @var list<array<string,mixed>> $applications
 * @var array<string,int> $counts
 * @var string $status
 * @var string $query
 * @var array<string,mixed>|null $trend
 * @var 'week'|'month' $unit
 * @var int $periods
 * @var array<string,mixed>|null $window
 * @var bool $admin
 * @var array{due:int, cutoff:string}|null $retention Admins: old applications to clear.
 * @var string $csrf
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\Enrollment;
use SmartCampus\App\Format;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;
?>
<h1>Enrollment</h1>
<p class="muted">Enrollment applications. Approve or reject new ones, then enroll the approved learners.</p>
<?php if ($admin) : ?>
    <p><a class="button" href="<?= View::e(TeacherPages::url('enrollment', ['view' => 'new'])) ?>">Add walk-in application</a></p>
<?php endif; ?>

<?= View::render('enrollment-window', ['window' => $window, 'link' => $admin]) ?>

<?php $trendParam = $unit === 'month' ? 'month' : ''; ?>
<?= View::render('trend-chart', ['trend' => $trend, 'unit' => $unit, 'periods' => $periods, 'keep' => ['status' => $status, 'q' => $query]]) ?>

<nav aria-label="Application status">
    <ul class="tabs">
        <li><a href="<?= View::e(TeacherPages::url('enrollment', ['trend' => $trendParam])) ?>" <?= $status === '' ? 'aria-current="page"' : '' ?>>All (<?= array_sum($counts) ?>)</a></li>
        <?php foreach (Enrollment::STATUSES as $value => $label) : ?>
            <li><a href="<?= View::e(TeacherPages::url('enrollment', ['status' => $value, 'trend' => $trendParam])) ?>" <?= $status === $value ? 'aria-current="page"' : '' ?>><?= $label ?> (<?= $counts[$value] ?>)</a></li>
        <?php endforeach; ?>
    </ul>
</nav>

<form method="get" action="./" class="filters">
    <input type="hidden" name="page" value="enrollment">
    <input type="hidden" name="status" value="<?= View::e($status) ?>">
    <?php if ($trendParam !== '') : ?>
        <input type="hidden" name="trend" value="month">
    <?php endif; ?>
    <div>
        <label for="q">Name, reference or LRN</label>
        <input id="q" name="q" type="text" value="<?= View::e($query) ?>" maxlength="100">
    </div>
    <button type="submit" class="button button-quiet">Search</button>
</form>

<?php if ($applications === []) : ?>
    <div class="panel empty">
        <p><?= $query !== '' ? 'No applications match your search.' : 'No applications here.' ?></p>
    </div>
<?php else : ?>
    <div class="table-scroll" role="region" aria-label="Applications" tabindex="0">
        <table class="table">
            <thead>
                <tr><th scope="col">Learner</th><th scope="col">Grade</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col">Documents checked</th><th scope="col">Applied</th><th scope="col">Reference</th></tr>
            </thead>
            <tbody>
                <?php foreach ($applications as $application) : ?>
                    <tr>
                        <th scope="row">
                            <a href="<?= View::e(TeacherPages::url('enrollment', ['id' => $application['id']])) ?>"><?= View::e((string) $application['name'] ?: (($application['purged'] ?? 'f') === 't' ? 'Details cleared' : 'No name')) ?></a>
                        </th>
                        <td><?= View::e((string) $application['grade_level']) ?></td>
                        <td><?= View::e(Enrollment::typeLabel((string) $application['enrollment_type'])) ?></td>
                        <td><span class="tag"><?= View::e(Enrollment::STATUSES[$application['status']] ?? (string) $application['status']) ?></span></td>
                        <td class="num"><?= count(Enrollment::documentKeys((string) $application['documents_received'])) ?> of <?= count(Enrollment::DOCUMENTS) ?></td>
                        <td><?= View::e(Format::date((string) $application['created_at'])) ?></td>
                        <td class="num"><?= View::e((string) $application['ref']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php if (($retention['due'] ?? 0) > 0) : ?>
    <?php $due = (int) $retention['due']; ?>
    <details class="panel danger-zone">
        <summary>Clear <?= $due ?> old <?= $due === 1 ? 'application' : 'applications' ?></summary>
        <p class="muted small"><?= $due ?> <?= $due === 1 ? 'application' : 'applications' ?> made before <?= View::e(Format::date($retention['cutoff'])) ?> did not lead to enrollment. The privacy notice tells families these are kept for one year. Clearing removes the learner's and family's personal details; the reference, grade, school year and status stay for counts. It can't be undone.</p>
        <form method="post" action="<?= View::e(TeacherPages::url('enrollment')) ?>" class="stack">
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
            <input type="hidden" name="action" value="clear-old">
            <label for="confirm-clear">Type <?= $due ?> to confirm</label>
            <input id="confirm-clear" name="confirm" inputmode="numeric" autocomplete="off" required>
            <button type="submit" class="button button-danger">Clear <?= $due ?> <?= $due === 1 ? 'application' : 'applications' ?></button>
        </form>
    </details>
<?php endif; ?>
