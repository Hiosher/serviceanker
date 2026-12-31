#!/bin/sh
# =============================================================================
# ServiceAnker – Zero-Dependency Linux SBOM Generator & Push Client (F-108)
#
# Generates a CycloneDX 1.5 JSON SBOM using standard POSIX Linux tools only
# (no syft, trivy, jq, or bash required – runs on Debian, Ubuntu, RHEL, Rocky,
# AlmaLinux, Fedora, SLES, openSUSE, and Alpine/BusyBox).
#
# Usage:
#   sh serviceanker-linux-sbom.sh --output host.cdx.json
#   SA_API_KEY=... sh serviceanker-linux-sbom.sh --push-url https://sa.example/api/v1/cmdb/cis/42/sbom
#   sh serviceanker-linux-sbom.sh --push-url https://sa.example/api/v1/cmdb/sbom/ingest \
#       --api-key-file /etc/serviceanker/sbom.key --gzip
# =============================================================================
set -eu

SCRIPT_VERSION="1.0.0"
OUTPUT_FILE=""
PUSH_URL=""
API_KEY_FILE=""
DOC_NAME="linux-os-sbom.cdx.json"
CI_NUMBER=""
ASSET_TAG=""
HOST_OVERRIDE=""
SCAN_PATHS=""
INCLUDE_PIP=0
INCLUDE_CONTAINERS=0
SYNC_OS=1
USE_GZIP=0
CACERT_FILE=""
INSECURE_HTTP=0
DRY_RUN=0

usage() {
    cat <<'EOF'
ServiceAnker Linux SBOM Generator (CycloneDX 1.5 JSON, POSIX sh)

Usage:
  serviceanker-linux-sbom.sh [OPTIONS]

Output / Push Options:
  -o, --output FILE          Write CycloneDX JSON to FILE (default: stdout if no --push-url)
  --push-url URL             Push SBOM directly to ServiceAnker REST API
                             (/api/v1/cmdb/cis/{id}/sbom or /api/v1/cmdb/sbom/ingest)
  --api-key-file FILE        Read API key from a chmod-0600 file (alternatively set SA_API_KEY)
  --doc-name NAME            SBOM document name for per-document pruning (default: linux-os-sbom.cdx.json)
  --gzip                     Compress HTTP push body with gzip (Content-Encoding: gzip)
  --cacert FILE              Custom CA certificate PEM file for TLS verification
  --insecure-http            Allow plaintext HTTP for --push-url (not recommended; HTTPS is default)
  --no-sync-os               Do not update CI OS/Kernel attributes on import (X-SBOM-Sync-Os: 0)
  --dry-run                  Print collected summary to stderr without pushing

Fleet Identification Overrides (for /api/v1/cmdb/sbom/ingest):
  --ci-number VALUE          Explicit CMDB CI number (X-CI-Number)
  --asset-tag VALUE          Explicit CMDB asset tag (X-Asset-Tag)
  --hostname VALUE           Override detected hostname/FQDN (X-CI-Hostname)

Optional Extra Scanners (opt-in):
  --scan-path DIRS           Comma-separated directories to scan for composer.lock,
                             package-lock.json, and requirements.txt (max depth 6)
  --include-pip              Include globally installed Python packages (pypi)
  --include-containers       Include running Docker/Podman container images (pkg:oci/...)

  -h, --help                 Show this help message
EOF
}

while [ $# -gt 0 ]; do
    case "$1" in
        -o|--output)
            [ $# -ge 2 ] || { echo "Error: $1 requires an argument." >&2; exit 2; }
            OUTPUT_FILE="$2"; shift 2 ;;
        --push-url)
            [ $# -ge 2 ] || { echo "Error: --push-url requires an argument." >&2; exit 2; }
            PUSH_URL="$2"; shift 2 ;;
        --api-key-file)
            [ $# -ge 2 ] || { echo "Error: --api-key-file requires an argument." >&2; exit 2; }
            API_KEY_FILE="$2"; shift 2 ;;
        --doc-name)
            [ $# -ge 2 ] || { echo "Error: --doc-name requires an argument." >&2; exit 2; }
            DOC_NAME="$2"; shift 2 ;;
        --ci-number)
            [ $# -ge 2 ] || { echo "Error: --ci-number requires an argument." >&2; exit 2; }
            CI_NUMBER="$2"; shift 2 ;;
        --asset-tag)
            [ $# -ge 2 ] || { echo "Error: --asset-tag requires an argument." >&2; exit 2; }
            ASSET_TAG="$2"; shift 2 ;;
        --hostname)
            [ $# -ge 2 ] || { echo "Error: --hostname requires an argument." >&2; exit 2; }
            HOST_OVERRIDE="$2"; shift 2 ;;
        --scan-path)
            [ $# -ge 2 ] || { echo "Error: --scan-path requires an argument." >&2; exit 2; }
            SCAN_PATHS="$2"; shift 2 ;;
        --include-pip)
            INCLUDE_PIP=1; shift ;;
        --include-containers)
            INCLUDE_CONTAINERS=1; shift ;;
        --no-sync-os)
            SYNC_OS=0; shift ;;
        --gzip)
            USE_GZIP=1; shift ;;
        --cacert)
            [ $# -ge 2 ] || { echo "Error: --cacert requires an argument." >&2; exit 2; }
            CACERT_FILE="$2"; shift 2 ;;
        --insecure-http)
            INSECURE_HTTP=1; shift ;;
        --dry-run)
            DRY_RUN=1; shift ;;
        -h|--help)
            usage; exit 0 ;;
        *)
            echo "Error: Unknown option '$1'. Use --help for usage." >&2
            exit 2 ;;
    esac
done

# Secure temporary working directory (0700) cleaned on exit
OLD_UMASK=$(umask)
umask 0077
TMP_DIR=$(mktemp -d "${TMPDIR:-/tmp}/sa-sbom.XXXXXX")
umask "$OLD_UMASK"

cleanup() {
    rm -rf "$TMP_DIR"
}
trap cleanup EXIT INT TERM

ROWS_FILE="$TMP_DIR/components.tsv"
JSON_FILE="$TMP_DIR/sbom.cdx.json"
: > "$ROWS_FILE"

# -----------------------------------------------------------------------------
# 1. Detect Host & OS Metadata
# -----------------------------------------------------------------------------
OS_ID="linux"
OS_VERSION_ID=""
OS_CODENAME=""
OS_PRETTY="Linux"

OS_RELEASE_FILE=""
if [ -r /etc/os-release ]; then
    OS_RELEASE_FILE="/etc/os-release"
elif [ -r /usr/lib/os-release ]; then
    OS_RELEASE_FILE="/usr/lib/os-release"
fi

if [ -n "$OS_RELEASE_FILE" ]; then
    read_os_field() {
        awk -F= -v key="$1" '
            $1 == key {
                val = substr($0, length(key) + 2)
                gsub(/^[ \t"]+|[ \t"\r]+$/, "", val)
                print val
                exit
            }
        ' "$OS_RELEASE_FILE"
    }
    _id=$(read_os_field ID || true)
    _ver=$(read_os_field VERSION_ID || true)
    _code=$(read_os_field VERSION_CODENAME || true)
    _pretty=$(read_os_field PRETTY_NAME || true)
    [ -n "$_id" ] && OS_ID=$(printf '%s' "$_id" | tr '[:upper:]' '[:lower:]')
    [ -n "$_ver" ] && OS_VERSION_ID="$_ver"
    [ -n "$_code" ] && OS_CODENAME=$(printf '%s' "$_code" | tr '[:upper:]' '[:lower:]')
    [ -n "$_pretty" ] && OS_PRETTY="$_pretty"
fi

KERNEL_RELEASE=$(uname -r 2>/dev/null || true)
ARCH_MACHINE=$(uname -m 2>/dev/null || true)
if [ -n "$HOST_OVERRIDE" ]; then
    HOST_NAME="$HOST_OVERRIDE"
else
    HOST_NAME=$(hostname -f 2>/dev/null || hostname 2>/dev/null || uname -n 2>/dev/null || echo "linux-host")
fi

# Best-effort primary IPv4 and MAC address (for fleet CI correlation)
PRIMARY_IP=""
PRIMARY_MAC=""
if command -v ip >/dev/null 2>&1; then
    _route=$(ip -4 route get 1.1.1.1 2>/dev/null || ip -4 route show default 2>/dev/null || true)
    PRIMARY_IP=$(printf '%s\n' "$_route" | awk '{for(i=1;i<=NF;i++) if($i=="src"){print $(i+1); exit}}')
    _dev=$(printf '%s\n' "$_route" | awk '{for(i=1;i<=NF;i++) if($i=="dev"){print $(i+1); exit}}')
    if [ -n "$_dev" ] && [ -r "/sys/class/net/$_dev/address" ]; then
        _mac=$(cat "/sys/class/net/$_dev/address" 2>/dev/null || true)
        if [ -n "$_mac" ] && [ "$_mac" != "00:00:00:00:00:00" ]; then
            PRIMARY_MAC="$_mac"
        fi
    fi
fi
if [ -z "$PRIMARY_IP" ] && command -v hostname >/dev/null 2>&1; then
    PRIMARY_IP=$(hostname -I 2>/dev/null | awk '{print $1}' || true)
fi

# Normalize PURL namespace & distro qualifier
OS_PURL_NS="$OS_ID"
DISTRO_QUAL=""
case "$OS_ID" in
    debian)
        OS_PURL_NS="debian"
        if [ -n "$OS_VERSION_ID" ]; then
            DISTRO_QUAL="debian-${OS_VERSION_ID%%.*}"
        elif [ -n "$OS_CODENAME" ]; then
            DISTRO_QUAL="debian-${OS_CODENAME}"
        fi
        ;;
    ubuntu)
        OS_PURL_NS="ubuntu"
        [ -n "$OS_VERSION_ID" ] && DISTRO_QUAL="ubuntu-${OS_VERSION_ID}"
        ;;
    rhel|redhat)
        OS_PURL_NS="redhat"
        [ -n "$OS_VERSION_ID" ] && DISTRO_QUAL="rhel-${OS_VERSION_ID%%.*}"
        ;;
    rocky)
        OS_PURL_NS="rocky"
        [ -n "$OS_VERSION_ID" ] && DISTRO_QUAL="rocky-${OS_VERSION_ID%%.*}"
        ;;
    almalinux|alma)
        OS_PURL_NS="almalinux"
        [ -n "$OS_VERSION_ID" ] && DISTRO_QUAL="almalinux-${OS_VERSION_ID%%.*}"
        ;;
    centos)
        OS_PURL_NS="centos"
        [ -n "$OS_VERSION_ID" ] && DISTRO_QUAL="centos-${OS_VERSION_ID%%.*}"
        ;;
    fedora)
        OS_PURL_NS="fedora"
        [ -n "$OS_VERSION_ID" ] && DISTRO_QUAL="fedora-${OS_VERSION_ID}"
        ;;
    sles|sled)
        OS_PURL_NS="suse"
        [ -n "$OS_VERSION_ID" ] && DISTRO_QUAL="sles-${OS_VERSION_ID}"
        ;;
    opensuse*|suse)
        OS_PURL_NS="opensuse"
        [ -n "$OS_VERSION_ID" ] && DISTRO_QUAL="${OS_ID}-${OS_VERSION_ID}"
        ;;
    alpine)
        OS_PURL_NS="alpine"
        if [ -n "$OS_VERSION_ID" ]; then
            _alp_mm=$(printf '%s' "$OS_VERSION_ID" | awk -F. '{if(NF>=2) print $1"."$2; else print $1}')
            DISTRO_QUAL="alpine-${_alp_mm}"
        fi
        ;;
    *)
        [ -n "$OS_VERSION_ID" ] && DISTRO_QUAL="${OS_ID}-${OS_VERSION_ID}"
        ;;
esac

# -----------------------------------------------------------------------------
# 2. Kernel Component (visibility; OS packages carry distro PURLs for OSV)
# -----------------------------------------------------------------------------
if [ -n "$KERNEL_RELEASE" ]; then
    printf 'operating-system\tlinux\tlinux-kernel\t%s\t\t\n' "$KERNEL_RELEASE" >> "$ROWS_FILE"
fi

# -----------------------------------------------------------------------------
# 3. OS Package Collectors (dpkg / rpm / apk)
# -----------------------------------------------------------------------------
if command -v dpkg-query >/dev/null 2>&1 && [ -r /var/lib/dpkg/status ]; then
    dpkg-query -W -f='${db:Status-Abbrev}\t${binary:Package}\t${Version}\t${Architecture}\t${source:Package}\t${source:Version}\n' 2>/dev/null | \
    awk -F'\t' -v ns="$OS_PURL_NS" -v distro="$DISTRO_QUAL" '
        function pct_enc(s,   i, c, out, hex) {
            out = ""
            for (i = 1; i <= length(s); i++) {
                c = substr(s, i, 1)
                if (c ~ /[A-Za-z0-9._~-]/) {
                    out = out c
                } else if (c == "+") {
                    out = out "%2B"
                } else if (c == ":") {
                    out = out "%3A"
                } else if (c == "@") {
                    out = out "%40"
                } else if (c == "/") {
                    out = out "%2F"
                } else if (c == " ") {
                    out = out "%20"
                } else {
                    out = out c
                }
            }
            return out
        }
        substr($1, 1, 2) == "ii" {
            pkg = $2
            sub(/:.*/, "", pkg)
            ver = $3
            arch = $4
            src = ($5 != "" ? $5 : pkg)
            src_ver = ($6 != "" ? $6 : ver)
            if (pkg == "" || ver == "") next

            q = ""
            if (arch != "") q = q (q != "" ? "&" : "") "arch=" pct_enc(arch)
            if (distro != "") q = q (q != "" ? "&" : "") "distro=" pct_enc(distro)
            if (src != "") {
                up = src
                if (src_ver != "" && src_ver != ver) up = src "@" src_ver
                q = q (q != "" ? "&" : "") "upstream=" pct_enc(up)
            }
            purl = "pkg:deb/" ns "/" pct_enc(pkg) "@" pct_enc(ver) (q != "" ? "?" q : "")
            printf "library\t%s\t%s\t%s\t%s\t\n", ns, pkg, ver, purl
        }
    ' >> "$ROWS_FILE"
fi

if command -v rpm >/dev/null 2>&1; then
    _rpm_out=$(rpm -qa --qf '%{NAME}\t%{EPOCHNUM}\t%{VERSION}-%{RELEASE}\t%{ARCH}\t%{SOURCERPM}\t%{VENDOR}\n' 2>/dev/null || \
               rpm -qa --qf '%{NAME}\t%{EPOCH}\t%{VERSION}-%{RELEASE}\t%{ARCH}\t%{SOURCERPM}\t%{VENDOR}\n' 2>/dev/null || true)
    if [ -n "$_rpm_out" ]; then
        printf '%s\n' "$_rpm_out" | awk -F'\t' -v ns="$OS_PURL_NS" -v distro="$DISTRO_QUAL" '
            function pct_enc(s,   i, c, out) {
                out = ""
                for (i = 1; i <= length(s); i++) {
                    c = substr(s, i, 1)
                    if (c ~ /[A-Za-z0-9._~-]/) out = out c
                    else if (c == "+") out = out "%2B"
                    else if (c == ":") out = out "%3A"
                    else if (c == "@") out = out "%40"
                    else if (c == "/") out = out "%2F"
                    else if (c == " ") out = out "%20"
                    else out = out c
                }
                return out
            }
            function src_name_from_srpm(srpm,   s, n, parts, i, out) {
                if (srpm == "" || srpm == "(none)") return ""
                s = srpm
                sub(/\.src\.rpm$/, "", s)
                sub(/\.nosrc\.rpm$/, "", s)
                n = split(s, parts, "-")
                if (n <= 2) return s
                out = parts[1]
                for (i = 2; i <= n - 2; i++) out = out "-" parts[i]
                return out
            }
            $1 != "" && $1 != "gpg-pubkey" {
                pkg = $1
                epoch = $2
                ver = $3
                arch = $4
                srpm = $5
                vendor = ($6 != "" && $6 != "(none)" ? $6 : ns)
                if (epoch != "" && epoch != "(none)" && epoch != "0") {
                    ver = epoch ":" ver
                }
                if (ver == "") next
                src = src_name_from_srpm(srpm)
                q = ""
                if (arch != "" && arch != "(none)") q = q (q != "" ? "&" : "") "arch=" pct_enc(arch)
                if (distro != "") q = q (q != "" ? "&" : "") "distro=" pct_enc(distro)
                if (src != "") q = q (q != "" ? "&" : "") "upstream=" pct_enc(src)
                purl = "pkg:rpm/" ns "/" pct_enc(pkg) "@" pct_enc(ver) (q != "" ? "?" q : "")
                printf "library\t%s\t%s\t%s\t%s\t\n", vendor, pkg, ver, purl
            }
        ' >> "$ROWS_FILE"
    fi
fi

if [ -r /lib/apk/db/installed ]; then
    awk -v distro="$DISTRO_QUAL" '
        function pct_enc(s,   i, c, out) {
            out = ""
            for (i = 1; i <= length(s); i++) {
                c = substr(s, i, 1)
                if (c ~ /[A-Za-z0-9._~-]/) out = out c
                else if (c == "+") out = out "%2B"
                else if (c == ":") out = out "%3A"
                else if (c == "@") out = out "%40"
                else if (c == "/") out = out "%2F"
                else if (c == " ") out = out "%20"
                else out = out c
            }
            return out
        }
        function flush_pkg() {
            if (p != "" && v != "") {
                q = ""
                if (a != "") q = q (q != "" ? "&" : "") "arch=" pct_enc(a)
                if (distro != "") q = q (q != "" ? "&" : "") "distro=" pct_enc(distro)
                if (o != "") q = q (q != "" ? "&" : "") "upstream=" pct_enc(o)
                purl = "pkg:apk/alpine/" pct_enc(p) "@" pct_enc(v) (q != "" ? "?" q : "")
                printf "library\talpine\t%s\t%s\t%s\t\n", p, v, purl
            }
            p = ""; v = ""; a = ""; o = ""
        }
        /^$/ { flush_pkg(); next }
        /^P:/ { p = substr($0, 3); next }
        /^V:/ { v = substr($0, 3); next }
        /^A:/ { a = substr($0, 3); next }
        /^o:/ { o = substr($0, 3); next }
        END { flush_pkg() }
    ' /lib/apk/db/installed >> "$ROWS_FILE"
fi

# -----------------------------------------------------------------------------
# 4. Opt-in: Application Lockfiles (--scan-path)
# -----------------------------------------------------------------------------
parse_requirements_txt() {
    awk '
        {
            line = $0
            sub(/#.*/, "", line)
            gsub(/^[ \t]+|[ \t\r]+$/, "", line)
            if (line == "" || substr(line, 1, 1) == "-") next
            if (match(line, /^[A-Za-z0-9_.-]+[ \t]*==[ \t]*[A-Za-z0-9_.+!-]+/)) {
                seg = substr(line, RSTART, RLENGTH)
                split(seg, kv, "==")
                name = tolower(kv[1]); gsub(/[ \t]+/, "", name)
                ver = kv[2]; gsub(/[ \t]+/, "", ver)
                if (name != "" && ver != "") {
                    printf "library\tpypi\t%s\t%s\tpkg:pypi/%s@%s\t\n", name, ver, name, ver
                }
            }
        }
    ' "$1" >> "$ROWS_FILE"
}

parse_json_lockfile() {
    _file="$1"
    _kind="$2"
    if command -v python3 >/dev/null 2>&1; then
        python3 - "$_file" "$_kind" <<'PYEOF' >> "$ROWS_FILE" 2>/dev/null || true
import json, sys, urllib.parse
path, kind = sys.argv[1], sys.argv[2]
try:
    with open(path, 'r', encoding='utf-8', errors='replace') as fh:
        data = json.load(fh)
except Exception:
    sys.exit(0)

if kind == 'composer':
    for section in ('packages', 'packages-dev'):
        for pkg in data.get(section, []) or []:
            if not isinstance(pkg, dict):
                continue
            full = str(pkg.get('name') or '').strip()
            ver = str(pkg.get('version') or '').strip().lstrip('vV')
            if not full or not ver:
                continue
            if '/' in full:
                vend, name = full.split('/', 1)
                purl = f"pkg:composer/{urllib.parse.quote(vend, safe='')}/{urllib.parse.quote(name, safe='')}@{urllib.parse.quote(ver, safe='.-_')}"
            else:
                vend, name = 'composer', full
                purl = f"pkg:composer/{urllib.parse.quote(name, safe='')}@{urllib.parse.quote(ver, safe='.-_')}"
            print(f"library\t{vend}\t{full}\t{ver}\t{purl}\t")
elif kind == 'npm':
    seen = set()
    pkgs = data.get('packages')
    if isinstance(pkgs, dict):
        for k, meta in pkgs.items():
            if not k or not isinstance(meta, dict):
                continue
            ver = str(meta.get('version') or '').strip()
            if not ver:
                continue
            name = str(meta.get('name') or '').strip()
            if not name:
                idx = k.rfind('node_modules/')
                name = k[idx + 13:] if idx >= 0 else k
            if not name or (name, ver) in seen:
                continue
            seen.add((name, ver))
            if name.startswith('@') and '/' in name:
                scope, pname = name.split('/', 1)
                purl = f"pkg:npm/{urllib.parse.quote(scope, safe='')} /{urllib.parse.quote(pname, safe='')}@{urllib.parse.quote(ver, safe='.-_')}".replace(' ', '')
                vend = scope
            else:
                purl = f"pkg:npm/{urllib.parse.quote(name, safe='')}@{urllib.parse.quote(ver, safe='.-_')}"
                vend = 'npm'
            print(f"library\t{vend}\t{name}\t{ver}\t{purl}\t")
    elif isinstance(data.get('dependencies'), dict):
        def walk(deps):
            for name, meta in deps.items():
                if not isinstance(meta, dict):
                    continue
                ver = str(meta.get('version') or '').strip()
                if ver and (name, ver) not in seen:
                    seen.add((name, ver))
                    purl = f"pkg:npm/{urllib.parse.quote(name, safe='@/')}@{urllib.parse.quote(ver, safe='.-_')}"
                    print(f"library\tnpm\t{name}\t{ver}\t{purl}\t")
                if isinstance(meta.get('dependencies'), dict):
                    walk(meta['dependencies'])
        walk(data['dependencies'])
PYEOF
    fi
}

if [ -n "$SCAN_PATHS" ]; then
    OLD_IFS="$IFS"
    set -f
    IFS=','
    for _dir in $SCAN_PATHS; do
        IFS="$OLD_IFS"
        set +f
        _dir=$(printf '%s' "$_dir" | awk '{gsub(/^[ \t]+|[ \t]+$/, ""); print}')
        if [ -d "$_dir" ] && [ -r "$_dir" ]; then
            find "$_dir" -maxdepth 6 \
                \( -name .git -o -name .svn -o -name vendor -o -name node_modules \) -prune -o \
                \( -name composer.lock -o -name package-lock.json -o -name requirements.txt \) -type f -print 2>/dev/null | \
            while IFS= read -r _lf; do
                case "$_lf" in
                    */composer.lock|composer.lock) parse_json_lockfile "$_lf" composer ;;
                    */package-lock.json|package-lock.json) parse_json_lockfile "$_lf" npm ;;
                    */requirements.txt|requirements.txt) parse_requirements_txt "$_lf" ;;
                esac
            done
        fi
        set -f
        IFS=','
    done
    set +f
    IFS="$OLD_IFS"
fi

# -----------------------------------------------------------------------------
# 5. Opt-in: Global Python Packages (--include-pip)
# -----------------------------------------------------------------------------
if [ "$INCLUDE_PIP" -eq 1 ]; then
    if command -v python3 >/dev/null 2>&1; then
        python3 - <<'PYEOF' >> "$ROWS_FILE" 2>/dev/null || true
import importlib.metadata, urllib.parse
seen = set()
for dist in importlib.metadata.distributions():
    name = (dist.metadata.get('Name') or '').strip()
    ver = (dist.version or '').strip()
    if not name or not ver:
        continue
    key = (name.lower(), ver)
    if key in seen:
        continue
    seen.add(key)
    purl = f"pkg:pypi/{urllib.parse.quote(name.lower(), safe='.-_')}@{urllib.parse.quote(ver, safe='.-_')}"
    print(f"library\tpypi\t{name}\t{ver}\t{purl}\t")
PYEOF
    elif command -v pip3 >/dev/null 2>&1; then
        pip3 list --format=freeze 2>/dev/null | awk -F'==' 'NF==2 && $1!="" && $2!="" {
            n=tolower($1); v=$2; printf "library\tpypi\t%s\t%s\tpkg:pypi/%s@%s\t\n", n, v, n, v
        }' >> "$ROWS_FILE"
    fi
fi

# -----------------------------------------------------------------------------
# 6. Opt-in: Running Container Images (--include-containers)
# -----------------------------------------------------------------------------
collect_containers() {
    _cli="$1"
    command -v "$_cli" >/dev/null 2>&1 || return 0
    "$_cli" ps --format '{{.Image}}' 2>/dev/null | sort -u | while IFS= read -r _img; do
        [ -n "$_img" ] || continue
        _digest=$("$_cli" image inspect --format '{{index .RepoDigests 0}}' "$_img" 2>/dev/null || true)
        printf '%s\t%s\n' "$_img" "$_digest"
    done | awk -F'\t' '
        $1 != "" {
            img = $1; repodigest = $2
            name = img; ver = "latest"; repo_url = ""
            if (index(img, "@sha256:") > 0) {
                split(img, parts, "@")
                name = parts[1]; ver = parts[2]
            } else {
                # Split tag only if colon is after last slash
                slash = 0
                for (i = 1; i <= length(img); i++) if (substr(img, i, 1) == "/") slash = i
                colon = 0
                for (i = slash + 1; i <= length(img); i++) if (substr(img, i, 1) == ":") colon = i
                if (colon > 0) {
                    name = substr(img, 1, colon - 1)
                    ver = substr(img, colon + 1)
                }
            }
            if (repodigest != "" && index(repodigest, "@sha256:") > 0) {
                split(repodigest, dp, "@")
                if (dp[2] != "") ver = dp[2]
            }
            base = name
            n = split(name, segs, "/")
            short_name = segs[n]
            purl = "pkg:oci/" short_name "@" ver
            if (name != short_name) purl = purl "?repository_url=" name
            printf "container\toci\t%s\t%s\t%s\t\n", name, ver, purl
        }
    ' >> "$ROWS_FILE"
}

if [ "$INCLUDE_CONTAINERS" -eq 1 ]; then
    collect_containers docker || true
    collect_containers podman || true
fi

# -----------------------------------------------------------------------------
# 7. Render CycloneDX 1.5 JSON (pure POSIX awk, deterministic deduplication)
# -----------------------------------------------------------------------------
NOW_UTC=$(date -u +"%Y-%m-%dT%H:%M:%SZ" 2>/dev/null || echo "1970-01-01T00:00:00Z")

awk -F'\t' \
    -v ts="$NOW_UTC" \
    -v script_ver="$SCRIPT_VERSION" \
    -v host="$HOST_NAME" \
    -v os_pretty="$OS_PRETTY" \
    -v os_id="$OS_ID" \
    -v os_ver="$OS_VERSION_ID" \
    -v os_code="$OS_CODENAME" \
    -v kernel="$KERNEL_RELEASE" \
    -v arch="$ARCH_MACHINE" \
    -v ip="$PRIMARY_IP" \
    -v mac="$PRIMARY_MAC" \
    -v ci_num="$CI_NUMBER" \
    -v asset_tag="$ASSET_TAG" \
    -v doc_name="$DOC_NAME" '
    function jesc(s) {
        gsub(/\\/, "\\\\", s)
        gsub(/"/, "\\\"", s)
        gsub(/\t/, "\\t", s)
        gsub(/\r/, "\\r", s)
        gsub(/\n/, "\\n", s)
        return s
    }
    function add_prop(k, v) {
        if (v == "") return
        prop_count++
        prop_k[prop_count] = k
        prop_v[prop_count] = v
    }
    BEGIN {
        prop_count = 0
        add_prop("serviceanker:hostname", host)
        add_prop("serviceanker:os_pretty_name", os_pretty)
        add_prop("serviceanker:os_id", os_id)
        add_prop("serviceanker:os_version_id", os_ver)
        add_prop("serviceanker:os_codename", os_code)
        add_prop("serviceanker:kernel", kernel)
        add_prop("serviceanker:architecture", arch)
        add_prop("serviceanker:ip_address", ip)
        add_prop("serviceanker:mac_address", mac)
        add_prop("serviceanker:ci_number", ci_num)
        add_prop("serviceanker:asset_tag", asset_tag)
        add_prop("serviceanker:document_name", doc_name)

        printf "{\n"
        printf "  \"bomFormat\": \"CycloneDX\",\n"
        printf "  \"specVersion\": \"1.5\",\n"
        printf "  \"version\": 1,\n"
        printf "  \"metadata\": {\n"
        printf "    \"timestamp\": \"%s\",\n", jesc(ts)
        printf "    \"tools\": [{\"vendor\": \"ServiceAnker\", \"name\": \"serviceanker-linux-sbom.sh\", \"version\": \"%s\"}],\n", jesc(script_ver)
        printf "    \"component\": {\n"
        printf "      \"type\": \"operating-system\",\n"
        printf "      \"name\": \"%s\",\n", jesc(host)
        printf "      \"version\": \"%s\",\n", jesc(os_ver != "" ? os_ver : kernel)
        printf "      \"description\": \"%s\"\n", jesc(os_pretty)
        printf "    },\n"
        printf "    \"properties\": [\n"
        for (i = 1; i <= prop_count; i++) {
            printf "      {\"name\": \"%s\", \"value\": \"%s\"}%s\n", jesc(prop_k[i]), jesc(prop_v[i]), (i < prop_count ? "," : "")
        }
        printf "    ]\n"
        printf "  },\n"
        printf "  \"components\": [\n"
        comp_count = 0
    }
    {
        ctype = ($1 != "" ? $1 : "library")
        vendor = $2
        name = $3
        ver = $4
        purl = $5
        cpe = $6
        if (name == "") next

        dedup = (purl != "" ? purl : ctype "|" vendor "|" name "|" ver)
        if (dedup in seen) next
        seen[dedup] = 1

        if (comp_count > 0) printf ",\n"
        comp_count++
        printf "    {\"type\": \"%s\", \"name\": \"%s\"", jesc(ctype), jesc(name)
        if (vendor != "") printf ", \"publisher\": \"%s\"", jesc(vendor)
        if (ver != "")    printf ", \"version\": \"%s\"", jesc(ver)
        if (purl != "")   printf ", \"purl\": \"%s\"", jesc(purl)
        if (cpe != "")    printf ", \"cpe\": \"%s\"", jesc(cpe)
        printf "}"
    }
    END {
        printf "\n  ]\n}\n"
    }
' "$ROWS_FILE" > "$JSON_FILE"

COMP_COUNT=$(awk -F'\t' '$3 != "" { k = ($5 != "" ? $5 : $1 "|" $2 "|" $3 "|" $4); if (!(k in s)) { s[k]=1; c++ } } END { print c+0 }' "$ROWS_FILE")

# -----------------------------------------------------------------------------
# 8. Dry-Run / File Output / Secure HTTP Push
# -----------------------------------------------------------------------------
if [ "$DRY_RUN" -eq 1 ]; then
    printf 'ServiceAnker Linux SBOM Dry-Run:\n' >&2
    printf '  Host:       %s\n' "$HOST_NAME" >&2
    printf '  OS:         %s (%s %s)\n' "$OS_PRETTY" "$OS_ID" "$OS_VERSION_ID" >&2
    printf '  Kernel:     %s (%s)\n' "$KERNEL_RELEASE" "$ARCH_MACHINE" >&2
    printf '  Components: %s\n' "$COMP_COUNT" >&2
    printf '  Document:   %s\n' "$DOC_NAME" >&2
fi

if [ -n "$OUTPUT_FILE" ]; then
    if [ -L "$OUTPUT_FILE" ]; then
        echo "Error: Output file '$OUTPUT_FILE' must not be a symlink." >&2
        exit 1
    fi
    cp "$JSON_FILE" "$OUTPUT_FILE"
    printf 'SBOM written to %s (%s components).\n' "$OUTPUT_FILE" "$COMP_COUNT" >&2
fi

if [ -n "$PUSH_URL" ] && [ "$DRY_RUN" -eq 0 ]; then
    if ! command -v curl >/dev/null 2>&1; then
        echo "Error: curl is required for --push-url. Use --output for offline upload." >&2
        exit 1
    fi

    API_KEY="${SA_API_KEY:-}"
    if [ -n "$API_KEY_FILE" ]; then
        if [ ! -r "$API_KEY_FILE" ]; then
            echo "Error: API key file '$API_KEY_FILE' is not readable." >&2
            exit 1
        fi
        _perms=$(ls -Ld "$API_KEY_FILE" 2>/dev/null | awk '{print $1}')
        case "$_perms" in
            ????------) ;;
            *) echo "Warning: API key file '$API_KEY_FILE' should have chmod 0600 permissions." >&2 ;;
        esac
        API_KEY=$(tr -d '\r\n' < "$API_KEY_FILE")
    fi
    if [ -z "$API_KEY" ]; then
        echo "Error: Missing API key. Set SA_API_KEY environment variable or pass --api-key-file." >&2
        exit 1
    fi

    BODY_FILE="$JSON_FILE"
    EXTRA_ENCODING=""
    if [ "$USE_GZIP" -eq 1 ]; then
        if command -v gzip >/dev/null 2>&1; then
            gzip -c "$JSON_FILE" > "$TMP_DIR/sbom.cdx.json.gz"
            BODY_FILE="$TMP_DIR/sbom.cdx.json.gz"
            EXTRA_ENCODING="gzip"
        else
            echo "Warning: gzip not found, sending uncompressed JSON." >&2
        fi
    fi

    # Escape values for curl --config and strip CR/LF so X-API-Key never appears in process argv (ps)
    curl_esc() {
        printf '%s' "$1" | tr -d '\r\n' | sed 's/\\/\\\\/g; s/"/\\"/g'
    }
    CURL_CFG="$TMP_DIR/curl.cfg"
    {
        printf 'header = "X-API-Key: %s"\n' "$(curl_esc "$API_KEY")"
        printf 'header = "Content-Type: application/json"\n'
        printf 'header = "Accept: application/json"\n'
        printf 'header = "X-SBOM-Filename: %s"\n' "$(curl_esc "$DOC_NAME")"
        printf 'header = "X-SBOM-Sync-Os: %s"\n' "$SYNC_OS"
        [ -n "$EXTRA_ENCODING" ] && printf 'header = "Content-Encoding: %s"\n' "$EXTRA_ENCODING"
        [ -n "$CI_NUMBER" ] && printf 'header = "X-CI-Number: %s"\n' "$(curl_esc "$CI_NUMBER")"
        [ -n "$ASSET_TAG" ] && printf 'header = "X-Asset-Tag: %s"\n' "$(curl_esc "$ASSET_TAG")"
        [ -n "$HOST_NAME" ] && printf 'header = "X-CI-Hostname: %s"\n' "$(curl_esc "$HOST_NAME")"
        [ -n "$CACERT_FILE" ] && printf 'cacert = "%s"\n' "$(curl_esc "$CACERT_FILE")"
    } > "$CURL_CFG"

    CURL_PROTO="=https"
    if [ "$INSECURE_HTTP" -eq 1 ]; then
        CURL_PROTO="=https,http"
    fi

    RESP_FILE="$TMP_DIR/response.json"
    HTTP_CODE=$(curl -sS -o "$RESP_FILE" -w '%{http_code}' \
        --proto "$CURL_PROTO" \
        --tlsv1.2 \
        --max-time 60 \
        --config "$CURL_CFG" \
        -X POST \
        --data-binary "@$BODY_FILE" \
        "$PUSH_URL")

    if [ "$HTTP_CODE" -ge 200 ] && [ "$HTTP_CODE" -lt 300 ]; then
        printf 'SBOM pushed successfully (HTTP %s, %s components).\n' "$HTTP_CODE" "$COMP_COUNT" >&2
        cat "$RESP_FILE"
        printf '\n'
    else
        printf 'Error: SBOM push failed (HTTP %s):\n' "$HTTP_CODE" >&2
        cat "$RESP_FILE" >&2
        printf '\n' >&2
        exit 1
    fi
elif [ -z "$OUTPUT_FILE" ] && [ "$DRY_RUN" -eq 0 ]; then
    cat "$JSON_FILE"
fi
