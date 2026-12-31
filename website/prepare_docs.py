#!/usr/bin/env python3
r"""
Bereitet das zweisprachige Staging-Verzeichnis `site_src/` (`site_src/de/` & `site_src/en/`)
für den dualen MkDocs-Material-Build von serviceanker.org (`mkdocs.yml` & `mkdocs.en.yml`) vor.

- Kopiert Website-Quellen aus `website/` (DE-Root nach `site_src/de/`, `website/en/` nach `site_src/en/`,
  gemeinsame statische Assets in beide Bäume).
- Kopiert kuratierte Handbücher, Technik- und Projekt-Dokumente aus `docs/` (DE), `docs/en/` (EN)
  und Repository-Root in die jeweiligen Zielstrukturen.
- Wandelt GitHub-Markdown-Alerts (`> [!NOTE]`, `> [!WARNING]`, ...) in MkDocs-Admonitions um.
- Normalisiert GFM-/CommonMark-Listeneinrückungen (2/3/5/6 Leerzeichen) auf exakte 4er-Stufen
  (inkl. eingerückter Code-Fences und Fortsetzungszeilen in Listeneinträgen), damit Python-Markdown
  verschachtelte Inhaltsverzeichnisse und Listen korrekt schachtelt statt sie in `<ol>` hochzuzählen.
- Schreibt sämtliche relativen Markdown-Querverweise pfadbasiert auf die tatsächliche
  `site_src/{locale}/`-Zielstruktur bzw. für nicht eingebundene Repository-Dateien sauber auf GitHub um.
- Übersetzt GFM-Überschriftenanker (`#...`) exakt auf die Unicode-Slugs von Python-Markdown (`toc`).
- Rendert sämtliche Mermaid-Codeblöcke (`flowchart`/`graph`, `stateDiagram-v2`, `sequenceDiagram`)
  zur Build-Zeit lokalisiert (DE/EN) über `bin/render_diagrams.php` (`App\Core\NativeDiagramRenderer`)
  in statisches, Dark-Mode-fähiges Inline-SVG ohne Mermaid.js oder CDNs.
- Verifiziert abschließend sämtliche Seiten-, Anker-, HTML-, Cross-Locale-, Navigations-,
  Listeneinrückungs-, Diagramm- und GitHub-Links über BEIDE Sprachbäume (Fail-Closed).
"""

from __future__ import annotations

import argparse
import json
import posixpath
import re
import shutil
import subprocess
import sys
import tempfile
import unicodedata
from dataclasses import dataclass
from pathlib import Path
from urllib.parse import unquote

ROOT = Path(__file__).resolve().parent.parent
WEBSITE_DIR = ROOT / "website"
DOCS_DIR = ROOT / "docs"
STAGING_DIR = ROOT / "site_src"
RENDER_DIAGRAMS_CLI = ROOT / "bin" / "render_diagrams.php"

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
FENCE_RE = re.compile(r"^(\s*)(`{3,}|~{3,})(.*)$")
HEADING_RE = re.compile(r"^#{1,6}\s+(.*)$")
LIST_ITEM_RE = re.compile(r"^( *)([-*+]|\d+\.)(\s+.*)$")
THEMATIC_BREAK_RE = re.compile(r"^\s*([-*_])(?:\s*\1){2,}\s*$")

# Kombiniertes Token-Muster für eine Nicht-Codeblock-Zeile:
# 1. Standalone Inline-Code (`...`) zuerst, damit `[foo](bar)` innerhalb von Backticks unangetastet bleibt.
# 2. Markdown-Link `[label](target "optional title")`, wobei im Label selbst Inline-Code (`...`) erlaubt ist.
INLINE_TOKEN_RE = re.compile(
    r"(?P<code>(`+)(?!`)(?:(?!\2).)+?\2(?!`))"
    r"|(?P<link>(?P<bang>!?)\[(?P<label>(?:[^\[\]`]|`[^`]+`|\[[^\]]*\])*)\]\((?P<target>[^)\s]+)(?P<title>\s+\"[^\"]*\")?\))"
)
HTML_HREF_RE = re.compile(r"""<a\b[^>]*\bhref=(["'])([^"']+)\1""", re.IGNORECASE)
EXTERNAL_PREFIXES = ("http://", "https://", "mailto:", "tel:", "javascript:")


@dataclass
class SiteTreePlan:
    locale: str
    url_prefix: str
    staging_dir: Path
    mkdocs_config: Path
    entries: list[tuple[Path, str, str | None]]
    repo_to_site: dict[str, str]
    website_pages: set[str]
    staged_md_files: list[str]
    valid_slugs: dict[str, set[str]]
    gfm_to_mkdocs: dict[str, dict[str, str]]
    rendered_diagrams: int = 0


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


def normalize_markdown_list_indentation(text: str) -> str:
    """
    Normalisiert GFM-/CommonMark-verschachtelte Listen (z. B. 2- oder 3-Leerzeichen-Einrückung)
    auf exakte 4er-Vielfache (4, 8, 12, ...) gemäß Python-Markdown (`tab_length = 4`).

    Ohne diese Normalisierung ordnet Python-Markdown z. B. `   - 6.1 ...` (3 Leerzeichen unter `6. ...`)
    dem äußeren `<ol>` als weiteres `<li>` (`7. 6.1 ...`) zu statt einer verschachtelten `<ul>`.
    YAML-Frontmatter (`--- ... ---`) und normale Codeblöcke bleiben unangetastet; eingerückte
    Fenced-Codeblöcke und Fortsetzungszeilen innerhalb von Listeneinträgen werden konsistent
    auf `owner_out_indent + 4` ausgerichtet.
    """
    lines = text.splitlines()
    out: list[str] = []
    in_frontmatter = bool(lines and lines[0].strip() == "---")
    in_fence = False
    fence_char = ""
    fence_len = 0
    fence_in_list = False
    fence_raw_indent = 0
    fence_target_indent = 0
    # Stack offener Listenebenen: (ursprüngliche_Einrückung, normalisierte_Einrückung)
    stack: list[tuple[int, int]] = []

    for idx, line in enumerate(lines):
        if in_frontmatter:
            out.append(line)
            if idx > 0 and line.strip() in ("---", "..."):
                in_frontmatter = False
            continue

        if in_fence:
            stripped = line.lstrip()
            is_closing = stripped.startswith(fence_char * fence_len) and stripped.strip(fence_char).strip() == ""
            if fence_in_list:
                if line.strip() == "":
                    out.append("")
                else:
                    leading = len(line) - len(line.lstrip(" "))
                    strip_n = min(leading, fence_raw_indent)
                    out.append((" " * fence_target_indent) + line[strip_n:])
            else:
                out.append(line)
            if is_closing:
                in_fence = False
                fence_in_list = False
            continue

        fm = FENCE_RE.match(line)
        if fm:
            raw_fence_indent = len(fm.group(1))
            fence_tok = fm.group(2)
            in_fence = True
            fence_char = fence_tok[0]
            fence_len = len(fence_tok)
            if stack and raw_fence_indent > 0:
                owners = [entry for entry in stack if entry[0] < raw_fence_indent]
                if owners:
                    fence_in_list = True
                    fence_raw_indent = raw_fence_indent
                    fence_target_indent = owners[-1][1] + 4
                    out.append((" " * fence_target_indent) + line[raw_fence_indent:])
                    continue
            fence_in_list = False
            if raw_fence_indent == 0:
                stack.clear()
            out.append(line)
            continue

        if line.strip() == "":
            out.append(line)
            continue

        lm = LIST_ITEM_RE.match(line)
        if lm and not THEMATIC_BREAK_RE.match(line):
            raw_indent = len(lm.group(1))
            marker = lm.group(2)
            rest = lm.group(3)
            while stack and stack[-1][0] >= raw_indent:
                stack.pop()
            if not stack:
                out_indent = (raw_indent // 4) * 4
            else:
                out_indent = stack[-1][1] + 4
            stack.append((raw_indent, out_indent))
            out.append((" " * out_indent) + marker + rest)
            continue

        if stack and line.startswith(" "):
            line_indent = len(line) - len(line.lstrip(" "))
            owners = [entry for entry in stack if entry[0] < line_indent]
            if owners:
                target_indent = owners[-1][1] + 4
                out.append((" " * target_indent) + line[line_indent:])
            else:
                stack.clear()
                out.append(line)
            continue

        stack.clear()
        out.append(line)

    return "\n".join(out) + ("\n" if text.endswith("\n") else "")


def build_heading_index(
    tree_dir: Path,
    staged_files: list[str],
) -> tuple[dict[str, set[str]], dict[str, dict[str, str]]]:
    """Baut je gestagter Markdown-Datei die exakten MkDocs-Slugs und GFM->MkDocs-Ankerzuordnungen auf."""
    valid_slugs: dict[str, set[str]] = {}
    gfm_to_mkdocs: dict[str, dict[str, str]] = {}

    for rel_site in staged_files:
        text = (tree_dir / rel_site).read_text(encoding="utf-8")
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

    # Website-eigene Seiten (website/**) verwenden bereits site_src/{locale}-relative oder Cross-Site-Root-Pfade
    if orig_repo_rel is None:
        if path_part.startswith("/"):
            return raw_target
        site_dir = posixpath.dirname(rel_site)
        resolved_site = normalize_posix(posixpath.join(site_dir, path_part))
        if has_hash and resolved_site in gfm_to_mkdocs:
            mapped = gfm_to_mkdocs[resolved_site].get(unquote(fragment), fragment)
            return f"{path_part}#{mapped}"
        return raw_target

    # Aus docs/, docs/en/ oder Repo-Root kopierte Datei: Zielpfad relativ zur Originaldatei im Repo auflösen
    orig_dir = posixpath.dirname(orig_repo_rel)
    resolved_repo = normalize_posix(posixpath.join(orig_dir, path_part))

    # Fall 1: Ziel ist ebenfalls Teil dieser MkDocs-Site -> exakter relativer Pfad in site_src/{locale}/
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


def is_valid_published_url(url_path: str, site_roots: dict[str, Path]) -> bool:
    """Prüft, ob eine Root-relative URL (`/`, `/en/`, `/impressum/`, `/en/privacy/`, ...) in DE oder EN existiert."""
    clean = url_path.split("#", 1)[0].split("?", 1)[0]
    if not clean.startswith("/"):
        return False
    if clean == "/":
        return (site_roots["/"] / "index.md").is_file()
    if clean in ("/en", "/en/"):
        return (site_roots["/en/"] / "index.md").is_file()

    if clean.startswith("/en/"):
        target_root = site_roots["/en/"]
        rel = normalize_posix(clean[len("/en/"):])
    else:
        target_root = site_roots["/"]
        rel = normalize_posix(clean.lstrip("/"))

    if rel.startswith(".."):
        return False

    candidates = [
        target_root / rel,
        target_root / rel / "index.md",
        target_root / f"{rel.rstrip('/')}.md",
    ]
    return any(c.is_file() for c in candidates)


def collect_mermaid_blocks(text: str) -> list[tuple[int, int, str, str]]:
    """
    Findet alle Mermaid-Codeblöcke (` ```mermaid ... ``` `) auf oberster Fence-Ebene
    und ignoriert verschachtelte Beispiele innerhalb anderer Codeblöcke (z. B. ````markdown).
    """
    lines = text.splitlines()
    blocks: list[tuple[int, int, str, str]] = []
    in_fence = False
    fence_char = ""
    fence_len = 0
    is_mermaid = False
    block_start = -1
    block_indent = ""
    buf: list[str] = []

    for idx, line in enumerate(lines):
        if not in_fence:
            m = FENCE_RE.match(line)
            if m:
                indent = m.group(1)
                tok = m.group(2)
                info = m.group(3).strip().lower()
                in_fence = True
                fence_char = tok[0]
                fence_len = len(tok)
                is_mermaid = info == "mermaid"
                if is_mermaid:
                    block_start = idx
                    block_indent = indent
                    buf = []
        else:
            stripped = line.lstrip()
            if stripped.startswith(fence_char * fence_len) and stripped.strip(fence_char).strip() == "":
                if is_mermaid:
                    blocks.append((block_start, idx, block_indent, "\n".join(buf)))
                in_fence = False
                is_mermaid = False
                buf = []
            elif is_mermaid:
                if block_indent and line.startswith(block_indent):
                    buf.append(line[len(block_indent):])
                else:
                    buf.append(line)

    return blocks


def render_diagrams_via_php(items: list[dict[str, str]]) -> dict[str, dict[str, object]]:
    """Rendert gesammelte Mermaid-Blöcke in einem einzelnen PHP-Aufruf via `bin/render_diagrams.php`."""
    if not items:
        return {}
    if not RENDER_DIAGRAMS_CLI.is_file():
        raise RuntimeError(f"CLI-Diagramm-Renderer fehlt: {RENDER_DIAGRAMS_CLI}")

    php_bin = shutil.which("php")
    if php_bin is None:
        raise RuntimeError(
            "PHP CLI ('php') wurde nicht gefunden – erforderlich für das native SVG-Rendering "
            "der Mermaid-Diagramme über App\\Core\\NativeDiagramRenderer."
        )

    payload = json.dumps({"locale": "de", "items": items}, ensure_ascii=False)
    proc = subprocess.run(
        [php_bin, str(RENDER_DIAGRAMS_CLI)],
        input=payload,
        capture_output=True,
        text=True,
        encoding="utf-8",
        cwd=str(ROOT),
        timeout=60,
        check=False,
    )
    if proc.returncode != 0:
        detail = (proc.stderr or proc.stdout).strip()
        raise RuntimeError(f"bin/render_diagrams.php fehlgeschlagen (Exit {proc.returncode}): {detail}")

    try:
        parsed = json.loads(proc.stdout)
    except json.JSONDecodeError as exc:
        raise RuntimeError(f"Ungültige JSON-Antwort von bin/render_diagrams.php: {exc}") from exc

    results = parsed.get("results")
    if not isinstance(results, dict):
        raise RuntimeError("JSON-Antwort von bin/render_diagrams.php enthält kein 'results'-Objekt.")
    return results


def render_staged_diagrams(plans: list[SiteTreePlan]) -> None:
    """Ersetzt alle Mermaid-Fences in beiden Sprachbäumen durch statische NativeDiagramRenderer-SVGs."""
    batch_items: list[dict[str, str]] = []
    file_jobs: list[tuple[SiteTreePlan, str, list[tuple[int, int, str, str]], list[str]]] = []

    counter = 0
    for plan in plans:
        for rel_site in plan.staged_md_files:
            file_path = plan.staging_dir / rel_site
            text = file_path.read_text(encoding="utf-8")
            blocks = collect_mermaid_blocks(text)
            if not blocks:
                continue
            ids: list[str] = []
            for _, _, _, code in blocks:
                item_id = f"{plan.locale}:{counter}"
                counter += 1
                ids.append(item_id)
                batch_items.append({"id": item_id, "code": code, "locale": plan.locale})
            file_jobs.append((plan, rel_site, blocks, ids))

    if not batch_items:
        return

    rendered = render_diagrams_via_php(batch_items)

    for plan, rel_site, blocks, ids in file_jobs:
        file_path = plan.staging_dir / rel_site
        lines = file_path.read_text(encoding="utf-8").splitlines()
        out_lines: list[str] = []
        cursor = 0

        for (start_idx, end_idx, indent, _), item_id in zip(blocks, ids):
            out_lines.extend(lines[cursor:start_idx])
            entry = rendered.get(item_id)
            if not isinstance(entry, dict) or not isinstance(entry.get("html"), str):
                raise RuntimeError(f"[{plan.locale}/{rel_site}] Kein SVG-Rendering-Ergebnis für Block '{item_id}'.")
            if not entry.get("renderedAsSvg"):
                raise RuntimeError(
                    f"[{plan.locale}/{rel_site}] Mermaid-Diagramm '{item_id}' fiel unerwartet auf Quellcode-Fallback zurück."
                )
            html_block = entry["html"].strip()
            if out_lines and out_lines[-1].strip() != "":
                out_lines.append("")
            out_lines.append(f"{indent}{html_block}")
            out_lines.append("")
            cursor = end_idx + 1
            plan.rendered_diagrams += 1

        out_lines.extend(lines[cursor:])
        file_path.write_text("\n".join(out_lines) + "\n", encoding="utf-8")


def validate_staged_site(
    plan: SiteTreePlan,
    site_roots: dict[str, Path],
) -> list[str]:
    """Prüft alle Navigations-, Markdown-, Anker-, HTML- und GitHub-Links in einem Sprachbaum (Fail-Closed)."""
    errors: list[str] = []
    link_count = 0
    cfg_name = plan.mkdocs_config.name
    tree_dir = plan.staging_dir
    tag = f"{plan.locale}"

    # 1. mkdocs*.yml nav-Vollständigkeit prüfen
    mkdocs_text = plan.mkdocs_config.read_text(encoding="utf-8")
    nav_files = set(re.findall(r":\s+([a-zA-Z0-9_./-]+\.md)\b", mkdocs_text))
    staged_set = set(plan.staged_md_files)

    for nav_f in sorted(nav_files - staged_set):
        errors.append(f"[{cfg_name}] Navigationsziel fehlt in site_src/{tag}/: {nav_f}")
    for extra_f in sorted(staged_set - nav_files):
        errors.append(f"[{cfg_name}] Gestagte Datei fehlt in nav: {extra_f}")

    # 2. Alle Links, Anker & Python-Markdown-Listeneinrückungen in allen gestagten Markdown-Dateien prüfen
    for rel_site in plan.staged_md_files:
        text = (tree_dir / rel_site).read_text(encoding="utf-8")
        site_dir = posixpath.dirname(rel_site)
        raw_lines = text.splitlines()
        in_frontmatter = bool(raw_lines and raw_lines[0].strip() == "---")

        # 2b. Fail-Closed-Prüfung: keine ungerenderten Mermaid-Blöcke oder Quellcode-Fallbacks in gestagten Seiten
        leftover_mermaid = collect_mermaid_blocks(text)
        if leftover_mermaid:
            errors.append(
                f"[{tag}/{rel_site}] {len(leftover_mermaid)} ungerenderte Mermaid-Codeblöcke verblieben (NativeDiagramRenderer nicht angewendet)."
            )
        if "native-diagram-source" in text:
            errors.append(
                f"[{tag}/{rel_site}] Diagramm fiel auf Quellcode-Fallback ('native-diagram-source') statt Vektor-SVG zurück."
            )

        for line_no, line, in_fence in iter_non_fenced_lines(text):
            if in_frontmatter:
                if line_no > 0 and line.strip() in ("---", "..."):
                    in_frontmatter = False
                continue
            if in_fence:
                continue

            # Verschachtelte Listen müssen 4er-Einrückung nutzen (sonst flacht Python-Markdown sie in <ol> ab)
            list_match = LIST_ITEM_RE.match(line)
            if list_match and not THEMATIC_BREAK_RE.match(line):
                indent_len = len(list_match.group(1))
                if indent_len % 4 != 0:
                    errors.append(
                        f"[{tag}/{rel_site}:{line_no + 1}] Verschachtelte Liste nutzt {indent_len} Leerzeichen "
                        f"statt 4er-Einrückung (Python-Markdown-Inkompatibilität): {line.strip()[:80]}"
                    )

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
                        errors.append(f"[{tag}/{rel_site}:{line_no + 1}] GitHub-Blob-Ziel fehlt im Repo: {target}")
                    continue
                if target.startswith(f"{GITHUB_TREE_BASE}/"):
                    repo_rel = target[len(GITHUB_TREE_BASE) + 1:].split("#", 1)[0]
                    if not (ROOT / repo_rel).is_dir():
                        errors.append(f"[{tag}/{rel_site}:{line_no + 1}] GitHub-Tree-Ziel fehlt im Repo: {target}")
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
                        # Cross-Locale-Links (z. B. /impressum/ oder /datenschutz/ aus website/en/*.md)
                        # sind ausschließlich auf Website-Seiten zulässig und werden gegen beide Bäume geprüft.
                        if rel_site in plan.website_pages and is_valid_published_url(path_part, site_roots):
                            continue
                        errors.append(f"[{tag}/{rel_site}:{line_no + 1}] Absoluter Markdown-Link unzulässig oder Ziel fehlt: {target}")
                        continue
                    target_site = normalize_posix(posixpath.join(site_dir, path_part))
                    if target_site.startswith("..") or not (tree_dir / target_site).is_file():
                        errors.append(
                            f"[{tag}/{rel_site}:{line_no + 1}] Toter Markdown-Link: {target} (aufgelöst: {target_site})"
                        )
                        continue

                if fragment and target_site in plan.valid_slugs:
                    if unquote(fragment) not in plan.valid_slugs[target_site]:
                        errors.append(
                            f"[{tag}/{rel_site}:{line_no + 1}] Toter Anker '#{fragment}' in {target_site}"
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
                        f"[{tag}/{rel_site}:{line_no + 1}] Roh-HTML-Link endet auf .md (wird von MkDocs nicht umgeschrieben): {href}"
                    )
                    continue
                if path_part.startswith("/"):
                    if not is_valid_published_url(path_part, site_roots):
                        errors.append(
                            f"[{tag}/{rel_site}:{line_no + 1}] Toter Root-HTML-Link: {href}"
                        )
                    continue

                url_dir = (
                    posixpath.dirname(rel_site)
                    if posixpath.basename(rel_site) == "index.md"
                    else rel_site[:-3]
                )
                resolved_url = normalize_posix(posixpath.join(url_dir, path_part))
                candidates = [
                    tree_dir / resolved_url,
                    tree_dir / resolved_url / "index.md",
                    tree_dir / f"{resolved_url.rstrip('/')}.md",
                ]
                if not any(c.is_file() for c in candidates):
                    errors.append(
                        f"[{tag}/{rel_site}:{line_no + 1}] Toter HTML-Link: {href} (aufgelöste URL: {plan.url_prefix}{resolved_url})"
                    )

    if not errors:
        print(
            f"[OK] [{tag.upper()}] Link- & Anker-Verifikation bestanden "
            f"({len(plan.staged_md_files)} Seiten, {link_count} geprüfte Links, 0 Fehler)."
        )
        print(
            f"[OK] [{tag.upper()}] Native SVG-Diagramme gerendert "
            f"({plan.rendered_diagrams} Diagramme via NativeDiagramRenderer, 0 Fehler)."
        )
    return errors


def copy_static_assets(target_dir: Path) -> None:
    """Kopiert statische Website-Assets (CSS, SVG, Favicon etc.) in das jeweilige Sprach-Staging-Verzeichnis."""
    for item in sorted(WEBSITE_DIR.rglob("*")):
        if item.is_dir() or item.name == "prepare_docs.py" or item.suffix.lower() == ".md":
            continue
        rel = item.relative_to(WEBSITE_DIR)
        dest = target_dir / rel
        dest.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(item, dest)


def build_de_entries() -> tuple[list[tuple[Path, str, str | None]], dict[str, str], set[str]]:
    entries: list[tuple[Path, str, str | None]] = []
    repo_to_site: dict[str, str] = {}
    website_pages: set[str] = set()

    def register_repo_doc(src_rel: str, site_rel: str) -> None:
        norm_src = normalize_posix(src_rel)
        norm_site = normalize_posix(site_rel)
        entries.append((ROOT / norm_src, norm_site, norm_src))
        repo_to_site[norm_src] = norm_site

    # 1. Deutsche Website-Seiten (nur Root von website/*.md, nicht website/en/**)
    for item in sorted(WEBSITE_DIR.glob("*.md")):
        rel = normalize_posix(item.name)
        entries.append((item, rel, None))
        website_pages.add(rel)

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

    repo_to_site["LICENSE"] = "projekt/LICENSE.md"
    return entries, repo_to_site, website_pages


def build_en_entries() -> tuple[list[tuple[Path, str, str | None]], dict[str, str], set[str]]:
    entries: list[tuple[Path, str, str | None]] = []
    repo_to_site: dict[str, str] = {}
    website_pages: set[str] = set()
    en_docs_dir = DOCS_DIR / "en"
    en_website_dir = WEBSITE_DIR / "en"

    def register_repo_doc(src_rel: str, site_rel: str) -> None:
        norm_src = normalize_posix(src_rel)
        norm_site = normalize_posix(site_rel)
        entries.append((ROOT / norm_src, norm_site, norm_src))
        repo_to_site[norm_src] = norm_site

    # 1. Englische Website-Seiten (website/en/*.md -> Root von site_src/en/)
    for item in sorted(en_website_dir.glob("*.md")):
        rel = normalize_posix(item.name)
        entries.append((item, rel, None))
        website_pages.add(rel)

    # 2. Englische Benutzer-Handbücher (Master, Rollen, Module)
    register_repo_doc("docs/en/USER_MANUAL.md", "manual/user/USER_MANUAL.md")
    for f in sorted((en_docs_dir / "user_manual").glob("*.md")):
        register_repo_doc(f"docs/en/user_manual/{f.name}", f"manual/user/roles/{f.name}")
    for f in sorted((en_docs_dir / "modules" / "user").glob("*.md")):
        register_repo_doc(f"docs/en/modules/user/{f.name}", f"manual/user/modules/{f.name}")

    # 3. Englische Admin-Handbücher (Master, Module)
    register_repo_doc("docs/en/ADMIN_MANUAL.md", "manual/admin/ADMIN_MANUAL.md")
    for f in sorted((en_docs_dir / "modules" / "admin").glob("*.md")):
        register_repo_doc(f"docs/en/modules/admin/{f.name}", f"manual/admin/modules/{f.name}")

    # 4. Englische Kern-Architektur-, Härtungs- & RBAC-Dokumentation
    for filename in [
        "TECHNICAL_DOCUMENTATION.md",
        "hardening.md",
        "PERMISSIONS.md",
    ]:
        register_repo_doc(f"docs/en/{filename}", f"architecture/{filename}")

    # 5. Projekt-Dokumente aus dem Repository-Root
    for filename in [
        "CONTRIBUTING.md",
        "SECURITY.md",
        "CHANGELOG.md",
        "THIRD_PARTY_NOTICES.md",
        "CODE_OF_CONDUCT.md",
    ]:
        register_repo_doc(filename, f"project/{filename}")

    repo_to_site["LICENSE"] = "project/LICENSE.md"
    return entries, repo_to_site, website_pages


def stage_tree(
    staging_dir: Path,
    locale: str,
    url_prefix: str,
    mkdocs_config: Path,
    entries: list[tuple[Path, str, str | None]],
    repo_to_site: dict[str, str],
    website_pages: set[str],
    license_rel_site: str,
    license_intro: str,
) -> SiteTreePlan:
    tree_dir = staging_dir / locale
    tree_dir.mkdir(parents=True, exist_ok=True)
    copy_static_assets(tree_dir)

    # Pass 1: Alle Markdown-Dateien kopieren, GitHub-Alerts konvertieren & Listeneinrückung auf 4er-Stufen normalisieren
    staged_md_files: list[str] = []
    for src_abs, rel_site, _ in entries:
        if not src_abs.is_file():
            raise FileNotFoundError(f"Quelldatei für Sprachbaum '{locale}' fehlt: {src_abs}")
        dest = tree_dir / rel_site
        dest.parent.mkdir(parents=True, exist_ok=True)
        raw = src_abs.read_text(encoding="utf-8")
        staged_text = normalize_markdown_list_indentation(convert_github_alerts(raw))
        dest.write_text(staged_text, encoding="utf-8")
        staged_md_files.append(rel_site)

    # LICENSE als sauber formatierte Markdown-Seite einbinden
    license_raw = (ROOT / "LICENSE").read_text(encoding="utf-8")
    license_md = (
        "# GNU Affero General Public License v3.0 (AGPL-3.0-or-later)\n\n"
        f"{license_intro}\n\n"
        "```text\n"
        f"{license_raw.strip()}\n"
        "```\n"
    )
    license_dest = tree_dir / license_rel_site
    license_dest.parent.mkdir(parents=True, exist_ok=True)
    license_dest.write_text(license_md, encoding="utf-8")
    staged_md_files.append(license_rel_site)

    # Überschriften-Index (GFM -> MkDocs slugify_unicode) über alle gestagten Seiten erstellen
    valid_slugs, gfm_to_mkdocs = build_heading_index(tree_dir, staged_md_files)

    # Pass 2: Sämtliche relativen Links & Anker umschreiben
    for _, rel_site, orig_repo_rel in entries:
        dest = tree_dir / rel_site
        current = dest.read_text(encoding="utf-8")
        rewritten = rewrite_markdown_links(current, orig_repo_rel, rel_site, repo_to_site, gfm_to_mkdocs)
        dest.write_text(rewritten, encoding="utf-8")

    return SiteTreePlan(
        locale=locale,
        url_prefix=url_prefix,
        staging_dir=tree_dir,
        mkdocs_config=mkdocs_config,
        entries=entries,
        repo_to_site=repo_to_site,
        website_pages=website_pages,
        staged_md_files=staged_md_files,
        valid_slugs=valid_slugs,
        gfm_to_mkdocs=gfm_to_mkdocs,
    )


def run_staging(staging_dir: Path, check_only: bool) -> None:
    de_entries, de_repo_to_site, de_website_pages = build_de_entries()
    en_entries, en_repo_to_site, en_website_pages = build_en_entries()

    try:
        de_plan = stage_tree(
            staging_dir=staging_dir,
            locale="de",
            url_prefix="/",
            mkdocs_config=ROOT / "mkdocs.yml",
            entries=de_entries,
            repo_to_site=de_repo_to_site,
            website_pages=de_website_pages,
            license_rel_site="projekt/LICENSE.md",
            license_intro="ServiceAnker ist Freie Software unter der **GNU AGPL-3.0-or-later**.",
        )
        en_plan = stage_tree(
            staging_dir=staging_dir,
            locale="en",
            url_prefix="/en/",
            mkdocs_config=ROOT / "mkdocs.en.yml",
            entries=en_entries,
            repo_to_site=en_repo_to_site,
            website_pages=en_website_pages,
            license_rel_site="project/LICENSE.md",
            license_intro="ServiceAnker is Free Software licensed under the **GNU AGPL-3.0-or-later**.",
        )
        render_staged_diagrams([de_plan, en_plan])
    except (FileNotFoundError, RuntimeError) as exc:
        print(f"[FEHLER] {exc}", file=sys.stderr)
        sys.exit(1)

    site_roots = {
        "/": de_plan.staging_dir,
        "/en/": en_plan.staging_dir,
    }

    # Pass 3: Strenge Link- & Anker-Verifikation für DE und EN (Fail-Closed)
    errors = validate_staged_site(de_plan, site_roots) + validate_staged_site(en_plan, site_roots)
    if errors:
        label = "(--check)" if check_only else f"in '{staging_dir}'"
        print(f"[FEHLER] {len(errors)} fehlerhafte Verlinkungen {label} gefunden:", file=sys.stderr)
        for err in errors:
            print(f"  - {err}", file=sys.stderr)
        sys.exit(1)

    if check_only:
        print("[OK] Zweisprachige MkDocs-Staging- & Link-Prüfung (de & en) erfolgreich bestanden (--check, keine Dateien geschrieben).")
    else:
        print(f"[OK] Zweisprachiges Staging-Verzeichnis '{staging_dir}' (de & en) erfolgreich aufgebaut.")


def main() -> None:
    if hasattr(sys.stdout, "reconfigure"):
        sys.stdout.reconfigure(encoding="utf-8", errors="replace")
    if hasattr(sys.stderr, "reconfigure"):
        sys.stderr.reconfigure(encoding="utf-8", errors="replace")

    parser = argparse.ArgumentParser(
        description="Bereitet site_src/ (de & en) für MkDocs Material vor und verifiziert alle Links & Anker (Fail-Closed)."
    )
    parser.add_argument(
        "--check",
        action="store_true",
        help="Führt Staging und Link-/Anker-Verifikation seiteneffektfrei in einem temporären Verzeichnis aus (ohne site_src/ zu verändern).",
    )
    args = parser.parse_args()

    if args.check:
        with tempfile.TemporaryDirectory(prefix="serviceanker_docs_check_") as tmp_dir:
            run_staging(Path(tmp_dir), check_only=True)
        return

    if STAGING_DIR.exists():
        shutil.rmtree(STAGING_DIR)
    STAGING_DIR.mkdir(parents=True, exist_ok=True)
    run_staging(STAGING_DIR, check_only=False)


if __name__ == "__main__":
    main()
