<?php
/**
 * SmartCampus enrollment helpers, shared by the staff dashboard API.
 *
 * Turns an approved online application into a real RosarioSIS student
 * (students + student_enrollment rows) so the learner shows up in every
 * student list, attendance roll and report, and lists enrolled students
 * for the dashboard "Students" view.
 *
 * All queries use pg_query_params. Errors are thrown as RuntimeException
 * with an HTTP-style code (400/404/409/500) and a message safe to show staff.
 *
 * @package SmartCampus
 */

require_once __DIR__ . '/SmartCampusSchoolSetup.fnc.php';

/**
 * Current school and school year for the logged-in staff session.
 *
 * @param resource|\PgSql\Connection $conn
 * @return array{school_id:int, syear:int}
 */
function SmartCampusSchoolContext( $conn ): array
{
	$syear = (int) ( $_SESSION['UserSyear'] ?? 0 );

	if ( ! $syear )
	{
		$syear = (int) ( getenv( 'DEFAULT_SYEAR' ) ?: date( 'Y' ) );
	}

	$school_id = (int) ( $_SESSION['UserSchool'] ?? 0 );

	if ( ! $school_id )
	{
		$result = pg_query_params(
			$conn,
			'SELECT id FROM schools WHERE syear = $1 ORDER BY id LIMIT 1',
			[ $syear ]
		);
		$row = $result ? pg_fetch_assoc( $result ) : false;
		$school_id = $row ? (int) $row['id'] : 0;
	}

	if ( ! $school_id )
	{
		throw new RuntimeException( 'No school is configured for school year ' . $syear . '.', 500 );
	}

	return [ 'school_id' => $school_id, 'syear' => $syear ];
}

/**
 * The school and year an application enrolls into: its own school year
 * when that is later than the current one (it must have been started in
 * School Year & Quarters), else the current year.
 *
 * @param array $app school_year ("2027-2028")
 * @return array{school_id:int, syear:int}
 */
function SmartCampusApplicationContext( $conn, array $app ): array
{
	$context = SmartCampusSchoolContext( $conn );

	if ( ! preg_match( '/^(\d{4})-\d{4}$/', (string) ( $app['school_year'] ?? '' ), $m ) || (int) $m[1] <= $context['syear'] )
	{
		return $context;
	}

	$result = pg_query_params( $conn, 'SELECT 1 FROM schools WHERE id = $1 AND syear = $2', [ $context['school_id'], (int) $m[1] ] );

	if ( ! $result || ! pg_num_rows( $result ) )
	{
		throw new RuntimeException(
			'This application is for school year ' . $app['school_year'] . ', which has not been started yet. Start it in School Year & Quarters first.',
			409
		);
	}

	return [ 'school_id' => $context['school_id'], 'syear' => (int) $m[1] ];
}

/**
 * Map an application's free-text grade ("Grade 7", "7", "07", "Kinder")
 * to a school_gradelevels id for the given school.
 *
 * @return int|null Null when no grade level matches.
 */
function SmartCampusResolveGradeId( $conn, string $grade_level, int $school_id )
{
	$grade_level = trim( $grade_level );

	if ( $grade_level === '' )
	{
		return null;
	}

	$digits = preg_match( '/(\d{1,2})/', $grade_level, $m ) ? (string) (int) $m[1] : '';
	$is_kinder = stripos( $grade_level, 'kinder' ) !== false ? 't' : 'f';

	// Exact title/short name first, then number-based forms, then Kinder.
	$sql = "SELECT id FROM school_gradelevels
		WHERE school_id = $1
		AND (
			LOWER(title) = LOWER($2)
			OR LOWER(short_name) = LOWER($2)
			OR ( $3 <> '' AND (
				short_name IN ( $3, LPAD($3, 2, '0') )
				OR title ~* ( '^(grade\\s*)?0?' || $3 || '(st|nd|rd|th)?(\\s*grade)?$' )
			) )
			OR ( $4::boolean AND ( UPPER(short_name) IN ('K', 'KG') OR title ILIKE '%kinder%' ) )
		)
		ORDER BY
			CASE WHEN LOWER(title) = LOWER($2) OR LOWER(short_name) = LOWER($2) THEN 0 ELSE 1 END,
			sort_order, id
		LIMIT 1";

	$result = pg_query_params( $conn, $sql, [ $school_id, $grade_level, $digits, $is_kinder ] );
	$row = $result ? pg_fetch_assoc( $result ) : false;

	return $row ? (int) $row['id'] : null;
}

/**
 * Build a unique login name (first initial + last name) across students and staff.
 */
function SmartCampusUniqueUsername( $conn, string $first_name, string $last_name ): string
{
	$ascii = static function ( string $s ): string {
		$s = function_exists( 'iconv' ) ? (string) @iconv( 'UTF-8', 'ASCII//TRANSLIT', $s ) : $s;
		return strtolower( preg_replace( '/[^A-Za-z0-9]/', '', $s ) );
	};

	$base = substr( $ascii( $first_name ), 0, 1 ) . $ascii( $last_name );
	$base = substr( $base !== '' ? $base : 'student', 0, 90 );

	for ( $n = 0; $n < 1000; $n++ )
	{
		$candidate = $n === 0 ? $base : $base . $n;

		$result = pg_query_params(
			$conn,
			'SELECT 1 FROM students WHERE LOWER(username) = $1
			UNION ALL
			SELECT 1 FROM staff WHERE LOWER(username) = $1
			LIMIT 1',
			[ $candidate ]
		);

		if ( $result && pg_num_rows( $result ) === 0 )
		{
			return $candidate;
		}
	}

	throw new RuntimeException( 'Could not generate a unique username.', 500 );
}

/**
 * Split the application's name into first/last/middle/suffix.
 *
 * Prefers the structured columns (migration 006); falls back to splitting
 * learner_name as "First Rest-of-name".
 */
function SmartCampusApplicationNames( array $app ): array
{
	$first = trim( (string) ( $app['first_name'] ?? '' ) );
	$last = trim( (string) ( $app['last_name'] ?? '' ) );

	if ( $first === '' && $last === '' )
	{
		$parts = preg_split( '/\s+/', trim( (string) ( $app['learner_name'] ?? '' ) ), 2 );
		$first = $parts[0] ?? '';
		$last = $parts[1] ?? '';
	}

	// Column limits from the students table.
	return [
		'first_name' => mb_substr( $first, 0, 50 ),
		'last_name' => mb_substr( $last, 0, 50 ),
		'middle_name' => mb_substr( trim( (string) ( $app['middle_name'] ?? '' ) ), 0, 50 ),
		'name_suffix' => mb_substr( trim( (string) ( $app['name_suffix'] ?? '' ) ), 0, 3 ),
	];
}

/**
 * Student table columns for LRN, Gender and Birthdate in this install.
 *
 * LRN is the "LRN" General Info field (migration 007); Gender and Birthdate
 * are RosarioSIS default fields. A key is null when the column is missing.
 *
 * @return array{lrn: ?string, gender: ?string, birthdate: ?string}
 */
function SmartCampusStudentFieldColumns( $conn ): array
{
	static $columns = null;

	if ( $columns !== null )
	{
		return $columns;
	}

	$columns = [ 'lrn' => null, 'gender' => null, 'birthdate' => null ];

	$result = pg_query(
		$conn,
		"SELECT 'custom_' || id AS col FROM custom_fields
		WHERE title = 'LRN' AND category_id = 1 ORDER BY id LIMIT 1"
	);
	$lrn = $result ? pg_fetch_result( $result, 0, 0 ) : false;

	$wanted = array_filter( [ $lrn ?: null, 'custom_200000000', 'custom_200000004' ] );

	$result = pg_query_params(
		$conn,
		"SELECT column_name FROM information_schema.columns
		WHERE table_schema = current_schema() AND table_name = 'students'
		AND column_name = ANY ($1::text[])",
		[ '{' . implode( ',', $wanted ) . '}' ]
	);

	$existing = $result ? pg_fetch_all_columns( $result, 0 ) : [];

	if ( $lrn && in_array( $lrn, $existing, true ) )
	{
		$columns['lrn'] = $lrn;
	}

	if ( in_array( 'custom_200000000', $existing, true ) )
	{
		$columns['gender'] = 'custom_200000000';
	}

	if ( in_array( 'custom_200000004', $existing, true ) )
	{
		$columns['birthdate'] = 'custom_200000004';
	}

	return $columns;
}

/**
 * Copy LRN, sex and birth date from the application onto the student.
 * Column names come from SmartCampusStudentFieldColumns(), never from input.
 */
function SmartCampusCopyStudentFields( $conn, int $student_id, array $app ): void
{
	$columns = SmartCampusStudentFieldColumns( $conn );
	$values = [
		'lrn' => preg_match( '/^\d{12}$/', (string) ( $app['learner_ref_no'] ?? '' ) ) ? $app['learner_ref_no'] : null,
		'gender' => in_array( $app['sex'] ?? '', [ 'Male', 'Female' ], true ) ? $app['sex'] : null,
		'birthdate' => ! empty( $app['birth_date'] ) ? $app['birth_date'] : null,
	];

	$sets = [];
	$params = [ $student_id ];

	foreach ( $values as $key => $value )
	{
		if ( $columns[ $key ] && $value !== null )
		{
			$params[] = $value;
			$sets[] = pg_escape_identifier( $conn, $columns[ $key ] ) . ' = $' . count( $params );
		}
	}

	if ( ! $sets )
	{
		return;
	}

	$ok = pg_query_params(
		$conn,
		'UPDATE students SET ' . implode( ', ', $sets ) . ' WHERE student_id = $1',
		$params
	);

	if ( ! $ok )
	{
		throw new RuntimeException( 'Could not save the learner details.', 500 );
	}
}

/**
 * Insert one address row; returns its id, or 0 when the text is empty.
 */
function SmartCampusInsertAddress( $conn, string $address, string $phone = '' ): int
{
	$address = trim( $address );

	if ( $address === '' )
	{
		return 0;
	}

	$result = pg_query_params(
		$conn,
		'INSERT INTO address (address, phone) VALUES ($1, NULLIF($2, \'\')) RETURNING address_id',
		[ $address, mb_substr( trim( $phone ), 0, 30 ) ]
	);

	if ( ! $result )
	{
		throw new RuntimeException( 'Could not save the address.', 500 );
	}

	return (int) pg_fetch_result( $result, 0, 0 );
}

/**
 * Copy the learner's address and the guardian from the application into
 * RosarioSIS Addresses & Contacts, so staff see them on the student record.
 */
function SmartCampusCopyContacts( $conn, int $student_id, array $app ): void
{
	$phone = (string) ( $app['parent_contact'] ?? '' );
	$home_id = SmartCampusInsertAddress( $conn, (string) ( $app['address'] ?? '' ), $phone );

	if ( $home_id )
	{
		$ok = pg_query_params(
			$conn,
			"INSERT INTO students_join_address
				(student_id, address_id, residence, mailing, primary_residence, legal_residence)
			VALUES ($1, $2, 'Y', 'Y', 'Y', 'Y')",
			[ $student_id, $home_id ]
		);

		if ( ! $ok )
		{
			throw new RuntimeException( 'Could not link the address.', 500 );
		}
	}

	$guardian = trim( preg_replace( '/\s+/', ' ', (string) ( $app['parent_name'] ?? '' ) ) );

	if ( $guardian === '' )
	{
		return;
	}

	// Guardian lives at their own address if given, else with the learner.
	$parent_address = trim( (string) ( $app['parent_address'] ?? '' ) );
	$guardian_address_id = $parent_address !== '' && $parent_address !== trim( (string) ( $app['address'] ?? '' ) ) ?
		SmartCampusInsertAddress( $conn, $parent_address, $phone ) :
		$home_id;

	$parts = explode( ' ', $guardian, 2 );

	$result = pg_query_params(
		$conn,
		'INSERT INTO people (first_name, last_name) VALUES ($1, $2) RETURNING person_id',
		[ mb_substr( $parts[0], 0, 50 ), mb_substr( $parts[1] ?? '', 0, 50 ) ]
	);
	$person_id = $result ? (int) pg_fetch_result( $result, 0, 0 ) : 0;

	if ( ! $person_id )
	{
		throw new RuntimeException( 'Could not save the guardian.', 500 );
	}

	$relation = trim( (string) ( $app['parent_relationship'] ?? '' ) );

	$ok = pg_query_params(
		$conn,
		"INSERT INTO students_join_people
			(student_id, person_id, address_id, custody, emergency, student_relation)
		VALUES ($1, $2, NULLIF($3, 0), 'Y', 'Y', $4)",
		[ $student_id, $person_id, $guardian_address_id, mb_substr( $relation !== '' ? $relation : 'Guardian', 0, 100 ) ]
	);

	if ( ! $ok )
	{
		throw new RuntimeException( 'Could not link the guardian.', 500 );
	}

	$details = [
		'Phone' => (string) ( $app['parent_contact'] ?? '' ),
		'Email' => (string) ( $app['parent_email'] ?? '' ),
	];

	foreach ( $details as $title => $value )
	{
		$value = trim( $value );

		if ( $value === '' )
		{
			continue;
		}

		$ok = pg_query_params(
			$conn,
			'INSERT INTO people_join_contacts (person_id, title, value) VALUES ($1, $2, $3)',
			[ $person_id, $title, mb_substr( $value, 0, 100 ) ]
		);

		if ( ! $ok )
		{
			throw new RuntimeException( 'Could not save the guardian contact details.', 500 );
		}
	}
}

/**
 * Enroll an approved application as a RosarioSIS student, atomically.
 * Also repairs applications marked 'enrolled' that have no student yet.
 *
 * @return array{student_id:int, username:?string, password:?string, name:string, section:?string}
 *         The plain temporary password is returned once so staff can hand it over;
 *         username and password are null for an existing learner.
 *
 * @param string|null $section_name A section of the grade; null for the smallest.
 * @param int|null $existing_student_id Enroll this existing learner (continuing or
 *        returning) instead of creating a new record and sign-in.
 * @param int|null $enrolled_by Staff id recorded as having enrolled the learner.
 */
function SmartCampusEnrollApplication( $conn, int $application_id, ?string $section_name = null, ?int $existing_student_id = null, ?int $enrolled_by = null ): array
{
	pg_query( $conn, 'BEGIN' );

	try
	{
		$result = pg_query_params(
			$conn,
			'SELECT id, status, student_id, learner_name, first_name, middle_name,
				last_name, name_suffix, grade_level, address, parent_name,
				parent_relationship, parent_contact, parent_address, parent_email,
				learner_ref_no, sex, birth_date, school_year
			FROM enrollment_applications WHERE id = $1 FOR UPDATE',
			[ $application_id ]
		);
		$app = $result ? pg_fetch_assoc( $result ) : false;

		if ( ! $app )
		{
			throw new RuntimeException( 'Application not found.', 404 );
		}

		if ( ! empty( $app['student_id'] ) )
		{
			throw new RuntimeException( 'This application is already enrolled.', 409 );
		}

		// 'enrolled' without a student_id comes from the old "Mark Enrolled"
		// button, which never created the student: allow repairing it.
		if ( $app['status'] !== 'approved' && $app['status'] !== 'enrolled' )
		{
			throw new RuntimeException( 'Approve the application before enrolling.', 409 );
		}

		$context = SmartCampusApplicationContext( $conn, $app );
		$names = SmartCampusApplicationNames( $app );

		if ( $names['first_name'] === '' || $names['last_name'] === '' )
		{
			throw new RuntimeException( 'The learner needs both a first and last name before enrolling.', 400 );
		}

		$grade_id = SmartCampusResolveGradeId( $conn, (string) $app['grade_level'], $context['school_id'] );

		if ( $grade_id === null )
		{
			throw new RuntimeException(
				'Grade "' . $app['grade_level'] . '" does not match any grade level in School Setup.',
				400
			);
		}

		if ( $section_name !== null
			&& ! in_array( $section_name, array_column( SmartCampusGradeSections( $conn, $context, $grade_id ), 'name' ), true ) )
		{
			throw new RuntimeException( 'Section "' . $section_name . '" is not a section of ' . $app['grade_level'] . '.', 400 );
		}

		$username = null;
		$password = null;

		if ( $existing_student_id !== null )
		{
			$student_id = SmartCampusCheckExistingLearner( $conn, $context, $existing_student_id );
		}
		else
		{
			$username = SmartCampusUniqueUsername( $conn, $names['first_name'], $names['last_name'] );
			$password = substr( str_replace( [ '+', '/', '=' ], '', base64_encode( random_bytes( 12 ) ) ), 0, 10 );
			$hash = function_exists( 'encrypt_password' ) ?
				encrypt_password( $password ) :
				password_hash( $password, PASSWORD_DEFAULT );

			$result = pg_query_params(
				$conn,
				'INSERT INTO students (first_name, last_name, middle_name, name_suffix, username, password)
				VALUES ($1, $2, NULLIF($3, \'\'), NULLIF($4, \'\'), $5, $6)
				RETURNING student_id',
				[
					$names['first_name'],
					$names['last_name'],
					$names['middle_name'],
					$names['name_suffix'],
					$username,
					$hash,
				]
			);
			$student_id = $result ? (int) pg_fetch_result( $result, 0, 0 ) : 0;

			if ( ! $student_id )
			{
				throw new RuntimeException( 'Could not create the student record.', 500 );
			}
		}

		// Default "Add" enrollment code and attendance calendar keep the student
		// visible in lists and attendance for the school year. A learner enrolled
		// ahead for next year starts on its first day.
		$result = pg_query_params(
			$conn,
			"INSERT INTO student_enrollment
				(syear, school_id, student_id, grade_id, start_date, enrollment_code, calendar_id)
			VALUES ($1, $2, $3, $4,
				GREATEST(CURRENT_DATE, COALESCE((SELECT min(start_date) FROM school_marking_periods
					WHERE school_id = $2 AND syear = $1 AND mp = 'FY'), CURRENT_DATE)),
				(SELECT id FROM student_enrollment_codes
					WHERE syear = $1 AND type = 'Add'
					ORDER BY (default_code = 'Y') DESC NULLS LAST, sort_order, id LIMIT 1),
				(SELECT calendar_id FROM attendance_calendars
					WHERE school_id = $2 AND syear = $1
					ORDER BY (default_calendar = 'Y') DESC NULLS LAST, calendar_id LIMIT 1))
			RETURNING start_date",
			[ $context['syear'], $context['school_id'], $student_id, $grade_id ]
		);

		if ( ! $result )
		{
			throw new RuntimeException( 'Could not create the enrollment record.', 500 );
		}

		$starts = (string) pg_fetch_result( $result, 0, 0 );

		// An existing learner keeps their guardians and record details.
		if ( $existing_student_id === null )
		{
			SmartCampusCopyContacts( $conn, $student_id, $app );
			SmartCampusCopyStudentFields( $conn, $student_id, $app );
		}

		// Into the chosen section, or the smallest of the grade, if sections are set up.
		$section = SmartCampusAssignToSection( $conn, $context, $student_id, $grade_id, date( 'Y-m-d' ), $section_name );

		$result = pg_query_params(
			$conn,
			"UPDATE enrollment_applications SET status = 'enrolled', student_id = $1,
				enrolled_by = $3, enrolled_at = NOW() WHERE id = $2",
			[ $student_id, $application_id, $enrolled_by ]
		);

		if ( ! $result )
		{
			throw new RuntimeException( 'Could not update the application.', 500 );
		}

		pg_query( $conn, 'COMMIT' );
	}
	catch ( Throwable $e )
	{
		pg_query( $conn, 'ROLLBACK' );

		if ( ! $e instanceof RuntimeException )
		{
			throw new RuntimeException( 'Enrollment failed.', 500, $e );
		}

		throw $e;
	}

	return [
		'student_id' => $student_id,
		'username' => $username,
		'password' => $password,
		'name' => trim( $names['first_name'] . ' ' . $names['last_name'] ),
		'section' => $section,
		'syear' => (int) $context['syear'],
		'starts' => $starts,
	];
}

/**
 * An existing learner who may be enrolled for this school year: returns
 * their id, or throws when they don't exist or are already enrolled.
 */
function SmartCampusCheckExistingLearner( $conn, array $context, int $student_id ): int
{
	$result = pg_query_params(
		$conn,
		'SELECT s.student_id,
			EXISTS (SELECT 1 FROM student_enrollment se WHERE se.student_id = s.student_id
				AND se.syear = $2 AND se.school_id = $3
				AND (se.end_date IS NULL OR se.end_date >= CURRENT_DATE)) AS enrolled
		FROM students s WHERE s.student_id = $1',
		[ $student_id, $context['syear'], $context['school_id'] ]
	);
	$row = $result ? pg_fetch_assoc( $result ) : false;

	if ( ! $row )
	{
		throw new RuntimeException( 'That learner record was not found.', 404 );
	}

	if ( $row['enrolled'] === 't' )
	{
		throw new RuntimeException( 'That learner is already enrolled for school year ' . $context['syear'] . '–' . ( $context['syear'] + 1 ) . '.', 409 );
	}

	return $student_id;
}

/**
 * Learners already in the system who may be the applicant: same LRN, or
 * same first name, last name and birth date. At most 5.
 *
 * @param array $app learner_ref_no, first_name, last_name, learner_name, birth_date
 * @return list<array{student_id:int, name:string, lrn:string, grade:string, enrolled:bool, reason:string}>
 */
function SmartCampusMatchingStudents( $conn, array $app ): array
{
	// "Enrolled" means in the year the application is for.
	try
	{
		$context = SmartCampusApplicationContext( $conn, $app );
	}
	catch ( RuntimeException $e )
	{
		$context = SmartCampusSchoolContext( $conn );
	}

	$columns = SmartCampusStudentFieldColumns( $conn );
	$names = SmartCampusApplicationNames( $app );
	$lrn = preg_match( '/^\d{12}$/', (string) ( $app['learner_ref_no'] ?? '' ) ) ? $app['learner_ref_no'] : '';
	$birth = (string) ( $app['birth_date'] ?? '' );

	$conditions = [];
	$params = [ $context['syear'], $context['school_id'] ];
	$lrn_column = $columns['lrn'] ? 's.' . pg_escape_identifier( $conn, $columns['lrn'] ) : null;

	if ( $lrn !== '' && $lrn_column )
	{
		$params[] = $lrn;
		$conditions[] = $lrn_column . ' = $' . count( $params );
		$lrn_param = count( $params );
	}

	if ( $names['first_name'] !== '' && $names['last_name'] !== '' && $birth !== '' && $columns['birthdate'] )
	{
		$params[] = mb_strtolower( $names['first_name'] );
		$params[] = mb_strtolower( $names['last_name'] );
		$params[] = $birth;
		$n = count( $params );
		$conditions[] = '(LOWER(TRIM(s.first_name)) = $' . ( $n - 2 ) . ' AND LOWER(TRIM(s.last_name)) = $' . ( $n - 1 )
			. ' AND s.' . pg_escape_identifier( $conn, $columns['birthdate'] ) . '::text = $' . $n . ')';
	}

	if ( ! $conditions )
	{
		return [];
	}

	$result = pg_query_params(
		$conn,
		'SELECT s.student_id, TRIM(s.first_name || \' \' || s.last_name) AS name,
			' . ( $lrn_column ? 'COALESCE(' . $lrn_column . '::text, \'\')' : "''" ) . ' AS lrn,
			' . ( isset( $lrn_param ) ? '(' . $lrn_column . ' = $' . $lrn_param . ')' : 'false' ) . ' AS same_lrn,
			COALESCE((SELECT g.title FROM student_enrollment se JOIN school_gradelevels g ON g.id = se.grade_id
				WHERE se.student_id = s.student_id ORDER BY se.syear DESC, se.start_date DESC LIMIT 1), \'\') AS grade,
			EXISTS (SELECT 1 FROM student_enrollment se WHERE se.student_id = s.student_id
				AND se.syear = $1 AND se.school_id = $2
				AND (se.end_date IS NULL OR se.end_date >= CURRENT_DATE)) AS enrolled
		FROM students s
		WHERE ' . implode( ' OR ', $conditions ) . '
		ORDER BY s.student_id DESC LIMIT 5',
		$params
	);

	if ( ! $result )
	{
		throw new RuntimeException( 'Could not look for existing learners.', 500 );
	}

	$matches = [];

	while ( $row = pg_fetch_assoc( $result ) )
	{
		$matches[] = [
			'student_id' => (int) $row['student_id'],
			'name' => (string) $row['name'],
			'lrn' => (string) $row['lrn'],
			'grade' => (string) $row['grade'],
			'enrolled' => $row['enrolled'] === 't',
			'reason' => $row['same_lrn'] === 't' ? 'Same LRN' : 'Same name and birth date',
		];
	}

	return $matches;
}

/**
 * Students actively enrolled in the current school and year.
 *
 * @param int $section_id Advisory course period (section) to filter on; 0 for all.
 *
 * @return array Rows, totals and the grade levels for the filter.
 */
function SmartCampusListStudents( $conn, string $search, int $grade_id, int $page, int $per_page, int $teacher_id = 0, int $section_id = 0 ): array
{
	$context = SmartCampusSchoolContext( $conn );
	$per_page = min( 50, max( 1, $per_page ) );
	$lrn_column = SmartCampusStudentFieldColumns( $conn )['lrn'];

	$params = [ $context['syear'], $context['school_id'] ];
	$where = '';

	if ( $search !== '' )
	{
		$params[] = '%' . $search . '%';
		$n = count( $params );
		$where .= " AND (s.first_name ILIKE \$$n OR s.last_name ILIKE \$$n
			OR (s.first_name || ' ' || s.last_name) ILIKE \$$n
			OR s.username ILIKE \$$n OR s.student_id::text = \$" . ( $n + 1 )
			. ( $lrn_column ? ' OR s.' . pg_escape_identifier( $conn, $lrn_column ) . ' = $' . ( $n + 1 ) : '' ) . ')';
		$params[] = $search;
	}

	if ( $grade_id > 0 )
	{
		$params[] = $grade_id;
		$where .= ' AND se.grade_id = $' . count( $params );
	}

	if ( $section_id > 0 )
	{
		$params[] = $section_id;
		$where .= ' AND EXISTS (
			SELECT 1 FROM schedule sec
			WHERE sec.student_id = s.student_id AND sec.course_period_id = $' . count( $params ) . '
			AND (sec.end_date IS NULL OR sec.end_date >= CURRENT_DATE)
		)';
	}

	// Teachers only see students currently scheduled in one of their classes.
	if ( $teacher_id > 0 )
	{
		$params[] = $teacher_id;
		$n = count( $params );
		$where .= " AND EXISTS (
			SELECT 1 FROM schedule sch
			JOIN course_periods cp ON cp.course_period_id = sch.course_period_id
			WHERE sch.student_id = s.student_id AND sch.syear = $1
			AND (cp.teacher_id = \$$n OR cp.secondary_teacher_id = \$$n)
			AND (sch.end_date IS NULL OR sch.end_date >= CURRENT_DATE)
		)";
	}

	// One row per student: their latest active enrollment this year.
	$from = "FROM students s
		JOIN student_enrollment se ON se.id = (
			SELECT id FROM student_enrollment
			WHERE student_id = s.student_id AND syear = $1 AND school_id = $2
			AND (end_date IS NULL OR end_date >= CURRENT_DATE)
			ORDER BY start_date DESC NULLS LAST, id DESC LIMIT 1
		)
		LEFT JOIN school_gradelevels gl ON gl.id = se.grade_id
		WHERE 1=1" . $where;

	$result = pg_query_params( $conn, 'SELECT COUNT(*) ' . $from, $params );
	$total = $result ? (int) pg_fetch_result( $result, 0, 0 ) : 0;
	$total_pages = max( 1, (int) ceil( $total / $per_page ) );
	$page = min( max( 1, $page ), $total_pages );

	$list_params = array_merge( $params, [ $per_page, ( $page - 1 ) * $per_page, SMARTCAMPUS_ADVISORY ] );
	$n = count( $params );

	$lrn_select = $lrn_column ? 's.' . pg_escape_identifier( $conn, $lrn_column ) : 'NULL';

	// Section = the student's current Advisory class (see School Year Setup).
	$result = pg_query_params(
		$conn,
		"SELECT s.student_id, s.first_name, s.middle_name, s.last_name, s.username,
			" . $lrn_select . " AS lrn,
			gl.title AS grade, se.start_date,
			(SELECT cp.short_name FROM schedule sch
				JOIN course_periods cp ON cp.course_period_id = sch.course_period_id
				JOIN courses c ON c.course_id = cp.course_id
				JOIN course_subjects cs ON cs.subject_id = c.subject_id
				WHERE sch.student_id = s.student_id AND sch.syear = $1 AND cs.title = $" . ( $n + 3 ) . "
				AND (sch.end_date IS NULL OR sch.end_date >= CURRENT_DATE)
				ORDER BY sch.start_date DESC LIMIT 1) AS section,
			(SELECT ref FROM enrollment_applications ea
				WHERE ea.student_id = s.student_id ORDER BY ea.id DESC LIMIT 1) AS application_ref
		" . $from . "
		ORDER BY gl.sort_order NULLS LAST, s.last_name, s.first_name
		LIMIT $" . ( $n + 1 ) . ' OFFSET $' . ( $n + 2 ),
		$list_params
	);

	if ( ! $result )
	{
		throw new RuntimeException( 'Could not load students.', 500 );
	}

	$students = [];

	while ( $row = pg_fetch_assoc( $result ) )
	{
		$students[] = [
			'id' => (int) $row['student_id'],
			'name' => trim( $row['last_name'] . ', ' . $row['first_name'] . ' ' . (string) $row['middle_name'] ),
			'username' => (string) $row['username'],
			'lrn' => (string) $row['lrn'],
			'grade' => (string) $row['grade'],
			'section' => (string) $row['section'],
			'enrolled_on' => (string) $row['start_date'],
			'application_ref' => (string) $row['application_ref'],
		];
	}

	$grades = [];
	$result = pg_query_params(
		$conn,
		'SELECT id, title FROM school_gradelevels WHERE school_id = $1 ORDER BY sort_order, id',
		[ $context['school_id'] ]
	);

	while ( $result && ( $row = pg_fetch_assoc( $result ) ) )
	{
		$grades[] = [ 'id' => (int) $row['id'], 'title' => $row['title'] ];
	}

	return [
		'success' => true,
		'students' => $students,
		'grades' => $grades,
		'total_count' => $total,
		'total_pages' => $total_pages,
		'page' => $page,
		'per_page' => $per_page,
		'syear' => $context['syear'],
	];
}
