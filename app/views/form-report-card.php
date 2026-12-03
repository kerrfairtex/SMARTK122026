<?php
/**
 * SF9 Learner's Progress Report Card.
 *
 * @var array{name:string, id:string} $school
 * @var string $schoolYear
 * @var array{name:string, adviser:string, grade:string} $section
 * @var int $sectionId
 * @var array{lrn:string, name:string, sex:string, age:string} $learner
 * @var array{subjects:list<array{title:string, quarters:list<?int>, final:?int, remarks:string}>, average:?int} $grades
 * @var list<array{month:string, days:int, present:int, absent:int}> $attendance
 */
use SmartCampus\App\DepEdGrading;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$cell = static fn (?int $grade): string => $grade === null ? '' : ($grade < DepEdGrading::PASSING ? '<span class="failing">' . $grade . '</span>' : (string) $grade);
?>
<div class="no-print form-tools">
    <a href="<?= View::e(TeacherPages::url('forms', ['form' => 'sf9', 'section' => $sectionId])) ?>">← <?= View::e($section['name']) ?> report cards</a>
</div>

<section class="sheet" aria-labelledby="sheet-title">
    <h1 id="sheet-title">Learner's Progress Report Card (SF9)</h1>
    <p class="sheet-sub"><?= View::e($school['name']) ?><?= $school['id'] !== '' ? ' · School ID ' . View::e($school['id']) : '' ?> · School Year <?= View::e($schoolYear) ?></p>
    <dl class="sheet-meta">
        <div><dt>Name</dt><dd><?= View::e($learner['name']) ?></dd></div>
        <div><dt>LRN</dt><dd><?= $learner['lrn'] !== '' ? View::e($learner['lrn']) : '____________' ?></dd></div>
        <div><dt>Age</dt><dd><?= $learner['age'] !== '' ? View::e($learner['age']) : '____' ?></dd></div>
        <div><dt>Sex</dt><dd><?= $learner['sex'] !== '' ? View::e($learner['sex'] === 'M' ? 'Male' : 'Female') : '____' ?></dd></div>
        <div><dt>Grade</dt><dd><?= View::e($section['grade']) ?></dd></div>
        <div><dt>Section</dt><dd><?= View::e($section['name']) ?></dd></div>
        <div><dt>Adviser</dt><dd><?= View::e($section['adviser']) ?></dd></div>
    </dl>

    <h2>Report on Learning Progress and Achievement</h2>
    <div class="table-scroll" role="region" aria-label="Grades" tabindex="0">
        <table class="sheet-table">
            <thead>
                <tr>
                    <th scope="col">Learning Areas</th>
                    <th scope="col">1</th><th scope="col">2</th><th scope="col">3</th><th scope="col">4</th>
                    <th scope="col">Final Grade</th>
                    <th scope="col">Remarks</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($grades['subjects'] === []) : ?>
                    <tr><td colspan="7">No quarterly grades have been posted yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($grades['subjects'] as $subject) : ?>
                    <tr>
                        <th scope="row"><?= View::e($subject['title']) ?></th>
                        <?php foreach ($subject['quarters'] as $grade) : ?>
                            <td class="mark"><?= $cell($grade) ?></td>
                        <?php endforeach; ?>
                        <td class="mark"><strong><?= $cell($subject['final']) ?></strong></td>
                        <td><?= View::e($subject['remarks']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row" colspan="5">General Average</th>
                    <td class="mark"><strong><?= $cell($grades['average']) ?></strong></td>
                    <td><?= $grades['average'] === null ? '' : ($grades['average'] >= DepEdGrading::PASSING ? 'Passed' : 'Failed') ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
    <p class="sheet-note">Descriptors: Outstanding 90–100 · Very Satisfactory 85–89 · Satisfactory 80–84 · Fairly Satisfactory 75–79 · Did Not Meet Expectations below 75. Final grades and the general average appear once all four quarters are posted.</p>

    <h2>Report on Attendance</h2>
    <?php if ($attendance === []) : ?>
        <p>No school days on the calendar yet.</p>
    <?php else : ?>
        <div class="table-scroll" role="region" aria-label="Attendance" tabindex="0">
            <table class="sheet-table">
                <thead>
                    <tr>
                        <th scope="col"><span class="visually-hidden">Count</span></th>
                        <?php foreach ($attendance as $month) : ?><th scope="col"><?= View::e($month['month']) ?></th><?php endforeach; ?>
                        <th scope="col">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (['days' => 'No. of school days', 'present' => 'No. of days present', 'absent' => 'No. of days absent'] as $key => $label) : ?>
                        <tr>
                            <th scope="row"><?= $label ?></th>
                            <?php foreach ($attendance as $month) : ?><td class="mark"><?= $month[$key] ?></td><?php endforeach; ?>
                            <td class="mark"><strong><?= array_sum(array_column($attendance, $key)) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <div class="sheet-signatures">
        <p>____________________________<br><?= View::e($section['adviser']) ?><br><span class="small">Adviser</span></p>
        <p>____________________________<br><span class="small">Parent / Guardian</span></p>
    </div>
</section>
