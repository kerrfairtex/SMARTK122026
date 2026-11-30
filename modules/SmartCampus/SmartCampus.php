<?php
/**
 * SmartCampus.php
 *
 * Main entry point for the SmartCampus module.
 * Reached as: index.php?modname=SmartCampus/SmartCampus.php&modfunc=portal
 *
 * @package SmartCampus
 * @since   1.0
 */

// Direct-access guard: this file requires the RosarioSIS bootstrap (functions such as
// AllowUse() are loaded by Warehouse.php/Modules.php). If opened directly (e.g. a
// bookmarked raw URL), route to the proper in-app entry instead of fatalling.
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

        case 'portal':
        default:

                $enrolled_RET = DBQuery( "SELECT COUNT(*) AS student_count
                        FROM student_enrollment
                        WHERE school_id='" . (int) $school_id . "'
                        AND syear='" . (int) $syear . "'
                        AND ( end_date IS NULL OR end_date >= CURRENT_DATE )" );

                $enrolled_RES = db_fetch_row( $enrolled_RET );

                $total_enrolled = ! empty( $enrolled_RES['student_count'] )
                        ? (int) $enrolled_RES['student_count']
                        : 0;

                // TODO: course_period_id / period_id should come from the logged-in
                // teacher's current course period (core RosarioSIS exposes this via
                // UserCoursePeriod() in teacher context — verify it returns a real
                // value here before trusting it further).
                $course_period_id = (int) UserCoursePeriod();
                $period_id         = (int) ( $_REQUEST['period_id'] ?? 0 );

                // Page settings for the SmartCampus scripts, as data (not an inline
                // <script>) so the page passes the Content Security Policy.
                ?>
                <div id="smartcampus-boot" hidden data-boot="<?php echo AttrEscape( json_encode( [
                        'schoolId' => (int) $school_id,
                        'syear' => (int) $syear,
                        'totalEnrolled' => (int) $total_enrolled,
                        'coursePeriodId' => $course_period_id,
                        'periodId' => $period_id,
                        'ajaxUrl' => 'Modules.php?modname=SmartCampus/Ajax.php',
                        'token' => $_SESSION['token'],
                ] ) ); ?>"></div>
                <?php
                include 'includes/PortalShell.inc.php';

                break;
}
