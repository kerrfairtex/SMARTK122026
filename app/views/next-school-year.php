<?php
/**
 * @var int $syear This school year.
 * @var bool $started Next school year is started.
 * @var list<array{id:int, title:string, next_id:?int}> $grades
 * @var int $gradeId Grade shown in the review.
 * @var array<int,int> $counts Learners per grade: now (not started) or next year (started).
 * @var list<array{student_id:int, name:string, grade_id:int, previous:string, repeats:bool}> $learners
 * @var list<string> $graduates
 * @var string $csrf
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$label = static fn (int $start): string => $start . '–' . ($start + 1);
$titles = array_column($grades, 'title', 'id');
?>
<h1>School year <?= $label($syear + 1) ?></h1>
<p><a href="<?= View::e(TeacherPages::url('school-year')) ?>">← School Year &amp; Quarters</a></p>

<?php if (!$started) : ?>
    <p class="muted">Do this once, after the last day of classes. Teachers, students and the homepage keep using <?= $label($syear) ?> until the school year is switched on the server.</p>

    <div class="panel">
        <h2>What happens</h2>
        <div class="table-scroll" role="region" aria-label="Learners moving up" tabindex="0">
            <table class="table">
                <thead><tr><th scope="col">Now</th><th scope="col">Learners</th><th scope="col">Next school year</th></tr></thead>
                <tbody>
                    <?php foreach ($grades as $grade) : ?>
                        <tr>
                            <th scope="row"><?= View::e($grade['title']) ?></th>
                            <td class="num"><?= $counts[$grade['id']] ?? 0 ?></td>
                            <td><?= $grade['next_id'] !== null ? 'Move up to ' . View::e($titles[$grade['next_id']] ?? '?') : 'Graduate' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <ul>
            <li>Staff accounts, terms, time slots, the calendar and attendance codes are copied. Term dates move one year later; adjust them afterwards.</li>
            <li>Learners who dropped out this year are not carried over.</li>
            <li>Sections are set up again for the new year in Sections &amp; Schedules, after the switch.</li>
            <li>Accounts or passwords changed after this step are not copied.</li>
        </ul>
        <form method="post" action="<?= View::e(TeacherPages::url('school-year')) ?>" class="stack">
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
            <input type="hidden" name="action" value="start-next">
            <label class="check">
                <input type="checkbox" name="confirm" value="1" required>
                Classes for <?= $label($syear) ?> are over and final grades are posted.
            </label>
            <button type="submit" class="button">Start school year <?= $label($syear + 1) ?></button>
        </form>
    </div>
<?php else : ?>
    <p class="muted">Every learner moved up a grade. Change the grade of any learner who repeats. Teachers, students and the homepage keep using <?= $label($syear) ?> until the school year is switched on the server.</p>

    <nav aria-label="Grade next school year">
        <ul class="tabs">
            <?php foreach ($grades as $grade) : ?>
                <li><a href="<?= View::e(TeacherPages::url('school-year', ['view' => 'next', 'grade' => $grade['id']])) ?>" <?= $grade['id'] === $gradeId ? 'aria-current="page"' : '' ?>><?= View::e($grade['title']) ?> (<?= $counts[$grade['id']] ?? 0 ?>)</a></li>
            <?php endforeach; ?>
        </ul>
    </nav>

    <?php if ($learners === []) : ?>
        <div class="panel empty"><p>No learners in <?= View::e($titles[$gradeId] ?? 'this grade') ?> next school year.</p></div>
    <?php else : ?>
        <div class="table-scroll" role="region" aria-label="Learners next school year" tabindex="0">
            <table class="table">
                <thead><tr><th scope="col">Learner</th><th scope="col">This year</th><th scope="col">Next school year</th></tr></thead>
                <tbody>
                    <?php foreach ($learners as $learner) : ?>
                        <tr>
                            <th scope="row"><?= View::e($learner['name']) ?><?= $learner['repeats'] ? ' <span class="tag">Repeats</span>' : '' ?></th>
                            <td><?= View::e($learner['previous'] !== '' ? $learner['previous'] : 'New') ?></td>
                            <td>
                                <form method="post" action="<?= View::e(TeacherPages::url('school-year', ['view' => 'next', 'grade' => $gradeId])) ?>" class="row-form">
                                    <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                                    <input type="hidden" name="student" value="<?= $learner['student_id'] ?>">
                                    <label class="visually-hidden" for="grade-<?= $learner['student_id'] ?>">Grade for <?= View::e($learner['name']) ?></label>
                                    <select id="grade-<?= $learner['student_id'] ?>" name="grade">
                                        <?php foreach ($grades as $grade) : ?>
                                            <option value="<?= $grade['id'] ?>" <?= $grade['id'] === $learner['grade_id'] ? 'selected' : '' ?>><?= View::e($grade['title']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="button button-quiet">Save</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php if ($graduates !== []) : ?>
    <h2><?= $started ? 'Graduated' : 'Will graduate' ?> (<?= count($graduates) ?>)</h2>
    <p class="muted small"><?= View::e(implode('; ', $graduates)) ?></p>
<?php endif; ?>
