<?php
/**
 * @var array{id:int, role:string, username:string, first_name:string} $user
 * @var list<array{page:string, label:string, summary:string, ready:bool}> $menu
 * @var array{page:string, label:string}|null $current
 * @var string $csrf
 * @var array{type:string, text:string}|null $flash Message after a form was saved.
 * @var string $content Already-escaped page HTML.
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\Roles;
use SmartCampus\App\View;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?= View::render('head', ['title' => $current['label'] ?? 'Page not found']) ?>
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>

<header class="topbar">
    <a class="brand" href="./?page=home">
        <img src="/app/assets/logo.jpg" width="36" height="36" alt="">
        <span>SmartCampus K-12</span>
    </a>
    <div class="account">
        <span class="account-who">
            <span class="muted small"><?= View::e($user['first_name']) ?> · <?= View::e(Roles::label($user['role'])) ?></span>
            <a class="small" href="./?page=password">Change password</a>
        </span>
        <form method="post" action="./?page=logout">
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
            <button type="submit" class="button button-quiet">Sign out</button>
        </form>
    </div>
</header>

<nav class="menu" aria-label="Main menu">
    <ul>
        <?php foreach ($menu as $entry) : ?>
            <li>
                <a href="./?page=<?= View::e($entry['page']) ?>"
                    <?= ($current['page'] ?? '') === $entry['page'] ? 'aria-current="page"' : '' ?>>
                    <?= View::e($entry['label']) ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</nav>

<main id="main" class="content">
    <?php if (!empty($flash['text'])) : ?>
        <p class="<?= ($flash['type'] ?? '') === 'error' ? 'alert' : 'notice' ?>" role="status"><?= View::e((string) $flash['text']) ?></p>
    <?php endif; ?>
    <?= $content ?>
</main>
</body>
</html>
