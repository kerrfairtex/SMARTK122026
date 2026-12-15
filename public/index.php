<?php
// Public landing page security headers.
header('Content-Security-Policy: default-src \'self\'; script-src \'self\' \'unsafe-inline\'; style-src \'self\' \'unsafe-inline\' https://fonts.googleapis.com; font-src \'self\' https://fonts.gstatic.com; img-src \'self\' data:; connect-src \'self\'; manifest-src \'self\'; worker-src \'self\'; frame-ancestors \'none\'; form-action \'self\'; base-uri \'self\'; object-src \'none\';');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

// Enrollment dates come from the database (staff set them in the app).
// If the database can't be reached, the page still loads and the form stays
// up: enroll_api.php checks the dates again on submit.
$window = null;
if (is_file(dirname(__DIR__) . '/config.inc.php')) {
    try {
        require_once dirname(__DIR__) . '/public_bootstrap.php';
        require_once dirname(__DIR__) . '/ProgramFunctions/SmartCampusEnrollmentPeriod.fnc.php';
        $conn = db_start(false);
        $window = $conn ? SmartCampusEnrollmentWindow($conn, date('Y-m-d')) : null;
    } catch (Throwable $exception) {
        error_log('[SmartCampus] homepage enrollment dates: ' . $exception->getMessage());
    }
}
$formOpen = $window === null || $window['state'] === 'open';
$longDate = static fn (string $date): string => date('j F Y', strtotime($date));
$schoolYear = $window !== null ? $window['school_year'] : '';
$yearLabel = $schoolYear !== '' ? 'SY ' . htmlspecialchars(str_replace('-', '–', $schoolYear), ENT_QUOTES) : '';
// Early registration (DepEd, around February) or the regular enrollment.
$early = $window !== null && ($window['kind'] ?? '') === 'early_registration';
$windowName = $early ? 'Early registration' : 'Enrollment';
$earlyWho = 'It is for learners entering Grade 7 or Grade 11 and for transferees. Learners already at the school don\'t need to register.';
?>
<!doctype html>
<html lang="en">
<head>
  <!-- build: 220019fc2 2026-08-29T08:46:36.167090Z -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Batu-Batu National High School — SmartCampus K-12</title>
    <link rel="canonical" href="https://smartcampk12.onrender.com/">
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "School",
      "name": "Batu-Batu National High School",
      "alternateName": "BBNHS",
      "description": "A public K-12 national high school in Panglima Sugala, Tawi-Tawi, BARMM, serving the Batu-Batu community since 1982.",
      "url": "https://smartcampk12.onrender.com/",
      "telephone": "(062) 992-4151",
      "address": {
        "@type": "PostalAddress",
        "streetAddress": "Barangay Batu-Batu, Poblacion",
        "addressLocality": "Panglima Sugala",
        "addressRegion": "BARMM",
        "addressCountry": "PH"
      },
      "department": {
        "@type": "Organization",
        "name": "Department of Education (DepEd) - Tawi-Tawi Schools Division"
      },
      "foundingDate": "1982-11-14",
      "legalName": "Batu-Batu National High School",
      "sameAs": "https://www.deped.gov.ph/"
    }
    </script>
    <meta property="og:title" content="Batu-Batu National High School — SmartCampus K-12">
    <meta property="og:description" content="Batu-Batu National High School, a public K-12 school in Panglima Sugala, Tawi-Tawi, BARMM. Serving Batu-Batu since its conversion to a national high school in 1982.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="https://smartcampk12.onrender.com/">
    <!-- Shared links (Facebook, Messenger, Viber): a wide photo of the school, 1200x630, ~100 KB. -->
    <meta property="og:image" content="https://smartcampk12.onrender.com/assets/images/og-school-1200x630.jpg">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Teachers and staff in front of Batu-Batu National High School.">
    <meta property="og:site_name" content="SmartCampus K-12">
    <meta property="og:locale" content="en_PH">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="https://smartcampk12.onrender.com/assets/images/og-school-1200x630.jpg">
    <meta name="twitter:title" content="Batu-Batu National High School — SmartCampus K-12">
    <meta name="twitter:description" content="Batu-Batu National High School, a public K-12 school in Panglima Sugala, Tawi-Tawi, BARMM.">
    <link rel="preload" as="image" href="assets/images/school-staff-1200.webp" imagesrcset="assets/images/school-staff-640.webp 640w, assets/images/school-staff-1200.webp 1200w" imagesizes="(min-width: 864px) 31rem, 100vw" fetchpriority="high">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600&family=Inter:wght@400;600&display=swap">
    <link rel="stylesheet" href="/css/tokens.css">
    <meta name="description" content="Batu-Batu National High School, a public K-12 school in Panglima Sugala, Tawi-Tawi, BARMM. Serving Batu-Batu since its conversion to a national high school in 1982.">
    <!-- PWA -->
    <link rel="manifest" href="/public/manifest.json">
    <meta name="theme-color" content="#0A3A3A">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="SMARTCAMP-K12">
    <style>
/* Front page. Colours and fonts come from /css/tokens.css.
 * Light and quiet, like a government service: a light page (reads well
 * outdoors on phones), deep teal only for the header and footer bands and
 * for the main action, gold only in the focus ring. */

:root {
    --page: var(--paper);
    --text: var(--ink);
    --text-soft: var(--muted);
    --field: var(--surface);
    --field-border: var(--line-strong);
    --measure: 40rem;
}

*, *::before, *::after { box-sizing: border-box; }

html {
    -webkit-text-size-adjust: 100%;
    scroll-padding-top: 4.5rem;
}

html.a11y-large { font-size: 112.5%; }

@media (prefers-reduced-motion: no-preference) {
    html { scroll-behavior: smooth; }
}

body {
    margin: 0;
    background: var(--page);
    color: var(--text);
    font: 1rem/1.6 var(--font-body);
    overflow-wrap: break-word;
}

img { display: block; max-width: 100%; height: auto; }

h1, h2, h3, h4 { margin: 0; line-height: 1.2; }

h2 {
    font-family: var(--font-display);
    font-weight: 600;
    font-size: 2rem;
    font-size: clamp(1.75rem, 1.4rem + 1.5vw, 2.25rem);
    margin-bottom: var(--space-3);
}

h3 { font-size: 1.125rem; margin: var(--space-5) 0 var(--space-2); }
h4 { font-size: 1rem; margin-bottom: var(--space-3); }

p { margin: 0 0 var(--space-3); }

a { color: var(--teal); text-underline-offset: 0.15em; }
a:hover { text-decoration-thickness: 2px; }

:focus-visible { outline: 3px solid var(--ink); outline-offset: 2px; box-shadow: 0 0 0 2px var(--gold); }
.on-dark :focus-visible { outline-color: var(--gold); box-shadow: none; }

.container { width: min(100% - 2rem, 68rem); margin-inline: auto; }
.prose { max-width: var(--measure); }
.soft { color: var(--text-soft); }
.small { font-size: 0.875rem; }

.skip-link {
    position: absolute;
    left: var(--space-2);
    top: -100px;
    z-index: 100;
    padding: var(--space-2) var(--space-3);
    background: var(--gold);
    color: var(--ink);
    border-radius: var(--radius-2);
}
.skip-link:focus { top: var(--space-2); }

/* Buttons */

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 44px;
    padding: 0 1.25rem;
    border: 2px solid transparent;
    border-radius: var(--radius-2);
    font: 600 1rem var(--font-body);
    text-decoration: none;
    cursor: pointer;
}
.btn--primary { background: var(--teal); color: var(--surface); }
.btn--primary:hover { background: var(--teal-hover); }
.btn--ghost,
.btn--secondary { background: var(--surface); color: var(--teal); border: 1px solid var(--line-strong); }
.btn--ghost:hover,
.btn--secondary:hover { background: var(--surface-hover); }
.on-dark .btn--ghost,
.on-dark .btn--secondary { background: transparent; color: inherit; border-color: currentColor; }
.on-dark .btn--ghost:hover,
.on-dark .btn--secondary:hover { background: rgba(255, 255, 255, 0.12); }
.btn--loading { opacity: 0.7; cursor: progress; }
.btn-row { display: flex; flex-wrap: wrap; gap: var(--space-2); }

/* Header */

.top-nav {
    position: sticky;
    top: 0;
    z-index: 50;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-2) var(--space-3);
    padding: var(--space-2) max(1rem, (100% - 68rem) / 2);
    background: var(--teal-band);
    color: var(--sand);
    border-bottom: 1px solid rgba(237, 230, 214, 0.15);
}

.top-nav__brand {
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
    min-height: 44px;
    margin-right: auto;
    color: inherit;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
}
.top-nav__brand img { width: 36px; height: 36px; border-radius: 50%; }

.top-nav__toggle-input {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip: rect(0 0 0 0);
    white-space: nowrap;
    opacity: 0;
}

.top-nav__toggle-label {
    display: none;
    align-items: center;
    min-height: 44px;
    padding: 0 var(--space-3);
    border: 1px solid rgba(237, 230, 214, 0.5);
    border-radius: var(--radius-2);
    font-weight: 600;
    cursor: pointer;
}
.top-nav__toggle-input:focus-visible + .top-nav__toggle-label { outline: 3px solid var(--gold); outline-offset: 2px; }

.top-nav__links { display: flex; align-items: center; gap: var(--space-1); }

.top-nav__link {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    padding: 0 var(--space-2);
    color: inherit;
    text-decoration: none;
    white-space: nowrap;
    border-bottom: 2px solid transparent;
}
.top-nav__link:hover,
.top-nav__link.is-active { border-bottom-color: var(--sand); }
.top-nav__link--signin {
    margin-left: var(--space-2);
    padding: 0 var(--space-3);
    border: 2px solid var(--sand);
    border-radius: var(--radius-2);
}
.top-nav__link--signin:hover { background: rgba(255, 255, 255, 0.12); }

@media (max-width: 767px) {
    .top-nav__toggle-label { display: inline-flex; }
    .top-nav__links {
        display: none;
        flex-direction: column;
        align-items: stretch;
        width: 100%;
        padding-bottom: var(--space-2);
    }
    .top-nav__toggle-input:checked ~ .top-nav__links { display: flex; }
    .top-nav__link { border-bottom: 1px solid rgba(237, 230, 214, 0.15); }
    .top-nav__link--signin { justify-content: center; margin: var(--space-2) 0 0; }
}

/* Hero: light, like a service start page; the title and one clear action. */

.hero {
    background: var(--surface);
    color: var(--ink);
    border-bottom: 1px solid var(--line);
    padding: var(--space-4) 0 var(--space-5);
}

.hero__grid { display: grid; gap: var(--space-4); align-items: center; }

.hero__title {
    font-family: var(--font-display);
    font-weight: 600;
    font-size: 2.75rem;
    font-size: clamp(2.25rem, 1.5rem + 3.5vw, 3.75rem);
    line-height: 1.05;
    letter-spacing: -0.01em;
    margin-bottom: var(--space-3);
}

.hero__sub { font-size: 1.125rem; max-width: 34rem; color: var(--ink-2); }

.notice {
    margin: var(--space-4) 0;
    padding: var(--space-3);
    border-left: 4px solid var(--teal);
    background: var(--teal-tint);
    max-width: 34rem;
}
.notice p { margin: 0; }
.notice strong { color: var(--ink); }

.hero__photo { margin: 0; }
.hero__photo img { width: 100%; border-radius: var(--radius-3); }
.hero__photo figcaption { margin-top: var(--space-2); font-size: 0.875rem; color: var(--muted); }

@media (min-width: 864px) {
    .hero { padding: var(--space-5) 0; }
    .hero__grid { grid-template-columns: 1.05fr 0.95fr; gap: var(--space-5); }
}

/* Sections */

.section { padding: var(--space-5) 0; border-top: 1px solid var(--line); }
.section:first-of-type { border-top: 0; }
.section__intro { max-width: var(--measure); color: var(--text-soft); font-size: 1.0625rem; }

/* Enrollment form */

.enroll-grid { display: grid; gap: var(--space-3); align-items: start; }
@media (min-width: 864px) {
    .enroll-grid { grid-template-columns: 1fr 1.5fr; gap: var(--space-5); }
    .enroll-grid .wizard { margin-top: 0; }
}

.wizard {
    max-width: 44rem;
    margin-top: var(--space-4);
    padding: var(--space-4);
    background: var(--field);
    border: 1px solid var(--line);
    border-radius: var(--radius-3);
    box-shadow: var(--shadow-1);
}
.wizard__progress { display: none; }

.wizard__steps {
    position: relative;
    display: flex;
    justify-content: space-between;
    max-width: 20rem;
    margin-bottom: var(--space-4);
}
.wizard__steps::before {
    content: "";
    position: absolute;
    left: 1rem;
    right: 1rem;
    top: 50%;
    border-top: 2px solid var(--line);
}

.wizard__step {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border: 2px solid var(--line);
    border-radius: 50%;
    background: var(--page);
    color: var(--text-soft);
    font-size: 0.875rem;
    font-weight: 600;
}
.wizard__step--done { border-color: var(--teal); color: var(--teal); }
.wizard__step--active { border-color: var(--teal); background: var(--teal); color: var(--surface); }

.form-field { display: grid; gap: var(--space-1); margin-bottom: var(--space-3); }
.form-field label { font-weight: 600; }
.form-field input[type="text"],
.form-field input[type="tel"],
.form-field input[type="email"],
.form-field input[type="date"],
.form-field select {
    width: 100%;
    min-height: 44px;
    padding: 0 var(--space-3);
    border: 1px solid var(--field-border);
    border-radius: var(--radius-2);
    background: var(--surface);
    color: var(--ink);
    font: 1rem var(--font-body);
}
.form-field input:focus-visible,
.form-field select:focus-visible { outline-offset: 0; border-color: var(--teal); }

.form-field label:has(input[type="checkbox"]) {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    min-height: 44px;
    font-weight: 400;
}
.form-field input[type="checkbox"] { width: 1.25rem; height: 1.25rem; accent-color: var(--teal); }

.form-note { color: var(--text-soft); font-size: 0.875rem; margin: 0; }
/* BEEF questions: a question with its yes/no and detail grouped. */
.form-group { border: 0; padding: 0; min-width: 0; }
.form-group legend { font-weight: 600; padding: 0; margin-bottom: var(--space-1); }
.form-group label:has(input[type="radio"]),
.form-group label:has(input[type="checkbox"]) { display: flex; align-items: center; gap: var(--space-2); min-height: 44px; font-weight: 400; }
.form-group input[type="radio"] { width: 1.25rem; height: 1.25rem; accent-color: var(--teal); }
.form-field label .form-note { font-weight: 400; }
.privacy-notice { border-left: 4px solid var(--teal); padding: var(--space-2) var(--space-3); margin-bottom: var(--space-3); }
.privacy-notice h4 { font-size: 1rem; margin: 0; }
.privacy-notice ul { margin: var(--space-1) 0 0; padding-left: var(--space-3); }

.field-error { border-color: var(--danger) !important; box-shadow: 0 0 0 1px var(--danger); }

/* Errors: ink text marked with a red bar (GOV.UK error summary). */
.error-summary {
    margin: 0 0 var(--space-3);
    padding: var(--space-3);
    border: 3px solid var(--danger);
    background: var(--field);
}
.error-summary:focus { outline: 3px solid var(--ink); outline-offset: 2px; box-shadow: 0 0 0 2px var(--gold); }
.error-summary h4 { margin: 0 0 var(--space-2); font-size: 1.0625rem; }
.error-summary ul { margin: 0; padding-left: var(--space-3); }
.error-summary a { color: var(--danger); font-weight: 600; }
.field-message {
    margin: 0;
    padding-left: var(--space-2);
    border-left: 4px solid var(--danger);
    color: var(--danger);
    font-weight: 600;
    font-size: 0.9375rem;
}

/* Date of birth as three boxes: day, month, year. */
.date-input__boxes { display: flex; flex-wrap: wrap; gap: var(--space-3); }
.date-input__boxes div { display: grid; gap: var(--space-1); }
.date-input__boxes label { font-weight: 400; }
/* .form-field .date-input__boxes: beats the full-width .form-field input rule. */
.form-field .date-input__boxes input { width: 4.5ch; height: 44px; padding: 0 var(--space-2); font: inherit; border: 1px solid var(--field-border); border-radius: var(--radius-2); background: var(--field); box-sizing: content-box; }
.form-field .date-input__year input { width: 6ch; }

/* Check your answers. */
.answers__group { border-top: 1px solid var(--line); padding: var(--space-2) 0; }
.answers__head { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); }
.answers__head h4 { margin: 0; font-size: 1rem; }
.answers__change { min-height: 44px; }
.answers dl { display: grid; grid-template-columns: minmax(8rem, 2fr) 3fr; gap: var(--space-1) var(--space-3); margin: var(--space-2) 0 0; }
.answers dt { color: var(--text-soft); }
.answers dd { margin: 0; overflow-wrap: anywhere; }
@media (max-width: 480px) { .answers dl { grid-template-columns: 1fr; } .answers dd { margin-bottom: var(--space-2); } }

.wizard__nav { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-top: var(--space-4); }
.wizard__nav #wizardSubmit { margin-left: auto; }

.submission-success,
.submission-error {
    margin-top: var(--space-3);
    padding: var(--space-3);
    border-left: 4px solid var(--success);
    background: var(--success-tint);
}
.submission-error { border-left-color: var(--danger); background: var(--danger-tint); }
.submission-success__icon,
.submission-error__icon { display: none; }
.submission-success__title,
.submission-error__title { font-size: 1.125rem; margin: 0 0 var(--space-2); }
/* The reference number is the one thing to keep: large, easy to copy. */
.submission-success__label { margin: 0; color: var(--text-soft); }
.submission-success__ref {
    margin: 0 0 var(--space-3);
    font-family: var(--font-body);
    font-variant-numeric: tabular-nums;
    font-size: clamp(1.5rem, 6vw, 2rem);
    font-weight: 700;
    letter-spacing: 0.02em;
    overflow-wrap: anywhere;
    user-select: all;
}
.submission-success__next { font-size: 1rem; margin: var(--space-3) 0 var(--space-1); }
.submission-success__steps { margin: 0 0 var(--space-3); padding-left: var(--space-4); }
.submission-success__steps li { margin-bottom: var(--space-1); }
.submission-success__help { margin: 0 0 var(--space-2); }
.submission-success__title:focus { outline: none; }

/* News */

.news-layout { display: grid; gap: var(--space-4); }
@media (min-width: 864px) { .news-layout { grid-template-columns: 2fr 1fr; gap: var(--space-5); } }

.news-heading { margin-top: 0; }
.news-empty { color: var(--text-soft); }
.news-item { padding: var(--space-3) 0; border-top: 1px solid var(--line); }
.news-item__meta { color: var(--text-soft); font-size: 0.875rem; }
.news-item__title { font-size: 1.125rem; margin: var(--space-1) 0; }
.news-item__body { margin: 0; }
.news-item--advisory { padding-left: var(--space-3); border-left: 4px solid var(--warning); }

.event-list { list-style: none; margin: 0; padding: 0; }
.event-item { display: flex; gap: var(--space-3); padding: var(--space-3) 0; border-top: 1px solid var(--line); }
.event-item__date { display: grid; justify-items: center; min-width: 3rem; color: var(--teal); line-height: 1.1; }
.event-item__day { font-family: var(--font-display); font-size: 1.75rem; font-weight: 600; }
.event-item__month { font-size: 0.875rem; font-weight: 600; }
.event-item__title { font-weight: 600; margin: 0; }
.event-item__body { margin: 0; color: var(--text-soft); font-size: 0.9375rem; }

/* About */

.facts {
    display: grid;
    grid-template-columns: minmax(8rem, max-content) 1fr;
    gap: var(--space-2) var(--space-4);
    max-width: var(--measure);
    margin: 0;
}
.facts dt { color: var(--text-soft); }
.facts dd { margin: 0; }
@media (max-width: 480px) {
    .facts { grid-template-columns: 1fr; gap: 0; }
    .facts dd { margin-bottom: var(--space-2); }
}

.history { list-style: none; margin: 0; padding: 0; max-width: var(--measure); border-left: 2px solid var(--line); }
.history li { position: relative; padding: 0 0 var(--space-3) var(--space-4); }
.history li::before {
    content: "";
    position: absolute;
    left: -7px;
    top: 0.45em;
    width: 12px;
    height: 12px;
    border-radius: 50%;
    background: var(--teal);
}
.history__year { display: block; font-weight: 600; color: var(--teal); }
.history p { margin: 0; }
.history .small { color: var(--text-soft); }

.photos {
    display: grid;
    gap: var(--space-3);
    margin-top: var(--space-4);
}
@media (min-width: 560px) { .photos { grid-template-columns: 1fr 1fr; } }
@media (min-width: 864px) { .photos { grid-template-columns: repeat(4, 1fr); } }
.photos figure { margin: 0; }
.photos img { width: 100%; aspect-ratio: 4 / 3; object-fit: cover; border-radius: var(--radius-2); }
.photos figcaption { margin-top: var(--space-2); color: var(--text-soft); font-size: 0.875rem; }

.split { display: grid; gap: var(--space-4); align-items: start; }
@media (min-width: 864px) { .split { grid-template-columns: 1fr 1fr; gap: var(--space-5); } }
.split figure { margin: 0; }
.split img { border-radius: var(--radius-2); }
.split figcaption { margin-top: var(--space-2); color: var(--text-soft); font-size: 0.875rem; }

details.deped { max-width: var(--measure); margin-top: var(--space-4); border-top: 1px solid var(--line); }
details.deped summary { min-height: 44px; display: flex; align-items: center; font-weight: 600; cursor: pointer; color: var(--teal); }
details.deped h4 { margin: var(--space-3) 0 var(--space-1); }

/* Sign-in band */

.signin { background: var(--teal-tint); }
.signin .container { display: grid; gap: var(--space-3); align-items: center; }
@media (min-width: 864px) { .signin .container { grid-template-columns: 1fr auto; } }
.signin h2 { margin-bottom: var(--space-2); }
.signin p { margin: 0; }
.signin .btn--primary { justify-self: start; }

/* Contact */

.contact-list { display: grid; gap: var(--space-4); max-width: 48rem; margin: 0; }
@media (min-width: 864px) { .contact-list { grid-template-columns: 1fr 1fr; } }
.contact-list dt { font-weight: 600; margin-bottom: var(--space-1); }
.contact-list dd { margin: 0; }

/* Footer */

.site-footer {
    background: var(--teal-band);
    color: var(--sand);
    padding: var(--space-5) 0 var(--space-4);
    font-size: 0.9375rem;
}
.site-footer a { color: var(--sand); }
.site-footer h2 { font-family: var(--font-body); font-size: 1rem; margin-bottom: var(--space-2); }
.site-footer ul { list-style: none; margin: 0; padding: 0; }
.site-footer li { margin-bottom: var(--space-1); }
.footer-grid { display: grid; gap: var(--space-4); }
@media (min-width: 864px) { .footer-grid { grid-template-columns: 1.4fr 1fr 1fr; } }
.footer-a11y { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.footer-a11y .btn { min-height: 40px; font-size: 0.875rem; padding: 0 var(--space-3); border-width: 1px; }
.footer-a11y .btn[aria-pressed="true"] { background: var(--sand); color: var(--ink); }
.footer-base {
    margin-top: var(--space-4);
    padding-top: var(--space-3);
    border-top: 1px solid rgba(237, 230, 214, 0.2);
    color: rgba(237, 230, 214, 0.8);
    font-size: 0.875rem;
}

@media print {
    .top-nav, .signin, .site-footer .footer-a11y { display: none; }
    .hero { background: none; color: var(--ink); border: 0; }
}

.h4 { font-size: 1rem; margin: 0 0 var(--space-3); }
    </style>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Ccircle cx='16' cy='16' r='15' fill='%230A1420' stroke='%23F4B400' stroke-width='1.5'/%3E%3Ccircle cx='16' cy='16' r='10' fill='none' stroke='%23F4B400' stroke-width='1'/%3E%3Ctext x='16' y='20' font-size='10' text-anchor='middle' font-family='serif' font-weight='700' fill='%23F4B400'%3EB%3C/text%3E%3C/svg%3E">
</head>
<body>
    <a href="#main" class="skip-link">Skip to main content</a>

    <nav class="top-nav on-dark" aria-label="Primary">
        <a href="#home" class="top-nav__brand">
            <img src="assets/images/seal-64.webp" width="36" height="36" alt="">
            Batu-Batu NHS
        </a>

        <input type="checkbox" id="navToggle" class="top-nav__toggle-input">
        <label for="navToggle" class="top-nav__toggle-label" aria-expanded="false">Menu</label>

        <div class="top-nav__links">
            <a class="top-nav__link" href="#admissions">Enroll</a>
            <a class="top-nav__link" href="#news">News</a>
            <a class="top-nav__link" href="#about">About</a>
            <a class="top-nav__link" href="#contact">Contact</a>
            <a class="top-nav__link top-nav__link--signin" href="/app/">Sign in</a>
        </div>
    </nav>

    <main id="main">
        <section class="hero" id="home">
            <div class="container hero__grid">
                <div>
                    <h1 class="hero__title">Batu-Batu National High School</h1>
                    <p class="hero__sub">A public high school for Grades 7 to 12 in Batu-Batu, Panglima Sugala, Tawi-Tawi. A national high school since 1982.</p>
                    <div class="notice">
                        <?php if ($window === null) : ?>
                            <p><strong>Enroll online</strong> or at the school. Contact the school for this year's enrollment dates.</p>
                        <?php elseif ($window['state'] === 'open') : ?>
                            <p><strong><?= $windowName ?> for <?= $yearLabel ?> is open</strong> until <?= $longDate($window['closes']) ?>.<?= $early ? ' ' . $earlyWho : ($window['classes_begin'] && $window['classes_begin'] > date('Y-m-d') ? ' Classes begin on ' . $longDate($window['classes_begin']) . '.' : '') ?></p>
                        <?php elseif ($window['state'] === 'upcoming') : ?>
                            <p><strong><?= $windowName ?> for <?= $yearLabel ?> opens on <?= $longDate($window['opens']) ?></strong> and closes on <?= $longDate($window['closes']) ?>.<?= $early ? ' ' . $earlyWho : '' ?></p>
                        <?php elseif ($early) : ?>
                            <p><strong>Early registration for <?= $yearLabel ?> closed</strong> on <?= $longDate($window['closes']) ?>. Enrollment dates will be posted here. For transfers, contact the school.</p>
                        <?php else : ?>
                            <p><strong>Online enrollment for <?= $yearLabel ?> closed</strong> on <?= $longDate($window['closes']) ?>. For late enrollment or transfers, contact the school.</p>
                        <?php endif; ?>
                    </div>
                    <div class="btn-row">
                        <?php if ($formOpen) : ?>
                            <a href="#enroll-form" class="btn btn--primary">Enroll online</a>
                        <?php else : ?>
                            <a href="#contact" class="btn btn--primary">Contact the school</a>
                        <?php endif; ?>
                        <a href="/enroll_status.php" class="btn btn--ghost">Check application status</a>
                    </div>
                </div>
                <figure class="hero__photo">
                    <img src="assets/images/school-staff-1200.webp"
                         srcset="assets/images/school-staff-640.webp 640w, assets/images/school-staff-1200.webp 1200w"
                         sizes="(min-width: 864px) 31rem, 100vw"
                         width="1200" height="675" fetchpriority="high"
                         alt="Teachers and staff standing in front of the two-storey school building, its name painted above the classrooms.">
                    <figcaption>Teachers and staff in front of the main building.</figcaption>
                </figure>
            </div>
        </section>

        <section id="admissions" class="section">
            <div class="container">
                <h2><?= $yearLabel !== '' ? 'Enroll for ' . $yearLabel : 'Enroll' ?></h2>
                <div class="enroll-grid">
                <div>
                    <?php if ($formOpen) : ?>
                    <p class="section__intro"><?= $early ? 'This is early registration: it saves the learner\'s place, and the school confirms enrollment later. ' : '' ?>Fill in the form in six short steps. Nothing is paid online: the school will contact you to complete enrollment.</p>
                    <?php elseif ($window['state'] === 'upcoming') : ?>
                    <p class="section__intro">The online form opens on <?= $longDate($window['opens']) ?><?= $early ? ' for early registration' : '' ?>. You can also enroll in person at the school.</p>
                    <?php else : ?>
                    <p class="section__intro">The online form is closed. To enroll now, visit the school or contact the registrar.</p>
                    <?php endif; ?>
                    <p class="section__intro">Prepare the learner's PSA birth certificate, latest report card (SF9) and, if transferring, transfer credentials. You can also bring them to the school.</p>
                    <p class="section__intro">Already applied? <a href="/enroll_status.php">Check your application status</a>.</p>
                </div>

                <?php if ($formOpen) : ?>
                <div class="wizard" id="enroll-form">
                    <div class="wizard__progress" style="--progress: 0%;"></div>
                    <div class="wizard__steps" aria-hidden="true">
                        <div class="wizard__step wizard__step--active">1</div>
                        <div class="wizard__step">2</div>
                        <div class="wizard__step">3</div>
                        <div class="wizard__step">4</div>
                        <div class="wizard__step">5</div>
                        <div class="wizard__step">6</div>
                    </div>

                    <form id="wizardForm" novalidate>
                        <div data-wizard-step="0">
                            <h3 class="h4">Step 1 of 6: Learner</h3>
                            <p class="form-note">Answer every question unless it says (optional).</p>
                            <div class="form-field">
                                <label for="first_name">First name</label>
                                <input type="text" id="first_name" name="first_name" maxlength="60" required data-error="Enter the learner's first name" autocomplete="given-name">
                            </div>
                            <div class="form-field">
                                <label for="middle_name">Middle name (optional)</label>
                                <input type="text" id="middle_name" name="middle_name" maxlength="60" autocomplete="additional-name">
                            </div>
                            <div class="form-field">
                                <label for="last_name">Last name</label>
                                <input type="text" id="last_name" name="last_name" maxlength="60" required data-error="Enter the learner's last name" autocomplete="family-name">
                            </div>
                            <div class="form-field">
                                <label for="name_suffix">Suffix (optional)</label>
                                <input type="text" id="name_suffix" name="name_suffix" maxlength="10" placeholder="e.g. Jr.">
                            </div>
                            <div class="form-field">
                                <label for="lrn">Learner Reference Number (LRN) (optional)</label>
                                <input type="text" id="lrn" name="lrn" data-check="lrn" data-error="The LRN is 12 digits, for example 123456789012" inputmode="numeric" pattern="[0-9]{12}" maxlength="12" autocomplete="off" placeholder="12 digits" aria-describedby="lrn-hint">
                                <p class="form-note" id="lrn-hint">On the learner's report card (SF9). Leave blank if the learner has never been enrolled in a Philippine school.</p>
                            </div>
                            <fieldset class="form-field form-group date-input" aria-describedby="birth_date-hint">
                                <legend id="birth_date-legend">Date of birth</legend>
                                <p class="form-note" id="birth_date-hint">For example, 27 3 2012</p>
                                <div class="date-input__boxes">
                                    <div><label for="birth_day">Day</label><input type="text" id="birth_day" inputmode="numeric" maxlength="2" autocomplete="bday-day" required data-date-part data-error="Enter the date of birth: day, month and year"></div>
                                    <div><label for="birth_month">Month</label><input type="text" id="birth_month" inputmode="numeric" maxlength="2" autocomplete="bday-month" required data-date-part data-error="Enter the date of birth: day, month and year"></div>
                                    <div class="date-input__year"><label for="birth_year">Year</label><input type="text" id="birth_year" inputmode="numeric" maxlength="4" autocomplete="bday-year" required data-date-part data-error="Enter the date of birth: day, month and year"></div>
                                </div>
                                <input type="hidden" id="birth_date" name="birth_date">
                            </fieldset>
                            <div class="form-field">
                                <label for="sex">Sex</label>
                                <select id="sex" name="sex" required data-error="Select the learner's sex">
                                    <option value="">Select&hellip;</option>
                                    <option value="Male">Male</option>
                                    <option value="Female">Female</option>
                                </select>
                            </div>
                            <div class="form-field">
                                <label for="birthplace">Birthplace</label>
                                <input type="text" id="birthplace" name="birthplace" maxlength="150" required data-error="Enter the learner's birthplace" placeholder="Municipality or city, province">
                            </div>
                            <div class="form-field">
                                <label for="laddress">Home address</label>
                                <input type="text" id="laddress" name="laddress" maxlength="200" required data-error="Enter the home address" placeholder="e.g. Batu-Batu, Poblacion">
                            </div>
                            <div class="form-field">
                                <label for="etype">The learner is</label>
                                <select id="etype" name="etype" required data-error="Select whether the learner is new, transferring, returning or continuing">
                                    <option value="">Select&hellip;</option>
                                    <option value="New">New to this school (for example, entering Grade 7)</option>
                                    <option value="Transferee">Transferring from another school</option>
                                    <option value="Returning">Returning after a break (balik-aral)</option>
                                    <option value="Continuing">Already studying here, moving up a grade</option>
                                </select>
                            </div>
                            <div class="form-field">
                                <label for="grade_level">Grade level to enroll</label>
                                <select id="grade_level" name="grade_level" required data-error="Select the grade level">
                                    <option value="">Select&hellip;</option>
                                    <optgroup label="Junior High School">
                                        <option value="Grade 7">Grade 7</option>
                                        <option value="Grade 8">Grade 8</option>
                                        <option value="Grade 9">Grade 9</option>
                                        <option value="Grade 10">Grade 10</option>
                                    </optgroup>
                                    <optgroup label="Senior High School">
                                        <option value="Grade 11">Grade 11</option>
                                        <option value="Grade 12">Grade 12</option>
                                    </optgroup>
                                </select>
                            </div>
                            <fieldset class="form-field form-group" id="shs-fields" hidden disabled>
                                <legend>Senior High School</legend>
                                <div class="form-field">
                                    <label for="shs_semester">Semester</label>
                                    <select id="shs_semester" name="shs_semester" required data-error="Select the semester">
                                        <option value="">Select&hellip;</option>
                                        <option value="1">First semester</option>
                                        <option value="2">Second semester</option>
                                    </select>
                                </div>
                                <div class="form-field">
                                    <label for="shs_track">Track</label>
                                    <select id="shs_track" name="shs_track" required data-error="Select the track">
                                        <option value="">Select&hellip;</option>
                                        <option value="Academic">Academic</option>
                                        <option value="TechPro">Technical-Professional (Tech-Pro)</option>
                                    </select>
                                </div>
                                <div class="form-field">
                                    <label for="shs_strand">Strand or elective (optional)</label>
                                    <input type="text" id="shs_strand" name="shs_strand" maxlength="100">
                                </div>
                            </fieldset>
                            <input type="hidden" name="school_year" value="<?= htmlspecialchars($schoolYear, ENT_QUOTES) ?>">
                        </div>
                        <div data-wizard-step="1" hidden>
                            <h3 class="h4">Step 2 of 6: About the learner</h3>
                            <p class="form-note">The same questions as DepEd's enrollment form (BEEF). Answer what you know; all are optional. The school uses them only for enrollment and the learner's DepEd record.</p>
                            <div class="form-field">
                                <label for="psa_cert_no">PSA birth certificate number (optional)</label>
                                <input type="text" id="psa_cert_no" name="psa_cert_no" maxlength="30" autocomplete="off">
                            </div>
                            <div class="form-field">
                                <label for="mother_tongue">Mother tongue (optional)</label>
                                <input type="text" id="mother_tongue" name="mother_tongue" maxlength="60" placeholder="e.g. Tausug, Sinama, Tagalog">
                            </div>
                            <div class="form-field">
                                <label for="religion">Religion (optional)</label>
                                <input type="text" id="religion" name="religion" maxlength="60">
                            </div>
                            <fieldset class="form-field form-group">
                                <legend>Does the learner belong to an Indigenous Peoples (IP) community? (optional)</legend>
                                <label><input type="radio" name="is_ip" value="yes"> Yes</label>
                                <label><input type="radio" name="is_ip" value="no"> No</label>
                                <label for="ip_group">If yes, which community</label>
                                <input type="text" id="ip_group" name="ip_group" maxlength="100">
                            </fieldset>
                            <fieldset class="form-field form-group">
                                <legend>Is the family a 4Ps beneficiary? (optional)</legend>
                                <label><input type="radio" name="is_4ps" value="yes"> Yes</label>
                                <label><input type="radio" name="is_4ps" value="no"> No</label>
                                <label for="household_4ps_id">If yes, 4Ps household ID</label>
                                <input type="text" id="household_4ps_id" name="household_4ps_id" maxlength="30" autocomplete="off">
                            </fieldset>
                            <fieldset class="form-field form-group">
                                <legend>Permanent address (optional)</legend>
                                <label><input type="checkbox" name="same_address" value="1"> Same as the home address</label>
                                <label for="permanent_address">Or write it here</label>
                                <input type="text" id="permanent_address" name="permanent_address" maxlength="200">
                            </fieldset>
                            <fieldset class="form-field form-group">
                                <legend>Does the learner have a disability or need special education support? (optional)</legend>
                                <label><input type="radio" name="has_disability" value="yes"> Yes</label>
                                <label><input type="radio" name="has_disability" value="no"> No</label>
                                <label for="disability_detail">If yes, tell us briefly so we can prepare</label>
                                <input type="text" id="disability_detail" name="disability_detail" maxlength="200">
                            </fieldset>
                        </div>
                        <div data-wizard-step="2" hidden>
                            <h3 class="h4">Step 3 of 6: Parent or guardian</h3>
                            <div class="form-field">
                                <label for="pname">Parent or guardian name <span class="form-note">(we text updates to this person)</span></label>
                                <input type="text" id="pname" name="pname" maxlength="100" required data-error="Enter the parent or guardian's name" autocomplete="name">
                            </div>
                            <div class="form-field">
                                <label for="pcontact">Mobile number</label>
                                <p class="form-note" id="pcontact-hint">A Philippine mobile number, for example 0917 123 4567. We send application updates to it by text message.</p>
                                <input type="tel" id="pcontact" name="pcontact" maxlength="20" required inputmode="tel" autocomplete="tel" aria-describedby="pcontact-hint" data-check="mobile" data-error="Enter a mobile number like 0917 123 4567">
                            </div>
                            <div class="form-field">
                                <label for="pemail">Email (optional)</label>
                                <input type="email" id="pemail" name="pemail" maxlength="254" autocomplete="email" data-check="email" data-error="Enter an email address like name@example.com, or leave it empty">
                            </div>
                            <p class="form-note">For the learner's DepEd record:</p>
                            <div class="form-field">
                                <label for="father_name">Father's name (optional)</label>
                                <input type="text" id="father_name" name="father_name" maxlength="100">
                            </div>
                            <div class="form-field">
                                <label for="father_contact">Father's mobile number (optional)</label>
                                <input type="tel" id="father_contact" name="father_contact" maxlength="20" inputmode="tel" data-check="mobile" data-error="Enter the father's number like 0917 123 4567, or leave it empty">
                            </div>
                            <div class="form-field">
                                <label for="mother_name">Mother's maiden name (optional)</label>
                                <input type="text" id="mother_name" name="mother_name" maxlength="100">
                            </div>
                            <div class="form-field">
                                <label for="mother_contact">Mother's mobile number (optional)</label>
                                <input type="tel" id="mother_contact" name="mother_contact" maxlength="20" inputmode="tel" data-check="mobile" data-error="Enter the mother's number like 0917 123 4567, or leave it empty">
                            </div>
                            <div class="form-field">
                                <label for="guardian_name">Legal guardian's name, if not a parent (optional)</label>
                                <input type="text" id="guardian_name" name="guardian_name" maxlength="100">
                            </div>
                            <div class="form-field">
                                <label for="guardian_contact">Guardian's mobile number (optional)</label>
                                <input type="tel" id="guardian_contact" name="guardian_contact" maxlength="20" inputmode="tel" data-check="mobile" data-error="Enter the guardian's number like 0917 123 4567, or leave it empty">
                            </div>
                        </div>
                        <div data-wizard-step="3" hidden>
                            <h3 class="h4">Step 4 of 6: Previous school</h3>
                            <div class="form-field">
                                <label for="pschool">Previous school (if any)</label>
                                <input type="text" id="pschool" name="pschool" maxlength="150" aria-describedby="pschool-hint" data-check="prev-school" data-error="Enter the previous school: it is needed for a transferee or a returning learner">
                                <p class="form-note" id="pschool-hint">Needed for a transferee or a returning learner. Leave blank if the learner has never been to school.</p>
                            </div>
                            <div class="form-field">
                                <label for="plastgrade">Last grade completed</label>
                                <input type="text" id="plastgrade" name="plastgrade" maxlength="100" required data-error="Enter the last grade the learner completed, for example Grade 6">
                            </div>
                            <div class="form-field">
                                <label for="prev_sy">Last school year completed (optional)</label>
                                <input type="text" id="prev_sy" name="prev_sy" maxlength="9" placeholder="e.g. 2025-2026" data-check="school-year" data-error="Write the school year like 2025-2026, or leave it empty">
                            </div>
                            <div class="form-field">
                                <label for="prev_school_id">Last school's DepEd School ID (optional)</label>
                                <input type="text" id="prev_school_id" name="prev_school_id" inputmode="numeric" maxlength="6" aria-describedby="prev_school_id-hint" data-check="school-id" data-error="A DepEd School ID is 6 digits. Leave it empty if you don't know it">
                                <p class="form-note" id="prev_school_id-hint">6 digits, printed on the report card (SF9).</p>
                            </div>
                        </div>
                        <div data-wizard-step="4" hidden>
                            <h3 class="h4">Step 5 of 6: Documents</h3>
                            <p class="form-note">Tick the documents you already have (optional). Bring them to the school; staff will check them when you enroll.</p>
                            <fieldset class="form-field form-group">
                                <legend>Documents you have</legend>
                                <label><input type="checkbox" id="doc_bc" name="doc_bc"> PSA birth certificate</label>
                                <label><input type="checkbox" id="doc_rc" name="doc_rc"> Report card (SF9)</label>
                                <label><input type="checkbox" id="doc_tc" name="doc_tc"> Transfer credentials</label>
                                <label><input type="checkbox" id="doc_other" name="doc_other"> Other required documents</label>
                            </fieldset>
                        </div>
                        <div data-wizard-step="5" hidden>
                            <h3 class="h4">Step 6 of 6: Check your answers and submit</h3>
                            <div id="answers" class="answers"></div>
                            <div class="privacy-notice">
                                <h4>How the school uses this information</h4>
                                <ul>
                                    <li>Only to enroll the learner and to keep their DepEd record (LIS and school forms).</li>
                                    <li>School staff see it. Religion, IP, 4Ps and disability answers are seen only by administrators and the learner's adviser.</li>
                                    <li>If the learner is not enrolled, the details are cleared after one year.</li>
                                    <li>You may ask to see, correct or erase it. <a href="/privacy.php#data-privacy">Read the privacy notice</a>.</li>
                                </ul>
                            </div>
                            <div class="form-field">
                                <label><input type="checkbox" id="privacy_consent" name="privacy_consent" value="1" required data-error="Tick the box to agree to the privacy notice"> I am the learner's parent or guardian, the information is true, and I agree to the school using it as described above (Data Privacy Act, RA 10173).</label>
                            </div>
                            <p>Nothing is paid online. The school will contact you to complete enrollment.</p>
                            <div id="wizardResult" class="wizard-result" role="status" aria-live="polite"></div>
                        </div>

                        <!-- Honeypot: hidden from people, filled in by bots -->
                        <input type="text" name="website_url" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;opacity:0;height:0;width:0;" aria-hidden="true">
                        <div class="wizard__nav">
                            <button type="button" class="btn btn--ghost" data-wizard-prev>Back</button>
                            <button type="button" class="btn btn--primary" data-wizard-next>Next</button>
                            <button type="submit" class="btn btn--primary" style="display: none;" id="wizardSubmit">Submit Application</button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>
                </div>
            </div>
        </section>

        <section id="news" class="section" aria-labelledby="news-title">
            <div class="container">
                <h2 id="news-title">News and events</h2>
                <div class="news-layout">
                    <div>
                        <h3 class="news-heading">Latest news</h3>
                        <div id="newsList" class="news-list" aria-live="polite"><p class="news-empty">Loading announcements&hellip;</p></div>
                    </div>
                    <div>
                        <h3 class="news-heading">Upcoming events</h3>
                        <ul id="eventList" class="event-list" aria-live="polite"><li class="news-empty">Loading events&hellip;</li></ul>
                    </div>
                </div>
            </div>
        </section>

        <section id="about" class="section">
            <div class="container">
                <h2>About the school</h2>
                <div class="prose">
                    <p>The school was built so that young people from the coastal and farming communities of Panglima Sugala could finish high school close to home, without travelling to Bongao. It began as a barangay high school and became a national high school under DepEd in 1982.</p>
                    <p>Besides the DepEd curriculum for Junior High School (Grades 7&ndash;10) and Senior High School (Grades 11&ndash;12), the school runs technical-vocational training with TESDA to build local livelihood skills. Learners take part in municipal and provincial events, sharing the traditions of the Muslim Filipino communities of Tawi-Tawi.</p>
                </div>

                <h3>School facts</h3>
                <dl class="facts">
                    <dt>DepEd School ID</dt><dd>305053</dd>
                    <dt>Grades</dt><dd>7 to 12 (Junior and Senior High School)</dd>
                    <dt>Division</dt><dd>DepEd Tawi-Tawi Schools Division</dd>
                    <dt>Address</dt><dd>Batu-Batu, Poblacion, Panglima Sugala, Tawi-Tawi, BARMM</dd>
                    <dt>National high school since</dt><dd>14 November 1982 (Batas Pambansa Blg. 290)</dd>
                </dl>

                <h3>History</h3>
                <ol class="history">
                    <li>
                        <span class="history__year">Before 1979</span>
                        <p>Batu-Batu is the capital of Tawi-Tawi until the provincial government moves to Bongao in 1979.</p>
                    </li>
                    <li>
                        <span class="history__year">14 November 1982</span>
                        <p>Batas Pambansa Blg. 290 converts Batu-Batu Barangay High School in Balimbing, Tawi-Tawi, into Batu-Batu National High School.</p>
                        <p class="small">Source: Supreme Court E-Library, B.P. Blg. 290.</p>
                    </li>
                    <li>
                        <span class="history__year">4 July 1991</span>
                        <p>The municipality of Balimbing is renamed Panglima Sugala. The barangay and the school keep the name Batu-Batu.</p>
                    </li>
                    <li>
                        <span class="history__year">Today</span>
                        <p>A public high school for Grades 7 to 12 under the Tawi-Tawi Schools Division Office. Learners can enroll online or in person.</p>
                    </li>
                </ol>

                <h3>School life</h3>
                <div class="photos">
                    <figure>
                        <img src="assets/images/graduation-640.webp" width="640" height="480" loading="lazy" alt="Graduates on stage under the school seal at the 52nd graduation exercises.">
                        <figcaption>52nd graduation exercises and 4th moving-up ceremony.</figcaption>
                    </figure>
                    <figure>
                        <img src="assets/images/baccalaureate-720.webp" width="720" height="540" loading="lazy" alt="Learners and teachers in pink and white seated on stage below a baccalaureate service banner.">
                        <figcaption>Joint baccalaureate service and recognition day.</figcaption>
                    </figure>
                    <figure>
                        <img src="assets/images/tvet-scholars-720.webp" width="720" height="405" loading="lazy" alt="Trainees and staff behind a table with a Bangsamoro Scholarship Program for TVET banner.">
                        <figcaption>Training induction for the Bangsamoro Scholarship Program for TVET.</figcaption>
                    </figure>
                    <figure>
                        <img src="assets/images/school-garden-600.webp" width="600" height="802" loading="lazy" alt="A flower garden with potted plants in front of the school's classroom building.">
                        <figcaption>The garden in front of the classrooms.</figcaption>
                    </figure>
                </div>

                <h3>Our community</h3>
                <div class="split">
                    <div class="prose">
                        <p>Tawi-Tawi is the Philippines&rsquo; southernmost province: islands, a maritime way of life, and Sama, Jama Mapun, Badjao and Tausug communities.</p>
                        <p>Barangay Batu-Batu has 3,936 residents, Panglima Sugala 52,657 and Tawi-Tawi 482,645 (2024 Census, Philippine Statistics Authority).</p>
                    </div>
                    <figure>
                        <img src="assets/images/bud-bongao-800.webp" width="800" height="601" loading="lazy" alt="Bud Bongao, a forested peak rising behind stilt houses over the water.">
                        <figcaption>Bud Bongao, Tawi-Tawi.</figcaption>
                    </figure>
                </div>

                <details class="deped">
                    <summary>DepEd mission, vision and core values</summary>
                    <h4>Mission</h4>
                    <p>To protect and promote the right of every Filipino to quality, equitable, culture-based, and complete basic education that makes them globally competitive, fosters a deep sense of patriotism and national pride, and prepares them for productive civic engagement and meaningful participation in the broader community.</p>
                    <h4>Vision</h4>
                    <p>Filipinos who love their country and whose values and competencies enable them to realize their full potential and contribute meaningfully to building the nation.</p>
                    <h4>Core values</h4>
                    <p>Maka-Diyos (God-loving), Maka-tao (people-oriented), Makakalikasan (nature-loving), Makabansa (nation-loving).</p>
                    <p class="small soft">Source: <a href="https://www.deped.gov.ph/about-deped/vision-mission-core-values-and-mandate" target="_blank" rel="noopener">DepEd Vision, Mission, Core Values and Mandate</a>.</p>
                </details>
            </div>
        </section>

        <section class="section signin" aria-labelledby="signin-title">
            <div class="container">
                <div>
                    <h2 id="signin-title">Students, teachers and staff</h2>
                    <p>Sign in to SmartCampus to see grades, attendance, class schedules and announcements.</p>
                </div>
                <a href="/app/" class="btn btn--primary">Sign in to SmartCampus</a>
            </div>
        </section>

        <section id="contact" class="section">
            <div class="container">
                <h2>Contact</h2>
                <dl class="contact-list">
                    <div>
                        <dt>Enrollment decisions, learner records, school policies and complaints</dt>
                        <dd>Batu-Batu National High School, through the DepEd Tawi-Tawi Schools Division Office: <a href="tel:+63629924151">(062) 992-4151</a></dd>
                    </div>
                    <div>
                        <dt>Online form, application status and website problems</dt>
                        <dd>SmartCampus project team: <a href="mailto:batubatucampus@gmail.com">batubatucampus@gmail.com</a></dd>
                    </div>
                </dl>
                <h3>Where we are</h3>
                <p>Batu-Batu, Poblacion, Panglima Sugala, Tawi-Tawi, BARMM, Philippines. <a href="https://www.openstreetmap.org/?mlat=4.7&amp;mlon=119.9#map=14/4.7/119.9" target="_blank" rel="noopener">Open the map</a></p>
                <p class="small soft">The SmartCampus team runs this website and is not part of the school. For anything about enrollment decisions or learner records, contact the school.</p>
            </div>
        </section>
    </main>

    <footer class="site-footer on-dark">
        <div class="container">
            <div class="footer-grid">
                <div>
                    <h2>Batu-Batu National High School</h2>
                    <p>Public high school, Grades 7 to 12. Panglima Sugala, Tawi-Tawi, BARMM.</p>
                    <ul>
                        <li><a href="/enroll_status.php">Check application status</a></li>
                        <li><a href="/citizens_charter.php">Citizen&rsquo;s Charter</a></li>
                        <li><a href="/privacy.php">Privacy and accessibility</a></li>
                    </ul>
                </div>
                <div>
                    <h2>SmartCampus project team</h2>
                    <ul>
                        <li>Al-Khalid I. Kadil</li>
                        <li>Fatima Jahara Mendoza</li>
                        <li>James Kenneth Cagang</li>
                        <li>Avon Madali</li>
                        <li>Safry Manalo</li>
                    </ul>
                </div>
                <div>
                    <h2>Reading help</h2>
                    <div class="footer-a11y">
                        <button class="btn btn--ghost" id="a11yHc" type="button" aria-pressed="false">High contrast</button>
                        <button class="btn btn--ghost" id="a11yLarge" type="button" aria-pressed="false">Larger text</button>
                    </div>
                </div>
            </div>
            <p class="footer-base">&copy; 2026 Batu-Batu National High School. Sources: DepEd, Supreme Court E-Library (B.P. Blg. 290), PSA 2024 Census.</p>
        </div>
    </footer>

    <script src="/js/main.js" defer></script>
    <script src="/js/stepper.js" defer></script>
    <script src="/js/enhancements.js" defer></script>
    <script src="/js/news.js" defer></script>
<script>
(function(){
  var btn = document.querySelector('.top-nav__toggle-label');
  var cb = document.getElementById('navToggle');
  if (btn && cb) {
    btn.addEventListener('click', function(e){
      e.preventDefault();
      cb.checked = !cb.checked;
      btn.setAttribute('aria-expanded', cb.checked ? 'true' : 'false');
    });
  }
})();
</script>
</body>
</html>
