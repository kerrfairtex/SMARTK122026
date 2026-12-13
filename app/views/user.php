<?php
/**
 * @var string $kind
 * @var array<string,mixed> $account
 * @var string $username
 * @var list<string> $errors
 * @var string $csrf
 * @var bool $isSelf
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\Format;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\UserAccounts;
use SmartCampus\App\View;

$hasUsername = $account['username'] !== '';
?>
<h1><?= View::e(trim($account['first_name'] . ' ' . $account['last_name'])) ?></h1>
<p><a href="<?= View::e(TeacherPages::url('users', ['kind' => $kind])) ?>">← All <?= $kind === 'staff' ? 'teachers &amp; staff' : 'students' ?></a></p>

<dl class="facts">
    <dt>Role</dt><dd><?= View::e(UserAccounts::roleLabel((string) $account['profile'])) ?></dd>
    <dt>Username</dt><dd><?= $hasUsername ? View::e((string) $account['username']) : '<span class="muted">None yet</span>' ?></dd>
    <dt>Last sign-in</dt><dd><?= $account['last_login'] ? View::e(Format::date((string) $account['last_login'])) : 'Never' ?></dd>
</dl>

<?php if ($kind === 'staff') : ?>
    <div class="panel">
        <h2>Role</h2>
        <?php if ($isSelf) : ?>
            <p class="muted">You can't change your own role. Ask another administrator.</p>
        <?php else : ?>
            <?php if ($account['profile'] === UserAccounts::NO_ACCESS) : ?>
                <p class="notice">This account has no access: it can't sign in. Choose a role to give access back.</p>
            <?php endif; ?>
            <p class="muted small">Teachers take attendance and enter grades for their classes. Administrators run enrollment, sections, school year and accounts, but can't enter grades.</p>
            <form method="post" action="<?= View::e(TeacherPages::url('users', ['kind' => $kind, 'id' => $account['id']])) ?>" class="stack">
                <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                <input type="hidden" name="action" value="role">
                <label for="profile">Role</label>
                <select id="profile" name="profile" required>
                    <?php foreach (UserAccounts::PROFILES as $value => $label) : ?>
                        <option value="<?= View::e($value) ?>" <?= $account['profile'] === $value ? 'selected' : '' ?>><?= View::e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="button">Save role</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (!$isSelf && $account['profile'] !== UserAccounts::NO_ACCESS) : ?>
        <details class="panel danger-zone">
            <summary>Remove access</summary>
            <p class="muted small">For someone who left the school. They can't sign in any more, and are signed out on their next page. Their classes, grades and enrollment decisions are kept.</p>
            <form method="post" action="<?= View::e(TeacherPages::url('users', ['kind' => $kind, 'id' => $account['id']])) ?>" class="stack">
                <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                <input type="hidden" name="action" value="remove">
                <label class="check"><input type="checkbox" name="confirm" value="1"> Remove <?= View::e(trim($account['first_name'] . ' ' . $account['last_name'])) ?>'s access</label>
                <button type="submit" class="button button-danger">Remove access</button>
            </form>
        </details>
    <?php endif; ?>
<?php endif; ?>

<div class="panel">
    <h2><?= $hasUsername ? 'Set a new password' : 'Create a sign-in' ?></h2>
    <?php if ($isSelf) : ?>
        <p class="notice">This is your own account. You'll use the new password the next time you sign in.</p>
    <?php endif; ?>
    <?php if ($errors !== []) : ?>
        <div class="alert" role="alert">
            <?php foreach ($errors as $error) : ?>
                <p><?= View::e($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= View::e(TeacherPages::url('users', ['kind' => $kind, 'id' => $account['id']])) ?>" class="stack">
        <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">

        <?php if (!$hasUsername) : ?>
            <label for="username">Username</label>
            <input id="username" name="username" type="text" value="<?= View::e($username) ?>" maxlength="50" required autocomplete="off">
        <?php endif; ?>

        <label for="password">New password (<?= UserAccounts::PASSWORD_MIN ?> characters or more)</label>
        <input id="password" name="password" type="password" minlength="<?= UserAccounts::PASSWORD_MIN ?>" maxlength="<?= UserAccounts::PASSWORD_MAX ?>" required autocomplete="new-password">

        <label for="confirm">Type it again</label>
        <input id="confirm" name="confirm" type="password" minlength="<?= UserAccounts::PASSWORD_MIN ?>" maxlength="<?= UserAccounts::PASSWORD_MAX ?>" required autocomplete="new-password">

        <button type="submit" class="button">Save password</button>
    </form>
</div>
