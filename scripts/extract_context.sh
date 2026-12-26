#!/usr/bin/env bash
set -euo pipefail

# Extract key patterns from git history for AI context.
# Output: data/context_patterns.md

TARGET="${1:-data/context_patterns.md}"
TMP=$(mktemp)

{
    echo "# Repository Context Patterns"
    echo ""
    echo "## Recent Code Changes"
    echo ""
    git log --oneline --no-merges -- src/ bot.php tests/ .github/workflows/ 2>/dev/null | grep -v "state:" | head -20 || true
    echo ""
    echo "## Key Decisions (from skill.md)"
    echo ""
    grep -E "^- " skill.md 2>/dev/null | head -30 || true
    echo ""
    echo "## Common Issues"
    echo ""
    grep -i "bug\|fix\|error\|issue" skill.md 2>/dev/null | head -20 || true
} > "$TMP"

mv "$TMP" "$TARGET"
echo "Context extracted to $TARGET"
