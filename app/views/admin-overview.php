<?php
/**
 * @var array{window:?array<string,mixed>, waiting:array{submitted:int, under_review:int, to_enroll:int}, grades:list<array<string,mixed>>} $overview
 */
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$waiting = $overview['waiting'];
$unplaced = array_sum(array_column($overview['grades'], 'unplaced'));
$plural = static fn (int $n, string $one, string $many): string => $n . ' ' . ($n === 1 ? $one : $many);
$todo = array_filter([
    $waiting['submitted'] > 0 ? [$plural($waiting['submitted'], 'new application', 'new applications') . ' to review', TeacherPages::url('enrollment', ['status' => 'submitted'])] : null,
    $waiting['under_review'] > 0 ? [$plural($waiting['under_review'], 'application', 'applications') . ' under review', TeacherPages::url('enrollment', ['status' => 'under_review'])] : null,
    $waiting['to_enroll'] > 0 ? [$plural($waiting['to_enroll'], 'approved learner', 'approved learners') . ' to enroll', TeacherPages::url('enrollment', ['status' => 'approved'])] : null,
    $unplaced > 0 ? [$plural($unplaced, 'learner', 'learners') . ' without a section', TeacherPages::url('sections')] : null,
]);
?>
<section class="overview" aria-labelledby="overview-title">
    <h2 id="overview-title">Enrollment</h2>

    <?= View::render('enrollment-window', ['window' => $overview['window'], 'link' => true]) ?>

    <?php if ($todo === []) : ?>
        <p class="muted">Nothing is waiting for you.</p>
    <?php else : ?>
        <ul class="todo">
            <?php foreach ($todo as [$text, $url]) : ?>
                <li><a href="<?= View::e($url) ?>"><?= View::e($text) ?></a></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($overview['grades'] === []) : ?>
        <p class="muted">No learners are enrolled this school year yet.</p>
    <?php else : ?>
        <div class="table-scroll" role="region" aria-label="Learners by grade and section" tabindex="0">
            <table class="table">
                <thead>
                    <tr><th scope="col">Grade</th><th scope="col">Enrolled</th><th scope="col">Without a section</th><th scope="col">Learners per section</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($overview['grades'] as $grade) : ?>
                        <tr>
                            <th scope="row"><?= View::e((string) $grade['title']) ?></th>
                            <td class="num"><?= (int) $grade['enrolled'] ?></td>
                            <td class="num"><?= (int) $grade['unplaced'] ?></td>
                            <td><?= $grade['sections'] === []
                                ? '<span class="muted">No sections</span>'
                                : View::e(implode(', ', array_map(static fn (array $s): string => $s['name'] . ' ' . $s['learners'], $grade['sections']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
