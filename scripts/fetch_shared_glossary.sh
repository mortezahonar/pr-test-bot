#!/usr/bin/env bash
set -euo pipefail

target="${1:?glossary target path is required}"
url='https://raw.githubusercontent.com/mortezahonar/jcm-bot/master/data/joomla-translation-glossary.md'

mkdir -p "$(dirname "$target")"
curl -fsSL --retry 3 --retry-connrefused "$url" -o "$target"
test -s "$target"
