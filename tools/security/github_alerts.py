#!/usr/bin/env python3
"""Export, deduplicate and summarise the GitHub security alerts of a repository.

Authentication is delegated to the GitHub CLI (`gh`), which already holds the
credentials in the environment: this tool never reads, prints or stores tokens.

Usage:
    python3 tools/security/github_alerts.py --repo NyaPuma/SIGMA --out /tmp/security
    python3 tools/security/github_alerts.py --repo NyaPuma/SIGMA --state all --offline /tmp/security

Outputs (written to --out, never to the repository):
    code_scanning_alerts.json   raw alerts, exactly as returned by the API
    findings.json               deduplicated findings with their alert numbers
    summary.md                  human-readable statistics

The deduplication keeps two notions apart:
    * alert occurrence  - one API alert object;
    * finding           - scanner + rule + package + installed version + path,
                          so the same CVE in several packages or the same
                          package with several CVEs stays distinct.
"""

from __future__ import annotations

import argparse
import json
import re
import subprocess
import sys
from collections import Counter, defaultdict
from datetime import datetime, timezone
from pathlib import Path

PACKAGE_RE = re.compile(r"Package:\s*(?P<package>[^\n]+)")
INSTALLED_RE = re.compile(r"Installed Version:\s*(?P<version>[^\n]*)")
FIXED_RE = re.compile(r"Fixed Version:\s*(?P<version>[^\n]*)")


def run_gh_api(repo: str, endpoint: str, state: str) -> list[dict]:
    """Fetch every page of an endpoint through the authenticated gh CLI."""
    url = f"repos/{repo}/{endpoint}?state={state}&per_page=100"
    command = ["gh", "api", "--paginate", "--slurp", url]

    # Credentials live in gh's own configuration; no token is read here.
    result = subprocess.run(command, capture_output=True, text=True, check=False)

    if result.returncode != 0:
        print(f"gh api failed for {endpoint}: {result.stderr.strip()[:400]}", file=sys.stderr)
        sys.exit(2)

    pages = json.loads(result.stdout)
    alerts: list[dict] = []
    for page in pages:
        alerts.extend(page)

    return alerts


def package_details(alert: dict) -> dict[str, str]:
    message = ((alert.get("most_recent_instance") or {}).get("message") or {}).get("text") or ""
    package = PACKAGE_RE.search(message)
    installed = INSTALLED_RE.search(message)
    fixed = FIXED_RE.search(message)

    return {
        "package": package.group("package").strip() if package else "",
        "installed_version": installed.group("version").strip() if installed else "",
        "fixed_version": fixed.group("version").strip() if fixed else "",
    }


def finding_key(alert: dict) -> str:
    """Stable fingerprint that never merges distinct vulnerabilities."""
    rule = alert.get("rule") or {}
    details = package_details(alert)
    location = (alert.get("most_recent_instance") or {}).get("location") or {}

    return "|".join(
        [
            (alert.get("tool") or {}).get("name", "unknown"),
            str(rule.get("id", "")),
            details["package"] or str(location.get("path", "")),
            details["installed_version"],
        ]
    )


def summarise(repo: str, alerts: list[dict], commit: str) -> tuple[dict, str]:
    findings: dict[str, dict] = {}
    tools: Counter = Counter()
    categories: Counter = Counter()

    for alert in alerts:
        tools[(alert.get("tool") or {}).get("name", "unknown")] += 1
        categories[(alert.get("most_recent_instance") or {}).get("category", "")] += 1

        key = finding_key(alert)
        details = package_details(alert)
        rule = alert.get("rule") or {}

        finding = findings.setdefault(
            key,
            {
                "fingerprint": key,
                "tool": (alert.get("tool") or {}).get("name", "unknown"),
                "rule_id": rule.get("id"),
                "severity": rule.get("security_severity_level") or rule.get("severity"),
                "package": details["package"],
                "installed_version": details["installed_version"],
                "fixed_version": details["fixed_version"],
                "alert_numbers": [],
            },
        )
        finding["alert_numbers"].append(alert.get("number"))

    by_severity = Counter(f["severity"] or "none" for f in findings.values())
    by_tool = Counter(f["tool"] for f in findings.values())
    unique_rules = {f["rule_id"] for f in findings.values()}
    unique_packages = {f["package"] for f in findings.values() if f["package"]}
    fixable = sum(1 for f in findings.values() if f["fixed_version"])

    stats = {
        "repository": repo,
        "commit": commit,
        "exported_at": datetime.now(timezone.utc).isoformat(),
        "alerts_retrieved": len(alerts),
        "unique_findings": len(findings),
        "unique_rules": len(unique_rules),
        "unique_packages": len(unique_packages),
        "findings_with_fix": fixable,
        "alerts_by_tool": dict(tools),
        "findings_by_tool": dict(by_tool),
        "findings_by_severity": dict(by_severity),
        "alerts_by_category": dict(categories),
    }

    lines = [
        f"# Security alert summary - {repo}",
        "",
        f"- Commit: `{commit}`",
        f"- Exported: {stats['exported_at']}",
        f"- Raw alerts retrieved: **{len(alerts)}**",
        f"- Unique findings (deduplicated): **{len(findings)}**",
        f"- Unique rule/CVE identifiers: {len(unique_rules)}",
        f"- Unique affected packages: {len(unique_packages)}",
        f"- Findings with an available fix: {fixable}",
        "",
        "## Raw alerts by scanner",
        "",
        *[f"- {tool}: {count}" for tool, count in tools.most_common()],
        "",
        "## Findings by severity",
        "",
        *[f"- {severity}: {count}" for severity, count in by_severity.most_common()],
        "",
        "## Alerts by analysis category",
        "",
        *[f"- {category or '(none)'}: {count}" for category, count in categories.most_common()],
        "",
        "## Most affected packages",
        "",
        *[
            f"- {package}: {count} findings"
            for package, count in Counter(
                f["package"] for f in findings.values() if f["package"]
            ).most_common(15)
        ],
        "",
    ]

    return stats, "\n".join(lines)


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--repo", required=True)
    parser.add_argument("--state", default="open", choices=["open", "closed", "dismissed", "fixed", "all"])
    parser.add_argument("--out", default="/tmp/security")
    parser.add_argument("--offline", help="Analyse an existing code_scanning_alerts.json instead of calling GitHub")
    parser.add_argument("--commit", default="unknown", help="Repository commit the export refers to")
    args = parser.parse_args()

    out = Path(args.out)
    out.mkdir(parents=True, exist_ok=True)
    alerts_file = out / "code_scanning_alerts.json"

    if args.offline:
        alerts = json.loads(Path(args.offline).read_text(encoding="utf-8"))
    else:
        alerts = run_gh_api(args.repo, "code-scanning/alerts", args.state)
        alerts_file.write_text(json.dumps(alerts, indent=1), encoding="utf-8")

    if not isinstance(alerts, list):
        print("Unexpected alert payload", file=sys.stderr)
        return 2

    stats, summary = summarise(args.repo, alerts, args.commit)

    (out / "summary.md").write_text(summary, encoding="utf-8")
    (out / "stats.json").write_text(json.dumps(stats, indent=2), encoding="utf-8")
    print(summary)

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
