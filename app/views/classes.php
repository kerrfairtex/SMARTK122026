<?php
/** @var list<array<string,mixed>> $classes */
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;
?>
<h1>My Classes</h1>
<p class="muted">The classes you teach this school year.</p>

<?php if ($classes === []) : ?>
    <div class="panel empty">
        <p>You don't have any classes this school year. Please ask the registrar to assign them.</p>
    </div>
<?php else : ?>
    <ul class="list">
        <?php foreach ($classes as $class) : ?>
            <li>
                <span class="card-title"><?= View::e((string) $class['subject']) ?></span>
                <p class="muted small">
                    <?= View::e(implode(' · ', array_filter([
                        (string) $class['section'],
                        (string) ($class['meets'] ?? ''),
                        $class['room'] !== '' ? 'Room ' . $class['room'] : '',
                        $class['students'] . ' student' . ((int) $class['students'] === 1 ? '' : 's'),
                    ]))) ?>
                </p>
                <p class="actions">
                    <?php if ($class['takes_attendance']) : ?>
                        <a class="button button-quiet" href="<?= View::e(TeacherPages::url('take-attendance', ['cp' => $class['course_period_id']])) ?>">Take attendance</a>
                    <?php endif; ?>
                    <a class="button button-quiet" href="<?= View::e(TeacherPages::url('students', ['class' => $class['course_period_id']])) ?>">Student list</a>
                    <a class="button button-quiet" href="<?= View::e(TeacherPages::url('announcements', ['class' => $class['course_period_id']])) ?>">Post announcement</a>
                </p>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
