<?php
/**
 * The enrollment window the public site shows (enrollment_periods).
 *
 * Open or not is decided by the dates alone; the status column is metadata
 * only and never overrides a closing date.
 *
 * @package SmartCampus
 */

/**
 * The period that matters today: the open one; else the next to open; else
 * the one that closed last. Null when no period has both dates.
 *
 * @param resource|\PgSql\Connection $conn
 * @param string $today Y-m-d, the school's day.
 *
 * @return array{id:int, school_year:string, opens:string, closes:string, classes_begin:?string, state:string}|null
 *         state is 'open', 'upcoming' or 'closed'.
 */
function SmartCampusEnrollmentWindow( $conn, string $today )
{
	$result = pg_query_params(
		$conn,
		"SELECT id, school_year, enrollment_opens, enrollment_closes, classes_begin,
			CASE WHEN $1::date BETWEEN enrollment_opens AND enrollment_closes THEN 'open'
				WHEN enrollment_opens > $1::date THEN 'upcoming'
				ELSE 'closed' END AS state
		FROM enrollment_periods
		WHERE enrollment_opens IS NOT NULL AND enrollment_closes IS NOT NULL
		ORDER BY CASE WHEN $1::date BETWEEN enrollment_opens AND enrollment_closes THEN 0
				WHEN enrollment_opens > $1::date THEN 1 ELSE 2 END,
			CASE WHEN enrollment_opens > $1::date THEN enrollment_opens END ASC,
			enrollment_closes DESC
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
		'opens' => (string) $row['enrollment_opens'],
		'closes' => (string) $row['enrollment_closes'],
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
