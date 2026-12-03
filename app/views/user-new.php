<?php
/**
 * @var array{first_name:string, last_name:string, username:string, profile:string} $form
 * @var list<string> $errors
 * @var string $csrf
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\StudentDirectory;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\UserAccounts;
use SmartCampus\App\View;
?>
<h1>Add a teacher or administrator</h1>
<p><a href="<?= View::e(TeacherPages::url('users', ['kind' => 'staff'])) ?>">← All teachers &amp; staff</a></p>

<div class="panel">
    <?php if ($errors !== []) : ?>
        <div class="alert" role="alert">
            <?php foreach ($errors as $error) : ?>
                <p><?= View::e($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= View::e(TeacherPages::url('users', ['new' => '1'])) ?>" class="stack">
        <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">

        <label for="first_name">First name</label>
        <input id="first_name" name="first_name" type="text" value="<?= View::e($form['first_name']) ?>" maxlength="<?= StudentDirectory::NAME_MAX ?>" required autocomplete="off">

        <label for="last_name">Last name</label>
        <input id="last_name" name="last_name" type="text" value="<?= View::e($form['last_name']) ?>" maxlength="<?= StudentDirectory::NAME_MAX ?>" required autocomplete="off">

        <label for="profile">Role</label>
        <select id="profile" name="profile" required>
            <?php foreach (UserAccounts::PROFILES as $value => $label) : ?>
                <option value="<?= $value ?>" <?= $form['profile'] === $value ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
        </select>

        <label for="username">Username</label>
        <input id="username" name="username" type="text" value="<?= View::e($form['username']) ?>" maxlength="50" required autocomplete="off">

        <label for="password">Password (<?= UserAccounts::PASSWORD_MIN ?> characters or more)</label>
        <input id="password" name="password" type="password" minlength="<?= UserAccounts::PASSWORD_MIN ?>" maxlength="<?= UserAccounts::PASSWORD_MAX ?>" required autocomplete="new-password">

        <label for="confirm">Type it again</label>
        <input id="confirm" name="confirm" type="password" minlength="<?= UserAccounts::PASSWORD_MIN ?>" maxlength="<?= UserAccounts::PASSWORD_MAX ?>" required autocomplete="new-password">

        <button type="submit" class="button">Create account</button>
    </form>
</div>
