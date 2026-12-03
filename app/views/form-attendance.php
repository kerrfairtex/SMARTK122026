<?php
/**
 * SF2 Daily Attendance Report of Learners.
 *
 * @var array{name:string, id:string} $school
 * @var string $schoolYear
 * @var array{name:string, adviser:string, grade:string} $section
 * @var int $sectionId
 * @var string $month Y-m
 * @var array<string,string> $months
 * @var list<string> $days
 * @var list<array{name:string, sex:string, marks:array<string,string>, absent:int, tardy:int}> $learners
 * @var array<string,array{M:int, F:int, T:int}> $present
 * @var string $csvUrl
 */
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$span = count($days) + 4;
?>
<div class="no-print form-tools">
    <a href="<?= View::e(TeacherPages::url('forms')) ?>">← DepEd Forms</a>
    <form method="get" action="./" class="inline-form">
        <input type="hidden" name="page" value="forms">
        <input type="hidden" name="form" value="sf2">
        <input type="hidden" name="section" value="<?= $sectionId ?>">
        <label for="month">Month</label>
        <select id="month" name="month">
            <?php foreach ($months as $value => $label) : ?>
                <option value="<?= View::e($value) ?>" <?= $value === $month ? 'selected' : '' ?>><?= View::e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="button button-quiet">Show</button>
    </form>
    <a class="button button-quiet" href="<?= View::e($csvUrl) ?>">Download CSV (Excel)</a>
</div>

<section class="sheet" aria-labelledby="sheet-title">
    <h1 id="sheet-title">School Form 2 (SF2) Daily Attendance Report of Learners</h1>
    <p class="sheet-sub">(This replaces Form 1, Form 2 &amp; STS Form 4 - Absenteeism and Dropout Profile)</p>
    <dl class="sheet-meta">
        <div><dt>School ID</dt><dd><?= View::e($school['id']) ?></dd></div>
        <div><dt>School Year</dt><dd><?= View::e($schoolYear) ?></dd></div>
        <div><dt>Month</dt><dd><?= View::e($months[$month]) ?></dd></div>
        <div><dt>Name of School</dt><dd><?= View::e($school['name']) ?></dd></div>
        <div><dt>Grade Level</dt><dd><?= View::e($section['grade']) ?></dd></div>
        <div><dt>Section</dt><dd><?= View::e($section['name']) ?></dd></div>
        <div><dt>Adviser</dt><dd><?= View::e($section['adviser']) ?></dd></div>
    </dl>
    <div class="table-scroll" role="region" aria-label="Daily attendance" tabindex="0">
        <table class="sheet-table sheet-days">
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Learner's Name (Last, First, Middle)</th>
                    <?php foreach ($days as $day) : ?>
                        <th scope="col"><?= date('j', (int) strtotime($day)) ?><br><abbr title="<?= date('l', (int) strtotime($day)) ?>"><?= substr(date('D', (int) strtotime($day)), 0, 2) ?></abbr></th>
                    <?php endforeach; ?>
                    <th scope="col">Absent</th>
                    <th scope="col">Tardy</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($learners === []) : ?>
                    <tr><td colspan="<?= $span ?>">No learners in this section for <?= View::e($months[$month]) ?>.</td></tr>
                <?php endif; ?>
                <?php $n = 0; $current = null; foreach ($learners as $l) : ?>
                    <?php if ($l['sex'] !== $current) : $current = $l['sex']; ?>
                        <tr class="sheet-group"><th colspan="<?= $span ?>" scope="rowgroup"><?= $current === 'M' ? 'MALE' : ($current === 'F' ? 'FEMALE' : 'SEX NOT RECORDED') ?></th></tr>
                    <?php endif; $n++; ?>
                    <tr>
                        <td class="num"><?= $n ?></td>
                        <th scope="row"><?= View::e($l['name']) ?></th>
                        <?php foreach ($days as $day) : ?>
                            <td class="mark"><?= View::e($l['marks'][$day] ?? '') ?></td>
                        <?php endforeach; ?>
                        <td class="num"><?= $l['absent'] ?></td>
                        <td class="num"><?= $l['tardy'] ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <?php if ($learners !== []) : ?>
                <tfoot>
                    <?php foreach (['M' => 'Male', 'F' => 'Female', 'T' => 'Combined'] as $key => $label) : ?>
                        <tr>
                            <th scope="row" colspan="2"><?= $label ?> present</th>
                            <?php foreach ($days as $day) : ?><td class="mark"><?= $present[$day][$key] ?></td><?php endforeach; ?>
                            <td></td><td></td>
                        </tr>
                    <?php endforeach; ?>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
    <p class="sheet-note">Legend: blank = present, <strong>x</strong> = absent, <strong>T</strong> = tardy. Marks come from the attendance taken in the section's Advisory class.</p>
</section>
