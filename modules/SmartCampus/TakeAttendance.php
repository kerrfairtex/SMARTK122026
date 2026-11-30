<?php
/**
 * TakeAttendance.php — standalone attendance screen.
 * Uses Ajax.php: attendance_codes, attendance_list, attendance_save.
 *
 * @package SmartCampus
 * @since   1.2
 */

// Direct-access guard: this file requires the RosarioSIS bootstrap. If opened directly,
// route to the proper in-app entry instead of fatalling.
if ( ! function_exists( 'AllowUse' ) ) {
	if ( PHP_SAPI !== 'cli' ) {
		$modfunc = isset( $_REQUEST['modfunc'] ) && $_REQUEST['modfunc'] !== '' ? '&modfunc=' . urlencode( (string) $_REQUEST['modfunc'] ) : '';
		header( 'Location: ../Modules.php?modname=SmartCampus/' . basename( __FILE__ ) . $modfunc );
	}
	exit;
}

if ( ! isset( $_REQUEST['modfunc'] ) ) {
        $_REQUEST['modfunc'] = false;
}

if ( ! AllowUse() ) {
        exit;
}

$school_id = UserSchool();
$syear     = UserSyear();

switch ( $_REQUEST['modfunc'] ) {

        case 'list':
        default:

                // Same open TODO as SmartCampus.php: verify UserCoursePeriod()
                // returns a real value in this context before trusting it.
                $course_period_id = (int) UserCoursePeriod();
                $period_id         = (int) ( $_REQUEST['period_id'] ?? 0 );

                // Page settings for the SmartCampus scripts, as data (not an inline
                // <script>) so the page passes the Content Security Policy.
                ?>
                <div id="smartcampus-boot" hidden data-boot="<?php echo AttrEscape( json_encode( [
                        'schoolId' => (int) $school_id,
                        'syear' => (int) $syear,
                        'coursePeriodId' => $course_period_id,
                        'periodId' => $period_id,
                        'ajaxUrl' => 'Modules.php?modname=SmartCampus/Ajax.php',
                        'token' => $_SESSION['token'],
                ] ) ); ?>"></div>
                <?php
                include 'includes/AttendanceShell.inc.php';

                break;
}
