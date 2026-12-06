#!/usr/bin/env python3
"""
Bereitet das Staging-Verzeichnis `site_src/` für den MkDocs-Material-Build von serviceanker.org vor.

- Kopiert Website-Quellen aus `website/` (DE/EN-Landingpage, Impressum, Datenschutz, Assets).
- Kopiert kuratierte Handbücher & Technik-Doku aus `docs/` und Projekt-Root (ohne interne `docs/features/`-Specs).
- Wandelt GitHub-Markdown-Alerts (`> [!NOTE]`, `> [!WARNING]`, ...) in MkDocs-Admonitions um.
- Passt relative Querverweise auf `docs/features/...` sauber auf das GitHub-Repository um, damit keine toten Links entstehen.
"""

from __future__ import annotations

import re
import shutil
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
WEBSITE_DIR = ROOT / "website"
DOCS_DIR = ROOT / "docs"
STAGING_DIR = ROOT / "site_src"
GITHUB_BLOB_BASE = "https://github.com/Hiosher/serviceanker/blob/main"

ALERT_MAP = {
    "NOTE": "note",
    "TIP": "tip",
    "IMPORTANT": "info",
    "WARNING": "warning",
    "CAUTION": "danger",
}

ALERT_HEADER_RE = re.compile(r"^>\s*\[!(NOTE|TIP|IMPORTANT|WARNING|CAUTION)\]\s*$")


def convert_github_alerts(text: str) -> str:
    lines = text.splitlines()
    out: list[str] = []
    i = 0
    while i < len(lines):
        match = ALERT_HEADER_RE.match(lines[i])
        if match:
            kind = ALERT_MAP[match.group(1)]
            out.append(f"!!! {kind}")
            i += 1
            while i < len(lines) and lines[i].startswith(">"):
                content = lines[i][1:]
                if content.startswith(" "):
                    content = content[1:]
                out.append(f"    {content}" if content else "")
                i += 1
            out.append("")
            continue
        out.append(lines[i])
        i += 1
    return "\n".join(out) + "\n"


def rewrite_links(text: str, rel_target: str) -> str:
    # Links auf docs/features/... oder database/migrations/... in der Roadmap / Tech-Doc auf GitHub zeigen lassen
    text = re.sub(
        r"\]\(\.\./database/([^)]+)\)",
        rf"]({GITHUB_BLOB_BASE}/database/\1)",
        text,
    )
    text = re.sub(
        r"\]\(\.\./README\.md\)",
        rf"]({GITHUB_BLOB_BASE}/README.md)",
        text,
    )
    text = re.sub(
        r"\]\(features/([^)]+)\)",
        rf"]({GITHUB_BLOB_BASE}/docs/features/\1)",
        text,
    )
    text = re.sub(
        r"\]\(features/\)",
        rf"]({GITHUB_BLOB_BASE}/docs/features)",
        text,
    )

    if rel_target.startswith("handbuch/benutzer/"):
        text = text.replace("](user_manual/", "](rollen/")
        text = text.replace("](modules/user/", "](module/")
    elif rel_target.startswith("handbuch/admin/"):
        text = text.replace("](modules/admin/", "](module/")

    return text


def copy_markdown(src: Path, rel_dest: str) -> None:
    dest = STAGING_DIR / rel_dest
    dest.parent.mkdir(parents=True, exist_ok=True)
    raw = src.read_text(encoding="utf-8")
    transformed = rewrite_links(convert_github_alerts(raw), rel_dest)
    dest.write_text(transformed, encoding="utf-8")


def main() -> None:
    if STAGING_DIR.exists():
        shutil.rmtree(STAGING_DIR)
    STAGING_DIR.mkdir(parents=True, exist_ok=True)

    # 1. Website-spezifische Seiten & Assets
    for item in WEBSITE_DIR.rglob("*"):
        if item.is_dir() or item.name == "prepare_docs.py":
            continue
        rel = item.relative_to(WEBSITE_DIR)
        dest = STAGING_DIR / rel
        dest.parent.mkdir(parents=True, exist_ok=True)
        if item.suffix.lower() == ".md":
            copy_markdown(item, str(rel).replace("\\", "/"))
        else:
            shutil.copy2(item, dest)

    # 2. Benutzer-Handbücher (Master, Rollen, Module)
    copy_markdown(DOCS_DIR / "USER_MANUAL.md", "handbuch/benutzer/USER_MANUAL.md")
    for f in sorted((DOCS_DIR / "user_manual").glob("*.md")):
        copy_markdown(f, f"handbuch/benutzer/rollen/{f.name}")
    for f in sorted((DOCS_DIR / "modules" / "user").glob("*.md")):
        copy_markdown(f, f"handbuch/benutzer/module/{f.name}")

    # 3. Admin-Handbücher (Master, Module)
    copy_markdown(DOCS_DIR / "ADMIN_MANUAL.md", "handbuch/admin/ADMIN_MANUAL.md")
    for f in sorted((DOCS_DIR / "modules" / "admin").glob("*.md")):
        copy_markdown(f, f"handbuch/admin/module/{f.name}")

    # 4. Technik, Betrieb & Governance
    for filename in [
        "TECHNICAL_DOCUMENTATION.md",
        "hardening.md",
        "PERMISSIONS.md",
        "architecture_decisions.md",
        "ai_guidelines.md",
        "gui_guidelines.md",
        "roadmap.md",
    ]:
        copy_markdown(DOCS_DIR / filename, f"technik/{filename}")

    # 5. Projekt-Dokumente aus dem Repository-Root
    for filename in [
        "CONTRIBUTING.md",
        "SECURITY.md",
        "CHANGELOG.md",
        "THIRD_PARTY_NOTICES.md",
    ]:
        copy_markdown(ROOT / filename, f"projekt/{filename}")

    # LICENSE als sauber formatierte Markdown-Seite einbinden
    license_raw = (ROOT / "LICENSE").read_text(encoding="utf-8")
    license_md = (
        "# GNU Affero General Public License v3.0 (AGPL-3.0-or-later)\n\n"
        "ServiceAnker ist Freie Software unter der **GNU AGPL-3.0-or-later**.\n\n"
        "```text\n"
        f"{license_raw.strip()}\n"
        "```\n"
    )
    license_dest = STAGING_DIR / "projekt" / "LICENSE.md"
    license_dest.parent.mkdir(parents=True, exist_ok=True)
    license_dest.write_text(license_md, encoding="utf-8")

    print(f"[OK] Staging-Verzeichnis '{STAGING_DIR}' erfolgreich aufgebaut.")


if __name__ == "__main__":
    main()
