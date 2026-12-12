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
