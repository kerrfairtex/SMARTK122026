<?php
/**
 * Visit times for bringing documents: add times, see who is coming.
 *
 * @var list<array{id:int, visit_date:string, starts_at:string, capacity:int, families:list<array{id:int, name:string, ref:string, grade:string}>}> $slots
 * @var array{date:string, times:string, capacity:string} $form
 * @var list<string> $errors
 * @var string $csrf
 * @var string $here
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\Format;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\VisitSlots;
use SmartCampus\App\View;

$days = [];
foreach ($slots as $slot) {
    $days[$slot['visit_date']][] = $slot;
}
?>
<h1>Visit times</h1>
<p><a href="<?= View::e(TeacherPages::url('enrollment')) ?>">← Enrollment</a></p>
<p class="muted">Times families can come in with the learner's documents. They pick one when they check their application status, so the office isn't crowded at once.</p>

<div class="panel">
    <h2>Add times</h2>
    <?php if ($errors !== []) : ?>
        <div class="alert" role="alert">
            <?php foreach ($errors as $error) : ?>
                <p><?= View::e($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <form method="post" action="<?= View::e($here) ?>" class="stack">
        <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
        <label for="date">Day</label>
        <input id="date" name="date" type="date" value="<?= View::e($form['date']) ?>" required>
        <label for="times">Times</label>
        <input id="times" name="times" type="text" value="<?= View::e($form['times']) ?>" aria-describedby="times-hint" required>
        <p class="muted small" id="times-hint">Separate with commas, like 8:00, 9:00, 10:00, 13:30 (or 1:30 PM). Times already offered that day are skipped.</p>
        <label for="capacity">Families per time (optional)</label>
        <input id="capacity" name="capacity" type="number" min="1" max="200" inputmode="numeric" value="<?= View::e($form['capacity']) ?>" aria-describedby="capacity-hint">
        <p class="muted small" id="capacity-hint">Leave empty for <?= VisitSlots::DEFAULT_CAPACITY ?>.</p>
        <button type="submit" class="button">Add times</button>
    </form>
</div>

<?php if ($days === []) : ?>
    <div class="panel empty">
        <p>No visit times ahead. Add some above so families can pick when to come.</p>
    </div>
<?php else : ?>
    <?php foreach ($days as $day => $daySlots) : ?>
        <section class="panel visit-day" aria-labelledby="day-<?= View::e($day) ?>">
            <h2 id="day-<?= View::e($day) ?>"><?= View::e(Format::date($day)) ?></h2>
            <ul class="visit-slots">
                <?php foreach ($daySlots as $slot) : ?>
                    <?php $taken = count($slot['families']); ?>
                    <li>
                        <div class="visit-slot-head">
                            <strong><?= View::e(date('g:i A', (int) strtotime($day . ' ' . $slot['starts_at']))) ?></strong>
                            <span class="<?= $taken >= $slot['capacity'] ? 'tag' : 'muted small' ?>"><?= $taken ?> of <?= $slot['capacity'] ?><?= $taken >= $slot['capacity'] ? ' (full)' : ' booked' ?></span>
                            <?php if ($taken === 0) : ?>
                                <form method="post" action="<?= View::e($here) ?>">
                                    <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                                    <input type="hidden" name="remove" value="<?= $slot['id'] ?>">
                                    <button type="submit" class="button button-quiet" aria-label="Remove <?= View::e(Format::date($day) . ' ' . $slot['starts_at']) ?>">Remove</button>
                                </form>
                            <?php endif; ?>
                        </div>
                        <?php if ($slot['families'] !== []) : ?>
                            <ul class="visit-families">
                                <?php foreach ($slot['families'] as $family) : ?>
                                    <li><a href="<?= View::e(TeacherPages::url('enrollment', ['id' => $family['id']])) ?>"><?= View::e($family['name'] !== '' ? $family['name'] : $family['ref']) ?></a> <span class="muted small"><?= View::e($family['grade']) ?></span></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
<?php endif; ?>
