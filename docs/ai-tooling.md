# Project-local AI tooling

This repository keeps reusable project knowledge in version control without committing
personal credentials or machine-specific MCP settings.

## Skills

OpenCode discovers the project skills from `.agents/skills/` (the Agent Skills
compatibility directory). They are intentionally split by task so the full instructions
are loaded only when needed:

| Skill | Use it for |
|---|---|
| `sigma-feature-delivery` | End-to-end feature work across the maintenance workflows |
| `sigma-security-review` | Authentication, authorization, privacy, validation, uploads, and output safety |
| `sigma-phpunit-quality` | PHPUnit tests, regression diagnosis, static analysis, and CI quality gates |
| `sigma-ui-localization` | Blade, Tailwind, Alpine, JavaScript modules, accessibility, and translations |
| `sigma-database-safety` | Schema changes, Eloquent relationships, indexes, and cross-database migration safety |

Keep `AGENTS.md` concise and always-on. Put detailed, repeatable procedures in the
relevant skill rather than duplicating them in every agent instruction file.

## MCP inventory

### Laravel Boost — recommended, currently disabled

The project contains an OpenCode v2 MCP entry in `opencode.jsonc`, intentionally
disabled until Laravel Boost is installed. Boost is the most relevant project MCP
because it understands the installed Laravel ecosystem and can expose application
metadata, database connections/schema and queries, application/browser logs, URL
resolution, and package-aware Laravel documentation search.

To install it locally:

```bash
composer require laravel/boost --dev
php artisan boost:install
```

During installation, select OpenCode and the MCP integration. Then inspect the generated
configuration and keep exactly one `laravel-boost` registration. If the registration in
`opencode.jsonc` is the one being used, change `disabled` to `false`. Verify it with:

```bash
opencode mcp list
```

The dependency is listed under Composer `suggest`, not `require-dev`, so a normal
`composer install` does not add a package or alter `composer.lock`. This is deliberate:
the MCP includes database-query and PHP execution capabilities, so it should be enabled
only in a developer environment with a local, disposable or otherwise approved database.
Never connect this MCP to production credentials or production data.

Use `php artisan boost:update` after package changes when you want to refresh Boost's
generated guidelines and skills. Review generated changes before committing them; do not
overwrite the repository's existing `AGENTS.md` guidance.

### Not enabled as project-wide MCPs

- **Postman MCP:** removed from the tracked Blackbox configuration because the repository
  has no Postman collection/environment and the server is not part of the OpenCode
  configuration. Add it to a personal Blackbox/OpenCode profile only when actively
  managing a Postman workspace or collection.
- **Context7 / GitHub:** keep these in user-level configuration when already available.
  Do not add duplicate project registrations or commit access tokens to the repository.
- **Browser automation:** do not keep a browser MCP permanently enabled without a
  browser-test workflow. Use the existing Vite build and PHPUnit/CI checks first; add
  Playwright only when the project adopts repeatable browser E2E tests.

## Configuration rules

- Keep personal API keys, OAuth tokens, local paths, and machine-specific settings out
  of tracked files.
- Prefer one framework-aware MCP over several overlapping Laravel/database MCPs.
- Keep high-impact tools disabled until their runtime dependency and safe local
  environment are verified.
- Skills are project knowledge, not permission to bypass tests, authorization, review,
  or change-control requirements.
