# Security audit tooling

Reproducible helpers for auditing the repository's GitHub security alerts.

## `github_alerts.py`

Exports every code-scanning alert, deduplicates them into findings and writes a
summary. Authentication is delegated to the GitHub CLI already configured in
the environment; the tool never reads, prints or stores tokens.

```bash
# Full export from GitHub (all open alerts, paginated)
python3 tools/security/github_alerts.py --repo NyaPuma/SIGMA --out /tmp/security --commit "$(git rev-parse HEAD)"

# Re-analyse a previous export without calling GitHub
python3 tools/security/github_alerts.py --repo NyaPuma/SIGMA --offline /tmp/security/code_scanning_alerts.json
```

Outputs go to `--out` (never into the repository): the raw alert JSON, a
deduplicated findings file and `summary.md`.

## Triage register

Latest export (2026-12-15): 8 open code-scanning alerts, all Trivy findings
for CVE-2026-151128/151129 in the base image's Perl 5.40.1 packages; CodeQL
reports 0. (The 998 alerts open on 2026-12-13 were dismissed that day as
findings with no applicable fix; see below.) The register below records
every manual decision so it is never re-done blindly.

| Item | Evidence | Decision |
|---|---|---|
| `linux-libc-dev` kernel CVEs (previously 3367 alerts) | Container shares the host kernel; the package only ships userspace headers; removed from the runtime image | Fixed by hardening the image; host-kernel CVEs belong to the host OS updates |
| Build-only packages (`gcc`, `binutils`, `libc6-dev`, autotools) | Not needed at runtime; PHP and FrankenPHP keep running without them | Purged from the runtime image (measured 4488 -> 388 findings on the base image) |
| 9 alerts in the `.github/workflows/docker.yml:scan` category | That scan job no longer exists in `docker.yml`; the current scan runs in `trivy.yml` | Dismissed as `won't fix` (obsolete analysis category), documented per alert |
| CVE-2026-78661 (high), CVE-2026-97045 (medium) - `golang.org/x/net` in the FrankenPHP/Caddy binary | The newest upstream image available (`1.14.1-php8.6`) still ships `x/net` 0.63.0 while the fix is 0.64.0 | Fix unavailable upstream; keep open and reassess on the next FrankenPHP release |
| CVE-2026-151128 / CVE-2026-151129 (`Module::Load`) in `perl`, `perl-base`, `perl-modules-5.40`, `libperl5.40` 5.40.1-6+deb13u1 (8 alerts) | Debian has published no fixed perl version yet (`apt-cache policy` candidate == installed) and 1.14.1 is the newest FrankenPHP, so there is no package to upgrade to; nothing at runtime executes Perl (entrypoint is sh + php; PHP/FrankenPHP do not link libperl) | Fixed by removing Perl from the production image: purge `mailcap` + autoremove, then `dpkg --purge --force-remove-essential --force-depends` (a plain apt purge is blocked by the Essential/debconf chain). A build guard fails if a `perl` binary reappears. Verified on the base image: PHP and FrankenPHP still run, Trivy rescan reports 0 for both CVEs |
| Remaining OS-package CVEs | Inherited from the upstream base image; most without a Debian fix | Risk accepted and dismissed on 2026-12-13, see below |

### Risk-accepted dismissals (2026-12-13)

After the register above was written, the maintainer decided to dismiss the
remaining 998 alerts, all of them findings with **no fix this project can
apply**:

- OS packages inherited from the upstream base image for which Trivy reports
  no fixed version (`won't fix` with that evidence in each alert comment);
- the Go library CVEs inside the FrankenPHP/Caddy binary, whose fix is not
  shipped by any upstream release yet.

They were dismissed through the GitHub API with a per-alert comment and the
`won't fix` reason - never `false positive`, because the findings are real.
The full alert-by-alert manifest stays outside the repository (raw exports are
never committed).

**Important:** dismissed alerts do not reopen automatically. If a later base
image or upstream release carries a newer vulnerable version, GitHub opens a
*new* alert for the new fingerprint, but the dismissed one stays dismissed.
Re-run the export and compare against this register after every base-image
upgrade.

After a Docker build fix or a base-image upgrade, refresh the export and compare:

```bash
python3 tools/security/github_alerts.py --repo NyaPuma/SIGMA --out /tmp/security --commit "$(git rev-parse HEAD)"
```

## Classification scheme

Every unique finding gets one of these classes, with evidence:

| Class | Meaning | Action |
|---|---|---|
| A | Confirmed vulnerability (component present, vulnerable version, applicable) | Fix |
| B | False positive (scanner mis-association) | Dismiss with a technical reason |
| C | Not applicable to the scanned environment | Document; narrow exception only |
| D | Vulnerable but not directly exploitable (mitigations) | Document the mitigations |
| E | Fix unavailable | Document risk, monitor upstream |
| F | Manual investigation required | Keep open, state what must be verified |
| G | Duplicate or historical occurrence | Resolve the current finding first |

## Suppression policy

- No wildcard suppressions, no dismissed scanner, rule family, severity or
  vulnerability database.
- Every exception names the package and the CVE/GHSA, carries a technical
  justification and an expiry date, and is recorded in the audit report.
- Kernel CVEs reported against container headers (`linux-libc-dev`) are not
  exceptions to hide: the container shares the host kernel, so they are
  handled by the host operating-system update process and documented as such.
- `False positive` is never used for a real vulnerability without a fix.
