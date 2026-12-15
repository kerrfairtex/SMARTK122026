<?php
/**
 * @var array<string,mixed> $form
 * @var array<string,string> $errors Keyed by field; 'form' for the whole form.
 * @var array<string,mixed>|null $window The current enrollment dates.
 * @var string $csrf
 */
use SmartCampus\App\BeefFields;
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
$select = static function (string $name, array $options, bool $required = true) use ($form): string {
    $html = '<select {attrs}' . ($required ? ' required' : '') . '><option value="">Choose…</option>';
    foreach ($options as $value => $label) {
        $html .= '<option value="' . View::e((string) $value) . '"' . ((string) $form[$name] === (string) $value ? ' selected' : '') . '>' . View::e((string) $label) . '</option>';
    }

    return $html . '</select>';
};
// A yes/no question with an optional detail field, as on DepEd's form.
$yesNo = static function (string $name, string $question, string $detail, string $detailLabel) use ($form, $errors, $text): string {
    $html = '<fieldset class="stack yes-no"><legend>' . View::e($question) . ' (optional)</legend>';
    foreach (['yes' => 'Yes', 'no' => 'No'] as $value => $label) {
        $html .= '<label class="check"><input type="radio" name="' . $name . '" value="' . $value . '"' . ($form[$name] === $value ? ' checked' : '') . '> ' . $label . '</label>';
    }
    $html .= '<label for="' . $detail . '">' . View::e($detailLabel) . '</label>' . str_replace('{attrs}', 'id="' . $detail . '" name="' . $detail . '"', $text($detail));
    if (isset($errors[$detail])) {
        $html .= '<p class="field-error">' . View::e($errors[$detail]) . '</p>';
    }

    return $html . '</fieldset>';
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
        After saving, give the family the reference number shown on the application: they need it to check the status.</p>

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
                <label class="check"><input type="checkbox" name="same_address" value="1" <?= $form['same_address'] === 'yes' ? 'checked' : '' ?>> Permanent address is the same as the home address</label>
                <?= $field('permanent_address', 'Permanent address (optional)', $text('permanent_address')) ?>
            </fieldset>

            <fieldset class="stack">
                <legend>DepEd enrollment form (BEEF)</legend>
                <p class="muted small">All optional. Copied into LIS by the adviser.</p>
                <?= $field('psa_cert_no', 'PSA birth certificate no. (optional)', $text('psa_cert_no')) ?>
                <?= $field('mother_tongue', 'Mother tongue (optional)', $text('mother_tongue')) ?>
                <?= $field('religion', 'Religion (optional)', $text('religion')) ?>
                <?= $yesNo('is_ip', 'Indigenous Peoples (IP) community?', 'ip_group', 'If yes, which community') ?>
                <?= $yesNo('is_4ps', '4Ps beneficiary?', 'household_4ps_id', 'If yes, 4Ps household ID') ?>
                <?= $yesNo('has_disability', 'Disability or special education needs?', 'disability_detail', 'If yes, briefly') ?>
            </fieldset>

            <fieldset class="stack">
                <legend>School</legend>
                <?= $field('grade_level', 'Grade applying for', $select('grade_level', array_combine(WalkInApplication::GRADES, WalkInApplication::GRADES))) ?>
                <?= $field('enrollment_type', 'The learner is', $select('enrollment_type', Enrollment::TYPES)) ?>
                <?= $field('last_grade', 'Last grade completed', $text('last_grade', ' required'), 'e.g. Grade 6') ?>
                <?= $field('prev_school', 'Previous school', $text('prev_school'), 'Needed for a transferee or a returning learner.') ?>
                <?= $field('prev_sy', 'Last school year completed (optional)', $text('prev_sy'), 'e.g. 2025-2026') ?>
                <?= $field('prev_school_id', 'Last school ID (optional)', $text('prev_school_id'), '6 digits, on the report card.') ?>
                <?= $field('shs_semester', 'Senior High semester', $select('shs_semester', BeefFields::SEMESTERS, false), 'Grades 11 and 12 only.') ?>
                <?= $field('shs_track', 'Senior High track', $select('shs_track', BeefFields::TRACKS, false), 'Grades 11 and 12 only.') ?>
                <?= $field('shs_strand', 'Strand or elective (optional)', $text('shs_strand')) ?>
            </fieldset>

            <fieldset class="stack">
                <legend>Parent or guardian (gets the text messages)</legend>
                <?= $field('parent_name', 'Name', $text('parent_name', ' required')) ?>
                <?= $field('parent_relationship', 'Relationship (optional)', $text('parent_relationship'), 'Mother, father, grandparent…') ?>
                <?= $field('parent_contact', 'Mobile number', '<input {attrs} type="tel" value="' . View::e((string) $form['parent_contact']) . '" maxlength="20" required autocomplete="off">', 'Status updates are sent here by text message.') ?>
                <?= $field('parent_email', 'Email (optional)', '<input {attrs} type="email" value="' . View::e((string) $form['parent_email']) . '" maxlength="200" autocomplete="off">') ?>
                <?= $field('father_name', "Father's name (optional)", $text('father_name')) ?>
                <?= $field('father_contact', "Father's mobile number (optional)", $text('father_contact')) ?>
                <?= $field('mother_name', "Mother's maiden name (optional)", $text('mother_name')) ?>
                <?= $field('mother_contact', "Mother's mobile number (optional)", $text('mother_contact')) ?>
                <?= $field('guardian_name', "Legal guardian's name, if not a parent (optional)", $text('guardian_name')) ?>
                <?= $field('guardian_contact', "Guardian's mobile number (optional)", $text('guardian_contact')) ?>
            </fieldset>

            <fieldset class="checklist">
                <legend>Documents the family brought</legend>
                <?php foreach (Enrollment::DOCUMENTS as $key => $label) : ?>
                    <label class="check"><input type="checkbox" name="documents[]" value="<?= View::e($key) ?>" <?= in_array($key, $form['documents'], true) ? 'checked' : '' ?>> <?= View::e($label) ?></label>
                <?php endforeach; ?>
            </fieldset>

            <fieldset class="stack">
                <legend>Privacy</legend>
                <p class="muted small">Tell the parent or guardian: the school uses this only to enroll the learner and keep their DepEd record; religion, IP, 4Ps and disability answers are seen only by administrators and the adviser; if the learner is not enrolled, the details are cleared after one year; they may ask to see, correct or erase it.</p>
                <label class="check"><input type="checkbox" name="consent" value="1" required <?= $form['consent'] === 'yes' ? 'checked' : '' ?> <?= isset($errors['consent']) ? 'aria-invalid="true" aria-describedby="consent-error"' : '' ?>> The parent or guardian agreed (Data Privacy Act, RA 10173)</label>
                <?php if (isset($errors['consent'])) : ?>
                    <p class="field-error" id="consent-error"><?= View::e($errors['consent']) ?></p>
                <?php endif; ?>
            </fieldset>

            <button type="submit" class="button">Save application</button>
        </form>
    </div>
<?php endif; ?>
