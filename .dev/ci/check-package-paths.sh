#!/usr/bin/env bash
# Inspect the extracted ZIP, including hidden paths below every declared module.
set -euo pipefail
root=$1
[[ -d $root && ! -L $root ]] || exit 1
entry=$(find "$root" -mindepth 1 \( -type l -o -name '.dev' -o -name '.tmp' -o -name '.env*' \
    -o -name '.git*' -o -name 'AGENTS.md' -o -name '.githooks' -o -name 'node_modules' \
    -o -name 'tests' -o -name 'fixtures' -o -name 'phpunit.xml*' -o -name 'phpcs.xml*' \
    -o -name 'phpstan.neon*' -o -name '.idea' -o -name '.vscode' \) -print -quit)
if [[ -n $entry ]]; then
    echo 'Unexpected development or local file in the extension package.' >&2
    exit 1
fi
