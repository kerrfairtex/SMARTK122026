<?php
/**
 * @var list<string> $errors
 * @var string $csrf
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\UserAccounts;
use SmartCampus\App\View;
?>
<h1>Change password</h1>
<p class="muted">If the school gave you a temporary password, change it to one only you know.</p>

<div class="panel">
    <?php if ($errors !== []) : ?>
        <div class="alert" role="alert">
            <?php foreach ($errors as $error) : ?>
                <p><?= View::e($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <form method="post" action="./?page=password" class="stack">
        <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">

        <label for="current">Current password</label>
        <input id="current" name="current" type="password" autocomplete="current-password" required>

        <label for="password">New password</label>
        <input id="password" name="password" type="password" autocomplete="new-password"
            minlength="<?= UserAccounts::PASSWORD_MIN ?>" maxlength="<?= UserAccounts::PASSWORD_MAX ?>" aria-describedby="password-hint" required>
        <p class="muted small" id="password-hint">At least <?= UserAccounts::PASSWORD_MIN ?> characters.</p>

        <label for="confirm">New password again</label>
        <input id="confirm" name="confirm" type="password" autocomplete="new-password" required>

        <button type="submit" class="button">Change password</button>
        <a href="./?page=home">Cancel</a>
    </form>
</div>
