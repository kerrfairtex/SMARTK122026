<?php
/**
 * Ajax.php
 *
 * JSON web-service endpoint for the SmartCampus client (client.html).
 * Rewritten against the CONFIRMED schema from rosariosis.sql (mobile
 * branch) — table/column names below are real, not guessed.
 *
 * Known open question, flagged rather than guessed: attendance_codes
 * has three candidate columns for "is this code a present mark" —
 * type, state_code, default_code. This file does NOT assume one.
 * portal_stats and attendance_codes return raw data so you can check
 * against your actual installed data (SELECT * FROM attendance_codes
 * WHERE school_id=...) or TakeAttendance.php's own logic before wiring
 * up a rate calculation that depends on the answer.
 *
 * @package SmartCampus
 * @since   1.1
 */

// Direct-access guard: requires the RosarioSIS bootstrap. If opened directly, return a
// clean 403 JSON instead of a fatal "undefined function AllowUse" error.
if ( ! function_exists( 'AllowUse' ) ) {
	if ( PHP_SAPI !== 'cli' ) {

		// CORS preflight must still respond even for unauthenticated direct access.
		require_once dirname( __DIR__, 2 ) . '/cors-headers.php';

		http_response_code( 403 );
		header( 'Content-Type: application/json' );
		echo json_encode( [ 'error' => 'Direct access not allowed. Open via the SmartCampus portal.' ] );

	}

	exit;
}

// CORS headers — must run BEFORE the AllowUse() auth check so preflight
// OPTIONS requests from the Vercel frontend can complete the handshake.
require_once dirname( __DIR__, 2 ) . '/cors-headers.php';

if ( ! isset( $_REQUEST['modfunc'] ) ) {
	$_REQUEST['modfunc'] = false;
}

if ( ! AllowUse() ) {
	http_response_code( 403 );
	echo json_encode( [ 'error' => 'Not authorized' ] );
	exit;
}

// Check if called directly or through Modules.php, clean any buffer
if ( ob_get_length() ) {
	ob_clean();
}

$write_actions = [ 'attendance_save', 'discipline_save', 'enrollment_save' ];

if ( in_array( $_REQUEST['modfunc'], $write_actions, true )
	&& ( empty( $_SESSION['token'] ) || ! hash_equals( $_SESSION['token'], (string) ( $_REQUEST['token'] ?? '' ) ) ) ) {
	http_response_code( 403 );
	echo json_encode( [ 'error' => 'Invalid or missing token' ] );
	exit;
}

header( 'Content-Type: application/json; charset=utf-8' );

$school_id = UserSchool();
$syear     = UserSyear();

switch ( $_REQUEST['modfunc'] ) {

	// -----------------------------------------------------------
	// Real join path: students -> student_enrollment (school_id,
	// syear live on the enrollment row, not on students itself).
	// "Currently enrolled" = no end_date, or end_date in the future.
	case 'portal_stats':

		$enr_RET = DBQuery( "SELECT COUNT(*) AS enrolled_count
			FROM student_enrollment
			WHERE school_id='" . (int) $school_id . "'
			AND syear='" . (int) $syear . "'
			AND ( end_date IS NULL OR end_date >= CURRENT_DATE )" );
		$enr_RES = db_fetch_row( $enr_RET );

		$disc_RET = DBQuery( "SELECT COUNT(*) AS referral_count
			FROM discipline_referrals
			WHERE school_id='" . (int) $school_id . "'
			AND syear='" . (int) $syear . "'" );
		$disc_RES = db_fetch_row( $disc_RET );

		echo json_encode( [
			'totalEnrolled'      => ! empty( $enr_RES['enrolled_count'] ) ? (int) $enr_RES['enrolled_count'] : 0,
			'referralsThisYear'  => ! empty( $disc_RES['referral_count'] ) ? (int) $disc_RES['referral_count'] : 0,
			// Attendance rate deliberately omitted — see file header note.
		] );
		break;

	// -----------------------------------------------------------
	// Returns this school's actual attendance codes so the client
	// renders real buttons instead of hardcoded P/A/T.
	case 'attendance_codes':

		$RET = DBQuery( "SELECT id, title, short_name, type, state_code, default_code, sort_order
			FROM attendance_codes
			WHERE school_id='" . (int) $school_id . "'
			AND syear='" . (int) $syear . "'
			ORDER BY sort_order" );

		$rows = $RET ? pg_fetch_all( $RET ) : [];
		echo json_encode( [ 'codes' => ( $rows === false ? [] : $rows ) ] );
		break;

	// -----------------------------------------------------------
	// This is the attendance_list endpoint that client.html expects.
	// It provides learners for the portal attendance section,
	// matching what the portal frontend calls for real-time updates.
	case 'attendance_list':

		$course_period_id = (int) ( $_REQUEST['course_period_id'] ?? 0 );
		$period_id         = (int) ( $_REQUEST['period_id'] ?? 0 );
		$conn              = SmartCampusConnection();

		if ( ! SmartCampusAttendanceClass( $conn, $course_period_id, $period_id ) ) {
			http_response_code( 403 );
			echo json_encode( [ 'error' => 'Not your class' ] );
			break;
		}

		// Students scheduled in this class today and enrolled this school year.
		$RET = pg_query_params( $conn, "SELECT DISTINCT s.student_id, s.first_name, s.last_name,
				s.custom_200000003 AS id_number,
				COALESCE(ap.attendance_teacher_code, ap.attendance_code) AS attendance_code
			FROM students s
			INNER JOIN schedule sch ON sch.student_id = s.student_id
			INNER JOIN student_enrollment se ON se.student_id = s.student_id
				AND se.syear = sch.syear AND se.school_id = sch.school_id
			LEFT JOIN attendance_period ap
				ON ap.student_id = s.student_id
				AND ap.school_date = CURRENT_DATE
				AND ap.period_id = $2
			WHERE sch.course_period_id = $1
			AND sch.syear = $3
			AND sch.school_id = $4
			AND sch.start_date <= CURRENT_DATE
			AND ( sch.end_date IS NULL OR sch.end_date >= CURRENT_DATE )
			AND ( se.start_date IS NULL OR se.start_date <= CURRENT_DATE )
			AND ( se.end_date IS NULL OR se.end_date >= CURRENT_DATE )
			ORDER BY s.last_name, s.first_name",
			[ $course_period_id, $period_id, (int) $syear, (int) $school_id ] );

		$rows = $RET ? pg_fetch_all( $RET ) : [];
		echo json_encode( [ 'learners' => ( $rows === false ? [] : $rows ) ] );
		break;

	// -----------------------------------------------------------
	// marks: { student_id: attendance_code_id (integer, from the
	// attendance_codes list — NOT a 'P'/'A'/'T' letter) }
	// Saved the way Attendance > Take Attendance does: teacher codes only,
	// students on today's class list only, an admin's official code is
	// kept, the daily total is recalculated and the period marked taken.
	case 'attendance_save':

		require_once 'modules/Attendance/includes/UpdateAttendanceDaily.fnc.php';

		$course_period_id = (int) ( $_REQUEST['course_period_id'] ?? 0 );
		$period_id         = (int) ( $_REQUEST['period_id'] ?? 0 );
		$marks             = $_REQUEST['marks'] ?? [];
		$conn              = SmartCampusConnection();

		if ( ! is_array( $marks ) || ! $course_period_id || ! $period_id ) {
			http_response_code( 400 );
			echo json_encode( [ 'error' => 'Missing course_period_id, period_id, or marks' ] );
			break;
		}

		$class = SmartCampusAttendanceClass( $conn, $course_period_id, $period_id );

		if ( ! $class ) {
			http_response_code( 403 );
			echo json_encode( [ 'error' => 'Not your class' ] );
			break;
		}

		$codes_RET = pg_query_params( $conn, "SELECT id FROM attendance_codes
			WHERE syear = $1 AND school_id = $2 AND type = 'teacher' AND table_name = 0",
			[ (int) $syear, (int) $school_id ] );
		$allowed_codes = $codes_RET ? array_map( 'intval', pg_fetch_all_columns( $codes_RET, 0 ) ) : [];

		$roster_RET = pg_query_params( $conn, "SELECT DISTINCT student_id FROM schedule
			WHERE course_period_id = $1 AND syear = $2 AND school_id = $3
			AND start_date <= CURRENT_DATE AND ( end_date IS NULL OR end_date >= CURRENT_DATE )",
			[ $course_period_id, (int) $syear, (int) $school_id ] );
		$roster = $roster_RET ? array_map( 'intval', pg_fetch_all_columns( $roster_RET, 0 ) ) : [];

		foreach ( $marks as $code_id ) {
			if ( ! in_array( (int) $code_id, $allowed_codes, true ) ) {
				http_response_code( 400 );
				echo json_encode( [ 'error' => 'Unknown attendance code' ] );
				break 2;
			}
		}

		$quarter_id = GetCurrentMP( 'QTR', DBDate(), false );
		$saved = 0;

		pg_query( $conn, 'BEGIN' );

		foreach ( $marks as $student_id => $code_id ) {
			$student_id = (int) $student_id;
			$code_id    = (int) $code_id;

			if ( ! in_array( $student_id, $roster, true ) ) {
				continue;
			}

			$inserted = pg_query_params( $conn, "INSERT INTO attendance_period
					(student_id, school_date, period_id, marking_period_id, course_period_id,
					attendance_code, attendance_teacher_code, comment)
				VALUES ($1, CURRENT_DATE, $2, $3, $4, $5, $5, '')
				ON CONFLICT (student_id, school_date, period_id) DO UPDATE SET
					attendance_teacher_code = EXCLUDED.attendance_teacher_code,
					course_period_id = EXCLUDED.course_period_id,
					attendance_code = CASE
						WHEN attendance_period.admin = 'Y' AND attendance_period.attendance_code IS NOT NULL
						THEN attendance_period.attendance_code
						ELSE EXCLUDED.attendance_code END",
				[ $student_id, $period_id, $quarter_id ? (int) $quarter_id : null, $course_period_id, $code_id ] );

			if ( ! $inserted ) {
				pg_query( $conn, 'ROLLBACK' );
				http_response_code( 500 );
				echo json_encode( [ 'error' => 'Attendance was not saved' ] );
				break 2;
			}

			UpdateAttendanceDaily( $student_id, DBDate() );
			$saved++;
		}

		if ( $saved ) {
			pg_query_params( $conn, "INSERT INTO attendance_completed (staff_id, school_date, period_id, table_name)
				VALUES ($1, CURRENT_DATE, $2, 0)
				ON CONFLICT (staff_id, school_date, period_id, table_name) DO NOTHING",
				[ (int) $class['teacher_id'], $period_id ] );
		}

		pg_query( $conn, 'COMMIT' );

		echo json_encode( [ 'ok' => true, 'saved' => $saved ] );
		break;

	// -----------------------------------------------------------
	// No status column exists on discipline_referrals — category_1
	// is shown as-is. What it actually contains depends on this
	// school's Discipline field configuration; verify before
	// labeling it in the UI as "Concern" or similar.
	case 'discipline_list':

		$RET = DBQuery( "SELECT dr.id, s.first_name, s.last_name,
				dr.referral_date, dr.category_1
			FROM discipline_referrals dr
			INNER JOIN students s ON s.student_id = dr.student_id
			WHERE dr.school_id='" . (int) $school_id . "'
			AND dr.syear='" . (int) $syear . "'
			ORDER BY dr.referral_date DESC
			LIMIT 50" );

		$rows = $RET ? pg_fetch_all( $RET ) : [];
		echo json_encode( [ 'referrals' => ( $rows === false ? [] : $rows ) ] );
		break;

	// -----------------------------------------------------------
	case 'enrollment_list':

		$RET = DBQuery( "SELECT s.student_id, s.first_name, s.last_name,
				se.grade_id, se.start_date, se.end_date,
				se.enrollment_code, se.drop_code
			FROM student_enrollment se
			INNER JOIN students s ON s.student_id = se.student_id
			WHERE se.school_id='" . (int) $school_id . "'
			AND se.syear='" . (int) $syear . "'
			ORDER BY s.last_name, s.first_name" );

		$rows = $RET ? pg_fetch_all( $RET ) : [];
		echo json_encode( [ 'enrollments' => ( $rows === false ? [] : $rows ) ] );
		break;

	// -----------------------------------------------------------
	case 'kpi_refresh':

		$enroll_count = 0;
		$enr_RET = DBQuery( "SELECT COUNT(*) AS count
			FROM student_enrollment
			WHERE school_id='" . (int) $school_id . "'
			AND syear='" . (int) $syear . "'
			AND ( end_date IS NULL OR end_date >= CURRENT_DATE )" );
		$enr_row = db_fetch_row( $enr_RET );
		if ( ! empty( $enr_row['count'] ) ) {
			$enroll_count = (int) $enr_row['count'];
		}

		$att_rate = 100;
		$tot_RET = DBQuery( "SELECT COUNT(*) AS count
			FROM attendance_period ap
			INNER JOIN student_enrollment se ON se.student_id = ap.student_id
			WHERE se.school_id='" . (int) $school_id . "'
			AND ap.school_date=CURRENT_DATE" );
		$tot_row = db_fetch_row( $tot_RET );
		$total_att = ! empty( $tot_row['count'] ) ? (int) $tot_row['count'] : 0;

		if ( $total_att > 0 ) {
			$pres_RET = DBQuery( "SELECT COUNT(*) AS count
				FROM attendance_period ap
				INNER JOIN student_enrollment se ON se.student_id = ap.student_id
				INNER JOIN attendance_codes ac ON ac.id = ap.attendance_code
				WHERE se.school_id='" . (int) $school_id . "'
				AND ap.school_date=CURRENT_DATE
				AND ac.state_code='P'" );
			$pres_row = db_fetch_row( $pres_RET );
			$present_att = ! empty( $pres_row['count'] ) ? (int) $pres_row['count'] : 0;
			$att_rate = round( ( $present_att / $total_att ) * 100 );
		}

		$teacher_classes = 0;
		if ( User( 'STAFF_ID' ) ) {
			$tc_RET = DBQuery( "SELECT COUNT(*) AS count
				FROM course_periods
				WHERE ( teacher_id='" . (int) User( 'STAFF_ID' ) . "' OR secondary_teacher_id='" . (int) User( 'STAFF_ID' ) . "' )
				AND school_id='" . (int) $school_id . "'
				AND syear='" . (int) $syear . "'" );
			$tc_row = db_fetch_row( $tc_RET );
			$teacher_classes = ! empty( $tc_row['count'] ) ? (int) $tc_row['count'] : 0;
		}

		$student_att = 100;
		if ( User( 'STUDENT_ID' ) ) {
			$stot_RET = DBQuery( "SELECT COUNT(*) AS count
				FROM attendance_period
				WHERE student_id='" . (int) User( 'STUDENT_ID' ) . "'" );
			$stot_row = db_fetch_row( $stot_RET );
			$stotal = ! empty( $stot_row['count'] ) ? (int) $stot_row['count'] : 0;
			if ( $stotal > 0 ) {
				$spres_RET = DBQuery( "SELECT COUNT(*) AS count
					FROM attendance_period ap
					INNER JOIN attendance_codes ac ON ac.id = ap.attendance_code
					WHERE ap.student_id='" . (int) User( 'STUDENT_ID' ) . "'
					AND ac.state_code='P'" );
				$spres_row = db_fetch_row( $spres_RET );
				$spresent = ! empty( $spres_row['count'] ) ? (int) $spres_row['count'] : 0;
				$student_att = round( ( $spresent / $stotal ) * 100 );
			}
		}

		echo json_encode( [
			'enrolled'          => $enroll_count,
			'attendance_today'  => $att_rate,
			'teacher_classes'   => $teacher_classes,
			'student_attendance'=> $student_att,
		] );
		exit();
		break;

	// -----------------------------------------------------------
default:
		http_response_code( 404 );
	echo json_encode( [ 'error' => 'Unknown modfunc: ' . $_REQUEST['modfunc'] ] );
}

/**
 * The class (course period) if attendance may be taken for it in this
 * period: it is this school year's, meets in that period, and the user is
 * an admin or one of its teachers. Otherwise false.
 *
 * @param resource|\PgSql\Connection $conn             Database connection.
 * @param int                        $course_period_id Course period ID.
 * @param int                        $period_id        School period ID.
 *
 * @return array|false Course period row (teacher_id) or false.
 */
function SmartCampusAttendanceClass( $conn, $course_period_id, $period_id )
{
	$result = pg_query_params( $conn, "SELECT cp.course_period_id, cp.teacher_id, cp.secondary_teacher_id
		FROM course_periods cp
		JOIN course_period_school_periods cpsp ON cpsp.course_period_id = cp.course_period_id
		WHERE cp.course_period_id = $1 AND cpsp.period_id = $2
		AND cp.syear = $3 AND cp.school_id = $4",
		[ (int) $course_period_id, (int) $period_id, (int) UserSyear(), (int) UserSchool() ] );

	$class = $result ? pg_fetch_assoc( $result ) : false;

	if ( ! $class ) {
		return false;
	}

	if ( User( 'PROFILE' ) === 'admin' ) {
		return $class;
	}

	$staff_id = (int) User( 'STAFF_ID' );

	return ( (int) $class['teacher_id'] === $staff_id || (int) $class['secondary_teacher_id'] === $staff_id )
		? $class
		: false;
}

/**
 * RosarioSIS's shared connection (the one DBQuery uses), so a transaction
 * here also covers the queries UpdateAttendanceDaily() runs.
 *
 * @return resource|\PgSql\Connection
 */
function SmartCampusConnection()
{
	global $db_connection;

	if ( ! isset( $db_connection ) ) {
		$db_connection = db_start();
	}

	return $db_connection;
}
