<?php
/**
 * @var string $kind staff|student
 * @var string $query
 * @var list<array<string,mixed>> $accounts
 */
use SmartCampus\App\Format;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\UserAccounts;
use SmartCampus\App\View;
?>
<h1>Users &amp; Passwords</h1>
<p class="muted">Set a new password for anyone who forgot theirs, or add a teacher or administrator account.</p>

<nav aria-label="Account type">
    <ul class="tabs">
        <li><a href="<?= View::e(TeacherPages::url('users', ['kind' => 'staff'])) ?>" <?= $kind === 'staff' ? 'aria-current="page"' : '' ?>>Teachers &amp; staff</a></li>
        <li><a href="<?= View::e(TeacherPages::url('users', ['kind' => 'student'])) ?>" <?= $kind === 'student' ? 'aria-current="page"' : '' ?>>Students</a></li>
    </ul>
</nav>

<form method="get" action="./" class="filters">
    <input type="hidden" name="page" value="users">
    <input type="hidden" name="kind" value="<?= View::e($kind) ?>">
    <div>
        <label for="q">Name or username</label>
        <input id="q" name="q" type="text" value="<?= View::e($query) ?>" maxlength="100">
    </div>
    <button type="submit" class="button button-quiet">Search</button>
</form>

<?php if ($kind === 'staff') : ?>
    <p><a class="button" href="<?= View::e(TeacherPages::url('users', ['new' => '1'])) ?>">Add a teacher or administrator</a></p>
<?php endif; ?>

<?php if ($accounts === []) : ?>
    <div class="panel empty">
        <p><?= $query !== '' ? 'No accounts match your search.' : 'No accounts yet.' ?></p>
    </div>
<?php else : ?>
    <div class="table-scroll" role="region" aria-label="Accounts" tabindex="0">
        <table class="table">
            <thead>
                <tr><th scope="col">Name</th><th scope="col">Username</th><th scope="col">Role</th><th scope="col">Last sign-in</th></tr>
            </thead>
            <tbody>
                <?php foreach ($accounts as $account) : ?>
                    <tr>
                        <th scope="row">
                            <a href="<?= View::e(TeacherPages::url('users', ['kind' => $kind, 'id' => $account['id']])) ?>">
                                <?= View::e(trim($account['last_name'] . ', ' . $account['first_name'])) ?>
                            </a>
                        </th>
                        <td><?= $account['username'] !== '' ? View::e((string) $account['username']) : '<span class="muted">No sign-in yet</span>' ?></td>
                        <td><?= View::e(UserAccounts::PROFILES[$account['profile']] ?? 'Student') ?></td>
                        <td><?= $account['last_login'] ? View::e(Format::date((string) $account['last_login'])) : '<span class="muted">Never</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
