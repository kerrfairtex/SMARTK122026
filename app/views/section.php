<?php
/**
 * @var int $sectionId
 * @var string $page Menu page the forms post back to.
 * @var string|null $backUrl
 * @var bool $isAdviser Advisers can't change the advisory class.
 * @var array<int,array{name:string, start_date:string}> $unplaced Learners of this grade without a section.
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
// Classes shown with a form; other errors go above the list.
$formIds = array_map('intval', array_column(array_filter($classes, static fn (array $c): bool => !($isAdviser && $c['is_advisory'])), 'course_period_id'));
?>
<h1><?= View::e((string) $advisory['section']) ?></h1>
<?php if ($backUrl !== null) : ?>
    <p><a href="<?= View::e($backUrl) ?>">← All sections</a></p>
<?php endif; ?>
<p class="muted"><?= (int) $advisory['learners'] ?> learner<?= (int) $advisory['learners'] === 1 ? '' : 's' ?> · change a class's teacher, room or time below.</p>

<?php if ($errors !== [] && !in_array($editing, $formIds, true)) : ?>
    <div class="alert" role="alert">
        <?php foreach ($errors as $error) : ?>
            <p><?= View::e($error) ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<ul class="list">
    <?php foreach ($classes as $class) : ?>
        <?php $id = (int) $class['course_period_id']; ?>
        <?php if ($isAdviser && $class['is_advisory']) : ?>
            <li>
                <span class="card-title">Advisory (homeroom)</span>
                <p class="muted small"><?= View::e(implode(' · ', array_filter([
                    $staff[(int) $class['teacher_id']] ?? 'No teacher',
                    $periods[(int) $class['period_id']] ?? '',
                    $class['room'] !== '' ? 'Room ' . $class['room'] : '',
                ]))) ?></p>
                <p class="muted small">Only the registrar can change a section's adviser.</p>
            </li>
            <?php continue; ?>
        <?php endif; ?>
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

                <form method="post" action="<?= View::e(TeacherPages::url($page, ['section' => $sectionId])) ?>" class="stack">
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

<div class="panel">
    <h2>Add learners</h2>
    <?php if ($unplaced === []) : ?>
        <p class="muted">Every learner enrolled in this grade already has a section.</p>
    <?php else : ?>
        <p class="muted small">Learners enrolled in this grade who have no section yet. They join this section's advisory and subject classes.</p>
        <form method="post" action="<?= View::e(TeacherPages::url($page, ['section' => $sectionId])) ?>" class="stack">
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
            <input type="hidden" name="action" value="place">
            <fieldset>
                <legend>Learners without a section</legend>
                <div class="choices">
                    <?php foreach ($unplaced as $studentId => $learner) : ?>
                        <label class="choice">
                            <input type="checkbox" name="learners[]" value="<?= (int) $studentId ?>">
                            <span><?= View::e($learner['name']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <button type="submit" class="button">Add to <?= View::e((string) $advisory['section']) ?></button>
        </form>
    <?php endif; ?>
</div>
