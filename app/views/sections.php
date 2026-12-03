<?php
/**
 * @var list<array{id:int, title:string, sections:array<int,array<string,mixed>>, enrolled:int, unplaced:int}> $overview
 * @var array<int,string> $staff
 * @var array{sections:array<int|string,mixed>, adviser:array<int|string,mixed>, learning_areas:bool} $form
 * @var list<string> $errors
 * @var string $csrf
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$unplaced = array_sum(array_column($overview, 'unplaced'));
?>
<h1>Sections &amp; Schedules</h1>
<p class="muted">Sections per grade level, their adviser, and each section's subjects, teachers and class times.</p>

<?php if ($errors !== []) : ?>
    <div class="alert" role="alert">
        <?php foreach ($errors as $error) : ?>
            <p><?= View::e($error) ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php foreach ($overview as $grade) : ?>
    <h2><?= View::e($grade['title']) ?></h2>
    <p class="muted small">
        <?= $grade['enrolled'] ?> enrolled<?= $grade['unplaced'] > 0 ? ' · <strong class="failing">' . $grade['unplaced'] . ' without a section</strong>' : '' ?>
    </p>
    <?php if ($grade['sections'] === []) : ?>
        <p class="muted">No sections yet.</p>
    <?php else : ?>
        <ul class="list">
            <?php foreach ($grade['sections'] as $id => $section) : ?>
                <li>
                    <a class="row-link" href="<?= View::e(TeacherPages::url('sections', ['section' => $id])) ?>">
                        <span class="card-title"><?= View::e((string) $section['name']) ?></span>
                        <span class="muted small">Adviser: <?= View::e($section['adviser'] !== '' ? (string) $section['adviser'] : 'none') ?> · <?= (int) $section['learners'] ?> learner<?= (int) $section['learners'] === 1 ? '' : 's' ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
<?php endforeach; ?>

<?php if ($unplaced > 0) : ?>
    <div class="panel">
        <h2>Place learners</h2>
        <p><?= $unplaced ?> enrolled learner<?= $unplaced === 1 ? ' has' : 's have' ?> no section. Each goes to the smallest section of their grade, with all of that section's classes.</p>
        <form method="post" action="<?= View::e(TeacherPages::url('sections')) ?>">
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
            <input type="hidden" name="action" value="place">
            <button type="submit" class="button">Place learners in sections</button>
        </form>
    </div>
<?php endif; ?>

<div class="panel">
    <h2>Add sections</h2>
    <?php if ($staff === []) : ?>
        <p class="muted">Add teacher accounts first (Users &amp; Passwords): every section needs an adviser.</p>
    <?php else : ?>
        <p>Type the new section names for a grade, separated by commas (e.g. <em>Sampaguita, Rosal</em>). Existing sections are kept; only missing ones are added.</p>
        <form method="post" action="<?= View::e(TeacherPages::url('sections')) ?>" class="stack">
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
            <input type="hidden" name="action" value="create">
            <?php foreach ($overview as $grade) : ?>
                <?php $gid = $grade['id']; ?>
                <fieldset class="grade-setup">
                    <legend><?= View::e($grade['title']) ?></legend>
                    <label for="sections-<?= $gid ?>">New sections</label>
                    <input id="sections-<?= $gid ?>" name="sections[<?= $gid ?>]" type="text" maxlength="300"
                        value="<?= View::e(is_string($form['sections'][$gid] ?? null) ? $form['sections'][$gid] : '') ?>">
                    <label for="adviser-<?= $gid ?>">Adviser (also the first teacher of each class)</label>
                    <select id="adviser-<?= $gid ?>" name="adviser[<?= $gid ?>]">
                        <option value="">Choose a teacher</option>
                        <?php foreach ($staff as $staffId => $name) : ?>
                            <option value="<?= $staffId ?>" <?= (string) ($form['adviser'][$gid] ?? '') === (string) $staffId ? 'selected' : '' ?>><?= View::e($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </fieldset>
            <?php endforeach; ?>
            <label class="check">
                <input type="checkbox" name="learning_areas" value="1" <?= $form['learning_areas'] ? 'checked' : '' ?>>
                Also create the Junior High learning-area classes (Grades 7–10)
            </label>
            <button type="submit" class="button">Add sections</button>
        </form>
    <?php endif; ?>
</div>
