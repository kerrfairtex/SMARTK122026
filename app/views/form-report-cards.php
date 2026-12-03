<?php
/**
 * Choose a learner's SF9 report card.
 *
 * @var array{name:string, grade:string} $section
 * @var int $sectionId
 * @var list<array{student_id:int, name:string, sex:string}> $learners
 */
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;
?>
<h1>SF9 Report Cards</h1>
<p><a href="<?= View::e(TeacherPages::url('forms')) ?>">← DepEd Forms</a></p>
<p class="muted"><?= View::e($section['grade'] . ' — ' . $section['name']) ?>. Grades are the quarterly grades teachers have posted.</p>

<?php if ($learners === []) : ?>
    <div class="panel empty"><p>No learners in this section yet.</p></div>
<?php else : ?>
    <ul class="list">
        <?php foreach ($learners as $learner) : ?>
            <li>
                <a class="row-link" href="<?= View::e(TeacherPages::url('forms', ['form' => 'sf9', 'section' => $sectionId, 'student' => $learner['student_id']])) ?>">
                    <span class="card-title"><?= View::e($learner['name']) ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
