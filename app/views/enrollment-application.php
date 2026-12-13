<?php
/**
 * @var array<string,mixed> $application
 * @var string $csrf
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\Enrollment;
use SmartCampus\App\Format;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$a = $application;
$status = (string) $a['status'];
$name = trim(implode(' ', array_filter([(string) $a['first_name'], (string) $a['middle_name'], (string) $a['last_name'], (string) $a['name_suffix']])));
$name = $name !== '' ? $name : (string) $a['learner_name'];
$here = TeacherPages::url('enrollment', ['id' => $a['id']]);
$sections = [
    'Learner' => [
        'Name' => $name,
        'LRN' => $a['learner_ref_no'],
        'Sex' => $a['sex'],
        'Birthdate' => $a['birth_date'] ? Format::date((string) $a['birth_date']) : '',
        'Birthplace' => $a['birthplace'],
        'Address' => $a['address'],
        'Grade applying for' => $a['grade_level'],
        'School year' => $a['school_year'],
        'Type' => Enrollment::typeLabel($a['enrollment_type'] ?? ''),
    ],
    'Parent / guardian' => [
        'Name' => $a['parent_name'],
        'Relationship' => $a['parent_relationship'],
        'Mobile' => $a['parent_contact'],
        'Email' => $a['parent_email'],
        'Address' => $a['parent_address'],
    ],
    'Previous school' => [
        'School' => $a['prev_school'],
        'Address' => $a['prev_school_address'],
        'Last grade completed' => $a['last_grade'],
        'School year' => $a['prev_sy'],
    ],
];
?>
<h1><?= View::e($name !== '' ? $name : 'Application') ?></h1>
<p><a href="<?= View::e(TeacherPages::url('enrollment')) ?>">← All applications</a></p>
<p>
    <span class="tag"><?= View::e(Enrollment::STATUSES[$status] ?? $status) ?></span>
    <span class="muted small">Reference <?= View::e((string) $a['ref']) ?> · applied <?= View::e(Format::date((string) $a['created_at'])) ?></span>
</p>

<div class="panel">
    <?php if ($status === 'submitted' || $status === 'under_review') : ?>
        <p>Check the details below, then approve or reject. The guardian gets a text message either way.</p>
        <div class="actions">
            <form method="post" action="<?= View::e($here) ?>">
                <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                <input type="hidden" name="action" value="approve">
                <button type="submit" class="button">Approve</button>
            </form>
            <form method="post" action="<?= View::e($here) ?>">
                <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                <input type="hidden" name="action" value="reject">
                <button type="submit" class="button button-quiet button-danger">Reject</button>
            </form>
        </div>
    <?php elseif (($status === 'approved' || $status === 'enrolled') && empty($a['student_id'])) : ?>
        <p>Enrolling creates the learner's record and sign-in for this school year, copies the guardian's contact details, and places the learner in the smallest section of the grade.</p>
        <form method="post" action="<?= View::e($here) ?>">
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
            <input type="hidden" name="action" value="enroll">
            <button type="submit" class="button">Enroll this learner</button>
        </form>
    <?php elseif (!empty($a['student_id'])) : ?>
        <p>Enrolled. <a href="<?= View::e(TeacherPages::url('students', ['id' => $a['student_id']])) ?>">Open the learner record →</a></p>
    <?php elseif ($status === 'rejected') : ?>
        <p class="muted">This application was rejected.</p>
    <?php else : ?>
        <p class="muted">This application's status ("<?= View::e($status) ?>") isn't one the app can act on. Ask your administrator to check it.</p>
    <?php endif; ?>
</div>

<?php
$has = Enrollment::documentKeys($a['documents'] ?? '');
$received = Enrollment::documentKeys($a['documents_received'] ?? '');
?>
<h2>Documents</h2>
<form method="post" action="<?= View::e($here) ?>" class="panel stack">
    <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
    <input type="hidden" name="action" value="documents">
    <fieldset class="checklist">
        <legend>Tick each document you have checked at the school.</legend>
        <?php foreach (Enrollment::DOCUMENTS as $key => $label) : ?>
            <label class="check">
                <input type="checkbox" name="documents[]" value="<?= View::e($key) ?>" <?= in_array($key, $received, true) ? 'checked' : '' ?>>
                <?= View::e($label) ?>
                <span class="muted small"><?= in_array($key, $has, true) ? 'Family has it' : 'Family didn\'t tick it' ?></span>
            </label>
        <?php endforeach; ?>
    </fieldset>
    <button type="submit" class="button button-quiet">Save documents</button>
</form>

<?php foreach ($sections as $heading => $facts) : ?>
    <h2><?= View::e($heading) ?></h2>
    <dl class="facts">
        <?php foreach ($facts as $label => $value) : ?>
            <dt><?= View::e($label) ?></dt>
            <dd><?= trim((string) $value) !== '' ? View::e((string) $value) : '<span class="muted">—</span>' ?></dd>
        <?php endforeach; ?>
    </dl>
<?php endforeach; ?>
