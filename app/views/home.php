<?php
/**
 * @var array{first_name:string} $user
 * @var list<array{page:string, label:string, summary:string, ready:bool}> $menu
 * @var array<string,mixed>|null $overview Admin enrollment overview.
 * @var array{school_year:string, grade:string, section:string, adviser:string}|null $enrolled A student's enrollment.
 */
use SmartCampus\App\View;
?>
<h1>Hello, <?= View::e($user['first_name']) ?></h1>
<?php if (!empty($enrolled)) : ?>
    <section class="panel enrolled" aria-labelledby="enrolled-title">
        <h2 id="enrolled-title">You're enrolled for SY <?= View::e($enrolled['school_year']) ?></h2>
        <dl class="facts">
            <?php if ($enrolled['grade'] !== '') : ?>
                <div><dt>Grade</dt><dd><?= View::e($enrolled['grade']) ?></dd></div>
            <?php endif; ?>
            <div><dt>Section</dt><dd><?= View::e($enrolled['section'] !== '' ? $enrolled['section'] : 'Not assigned yet') ?></dd></div>
            <?php if ($enrolled['adviser'] !== '') : ?>
                <div><dt>Adviser</dt><dd><?= View::e($enrolled['adviser']) ?></dd></div>
            <?php endif; ?>
        </dl>
        <?php if ($enrolled['section'] === '') : ?>
            <p class="muted small">Your section will show here once the school assigns it. Ask the registrar if you have questions.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>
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
