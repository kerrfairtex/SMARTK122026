<?php
/**
 * Before enrolling: what will happen, then confirm. Nothing is saved yet.
 *
 * @var array{name:string, grade:string, existing:?array{student_id:int, name:string}, section:?array{name:string, adviser:string, learners:int}, sms:?array{text:string, to:?string}, missing:list<string>} $preview
 * @var string $here
 * @var string $csrf
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\View;

$section = $preview['section'];
?>
<section class="enroll-preview" aria-labelledby="preview-title">
    <h3 id="preview-title" tabindex="-1">Check before enrolling <?= View::e($preview['name']) ?></h3>
    <dl class="facts">
        <dt>Record</dt>
        <dd><?= $preview['existing'] !== null
            ? View::e($preview['existing']['name']) . '\'s existing record: same sign-in, guardians and past grades.'
            : 'A new learner record and sign-in. The username and a temporary password are shown once, on the next page.' ?></dd>
        <dt>Grade</dt>
        <dd><?= View::e($preview['grade']) ?></dd>
        <dt>Section</dt>
        <dd><?= $section !== null
            ? View::e($section['name']) . ': ' . $section['learners'] . ' → ' . ($section['learners'] + 1) . ' learners' . ($section['adviser'] !== '' ? ', adviser ' . View::e($section['adviser']) : '')
            : 'None yet: no sections are set up for this grade. Place the learner after adding sections.' ?></dd>
        <dt>Documents</dt>
        <dd><?= $preview['missing'] === []
            ? 'All received.'
            : 'Still missing: ' . View::e(implode(', ', $preview['missing'])) . '. The learner is temporarily enrolled until they are brought in.' ?></dd>
        <dt>Text to the guardian</dt>
        <dd>
            <?php if ($preview['sms'] === null || $preview['sms']['to'] === null) : ?>
                None: the guardian's number isn't a Philippine mobile number.
            <?php else : ?>
                To <?= View::e($preview['sms']['to']) ?>:
                <blockquote class="sms-preview"><?= View::e($preview['sms']['text']) ?></blockquote>
            <?php endif; ?>
        </dd>
    </dl>
    <div class="actions">
        <form method="post" action="<?= View::e($here) ?>">
            <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
            <input type="hidden" name="action" value="enroll">
            <input type="hidden" name="section" value="<?= View::e($section['name'] ?? '') ?>">
            <input type="hidden" name="learner" value="<?= $preview['existing'] !== null ? (int) $preview['existing']['student_id'] : '' ?>">
            <button type="submit" class="button">Confirm and enroll</button>
        </form>
        <a class="button button-quiet" href="<?= View::e($here) ?>">Go back</a>
    </div>
</section>
