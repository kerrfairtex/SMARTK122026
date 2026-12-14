<?php
/**
 * SMS notifications to parents/guardians through Semaphore
 * (https://api.semaphore.co/docs, POST /api/v4/messages).
 *
 * Configuration (environment):
 *   SEMAPHORE_API_KEY  — when empty, messages are only logged ("dry_run").
 *   SMS_SENDER_NAME    — optional registered Sender Name; Semaphore uses the
 *                        account default when omitted.
 *   SEMAPHORE_API_URL  — optional override of the endpoint (tests only).
 *
 * Sending never throws: a failed SMS must not undo an approval or an
 * enrollment. Every attempt is written to sms_log with a masked number.
 *
 * @package SmartCampus
 */

const SMARTCAMPUS_SMS_SCHOOL = 'Batu-Batu NHS';

/**
 * Philippine mobile number as 09XXXXXXXXX, or null if it is not one.
 * Accepts 09…, 9…, 639…, +639… with spaces, dashes or dots.
 */
function SmartCampusNormalizeMobile( string $raw )
{
	$digits = preg_replace( '/\D/', '', $raw );

	if ( preg_match( '/^(?:63|0)?(9\d{9})$/', $digits, $m ) )
	{
		return '0' . $m[1];
	}

	return null;
}

/** 0917***4567 — enough to recognise, not enough to reuse. */
function SmartCampusMaskMobile( string $mobile ): string
{
	return strlen( $mobile ) === 11 ? substr( $mobile, 0, 4 ) . '***' . substr( $mobile, -4 ) : '***';
}

/**
 * Message text for a template, kept to one 160-character SMS.
 *
 * The most important thing comes first; dates say when ("by Tue Jun 30"),
 * not how long. Only the learner's first name: no full name, birth date or
 * other details, since a text can be read by anyone holding the phone.
 * The school's number (SCHOOL_PHONE) is added when it is set and fits.
 *
 * @param array $app first_name, ref, and per template: reason (rejected),
 *                   closes (approved, Y-m-d), school_year, section and
 *                   classes_begin (enrolled, Y-m-d)
 */
function SmartCampusSmsText( string $template, array $app ): string
{
	// First given name only ("Maria Clarissa" -> "Maria"): short and natural.
	$name = mb_substr( (string) strtok( trim( (string) ( $app['first_name'] ?? '' ) ), ' ' ), 0, 20 ) ?: 'your child';
	$ref = (string) ( $app['ref'] ?? '' );
	$day = static fn ( $date ): string => ( $time = strtotime( (string) $date ) ) ? date( 'D M j', $time ) : '';
	// Added only when it fits in the one SMS, like the school's number.
	$tail = '';

	switch ( $template )
	{
		case 'submitted':
			$text = 'Application received for ' . $name . ', Ref ' . $ref . '. Keep this number. We will text you after the school reviews it.';
			break;

		case 'approved':
			$by = $day( $app['closes'] ?? '' );
			$text = $name . "'s application (Ref " . $ref . ') is APPROVED. Bring the PSA birth certificate and report card to the school'
				. ( $by !== '' ? ' by ' . $by . '.' : '.' );
			break;

		case 'rejected':
			$reason = trim( (string) ( $app['reason'] ?? '' ) );
			$text = $name . "'s application (Ref " . $ref . ') was not approved'
				. ( $reason !== '' ? ': ' . rtrim( $reason, '. ' ) . '.' : '.' );
			$tail = ' Visit the school office for help.';
			break;

		case 'enrolled':
			$section = trim( (string) ( $app['section'] ?? '' ) );
			$year = trim( (string) ( $app['school_year'] ?? '' ) );
			$starts = $day( $app['classes_begin'] ?? '' );
			$text = $name . ' is ENROLLED' . ( $year !== '' ? ' for SY ' . $year : '' ) . ( $section !== '' ? ', section ' . $section : '' ) . '.'
				. ( $starts !== '' ? ' Classes start ' . $starts . '.' : ' Welcome to ' . SMARTCAMPUS_SMS_SCHOOL . '!' );
			break;

		default:
			throw new InvalidArgumentException( 'Unknown SMS template.' );
	}

	// School name first (also avoids Semaphore dropping messages that start with "TEST").
	$text = SmartCampusSmsAscii( SMARTCAMPUS_SMS_SCHOOL . ': ' . $text );
	$phone = SmartCampusSmsAscii( trim( (string) getenv( 'SCHOOL_PHONE' ) ) );

	foreach ( [ SmartCampusSmsAscii( $tail ), $phone !== '' ? ' Call ' . $phone : '' ] as $extra )
	{
		if ( $extra !== '' && strlen( $text . $extra ) <= 160 )
		{
			$text .= $extra;
		}
	}

	return substr( $text, 0, 160 );
}

/**
 * Plain ASCII keeps a message to one 160-character segment
 * ("Niño" -> "Nino"); anything left over is dropped.
 */
function SmartCampusSmsAscii( string $text ): string
{
	if ( function_exists( 'transliterator_transliterate' ) )
	{
		$text = (string) transliterator_transliterate( 'Any-Latin; Latin-ASCII', $text );
	}
	else
	{
		$text = strtr( $text, [
			'ñ' => 'n', 'Ñ' => 'N', 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
			'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'ü' => 'u', 'Ü' => 'U',
		] );
	}

	return preg_replace( '/[^\x20-\x7E]/', '', $text );
}

/**
 * Send one SMS via Semaphore. Returns [status, provider_message_id, detail].
 */
function SmartCampusSemaphoreSend( string $mobile, string $message ): array
{
	$key = (string) getenv( 'SEMAPHORE_API_KEY' );

	if ( $key === '' )
	{
		return [ 'dry_run', null, 'SEMAPHORE_API_KEY not set' ];
	}

	$fields = [ 'apikey' => $key, 'number' => $mobile, 'message' => $message ];
	$sender = trim( (string) getenv( 'SMS_SENDER_NAME' ) );

	if ( $sender !== '' )
	{
		$fields['sendername'] = $sender;
	}

	$ch = curl_init( getenv( 'SEMAPHORE_API_URL' ) ?: 'https://api.semaphore.co/api/v4/messages' );
	curl_setopt_array( $ch, [
		CURLOPT_POST => true,
		CURLOPT_POSTFIELDS => http_build_query( $fields ),
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_CONNECTTIMEOUT => 3,
		CURLOPT_TIMEOUT => 6,
	] );
	$body = curl_exec( $ch );
	$code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
	$error = curl_error( $ch );

	if ( $body === false )
	{
		return [ 'failed', null, 'network: ' . mb_substr( $error, 0, 200 ) ];
	}

	$json = json_decode( (string) $body, true );
	$first = is_array( $json ) && isset( $json[0] ) && is_array( $json[0] ) ? $json[0] : null;

	if ( $code >= 200 && $code < 300 && $first && isset( $first['message_id'] ) )
	{
		return [ 'sent', (string) $first['message_id'], (string) ( $first['status'] ?? '' ) ];
	}

	// Error bodies are not documented; keep a short excerpt (never the API key).
	return [ 'failed', null, 'HTTP ' . $code . ': ' . mb_substr( str_replace( $key, '***', (string) $body ), 0, 200 ) ];
}

/**
 * The application's values the texts use, with its school year's
 * enrollment dates; null when it doesn't exist.
 *
 * @return array<string,string|null>|null
 */
function SmartCampusSmsApplication( $conn, int $application_id ): ?array
{
	$result = pg_query_params(
		$conn,
		// With the enrollment dates of its school year, so texts can say "by" and "start" dates.
		'SELECT a.id, a.ref, a.first_name, a.learner_name, a.parent_contact, a.school_year,
			p.enrollment_closes AS closes, p.classes_begin
		FROM enrollment_applications a
		LEFT JOIN LATERAL (SELECT enrollment_closes, classes_begin FROM enrollment_periods
			WHERE school_year = a.school_year ORDER BY id DESC LIMIT 1) p ON true
		WHERE a.id = $1',
		[ $application_id ]
	);
	$app = $result ? pg_fetch_assoc( $result ) : false;

	if ( ! $app )
	{
		return null;
	}

	if ( empty( $app['first_name'] ) )
	{
		$app['first_name'] = strtok( (string) $app['learner_name'], ' ' );
	}

	return $app;
}

/**
 * What the guardian would be texted, without sending: the text and the
 * masked number, or a null number when it isn't a PH mobile (no text).
 *
 * @param array $extra Extra template values (e.g. section).
 * @return array{text:string, to:?string}|null Null when the application doesn't exist.
 */
function SmartCampusSmsPreview( $conn, int $application_id, string $template, array $extra = [] ): ?array
{
	$app = SmartCampusSmsApplication( $conn, $application_id );

	if ( $app === null )
	{
		return null;
	}

	$mobile = SmartCampusNormalizeMobile( (string) $app['parent_contact'] );

	return [
		'text' => SmartCampusSmsText( $template, $app + $extra ),
		'to' => $mobile === null ? null : SmartCampusMaskMobile( $mobile ),
	];
}

/**
 * Text the guardian of an application, and log the attempt.
 *
 * @param array $extra Extra template values (e.g. section).
 * @return string Status: sent | dry_run | failed | skipped.
 */
function SmartCampusNotifyGuardian( $conn, int $application_id, string $template, array $extra = [] ): string
{
	try
	{
		$app = SmartCampusSmsApplication( $conn, $application_id );

		if ( $app === null )
		{
			return 'skipped';
		}

		$mobile = SmartCampusNormalizeMobile( (string) $app['parent_contact'] );

		if ( $mobile === null )
		{
			[ $status, $message_id, $detail ] = [ 'skipped', null, 'not a PH mobile number' ];
			$masked = '***';
		}
		else
		{
			[ $status, $message_id, $detail ] = SmartCampusSemaphoreSend( $mobile, SmartCampusSmsText( $template, $app + $extra ) );
			$masked = SmartCampusMaskMobile( $mobile );
		}

		pg_query_params(
			$conn,
			'INSERT INTO sms_log (application_id, template, phone_masked, status, provider_message_id, detail)
			VALUES ($1, $2, $3, $4, $5, $6)',
			[ $application_id, $template, $masked, $status, $message_id, $detail ]
		);

		if ( $status === 'failed' )
		{
			error_log( '[SMS] ' . $template . ' to ' . $masked . ' failed: ' . $detail );
		}

		return $status;
	}
	catch ( Throwable $e )
	{
		error_log( '[SMS] ' . $template . ' notification error: ' . $e->getMessage() );

		return 'failed';
	}
}
