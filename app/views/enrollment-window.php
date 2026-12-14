<?php
/**
 * Whether the public enrollment form is open today, for staff.
 *
 * @var array{school_year:string, kind?:string, opens:string, closes:string, classes_begin:?string, state:string}|null $window
 * @var bool $link Show a link to the dates page.
 */
use SmartCampus\App\Format;
use SmartCampus\App\TeacherPages;
use SmartCampus\App\View;

$datesUrl = TeacherPages::url('enrollment', ['view' => 'dates']);
?>
<?php if ($window === null) : ?>
    <div class="notice notice-closed">
        <p><strong>The online form is closed.</strong> No enrollment dates are set, so families can't apply online.</p>
        <?php if ($link) : ?>
            <p><a href="<?= View::e($datesUrl) ?>">Set enrollment dates</a></p>
        <?php endif; ?>
    </div>
<?php else : ?>
    <?php
    $year = 'SY ' . SmartCampusSchoolYearLabel($window['school_year']);
    $early = ($window['kind'] ?? 'enrollment') === 'early_registration';
    $for = ($early ? 'early registration for ' : '') . $year;
    [$class, $text] = match ($window['state']) {
        'open' => ['', '<strong>The online form is open</strong> for ' . View::e($for) . ' until ' . View::e(Format::date($window['closes'])) . '.'],
        'upcoming' => ['notice-upcoming', '<strong>The online form opens on ' . View::e(Format::date($window['opens'])) . '</strong> for ' . View::e($for) . '.'],
        default => ['notice-closed', '<strong>The online form is closed.</strong> Enrollment for ' . View::e($year) . ' ended on ' . View::e(Format::date($window['closes'])) . '. Add the next school year\'s dates to open it again.'],
    };
    ?>
    <div class="notice <?= $class ?>">
        <p><?= $text ?><?= $window['classes_begin'] && $window['state'] !== 'closed' && !$early ? ' Classes begin ' . View::e(Format::date($window['classes_begin'])) . '.' : '' ?></p>
        <?php if ($link) : ?>
            <p><a href="<?= View::e($datesUrl) ?>">Change enrollment dates</a></p>
        <?php endif; ?>
    </div>
<?php endif; ?>
