<?php
/**
 * @var array{first_name:string} $user
 * @var list<array{page:string, label:string, summary:string, ready:bool}> $menu
 * @var array<string,mixed>|null $overview Admin enrollment overview.
 * @var array{school_year:string, grade:string, section:string, adviser:string}|null $enrolled A student's enrollment.
 * @var array{school_year:string, next_grade:string, closes:string, continuing:?bool, confirmed_at:?string}|null $slip Students: next year's confirmation slip.
 * @var string $csrf
 * @var list<array{text:string, url:string, age:string, overdue:bool}>|null $attention Teachers: applications waiting.
 * @var bool $summaryFailed The enrollment summary (staff) or enrollment and slip (students) could not load.
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\Format;
use SmartCampus\App\View;

$slip ??= null;
$attention ??= null;
$summaryFailed ??= false;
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
<?php if ($slip !== null) : ?>
    <?php $year = str_replace('-', '–', $slip['school_year']); ?>
    <section class="panel slip" aria-labelledby="slip-title">
        <h2 id="slip-title">Next school year, SY <?= View::e($year) ?></h2>
        <?php if ($slip['continuing'] === null) : ?>
            <p>Will you continue at this school? You would be in <?= View::e($slip['next_grade']) ?>. Please answer by <?= View::e(Format::date($slip['closes'])) ?>.</p>
        <?php else : ?>
            <p><strong><?= $slip['continuing'] ? 'You said you will continue here, in ' . View::e($slip['next_grade']) . '.' : 'You said you are moving to another school.' ?></strong>
                <span class="muted small">Answered <?= View::e(Format::date((string) $slip['confirmed_at'])) ?>. You can change it until <?= View::e(Format::date($slip['closes'])) ?>.</span></p>
        <?php endif; ?>
        <form method="post" action="./?page=home" class="actions">
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
            <?php if ($slip['continuing'] !== true) : ?>
                <button type="submit" name="continuing" value="yes" class="button">Yes, I will continue</button>
            <?php endif; ?>
            <?php if ($slip['continuing'] !== false) : ?>
                <button type="submit" name="continuing" value="no" class="button button-quiet">No, I'm moving to another school</button>
            <?php endif; ?>
        </form>
    </section>
<?php endif; ?>
<?php if ($attention !== null) : ?>
    <section class="overview" aria-labelledby="attention-title">
        <h2 id="attention-title">Enrollment: needs attention</h2>
        <?= View::render('attention', ['items' => $attention]) ?>
    </section>
<?php endif; ?>
<?php if (!empty($overview)) : ?>
    <?= View::render('admin-overview', ['overview' => $overview]) ?>
<?php endif; ?>
<?php if ($summaryFailed) : ?>
    <p class="alert" role="status">The enrollment summary couldn't load. Please try again in a few minutes; the pages below still work.</p>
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
