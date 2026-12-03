<?php
/**
 * @var int $sectionId
 * @var list<array<string,mixed>> $classes
 * @var array<int,string> $staff
 * @var array<int,string> $periods
 * @var list<string> $errors
 * @var int|null $editing Class whose form had errors.
 * @var string $csrf
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\Format;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$dayNames = ['M' => 'Mon', 'T' => 'Tue', 'W' => 'Wed', 'H' => 'Thu', 'F' => 'Fri'];
$advisory = $classes[0];
?>
<h1><?= View::e((string) $advisory['section']) ?></h1>
<p><a href="<?= View::e(TeacherPages::url('sections')) ?>">← All sections</a></p>
<p class="muted"><?= (int) $advisory['learners'] ?> learner<?= (int) $advisory['learners'] === 1 ? '' : 's' ?> · change a class's teacher, room or time below.</p>

<?php if ($errors !== [] && !in_array($editing, array_map('intval', array_column($classes, 'course_period_id')), true)) : ?>
    <div class="alert" role="alert">
        <?php foreach ($errors as $error) : ?>
            <p><?= View::e($error) ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<ul class="list">
    <?php foreach ($classes as $class) : ?>
        <?php $id = (int) $class['course_period_id']; ?>
        <li>
            <details <?= $editing === $id ? 'open' : '' ?>>
                <summary>
                    <span class="card-title"><?= View::e($class['is_advisory'] ? 'Advisory (homeroom)' : (string) $class['subject']) ?></span>
                    <span class="muted small"><?= View::e(implode(' · ', array_filter([
                        $staff[(int) $class['teacher_id']] ?? 'No teacher',
                        $periods[(int) $class['period_id']] ?? '',
                        $class['days'] !== '' ? Format::days((string) $class['days']) : '',
                        $class['room'] !== '' ? 'Room ' . $class['room'] : '',
                    ]))) ?></span>
                </summary>

                <?php if ($editing === $id && $errors !== []) : ?>
                    <div class="alert" role="alert">
                        <?php foreach ($errors as $error) : ?>
                            <p><?= View::e($error) ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= View::e(TeacherPages::url('sections', ['section' => $sectionId])) ?>" class="stack">
                    <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                    <input type="hidden" name="class" value="<?= $id ?>">

                    <label for="teacher-<?= $id ?>">Teacher</label>
                    <select id="teacher-<?= $id ?>" name="teacher" required>
                        <?php foreach ($staff as $staffId => $name) : ?>
                            <option value="<?= $staffId ?>" <?= (int) $class['teacher_id'] === $staffId ? 'selected' : '' ?>><?= View::e($name) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label for="period-<?= $id ?>">Time slot</label>
                    <select id="period-<?= $id ?>" name="period" required>
                        <?php foreach ($periods as $periodId => $label) : ?>
                            <option value="<?= $periodId ?>" <?= (int) $class['period_id'] === $periodId ? 'selected' : '' ?>><?= View::e($label) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <fieldset>
                        <legend>Days</legend>
                        <div class="choices">
                            <?php foreach ($dayNames as $letter => $dayName) : ?>
                                <label class="choice">
                                    <input type="checkbox" name="days[]" value="<?= $letter ?>" <?= str_contains((string) $class['days'], $letter) ? 'checked' : '' ?>>
                                    <span><?= $dayName ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>

                    <label for="room-<?= $id ?>">Room</label>
                    <input id="room-<?= $id ?>" name="room" type="text" maxlength="10" value="<?= View::e((string) $class['room']) ?>">

                    <button type="submit" class="button">Save class</button>
                </form>
            </details>
        </li>
    <?php endforeach; ?>
</ul>
