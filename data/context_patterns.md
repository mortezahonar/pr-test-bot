# Repository Context Patterns

## Recent Code Changes

a57629e add automatic context extraction to poll workflow

## Key Decisions (from skill.md)

- `state/` بخشی از runtime است: `topics/`, `pending/`, `awaiting/`, `offset.json` و `usernames.json`. محتوای آن را log/report نکن، پاک/reset نکن و با `git add -A` همراه تغییر کد stage نکن. workflow فقط `state` را جداگانه commit/push می‌کند.
- مقدار token، secret، update/message Telegram، متن/تصویر PR، prompt خصوصی و ترجمهٔ خصوصی را چاپ، log، issue، artifact یا commit نکن. فقط نام secret و وجود تنظیم را بررسی کن.
- تماس زنده با Gemini/fallback، Telegram، GitHub dispatch، `setWebhook`، deploy Worker، commit/push و smoke test بیرونی اثر واقعی/مصرف quota دارد؛ فقط با درخواست روشن کاربر. تست آفلاین و fake transport مقدم است.
- `git commit` موفق ولی `git push` با `fetch first`/`non-fast-forward`/`remote contains work that you do not have locally` یعنی state در runner ساخته شده اما remote جلوتر است؛ تا تأیید اصلاح workflow، state دستی reset یا force-push نکن.
- ربات یک chat فقط را پوشش می‌دهد (`chat_id`). update از چت دیگر قبل از هر کار نادیده گرفته می‌شود.
- `allowed_user_ids` خالی = هر کسی در chat مجاز؛ غیر آن فقط idهای فهرست‌شده.
- نوع مورد: PR (`pull`) از REST، issue (`issues`) از REST، discussion (`discussions`) از GraphQL. URLهای host/repo دیگر رد می‌شوند و نوع حدس زده نمی‌شود.
- کلید state: `pr-<n>`، `issue-<n>`، `discussion-<n>`.
- Actionهای مجاز: `topic` (createForumTopic)، `topic_icon` (editForumTopicIcon با emoji)، `message` (sendMessage)، `photo` (sendPhoto با caption اختیاری).
- ترتیب actionها باید ترتیب منبع حفظ شود: متن قبل از تصویر `message`، تصویر `photo`، متن بعد `message`.
- `--update-file`: اگر فایل خالی/نامعتبر بود log می‌کند و خروج می‌کند؛ اگر `github_event` دارد `handleGitHubEvent` وگرنه `handleUpdate`؛ در صورت throw `exit(1)`.
- `--job ID`: `state/pending/ID.json` را می‌خواند، از `next_action` ادامه می‌دهد، پیام completion را در topic می‌فرستد و pending را حذف می‌کند؛ job پیدا نشده یا throw شدن با log و exit 1. برای recovery از state مستقیم استفاده می‌شود، چون worker برای job ۴۹۰۰۶ از دست رفته 404 می‌دهد و job از `/pending` در دسترس نیست.
- `--poll-github` بدون آرگومان به `pollGitHubTopics()` می‌رود و exit می‌کند.
- حالت پیش‌فرض: `getUpdates(offset, 50)`؛ offset ابتدا از `state/offset.json` خوانده می‌شود. برای هر update: offset = `update_id+1` و **قبل از** `handleUpdate` در state ذخیره می‌شود. اگر handler throw شود، log و ادامه؛ چون offset جلو رفته است، update at-most-once است و دوباره دریافت نمی‌شود.
- `getUpdates` با `allowed_updates=["message","callback_query"]`.
- URL کامل PR → `askAbout(pr, topicExists)` (سؤال جدید/آپدیت).
- URL کامل issue/discussion → `runTarget(target)` (job جدید).
- اگر در حالت awaiting عدد (اختیاری `#`) → `askAbout`.
- `/pr[_ ]?topic|update [0-9]+` (اختیاری `@bot`) → اگر با state هم‌خوان نیست `askAbout`، وگرنه `runPlan`.
- `/pr[_ ]?topic|update` بدون عدد → `setAwaiting(userId, mode)` و پیام «شمارهٔ PR چند است؟».
- اگر awaiting بود و متن عدد نبود → پیام خطا و خارج.
- اگر متن با `/` شروع شد و شاخه‌ای نیامد → menu + keyboard؛ بدون `/` سکوت.
- بعد از شاخه‌ها در نهایت `runPlan($pr, $isUpdate)`.
- `runPlan`/`runTarget`:
- `handleJobAction`:
- `github->pull($pr)`؛ اگر `title` یا `user.login` نبود → exception.
- اگر update: `store->loadTopic($pr)`؛ null → `NO_TOPIC`؛ `thread_id` و `last_comment_at` خوانده می‌شود.
- `topicName` (برچسب `[#pr]` + عنوان ترجمه‌شده).
- اگر جدید: `topic` + `header` (author/association/date) + `bodyActions(title + "\n\n" + links + "\n\n" + body)` که دو لینک ابتدایی tracker و GitHub را هم دارد؛ برای topic جدید PR یک action `topic_icon` با `TopicIcon::emoji($pull)` بلافاصله بعد از `topic` اضافه می‌شود.
- سپس `conversationItems($pr, $lastCommentAt)` و برای هر item `itemActions` را append می‌کند.

## Common Issues

- مقدار token، secret، update/message Telegram، متن/تصویر PR، prompt خصوصی و ترجمهٔ خصوصی را چاپ، log، issue، artifact یا commit نکن. فقط نام secret و وجود تنظیم را بررسی کن.
| `src/PrService.php` | ساخت plan برای PR/issue/discussion، ترتیب conversation، actionها |
- نوع مورد: PR (`pull`) از REST، issue (`issues`) از REST، discussion (`discussions`) از GraphQL. URLهای host/repo دیگر رد می‌شوند و نوع حدس زده نمی‌شود.
- کلید state: `pr-<n>`، `issue-<n>`، `discussion-<n>`.
- URL کامل issue/discussion → `runTarget(target)` (job جدید).
| `ghupd:<pr|issue|discussion>:<n>` | answer «در حال بررسی آپدیت...»، حذف keyboard، ساخت URL (`pull` یا `<type>s`)، `runTarget(target, true, messageId)` |
- `issue` یا `discussion` خوانده می‌شود؛ اگر issue دارای `pull_request` بود → exception (این متد برای PR ساخته نشده است).
- کامنت‌ها: discussion از `comments.nodes`، issue از `issueComments`.
- کامنت‌ها (`issueComments`) + reviews (`state` خالی یا `COMMENTED` skip) + timeline events با allowlist: `labeled`, `unlabeled`, `renamed`, `cross-referenced`, `review_requested`, `review_requested_removed`, `closed`, `merged`, `reopened`.
- غیر event → `header` + `bodyActions(body، prefix)`. برای review prefix = ترجمه/برچسب state (`labels['review_state'][$state] ?? state`) + دو newline.
### `bodyActions($body, $prefix = '')`
- `$flush` ترجمهٔ buffer را انجام می‌دهد، prefix را اضافه می‌کند، `message` می‌سازد و pending photos را به `photo` تبدیل می‌کند؛ در پایان buffer flush می‌شود.
- template از `labels['events'][$event]` یا خود event؛ جای‌گذاری `{actor}` (profile link)، `{label}` (label با مربع/mark)، `{old}/{new}` (rename)، `{title}` (source issue title).
- `cross-referenced` اگر `source.issue.html_url` بود URL را append می‌کند.
- `pull/issue/discussion`: `pull` و `issue` از REST، `discussion` از GraphQL (title/body/createdAt/author/comments nodes: body/createdAt/author/authorAssociation/url).
- `referenceUrl(n)`: `issues/n` را می‌خواند و اگر `pull_request` بود `/pull/n` وگرنه `/issues/n`.
- `issueComments`, `reviewComments` (pull review comments), `timeline`, `reviews`, `user`: pagination.
- `parseTargetUrl`: فقط host `github.com` و repo `joomla/joomla-cms`، ۴ segment، نوع pull/issues/discussions، عدد ۱..۹۹۹۹۹۹۹۹؛ خروجی `{type,number,url,key}`؛ `url` از segment اصلی ساخته می‌شود، `key = type-number`.
- `graphql`: POST `/graphql`، اگر ≥400 یا `errors` بود exception عمومی.
- کد PHP باید همیشه مطابق PSR-12 قالب‌بندی شود؛ این قاعده برای همهٔ کدهای مخزن، fixtureهای پیام و هر کدی که در Telegram ارسال می‌شود اعمال می‌شود. استاندارد عمومی است و فقط محدود به یک PR یا fixture نیست. فرمت‌زن عمومی PHP در این مخزن وجود ندارد؛ قالب‌بندی دستی و بررسی با `php -l` و تست‌های اختصاصی انجام می‌شود.
