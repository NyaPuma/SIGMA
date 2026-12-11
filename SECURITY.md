# Security Policy

## Supported versions

SGM is a web application developed and deployed from this repository; it does not publish
versioned packages. Security fixes are applied to the `main` branch and to the most recent
release tag, when one exists.

| Version | Supported |
| ------- | --------- |
| `main` (latest) | :white_check_mark: |
| Older commits and tags | :x: |

## Reporting a vulnerability

Please **do not open a public issue** for a security problem.

- **Preferred:** GitHub private vulnerability reporting - open the repository's
  **Security** tab and choose **Report a vulnerability** (GitHub Security Advisories).
- **Alternative:** contact the maintainer listed in the repository profile.
- Include the affected commit or version, reproduction steps, the impact you observed,
  and any suggested fix.
- Never include real personal data, production credentials or customer data in a report.

What you can expect:

- acknowledgement within **5 business days**;
- an assessment and a remediation plan within **30 days** for confirmed issues;
- public credit in the advisory if you want it, after the fix is released.

## Scope

**In scope:** the application code in this repository - authentication, authorization,
input validation, file uploads, database queries, output rendering - and its shipped
configuration defaults.

**Out of scope:** vulnerabilities in third-party dependencies (report them upstream, but
we still want to know), and issues that require a compromised host, leaked deployment
secrets, or an already-privileged administrator account.

## How the application already protects data

- Opaque API tokens are stored as HMAC-SHA256 hashes; passwords are hashed with
  Laravel's hasher (Argon2id/Bcrypt).
- Policy-based authorization and FormRequest validation on every route.
- Parameterized queries, CSRF protection, security headers and rate limiting on
  sensitive endpoints.
- Append-only audit trail.
- Dependency audits (`composer audit --locked`, `npm audit`) and CI quality gates.
- Secrets come from the environment; `.env.docker` and `.env.docker.runtime` are
  git-ignored and never committed.
