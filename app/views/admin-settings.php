<?php
/**
 * Admin settings: links to the setup pages, and who built SmartCampus.
 */
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$team = ['Al-Khalid I. Kadil', 'Fatima Jahara Mendoza', 'James Kenneth Cagang', 'Avon Madali', 'Safry Manalo'];
?>
<h1>Settings</h1>

<h2>School setup</h2>
<ul class="list">
    <li><a class="row-link" href="<?= View::e(TeacherPages::url('enrollment', ['view' => 'dates'])) ?>">Enrollment dates</a></li>
    <li><a class="row-link" href="<?= View::e(TeacherPages::url('enrollment', ['view' => 'visits'])) ?>">Visit times</a></li>
    <li><a class="row-link" href="<?= View::e(TeacherPages::url('school-year')) ?>">School year and quarters</a></li>
    <li><a class="row-link" href="<?= View::e(TeacherPages::url('sections')) ?>">Sections and schedules</a></li>
    <li><a class="row-link" href="<?= View::e(TeacherPages::url('users')) ?>">Users and passwords</a></li>
    <li><a class="row-link" href="./?page=password">Change your password</a></li>
</ul>

<h2>About SmartCampus</h2>
<section class="panel" aria-label="About SmartCampus">
    <p class="muted">SmartCampus K-12 was built for Batu-Batu National High School by the SmartCampus project team:</p>
    <ul>
        <?php foreach ($team as $name) : ?>
            <li><?= View::e($name) ?></li>
        <?php endforeach; ?>
    </ul>
    <p class="muted small">Website or online form problems: <a href="mailto:batubatucampus@gmail.com">batubatucampus@gmail.com</a></p>
</section>
