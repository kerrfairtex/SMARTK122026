<?php
/**
 * @var list<array{subject:string, teacher:string, room:string, period:string, time:string, days:string, today:bool}> $classes
 */
use SmartCampus\App\View;
?>
<h1>Class Schedule</h1>
<p class="muted">Your classes this school year, in period order.</p>

<?php if ($classes === []) : ?>
    <div class="panel empty">
        <p>You don't have any classes scheduled yet. Please ask your adviser or the registrar.</p>
    </div>
<?php else : ?>
    <ul class="list">
        <?php foreach ($classes as $class) : ?>
            <li class="class-item">
                <div class="class-when">
                    <strong><?= View::e($class['period'] !== '' ? $class['period'] : 'Period not set') ?></strong>
                    <?php if ($class['time'] !== '') : ?>
                        <span class="muted small"><?= View::e($class['time']) ?></span>
                    <?php endif; ?>
                </div>
                <div>
                    <span class="card-title"><?= View::e($class['subject']) ?></span>
                    <?php if ($class['today']) : ?>
                        <span class="tag">Today</span>
                    <?php endif; ?>
                    <p class="muted small">
                        <?= View::e(implode(' · ', array_filter([
                            $class['teacher'],
                            $class['room'] !== '' ? 'Room ' . $class['room'] : '',
                            $class['days'],
                        ]))) ?>
                    </p>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
