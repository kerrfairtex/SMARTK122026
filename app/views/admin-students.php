<?php
/**
 * @var list<array<string,mixed>> $students
 * @var list<array<string,mixed>> $grades
 * @var string $query
 * @var int|null $gradeId
 * @var bool $everyone
 */
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;
?>
<h1>Students</h1>
<p class="muted">Learner records. Open a learner to correct their name, LRN, sex or birthdate.</p>

<form method="get" action="./" class="filters">
    <input type="hidden" name="page" value="students">
    <div>
        <label for="q">Name, username or LRN</label>
        <input id="q" name="q" type="text" value="<?= View::e($query) ?>" maxlength="100">
    </div>
    <div>
        <label for="grade">Grade level</label>
        <select id="grade" name="grade">
            <option value="">All grade levels</option>
            <?php foreach ($grades as $grade) : ?>
                <option value="<?= (int) $grade['id'] ?>" <?= $gradeId === (int) $grade['id'] ? 'selected' : '' ?>><?= View::e((string) $grade['title']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="button button-quiet">Search</button>
    <label class="check">
        <input type="checkbox" name="all" value="1" <?= $everyone ? 'checked' : '' ?>>
        Include learners not enrolled this school year
    </label>
</form>

<?php $listParams = ['grade' => $gradeId, 'all' => $everyone ? '1' : null]; ?>
<p class="actions">
    <a class="button button-quiet" href="<?= View::e(TeacherPages::url('students', $listParams + ['format' => 'print'])) ?>">Print list</a>
    <a class="button button-quiet" href="<?= View::e(TeacherPages::url('students', $listParams + ['format' => 'csv'])) ?>">Download CSV (Excel)</a>
    <span class="muted small">Every learner in the chosen grade level (or all grades), with LRN and section. The name search is not applied.</span>
</p>

<?php if ($students === []) : ?>
    <div class="panel empty">
        <p><?= $query !== '' || $gradeId !== null ? 'No learners match your search.' : 'No learners are enrolled this school year yet.' ?></p>
    </div>
<?php else : ?>
    <p class="muted small"><?= count($students) ?> learner<?= count($students) === 1 ? '' : 's' ?><?= count($students) >= 200 ? ' (first 200: narrow your search)' : '' ?></p>
    <div class="table-scroll" role="region" aria-label="Learners" tabindex="0">
        <table class="table">
            <thead>
                <tr><th scope="col">Name</th><th scope="col">LRN</th><th scope="col">Sex</th><th scope="col">Grade level</th></tr>
            </thead>
            <tbody>
                <?php foreach ($students as $student) : ?>
                    <tr>
                        <th scope="row">
                            <a href="<?= View::e(TeacherPages::url('students', ['id' => $student['student_id']])) ?>">
                                <?= View::e(trim($student['last_name'] . ', ' . $student['first_name'] . ' ' . $student['middle_name'])) ?>
                            </a>
                        </th>
                        <td class="num"><?= View::e((string) $student['lrn']) ?></td>
                        <td><?= View::e((string) $student['gender']) ?></td>
                        <td><?= $student['enrolled'] ? View::e((string) $student['grade_level']) : '<span class="muted">Not enrolled</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
