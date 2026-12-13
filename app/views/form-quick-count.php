<?php
/**
 * Headcounts for LIS Quick Count: learners enrolled today by grade and sex,
 * Senior High also by track.
 *
 * @var array{name:string, id:string} $school
 * @var string $schoolYear
 * @var list<array{grade:string, M:int, F:int, T:int, tracks:array<string,array{M:int, F:int, T:int}>}> $grades
 * @var array{M:int, F:int, T:int} $total
 * @var string $asOf Y-m-d
 * @var string $csvUrl
 */
use SmartCampus\App\BeefFields;
use SmartCampus\App\Format;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$unsexed = $total['T'] - $total['M'] - $total['F'];
$untracked = 0;
foreach ($grades as $grade) {
    $untracked += $grade['tracks']['']['T'] ?? 0;
}
?>
<div class="no-print form-tools">
    <a href="<?= View::e(TeacherPages::url('forms')) ?>">← DepEd Forms</a>
    <a class="button button-quiet" href="<?= View::e($csvUrl) ?>">Download CSV (Excel)</a>
</div>

<section class="sheet" aria-labelledby="sheet-title">
    <h1 id="sheet-title">Quick Count</h1>
    <p class="sheet-sub">Learners enrolled as of <?= View::e(Format::date($asOf)) ?>, to type into the LIS Quick Count facility</p>
    <dl class="sheet-meta">
        <div><dt>School Name</dt><dd><?= View::e($school['name']) ?></dd></div>
        <div><dt>School ID</dt><dd><?= View::e($school['id']) ?></dd></div>
        <div><dt>School Year</dt><dd><?= View::e($schoolYear) ?></dd></div>
    </dl>
    <div class="table-scroll" role="region" aria-label="Quick Count" tabindex="0">
        <table class="sheet-table quick-count">
            <thead>
                <tr><th scope="col">Grade level</th><th scope="col" class="num">Male</th><th scope="col" class="num">Female</th><th scope="col" class="num">Total</th></tr>
            </thead>
            <tbody>
                <?php if ($grades === []) : ?>
                    <tr><td colspan="4">No learners are enrolled yet for this school year.</td></tr>
                <?php endif; ?>
                <?php foreach ($grades as $grade) : ?>
                    <tr>
                        <th scope="row"><?= View::e($grade['grade']) ?></th>
                        <td class="num"><?= $grade['M'] ?></td>
                        <td class="num"><?= $grade['F'] ?></td>
                        <td class="num"><?= $grade['T'] ?></td>
                    </tr>
                    <?php foreach ($grade['tracks'] as $track => $counts) : ?>
                        <tr class="quick-count-track">
                            <th scope="row"><?= View::e(BeefFields::TRACKS[$track] ?? 'Track not recorded') ?></th>
                            <td class="num"><?= $counts['M'] ?></td>
                            <td class="num"><?= $counts['F'] ?></td>
                            <td class="num"><?= $counts['T'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr><th scope="row">Total</th><td class="num"><?= $total['M'] ?></td><td class="num"><?= $total['F'] ?></td><td class="num"><?= $total['T'] ?></td></tr>
            </tfoot>
        </table>
    </div>
    <p class="sheet-note">Grade levels with no learners enrolled are left out.</p>
    <?php if ($unsexed > 0) : ?>
        <p class="sheet-note"><?= $unsexed ?> <?= $unsexed === 1 ? 'learner has' : 'learners have' ?> no sex recorded: they count in Total only. Add it on the learner's record.</p>
    <?php endif; ?>
    <?php if ($untracked > 0) : ?>
        <p class="sheet-note"><?= $untracked ?> Senior High <?= $untracked === 1 ? 'learner has' : 'learners have' ?> no track recorded (they applied before the form asked, or were enrolled without an application). Check them before typing the Academic and Tech-Pro counts.</p>
    <?php endif; ?>
</section>
