<?php
/**
 * Visit times for bringing documents (enrollment_visit_slots, migration 030).
 *
 * Shared by the public status page (families pick a time) and the app
 * (staff set times and see who is coming). "Now" is passed in, in the
 * school's time zone, so the database's own clock never decides.
 *
 * @package SmartCampus
 */

/** Applications in these statuses can pick a visit time. */
const SMARTCAMPUS_VISIT_STATUSES = [ 'submitted', 'under_review', 'approved', 'enrolled' ];

/**
 * Times still ahead with room left, soonest first.
 *
 * @param resource|\PgSql\Connection $conn
 * @param string $now Y-m-d H:i:s, the school's time.
 * @return list<array{id:int, visit_date:string, starts_at:string, left:int}>
 */
function SmartCampusOpenVisitSlots( $conn, string $now ): array
{
	$result = pg_query_params(
		$conn,
		'SELECT s.id, s.visit_date, s.starts_at, s.capacity - count(a.id) AS left_
		FROM enrollment_visit_slots s
		LEFT JOIN enrollment_applications a ON a.visit_slot_id = s.id
		WHERE s.visit_date + s.starts_at > $1::timestamp
		GROUP BY s.id
		HAVING s.capacity - count(a.id) > 0
		ORDER BY s.visit_date, s.starts_at
		LIMIT 60',
		[ $now ]
	);

	if ( $result === false )
	{
		throw new RuntimeException( 'Could not read visit times.' );
	}

	return array_map(
		static fn ( array $row ): array => [
			'id' => (int) $row['id'],
			'visit_date' => (string) $row['visit_date'],
			'starts_at' => substr( (string) $row['starts_at'], 0, 5 ),
			'left' => (int) $row['left_'],
		],
		pg_fetch_all( $result ) ?: []
	);
}

/**
 * Book (or change to) a visit time for an application, or clear it with
 * a null slot. The slot row is locked while counting, so two families
 * can't take the last place at once.
 *
 * @param resource|\PgSql\Connection $conn
 * @param string $now Y-m-d H:i:s, the school's time.
 * @throws RuntimeException With a message for the family.
 */
function SmartCampusBookVisitSlot( $conn, int $application_id, ?int $slot_id, string $now ): void
{
	if ( ! pg_query( $conn, 'BEGIN' ) )
	{
		throw new RuntimeException( 'Could not save the visit time. Please try again.' );
	}

	try
	{
		$app = SmartCampusVisitRow(
			$conn,
			'SELECT status, purged_at, visit_slot_id FROM enrollment_applications WHERE id = $1 FOR UPDATE',
			[ $application_id ]
		);

		if ( $app === null || $app['purged_at'] !== null || ! in_array( $app['status'], SMARTCAMPUS_VISIT_STATUSES, true ) )
		{
			throw new RuntimeException( 'This application can\'t book a visit time.' );
		}

		if ( $slot_id !== null && (int) $app['visit_slot_id'] !== $slot_id )
		{
			$slot = SmartCampusVisitRow(
				$conn,
				'SELECT s.capacity, s.visit_date + s.starts_at > $2::timestamp AS ahead,
					(SELECT count(*) FROM enrollment_applications WHERE visit_slot_id = s.id) AS taken
				FROM enrollment_visit_slots s WHERE s.id = $1 FOR UPDATE',
				[ $slot_id, $now ]
			);

			if ( $slot === null || $slot['ahead'] !== 't' )
			{
				throw new RuntimeException( 'That time is no longer available. Choose another.' );
			}

			if ( (int) $slot['taken'] >= (int) $slot['capacity'] )
			{
				throw new RuntimeException( 'That time just filled up. Choose another.' );
			}
		}

		// No updated_at: older live tables don't have it (see migration notes).
		if ( pg_query_params( $conn, 'UPDATE enrollment_applications SET visit_slot_id = $2 WHERE id = $1', [ $application_id, $slot_id ] ) === false
			|| pg_query( $conn, 'COMMIT' ) === false )
		{
			throw new RuntimeException( 'Could not save the visit time. Please try again.' );
		}
	}
	catch ( Throwable $e )
	{
		pg_query( $conn, 'ROLLBACK' );

		throw $e;
	}
}

/**
 * One row, or null; throws when the query fails.
 *
 * @param resource|\PgSql\Connection $conn
 * @return array<string,?string>|null
 */
function SmartCampusVisitRow( $conn, string $sql, array $params ): ?array
{
	$result = pg_query_params( $conn, $sql, $params );

	if ( $result === false )
	{
		throw new RuntimeException( 'Could not save the visit time. Please try again.' );
	}

	return pg_fetch_assoc( $result ) ?: null;
}

/** "Mon, Jan 5, 9:00 AM" for a slot's date and time. */
function SmartCampusVisitLabel( string $date, string $time ): string
{
	$at = strtotime( $date . ' ' . $time );

	return $at ? date( 'D, M j, g:i A', $at ) : $date . ' ' . $time;
}
