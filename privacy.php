<?php
/**
 * Privacy & Accessibility — static policy page for the public website.
 *
 * Contacts match the homepage: the school for records and Data Privacy Act
 * requests, and the school's email for the website.
 *
 * @package SmartCampus
 */

declare(strict_types=1);

header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' data:; frame-ancestors 'none'; base-uri 'self'; form-action 'none'");
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$school = [
    'name' => 'Batu-Batu National High School',
    'id' => '305053',
    'address' => 'Batu-Batu, Poblacion, Panglima Sugala, Tawi-Tawi, BARMM',
    'phone' => '(062) 992-4151',
    'phone_link' => '+63629924151',
];
$schoolEmail = 'batubatucampus@gmail.com';

function pp_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Privacy and accessibility — <?php echo pp_h($school['name']); ?></title>
<meta name="description" content="How the <?php echo pp_h($school['name']); ?> website and online enrollment handle personal information, and how to ask for access or correction.">
<link rel="icon" href="/favicon.ico" sizes="32x32">
<link rel="stylesheet" href="/css/tokens.css">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600&family=Inter:wght@400;600&display=swap">
<link rel="stylesheet" href="/css/page.css?v=<?= substr((string) md5_file(__DIR__ . '/public/css/page.css'), 0, 8) ?>">
<style>
.foot { color: var(--muted); font-size: 0.875rem; }
</style>
</head>
<body>
<header class="site-header">
  <div class="site-header__inner">
    <a href="/" class="site-header__seal"><img src="/assets/images/seal-216.webp" width="108" height="108" alt="Batu-Batu National High School, home"></a>
      <a href="/enroll" class="site-header__brand">Enroll Now!</a>
  </div>
</header>
<main class="wrap" id="main">
  <a class="back" href="/">&larr; Back to homepage</a>
  <h1>Privacy and accessibility</h1>
  <p class="lead">How this website and the online enrollment form handle personal information, and how to reach us.</p>

  <section class="card" aria-labelledby="published">
    <h2 id="published">What the public website never shows</h2>
    <ul>
      <li>Learner names, phone numbers, IDs or records, including grades</li>
      <li>Parent or guardian phone numbers</li>
      <li>Application documents</li>
      <li>Staff personal numbers</li>
    </ul>
    <p>Learner, parent and staff information stays inside SmartCampus, which needs a school account and shows each person only what their role allows.</p>
  </section>

  <section class="card" aria-labelledby="applications">
    <h2 id="applications">Enrollment applications</h2>
    <p><strong>What we keep.</strong> The learner's name, birth date, sex, birthplace, address, grade level, school year and enrollment type; the parent or guardian's name, mobile number and email; and the learner's previous school and last grade completed. The form also asks the other questions on DepEd's Basic Education Enrollment Form, all optional except the Senior High track: PSA birth certificate number, mother tongue, religion, Indigenous Peoples community, 4Ps, permanent address, the father's, mother's and guardian's names and numbers, disability, and the last school year and School ID.</p>
    <p><strong>Why we ask, and your agreement.</strong> The school uses this information only to enroll the learner and to keep their DepEd record (the Learner Information System and school forms such as SF1). The form asks the parent or guardian to agree before it is sent; at the school office, staff read this notice and record the agreement.</p>
    <p><strong>Who sees it.</strong> School staff who handle enrollment. Religion, Indigenous Peoples community, 4Ps, disability and the PSA certificate number are sensitive personal information: only administrators and the learner's class adviser can open them, and every opening is recorded.</p>
    <p><strong>Checking an application.</strong> The status check needs only the reference number, so anyone who has it can see the application: keep it private. It shows the status, the date the application was sent, the reason if it was not accepted, which documents the school still needs, and the time chosen for a school visit. It never shows names, numbers or other details.</p>
    <p><strong>How long we keep it.</strong> If the learner is not enrolled, the application's personal details are cleared one year after it was made; only the reference number, grade, school year and status remain, for counts. When the learner is enrolled, the details become part of their school record, including the guardian as an emergency contact.</p>
    <p><strong>Where it is stored.</strong> The SmartCampus database is hosted with Supabase on Amazon Web Services in Tokyo, Japan, and the website runs on Render.</p>
  </section>

  <section class="card" aria-labelledby="data-privacy">
    <h2 id="data-privacy">Your rights under the Data Privacy Act</h2>
    <p>Personal information is processed in line with the Data Privacy Act of 2012 (Republic Act No. 10173). You have the right to:</p>
    <ul>
      <li>be told how your personal information is collected and used;</li>
      <li>see the information held about you or your child;</li>
      <li>correct information that is wrong or incomplete;</li>
      <li>object to its use, or ask for it to be blocked or erased when it is no longer needed or was used unlawfully;</li>
      <li>get a copy in a common electronic format;</li>
      <li>complain to the National Privacy Commission, and claim damages where applicable.</li>
    </ul>
    <p>To use any of these rights, contact the school (below). A parent or guardian may ask on behalf of a learner who is a minor.</p>
  </section>

  <section class="card" aria-labelledby="accessibility">
    <h2 id="accessibility">Accessibility</h2>
    <ul>
      <li>Works on phones and small screens, and loads on slow connections.</li>
      <li>Text grows with your phone's text size or your browser's zoom.</li>
      <li>Clear headings, labelled form fields and high-contrast text.</li>
      <li>If the online form is hard to use, the school office can enroll the learner in person.</li>
    </ul>
    <p>If something on the site stops you, email the school at <a href="mailto:<?php echo pp_h($schoolEmail); ?>"><?php echo pp_h($schoolEmail); ?></a>.</p>
  </section>

  <section class="card" aria-labelledby="contact">
    <h2 id="contact">Contact</h2>
    <p><strong>Learner records, enrollment decisions and privacy requests:</strong> <?php echo pp_h($school['name']); ?>, through the DepEd Tawi-Tawi Schools Division Office, <a href="tel:<?php echo pp_h($school['phone_link']); ?>"><?php echo pp_h($school['phone']); ?></a>.</p>
    <p><strong>Email:</strong> <a href="mailto:<?php echo pp_h($schoolEmail); ?>"><?php echo pp_h($schoolEmail); ?></a>.</p>
  </section>

  <p class="foot"><?php echo pp_h($school['name']); ?> (School ID <?php echo pp_h($school['id']); ?>), <?php echo pp_h($school['address']); ?>. See also the <a href="/citizens_charter.php">Citizen&rsquo;s Charter</a>.</p>
</main>
<footer class="site-footer">
  <div class="site-footer__inner">
    <a href="/">Home</a>
    <a href="/enroll_status.php">Check application status</a>
    <a href="/privacy.php">Privacy</a>
    <a href="/citizens_charter.php">Citizen&rsquo;s Charter</a>
  </div>
</footer>
</body>
</html>
