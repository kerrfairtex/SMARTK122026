<?php
/**
 * The enrollment window the public site shows (enrollment_periods).
 *
 * Open or not is decided by the dates alone; the status column is metadata
 * only and never overrides a closing date.
 *
 * @package SmartCampus
 */

/** Names of the two kinds of window, as families and staff see them. */
const SMARTCAMPUS_WINDOW_KINDS = [
	'early_registration' => 'Early registration',
	'enrollment' => 'Enrollment',
];

/**
 * The window that matters today, out of every school year's early
 * registration and regular enrollment dates: the open one; else the next to
 * open; else the one that closed last. Null when none has both dates.
 *
 * @param resource|\PgSql\Connection $conn
 * @param string $today Y-m-d, the school's day.
 *
 * @return array{id:int, school_year:string, kind:string, opens:string, closes:string, classes_begin:?string, state:string}|null
 *         kind is 'early_registration' or 'enrollment'; state is 'open', 'upcoming' or 'closed'.
 */
function SmartCampusEnrollmentWindow( $conn, string $today )
{
	$result = pg_query_params(
		$conn,
		"WITH w AS (
			SELECT id, school_year, 'early_registration' AS kind, early_opens AS opens, early_closes AS closes, classes_begin
			FROM enrollment_periods WHERE early_opens IS NOT NULL AND early_closes IS NOT NULL
			UNION ALL
			SELECT id, school_year, 'enrollment', enrollment_opens, enrollment_closes, classes_begin
			FROM enrollment_periods WHERE enrollment_opens IS NOT NULL AND enrollment_closes IS NOT NULL
		)
		SELECT id, school_year, kind, opens, closes, classes_begin,
			CASE WHEN $1::date BETWEEN opens AND closes THEN 'open'
				WHEN opens > $1::date THEN 'upcoming'
				ELSE 'closed' END AS state
		FROM w
		ORDER BY CASE WHEN $1::date BETWEEN opens AND closes THEN 0
				WHEN opens > $1::date THEN 1 ELSE 2 END,
			CASE WHEN opens > $1::date THEN opens END ASC,
			closes DESC
		LIMIT 1",
		[ $today ]
	);

	if ( $result === false )
	{
		throw new RuntimeException( 'Could not read enrollment dates: ' . pg_last_error( $conn ) );
	}

	$row = pg_fetch_assoc( $result );

	if ( ! $row )
	{
		return null;
	}

	return [
		'id' => (int) $row['id'],
		'school_year' => (string) $row['school_year'],
		'kind' => (string) $row['kind'],
		'opens' => (string) $row['opens'],
		'closes' => (string) $row['closes'],
		'classes_begin' => $row['classes_begin'] !== null ? (string) $row['classes_begin'] : null,
		'state' => (string) $row['state'],
	];
}

/**
 * "2026-2027" as "2026–2027" for display.
 */
function SmartCampusSchoolYearLabel( string $school_year ): string
{
	return str_replace( '-', '–', $school_year );
}
