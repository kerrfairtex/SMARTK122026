<?php
/**
 * @var array{first_name:string} $user
 * @var list<array{page:string, label:string, summary:string, ready:bool}> $menu
 * @var array<string,mixed>|null $overview Admin enrollment overview.
 */
use SmartCampus\App\View;
?>
<h1>Hello, <?= View::e($user['first_name']) ?></h1>
<?php if (!empty($overview)) : ?>
    <?= View::render('admin-overview', ['overview' => $overview]) ?>
<?php endif; ?>

<p class="muted">What would you like to do?</p>

<ul class="cards">
    <?php foreach ($menu as $entry) : ?>
        <?php if ($entry['page'] === 'home') {
            continue;
        } ?>
        <li>
            <a class="card" href="./?page=<?= View::e($entry['page']) ?>">
                <span class="card-title"><?= View::e($entry['label']) ?></span>
                <span class="muted"><?= View::e($entry['summary']) ?></span>
                <?php if (!$entry['ready']) : ?>
                    <span class="tag">Coming soon</span>
                <?php endif; ?>
            </a>
        </li>
    <?php endforeach; ?>
</ul>
