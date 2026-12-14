<?php
/**
 * @var list<array{id:int, school_year:string, opens:?string, closes:?string, classes_begin:?string, early_opens:?string, early_closes:?string}> $periods
 * @var array<string,mixed>|null $window
 * @var 'new'|int|null $editing
 * @var array{school_year:string, opens:string, closes:string, classes_begin:string, early_opens?:string, early_closes?:string}|null $form
 * @var list<string> $errors
 * @var string $csrf
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\Format;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$here = TeacherPages::url('enrollment', ['view' => 'dates']);
$date = static fn (?string $value): string => $value ? Format::date($value) : '—';
?>
<h1>Enrollment dates</h1>
<p><a href="<?= View::e(TeacherPages::url('enrollment')) ?>">← Enrollment</a></p>
<p class="muted">Families can apply online only between the opening and closing days. The homepage shows these dates.</p>

<?= View::render('enrollment-window', ['window' => $window, 'link' => false]) ?>

<?php if ($form !== null) : ?>
    <div class="panel">
        <h2><?= $editing === 'new' ? 'Add a school year' : 'Edit ' . View::e($form['school_year']) ?></h2>
        <?php if ($errors !== []) : ?>
            <div class="alert" role="alert">
                <?php foreach ($errors as $error) : ?>
                    <p><?= View::e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= View::e(TeacherPages::url('enrollment', ['view' => 'dates', 'period' => $editing])) ?>" class="stack">
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">

            <label for="school_year">School year</label>
            <input id="school_year" name="school_year" type="text" inputmode="numeric" pattern="\d{4}-\d{4}" maxlength="9" value="<?= View::e($form['school_year']) ?>" aria-describedby="school_year-hint" required>
            <p class="muted small" id="school_year-hint">Like 2027-2028.</p>

            <fieldset class="stack">
                <legend>Early registration (optional)</legend>
                <p class="muted small" id="early-hint">DepEd's early registration, usually from the last Saturday of January to the end of February, for learners entering Grade 7 or Grade 11 and transferees. The online form is open on these days too, and applications are marked "Early registration". It must end before enrollment opens.</p>
                <label for="early_opens">Early registration opens</label>
                <input id="early_opens" name="early_opens" type="date" value="<?= View::e($form['early_opens'] ?? '') ?>" aria-describedby="early-hint">
                <label for="early_closes">Early registration closes</label>
                <input id="early_closes" name="early_closes" type="date" value="<?= View::e($form['early_closes'] ?? '') ?>" aria-describedby="early-hint">
            </fieldset>

            <label for="opens">Enrollment opens</label>
            <input id="opens" name="opens" type="date" value="<?= View::e($form['opens']) ?>" required>

            <label for="closes">Enrollment closes</label>
            <input id="closes" name="closes" type="date" value="<?= View::e($form['closes']) ?>" aria-describedby="closes-hint" required>
            <p class="muted small" id="closes-hint">The form still accepts applications on this day.</p>

            <label for="classes_begin">First day of classes (optional)</label>
            <input id="classes_begin" name="classes_begin" type="date" value="<?= View::e($form['classes_begin']) ?>">

            <button type="submit" class="button">Save dates</button>
            <a href="<?= View::e($here) ?>">Cancel</a>
        </form>
    </div>
<?php else : ?>
    <p><a class="button" href="<?= View::e(TeacherPages::url('enrollment', ['view' => 'dates', 'period' => 'new'])) ?>">Add a school year</a></p>
<?php endif; ?>

<?php if ($periods === []) : ?>
    <div class="panel empty">
        <p>No enrollment dates yet. Add a school year to open the online form.</p>
    </div>
<?php else : ?>
    <div class="table-scroll" role="region" aria-label="Enrollment dates by school year" tabindex="0">
        <table class="table">
            <thead>
                <tr><th scope="col">School year</th><th scope="col">Early registration</th><th scope="col">Opens</th><th scope="col">Closes</th><th scope="col">Classes begin</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr>
            </thead>
            <tbody>
                <?php foreach ($periods as $row) : ?>
                    <tr>
                        <th scope="row"><?= View::e(SmartCampusSchoolYearLabel($row['school_year'])) ?></th>
                        <td><?= $row['early_opens'] !== null ? View::e($date($row['early_opens']) . ' – ' . $date($row['early_closes'])) : '<span class="muted">None</span>' ?></td>
                        <td><?= View::e($date($row['opens'])) ?></td>
                        <td><?= View::e($date($row['closes'])) ?></td>
                        <td><?= View::e($date($row['classes_begin'])) ?></td>
                        <td><a href="<?= View::e(TeacherPages::url('enrollment', ['view' => 'dates', 'period' => $row['id']])) ?>" aria-label="Edit <?= View::e($row['school_year']) ?>">Edit</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
