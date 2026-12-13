<?php
/**
 * @var array<string,mixed> $form
 * @var array<string,string> $errors Keyed by field; 'form' for the whole form.
 * @var array<string,mixed>|null $window The current enrollment dates.
 * @var string $csrf
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\Enrollment;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;
use SmartCampus\App\WalkInApplication;

$action = TeacherPages::url('enrollment', ['view' => 'new']);

// One labelled field, with its error tied to it for screen readers.
$field = static function (string $name, string $label, string $input, string $hint = '') use ($errors): string {
    $described = array_filter([$hint !== '' ? $name . '-hint' : '', isset($errors[$name]) ? $name . '-error' : '']);
    $input = str_replace('{attrs}', 'id="' . $name . '" name="' . $name . '"'
        . ($described !== [] ? ' aria-describedby="' . implode(' ', $described) . '"' : '')
        . (isset($errors[$name]) ? ' aria-invalid="true"' : ''), $input);

    return '<label for="' . $name . '">' . View::e($label) . '</label>' . $input
        . ($hint !== '' ? '<p class="muted small" id="' . $name . '-hint">' . View::e($hint) . '</p>' : '')
        . (isset($errors[$name]) ? '<p class="field-error" id="' . $name . '-error">' . View::e($errors[$name]) . '</p>' : '');
};
$text = static fn (string $name, string $extra = ''): string => '<input {attrs} type="text" value="' . View::e((string) $form[$name]) . '" maxlength="200" autocomplete="off"' . $extra . '>';
$select = static function (string $name, array $options) use ($form): string {
    $html = '<select {attrs} required><option value="">Choose…</option>';
    foreach ($options as $value => $label) {
        $html .= '<option value="' . View::e((string) $value) . '"' . ((string) $form[$name] === (string) $value ? ' selected' : '') . '>' . View::e((string) $label) . '</option>';
    }

    return $html . '</select>';
};
?>
<h1>Add a walk-in application</h1>
<p><a href="<?= View::e(TeacherPages::url('enrollment')) ?>">← All applications</a></p>

<?php if ($window === null) : ?>
    <div class="panel empty">
        <p>Set the enrollment dates first: a walk-in application goes to the school year being enrolled.</p>
        <p><a class="button" href="<?= View::e(TeacherPages::url('enrollment', ['view' => 'dates'])) ?>">Set enrollment dates</a></p>
    </div>
<?php else : ?>
    <p class="muted">For a family who came to the office. It goes to <strong>SY <?= View::e(str_replace('-', '–', (string) $window['school_year'])) ?></strong>
        <?= $window['state'] === 'open' ? '' : '(online enrollment is ' . ($window['state'] === 'upcoming' ? 'not open yet' : 'closed') . ', but walk-ins can still be entered)' ?>.
        The family gets the usual text message with the reference number.</p>

    <div class="panel">
        <?php if ($errors !== []) : ?>
            <div class="alert" role="alert">
                <p><?= View::e($errors['form'] ?? 'Please fix the ' . count($errors) . ' marked ' . (count($errors) === 1 ? 'field' : 'fields') . ' below.') ?></p>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= View::e($action) ?>" class="stack walk-in" novalidate>
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">

            <fieldset class="stack">
                <legend>Learner</legend>
                <?= $field('first_name', 'First name', $text('first_name', ' required')) ?>
                <?= $field('middle_name', 'Middle name (optional)', $text('middle_name')) ?>
                <?= $field('last_name', 'Last name', $text('last_name', ' required')) ?>
                <?= $field('name_suffix', 'Suffix (optional)', $text('name_suffix'), 'Jr., III') ?>
                <?= $field('lrn', 'LRN (optional)', '<input {attrs} type="text" inputmode="numeric" value="' . View::e((string) $form['lrn']) . '" maxlength="14" autocomplete="off">', '12 digits. Leave empty for a learner who has none yet.') ?>
                <?= $field('birth_date', 'Birthdate', '<input {attrs} type="date" value="' . View::e((string) $form['birth_date']) . '" required>') ?>
                <?= $field('sex', 'Sex', $select('sex', array_combine(WalkInApplication::SEXES, WalkInApplication::SEXES))) ?>
                <?= $field('birthplace', 'Birthplace', $text('birthplace', ' required')) ?>
                <?= $field('address', 'Home address', $text('address', ' required')) ?>
            </fieldset>

            <fieldset class="stack">
                <legend>School</legend>
                <?= $field('grade_level', 'Grade applying for', $select('grade_level', array_combine(WalkInApplication::GRADES, WalkInApplication::GRADES))) ?>
                <?= $field('enrollment_type', 'The learner is', $select('enrollment_type', Enrollment::TYPES)) ?>
                <?= $field('last_grade', 'Last grade completed', $text('last_grade', ' required'), 'e.g. Grade 6') ?>
                <?= $field('prev_school', 'Previous school', $text('prev_school'), 'Needed for a transferee or a returning learner.') ?>
            </fieldset>

            <fieldset class="stack">
                <legend>Parent or guardian</legend>
                <?= $field('parent_name', 'Name', $text('parent_name', ' required')) ?>
                <?= $field('parent_relationship', 'Relationship (optional)', $text('parent_relationship'), 'Mother, father, grandparent…') ?>
                <?= $field('parent_contact', 'Mobile number', '<input {attrs} type="tel" value="' . View::e((string) $form['parent_contact']) . '" maxlength="20" required autocomplete="off">', 'Status updates are sent here by text message.') ?>
                <?= $field('parent_email', 'Email (optional)', '<input {attrs} type="email" value="' . View::e((string) $form['parent_email']) . '" maxlength="200" autocomplete="off">') ?>
            </fieldset>

            <fieldset class="checklist">
                <legend>Documents the family brought</legend>
                <?php foreach (Enrollment::DOCUMENTS as $key => $label) : ?>
                    <label class="check"><input type="checkbox" name="documents[]" value="<?= View::e($key) ?>" <?= in_array($key, $form['documents'], true) ? 'checked' : '' ?>> <?= View::e($label) ?></label>
                <?php endforeach; ?>
            </fieldset>

            <button type="submit" class="button">Save application</button>
        </form>
    </div>
<?php endif; ?>
