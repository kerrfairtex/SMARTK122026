<?php
/**
 * @var list<array<string,mixed>> $items
 * @var array{id:int, title:string, category:string, event_date:string, expires_on:string, body:string, is_published:bool} $form
 * @var list<string> $errors
 * @var string $csrf
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\Format;
use SmartCampus\App\SchoolAnnouncements;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;
?>
<h1>Announcements</h1>
<p class="muted">News, events and advisories for the whole school. Published posts appear on the homepage and on every student's Calendar &amp; Announcements page.</p>

<div class="panel">
    <h2><?= $form['id'] > 0 ? 'Edit announcement' : 'New announcement' ?></h2>
    <?php if ($errors !== []) : ?>
        <div class="alert" role="alert">
            <?php foreach ($errors as $error) : ?>
                <p><?= View::e($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= View::e(TeacherPages::url('announcements')) ?>" class="stack">
        <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
        <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

        <label for="title">Title</label>
        <input id="title" name="title" type="text" value="<?= View::e($form['title']) ?>"
            minlength="<?= SchoolAnnouncements::TITLE_MIN ?>" maxlength="<?= SchoolAnnouncements::TITLE_MAX ?>" required>

        <label for="category">Category</label>
        <select id="category" name="category" required>
            <?php foreach (SchoolAnnouncements::CATEGORIES as $value => $label) : ?>
                <option value="<?= $value ?>" <?= $form['category'] === $value ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>

        <label for="event_date">Event date (events only)</label>
        <input id="event_date" name="event_date" type="date" value="<?= View::e($form['event_date']) ?>">

        <label for="body">Message</label>
        <textarea id="body" name="body" rows="6" maxlength="<?= SchoolAnnouncements::BODY_MAX ?>" required><?= View::e($form['body']) ?></textarea>

        <label for="expires_on">Hide after (optional)</label>
        <input id="expires_on" name="expires_on" type="date" value="<?= View::e($form['expires_on']) ?>">

        <label class="check">
            <input type="checkbox" name="is_published" value="1" <?= $form['is_published'] ? 'checked' : '' ?>>
            Publish now (untick to save as a draft)
        </label>

        <button type="submit" class="button"><?= $form['id'] > 0 ? 'Save changes' : 'Post announcement' ?></button>
        <?php if ($form['id'] > 0) : ?>
            <a href="<?= View::e(TeacherPages::url('announcements')) ?>">Cancel editing</a>
        <?php endif; ?>
    </form>
</div>

<h2>All announcements</h2>
<?php if ($items === []) : ?>
    <p class="muted">Nothing posted yet.</p>
<?php else : ?>
    <ul class="list">
        <?php foreach ($items as $item) : ?>
            <li>
                <span class="card-title"><?= View::e((string) $item['title']) ?></span>
                <span class="muted small"><?= View::e(implode(' · ', array_filter([
                    SchoolAnnouncements::CATEGORIES[$item['category']] ?? '',
                    $item['event_date'] ? 'on ' . Format::date((string) $item['event_date']) : '',
                    'posted ' . Format::date((string) $item['created_at']),
                ]))) ?></span>
                <?php if (!$item['is_published']) : ?>
                    <span class="tag">Draft</span>
                <?php elseif ($item['expired']) : ?>
                    <span class="tag">Hidden (past "hide after" date)</span>
                <?php endif; ?>
                <p class="actions">
                    <a class="button button-quiet" href="<?= View::e(TeacherPages::url('announcements', ['edit' => $item['id']])) ?>">Edit</a>
                </p>
                <form method="post" action="<?= View::e(TeacherPages::url('announcements')) ?>" class="actions">
                    <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                    <button type="submit" class="button button-quiet button-danger"
                        aria-label="Delete <?= View::e((string) $item['title']) ?>">Delete</button>
                </form>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
