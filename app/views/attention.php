<?php
/**
 * Staff Home: what is waiting, overdue first.
 *
 * @var list<array{text:string, url:string, age:string, overdue:bool}> $items
 */
use SmartCampus\App\View;
?>
<?php if ($items === []) : ?>
    <p class="muted">Nothing is waiting for you.</p>
<?php else : ?>
    <ul class="attention">
        <?php foreach ($items as $item) : ?>
            <li class="<?= $item['overdue'] ? 'attention-overdue' : '' ?>">
                <a href="<?= View::e($item['url']) ?>"><?= View::e($item['text']) ?></a>
                <?php if ($item['overdue']) : ?>
                    <span class="overdue-tag"><span aria-hidden="true">!</span> Overdue</span>
                <?php endif; ?>
                <?php if ($item['age'] !== '') : ?>
                    <span class="muted small"><?= View::e($item['age']) ?></span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
