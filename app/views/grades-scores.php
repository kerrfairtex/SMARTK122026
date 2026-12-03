<?php
/**
 * @var array<string,mixed> $class
 * @var array<string,mixed> $quarter
 * @var array<string,mixed> $activity
 * @var list<array<string,mixed>> $students
 * @var array<int|string,mixed>|null $entered Scores just submitted (when they had errors).
 * @var array<int,string> $errors
 * @var string $problem
 * @var string $csrf
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$here = ['class' => $class['course_period_id'], 'quarter' => $quarter['id']];
$highest = (int) $activity['highest'];
$shown = static function (array $student) use ($entered): string {
    $id = (int) $student['student_id'];

    if ($entered !== null) {
        return is_string($entered[$id] ?? null) ? $entered[$id] : '';
    }

    if ($student['points'] === null) {
        return '';
    }

    $points = (float) $student['points'];

    return $points < 0 ? 'x' : rtrim(rtrim(number_format($points, 2, '.', ''), '0'), '.');
};
?>
<h1><?= View::e((string) $activity['title']) ?></h1>
<p class="muted"><?= View::e(trim($class['subject'] . ' ' . $class['section']) . ' · ' . $quarter['title'] . ' · Highest possible score ' . $highest) ?></p>
<p><a href="<?= View::e(TeacherPages::url('enter-grades', $here)) ?>">← Class record</a></p>

<?php if ($problem !== '') : ?>
    <p class="alert" role="alert"><?= View::e($problem) ?></p>
<?php endif; ?>

<?php if ($errors !== []) : ?>
    <p class="alert" role="alert">Some scores need fixing. Nothing was saved yet.</p>
<?php endif; ?>

<?php if ($students === []) : ?>
    <div class="panel empty">
        <p>No students were in this class during this quarter.</p>
    </div>
<?php else : ?>
    <form method="post" action="<?= View::e(TeacherPages::url('enter-grades', $here + ['activity' => $activity['id']])) ?>">
        <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
        <input type="hidden" name="action" value="scores">
        <p class="muted small">Leave blank if there is no score yet; type <strong>x</strong> if the learner is excused.</p>

        <ul class="list roster">
            <?php foreach ($students as $student) : ?>
                <?php $id = (int) $student['student_id']; ?>
                <li class="score-row">
                    <label for="score-<?= $id ?>">
                        <?= View::e(trim($student['last_name'] . ', ' . $student['first_name'])) ?>
                        <?php if ($student['left_on'] !== null) : ?>
                            <span class="muted small">(left the class)</span>
                        <?php endif; ?>
                    </label>
                    <input id="score-<?= $id ?>" name="scores[<?= $id ?>]" type="text" inputmode="decimal"
                        value="<?= View::e($shown($student)) ?>" maxlength="7" autocomplete="off"
                        <?= $problem !== '' ? 'disabled' : '' ?>
                        <?= isset($errors[$id]) ? 'aria-invalid="true" aria-describedby="score-error-' . $id . '"' : '' ?>>
                    <span class="muted small">/ <?= $highest ?></span>
                    <?php if (isset($errors[$id])) : ?>
                        <p id="score-error-<?= $id ?>" class="field-error"><?= View::e($errors[$id]) ?></p>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if ($problem === '') : ?>
            <p class="sticky-save">
                <button type="submit" class="button">Save scores</button>
            </p>
        <?php endif; ?>
    </form>
<?php endif; ?>
