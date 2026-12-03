<?php
/**
 * @var list<array{date:string, title:string, description:string}> $events
 * @var list<array{title:string, body:string, date:string, from:string}> $news
 */
use SmartCampus\App\View;
?>
<h1>Calendar &amp; Announcements</h1>

<h2>Coming up</h2>
<?php if ($events === []) : ?>
    <p class="muted">No school events in the next 60 days.</p>
<?php else : ?>
    <ul class="list">
        <?php foreach ($events as $event) : ?>
            <li>
                <strong><?= View::e($event['date']) ?></strong>
                <span class="card-title"><?= View::e($event['title']) ?></span>
                <?php if ($event['description'] !== '') : ?>
                    <p class="muted"><?= nl2br(View::e($event['description'])) ?></p>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<h2>Announcements</h2>
<?php if ($news === []) : ?>
    <p class="muted">No announcements right now.</p>
<?php else : ?>
    <ul class="list">
        <?php foreach ($news as $item) : ?>
            <li>
                <span class="card-title"><?= View::e($item['title']) ?></span>
                <span class="muted small"><?= View::e(implode(' · ', array_filter([$item['from'], $item['date']]))) ?></span>
                <?php if ($item['body'] !== '') : ?>
                    <p><?= nl2br(View::e($item['body'])) ?></p>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
