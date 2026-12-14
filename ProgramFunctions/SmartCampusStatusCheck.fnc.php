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

/** Failed tries allowed per hour from one network address. */
const SMARTCAMPUS_STATUS_IP_LIMIT = 20;

/** Failed tries allowed per hour for one reference number. */
const SMARTCAMPUS_STATUS_REF_LIMIT = 10;

/**
 * Look up an application for its family.
 *
 * @param resource|\PgSql\Connection $conn
 * @param string $ip The caller's address, for counting failed tries.
 * @return array{result:string, application:?array{ref:string, status:string, created_at:string, reason:?string}}
 *         result: found | not_found | invalid | locked.
 */
function SmartCampusStatusCheck( $conn, string $ref, string $last4, string $ip ): array
{
	$ref = strtoupper( trim( $ref ) );
	$last4 = trim( $last4 );
	$none = [ 'result' => 'invalid', 'application' => null ];

	if ( ! preg_match( '/^BATU-\d{4}-\d{6}$/', $ref ) || ! preg_match( '/^\d{4}$/', $last4 ) )
	{
		return $none;
	}

	if ( SmartCampusStatusFailures( 'ip|' . $ip ) >= SMARTCAMPUS_STATUS_IP_LIMIT
		|| SmartCampusStatusFailures( 'ref|' . $ref ) >= SMARTCAMPUS_STATUS_REF_LIMIT )
	{
		return [ 'result' => 'locked', 'application' => null ];
	}

	$result = pg_query_params(
		$conn,
		'SELECT ref, status, created_at, decision_note, parent_contact
		FROM enrollment_applications WHERE ref = $1',
		[ $ref ]
	);

	if ( $result === false )
	{
		throw new RuntimeException( 'Could not check the application status.' );
	}

	$row = pg_fetch_assoc( $result );
	$digits = $row ? preg_replace( '/\D/', '', (string) $row['parent_contact'] ) : '';

	// Compared in constant time; a missing application compares against a dummy.
	$matches = hash_equals( strlen( $digits ) >= 4 ? substr( $digits, -4 ) : 'none', $last4 );

	if ( ! $row || ! $matches )
	{
		SmartCampusStatusFailed( 'ip|' . $ip );
		SmartCampusStatusFailed( 'ref|' . $ref );

		return [ 'result' => 'not_found', 'application' => null ];
	}

	return [
		'result' => 'found',
		'application' => [
			'ref' => (string) $row['ref'],
			'status' => (string) $row['status'],
			'created_at' => (string) $row['created_at'],
			// The family was already texted the reason; show it again here.
			'reason' => $row['status'] === 'rejected' && trim( (string) $row['decision_note'] ) !== '' ? (string) $row['decision_note'] : null,
		],
	];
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
