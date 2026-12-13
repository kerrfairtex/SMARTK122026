<?php
/**
 * @var array<int,array{name:string, adviser:string, teacher_id:int, learners:int, grade_id:int, grade:string}> $sections
 * @var array<int,string> $grades Whole-grade SF1 (admins only).
 * @var bool $isAdviser
 * @var string $month This month, Y-m.
 */
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;
?>
<h1>DepEd Forms</h1>
<p class="muted">SF1 School Register (a pre-encoding draft: the official one comes from LIS), SF2 Daily Attendance and SF9 Report Card. Open a form, then use your browser's <strong>Print</strong> (or Share → Print on a phone) to print it or save it as PDF.</p>

<?php if ($sections === []) : ?>
    <div class="panel empty">
        <p><?= $isAdviser
            ? 'You are not the adviser of a section this school year.'
            : 'No sections yet. Add them in <a href="' . View::e(TeacherPages::url('sections')) . '">Sections &amp; Schedules</a>.' ?></p>
    </div>
<?php else : ?>
    <ul class="list">
        <?php foreach ($sections as $id => $section) : ?>
            <li class="card">
                <span class="card-title"><?= View::e($section['grade'] . ' — ' . $section['name']) ?></span>
                <span class="muted small">Adviser: <?= View::e($section['adviser'] !== '' ? $section['adviser'] : 'none') ?> · <?= $section['learners'] ?> learner<?= $section['learners'] === 1 ? '' : 's' ?></span>
                <div class="actions">
                    <a class="button button-quiet" href="<?= View::e(TeacherPages::url('forms', ['form' => 'sf1', 'section' => $id])) ?>">SF1 Register</a>
                    <a class="button button-quiet" href="<?= View::e(TeacherPages::url('forms', ['form' => 'sf2', 'section' => $id, 'month' => $month])) ?>">SF2 Attendance</a>
                    <a class="button button-quiet" href="<?= View::e(TeacherPages::url('forms', ['form' => 'sf9', 'section' => $id])) ?>">SF9 Report Cards</a>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php if ($grades !== []) : ?>
    <h2>Quick Count</h2>
    <p class="muted">Learners enrolled today by grade and sex, Senior High also by track: the numbers the LIS Quick Count facility asks for.</p>
    <p><a class="button button-quiet" href="<?= View::e(TeacherPages::url('forms', ['form' => 'quick-count'])) ?>">Open Quick Count</a></p>

    <h2>SF1 for a whole grade</h2>
    <ul class="list">
        <?php foreach ($grades as $id => $title) : ?>
            <li><a class="row-link" href="<?= View::e(TeacherPages::url('forms', ['form' => 'sf1', 'grade' => $id])) ?>"><?= View::e($title) ?></a></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
