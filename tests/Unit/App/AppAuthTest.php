<?php

declare(strict_types=1);

namespace SmartCampus\App\Tests;

use PHPUnit\Framework\TestCase;
use SmartCampus\App\Auth;
use SmartCampus\App\LoginResult;

require_once __DIR__ . '/FakeAccountStore.php';

final class AppAuthTest extends TestCase
{
    private FakeAccountStore $store;
    private Auth $auth;

    protected function setUp(): void
    {
        $this->store = new FakeAccountStore();
        $this->auth = new Auth($this->store, 2026);

        $this->store->staff['ADMIN'] = $this->staff(1, 'admin', 'admin', 'Ana');
        $this->store->staff['TEACHER'] = $this->staff(2, 'teacher', 'teacher', 'Ben');
        $this->store->staff['PARENT'] = $this->staff(3, 'parent', 'parent', 'Cora');
        $this->store->staff['NOACCESS'] = $this->staff(4, 'noaccess', 'none', 'Dan');
        $this->store->students['LEARNER'] = [
            'id' => 50,
            'username' => 'learner',
            'password' => self::rosarioHash('student-pass'),
            'first_name' => 'Eva',
        ];
    }

    public function testAdminSignsIn(): void
    {
        $result = $this->auth->attempt('admin', 'staff-pass', '1.2.3.4', 'UA');

        $this->assertSame(LoginResult::OK, $result->status);
        $this->assertSame(['id' => 1, 'role' => 'admin', 'username' => 'admin', 'first_name' => 'Ana'], $result->user);
        $this->assertSame([['role' => 'admin', 'id' => 1]], $this->store->successes);
        $this->assertSame('Y', $this->store->attempts[0]['status']);
    }

    public function testTeacherSignsInWithDifferentCaseUsername(): void
    {
        $result = $this->auth->attempt('  TEACHER ', 'staff-pass', '1.2.3.4', 'UA');

        $this->assertSame(LoginResult::OK, $result->status);
        $this->assertSame('teacher', $result->user['role']);
    }

    public function testStudentSignsIn(): void
    {
        $result = $this->auth->attempt('learner', 'student-pass', '1.2.3.4', 'UA');

        $this->assertSame(LoginResult::OK, $result->status);
        $this->assertSame('student', $result->user['role']);
        $this->assertSame(50, $result->user['id']);
    }

    public function testWrongPasswordFailsAndIsCounted(): void
    {
        $result = $this->auth->attempt('admin', 'wrong', '1.2.3.4', 'UA');

        $this->assertSame(LoginResult::FAILED, $result->status);
        $this->assertSame(['admin'], $this->store->failedUsernames);
        $this->assertNull($this->store->attempts[0]['status']);
        $this->assertSame([], $this->store->successes);
    }

    public function testUnknownUserGetsSameMessageAsWrongPassword(): void
    {
        $unknown = $this->auth->attempt('nobody', 'x', '1.2.3.4', 'UA');
        $wrong = $this->auth->attempt('admin', 'x', '1.2.3.4', 'UA');

        $this->assertSame(LoginResult::FAILED, $unknown->status);
        $this->assertSame($wrong->message(), $unknown->message());
    }

    public function testOldParentAccountIsRefusedAsNotActive(): void
    {
        $result = $this->auth->attempt('parent', 'staff-pass', '1.2.3.4', 'UA');

        $this->assertSame(LoginResult::INACTIVE, $result->status);
        $this->assertSame('This account is not active. Please contact the school office.', $result->message());
        $this->assertNull($result->user);
        $this->assertSame([], $this->store->successes);
    }

    public function testParentWithWrongPasswordGetsTheNormalFailure(): void
    {
        $result = $this->auth->attempt('parent', 'wrong', '1.2.3.4', 'UA');

        $this->assertSame(LoginResult::FAILED, $result->status);
    }

    public function testStaffWithoutAccessIsRefused(): void
    {
        $result = $this->auth->attempt('noaccess', 'staff-pass', '1.2.3.4', 'UA');

        $this->assertSame(LoginResult::INACTIVE, $result->status);
        $this->assertSame([], $this->store->successes);
    }

    public function testBlockedEvenWithRightPasswordWhenLimitReached(): void
    {
        $this->store->failures['by_username'] = 3;

        $result = $this->auth->attempt('admin', 'staff-pass', '1.2.3.4', 'UA');

        $this->assertSame(LoginResult::BLOCKED, $result->status);
        $this->assertSame('B', $this->store->attempts[0]['status']);
        $this->assertSame([], $this->store->successes);
    }

    public function testBlockedWhenThisBrowserWasBanned(): void
    {
        $this->store->failures['banned'] = 1;

        $this->assertSame(LoginResult::BLOCKED, $this->auth->attempt('admin', 'staff-pass', '1.2.3.4', 'UA')->status);
    }

    public function testBlockedWhenThisBrowserReachedTheLimit(): void
    {
        $this->store->failures['by_client'] = 3;

        $this->assertSame(LoginResult::BLOCKED, $this->auth->attempt('teacher', 'staff-pass', '1.2.3.4', 'UA')->status);
    }

    public function testBelowLimitStillSignsIn(): void
    {
        $this->store->failures = ['banned' => 0, 'by_client' => 2, 'by_username' => 2];

        $this->assertSame(LoginResult::OK, $this->auth->attempt('admin', 'staff-pass', '1.2.3.4', 'UA')->status);
    }

    public function testEmptyFieldsFailWithoutTouchingTheStore(): void
    {
        $this->assertSame(LoginResult::FAILED, $this->auth->attempt('', 'x', '1.2.3.4', 'UA')->status);
        $this->assertSame(LoginResult::FAILED, $this->auth->attempt('admin', '', '1.2.3.4', 'UA')->status);
        $this->assertSame([], $this->store->attempts);
    }

    public function testPasswordMatchesRosarioHashes(): void
    {
        $hash = self::rosarioHash('correct horse');

        $this->assertStringStartsWith('$6$', $hash);
        $this->assertTrue(Auth::passwordMatches($hash, 'correct horse'));
        $this->assertFalse(Auth::passwordMatches($hash, 'Correct horse'));
        $this->assertFalse(Auth::passwordMatches('', 'correct horse'));
        $this->assertFalse(Auth::passwordMatches($hash, ''));
    }

    public function testUnknownUsernameIsCheckedAgainstARealLookingHash(): void
    {
        // Same hash type and cost as real accounts, so an unknown name
        // takes as long as a wrong password.
        $this->assertMatchesRegularExpression('/^\$6\$[^$]+\$[.\/0-9A-Za-z]{86}$/', Auth::DUMMY_HASH);
        $this->assertSame(password_get_info(self::rosarioHash('x'))['algo'], password_get_info(Auth::DUMMY_HASH)['algo']);
        $this->assertFalse(Auth::passwordMatches(Auth::DUMMY_HASH, 'password'));
        $this->assertFalse(Auth::passwordMatches(Auth::DUMMY_HASH, ''));
    }

    public function testLearnerEnrolledAheadIsToldWhenTheyCanSignIn(): void
    {
        $this->store->upcoming['NEWBIE'] = [
            'id' => 60,
            'username' => 'newbie',
            'password' => self::rosarioHash('new-pass-1'),
            'first_name' => 'Fe',
            'syear' => 2027,
            'starts' => '2027-06-14',
            'starts_later' => true,
        ];

        $result = $this->auth->attempt('newbie', 'new-pass-1', '1.2.3.4', 'UA');
        $this->assertSame(LoginResult::NOT_YET, $result->status);
        $this->assertNull($result->user);
        $this->assertSame('Your enrollment starts on Mon, Jun 14, 2027. You can sign in from that day.', $result->message());
        $this->assertSame([], $this->store->failedUsernames, 'right password: not counted against the account');
        $this->assertSame([], $this->store->successes);

        // The start date has passed, but the school year hasn't been switched yet.
        $this->store->upcoming['NEWBIE']['starts_later'] = false;
        $this->assertSame(
            "Your enrollment for SY 2027–2028 isn't open for sign-in yet. Please contact the school office.",
            $this->auth->attempt('newbie', 'new-pass-1', '1.2.3.4', 'UA')->message()
        );

        // A wrong password gets the usual message, so it reveals nothing.
        $wrong = $this->auth->attempt('newbie', 'nope', '1.2.3.4', 'UA');
        $this->assertSame(LoginResult::FAILED, $wrong->status);
        $this->assertSame(['newbie'], $this->store->failedUsernames);
    }

    public function testEveryRefusalHasAMessage(): void
    {
        foreach ([LoginResult::FAILED, LoginResult::BLOCKED, LoginResult::INACTIVE] as $status) {
            $this->assertNotSame('', LoginResult::refused($status)->message());
        }
    }

    /**
     * @return array{id:int, username:string, password:string, profile:string, first_name:string}
     */
    private function staff(int $id, string $username, string $profile, string $firstName): array
    {
        return [
            'id' => $id,
            'username' => $username,
            'password' => self::rosarioHash('staff-pass'),
            'profile' => $profile,
            'first_name' => $firstName,
        ];
    }

    /** Same hash format as RosarioSIS encrypt_password() (functions/Password.php). */
    private static function rosarioHash(string $plain): string
    {
        return crypt($plain, '$6$' . mb_substr(sha1((string) random_int(999999999, 9999999999)), 0, 16));
    }
}
