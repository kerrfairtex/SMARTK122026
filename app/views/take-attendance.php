<?php
/**
 * @var string $date
 * @var string $today
 * @var string $problem
 * @var string $csrf
 * @var array<string,mixed>|null $meeting
 * @var list<array<string,mixed>> $meetings
 * @var list<array<string,mixed>> $codes
 * @var list<array<string,mixed>> $roster
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\Format;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$codes ??= [];
$roster ??= [];
$defaultCode = null;

foreach ($codes as $code) {
    if ($code['is_default']) {
        $defaultCode = (int) $code['id'];
    }
}
?>
<h1>Take Attendance</h1>

<?php if ($meeting === null) : ?>
    <form method="get" action="./" class="inline-form">
        <input type="hidden" name="page" value="take-attendance">
        <label for="date">Date</label>
        <input id="date" name="date" type="date" value="<?= View::e($date) ?>" max="<?= View::e($today) ?>">
        <button type="submit" class="button button-quiet">Show classes</button>
    </form>

    <h2><?= View::e(Format::date($date)) ?></h2>
    <?php if ($problem !== '') : ?>
        <p class="alert" role="alert"><?= View::e($problem) ?></p>
    <?php elseif ($meetings === []) : ?>
        <div class="panel empty">
            <p>None of your classes take attendance on this day.</p>
        </div>
    <?php else : ?>
        <ul class="list">
            <?php foreach ($meetings as $item) : ?>
                <li>
                    <a class="row-link" href="<?= View::e(TeacherPages::url('take-attendance', [
                        'date' => $date,
                        'cp' => $item['course_period_id'],
                        'period' => $item['period_id'],
                    ])) ?>">
                        <span class="card-title"><?= View::e((string) $item['subject']) ?></span>
                        <span class="muted small"><?= View::e(implode(' · ', array_filter([
                            (string) $item['period'],
                            Format::timeRange((string) $item['start_time'], (string) $item['end_time']),
                            (string) $item['section'],
                        ]))) ?></span>
                        <span class="tag<?= $item['completed'] ? '' : ' tag-alert' ?>">
                            <?= $item['completed'] ? 'Taken' : 'Not taken yet' ?>
                        </span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
<?php else : ?>
    <p class="muted">
        <?= View::e(implode(' · ', array_filter([
            (string) $meeting['subject'],
            (string) $meeting['period'],
            Format::date($date),
        ]))) ?>
    </p>
    <p><a href="<?= View::e(TeacherPages::url('take-attendance', ['date' => $date])) ?>">← All classes on this day</a></p>

    <?php if ($problem !== '') : ?>
        <p class="alert" role="alert"><?= View::e($problem) ?></p>
    <?php elseif ($codes === []) : ?>
        <p class="alert" role="alert">No teacher attendance codes are set up for this school. Please ask the registrar.</p>
    <?php elseif ($roster === []) : ?>
        <div class="panel empty">
            <p>No students are on this class list on this day.</p>
        </div>
    <?php else : ?>
        <form method="post" action="<?= View::e(TeacherPages::url('take-attendance', [
            'date' => $date,
            'cp' => $meeting['course_period_id'],
            'period' => $meeting['period_id'],
        ])) ?>">
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">

            <ul class="list roster">
                <?php foreach ($roster as $student) : ?>
                    <?php
                    $id = (int) $student['student_id'];
                    $current = $student['attendance_teacher_code'] ?? $student['attendance_code'];
                    $selected = $current === null ? $defaultCode : (int) $current;
                    ?>
                    <li>
                        <fieldset>
                            <legend><?= View::e(trim($student['last_name'] . ', ' . $student['first_name'])) ?></legend>
                            <div class="choices">
                                <?php foreach ($codes as $code) : ?>
                                    <label class="choice">
                                        <input type="radio" name="marks[<?= $id ?>]" value="<?= (int) $code['id'] ?>"
                                            <?= $selected === (int) $code['id'] ? 'checked' : '' ?> required>
                                        <span><?= View::e((string) $code['title']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <label class="visually-hidden" for="comment-<?= $id ?>">Comment</label>
                            <input id="comment-<?= $id ?>" type="text" name="comments[<?= $id ?>]" maxlength="100"
                                value="<?= View::e((string) $student['comment']) ?>" placeholder="Comment (optional)">
                        </fieldset>
                    </li>
                <?php endforeach; ?>
            </ul>

            <p class="sticky-save">
                <button type="submit" class="button">Save attendance (<?= count($roster) ?> students)</button>
            </p>
        </form>
    <?php endif; ?>
<?php endif; ?>
