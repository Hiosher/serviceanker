#!/usr/bin/env python3
"""
Bereitet das Staging-Verzeichnis `site_src/` für den MkDocs-Material-Build von serviceanker.org vor.

- Kopiert Website-Quellen aus `website/` (DE/EN-Landingpage, Impressum, Datenschutz, Assets).
- Kopiert kuratierte Handbücher, Technik- und Projekt-Dokumente aus `docs/` und Repository-Root.
- Wandelt GitHub-Markdown-Alerts (`> [!NOTE]`, `> [!WARNING]`, ...) in MkDocs-Admonitions um.
- Schreibt sämtliche relativen Markdown-Querverweise pfadbasiert auf die tatsächliche
  `site_src/`-Zielstruktur bzw. für nicht eingebundene Repository-Dateien sauber auf GitHub um.
- Übersetzt GFM-Überschriftenanker (`#...`) exakt auf die Unicode-Slugs von Python-Markdown (`toc`).
- Verifiziert abschließend alle Seiten-, Anker-, HTML-, Navigations- und GitHub-Links (Fail-Closed).
"""

from __future__ import annotations

import os
import posixpath
import re
import shutil
import sys
import unicodedata
from pathlib import Path
from urllib.parse import unquote

ROOT = Path(__file__).resolve().parent.parent
WEBSITE_DIR = ROOT / "website"
DOCS_DIR = ROOT / "docs"
STAGING_DIR = ROOT / "site_src"
MKDOCS_CONFIG = ROOT / "mkdocs.yml"

GITHUB_REPO = "https://github.com/Hiosher/serviceanker"
GITHUB_BLOB_BASE = f"{GITHUB_REPO}/blob/main"
GITHUB_TREE_BASE = f"{GITHUB_REPO}/tree/main"

ALERT_MAP = {
    "NOTE": "note",
    "TIP": "tip",
    "IMPORTANT": "info",
    "WARNING": "warning",
    "CAUTION": "danger",
}

ALERT_HEADER_RE = re.compile(r"^>\s*\[!(NOTE|TIP|IMPORTANT|WARNING|CAUTION)\]\s*$")
FENCE_RE = re.compile(r"^(\s*)(`{3,}|~{3,})")
HEADING_RE = re.compile(r"^#{1,6}\s+(.*)$")

# Kombiniertes Token-Muster für eine Nicht-Codeblock-Zeile:
# 1. Standalone Inline-Code (`...`) zuerst, damit `[foo](bar)` innerhalb von Backticks unangetastet bleibt.
# 2. Markdown-Link `[label](target "optional title")`, wobei im Label selbst Inline-Code (`...`) erlaubt ist.
INLINE_TOKEN_RE = re.compile(
    r"(?P<code>(`+)(?!`)(?:(?!\2).)+?\2(?!`))"
    r"|(?P<link>(?P<bang>!?)\[(?P<label>(?:[^\[\]`]|`[^`]+`|\[[^\]]*\])*)\]\((?P<target>[^)\s]+)(?P<title>\s+\"[^\"]*\")?\))"
)
HTML_HREF_RE = re.compile(r"""<a\b[^>]*\bhref=(["'])([^"']+)\1""", re.IGNORECASE)
EXTERNAL_PREFIXES = ("http://", "https://", "mailto:", "tel:", "javascript:")


def normalize_posix(path_str: str) -> str:
    norm = posixpath.normpath(path_str.replace("\\", "/"))
    return "" if norm == "." else norm


def strip_markdown_inline(text: str) -> str:
    text = re.sub(r"`([^`]*)`", r"\1", text)
    text = re.sub(r"\[([^\]]+)\]\([^)]+\)", r"\1", text)
    text = re.sub(r"\*\*([^*]+)\*\*", r"\1", text)
    text = re.sub(r"\*([^*]+)\*", r"\1", text)
    return text.strip()


def gfm_slugify(heading: str) -> str:
    """GitHub-Flavored-Markdown-Slug (Unicode erhalten, jedes Leerzeichen -> '-', ohne '--' zu kollabieren)."""
    text = strip_markdown_inline(heading).lower()
    out: list[str] = []
    for ch in text:
        if ch == " ":
            out.append("-")
        elif ch == "-" or ch == "_" or ch.isalnum():
            out.append(ch)
    return "".join(out)


def mkdocs_unicode_slugify(heading: str) -> str:
    """Exakte Entsprechung zu `markdown.extensions.toc.slugify_unicode(value, '-')`."""
    value = unicodedata.normalize("NFKC", strip_markdown_inline(heading))
    value = re.sub(r"[^\w\s-]", "", value).strip().lower()
    return re.sub(r"[-\s]+", "-", value)


def iter_non_fenced_lines(text: str):
    """Liefert (line_index, line, in_fence) unter Beachtung auch eingerückter Fences (z. B. Tab-Blöcke)."""
    in_fence = False
    fence_char = ""
    fence_len = 0
    for idx, line in enumerate(text.splitlines()):
        m = FENCE_RE.match(line)
        if not in_fence:
            if m:
                fence_tok = m.group(2)
                in_fence = True
                fence_char = fence_tok[0]
                fence_len = len(fence_tok)
                yield idx, line, True
                continue
            yield idx, line, False
        else:
            stripped = line.lstrip()
            if stripped.startswith(fence_char * fence_len) and stripped.strip(fence_char).strip() == "":
                in_fence = False
            yield idx, line, True


def convert_github_alerts(text: str) -> str:
    lines = text.splitlines()
    out: list[str] = []
    in_fence = False
    fence_char = ""
    fence_len = 0
    i = 0
    while i < len(lines):
        line = lines[i]
        m = FENCE_RE.match(line)
        if not in_fence and m:
            fence_tok = m.group(2)
            in_fence = True
            fence_char = fence_tok[0]
            fence_len = len(fence_tok)
            out.append(line)
            i += 1
            continue
        if in_fence:
            stripped = line.lstrip()
            if stripped.startswith(fence_char * fence_len) and stripped.strip(fence_char).strip() == "":
                in_fence = False
            out.append(line)
            i += 1
            continue

        match = ALERT_HEADER_RE.match(line)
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
        out.append(line)
        i += 1
    return "\n".join(out) + "\n"


def build_heading_index(staged_files: list[str]) -> tuple[dict[str, set[str]], dict[str, dict[str, str]]]:
    """Baut je gestagter Markdown-Datei die exakten MkDocs-Slugs und GFM->MkDocs-Ankerzuordnungen auf."""
    valid_slugs: dict[str, set[str]] = {}
    gfm_to_mkdocs: dict[str, dict[str, str]] = {}

    for rel_site in staged_files:
        text = (STAGING_DIR / rel_site).read_text(encoding="utf-8")
        mk_set: set[str] = set()
        mapping: dict[str, str] = {}
        gfm_counts: dict[str, int] = {}
        mk_counts: dict[str, int] = {}

        for _, line, in_fence in iter_non_fenced_lines(text):
            if in_fence:
                continue
            m = HEADING_RE.match(line)
            if not m:
                continue
            raw_heading = m.group(1).strip()
            g_base = gfm_slugify(raw_heading)
            m_base = mkdocs_unicode_slugify(raw_heading)

            if g_base in gfm_counts:
                gfm_counts[g_base] += 1
                g_slug = f"{g_base}-{gfm_counts[g_base]}"
            else:
                gfm_counts[g_base] = 0
                g_slug = g_base

            if m_base in mk_counts:
                mk_counts[m_base] += 1
                m_slug = f"{m_base}_{mk_counts[m_base]}"
            else:
                mk_counts[m_base] = 0
                m_slug = m_base

            mk_set.add(m_slug)
            mapping[g_slug] = m_slug
            mapping[m_slug] = m_slug

        valid_slugs[rel_site] = mk_set
        gfm_to_mkdocs[rel_site] = mapping

    return valid_slugs, gfm_to_mkdocs


def rewrite_link_target(
    raw_target: str,
    orig_repo_rel: str | None,
    rel_site: str,
    repo_to_site: dict[str, str],
    gfm_to_mkdocs: dict[str, dict[str, str]],
) -> str:
    target = raw_target.strip()
    if not target or target.startswith(EXTERNAL_PREFIXES):
        return raw_target

    if "#" in target:
        path_part, fragment = target.split("#", 1)
        has_hash = True
    else:
        path_part, fragment = target, ""
        has_hash = False

    # Reiner Anker auf derselben Seite
    if not path_part:
        mapped = gfm_to_mkdocs.get(rel_site, {}).get(unquote(fragment), fragment)
        return f"#{mapped}"

    # Website-eigene Seiten (website/**) verwenden bereits site_src-relative Pfade
    if orig_repo_rel is None:
        if path_part.startswith("/"):
            return raw_target
        site_dir = posixpath.dirname(rel_site)
        resolved_site = normalize_posix(posixpath.join(site_dir, path_part))
        if has_hash and resolved_site in gfm_to_mkdocs:
            mapped = gfm_to_mkdocs[resolved_site].get(unquote(fragment), fragment)
            return f"{path_part}#{mapped}"
        return raw_target

    # Aus docs/ oder Repo-Root kopierte Datei: Zielpfad relativ zur Originaldatei im Repo auflösen
    orig_dir = posixpath.dirname(orig_repo_rel)
    resolved_repo = normalize_posix(posixpath.join(orig_dir, path_part))

    # Fall 1: Ziel ist ebenfalls Teil der MkDocs-Website -> exakter relativer Pfad in site_src/
    if resolved_repo in repo_to_site:
        target_site = repo_to_site[resolved_repo]
        cur_site_dir = posixpath.dirname(rel_site) or "."
        new_rel = posixpath.relpath(target_site, cur_site_dir)
        if has_hash:
            mapped = gfm_to_mkdocs.get(target_site, {}).get(unquote(fragment), fragment)
            return f"{new_rel}#{mapped}"
        return new_rel

    # Fall 2: Ziel existiert im Repository als Datei (z. B. app/, database/, Dockerfile, docs/features/*.md)
    repo_abs = ROOT / resolved_repo
    if not resolved_repo.startswith("..") and repo_abs.is_file():
        url = f"{GITHUB_BLOB_BASE}/{resolved_repo}"
        return f"{url}#{fragment}" if has_hash else url

    # Fall 3: Ziel existiert im Repository als Verzeichnis (z. B. docs/features/, docs/user_manual/)
    if not resolved_repo.startswith("..") and repo_abs.is_dir():
        url = f"{GITHUB_TREE_BASE}/{resolved_repo}"
        return f"{url}#{fragment}" if has_hash else url

    # Unauflösbarer Link bleibt unverändert und wird von validate_staged_site() gemeldet
    return raw_target


def rewrite_markdown_links(
    text: str,
    orig_repo_rel: str | None,
    rel_site: str,
    repo_to_site: dict[str, str],
    gfm_to_mkdocs: dict[str, dict[str, str]],
) -> str:
    def replace_token(match: re.Match[str]) -> str:
        if match.group("code") is not None:
            return match.group(0)
        bang = match.group("bang")
        label = match.group("label")
        target = match.group("target")
        title = match.group("title") or ""
        new_target = rewrite_link_target(target, orig_repo_rel, rel_site, repo_to_site, gfm_to_mkdocs)
        return f"{bang}[{label}]({new_target}{title})"

    out_lines: list[str] = []
    for _, line, in_fence in iter_non_fenced_lines(text):
        if in_fence:
            out_lines.append(line)
        else:
            out_lines.append(INLINE_TOKEN_RE.sub(replace_token, line))
    return "\n".join(out_lines) + "\n"


def validate_staged_site(
    staged_md_files: list[str],
    valid_slugs: dict[str, set[str]],
) -> list[str]:
    """Prüft alle Navigations-, Markdown-, Anker-, HTML- und GitHub-Links in `site_src/` (Fail-Closed)."""
    errors: list[str] = []
    link_count = 0

    # 1. mkdocs.yml nav-Vollständigkeit prüfen
    mkdocs_text = MKDOCS_CONFIG.read_text(encoding="utf-8")
    nav_files = set(re.findall(r":\s+([a-zA-Z0-9_./-]+\.md)\b", mkdocs_text))
    staged_set = set(staged_md_files)

    for nav_f in sorted(nav_files - staged_set):
        errors.append(f"[mkdocs.yml] Navigationsziel fehlt in site_src/: {nav_f}")
    for extra_f in sorted(staged_set - nav_files):
        errors.append(f"[mkdocs.yml] Gestagte Datei fehlt in nav: {extra_f}")

    # 2. Alle Links & Anker in allen gestagten Markdown-Dateien prüfen
    for rel_site in staged_md_files:
        text = (STAGING_DIR / rel_site).read_text(encoding="utf-8")
        site_dir = posixpath.dirname(rel_site)

        for line_no, line, in_fence in iter_non_fenced_lines(text):
            if in_fence:
                continue

            # Markdown-Links prüfen (Code-Spans überspringen)
            cleaned_for_html_parts: list[str] = []
            last_end = 0
            for tok in INLINE_TOKEN_RE.finditer(line):
                cleaned_for_html_parts.append(line[last_end:tok.start()])
                last_end = tok.end()
                if tok.group("code") is not None:
                    continue
                cleaned_for_html_parts.append(tok.group(0))

                link_count += 1
                target = tok.group("target").strip()
                if target.startswith(f"{GITHUB_BLOB_BASE}/"):
                    repo_rel = target[len(GITHUB_BLOB_BASE) + 1:].split("#", 1)[0]
                    if not (ROOT / repo_rel).is_file():
                        errors.append(f"[{rel_site}:{line_no + 1}] GitHub-Blob-Ziel fehlt im Repo: {target}")
                    continue
                if target.startswith(f"{GITHUB_TREE_BASE}/"):
                    repo_rel = target[len(GITHUB_TREE_BASE) + 1:].split("#", 1)[0]
                    if not (ROOT / repo_rel).is_dir():
                        errors.append(f"[{rel_site}:{line_no + 1}] GitHub-Tree-Ziel fehlt im Repo: {target}")
                    continue
                if target.startswith(EXTERNAL_PREFIXES):
                    continue

                if "#" in target:
                    path_part, fragment = target.split("#", 1)
                else:
                    path_part, fragment = target, ""

                if not path_part:
                    target_site = rel_site
                else:
                    if path_part.startswith("/"):
                        errors.append(f"[{rel_site}:{line_no + 1}] Absoluter Markdown-Link unzulässig: {target}")
                        continue
                    target_site = normalize_posix(posixpath.join(site_dir, path_part))
                    if target_site.startswith("..") or not (STAGING_DIR / target_site).is_file():
                        errors.append(
                            f"[{rel_site}:{line_no + 1}] Toter Markdown-Link: {target} (aufgelöst: {target_site})"
                        )
                        continue

                if fragment and target_site in valid_slugs:
                    if unquote(fragment) not in valid_slugs[target_site]:
                        errors.append(
                            f"[{rel_site}:{line_no + 1}] Toter Anker '#{fragment}' in {target_site}"
                        )

            cleaned_for_html_parts.append(line[last_end:])
            html_scan_line = "".join(cleaned_for_html_parts)

            # Roh-HTML <a href="..."> prüfen (unter MkDocs use_directory_urls=True)
            for hm in HTML_HREF_RE.finditer(html_scan_line):
                link_count += 1
                href = hm.group(2).strip()
                if not href or href.startswith(EXTERNAL_PREFIXES) or href.startswith("#"):
                    continue
                path_part = href.split("#", 1)[0].split("?", 1)[0]
                if path_part.endswith(".md"):
                    errors.append(
                        f"[{rel_site}:{line_no + 1}] Roh-HTML-Link endet auf .md (wird von MkDocs nicht umgeschrieben): {href}"
                    )
                    continue
                if path_part.startswith("/"):
                    resolved_url = normalize_posix(path_part.lstrip("/"))
                else:
                    url_dir = (
                        posixpath.dirname(rel_site)
                        if posixpath.basename(rel_site) == "index.md"
                        else rel_site[:-3]
                    )
                    resolved_url = normalize_posix(posixpath.join(url_dir, path_part))

                candidates = [
                    STAGING_DIR / resolved_url,
                    STAGING_DIR / resolved_url / "index.md",
                    STAGING_DIR / f"{resolved_url.rstrip('/')}.md",
                ]
                if not any(c.is_file() for c in candidates):
                    errors.append(
                        f"[{rel_site}:{line_no + 1}] Toter HTML-Link: {href} (aufgelöste URL: /{resolved_url})"
                    )

    if not errors:
        print(
            f"[OK] Link- & Anker-Verifikation bestanden "
            f"({len(staged_md_files)} Seiten, {link_count} geprüfte Links, 0 Fehler)."
        )
    return errors


def build_staging_entries() -> tuple[list[tuple[Path, str, str | None]], dict[str, str]]:
    """
    Liefert:
    - entries: Liste aus (src_abs_path, rel_site_dest, orig_repo_rel_or_None_for_website)
    - repo_to_site: Zuordnung Repo-relativer Pfad -> site_src-relativer Pfad
    """
    entries: list[tuple[Path, str, str | None]] = []
    repo_to_site: dict[str, str] = {}

    def register_repo_doc(src_rel: str, site_rel: str) -> None:
        norm_src = normalize_posix(src_rel)
        norm_site = normalize_posix(site_rel)
        entries.append((ROOT / norm_src, norm_site, norm_src))
        repo_to_site[norm_src] = norm_site

    # 1. Website-spezifische Markdown-Seiten (website/**)
    for item in sorted(WEBSITE_DIR.rglob("*.md")):
        rel = normalize_posix(str(item.relative_to(WEBSITE_DIR)))
        entries.append((item, rel, None))

    # 2. Benutzer-Handbücher (Master, Rollen, Module)
    register_repo_doc("docs/USER_MANUAL.md", "handbuch/benutzer/USER_MANUAL.md")
    for f in sorted((DOCS_DIR / "user_manual").glob("*.md")):
        register_repo_doc(f"docs/user_manual/{f.name}", f"handbuch/benutzer/rollen/{f.name}")
    for f in sorted((DOCS_DIR / "modules" / "user").glob("*.md")):
        register_repo_doc(f"docs/modules/user/{f.name}", f"handbuch/benutzer/module/{f.name}")

    # 3. Admin-Handbücher (Master, Module)
    register_repo_doc("docs/ADMIN_MANUAL.md", "handbuch/admin/ADMIN_MANUAL.md")
    for f in sorted((DOCS_DIR / "modules" / "admin").glob("*.md")):
        register_repo_doc(f"docs/modules/admin/{f.name}", f"handbuch/admin/module/{f.name}")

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
        register_repo_doc(f"docs/{filename}", f"technik/{filename}")

    # 5. Projekt-Dokumente aus dem Repository-Root
    for filename in [
        "CONTRIBUTING.md",
        "SECURITY.md",
        "CHANGELOG.md",
        "THIRD_PARTY_NOTICES.md",
        "CODE_OF_CONDUCT.md",
    ]:
        register_repo_doc(filename, f"projekt/{filename}")

    # LICENSE wird gesondert als Markdown-Codeblock gerendert, aber im Link-Mapping registriert
    repo_to_site["LICENSE"] = "projekt/LICENSE.md"

    return entries, repo_to_site


def main() -> None:
    if STAGING_DIR.exists():
        shutil.rmtree(STAGING_DIR)
    STAGING_DIR.mkdir(parents=True, exist_ok=True)

    # Statische Website-Assets kopieren (CSS, SVG, etc.)
    for item in sorted(WEBSITE_DIR.rglob("*")):
        if item.is_dir() or item.name == "prepare_docs.py" or item.suffix.lower() == ".md":
            continue
        rel = item.relative_to(WEBSITE_DIR)
        dest = STAGING_DIR / rel
        dest.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(item, dest)

    entries, repo_to_site = build_staging_entries()

    # Pass 1: Alle Markdown-Dateien kopieren & GitHub-Alerts konvertieren
    staged_md_files: list[str] = []
    for src_abs, rel_site, _ in entries:
        dest = STAGING_DIR / rel_site
        dest.parent.mkdir(parents=True, exist_ok=True)
        raw = src_abs.read_text(encoding="utf-8")
        dest.write_text(convert_github_alerts(raw), encoding="utf-8")
        staged_md_files.append(rel_site)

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
    staged_md_files.append("projekt/LICENSE.md")

    # Überschriften-Index (GFM -> MkDocs slugify_unicode) über alle gestagten Seiten erstellen
    valid_slugs, gfm_to_mkdocs = build_heading_index(staged_md_files)

    # Pass 2: Sämtliche relativen Links & Anker umschreiben
    for _, rel_site, orig_repo_rel in entries:
        dest = STAGING_DIR / rel_site
        current = dest.read_text(encoding="utf-8")
        rewritten = rewrite_markdown_links(current, orig_repo_rel, rel_site, repo_to_site, gfm_to_mkdocs)
        dest.write_text(rewritten, encoding="utf-8")

    # Pass 3: Strenge Link- & Anker-Verifikation (Fail-Closed)
    errors = validate_staged_site(staged_md_files, valid_slugs)
    if errors:
        print(f"[FEHLER] {len(errors)} fehlerhafte Verlinkungen in '{STAGING_DIR}' gefunden:", file=sys.stderr)
        for err in errors:
            print(f"  - {err}", file=sys.stderr)
        sys.exit(1)

    print(f"[OK] Staging-Verzeichnis '{STAGING_DIR}' erfolgreich aufgebaut.")


if __name__ == "__main__":
    main()
