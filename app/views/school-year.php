<?php
/**
 * @var list<array<string,mixed>> $periods
 * @var array{days:int, first:?string, last:?string} $days
 * @var array<string,mixed>|null $period Being edited.
 * @var array<string,mixed>|null $form
 * @var list<string> $errors
 * @var string $csrf
 * @var int $syear
 * @var bool $nextStarted
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\Format;
use SmartCampus\App\SchoolYear;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$range = static fn ($start, $end): string => $start ? Format::date((string) $start) . ' – ' . Format::date((string) $end) : 'not set';
?>
<h1>School Year &amp; Quarters</h1>
<p class="muted">School year <?= $syear ?>–<?= $syear + 1 ?>. Quarter dates decide where attendance and grades go; posting dates decide when teachers can post quarterly grades.</p>

<p><?= $days['days'] > 0
    ? View::e($days['days'] . ' school days on the calendar, ' . Format::date((string) $days['first']) . ' to ' . Format::date((string) $days['last']) . '.')
    : 'No school days on the calendar yet. Adding sections (Sections &amp; Schedules) fills in Monday to Friday for the school year.' ?></p>

<?php if ($period !== null && $form !== null) : ?>
    <div class="panel">
        <h2>Edit <?= View::e((string) $period['title']) ?></h2>
        <?php if ($errors !== []) : ?>
            <div class="alert" role="alert">
                <?php foreach ($errors as $error) : ?>
                    <p><?= View::e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= View::e(TeacherPages::url('school-year', ['id' => $period['id']])) ?>" class="stack">
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">

            <label for="title">Name</label>
            <input id="title" name="title" type="text" maxlength="50" value="<?= View::e((string) $form['title']) ?>" required>

            <label for="start_date">Starts</label>
            <input id="start_date" name="start_date" type="date" value="<?= View::e((string) $form['start_date']) ?>" required>

            <label for="end_date">Ends</label>
            <input id="end_date" name="end_date" type="date" value="<?= View::e((string) $form['end_date']) ?>" required>

            <?php if ($period['mp'] === 'QTR') : ?>
                <label for="post_start_date">Grade posting opens (optional)</label>
                <input id="post_start_date" name="post_start_date" type="date" value="<?= View::e((string) $form['post_start_date']) ?>">

                <label for="post_end_date">Grade posting closes (optional)</label>
                <input id="post_end_date" name="post_end_date" type="date" value="<?= View::e((string) $form['post_end_date']) ?>">

                <label class="check">
                    <input type="checkbox" name="does_grades" value="1" <?= $form['does_grades'] ? 'checked' : '' ?>>
                    Teachers enter grades for this quarter
                </label>
            <?php else : ?>
                <input type="hidden" name="post_start_date" value="<?= View::e((string) $form['post_start_date']) ?>">
                <input type="hidden" name="post_end_date" value="<?= View::e((string) $form['post_end_date']) ?>">
                <?php if ($form['does_grades']) : ?>
                    <input type="hidden" name="does_grades" value="1">
                <?php endif; ?>
            <?php endif; ?>

            <button type="submit" class="button">Save</button>
            <a href="<?= View::e(TeacherPages::url('school-year')) ?>">Cancel</a>
        </form>
    </div>
<?php endif; ?>

<?php if ($periods === []) : ?>
    <div class="panel empty">
        <p>No school year is set up for <?= $syear ?> yet. Please ask the SmartCampus project team to add it.</p>
    </div>
<?php else : ?>
    <div class="table-scroll" role="region" aria-label="School year and quarters" tabindex="0">
        <table class="table">
            <thead>
                <tr><th scope="col">Term</th><th scope="col">Dates</th><th scope="col">Grade posting</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr>
            </thead>
            <tbody>
                <?php foreach ($periods as $row) : ?>
                    <tr>
                        <th scope="row" class="<?= $row['mp'] === 'QTR' ? 'indent-2' : ($row['mp'] === 'SEM' ? 'indent-1' : '') ?>">
                            <?= View::e((string) $row['title']) ?>
                            <span class="muted small"><?= SchoolYear::KINDS[$row['mp']] ?></span>
                        </th>
                        <td><?= View::e($range($row['start_date'], $row['end_date'])) ?></td>
                        <td><?= $row['mp'] === 'QTR'
                            ? View::e($range($row['post_start_date'], $row['post_end_date'])) . ($row['does_grades'] ? '' : ' <span class="muted small">(no grades)</span>')
                            : '' ?></td>
                        <td><a href="<?= View::e(TeacherPages::url('school-year', ['id' => $row['id']])) ?>" aria-label="Edit <?= View::e((string) $row['title']) ?>">Edit</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<h2>Next school year</h2>
<div class="panel">
    <?php if ($nextStarted) : ?>
        <p>School year <?= $syear + 1 ?>–<?= $syear + 2 ?> is started and learners have moved up a grade.</p>
        <p><a href="<?= View::e(TeacherPages::url('school-year', ['view' => 'next'])) ?>">Review who repeats</a></p>
    <?php else : ?>
        <p>At the end of this school year, start <?= $syear + 1 ?>–<?= $syear + 2 ?> to move every learner up a grade.</p>
        <p><a href="<?= View::e(TeacherPages::url('school-year', ['view' => 'next'])) ?>">See what will happen</a></p>
    <?php endif; ?>
</div>
