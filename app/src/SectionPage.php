<?php

declare(strict_types=1);

namespace SmartCampus\App;

use RuntimeException;

/**
 * One section's page: change a class's teacher, room and time, and add
 * learners who have no section yet. Used by the registrar (Sections &
 * Schedules) and by the section's adviser (My Section). Advisers can't
 * change the advisory class itself: that would hand the section to
 * someone else, which is the registrar's call.
 *
 * Callers check CSRF and that the user may open this section.
 */
final class SectionPage
{
    /**
     * @param string $page Menu page the forms post back to.
     * @param string|null $backUrl Link above the title, or null for none.
     */
    public function __construct(
        private readonly SchoolSetup $setup,
        private readonly string $page,
        private readonly bool $isAdviser,
        private readonly ?string $backUrl
    ) {
    }

    /**
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    public function handle(int $sectionId, array $post, bool $isPost, array &$session, string $csrf): array
    {
        $classes = $this->setup->sectionClasses($sectionId);

        if ($classes === []) {
            $session['flash'] = ['type' => 'error', 'text' => 'That section was not found.'];

            return ['redirect' => TeacherPages::url($this->page)];
        }

        $here = TeacherPages::url($this->page, ['section' => $sectionId]);
        $errors = [];
        $editing = null;

        if ($isPost && TeacherPages::stringParam($post, 'action') === 'place') {
            return $this->place($sectionId, $post, $session, $here);
        }

        if ($isPost) {
            $classId = TeacherPages::intParam($post, 'class') ?? 0;
            $days = is_array($post['days'] ?? null) ? implode('', array_filter($post['days'], 'is_string')) : '';
            $room = trim(TeacherPages::stringParam($post, 'room'));
            $teacherId = TeacherPages::intParam($post, 'teacher') ?? 0;
            $periodId = TeacherPages::intParam($post, 'period') ?? 0;
            $editing = $classId;

            if (!in_array($classId, $this->editableIds($classes), true)) {
                $errors[] = 'That class is not in this section.';
            } else {
                $errors = $this->setup->validateClass($teacherId, $periodId, $days, $room);
            }

            if ($errors === [] && $this->setup->updateClass($classId, $teacherId, $periodId, $days, $room)) {
                $session['flash'] = ['type' => 'ok', 'text' => 'Class saved.'];

                return ['redirect' => $here];
            }
        }

        return ['html' => View::render('section', [
            'sectionId' => $sectionId,
            'page' => $this->page,
            'backUrl' => $this->backUrl,
            'isAdviser' => $this->isAdviser,
            'classes' => $classes,
            'staff' => $this->setup->staff(),
            'periods' => $this->setup->periods(),
            'unplaced' => $this->setup->unplacedLearners($sectionId),
            'errors' => $errors,
            'editing' => $editing,
            'csrf' => $csrf,
        ])];
    }

    /**
     * @param list<array<string,mixed>> $classes
     * @return list<int>
     */
    private function editableIds(array $classes): array
    {
        $editable = array_filter($classes, fn (array $c): bool => !($this->isAdviser && $c['is_advisory']));

        return array_values(array_map('intval', array_column($editable, 'course_period_id')));
    }

    /**
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{redirect:string}
     */
    private function place(int $sectionId, array $post, array &$session, string $here): array
    {
        $ids = is_array($post['learners'] ?? null) ? $post['learners'] : [];
        $ids = array_values(array_map('intval', array_filter($ids, static fn ($id): bool => is_string($id) && ctype_digit($id))));

        if ($ids === []) {
            $session['flash'] = ['type' => 'error', 'text' => 'Choose at least one learner to add.'];

            return ['redirect' => $here];
        }

        try {
            $placed = $this->setup->placeLearners($sectionId, $ids);
            $session['flash'] = $placed > 0
                ? ['type' => 'ok', 'text' => $placed . ' learner' . ($placed === 1 ? '' : 's') . ' added to this section and its classes.']
                : ['type' => 'error', 'text' => 'No one was added: those learners already have a section.'];
        } catch (RuntimeException $exception) {
            $session['flash'] = ['type' => 'error', 'text' => $exception->getMessage()];
        }

        return ['redirect' => $here];
    }
}
