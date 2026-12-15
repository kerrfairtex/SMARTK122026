<?php
/**
 * @var array<string,mixed> $application
 * @var list<array{name:string, adviser:string, learners:int}> $sections Of the grade, when the learner can be enrolled.
 * @var list<array{student_id:int, name:string, lrn:string, grade:string, enrolled:bool, reason:string}> $matches
 * @var array<string,mixed>|null $preview What enrolling would do, before confirming.
 * @var string $csrf
 * @var bool $admin Admins get links to learner records.
 * @var list<string> $preferred Sections to pre-select (the teacher's own).
 * @var array{has:bool, allowed:bool, shown:?array<string,string>, views:list<array{name:string, at:string}>} $sensitive
 * @var string $today Y-m-d, for the documents deadline.
 */
use SmartCampus\App\BeefFields;
use SmartCampus\App\Csrf;
use SmartCampus\App\Enrollment;
use SmartCampus\App\Format;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$a = $application;
$status = (string) $a['status'];
$preview ??= null;
$name = trim(implode(' ', array_filter([(string) $a['first_name'], (string) $a['middle_name'], (string) $a['last_name'], (string) $a['name_suffix']])));
$name = $name !== '' ? $name : (string) $a['learner_name'];
$here = TeacherPages::url('enrollment', ['id' => $a['id']]);
$purged = !empty($a['purged_at']);
$sensitive ??= ['has' => false, 'allowed' => false, 'shown' => null, 'views' => []];
$today ??= date('Y-m-d');
$facts = [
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
        'Visit to bring documents' => !empty($a['visit_date']) ? \SmartCampusVisitLabel((string) $a['visit_date'], (string) $a['visit_starts_at']) : '',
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
        'School year' => $a['prev_sy'] ?? '',
        'School ID' => $a['prev_school_id'] ?? '',
    ],
];
// DepEd enrollment form (BEEF) answers; only the ones given (migration 025 on).
$beef = BeefFields::facts($a);
if ($beef !== []) {
    $facts['DepEd enrollment form'] = $beef;
}
?>
<h1><?= View::e($name !== '' ? $name : ($purged ? 'Application ' . $a['ref'] : 'Application')) ?></h1>
<p><a href="<?= View::e(TeacherPages::url('enrollment')) ?>">← All applications</a></p>
<p>
    <span class="tag <?= Enrollment::statusTone((string) $status) ?>"><?= View::e(Enrollment::STATUSES[$status] ?? $status) ?></span>
    <span class="muted small">Reference <?= View::e((string) $a['ref']) ?> · applied <?= View::e(Format::date((string) $a['created_at'])) ?></span>
</p>
<?php
// Who decided and who enrolled (recorded from migration 022 on).
$who = static fn ($name): string => trim((string) $name) !== '' ? (string) $name : 'a staff member';
$history = array_filter([
    ($a['source'] ?? '') === 'walk_in' ? 'Walk-in application entered by ' . $who($a['created_by_name'] ?? '') . '.' : null,
    !empty($a['decided_at']) ? ($status === 'rejected' ? 'Rejected' : 'Approved') . ' by ' . $who($a['decided_by_name'] ?? '') . ' on ' . Format::date((string) $a['decided_at']) . '.' : null,
    !empty($a['enrolled_at']) ? 'Enrolled by ' . $who($a['enrolled_by_name'] ?? '') . ' on ' . Format::date((string) $a['enrolled_at']) . '.' : null,
]);
?>
<?php if ($history !== []) : ?>
    <p class="muted small"><?= View::e(implode(' ', $history)) ?></p>
<?php endif; ?>

<?php
// Suggest the existing record when the LRN matches and they aren't enrolled yet.
$free = array_values(array_filter($matches, static fn (array $m): bool => !$m['enrolled']));
$suggested = ($free !== [] && ($free[0]['reason'] === 'Same LRN' || in_array($a['enrollment_type'], ['Continuing', 'Returning'], true)))
    ? $free[0]['student_id'] : null;
?>
<?php if ($matches !== []) : ?>
    <div class="notice notice-upcoming">
        <p><strong>This learner may already be in the system.</strong> Check before enrolling, so they don't get a second record.</p>
        <ul class="plain-list">
            <?php foreach ($matches as $match) : ?>
                <li>
                    <?php if ($admin) : ?>
                        <a href="<?= View::e(TeacherPages::url('students', ['id' => $match['student_id']])) ?>"><?= View::e($match['name']) ?></a>
                    <?php else : ?>
                        <strong><?= View::e($match['name']) ?></strong>
                    <?php endif; ?>
                    <span class="muted small"><?= View::e(implode(', ', array_filter([
                        $match['reason'],
                        $match['lrn'] !== '' ? 'LRN ' . $match['lrn'] : '',
                        $match['grade'] !== '' ? 'last in ' . $match['grade'] : '',
                        $match['enrolled'] ? 'already enrolled this school year' : '',
                    ]))) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if ($purged) : ?>
<div class="panel">
    <p>The personal details were cleared on <?= View::e(Format::date((string) $a['purged_at'])) ?>: the learner was not enrolled within a year of applying, as the privacy notice says. Only the reference, grade, school year and status remain. To enroll the learner now, the family applies again.</p>
</div>
<?php else : ?>
<div class="panel">
    <?php if ($preview !== null) : ?>
        <?= View::render('enroll-preview', ['preview' => $preview, 'here' => $here, 'csrf' => $csrf]) ?>
    <?php elseif (Enrollment::can($a, 'approved') || Enrollment::can($a, 'rejected')) : ?>
        <p>Check the details and documents below, then approve or reject. The guardian gets a text message either way.</p>
        <div class="actions">
            <?php if (Enrollment::can($a, 'under_review')) : ?>
                <form method="post" action="<?= View::e($here) ?>">
                    <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                    <input type="hidden" name="action" value="review">
                    <button type="submit" class="button button-quiet">Mark under review</button>
                </form>
            <?php endif; ?>
            <form method="post" action="<?= View::e($here) ?>">
                <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                <input type="hidden" name="action" value="approve">
                <button type="submit" class="button">Approve</button>
            </form>
        </div>
        <details class="reject">
            <summary>Reject this application</summary>
            <form method="post" action="<?= View::e($here) ?>" class="stack">
                <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                <input type="hidden" name="action" value="reject">
                <label for="reason">Reason (optional)</label>
                <input id="reason" name="reason" type="text" maxlength="<?= Enrollment::REASON_MAX ?>" aria-describedby="reason-hint">
                <p class="muted small" id="reason-hint">Sent to the guardian by text, so keep it short and kind. For example: Grade 11 is full; please apply at another school.</p>
                <button type="submit" class="button button-quiet button-danger">Reject application</button>
            </form>
        </details>
    <?php elseif (Enrollment::can($a, 'enrolled')) : ?>
        <form method="post" action="<?= View::e($here) ?>" class="stack">
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
            <input type="hidden" name="action" value="enroll-preview">

            <?php if ($free !== []) : ?>
                <fieldset class="checklist">
                    <legend>Enroll as</legend>
                    <?php foreach ($free as $match) : ?>
                        <label class="check">
                            <input type="radio" name="learner" value="<?= $match['student_id'] ?>" <?= $suggested === $match['student_id'] ? 'checked' : '' ?>>
                            <?= View::e($match['name']) ?>'s existing record
                            <span class="muted small">Keeps their sign-in, guardians and past grades.</span>
                        </label>
                    <?php endforeach; ?>
                    <label class="check">
                        <input type="radio" name="learner" value="" <?= $suggested === null ? 'checked' : '' ?>>
                        A new learner
                        <span class="muted small">Creates a new record and sign-in, and copies the guardian's details.</span>
                    </label>
                </fieldset>
            <?php else : ?>
                <p>Enrolling creates the learner's record and sign-in for this school year and copies the guardian's contact details.</p>
            <?php endif; ?>

            <?php if ($sections !== []) : ?>
                <label for="section">Section</label>
                <select id="section" name="section">
                    <option value="">Smallest section (<?= View::e($sections[0]['name']) ?>)</option>
                    <?php $mine = array_values(array_intersect(array_column($sections, 'name'), $preferred))[0] ?? null; ?>
                    <?php foreach ($sections as $section) : ?>
                        <option value="<?= View::e($section['name']) ?>" <?= $section['name'] === $mine ? 'selected' : '' ?>><?= View::e($section['name'] . ': ' . $section['learners'] . ' learner' . ($section['learners'] === 1 ? '' : 's') . ($section['adviser'] !== '' ? ', adviser ' . $section['adviser'] : '')) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php else : ?>
                <p class="muted small">No sections are set up for <?= View::e((string) $a['grade_level']) ?> yet. You can place the learner after adding sections.</p>
            <?php endif; ?>

            <button type="submit" class="button">Enroll this learner…</button>
            <p class="muted small">Next you see what will happen before anything is saved.</p>
        </form>
    <?php elseif (!empty($a['student_id'])) : ?>
        <p>Enrolled.<?php if ($admin) : ?> <a href="<?= View::e(TeacherPages::url('students', ['id' => $a['student_id']])) ?>">Open the learner record</a><?php endif; ?></p>
        <?php
        $missing = array_map(static fn (string $key): string => Enrollment::DOCUMENTS[$key], Enrollment::missingDocuments($a));
        $due = Enrollment::documentsDue((string) $a['school_year']);
        ?>
        <?php if ($missing !== []) : ?>
            <p class="<?= $due !== '' && $today > $due ? 'notice notice-closed' : 'notice' ?>">
                <strong>Temporarily enrolled: documents pending.</strong>
                Still needs <?= View::e(implode(', ', $missing)) ?>.
                <?php if ($due !== '') : ?>
                    <?= $today > $due ? 'It was due by ' : 'Due by ' ?><?= View::e(Format::date($due)) ?>.
                <?php endif; ?>
                Tick each one under Documents when it's handed in.
            </p>
        <?php endif; ?>
        <?php if (!empty($a['lis_encoded_at'])) : ?>
            <form method="post" action="<?= View::e($here) ?>" class="actions">
                <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                <input type="hidden" name="action" value="lis-undo">
                <p>Encoded in LIS on <?= View::e(Format::date((string) $a['lis_encoded_at'])) ?> by <?= View::e($who($a['lis_encoded_by_name'] ?? '')) ?>.</p>
                <button type="submit" class="button button-quiet">Undo</button>
            </form>
        <?php else : ?>
            <form method="post" action="<?= View::e($here) ?>" class="actions">
                <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                <input type="hidden" name="action" value="lis">
                <p class="muted">Not yet in LIS. Mark it once the adviser has entered the learner in LIS.</p>
                <button type="submit" class="button">Mark as encoded in LIS</button>
            </form>
        <?php endif; ?>
    <?php elseif ($status === 'rejected') : ?>
        <p class="muted">This application was rejected<?= !empty($a['decision_note']) ? ': ' . View::e((string) $a['decision_note']) : '.' ?></p>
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
<?php endif; ?>

<?php foreach ($facts as $heading => $list) : ?>
    <h2><?= View::e($heading) ?></h2>
    <dl class="facts">
        <?php foreach ($list as $label => $value) : ?>
            <dt><?= View::e($label) ?></dt>
            <dd><?= trim((string) $value) !== '' ? View::e((string) $value) : '<span class="muted">—</span>' ?></dd>
        <?php endforeach; ?>
    </dl>
<?php endforeach; ?>

<?php if ($sensitive['has'] || $sensitive['views'] !== []) : ?>
    <h2>Sensitive details</h2>
    <div class="panel stack sensitive">
        <?php if ($sensitive['shown'] !== null) : ?>
            <dl class="facts">
                <?php foreach ($sensitive['shown'] as $label => $value) : ?>
                    <dt><?= View::e($label) ?></dt>
                    <dd><?= View::e($value) ?></dd>
                <?php endforeach; ?>
            </dl>
            <p class="muted small">Your opening was recorded. Reloading the application hides them again.</p>
        <?php elseif (!$sensitive['has']) : ?>
            <p class="muted">The details were cleared.</p>
        <?php elseif ($sensitive['allowed']) : ?>
            <p>Religion, IP community, 4Ps, disability and the PSA certificate number are sensitive personal information. Open them only when you need them, for example to encode the learner in LIS. Each opening is recorded.</p>
            <form method="post" action="<?= View::e($here) ?>">
                <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                <input type="hidden" name="action" value="sensitive">
                <button type="submit" class="button button-quiet">Show sensitive details</button>
            </form>
        <?php else : ?>
            <p class="muted">Only administrators and the learner's adviser can see religion, IP community, 4Ps, disability and the PSA certificate number.</p>
        <?php endif; ?>
        <?php if ($sensitive['views'] !== []) : ?>
            <details>
                <summary>Opened <?= count($sensitive['views']) === 1 ? 'once' : count($sensitive['views']) . ' times' ?><?= count($sensitive['views']) === 10 ? ' (latest 10)' : '' ?></summary>
                <ul class="plain-list small">
                    <?php foreach ($sensitive['views'] as $view) : ?>
                        <li><?= View::e($view['name']) ?>, <?= View::e(Format::date($view['at'])) ?> at <?= View::e(date('g:i a', (int) strtotime($view['at']))) ?></li>
                    <?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>
    </div>
<?php endif; ?>
