<?php
/**
 * @var array<string,mixed> $student
 * @var array{enrollment:list<array<string,mixed>>, classes:list<array<string,mixed>>} $details
 * @var array<string,string> $form
 * @var list<string> $errors
 * @var string $csrf
 * @var string $today
 * @var array{id:int, start_date:string, grade_level:string}|null $current This year's enrollment, if it hasn't ended.
 * @var array{reason:string, date:string} $endForm
 * @var list<string> $endErrors
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\EnrollmentEnd;
use SmartCampus\App\Format;
use SmartCampus\App\StudentDirectory;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;
?>
<h1><?= View::e(trim($student['first_name'] . ' ' . $student['last_name'])) ?></h1>
<p><a href="<?= View::e(TeacherPages::url('students')) ?>">← All students</a></p>

<div class="panel">
    <h2>Learner record</h2>
    <?php if ($errors !== []) : ?>
        <div class="alert" role="alert">
            <?php foreach ($errors as $error) : ?>
                <p><?= View::e($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= View::e(TeacherPages::url('students', ['id' => $student['student_id']])) ?>" class="stack">
        <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">

        <label for="last_name">Last name</label>
        <input id="last_name" name="last_name" type="text" value="<?= View::e($form['last_name']) ?>" maxlength="<?= StudentDirectory::NAME_MAX ?>" required autocomplete="off">

        <label for="first_name">First name</label>
        <input id="first_name" name="first_name" type="text" value="<?= View::e($form['first_name']) ?>" maxlength="<?= StudentDirectory::NAME_MAX ?>" required autocomplete="off">

        <label for="middle_name">Middle name</label>
        <input id="middle_name" name="middle_name" type="text" value="<?= View::e($form['middle_name']) ?>" maxlength="<?= StudentDirectory::NAME_MAX ?>" autocomplete="off">

        <label for="lrn">LRN (12 digits)</label>
        <input id="lrn" name="lrn" type="text" inputmode="numeric" pattern="[0-9]{12}" maxlength="12" value="<?= View::e($form['lrn']) ?>" autocomplete="off">

        <label for="gender">Sex</label>
        <select id="gender" name="gender">
            <option value="">Not set</option>
            <?php foreach (['Male', 'Female'] as $option) : ?>
                <option value="<?= $option ?>" <?= $form['gender'] === $option ? 'selected' : '' ?>><?= $option ?></option>
            <?php endforeach; ?>
        </select>

        <label for="birthdate">Birthdate</label>
        <input id="birthdate" name="birthdate" type="date" value="<?= View::e($form['birthdate']) ?>" max="<?= View::e($today) ?>">

        <button type="submit" class="button">Save learner record</button>
    </form>
</div>

<h2>Enrollment</h2>
<?php if ($details['enrollment'] === []) : ?>
    <p class="muted">No enrollment records.</p>
<?php else : ?>
    <ul class="list">
        <?php foreach ($details['enrollment'] as $row) : ?>
            <li>
                <span class="card-title"><?= View::e((string) $row['syear']) ?>–<?= View::e((string) ((int) $row['syear'] + 1)) ?> · <?= View::e((string) $row['grade_level']) ?></span>
                <span class="muted small"><?= View::e(implode(' · ', array_filter([
                    (string) $row['school'],
                    $row['start_date'] ? 'from ' . Format::date((string) $row['start_date']) : '',
                    $row['end_date'] ? 'until ' . Format::date((string) $row['end_date']) : '',
                    (string) ($row['end_reason'] ?? ''),
                ]))) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php if ($current !== null) : ?>
    <details class="panel end-enrollment" <?= $endErrors !== [] ? 'open' : '' ?>>
        <summary>End enrollment</summary>
        <p class="muted small">For a learner who transferred to another school, dropped out, or was enrolled by mistake. Their grades and attendance are kept. After the last day they leave class lists and can't sign in.</p>
        <?php if ($endErrors !== []) : ?>
            <div class="alert" role="alert">
                <?php foreach ($endErrors as $error) : ?>
                    <p><?= View::e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= View::e(TeacherPages::url('students', ['id' => $student['student_id']])) ?>" class="stack">
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
            <input type="hidden" name="action" value="end">

            <label for="end-reason">Reason</label>
            <select id="end-reason" name="reason" required>
                <option value="">Choose…</option>
                <?php foreach (EnrollmentEnd::REASONS as $value => [, $label]) : ?>
                    <option value="<?= View::e($value) ?>" <?= $endForm['reason'] === $value ? 'selected' : '' ?>><?= View::e($label) ?></option>
                <?php endforeach; ?>
            </select>

            <label for="end-date">Last day attended</label>
            <input id="end-date" name="date" type="date" value="<?= View::e($endForm['date']) ?>" min="<?= View::e($current['start_date']) ?>" max="<?= View::e($today) ?>" aria-describedby="end-date-hint">
            <p class="muted small" id="end-date-hint">Not used for "Enrolled by mistake": that ends the enrollment on its first day, <?= View::e(Format::date($current['start_date'])) ?>.</p>

            <label class="check"><input type="checkbox" name="confirm" value="1"> End <?= View::e(trim((string) $student['first_name'] . ' ' . (string) $student['last_name'])) ?>'s <?= View::e($current['grade_level']) ?> enrollment</label>

            <button type="submit" class="button button-danger">End enrollment</button>
        </form>
    </details>
<?php endif; ?>

<h2>Classes this school year</h2>
<?php if ($details['classes'] === []) : ?>
    <p class="muted">Not scheduled in any class right now.</p>
<?php else : ?>
    <ul class="list">
        <?php foreach ($details['classes'] as $class) : ?>
            <li>
                <span class="card-title"><?= View::e((string) $class['subject']) ?></span>
                <span class="muted small"><?= View::e(implode(' · ', array_filter([(string) $class['section'], (string) $class['teacher']]))) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<p><a href="<?= View::e(TeacherPages::url('users', ['kind' => 'student', 'id' => $student['student_id']])) ?>">Sign-in and password →</a></p>
