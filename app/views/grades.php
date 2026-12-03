<?php
/**
 * @var array{
 *     columns: list<array{id:int, label:string}>,
 *     subjects: array<string, array<int, string>>,
 *     comments: list<array{subject:string, period:string, comment:string}>
 * } $card
 */
use SmartCampus\App\View;
?>
<h1>Grades &amp; Report Card</h1>
<p class="muted">Grades appear here after your teachers post them for each quarter.</p>

<?php if ($card['subjects'] === []) : ?>
    <div class="panel empty">
        <p>No grades have been posted yet this school year.</p>
    </div>
<?php else : ?>
    <div class="table-scroll" role="region" aria-label="Report card" tabindex="0">
        <table class="table grades">
            <caption class="visually-hidden">Your grades for each subject and period</caption>
            <thead>
                <tr>
                    <th scope="col">Subject</th>
                    <?php foreach ($card['columns'] as $column) : ?>
                        <th scope="col" class="num"><?= View::e($column['label']) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($card['subjects'] as $subject => $grades) : ?>
                    <tr>
                        <th scope="row"><?= View::e((string) $subject) ?></th>
                        <?php foreach ($card['columns'] as $column) : ?>
                            <?php $grade = $grades[$column['id']] ?? ''; ?>
                            <td class="num">
                                <?php if ($grade === '') : ?>
                                    <span class="muted" aria-label="Not posted">–</span>
                                <?php else : ?>
                                    <?= View::e($grade) ?>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($card['comments'] !== []) : ?>
        <h2>Teacher comments</h2>
        <ul class="list">
            <?php foreach ($card['comments'] as $comment) : ?>
                <li>
                    <strong><?= View::e($comment['subject']) ?></strong>
                    <span class="muted small"><?= View::e($comment['period']) ?></span>
                    <p><?= nl2br(View::e($comment['comment'])) ?></p>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
<?php endif; ?>
