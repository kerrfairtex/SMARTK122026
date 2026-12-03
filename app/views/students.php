<?php
/**
 * @var list<array<string,mixed>> $classes
 * @var int|null $classId
 * @var string $search
 * @var list<array<string,mixed>> $students
 */
use SmartCampus\App\View;
?>
<h1>Student List</h1>
<p class="muted">Learners currently in your classes.</p>

<form method="get" action="./" class="filters">
    <input type="hidden" name="page" value="students">
    <div>
        <label for="class">Class</label>
        <select id="class" name="class">
            <option value="">All my classes</option>
            <?php foreach ($classes as $class) : ?>
                <option value="<?= (int) $class['course_period_id'] ?>"
                    <?= $classId === (int) $class['course_period_id'] ? 'selected' : '' ?>>
                    <?= View::e(trim($class['subject'] . ' ' . $class['section'])) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="q">Name or LRN</label>
        <input id="q" name="q" type="text" value="<?= View::e($search) ?>" maxlength="100">
    </div>
    <button type="submit" class="button button-quiet">Search</button>
</form>

<?php if ($students === []) : ?>
    <div class="panel empty">
        <p><?= $search !== '' ? 'No students match your search.' : 'No students are in these classes right now.' ?></p>
    </div>
<?php else : ?>
    <p class="muted small"><?= count($students) ?> student<?= count($students) === 1 ? '' : 's' ?></p>
    <div class="table-scroll" role="region" aria-label="Students" tabindex="0">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">Name</th>
                    <th scope="col">LRN</th>
                    <th scope="col">Grade</th>
                    <th scope="col">Classes</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $student) : ?>
                    <tr>
                        <th scope="row"><?= View::e(trim($student['last_name'] . ', ' . $student['first_name'] . ' ' . $student['middle_name'])) ?></th>
                        <td class="num"><?= View::e((string) $student['lrn']) ?></td>
                        <td><?= View::e((string) $student['grade_level']) ?></td>
                        <td><?= View::e((string) $student['subjects']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
