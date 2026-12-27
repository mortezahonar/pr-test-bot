# Repository Context Patterns

## Key Decisions
- state/ is runtime; don't git add -A with code changes
- Code must never be changed when transferred from PR to Telegram
- Only PSR-12 formatting (multi-line) is allowed
- Topic icons: 🧪 (default), 🔬 (RTC), ✅ (merged), 🗂️ (closed)
- Glossary is required but fetch is resilient (retry + cache + bundled)
- pollGitHubTopics only notifies for real updates
- handleGitHubEvent skips stale events

## Common Issues
- 503 from raw.githubusercontent.com → use bundled glossary
- state push failure → retry with rebase
- topic icon not in sticker set → runtime error
- .bak files accumulate → removed, use atomic write
- GitHub API returns 502 → retry or skip
