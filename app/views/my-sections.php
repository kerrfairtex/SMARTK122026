<?php
/** @var array<int,string> $sections advisory class id => "Grade 7 — Rosal" */
use SmartCampus\App\AdviserPages;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;
?>
<h1>My Section</h1>
<p class="muted">Set the subject teachers of the section you advise and add its learners.</p>

<?php if ($sections === []) : ?>
    <div class="panel empty">
        <p>You aren't the adviser of a section this school year. The registrar sets advisers in Sections &amp; Schedules.</p>
    </div>
<?php else : ?>
    <ul class="list">
        <?php foreach ($sections as $id => $label) : ?>
            <li><a class="card-title" href="<?= View::e(TeacherPages::url(AdviserPages::PAGE, ['section' => $id])) ?>"><?= View::e($label) ?></a></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
