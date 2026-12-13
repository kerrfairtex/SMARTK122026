<?php
/**
 * SF1 School Register.
 *
 * @var array{name:string, id:string} $school
 * @var string $schoolYear
 * @var string $grade
 * @var array<string,mixed>|null $section
 * @var list<array<string,mixed>> $learners
 * @var array{M:int, F:int} $counts
 * @var string $csvUrl
 * @var string $lisUrl The same learners in LIS order, names split.
 */
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$headers = ['LRN', 'Name (Last, First, Middle)', 'Sex', 'Birth Date', 'Age*', 'Mother Tongue', 'IP', 'Religion', 'Address', "Father's Name", "Mother's Maiden Name", 'Guardian', 'Relationship', 'Contact Number', 'Remarks'];
$span = count($headers) + 1;
$blank = static fn (string $value): string => $value !== '' ? View::e($value) : '____________';
?>
<div class="no-print form-tools">
    <a href="<?= View::e(TeacherPages::url('forms')) ?>">← DepEd Forms</a>
    <a class="button button-quiet" href="<?= View::e($csvUrl) ?>">Download CSV (Excel)</a>
    <?php if (isset($lisUrl)) : ?>
        <a class="button button-quiet" href="<?= View::e($lisUrl) ?>">Download list for LIS encoding (CSV)</a>
    <?php endif; ?>
</div>
<p class="no-print notice">This is a pre-encoding draft to check and copy from. The official SF1 is generated in LIS once the learners are encoded there.</p>

<section class="sheet" aria-labelledby="sheet-title">
    <h1 id="sheet-title">School Form 1 (SF1) School Register <span class="sheet-draft">Pre-encoding draft</span></h1>
    <p class="sheet-sub">(This replaces Form 1, Master List &amp; STS Form 2-Family Background and Profile)</p>
    <dl class="sheet-meta">
        <div><dt>School Name</dt><dd><?= $blank($school['name']) ?></dd></div>
        <div><dt>School ID</dt><dd><?= $blank($school['id']) ?></dd></div>
        <div><dt>School Year</dt><dd><?= View::e($schoolYear) ?></dd></div>
        <div><dt>Grade Level</dt><dd><?= View::e($grade) ?></dd></div>
        <div><dt>Section</dt><dd><?= $blank((string) ($section['name'] ?? '')) ?></dd></div>
    </dl>
    <div class="table-scroll" role="region" aria-label="SF1 learners" tabindex="0">
        <table class="sheet-table">
            <thead>
                <tr><th scope="col">#</th><?php foreach ($headers as $header) : ?><th scope="col"><?= View::e($header) ?></th><?php endforeach; ?></tr>
            </thead>
            <tbody>
                <?php if ($learners === []) : ?>
                    <tr><td colspan="<?= $span ?>">No learners are enrolled here for SY <?= View::e($schoolYear) ?>.</td></tr>
                <?php endif; ?>
                <?php $n = 0; $current = null; foreach ($learners as $l) : ?>
                    <?php if ($l['sex'] !== $current) : $current = $l['sex']; ?>
                        <tr class="sheet-group"><th colspan="<?= $span ?>" scope="rowgroup"><?= $current === 'M' ? 'MALE' : ($current === 'F' ? 'FEMALE' : 'SEX NOT RECORDED') ?></th></tr>
                    <?php endif; $n++; ?>
                    <tr>
                        <td class="num"><?= $n ?></td>
                        <td class="num"><?= $l['lrn'] !== '' ? View::e($l['lrn']) : '<span class="failing">none</span>' ?></td>
                        <td><?= View::e($l['name']) ?></td>
                        <td><?= View::e($l['sex']) ?></td>
                        <td class="num"><?= View::e($l['birth_date']) ?></td>
                        <td class="num"><?= View::e($l['age']) ?></td>
                        <td><?= View::e($l['mother_tongue'] ?? '') ?></td>
                        <td><?= View::e($l['ip'] ?? '') ?></td>
                        <td><?= View::e($l['religion'] ?? '') ?></td>
                        <td><?= View::e($l['address']) ?></td>
                        <td><?= View::e($l['father'] ?? '') ?></td>
                        <td><?= View::e($l['mother'] ?? '') ?></td>
                        <td><?= View::e($l['guardian']) ?></td>
                        <td><?= View::e($l['relation']) ?></td>
                        <td class="num"><?= View::e($l['phone']) ?></td>
                        <td></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="sheet-totals"><strong>Male:</strong> <?= $counts['M'] ?> · <strong>Female:</strong> <?= $counts['F'] ?> · <strong>Total:</strong> <?= count($learners) ?></p>
    <p class="sheet-note">* Age as of the first Friday of June. Mother tongue, IP, religion and parents' names come from the enrollment application; fill in any blanks by hand.</p>
</section>
