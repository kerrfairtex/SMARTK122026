<?php
/**
 * @var array{attention?:list<array{text:string, url:string, age:string, overdue:bool}>, window:?array<string,mixed>, waiting:array{submitted:int, under_review:int, to_enroll:int}, grades:list<array<string,mixed>>, confirmations?:?array{school_year:string, bySection:array<int,array{continuing:int, leaving:int}>}} $overview
 */
use SmartCampus\App\View;

$confirmations = $overview['confirmations'] ?? null;
?>
<section class="overview" aria-labelledby="overview-title">
    <h2 id="overview-title">Enrollment</h2>

    <?= View::render('enrollment-window', ['window' => $overview['window'], 'link' => true]) ?>

    <h3>Needs attention</h3>
    <?= View::render('attention', ['items' => $overview['attention'] ?? []]) ?>

    <?php if ($overview['grades'] === []) : ?>
        <p class="muted">No learners are enrolled this school year yet.</p>
    <?php else : ?>
        <?= View::render('grade-bars', ['grades' => $overview['grades']]) ?>
        <div class="table-scroll" role="region" aria-label="Learners by grade and section" tabindex="0">
            <table class="table">
                <thead>
                    <tr><th scope="col">Grade</th><th scope="col">Enrolled</th><th scope="col">Without a section</th><th scope="col">Learners per section</th><?php if ($confirmations !== null) : ?><th scope="col">Confirmed for SY <?= View::e(str_replace('-', '–', $confirmations['school_year'])) ?></th><?php endif; ?></tr>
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
                            <?php if ($confirmations !== null) : ?>
                                <td><?= $grade['sections'] === []
                                    ? '<span class="muted">No sections</span>'
                                    : View::e(implode('; ', array_map(static function ($id) use ($grade, $confirmations): string {
                                        $answers = $confirmations['bySection'][(int) $id] ?? ['continuing' => 0, 'leaving' => 0];

                                        return $grade['sections'][$id]['name'] . ': ' . $answers['continuing'] . ' of ' . $grade['sections'][$id]['learners'] . ' continuing'
                                            . ($answers['leaving'] > 0 ? ', ' . $answers['leaving'] . ' leaving' : '');
                                    }, array_keys($grade['sections'])))) ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
