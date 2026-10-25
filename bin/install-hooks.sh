#!/usr/bin/env bash
# ServiceAnker – Git-Hooks Installation
# Konfiguriert das Repository so, dass Git-Hooks aus .githooks/ genutzt werden.

set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(dirname "$SCRIPT_DIR")"

cd "$REPO_ROOT"

echo "==> Konfiguriere Git core.hooksPath auf .githooks..."
git config core.hooksPath .githooks
chmod +x .githooks/* 2>/dev/null || true

echo "==> [OK] Git-Hooks erfolgreich aktiviert!"
echo "    Pre-Commit Hook prüft nun automatisch die Dokumentations-Integrität."
