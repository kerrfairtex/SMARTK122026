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
- Light, quiet palette (redesign 2026-12-15): page --paper, cards --surface, text --ink / --ink-2 / --muted, dividers --line, field borders --line-strong. ONE primary: --teal (buttons, links, current page; white text on it). --gold only for the focus ring (with an ink edge) and at most one highlight per screen — never white text on gold. Status only on tags/alerts, always with a word: --success / --warning / --danger with their -tint backgrounds. Legacy tokens (--ink-deep, --sun-gold, --reef-coral, --foam…) remain only for public pages not yet redesigned; don't use them in new work. Text must meet WCAG AA (4.5:1).
- Fonts: --font-display (Fraunces) for page and section headings only; --font-body (Inter) for everything else, numbers with font-variant-numeric: tabular-nums.
- Touch targets >= 44px.
- New pages link /css/tokens.css and use var(--token) — no new hard-coded palettes.

## Stack: PHP + PostgreSQL
- Checks: `php -l` on every changed file; run the project's test script if one exists.
- PDO prepared statements only; password_hash/password_verify; CSRF token on forms; escape output with htmlspecialchars.
- Regenerate session id on login; secure cookie flags.
- Schema changes as numbered SQL files in migrations/.
