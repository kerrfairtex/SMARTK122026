<?php
/**
 * A plain list to print (browser Print / Save as PDF) or download as CSV.
 *
 * @var string $title
 * @var string $filter What the list covers, e.g. "Status: Approved".
 * @var string $school
 * @var string $printed Date, already formatted.
 * @var list<string> $headers
 * @var list<list<string>> $rows
 * @var string $csvUrl
 * @var string $backUrl
 * @var string $backLabel
 */
use SmartCampus\App\View;
?>
<div class="no-print form-tools">
    <a href="<?= View::e($backUrl) ?>">← <?= View::e($backLabel) ?></a>
    <a class="button button-quiet" href="<?= View::e($csvUrl) ?>">Download CSV (Excel)</a>
</div>
<p class="no-print muted">Use your browser's <strong>Print</strong> (on a phone: Share → Print) to print this list or save it as PDF.</p>

<section class="sheet" aria-labelledby="list-title">
    <h1 id="list-title"><?= View::e($title) ?></h1>
    <dl class="sheet-meta">
        <?php if ($school !== '') : ?>
            <div><dt>School</dt><dd><?= View::e($school) ?></dd></div>
        <?php endif; ?>
        <div><dt>List</dt><dd><?= View::e($filter) ?></dd></div>
        <div><dt>Printed</dt><dd><?= View::e($printed) ?></dd></div>
        <div><dt>Total</dt><dd><?= count($rows) ?></dd></div>
    </dl>
    <?php if ($rows === []) : ?>
        <p>No one is on this list.</p>
    <?php else : ?>
        <div class="table-scroll" role="region" aria-label="<?= View::e($title) ?>" tabindex="0">
            <table class="sheet-table">
                <thead>
                    <tr><th scope="col">#</th><?php foreach ($headers as $header) : ?><th scope="col"><?= View::e($header) ?></th><?php endforeach; ?></tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $i => $row) : ?>
                        <tr>
                            <td class="num"><?= $i + 1 ?></td>
                            <?php foreach ($row as $cell) : ?>
                                <td><?= View::e($cell) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
