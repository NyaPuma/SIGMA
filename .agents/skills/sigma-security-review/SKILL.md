---
name: SIGMA Security Review
description: Use when reviewing or changing authentication, RBAC, user-owned records, API tokens, validation, file uploads, public QR ticket flows, database queries, or rendered HTML/JavaScript.
---

# SIGMA security review

Treat every HTTP request, identifier, uploaded file, database value, and external AI
response as untrusted. A hidden button or a disabled form control is not authorization.

## Trust boundaries to inspect

- **Authentication:** distinguish session-authenticated web requests from bearer-token API
  requests. Follow the actual middleware and token implementation; do not assume JWT.
- **Authorization:** verify route middleware and the relevant Policy for every read,
  create, update, delete, assignment, approval, and export. Check record ownership and
  relationships to prevent IDOR and privilege escalation.
- **Validation:** use the appropriate Form Request or existing validation service.
  Validate allowlisted enum values, numeric limits, ownership, file metadata, and state
  transitions server-side.
- **Mass assignment:** review model `$fillable`, DTO construction, and explicit update
  fields. Never pass an unrestricted request payload into a model write.
- **Uploads:** reuse the shared upload policy (currently `App\Support\PhotoUploadPolicy`
  for ticket photos) and verify MIME, size, dimensions, storage visibility, and download
  authorization.
- **Public flows:** treat QR/public ticket routes as anonymous endpoints. Expose only
  fields needed by the reporter; do not reveal sequential internal IDs, inventory
  metadata, user details, or unrelated equipment history.
- **Rendering:** keep Blade's escaped output by default. Audit every raw Blade echo.
  In JavaScript, use the existing escaping utilities (for example
  `resources/js/utils/escape.js`) and avoid inserting untrusted values into
  `innerHTML`.
- **Queries and logs:** use parameterized Eloquent/query-builder operations; review raw
  SQL carefully. Never log passwords, API tokens, secrets, or unnecessary personal data.

## Required verification

For a security-sensitive change, add or update tests under `tests/Security`,
`tests/Authorization`, and/or the affected `tests/Feature` suite. Cover both allowed
and denied access, including another user's record and each relevant role. Check API
and web entry points separately when both exist.

Do not weaken rate limits, token expiry, authorization policies, security headers,
upload constraints, or CI checks merely to make a test pass. Describe any remaining
unverified production-database or browser behaviour explicitly.
