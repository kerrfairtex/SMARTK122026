<?php
/**
 * @var list<array<string,mixed>> $classes
 * @var list<array<string,mixed>> $posts
 * @var array{class:string, title:string, body:string, expires_on:string} $form
 * @var list<string> $errors
 * @var string $csrf
 * @var string $today
 */
use SmartCampus\App\ClassAnnouncements;
use SmartCampus\App\Csrf;
use SmartCampus\App\Format;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;
?>
<h1>Announcements</h1>
<p class="muted">Post news to one of your classes. Only students in that class will see it.</p>

<?php if ($classes === []) : ?>
    <div class="panel empty">
        <p>You don't have any classes this school year, so there is no one to post to yet.</p>
    </div>
<?php else : ?>
    <div class="panel">
        <?php if ($errors !== []) : ?>
            <div class="alert" role="alert">
                <?php foreach ($errors as $error) : ?>
                    <p><?= View::e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= View::e(TeacherPages::url('announcements')) ?>" class="stack">
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
            <input type="hidden" name="action" value="create">

            <label for="class">Class</label>
            <select id="class" name="class" required>
                <option value="">Choose a class</option>
                <?php foreach ($classes as $class) : ?>
                    <option value="<?= (int) $class['course_period_id'] ?>"
                        <?= $form['class'] === (string) $class['course_period_id'] ? 'selected' : '' ?>>
                        <?= View::e(trim($class['subject'] . ' ' . $class['section'])) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="title">Title</label>
            <input id="title" name="title" type="text" value="<?= View::e($form['title']) ?>"
                maxlength="<?= ClassAnnouncements::TITLE_MAX ?>" required>

            <label for="body">Announcement</label>
            <textarea id="body" name="body" rows="5" maxlength="<?= ClassAnnouncements::BODY_MAX ?>" required><?= View::e($form['body']) ?></textarea>

            <label for="expires_on">Show until (optional)</label>
            <input id="expires_on" name="expires_on" type="date" value="<?= View::e($form['expires_on']) ?>" min="<?= View::e($today) ?>">

            <button type="submit" class="button">Post announcement</button>
        </form>
    </div>
<?php endif; ?>

<h2>Your posts</h2>
<?php if ($posts === []) : ?>
    <p class="muted">You haven't posted anything this school year.</p>
<?php else : ?>
    <ul class="list">
        <?php foreach ($posts as $post) : ?>
            <li>
                <span class="card-title"><?= View::e((string) $post['title']) ?></span>
                <span class="muted small"><?= View::e(implode(' · ', array_filter([
                    trim($post['subject'] . ' ' . $post['section']),
                    Format::date((string) $post['created_at']),
                    $post['expires_on'] ? 'until ' . Format::date((string) $post['expires_on']) : '',
                ]))) ?></span>
                <p><?= nl2br(View::e((string) $post['body'])) ?></p>
                <form method="post" action="<?= View::e(TeacherPages::url('announcements')) ?>">
                    <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
                    <button type="submit" class="button button-quiet button-danger">Delete</button>
                </form>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
