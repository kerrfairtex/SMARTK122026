<?php
/**
 * The public application status check (enroll_status.php and
 * enroll_api.php?action=status).
 *
 * A reference number alone is not enough: it is printed on slips and sent
 * by text, so anyone who sees one could look the learner up. The family
 * also gives the last 4 digits of the guardian's mobile number. A wrong
 * reference and wrong digits get the same answer, so the check never says
 * which references exist. Failed tries are limited per network address and
 * per reference, because 4 digits could otherwise be guessed.
 *
 * @package SmartCampus
 */

require_once __DIR__ . '/SmartCampusVisitSlots.fnc.php';
require_once dirname( __DIR__ ) . '/app/src/Enrollment.php';
require_once dirname( __DIR__ ) . '/app/src/ReferenceNumber.php';

use SmartCampus\App\Enrollment;

/** Failed tries allowed per hour from one network address. */
const SMARTCAMPUS_STATUS_IP_LIMIT = 20;

/** Failed tries allowed per hour for one reference number. */
const SMARTCAMPUS_STATUS_REF_LIMIT = 10;

/**
 * Look up an application for its family.
 *
 * @param resource|\PgSql\Connection $conn
 * @param string $ip The caller's address, for counting failed tries.
 * @return array{result:string, application:?array{id:int, ref:string, status:string, created_at:string, reason:?string, visit:?string, visit_slot_id:?int, missing:list<string>, can_visit:bool}}
 *         result: found | not_found | invalid | locked.
 */
function SmartCampusStatusCheck( $conn, string $ref, string $last4, string $ip ): array
{
	$ref = \SmartCampus\App\ReferenceNumber::normalize( $ref );
	$last4 = trim( $last4 );
	$none = [ 'result' => 'invalid', 'application' => null ];

	if ( ! \SmartCampus\App\ReferenceNumber::isValid( $ref ) || ! preg_match( '/^\d{4}$/', $last4 ) )
	{
		return $none;
	}

	if ( SmartCampusStatusFailures( 'ip|' . $ip ) >= SMARTCAMPUS_STATUS_IP_LIMIT
		|| SmartCampusStatusFailures( 'ref|' . $ref ) >= SMARTCAMPUS_STATUS_REF_LIMIT )
	{
		return [ 'result' => 'locked', 'application' => null ];
	}

	$row = SmartCampusStatusRow( $conn, $ref );
	$digits = $row ? preg_replace( '/\D/', '', (string) $row['parent_contact'] ) : '';

	// Compared in constant time; a missing application compares against a dummy.
	$matches = hash_equals( strlen( $digits ) >= 4 ? substr( $digits, -4 ) : 'none', $last4 );

	if ( ! $row || ! $matches )
	{
		SmartCampusStatusFailed( 'ip|' . $ip );
		SmartCampusStatusFailed( 'ref|' . $ref );

		return [ 'result' => 'not_found', 'application' => null ];
	}

	return [ 'result' => 'found', 'application' => SmartCampusStatusShape( $row ) ];
}

/**
 * The application of a reference the family already proved in this
 * session (see enroll_status.php), without asking for the digits again.
 *
 * @param resource|\PgSql\Connection $conn
 * @return array{id:int, ref:string, status:string, created_at:string, reason:?string, visit:?string, visit_slot_id:?int, missing:list<string>, can_visit:bool}|null
 */
function SmartCampusStatusForVerifiedRef( $conn, string $ref ): ?array
{
	$row = SmartCampusStatusRow( $conn, $ref );

	return $row ? SmartCampusStatusShape( $row ) : null;
}

/**
 * @param resource|\PgSql\Connection $conn
 * @return array<string,?string>|null
 */
function SmartCampusStatusRow( $conn, string $ref ): ?array
{
	$result = pg_query_params(
		$conn,
		'SELECT a.id, a.ref, a.status, a.created_at, a.decision_note, a.parent_contact, a.purged_at,
			a.enrollment_type, a.documents_received, a.visit_slot_id, v.visit_date, v.starts_at
		FROM enrollment_applications a
		LEFT JOIN enrollment_visit_slots v ON v.id = a.visit_slot_id
		WHERE a.ref = $1',
		[ $ref ]
	);

	if ( $result === false )
	{
		throw new RuntimeException( 'Could not check the application status.' );
	}

	return pg_fetch_assoc( $result ) ?: null;
}

/**
 * What a family may see: never the learner's or parents' details.
 *
 * @param array<string,?string> $row
 * @return array{id:int, ref:string, status:string, created_at:string, reason:?string, visit:?string, visit_slot_id:?int, missing:list<string>, can_visit:bool}
 */
function SmartCampusStatusShape( array $row ): array
{
	$active = $row['purged_at'] === null && in_array( $row['status'], SMARTCAMPUS_VISIT_STATUSES, true );
	// Required documents the school hasn't checked yet, by name.
	$missing = $active
		? array_map( static fn ( string $key ): string => Enrollment::DOCUMENTS[ $key ], Enrollment::missingDocuments( $row ) )
		: [];

	return [
		'id' => (int) $row['id'],
		'ref' => (string) $row['ref'],
		'status' => (string) $row['status'],
		'created_at' => (string) $row['created_at'],
		// The family was already texted the reason; show it again here.
		'reason' => $row['status'] === 'rejected' && trim( (string) $row['decision_note'] ) !== '' ? (string) $row['decision_note'] : null,
		'visit' => $row['visit_date'] !== null ? SmartCampusVisitLabel( (string) $row['visit_date'], (string) $row['starts_at'] ) : null,
		'visit_slot_id' => $row['visit_slot_id'] !== null ? (int) $row['visit_slot_id'] : null,
		'missing' => $missing,
		// Cleared after a year (migration 026), or enrolled with every
		// document in: nothing to bring, so no visit to book.
		'can_visit' => $active && $missing !== [],
	];
}

/**
 * What happens next, in the words of the SMS updates.
 */
function SmartCampusStatusNextStep( string $status, bool $documentsMissing ): string
{
	return match ( $status )
	{
		'submitted', 'under_review' => 'The school is reviewing the application. We will text you when it changes.',
		'approved' => 'Bring the documents to the school to complete enrollment.',
		'enrolled' => $documentsMissing
			? 'The learner is enrolled. Bring the missing documents to the school by October 31.'
			: 'The learner is enrolled, and the school has the required documents.',
		'rejected' => 'Visit or contact the school office if you have questions.',
		default => '',
	};
}

/** Counter file for this hour (names hashed: no addresses or references on disk). */
function SmartCampusStatusCounterFile( string $key ): string
{
	$dir = sys_get_temp_dir() . '/smartcampus-status-fail';

	if ( ! is_dir( $dir ) )
	{
		@mkdir( $dir, 0700, true );
	}

	return $dir . '/' . hash( 'sha256', $key . '|' . date( 'Y-m-d H' ) );
}

function SmartCampusStatusFailures( string $key ): int
{
	$count = @file_get_contents( SmartCampusStatusCounterFile( $key ) );

	return $count === false ? 0 : (int) $count;
}

function SmartCampusStatusFailed( string $key ): void
{
	$file = SmartCampusStatusCounterFile( $key );
	$handle = @fopen( $file, 'c+' );

	if ( $handle === false )
	{
		// Never block families because the counter can't be written.
		error_log( '[SmartCampus] status check counter not writable' );

		return;
	}

	flock( $handle, LOCK_EX );
	$count = (int) stream_get_contents( $handle );
	ftruncate( $handle, 0 );
	rewind( $handle );
	fwrite( $handle, (string) ( $count + 1 ) );
	flock( $handle, LOCK_UN );
	fclose( $handle );

	// Drop counters from earlier hours.
	foreach ( glob( dirname( $file ) . '/*' ) ?: [] as $old )
	{
		if ( @filemtime( $old ) < time() - 7200 )
		{
			@unlink( $old );
		}
	}
}
