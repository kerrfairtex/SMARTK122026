<?php

declare(strict_types=1);

namespace SmartCampus\App\Tests;

require_once dirname(__DIR__, 3) . '/ProgramFunctions/SmartCampusSms.fnc.php';

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SmartCampus\App\ApplicationRules;

final class ApplicationRulesTest extends TestCase
{
    /** @return array<string,string> */
    private static function complete(): array
    {
        return [
            'first_name' => 'Ana', 'last_name' => 'Cruz', 'birth_date' => '2012-03-27', 'sex' => 'Female',
            'birthplace' => 'Bongao, Tawi-Tawi', 'laddress' => 'Batu-Batu, Poblacion', 'etype' => 'New',
            'grade_level' => 'Grade 7', 'pname' => 'Rosa Cruz', 'pcontact' => '0917 123 4567', 'plastgrade' => 'Grade 6',
        ];
    }

    public function testCompleteAnswersPass(): void
    {
        $this->assertSame('', ApplicationRules::shapeProblem(self::complete()));
    }

    public function testMissingAnswerNamesTheLabelNotTheField(): void
    {
        $data = self::complete();
        $data['laddress'] = '   ';

        $this->assertSame('Please fill in: Home address.', ApplicationRules::shapeProblem($data));
    }

    public function testListInsteadOfTextIsRefused(): void
    {
        $data = self::complete();
        $data['first_name'] = ['Ana'];

        $this->assertSame('First name: type the answer as text.', ApplicationRules::shapeProblem($data));

        $data = self::complete();
        $data['pemail'] = ['x' => 'a@b.c'];

        $this->assertSame('Email: type the answer as text.', ApplicationRules::shapeProblem($data));
    }

    public function testTooLongAnswerIsRefused(): void
    {
        $data = self::complete();
        $data['laddress'] = str_repeat('a', 201);

        $this->assertSame('Home address: use at most 200 characters.', ApplicationRules::shapeProblem($data));

        $data['laddress'] = str_repeat('ñ', 200);
        $this->assertSame('', ApplicationRules::shapeProblem($data), 'counted in characters, not bytes');
    }

    public function testBirthDateMustBeRealPastAndAnAgeForSchool(): void
    {
        $today = new DateTimeImmutable('2026-12-15');

        $this->assertSame('', ApplicationRules::birthDateProblem('2012-03-27', $today));
        $this->assertStringContainsString('real date', ApplicationRules::birthDateProblem('2012-02-31', $today));
        $this->assertStringContainsString('real date', ApplicationRules::birthDateProblem('yesterday', $today));
        $this->assertStringContainsString('real date', ApplicationRules::birthDateProblem('27/03/2012', $today));
        $this->assertSame('Date of birth must be in the past.', ApplicationRules::birthDateProblem('2026-12-16', $today));
        $this->assertSame('Check the year of birth: the learner would be 0 years old.', ApplicationRules::birthDateProblem('2026-12-14', $today));
        $this->assertSame('', ApplicationRules::birthDateProblem('2022-01-01', $today), '4 this year');
        $this->assertSame('', ApplicationRules::birthDateProblem('1996-06-01', $today), '30 this year');
        $this->assertStringContainsString('31 years old', ApplicationRules::birthDateProblem('1995-06-01', $today));
    }

    public function testSexIsMaleOrFemale(): void
    {
        $this->assertSame('', ApplicationRules::sexProblem('Male'));
        $this->assertSame('', ApplicationRules::sexProblem('Female'));
        $this->assertSame('Sex: choose Male or Female.', ApplicationRules::sexProblem('x'));
    }

    public function testGuardianMobileMustBeAPhilippineMobile(): void
    {
        $this->assertSame('09171234567', SmartCampusNormalizeMobile('0917 123 4567'));
        $this->assertSame('09171234567', SmartCampusNormalizeMobile('+63 917-123-4567'));
        $this->assertNull(SmartCampusNormalizeMobile('----------'));
        $this->assertNull(SmartCampusNormalizeMobile('12345678901'));
        $this->assertNull(SmartCampusNormalizeMobile('(02) 8123 4567'));
    }
}
