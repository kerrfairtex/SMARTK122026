<?php

declare(strict_types=1);

namespace SmartCampus\App;

use PgSql\Connection;

/**
 * My Section, for teachers who advise a section: set its subject teachers,
 * times and rooms, and add learners of its grade who have no section yet.
 * Only the sections whose advisory class this teacher teaches.
 */
final class AdviserPages
{
    public const PAGE = 'my-section';

    public function __construct(
        private readonly Connection $conn,
        private readonly int $staffId
    ) {
    }

    /**
     * @param array<string,mixed> $get
     * @param array<string,mixed> $post
     * @param array<string,mixed> $session
     * @return array{html?:string, redirect?:string}
     */
    public function handle(array $get, array $post, bool $isPost, array &$session): array
    {
        $sectionId = TeacherPages::intParam($get, 'section');

        if ($isPost && !Csrf::isValid($session, $post)) {
            $session['flash'] = ['type' => 'error', 'text' => 'Your session expired. Please try again.'];

            return ['redirect' => TeacherPages::url(self::PAGE, ['section' => $sectionId])];
        }

        $setup = new SchoolSetup($this->conn);
        $sections = $setup->advisedSections($this->staffId);

        if ($sectionId === null && count($sections) === 1) {
            $sectionId = (int) array_key_first($sections);
        }

        if ($sectionId === null) {
            return ['html' => View::render('my-sections', ['sections' => $sections])];
        }

        if (!isset($sections[$sectionId])) {
            $session['flash'] = ['type' => 'error', 'text' => 'You are not the adviser of that section.'];

            return ['redirect' => TeacherPages::url(self::PAGE)];
        }

        $backUrl = count($sections) > 1 ? TeacherPages::url(self::PAGE) : null;

        return (new SectionPage($setup, self::PAGE, true, $backUrl))
            ->handle($sectionId, $post, $isPost, $session, Csrf::token($session));
    }
}
