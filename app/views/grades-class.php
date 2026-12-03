<?php
/**
 * @var array<string,mixed> $class
 * @var list<array<string,mixed>> $quarters
 * @var array<string,mixed>|null $quarter
 * @var list<array{id:int, title:string, weight:float}> $components
 * @var list<array<string,mixed>> $activities
 * @var array{components:list<array<string,mixed>>, students:list<array<string,mixed>>, problems:list<string>}|null $record
 * @var string $scoresProblem
 * @var string $postProblem
 * @var list<string> $errors
 * @var array{component:string, title:string, highest:string} $form
 * @var string $csrf
 */
use SmartCampus\App\Csrf;
use SmartCampus\App\DepEdGrading;
use SmartCampus\App\Gradebook;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$here = $quarter === null ? [] : ['class' => $class['course_period_id'], 'quarter' => $quarter['id']];
$score = static fn (?float $value): string => $value === null ? '–' : number_format($value, 2);
?>
<h1><?= View::e(trim($class['subject'] . ' ' . $class['section'])) ?></h1>
<p><a href="<?= View::e(TeacherPages::url('enter-grades')) ?>">← All my graded classes</a></p>

<?php if ($quarter === null) : ?>
    <div class="panel empty">
        <p>No quarters take grades for this class yet. Please ask the registrar.</p>
    </div>
<?php else : ?>
    <nav aria-label="Quarter">
        <ul class="tabs">
            <?php foreach ($quarters as $item) : ?>
                <li>
                    <a href="<?= View::e(TeacherPages::url('enter-grades', ['class' => $class['course_period_id'], 'quarter' => $item['id']])) ?>"
                        <?= (int) $item['id'] === (int) $quarter['id'] ? 'aria-current="page"' : '' ?>><?= View::e((string) $item['title']) ?></a>
                </li>
            <?php endforeach; ?>
        </ul>
    </nav>

    <?php if ($errors !== []) : ?>
        <div class="alert" role="alert">
            <?php foreach ($errors as $error) : ?>
                <p><?= View::e($error) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($components === []) : ?>
        <div class="panel">
            <h2>Set up the grading components</h2>
            <p>Choose the learning area. Its DepEd weights for Written Work, Performance Tasks and Quarterly Assessment are used for every section of this subject.</p>
            <?php if ($scoresProblem !== '') : ?>
                <p class="alert" role="alert"><?= View::e($scoresProblem) ?></p>
            <?php else : ?>
                <form method="post" action="<?= View::e(TeacherPages::url('enter-grades', $here)) ?>" class="stack">
                    <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                    <input type="hidden" name="action" value="setup">
                    <label for="preset">Learning area</label>
                    <select id="preset" name="preset" required>
                        <option value="">Choose a learning area</option>
                        <?php foreach (DepEdGrading::PRESETS as $key => $preset) : ?>
                            <option value="<?= View::e($key) ?>"><?= View::e($preset['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="button">Set up components</button>
                </form>
            <?php endif; ?>
        </div>
    <?php else : ?>
        <?php if ($scoresProblem !== '') : ?>
            <p class="notice"><?= View::e($scoresProblem) ?></p>
        <?php endif; ?>

        <h2>Class record</h2>
        <?php foreach ($record['problems'] as $problem) : ?>
            <p class="alert" role="alert"><?= View::e($problem) ?></p>
        <?php endforeach; ?>

        <?php if ($record['students'] === []) : ?>
            <div class="panel empty">
                <p>No students were in this class during this quarter.</p>
            </div>
        <?php else : ?>
            <div class="table-scroll" role="region" aria-label="Class record" tabindex="0">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col" rowspan="2">Learner</th>
                            <?php foreach ($components as $component) : ?>
                                <th scope="colgroup" colspan="2"><?= View::e($component['title']) ?> (<?= (int) round($component['weight'] * 100) ?>%)</th>
                            <?php endforeach; ?>
                            <th scope="col" rowspan="2">Initial grade</th>
                            <th scope="col" rowspan="2">Quarterly grade</th>
                            <th scope="col" rowspan="2">On report card</th>
                        </tr>
                        <tr>
                            <?php foreach ($components as $component) : ?>
                                <th scope="col"><abbr title="Percentage score">PS</abbr></th>
                                <th scope="col"><abbr title="Weighted score">WS</abbr></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($record['students'] as $student) : ?>
                            <?php $grade = $student['grade']; ?>
                            <tr>
                                <th scope="row">
                                    <?= View::e($student['name']) ?>
                                    <?php if ($student['left_on'] !== null) : ?>
                                        <span class="muted small">(left the class)</span>
                                    <?php endif; ?>
                                </th>
                                <?php foreach (array_keys($components) as $i) : ?>
                                    <td class="num"><?= $score($grade['ps'][$i] ?? null) ?></td>
                                    <td class="num"><?= $score($grade['ws'][$i] ?? null) ?></td>
                                <?php endforeach; ?>
                                <td class="num"><?= $grade === null ? '–' : $score($grade['initial']) ?></td>
                                <td class="num">
                                    <?php if ($grade === null) : ?>
                                        –
                                    <?php else : ?>
                                        <strong<?= $grade['quarterly'] < DepEdGrading::PASSING ? ' class="failing"' : '' ?>><?= (int) $grade['quarterly'] ?></strong>
                                        <span class="muted small"><?= View::e(DepEdGrading::descriptor($grade['quarterly'])) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="num"><?= $student['posted'] === null ? '–' : View::e((string) (int) round($student['posted'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="panel">
                <h3>Post to the report card</h3>
                <?php if ($postProblem !== '') : ?>
                    <p class="muted"><?= View::e($postProblem) ?></p>
                <?php elseif ($record['problems'] !== []) : ?>
                    <p class="muted">Fix the problems above before posting.</p>
                <?php else : ?>
                    <p class="muted">Students will see these quarterly grades on their report card. You can post again after changing scores.</p>
                    <form method="post" action="<?= View::e(TeacherPages::url('enter-grades', $here)) ?>">
                        <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                        <input type="hidden" name="action" value="post">
                        <button type="submit" class="button">Post quarterly grades</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <h2>Activities</h2>
        <?php foreach ($components as $component) : ?>
            <h3><?= View::e($component['title']) ?></h3>
            <?php $items = array_filter($activities, static fn (array $a): bool => (int) $a['component_id'] === $component['id']); ?>
            <?php if ($items === []) : ?>
                <p class="muted">No activities yet.</p>
            <?php else : ?>
                <ul class="list">
                    <?php foreach ($items as $activity) : ?>
                        <li>
                            <a class="row-link" href="<?= View::e(TeacherPages::url('enter-grades', $here + ['activity' => $activity['id']])) ?>">
                                <span class="card-title"><?= View::e((string) $activity['title']) ?></span>
                                <span class="muted small">Highest possible score <?= (int) $activity['highest'] ?> · <?= (int) $activity['scored'] ?> scored<?= $activity['this_class_only'] ? '' : ' · all sections' ?></span>
                            </a>
                            <?php if ($activity['this_class_only'] && $scoresProblem === '') : ?>
                                <form method="post" action="<?= View::e(TeacherPages::url('enter-grades', $here)) ?>" class="actions">
                                    <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                                    <input type="hidden" name="action" value="delete-activity">
                                    <input type="hidden" name="id" value="<?= (int) $activity['id'] ?>">
                                    <button type="submit" class="button button-quiet button-danger"
                                        aria-label="Delete <?= View::e((string) $activity['title']) ?> and its scores">Delete</button>
                                </form>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        <?php endforeach; ?>

        <?php if ($scoresProblem === '') : ?>
            <div class="panel">
                <h3>Add an activity</h3>
                <form method="post" action="<?= View::e(TeacherPages::url('enter-grades', $here)) ?>" class="stack">
                    <input type="hidden" name="<?= Csrf::FIELD ?>" value="<?= View::e($csrf) ?>">
                    <input type="hidden" name="action" value="add-activity">

                    <label for="component">Component</label>
                    <select id="component" name="component" required>
                        <?php foreach ($components as $component) : ?>
                            <option value="<?= $component['id'] ?>" <?= $form['component'] === (string) $component['id'] ? 'selected' : '' ?>>
                                <?= View::e($component['title']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label for="title">Title</label>
                    <input id="title" name="title" type="text" value="<?= View::e($form['title']) ?>"
                        maxlength="<?= Gradebook::TITLE_MAX ?>" placeholder="e.g. Quiz 1" required>

                    <label for="highest">Highest possible score</label>
                    <input id="highest" name="highest" type="number" inputmode="numeric" min="1" max="9999" step="1"
                        value="<?= View::e($form['highest']) ?>" required>

                    <button type="submit" class="button">Add activity</button>
                </form>
            </div>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
