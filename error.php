<?php
/**
 * Branded error page for Apache ErrorDocument 403/404/500.
 *
 * Self-contained on purpose: no database or RosarioSIS bootstrap, so it
 * still renders when the app itself is what failed.
 *
 * @package SmartCampus
 */

$code = (int) ( $_SERVER['REDIRECT_STATUS'] ?? 404 );

$messages = [
	403 => [ 'Access not allowed', 'This page is not available to the public.' ],
	404 => [ 'Page not found', 'The page you are looking for does not exist or has moved.' ],
	500 => [ 'Something went wrong', 'The site hit an unexpected problem. Please try again in a few minutes.' ],
];

if ( ! isset( $messages[ $code ] ) )
{
	$code = 404;
}

[ $title, $text ] = $messages[ $code ];

http_response_code( $code );
header( 'Content-Type: text/html; charset=utf-8' );
header( 'Cache-Control: no-store' );
header( 'X-Content-Type-Options: nosniff' );
header( "Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' data:; frame-ancestors 'none'; base-uri 'self'; form-action 'none'" );
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo $code . ' — ' . htmlspecialchars( $title ); ?> | Batu-Batu National High School</title>
<link rel="icon" href="/favicon.ico" sizes="32x32">
<link rel="stylesheet" href="/css/tokens.css">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600&family=Inter:wght@400;600&display=swap">
<link rel="stylesheet" href="/css/page.css?v=<?= substr((string) md5_file(__DIR__ . '/public/css/page.css'), 0, 8) ?>">
<style>
.error-page { text-align: center; padding-top: var(--space-5); }
.error-page .eyebrow { font-variant-numeric: tabular-nums; }
.error-page .actions { display: flex; flex-wrap: wrap; gap: var(--space-2); justify-content: center; }
</style>
</head>
<body>
<header class="site-header">
  <div class="site-header__inner">
    <a href="/" class="site-header__seal"><img src="/assets/images/seal-216.webp" width="108" height="108" alt="Batu-Batu National High School, home"></a>
      <a href="/enroll" class="site-header__brand">Enroll Now!</a>
  </div>
</header>
<main class="wrap error-page" id="main">
	<p class="eyebrow">Error <?php echo $code; ?></p>
	<h1><?php echo htmlspecialchars( $title ); ?></h1>
	<p class="lead"><?php echo htmlspecialchars( $text ); ?></p>
	<div class="actions">
		<a class="btn btn--primary" href="/">Go to homepage</a>
		<a class="btn btn--secondary" href="/enroll_status.php">Check application status</a>
	</div>
</main>
</body>
</html>
