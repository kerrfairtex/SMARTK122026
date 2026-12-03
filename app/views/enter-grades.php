<?php
/**
 * @var list<array<string,mixed>> $classes
 * @var bool $notFound
 */
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;
?>
<h1>Enter Grades</h1>
<p class="muted">DepEd class record: Written Work, Performance Tasks and Quarterly Assessment.</p>

<?php if ($notFound) : ?>
    <p class="alert" role="alert">That class is not one of your graded classes.</p>
<?php endif; ?>

<?php if ($classes === []) : ?>
    <div class="panel empty">
        <p>None of your classes are graded this school year. Please ask the registrar to set a grading scale for them.</p>
    </div>
<?php else : ?>
    <ul class="list">
        <?php foreach ($classes as $class) : ?>
            <li>
                <a class="row-link" href="<?= View::e(TeacherPages::url('enter-grades', ['class' => $class['course_period_id']])) ?>">
                    <span class="card-title"><?= View::e((string) $class['subject']) ?></span>
                    <span class="muted small"><?= View::e((string) $class['section']) ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
