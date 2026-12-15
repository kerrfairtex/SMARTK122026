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
 * @var string $followUp A FOLLOW_UPS key, or '' for none.
 * @var string $intake 'early_registration' to list only those, or ''.
 * @var array<string,int> $followUpCounts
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
    <p class="actions">
        <a class="button" href="<?= View::e(TeacherPages::url('enrollment', ['view' => 'new'])) ?>">Add walk-in application</a>
        <a class="button button-quiet" href="<?= View::e(TeacherPages::url('enrollment', ['view' => 'visits'])) ?>">Visit times</a>
    </p>
<?php endif; ?>

<?= View::render('enrollment-window', ['window' => $window, 'link' => $admin]) ?>

<?php $intake ??= ''; ?>
<?php $trendParam = $unit === 'month' ? 'month' : ''; ?>
<?= View::render('trend-chart', ['trend' => $trend, 'unit' => $unit, 'periods' => $periods, 'keep' => ['status' => $status, 'q' => $query]]) ?>

<nav aria-label="Application status">
    <ul class="tabs">
        <li><a href="<?= View::e(TeacherPages::url('enrollment', ['trend' => $trendParam])) ?>" <?= $status === '' && $followUp === '' ? 'aria-current="page"' : '' ?>>All (<?= array_sum($counts) ?>)</a></li>
        <?php foreach (Enrollment::STATUSES as $value => $label) : ?>
            <li><a href="<?= View::e(TeacherPages::url('enrollment', ['status' => $value, 'trend' => $trendParam])) ?>" <?= $status === $value ? 'aria-current="page"' : '' ?>><?= $label ?> (<?= $counts[$value] ?>)</a></li>
        <?php endforeach; ?>
    </ul>
</nav>
<nav aria-label="Enrolled learners to follow up">
    <ul class="tabs tabs-follow">
        <?php foreach (Enrollment::FOLLOW_UPS as $value => $label) : ?>
            <li><a href="<?= View::e(TeacherPages::url('enrollment', ['follow' => $value, 'trend' => $trendParam])) ?>" <?= $followUp === $value ? 'aria-current="page"' : '' ?>><?= View::e($label) ?> (<?= (int) ($followUpCounts[$value] ?? 0) ?>)</a></li>
        <?php endforeach; ?>
    </ul>
</nav>

<form method="get" action="./" class="filters">
    <input type="hidden" name="page" value="enrollment">
    <input type="hidden" name="status" value="<?= View::e($status) ?>">
    <?php if ($followUp !== '') : ?>
        <input type="hidden" name="follow" value="<?= View::e($followUp) ?>">
    <?php endif; ?>
    <?php if ($trendParam !== '') : ?>
        <input type="hidden" name="trend" value="month">
    <?php endif; ?>
    <div>
        <label for="q">Name, reference or LRN</label>
        <input id="q" name="q" type="text" value="<?= View::e($query) ?>" maxlength="100">
    </div>
    <label class="check">
        <input type="checkbox" name="intake" value="early_registration" <?= $intake === 'early_registration' ? 'checked' : '' ?>>
        Early registration only
    </label>
    <button type="submit" class="button button-quiet">Search</button>
</form>

<?php if ($admin) : ?>
    <?php $listParams = ['status' => $status, 'follow' => $followUp, 'q' => $query, 'intake' => $intake]; ?>
    <p class="actions">
        <a class="button button-quiet" href="<?= View::e(TeacherPages::url('enrollment', $listParams + ['format' => 'print'])) ?>">Print list</a>
        <a class="button button-quiet" href="<?= View::e(TeacherPages::url('enrollment', $listParams + ['format' => 'csv'])) ?>">Download CSV (Excel)</a>
        <span class="muted small">Everyone on this tab and search (the screen shows up to 100), sorted by grade and name.</span>
    </p>
<?php endif; ?>

<?php if ($applications === []) : ?>
    <div class="panel empty">
        <p><?= $query !== '' ? 'No applications match your search.' : ($followUp === 'documents' ? 'No enrolled learner is missing a required document.' : ($followUp === 'lis' ? 'Every enrolled learner is marked as encoded in LIS.' : 'No applications here.')) ?></p>
    </div>
<?php else : ?>
    <?php
    // On a follow-up list, staff can tick learners and mark them in one go.
    $bulk = in_array($followUp, ['lis', 'documents'], true);
    $bulkLabel = $followUp === 'lis' ? 'as encoded in LIS' : 'required documents received';
    ?>
    <?php if ($bulk) : ?>
    <form method="post" action="<?= View::e(TeacherPages::url('enrollment', ['follow' => $followUp])) ?>" class="bulk">
        <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
        <input type="hidden" name="action" value="<?= $followUp === 'lis' ? 'bulk-lis' : 'bulk-documents' ?>">
    <?php endif; ?>
    <div class="table-scroll" role="region" aria-label="Applications" tabindex="0">
        <table class="table table-stack">
            <thead>
                <tr><?php if ($bulk) : ?><th scope="col"><span class="visually-hidden">Select</span></th><?php endif; ?><th scope="col">Learner</th><th scope="col">Grade</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col">Documents checked</th><th scope="col">Applied</th><th scope="col">Reference</th></tr>
            </thead>
            <tbody>
                <?php foreach ($applications as $application) : ?>
                    <tr>
                        <?php if ($bulk) : ?>
                            <td class="pick">
                                <label class="pick-box">
                                    <input type="checkbox" name="ids[]" value="<?= (int) $application['id'] ?>">
                                    <span class="visually-hidden">Select <?= View::e((string) $application['name'] ?: (string) $application['ref']) ?></span>
                                </label>
                                <input type="hidden" name="listed[]" value="<?= (int) $application['id'] ?>">
                            </td>
                        <?php endif; ?>
                        <th scope="row">
                            <a href="<?= View::e(TeacherPages::url('enrollment', ['id' => $application['id']])) ?>"><?= View::e((string) $application['name'] ?: (($application['purged'] ?? 'f') === 't' ? 'Details cleared' : 'No name')) ?></a>
                        </th>
                        <td data-label="Grade"><?= View::e((string) $application['grade_level']) ?></td>
                        <td data-label="Type"><?= View::e(Enrollment::typeLabel((string) $application['enrollment_type'])) ?></td>
                        <td data-label="Status">
                            <span class="tag <?= Enrollment::statusTone((string) $application['status']) ?>"><?= View::e(Enrollment::STATUSES[$application['status']] ?? (string) $application['status']) ?></span>
                            <?php if (($application['intake'] ?? null) === 'early_registration') : ?>
                                <span class="tag tag-quiet">Early registration</span>
                            <?php endif; ?>
                            <?php if (!empty($application['student_id']) && ($application['purged'] ?? 'f') !== 't') : ?>
                                <span class="muted small"><?= View::e(implode(', ', array_filter([
                                    Enrollment::missingDocuments($application) !== [] ? 'documents pending' : null,
                                    ($application['in_lis'] ?? 'f') === 't' ? 'in LIS' : 'not in LIS',
                                ]))) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="num" data-label="Documents checked"><?= count(Enrollment::documentKeys((string) $application['documents_received'])) ?> of <?= count(Enrollment::DOCUMENTS) ?></td>
                        <td data-label="Applied"><?= View::e(Format::date((string) $application['created_at'])) ?></td>
                        <td class="num" data-label="Reference"><?= View::e((string) $application['ref']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($bulk) : ?>
        <div class="actions bulk-actions">
            <button type="submit" name="scope" value="ticked" class="button">Mark ticked <?= View::e($bulkLabel) ?></button>
            <button type="submit" name="scope" value="all" class="button button-quiet">Mark all <?= count($applications) ?> listed</button>
        </div>
        <p class="muted small"><?= $followUp === 'lis'
            ? 'Only learners still not marked change. You can undo one on the learner\'s application.'
            : 'Ticks the PSA birth certificate and report card (and transfer credentials for transferees). You can change one on the learner\'s application.' ?></p>
    </form>
    <?php endif; ?>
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
