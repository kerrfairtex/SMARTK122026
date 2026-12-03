<?php

declare(strict_types=1);

namespace SmartCampus\App;

use DateTimeImmutable;
use PDO;
use RuntimeException;

/**
 * Enter Grades for teachers:
 *   ?page=enter-grades                          choose a class
 *   ?page=enter-grades&class=&quarter=          class record, activities, post
 *   ?page=enter-grades&class=&quarter=&activity= enter scores for one activity
 *
 * Form posts (CSRF already checked by TeacherPages) use 'action':
 * setup, add-activity, delete-activity, scores, post.
 */
final class GradePages
{
    private readonly Gradebook $gradebook;

    public function __construct(
        PDO $db,
        int $staffId,
        int $syear,
        private readonly DateTimeImmutable $today
    ) {
        $this->gradebook = new Gradebook($db, $staffId, $syear);
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    public function handle(array $get, array $post, bool $isPost, array &$session): array
    {
        $classId = TeacherPages::intParam($get, 'class');
        $class = $classId === null ? null : $this->gradebook->ownedClass($classId);

        if ($class === null) {
            return ['html' => View::render('enter-grades', [
                'classes' => $this->gradebook->classes(),
                'notFound' => $classId !== null,
            ])];
        }

        $quarters = $this->gradebook->quarters($class);
        $quarter = $this->chooseQuarter($quarters, TeacherPages::intParam($get, 'quarter'));
        $view = [
            'class' => $class,
            'quarters' => $quarters,
            'quarter' => $quarter,
            'csrf' => Csrf::token($session),
        ];

        if ($quarter === null) {
            return ['html' => View::render('grades-class', $view + ['components' => [], 'activities' => [], 'record' => null,
                'scoresProblem' => '', 'postProblem' => '', 'errors' => [], 'form' => self::blankActivity()])];
        }

        $here = ['class' => $class['course_period_id'], 'quarter' => $quarter['id']];
        $scoresProblem = $this->gradebook->scoresProblem($class, $quarter, $this->today);
        $action = $isPost ? TeacherPages::stringParam($post, 'action') : '';
        $activityId = TeacherPages::intParam($get, 'activity');

        if ($activityId !== null) {
            return $this->scores($class, $quarter, $activityId, $view, $here, $scoresProblem, $action === 'scores' ? $post : null, $session);
        }

        $errors = [];
        $form = self::blankActivity();

        if ($action !== '' && $action !== 'post' && $scoresProblem !== '') {
            $session['flash'] = ['type' => 'error', 'text' => $scoresProblem];

            return ['redirect' => TeacherPages::url('enter-grades', $here)];
        }

        if ($action === 'setup') {
            $preset = TeacherPages::stringParam($post, 'preset');

            if (!isset(DepEdGrading::PRESETS[$preset])) {
                $errors[] = 'Please choose the learning area.';
            } else {
                $this->gradebook->setUpComponents($class, $preset, (int) $quarter['id']);
                $session['flash'] = ['type' => 'ok', 'text' => 'Components set up. Now add your first activity.'];

                return ['redirect' => TeacherPages::url('enter-grades', $here)];
            }
        } elseif ($action === 'add-activity') {
            $form = [
                'component' => (string) (TeacherPages::intParam($post, 'component') ?? ''),
                'title' => trim(TeacherPages::stringParam($post, 'title')),
                'highest' => trim(TeacherPages::stringParam($post, 'highest')),
            ];
            $errors = Gradebook::validateActivity(
                $this->gradebook->components($class),
                (int) $form['component'],
                $form['title'],
                $form['highest']
            );

            if ($errors === []) {
                $id = $this->gradebook->addActivity($class, (int) $quarter['id'], (int) $form['component'], $form['title'], (int) $form['highest']);
                $session['flash'] = ['type' => 'ok', 'text' => 'Activity added. Enter the scores below.'];

                return ['redirect' => TeacherPages::url('enter-grades', $here + ['activity' => $id])];
            }
        } elseif ($action === 'delete-activity') {
            $deleted = $this->gradebook->deleteActivity($class, (int) $quarter['id'], TeacherPages::intParam($post, 'id') ?? 0);
            $session['flash'] = $deleted
                ? ['type' => 'ok', 'text' => 'Activity and its scores deleted.']
                : ['type' => 'error', 'text' => 'That activity could not be deleted. Activities shared by all sections are changed in the current system.'];

            return ['redirect' => TeacherPages::url('enter-grades', $here)];
        } elseif ($action === 'post') {
            $session['flash'] = $this->post($class, $quarter);

            return ['redirect' => TeacherPages::url('enter-grades', $here)];
        }

        $components = $this->gradebook->components($class);

        return ['html' => View::render('grades-class', $view + [
            'components' => $components,
            'activities' => $components === [] ? [] : $this->gradebook->activities($class, (int) $quarter['id']),
            'record' => $components === [] ? null : $this->gradebook->classRecord($class, $quarter),
            'scoresProblem' => $scoresProblem,
            'postProblem' => $this->gradebook->postProblem($class, $quarter, $this->today),
            'errors' => $errors,
            'form' => $form,
        ])];
    }

    /**
     * @param array<string,mixed> $class
     * @param array<string,mixed> $quarter
     * @param array<string,mixed> $view
     * @param array<string,mixed> $here
     * @param array<string,mixed>|null $post Submitted scores, or null when only showing.
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    private function scores(array $class, array $quarter, int $activityId, array $view, array $here, string $problem, ?array $post, array &$session): array
    {
        $activity = $this->gradebook->activity($class, (int) $quarter['id'], $activityId);

        if ($activity === null) {
            $session['flash'] = ['type' => 'error', 'text' => 'That activity was not found in this quarter.'];

            return ['redirect' => TeacherPages::url('enter-grades', $here)];
        }

        $entered = null;
        $errors = [];

        if ($post !== null && $problem === '') {
            $entered = is_array($post['scores'] ?? null) ? $post['scores'] : [];
            $errors = Gradebook::validateScores($entered, (int) $activity['highest']);

            if ($errors === []) {
                $saved = $this->gradebook->saveScores($class, $quarter, $activityId, $entered);
                $session['flash'] = ['type' => 'ok', 'text' => 'Scores saved for ' . $saved . ' student' . ($saved === 1 ? '' : 's') . '.'];

                return ['redirect' => TeacherPages::url('enter-grades', $here)];
            }
        }

        return ['html' => View::render('grades-scores', $view + [
            'activity' => $activity,
            'students' => $this->gradebook->scores($class, $quarter, $activityId),
            'entered' => $entered,
            'errors' => $errors,
            'problem' => $problem,
        ])];
    }

    /**
     * @param array<string,mixed> $class
     * @param array<string,mixed> $quarter
     * @return array{type:string, text:string}
     */
    private function post(array $class, array $quarter): array
    {
        $problem = $this->gradebook->postProblem($class, $quarter, $this->today);

        if ($problem !== '') {
            return ['type' => 'error', 'text' => $problem];
        }

        try {
            $posted = $this->gradebook->post($class, $quarter);
        } catch (RuntimeException $exception) {
            return ['type' => 'error', 'text' => 'Grades were not posted: ' . $exception->getMessage()];
        }

        return ['type' => 'ok', 'text' => $posted . ' quarterly grade' . ($posted === 1 ? '' : 's') . ' posted to the report card.'];
    }

    /**
     * The requested quarter, else today's, else the latest that has started, else the first.
     *
     * @param list<array<string,mixed>> $quarters
     * @return array<string,mixed>|null
     */
    private function chooseQuarter(array $quarters, ?int $requested): ?array
    {
        $today = $this->today->format('Y-m-d');
        $started = null;

        foreach ($quarters as $quarter) {
            if ($requested !== null && (int) $quarter['id'] === $requested) {
                return $quarter;
            }
        }

        foreach ($quarters as $quarter) {
            if ((string) $quarter['start_date'] <= $today && (string) $quarter['end_date'] >= $today) {
                return $quarter;
            }

            if ((string) $quarter['start_date'] <= $today) {
                $started = $quarter;
            }
        }

        return $started ?? ($quarters[0] ?? null);
    }

    /**
     * @return array{component:string, title:string, highest:string}
     */
    private static function blankActivity(): array
    {
        return ['component' => '', 'title' => '', 'highest' => ''];
    }
}
