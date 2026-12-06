# Project guide

## Workflow
- Plan briefly before multi-file changes. Small commits on a feature branch, never on main.
- Debug: reproduce -> find root cause -> minimal fix -> re-run the check that failed. Never say "fixed" without running it.
- Before saying done, run the checks below and report the real output.
- If a command fails twice the same way, stop and report instead of looping.

## Security (non-negotiable)
- Never read, print, edit or commit .env* files or secrets. Use env vars; keep .env.example current.
- Validate all input server-side. Parameterized queries only. No secrets or service-role keys in client code.
- Auth + authorization checks on every protected route/endpoint.
- Never touch production data. Schema changes only via migration files I review.

## Quality bar
- Handle loading, empty and error states. No leftover console.log, dead code or unexplained TODOs.
- Mobile-first, responsive, accessible (labels, contrast, keyboard, alt text).
- Small readable functions, clear names, comments only for non-obvious "why". Match existing conventions.

## Phone limits (Termux)
- If a full local build runs out of memory, rely on typecheck + lint and verify the build on a Vercel preview.
- Avoid heavy parallel processes.

## Design tokens (source of truth: public/css/tokens.css, served as /css/tokens.css)
- Colors: --ink-deep #0A1420 (background), --tide-teal #0E4F4F, --sun-gold #F4B400 (primary/accent), --reef-coral #E8734A (alerts/destructive), --sand #EDE6D6 (text on dark), --foam #CFE8E4 (dividers/low emphasis). Staff panels: #0F1D2C / #14263A, borders #1F3247, muted text #9DB0B4. Text must meet WCAG AA (4.5:1).
- Fonts: display --font-display (Fraunces), body --font-body (Inter), utility/numbers --font-utility (IBM Plex Mono).
- Spacing / radius: --space-1..5 = 4/8/16/24/48px; --radius-1..4 = 2/6/12/24px; elevation --elev-1..3. Touch targets >= 44px.
- New pages link /css/tokens.css and use var(--token) — no new hard-coded palettes.

## Stack: PHP + PostgreSQL
- Checks: `php -l` on every changed file; run the project's test script if one exists.
- PDO prepared statements only; password_hash/password_verify; CSRF token on forms; escape output with htmlspecialchars.
- Regenerate session id on login; secure cookie flags.
- Schema changes as numbered SQL files in migrations/.
