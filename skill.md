# Skill: نگهداری و توسعهٔ ربات Telegram/Joomla `mortezahonar/pr-test-bot`

> این سند روی `main` نگهداری می‌شود و نسخهٔ برنچ `docs/pr-test-bot-skill` حذف شده است؛ وضعیت نهایی در بخش ۱۸ است.

این سند بر اساس checkout واقعی مخزن نوشته شده است. اگر checkout ندارید یا commitها تغییر کرده‌اند، ابتدا `git status --short --branch`، `git log -1 --oneline` و `git remote -v` را بررسی کنید (URL دارای credential را چاپ نکن). `mortezahonar/jcm-bot` فقط مرجع read-only برای الگو است؛ هر تغییر را در repo هدف انجام دهید.

> نکتهٔ مهم: در این مخزن `worker/joomla-pr-hook.js` وجود ندارد؛ Worker و KV زیرساخت بیرون از repo هستند. هر ادعایی دربارهٔ Worker را باید از deployment/تست واقعی تأیید کنید، نه از این سند.

---

## ۱) مرزبندی و حفاظت

- `state/` بخشی از runtime است: `topics/`, `pending/`, `awaiting/`, `offset.json` و `usernames.json`. محتوای آن را log/report نکن، پاک/reset نکن و با `git add -A` همراه تغییر کد stage نکن. workflow فقط `state` را جداگانه commit/push می‌کند.
- مقدار token، secret، update/message Telegram، متن/تصویر PR، prompt خصوصی و ترجمهٔ خصوصی را چاپ، log، issue، artifact یا commit نکن. فقط نام secret و وجود تنظیم را بررسی کن.
- تماس زنده با Gemini/fallback، Telegram، GitHub dispatch، `setWebhook`، deploy Worker، commit/push و smoke test بیرونی اثر واقعی/مصرف quota دارد؛ فقط با درخواست روشن کاربر. تست آفلاین و fake transport مقدم است.
- `git commit` موفق ولی `git push` با `fetch first`/`non-fast-forward`/`remote contains work that you do not have locally` یعنی state در runner ساخته شده اما remote جلوتر است؛ تا تأیید اصلاح workflow، state دستی reset یا force-push نکن.

---

## ۲) نقشهٔ فایل‌ها

| مسیر | مسئولیت |
|---|---|
| `bot.php` | bootstrap، guard chat/user، polling/update-file، command/callback، preview، job اجرا، notify GitHub، poll GitHub |
| `config.php` / `config.example.php` | defaults از env و اختیاری `secrets.php` |
| `src/GitHub.php` | REST/GraphQL GitHub، pagination، parse URL |
| `src/PrService.php` | ساخت plan برای PR/issue/discussion، ترتیب conversation، actionها |
| `src/PrJobExecutor.php` / `src/Store.php` | اجرای checkpoint‌شده و state JSON |
| `src/Translator.php` / `src/Persian.php` | حفاظت/بازیابی markup، ترجمه، تاریخ جلالی، RTL |
| `src/Gemini.php` / `src/OpenAiCompatible.php` / `src/FallbackGenerator.php` / `src/TextGenerator.php` | providerها و زنجیره fallback |
| `src/Http.php` | curl JSON/form، proxy، timeout، retry محدود |
| `src/Telegram.php` / `src/TelegramSender.php` | Bot API، sendRichMessage، forum topic، icon |
| `src/TelegramApiException.php` / `src/TelegramRateLimit.php` | خطای کنترل‌شده و pacing/429 |
| `src/TelegramMessageFormatter.php` | LRM، rich message، تشخیص code block |
| `src/LabelColorIcon.php` | نگاشت hex label گیتهاب به نزدیک‌ترین مربع رنگی استاندارد |
| `src/Log.php` | sink ثابت برای generatorها |
| `.github/workflows/bot.yml` | dispatch تلگرام، pending، health check، persist state (fetch/rebase/retry) |
| `.github/workflows/github-poll.yml` | poll GitHub هر ۵ دقیقه، dispatch `poll_github`، persist با fetch/rebase/retry |
| `.github/workflows/manage-label-reference.yml`، `publish-label-reference.yml`، `publish-label-reference-update.yml`، `update-label-reference.yml` | مدیریت/انتشار/ویرایش فرهنگ‌نامهٔ label |
| `scripts/fetch_shared_glossary.sh` | دریافت glossary مشترک |
| `scripts/publish_label_reference.php` | انتشار/به‌روزرسانی پیام label |
| `scripts/edit_label_reference.php` | ویرایش دادهٔ label |
| `scripts/edit_label_message.php` | ویرایش یک پیام label موجود و افزودن یک لینک به انتها |
| `scripts/edit_existing_label_message.php` | ویرایش یک پیام label موجود با رنگ/مربع و رنگ فعلی از GitHub |
| `src/TopicIcon.php` | انتخاب آیکون topic بر اساس merged/RTC |
| `scripts/update_topic_icons.php` | همگام‌سازی آیکون topicها با وضعیت PR (RTC/merged) |
| `.github/workflows/edit-label-message.yml` | اجرای دستی ویرایش یک پیام label با افزودن لینک |
| `.github/workflows/edit-existing-label-message.yml` | ویرایش پیام label با رنگ/مربع و رنگ فعلی از GitHub |
| `.github/workflows/php-tests.yml` | تست‌های PHP روی main (trigger main) |
| `.github/label-edit.json` | payload ویرایش پیام label (url/label/actor/event) |
| `tests/*.php` | تست‌های PHP سفارشی (نه PHPUnit؛ از `assert` محلی استفاده می‌کنند) |
| `data/translate_system.txt` | prompt سیستم ترجمه |
| `data/labels.json` | labelها، associationها، event templates، review states |
| `data/label_reference.json` | فرهنگ‌نامهٔ پایدار Topic 3101 |
| `data/code_message.txt` | متن پیام کد PSR-12 برای اصلاح/ارسال یک‌بارمصور |
| `scripts/fix_code_message.php` | ویرایش/ارسال پیام ۵۰۴۲ با fixture، edit-first و reply fallback |
| `fix-code-message.request.json` | درخواست یک‌بارمصور و پرچم processed |
| `tests/CodeMessageTest.php` | قالب‌بندی fixture پیام کد را بررسی می‌کند |

---

## ۳) قالب‌های ربات و داده

- ربات یک chat فقط را پوشش می‌دهد (`chat_id`). update از چت دیگر قبل از هر کار نادیده گرفته می‌شود.
- `allowed_user_ids` خالی = هر کسی در chat مجاز؛ غیر آن فقط idهای فهرست‌شده.
- نوع مورد: PR (`pull`) از REST، issue (`issues`) از REST، discussion (`discussions`) از GraphQL. URLهای host/repo دیگر رد می‌شوند و نوع حدس زده نمی‌شود.
- کلید state: `pr-<n>`، `issue-<n>`، `discussion-<n>`.
- Actionهای مجاز: `topic` (createForumTopic)، `topic_icon` (editForumTopicIcon با emoji)، `message` (sendMessage)، `photo` (sendPhoto با caption اختیاری).
- ترتیب actionها باید ترتیب منبع حفظ شود: متن قبل از تصویر `message`، تصویر `photo`، متن بعد `message`.

---

## ۴) اجرا و چرخهٔ runtime

### حالت‌های خط
```bash
php bot.php                       # long polling (pollTimeout=50)
php bot.php --once                # یک batch و خروج (pollTimeout=0)
php bot.php --poll-github         # poll topicهای ثبت‌شده
php bot.php --update-file FILE    # یک update ذخیره‌شده
php bot.php --job ID              # یک pending job را مستقیم از state اجرا می‌کند (recovery poll)
```
- `--update-file`: اگر فایل خالی/نامعتبر بود log می‌کند و خروج می‌کند؛ اگر `github_event` دارد `handleGitHubEvent` وگرنه `handleUpdate`؛ در صورت throw `exit(1)`.
- `--job ID`: `state/pending/ID.json` را می‌خواند، از `next_action` ادامه می‌دهد، پیام completion را در topic می‌فرستد و pending را حذف می‌کند؛ job پیدا نشده یا throw شدن با log و exit 1. برای recovery از state مستقیم استفاده می‌شود، چون worker برای job ۴۹۰۰۶ از دست رفته 404 می‌دهد و job از `/pending` در دسترس نیست.
- `--poll-github` بدون آرگومان به `pollGitHubTopics()` می‌رود و exit می‌کند.
- حالت پیش‌فرض: `getUpdates(offset, 50)`؛ offset ابتدا از `state/offset.json` خوانده می‌شود. برای هر update: offset = `update_id+1` و **قبل از** `handleUpdate` در state ذخیره می‌شود. اگر handler throw شود، log و ادامه؛ چون offset جلو رفته است، update at-most-once است و دوباره دریافت نمی‌شود.
- `getUpdates` با `allowed_updates=["message","callback_query"]`.

### bootstrap
1. `require` فایل‌های src، `config.php`، `Http::$proxy`.
2. مقدارهای اجباری `bot_token`، `chat_id`، `gemini_api_key`؛ خالی یا با پیش‌وند `PASTE_` → stderr و exit(1). (توجه: `github_token` و `fallback_api_key` این گیت را نمی‌گذرانند.)
3. `Telegram` با `TelegramRateLimit`، `GitHub` با token، `Gemini` با کلید/مدل‌های comma-separated.
4. اگر `fallback_api_key` خالی نبود، `OpenAiCompatible` به chain اضافه می‌شود؛ `FallbackGenerator` تلاش ترتیبی.
5. `Store($stateDir)`، prompt از `data/translate_system.txt`، glossary از `glossary_path` اگر فایل باشد وگرنه `glossary_url` با `Http::json`؛ خطا/throw می‌کند (ترجمه بدون glossary اجرا نمی‌شود).
6. `labels.json` خوانده و `labels['label_reference']['links']` از `label_reference.json` ساخته می‌شود؛ `Translator`، `PrService`، `PrJobExecutor` ساخته می‌شوند.

---

## ۵) دستورات و callbackها

### متن
- URL کامل PR → `askAbout(pr, topicExists)` (سؤال جدید/آپدیت).
- URL کامل issue/discussion → `runTarget(target)` (job جدید).
- اگر در حالت awaiting عدد (اختیاری `#`) → `askAbout`.
- `/pr[_ ]?topic|update [0-9]+` (اختیاری `@bot`) → اگر با state هم‌خوان نیست `askAbout`، وگرنه `runPlan`.
- `/pr[_ ]?topic|update` بدون عدد → `setAwaiting(userId, mode)` و پیام «شمارهٔ PR چند است؟».
- اگر awaiting بود و متن عدد نبود → پیام خطا و خارج.
- اگر متن با `/` شروع شد و شاخه‌ای نیامد → menu + keyboard؛ بدون `/` سکوت.
- بعد از شاخه‌ها در نهایت `runPlan($pr, $isUpdate)`.

نکته: `rtrim($text, "/ \t")` باعث می‌شود متن با `/` حذف نشود؛ فقط انتهای متن تمیز می‌شود.

### callback
| data | رفتار |
|---|---|
| `ask` | answer با «شمارهٔ PR را بفرست»، `setAwaiting(userId,'auto')`، پیام درخواست عدد |
| `no` | answer، ویرایش پیام با «باشد. کاری انجام نشد.» و keyboard خالی |
| `upd:<n>` / `new:<n>` | answer «در حال پردازش...»، ویرایش پیام «شمارهٔ PR: n»، `runPlan(n, isUpdate)` |
| `ghupd:<pr|issue|discussion>:<n>` | answer «در حال بررسی آپدیت...»، حذف keyboard، ساخت URL (`pull` یا `<type>s`)، `runTarget(target, true, messageId)` |
| `approve:<jobId>` / `cancel:<jobId>` | `handleJobAction` |

`answerCallback` خطا را log می‌کند و ادامه می‌دهد (callback ممکن است منقضی شده باشد).

### مسیر preview/job
- `runPlan`/`runTarget`:
  1. پیام «در حال آماده‌سازی ...» در thread topic اگر وجود دارد.
  2. `plan`/`planTarget`.
  3. در خطا: پیام `NO_TOPIC` مخصوص یا «خطا: ...» و خروج.
  4. job با id تصادفی 12 کاراکتر hex ذخیره می‌شود؛ برای آپدیت `process_message_ids=[statusId]` و `notification_message_id` اگر داده شده.
  5. پیام status با `buildPreview` ویرایش می‌شود.
  6. پیام تأیید با دکمه‌ها و `threadId` همان topic؛ برای آپدیت id پیام تأیید به `process_message_ids` اضافه و job ذخیره می‌شود.
- `handleJobAction`:
  - job ناقص/منقضی → «این پیش‌نویس منقضی شده است.»
  - `cancel` → حذف job و «لغو شد.» در thread topic.
  - `approve` → `PrJobExecutor::execute`، حذف `process_message_ids` و `notification_message_id` (با retry)، `clearGitHubNotification`، ارسال متن کامل/اجرا در thread topic اگر آپدیت، و حذف job.

---

## ۶) `PrService` — ساخت plan

### `plan(int $pr, bool $isUpdate)`
- `github->pull($pr)`؛ اگر `title` یا `user.login` نبود → exception.
- اگر update: `store->loadTopic($pr)`؛ null → `NO_TOPIC`؛ `thread_id` و `last_comment_at` خوانده می‌شود.
- `topicName` (برچسب `[#pr]` + عنوان ترجمه‌شده).
- اگر جدید: `topic` + `header` (author/association/date) + `bodyActions(title + "\n\n" + links + "\n\n" + body)` که دو لینک ابتدایی tracker و GitHub را هم دارد؛ برای topic جدید PR یک action `topic_icon` با `TopicIcon::emoji($pull)` بلافاصله بعد از `topic` اضافه می‌شود.
- سپس `conversationItems($pr, $lastCommentAt)` و برای هر item `itemActions` را append می‌کند.
- اگر update و `count($actions)===0` → warning `No new items.` (اما job ساخته می‌شود).
- خروجی: `pr, is_update, topic_name, thread_id, actions, last_item_at, warnings`.

### `planTarget(array $target, bool $isUpdate = false)`
- `issue` یا `discussion` خوانده می‌شود؛ اگر issue دارای `pull_request` بود → exception (این متد برای PR ساخته نشده است).
- عنوان/نویسنده/زمان/association؛ اگر عنوان یا نویسنده خالی → exception.
- `topicName` نوع‌دار (`[بحث #n]`/`[ایشو #n]`).
- اگر جدید: `topic` + `header` + `bodyActions(title + "\n\n" + url + "\n\n" + body)`.
- کامنت‌ها: discussion از `comments.nodes`، issue از `issueComments`.
- `after = existingTopic.last_item_at` (فقط update)؛ `lastItemAt = after` (update) یا `createdAt` (جدید).
- اگر update و `after` خالی بود → همهٔ کامنت‌ها شامل می‌شوند.
- کامنت با author یا body خالی skip می‌شود.
- اگر update و هیچ کامنتی جدید نبود → `actions` خالی بدون warning (مطابق کد).

### `conversationItems($pr, ?string $after)`
- کامنت‌ها (`issueComments`) + reviews (`state` خالی یا `COMMENTED` skip) + timeline events با allowlist: `labeled`, `unlabeled`, `renamed`, `cross-referenced`, `review_requested`, `review_requested_removed`, `closed`, `merged`, `reopened`.
- هر مورد: `type`, `created_at`, `login`, `author_association` و برای review `state`/`body`، برای event `event`/`raw`.
- sort با `strcmp` روی `created_at` (رشته‌ای ISO)؛ سپس اگر `after` خالی نبود، `> $after` را فیلتر می‌کند.

### `itemActions($item)`
- event → یک `message` با `eventMessage`.
- غیر event → `header` + `bodyActions(body، prefix)`. برای review prefix = ترجمه/برچسب state (`labels['review_state'][$state] ?? state`) + دو newline.

### `bodyActions($body, $prefix = '')`
- روی `segments` جریان می‌گیرد؛ متن در `$buffer` جمع می‌شود. `quoteDepth` با شمارش `<blockquote`/`</blockquote>` به‌روز می‌شود.
- اگر خارج از quote بود و img در `$pendingPhotos` بود، buffer flush و img `photo` می‌شود (caption = alt یا آخرین خط ترجمه‌شده، ترجمه و RTL).
- اگر داخل quote بود، img در `$pendingPhotos` انبار می‌شود تا بعد از پایان quote ارسال شود.
- `$flush` ترجمهٔ buffer را انجام می‌دهد، prefix را اضافه می‌کند، `message` می‌سازد و pending photos را به `photo` تبدیل می‌کند؛ در پایان buffer flush می‌شود.
- اگر ترجمه خالی شد segment نادیده گرفته می‌شود؛ ممکن است action صفر تولید شود.
- نکته: این پیاده‌سازی برای کد فعلی main است؛ کلید آن جریان روی `segments` و نگه‌داردن `quoteDepth` است.

### `segments($body)`
- `preg_split('#(<img\b[^>]*>)#i')`؛ هر img `['type'=>'img','src'=>...,'alt'=>...]`، بقیه text.

### `eventMessage($item)`
- template از `labels['events'][$event]` یا خود event؛ جای‌گذاری `{actor}` (profile link)، `{label}` (label با مربع/mark)، `{old}/{new}` (rename)، `{title}` (source issue title).
- `cross-referenced` اگر `source.issue.html_url` بود URL را append می‌کند.
- خروجی `Persian::rtl`.

### `coloredLabelLink` / `LabelColorIcon`
- `LabelColorIcon::forHex(string $hex): string` رنگ hex label گیتهاب را به نزدیک‌ترین مربع رنگی استاندارد (`⬛ ⬜ 🟥 🟧 🟨 🟩 🟦 🟪 🟫`) نگاشت می‌کند؛ این تقریب رنگی است، نه hex دقیق. قهوه‌ای برای نارنجی/زرد تیره استفاده می‌شود.
- `coloredLabelLink` خروجی `$icon . ' <mark>' . labelLink($name) . '</mark> ' . $icon` را می‌سازد؛ `<mark>` هایلایت پیش‌فرض تلگرام را می‌دهد (استایل inline `background` در پیام غنی تلگرام پشتیبانی نمی‌شود) و مربع‌ها ابتدا و انتهای لیبل‌اند.
- اگر رنگ خالی بود، فقط `labelLink` برمی‌گردد.
- `scripts/edit_existing_label_message.php` همین منطق را دارد و رنگ را از GitHub می‌خواند؛ `GITHUB_TOKEN` اختیاری برای پرهیز از rate limit است.

### `labelLink` / `labelSearchUrl`
- اگر در `label_reference.links` بود همان لینک؛ وگرنه URL جست‌وجوی GitHub `.../pulls?q=is%3Apr+state%3Aopen+label:...` (label ساده rawurlencode، غیر ساده با `%22...%22`).

### `header($login, $association, $createdAt)`
- `realName` (از cache یا GitHub user) + برچسب association + profile link + تاریخ `Persian::date`.

### `topicName` (PR)
- اگر عنوان با `[version]` شروع شد version را جدا می‌کند؛ ترجمه را انجام می‌دهد و برچسب `[...]` ابتدایی را حذف می‌کند؛ خروجی `[#pr] - [version] translated`.

### `profileLink` / `realName` / `flushNames`
- `realName` در `state/usernames.json` cache می‌کند و هر بار نوشت (LOCK_EX)؛ نام خالی → login.

### نکات دقیق/نقص
- `plan` PR کامنت، review و timeline را می‌گیرد؛ `reviewComments` (PR review comments) در `plan` صدا زده نمی‌شود.
- `planTarget` در update بدون کامنت جدید، job خالی می‌سازد (بدون warning).
- `bodyActions` برای متن خالی/image بدون alt ممکن است action کمتری بسازد.
- مربع color نزدیک‌ترین رنگ استاندارد است، نه hex دقیق؛ بک‌گراند `<mark>` هایلایت پیش‌فرض تلگرام است، نه رنگ لیبل. برای بک‌گراند رنگ دقیق به عکس نیاز است که در این متد استفاده نشده.

---

## ۷) `PrJobExecutor` — اجرا و checkpoint

- `previewCounts`: فقط `kind=message` و `kind=photo` را شمارد؛ `topic` حساب نمی‌شود.
- `execute(jobId, job)`:
  1. اگر `actions` آرایه نبود → exception.
  2. `$nextAction` از job clamp می‌شود؛ `sent`/`photos` از job.
  3. حلقه از `nextAction`: `topic` → createForumTopic و thread_id؛ `topic_icon` → editForumTopicIconByEmoji با emoji action؛ `message` → sendMessage؛ `photo` → sendPhoto (caption اختیاری).
- action `topic_icon` باید بلافاصله پس از `topic` باشد؛ executor آن را روی topic جدید اجرا می‌کند و `topic_icon` را در state ذخیره می‌کند.
  4. بعد از هر action: `thread_id`, `next_action=index+1`, `sent`, `photos` و savePending. اگر API خطا داد، job با progress قبلی می‌ماند و exception به caller می‌رسد (no retry در executor).
  5. اگر `state_saved` نبود:
     - update و `last_item_at` غیرخالی: `updateTypedTopic(topic_key, last_item_at)` یا `updateLastCommentAt(pr, last_item_at)`.
     - جدید: ساخت topic با `thread_id`, `topic`, `source_type/url`, `last_comment_at/last_item_at`, `created_at`؛ اگر `topic_key` بود `saveTypedTopic` وگرنه `saveTopic` با `tracker`/`github` links.
  6. `state_saved=true`, `next_action=actionCount`, save.
  7. خروجی: `thread_id` و متن فارسی `انجام شد. پیام: X — عکس: Y`.
- **مشکل شناخته‌شده:** اگر `actions` خالی باشد، حلقه اجرا نمی‌شود، اما به completion می‌رسد و متن 0/0 ارسال می‌شود؛ در حالت جدید یک topic رکورد با `thread_id=0` هم ساخته می‌شود. در آپدیت فقط timestamp topic به‌روز می‌شود. باید قبل از loop بررسی و job را no-op/حذف کند.

---

## ۸) `Store` و schema

- پوشه‌ها: `state/topics`, `state/pending`, `state/awaiting` (در конструктор ساخته می‌شوند).
- `topics/<n>.json`: `{ "<n>": {thread_id, topic, source_type, source_url, last_comment_at, last_item_at, created_at, notification_message_id?, last_github_seen_at?, last_github_delivery?, tracker?, github?} }`
- `topics/<type>-<n>.json`: `{ "<type>-<n>": {...same fields...} }`
- `saveTopic` اگر فایل وجود داشته باشد `.bak.<Ymd-His>` می‌سازد.
- `pending/<id>.json`: job کامل با `actions`, `next_action`, `sent`, `photos`, `thread_id`, `is_update`, `source_type`, `pr`, `topic_key`, `last_item_at`, `warnings`, `notification_message_id`, `process_message_ids`, `state_saved`.
- `awaiting/<digits>.json`: `{command, at}`؛ `getAwaiting` بیش از 1800 ثانیه را پاک می‌کند.
- `offset.json`: `{offset: int}`؛ `writeJson` با `LOCK_EX` و JSON pretty/Unicode/سlash بدون escape.
- `loadPending` id را با regex `[a-zA-Z0-9_-]+` اعتبارسنجی می‌کند.
- `updateTypedTopic` اگر topic نبود هیچ کاری نمی‌کند.

---

## ۹) `GitHub`

- `paginate(path)`: per_page=100، page تا 20، تا وقتی صفحه <100 یا لیست نبود (object تک) توقف؛ ترتیب و ادغام حفظ می‌شود.
- `pull/issue/discussion`: `pull` و `issue` از REST، `discussion` از GraphQL (title/body/createdAt/author/comments nodes: body/createdAt/author/authorAssociation/url).
- `referenceUrl(n)`: `issues/n` را می‌خواند و اگر `pull_request` بود `/pull/n` وگرنه `/issues/n`.
- `issueComments`, `reviewComments` (pull review comments), `timeline`, `reviews`, `user`: pagination.
- `parseTargetUrl`: فقط host `github.com` و repo `joomla/joomla-cms`، ۴ segment، نوع pull/issues/discussions، عدد ۱..۹۹۹۹۹۹۹۹؛ خروجی `{type,number,url,key}`؛ `url` از segment اصلی ساخته می‌شود، `key = type-number`.
- `request`: headers Accept/Version/User-Agent و Bearer اگر token؛ 403/429 و هر ≥400 با `raw` در پیام exception (این پیام ممکن است بدنه‌ی پاسخ را لو بدهد؛ در کار واقعی گزارش نکن).
- `graphql`: POST `/graphql`، اگر ≥400 یا `errors` بود exception عمومی.
- نقص: `request` در 403/429 بدنه‌ی خام را در پیام می‌گذارد؛ retry/status محدود ندارد.

---

## ۱۰) ترجمه، Persian، Telegram، HTTP، providerها

### `Translator`
- `translateTitle` → `translate($text,false)`؛ `translateBody` اگر ورود HTML به‌سپرمد همان را normalize/translate می‌کند، وگرنه اول بلوک‌های نقل قول Markdown را به `<blockquote>` HTML تبدیل می‌کند (یا `looksLikeHtml` HTML را مستقیم می‌پذیرد) و بعد normalize/translate.
- `normalize`: `\r\n` → `\n`، `<br>` → newline، `<hr>` → marker، فاصله بین `</p><p>`، حذف `<p>/</p>`، حذف برخی tags، collapse خطوط خالی.
- `protect`/`restore`: atomها برای documentation block، commit hash، URL/anchor، code، mention/entity و shortcodes (بسته به prompt)؛ markerها با `[[...]]`/`⟦...⟧` (بسته به پیاده‌سازی) محافظت می‌شوند. فنس‌های کد (```/~~~) و بلوک‌های HTML `<pre>` هم قبل از ترجمه atom می‌شوند؛ خروجی فنس `<pre><code class="language-...">` است، محتوایش ترجمه نمی‌شود و خط خالی‌های داخل کد پس از collapse هم حفظ می‌شوند.
- `postProcess`: tidy tags و collapse blank lines؛ خروجی trim.
- ورودی خالی → خالی.

### بلوک نقل قول گیتهاب

- body پیش‌فرض GitHub API Markdown است؛ `looksLikeHtml` اگر `<p>/<div>/<blockquote>/<img>/<ul>/<ol>/<table>/<h1>-<h6>/<pre>/<figure>` دید، HTML را مستقیم می‌پذیرد؛ وگرنه `markdownBlockquotesToHtml` نقل قول‌های Markdown (including تودرتو) و فنس‌ها را به `<blockquote>`/بدون تغییر تبدیل می‌کند.
- مرزهای `<blockquote>` به atom `quote_open`/`quote_close` تبدیل می‌شوند تا provider متن نقل قول را ترجمه کند ولی Telegram یک بلوک واقعی بگیرد.
- فنس‌های کد (```/~~~) قبل از تشخیص نادیده گرفته می‌شوند؛ خطوط `>` داخل کد نقل قول حساب نمی‌شوند.
- متن کامل نقل قول ترجمه می‌شود و خلاصه/حذف نمی‌شود؛ مرزها به atom تبدیل می‌شوند. اگر تعادل تگ‌ها برقرار نبود، تگ‌ها حذف و متن خام می‌ماند تا خطای ارسال رخ ندهد.
- تصویر داخل نقل قول پیام نقل قول را از متن جدا نمی‌کند: متن کامل نقل قول در یک پیام و تصویر بعد از آن ارسال می‌شود.
- `PrService::bodyActions` depth quote را می‌شمارد و img را داخل quote در صف نگه می‌دارد؛ این کد در main موجود است.
- تلگرام: `<blockquote>` بلوک نقل قول است؛ با reply quote (نقل از پیامِ ریپل‌شده) فرق دارد. پشتیبانی بلوک در rich message باید با تست زنده تأیید شود؛ فالبک بدون خطا لازم است.
- API: برای `body_html` media type `application/vnd.github.html+json` یا `full+json` را بفرست؛ کد فعلی `body` Markdown را می‌خواند و Markdown quotes را تبدیل می‌کند.
- تست: `tests/TranslatorBlockQuoteTest.php` (HTML، Markdown، تودرتو، فنس، تصویر درون نقل قول).

### `Persian`
- ثابتها: RLM `U+200F`، ZWNJ، NBSP، SEPARATOR_DASH `U+2015`.
- `date($iso)`: UTC → Iran (+3:30) با تبدیل جلالی الگوریتمی (تقویم جلالی با طول ماه ثابت ۳۱/۳۱/۳۱/۳۱/۳۱/۳۱/۳۰/۳۰/۳۰/۳۰/۳۰/۲۹ و سال غیابی)، خروجی `روز ماه سال — ساعت HH:MM` با اعداد فارسی؛ timestamp نامعتبر → خام.
- `rtl`: هر خط؛ خط خالی، خطی که از RLM شروع شده، و خطی که اولین کاراکترش `[A-Za-z0-9/<]` است را عوض نمی‌کند؛ بقیه با RLM شروع می‌شوند. خطوط داخل فنس کد (```/~~~) یا بلوک HTML `<pre>` با LRM `U+200E` شروع می‌شوند (نه RLM) و خط خالی آن‌ها دست‌نخورده می‌ماند، پس کد درون متن RTL به‌صورت LTR isolated می‌ماند. خط HTML هم عوض نمی‌شود.
- `separator()`: RLM + ۱۷ خط تیره.
### Persian
- ثابتها: RLM `U+200F`، ZWNJ، NBSP، SEPARATOR_DASH `U+2015`.
- `date($iso)`: UTC → Iran (+3:30) با تبدیل جلالی الگوریتمی (تقویم جلالی با طول ماه ثابت ۳۱/۳۱/۳۱/۳۱/۳۱/۳۱/۳۰/۳۰/۳۰/۳۰/۳۰/۲۹ و سال غیابی)، خروجی `روز ماه سال — ساعت HH:MM` با اعداد فارسی؛ timestamp نامعتبر → خام.
- `rtl`: هر خط؛ خط خالی، خطی که از RLM شروع شده، و خطی که اولین کاراکترش `[A-Za-z0-9/<]` است را عوض نمی‌کند؛ بقیه با RLM شروع می‌شوند. خطوط داخل فنس کد (```/~~~) یا بلوک HTML `<pre>` با LRM `U+200E` شروع می‌شوند (نه RLM) و خط خالی آن‌ها دست‌نخورده می‌ماند، پس کد درون متن RTL به‌صورت LTR isolated می‌ماند. خط HTML هم عوض نمی‌شود.
- `separator()`: RLM + ۱۷ خط تیره.
### Persian
- ثابتها: RLM `U+200F`، ZWNJ، NBSP، SEPARATOR_DASH `U+2015`.
- `date($iso)`: UTC → Iran (+3:30) با تبدیل جلالی الگوریتمی (تقویم جلالی با طول ماه ثابت ۳۱/۳۱/۳۱/۳۱/۳۱/۳۱/۳۰/۳۰/۳۰/۳۰/۳۰/۲۹ و سال غیابی)، خروجی `روز ماه سال — ساعت HH:MM` با اعداد فارسی؛ timestamp نامعتبر → خام.
- `rtl`: هر خط؛ خط خالی، خطی که از RLM شروع شده، و خطی که اولین کاراکترش `[A-Za-z0-9/<]` است را عوض نمی‌کند؛ بقیه با RLM شروع می‌شوند. خطوط داخل فنس کد (```/~~~) یا بلوک HTML `<pre>` با LRM `U+200E` شروع می‌شوند (نه RLM) و خط خالی آن‌ها دست‌نخورده می‌ماند، پس کد درون متن RTL به‌صورت LTR isolated می‌ماند. خط HTML هم عوض نمی‌شود.
- `separator()`: RLM + ۱۷ خط تیره.
- `faDigits` / `latinDigits` (فارسی/عربی → لاتین).
- کد PHP باید همیشه مطابق PSR-12 قالب‌بندی شود؛ این قاعده برای همهٔ کدهای مخزن، fixtureهای پیام و هر کدی که در Telegram ارسال می‌شود اعمال می‌شود. استاندارد عمومی است و فقط محدود به یک PR یا fixture نیست. فرمت‌زن عمومی PHP در این مخزن وجود ندارد؛ قالب‌بندی دستی و بررسی با `php -l` و تست‌های اختصاصی انجام می‌شود.
- **کد هیچ‌گاه تغییر داده نمی‌شود**: هر کدی که از GitHub به Telegram منتقل می‌شود باید دقیقاً همان چیزی باشد که در PR/source است، بدون هیچ تغییری در منطق، کامنت‌ها، فاصله‌ها یا خطوط خالی. فقط قالب‌بندی PSR-12 (چندخطی کردن کد یک‌خطی) مجاز است، و آن هم باید دقیقاً مطابق استاندارد باشد. از این به بعد هم همین باید باشد و نباید عوض شود.

### `TelegramMessageFormatter`
- `prefixLrm`: اگر code block کامل (``` یا `<pre>`/`<code>`) بود یا از LRM/entity LRM شروع شد، بدون تغییر؛ وگرنه LRM اول.
- `richMessage`: newline → `<br>`، پا به ۱۷ تیره؟ نه: `html . '<br>'` و `is_rtl=true`، JSON.
- `isCodeBlock` فقط برای probe؛ متن اصلی دست‌نخورده.

### `Telegram`
- `sendMessage` از `sendRichMessage` با `rich_message` (HTML/RTL) و optional `message_thread_id`/`reply_markup`؛ parse entity خطا → متن/caption/rich html|markdown escape و retry یک‌باره.
- `sendPhoto` از `sendPhoto` (not rich) با caption LRM + `parse_mode=HTML`؛ timeout 120.
- `editMessageText` rich با retry شبکه ۲؛ `editMessageCaption`؛ `deleteMessage`؛ `answerCallbackQuery` (LRM).
- `createForumTopic` با `icon_custom_emoji_id` از `laboratoryIconId` (کاشته‌شده؛ اگر sticker 🧪 نبود exception).
- `iconIdByEmoji` از `getForumTopicIconStickers` شناسهٔ custom emoji را با emoji پیدا/کاشت می‌کند؛ `editForumTopicIconByEmoji` همان را روی topic ست می‌کند.
- `editForumTopicIcon`، `editForumTopic`، `getForumTopicIconStickers`.
- `editForumTopicIcon` با `topic_not_modified` یعنی آیکون از قبل همان است؛ موفق/بدون تغییر حساب می‌شود (تست زندهٔ آیکون این را کشف و fix کرد).

### `TopicIcon`

- `TopicIcon::emoji(array $pull): string` اول `merged` را ✅ می‌گیرد؛ بعد برچسب `RTC` را 🔬 و در غیر این صورت 🧪 را برمی‌گرداند. merged بر RTC اولویت دارد.
- همهٔ sendهای متنی/فوتو/topic/answer از `TelegramRateLimit` رد می‌شوند؛ `editForumTopic` بدون rate limit (دقیقاً طبق کد).

### `TelegramRateLimit`
- `minimumIntervalMicroseconds` پیش‌فرض ۳.۶ ثانیه؛ `maximumRetryAfterSeconds` ۱۲۰؛ clock/wait قابل injection.
- `call`: pace، اجرا؛ اگر 429 با `retry_after` معتبر (۱..۱۲۰) بود یک بار wait و retry؛ خطای غیر 429 یا retry_after نامعتبر/بیش از سقف throw. failed attempts هم در pace شمرده می‌شوند.

### `TelegramApiException`
- فقط `method`, `apiErrorCode`, `retryAfter`, `parseError`, `reason`؛ پیام بدون raw body؛ `reason` از matched keywords (`thread_not_found`, `topic_not_modified`, `topic_closed`, `not_enough_rights`, `message_not_found`, `invalid_topic_icon`, `bad_request`).

### `Http`
- `json(method,url,headers,body,timeout=60)`: curl، follow location، connect timeout 20، proxy؛ JSON body؛ `['status','raw','json']`؛ اگر `curl_exec` false → exception با URL (لو نشود).
- `form(url,fields,timeout=60,networkRetries=0)`: retries به سقف ۲، wait ۱s و ۲s؛ برنکننده/فرم multipart نیست، فیلدها به‌صورت POST fields.

### Providerها
- `Gemini`: endpoint `.../models/<model>:generateContent`، systemInstruction + contents، temperature 0، topP 0.95، maxOutputTokens 8192؛ مدل‌ها comma-separated (پیش‌فرض `gemini-3.5-flash`)؛ ۳ تلاش برای هر مدل؛ retryable 429/500/502/503/504 با sleep ۳*attempt؛ خطای transport فوراً به مدل بعدی؛ بدون text هم break؛ در پایان آخرین خطا throw (پیام شامل raw).
- `OpenAiCompatible`: `<baseUrl>/chat/completions`، messages system/user، temperature 0، max_tokens 8192؛ ۳ تلاش و همان retryable/delay؛ بدون content → exception.
- `FallbackGenerator`: ترتیبی، اولین موفق؛ آخرین خطا throw.
- `TextGenerator`: interface `generate(system, userText, timeout=60): string`.

---

## ۱۱) توابع کمکی `bot.php`

- `githubEventTarget($event,$payload)`: mapping رویدادها به item؛ برای `issues`/`issue_comment` اگر `pull_request` بود `html_url` را به `/pull/<n>` بازنویسی؛ `parseTargetUrl`.
- `githubEventTimestamp`: comment/pull/issue/discussion را از `updated_at`/`updatedAt`/`created_at`/`createdAt`.
- `handleGitHubEvent($envelope)`: target؛ topic با `thread_id>=1` لازم؛ dedupe با `last_github_delivery`؛ `last_github_seen_at` با eventAt بزرگ‌تر؛ `notifyGitHubUpdate`؛ برای رویداد `pull_request` آیکون topic از payload (`merged`/labels) با `TopicIcon` و `syncTopicIcon` به‌روز می‌شود؛ `topic_icon` در state مقایسه/ذخیره می‌شود؛ ذخیره delivery.
- `syncTopicIcon`: آیکون را فقط اگر با `topic_icon` state یکسان نبود ست می‌کند؛ `topic_not_modified` هم state را به‌روز می‌کند؛ خطا لاگ می‌شود و نوتیفیکاسیون متوقف نمی‌شود.
- `pollGitHubTopics()`: برای هر topic، after = `last_github_seen_at` یا `last_comment_at/last_item_at`؛ کامنت‌ها (discussion: nodes، غیر: issueComments) با `updated_at`؛ اگر تازه بود notify و `last_github_seen_at` را به جدیدترین بزند و save. فقط کامنت، نه review/event/ویرایش review.
- **اصلاح:** poll دیگر اعلان نمی‌فرستد. فقط `last_github_seen_at` را به‌روز می‌کند (safety net). اعلان‌ها فقط از GitHub webhooks (`handleGitHubEvent`) می‌آیند، و آن هم فقط اگر رویداد real باشد (stale events skip می‌شوند). این از اعلان‌های اشتباه جلوگیری می‌کند.
- `notifyGitHubUpdate`: متن `🔔 <label> #n در GitHub به‌روزرسانی شد.` با دکمهٔ `🔄 آپدیت` (`ghupd:type:n`); اگر `notification_message_id` بود edit، در صورت `message_not_found` send و ذخیره؛ thread topic.
- `updateKeyboard`: همان دکمهٔ واحد.
- `clearGitHubNotification`: `notification_message_id` را از topic/typed topic حذف و save.
- `removeUpdateNotification`: دو بار delete؛ در صورت شکست edit به «✅ آپدیت با موفقیت ارسال شد.» با keyboard خالی.
- `buildPreview`: خطوط `پیش‌نمایش <type> #n (آپدیت/تاپیک جدید)`، `عنوان تاپیک: ...`، `تعداد پیام`، `تعداد عکس` و warnings.

---

## ۱۲) workflowها و scripts

### `.github/workflows/bot.yml`
- trigger: `repository_dispatch` types `[telegram,github]` و `workflow_dispatch` (inputs `poll`, `update_topic_icons`).
- concurrency group `pr-test-bot` بدون cancel؛ timeout 30 دقیقه؛ permissions `contents: write`.
- checkout main، fetch glossary به `/tmp/pr-bot/joomla-translation-glossary.md`.
- dispatch: `GET $HOOK_URL/pending/$KEY` با `X-Bot-Secret`؛ 200/بدنه → process با `php bot.php --update-file`; 404 → skip (dispatch تکراری)؛ status دیگر → fail.
- `workflow_dispatch`: `--once` یا `scripts/update_topic_icons.php`؛ health check `getWebhookInfo` و اگر URL غلط بود `setWebhook` با secret و allowed_updates.
- persist state همیشه: `git add -A state`، commit و در حلقه ۳ مرحله `fetch origin main` → `rebase origin/main` → `push origin HEAD:main`؛ بعد از ۳ fail exit ۱. (قبل از اصلاح، `bot.yml` فقط `git push` می‌کرد و با state هم‌زمان `fetch first` می‌داد؛ همین باعث ماندن یک pending job برای ۴۹۰۰۶ و نرسیدن آپدیت شد.)

### `.github/workflows/github-poll.yml`
- trigger: `schedule: */5 * * * *`، `workflow_dispatch` (input `poll_github`)، `repository_dispatch: [poll_github]`.
- concurrency جدا، timeout 15، permissions contents write.
- glossary fetch، `php bot.php --poll-github`، persist: commit و در حلقه ۳ مرحله `fetch origin main` → `rebase origin/main` → `push origin HEAD:main`؛ در شکست `rebase --abort` و sleep ۲؛ بعد از ۳ fail → exit 1.
- code message fix: هر اجرا `fix-code-message.request.json` را می‌بیند؛ اگر `processed=false` است، متن را از `data/code_message.txt` می‌خواند، بلوک را به `<pre><code>` تبدیل و `Persian::rtl` را اعمال می‌کند، اول edit و بعد reply ارسال می‌کند و درخواست را processed علامت می‌زند. مرحلهٔ workflow و `git add` در persist آن را به‌روز می‌کند. Bot API پیام را نمی‌خواند؛ متن از repo می‌آید و بات باید مجوز edit/send داشته باشد. درخواست یک‌بارمصور است و بعد از processed=true هیچ کاری نمی‌کند. کد هیچ‌گاه تغییر داده نمی‌شود؛ دقیقاً همان چیزی که در PR/source است باید بیاید، بدون هیچ تغییری در منطق، کامنت‌ها، فاصله‌ها یا خطوط خالی. فقط قالب‌بندی PSR-12 مجاز است. PSR-12 استاندارد عمومی برای همهٔ کدهاست؛ فقط محدود به این PR یا fixture نیست.
- recovery: هر اجرا، stuck job ۴۹۰۰۶ (`28f240b53724`، checkpoint ۳۲/۳۳) را از state file مستقیم با `php bot.php --job $KEY` اجرا می‌کند؛ worker برای job ۴۹۰۰۶ از دست رفته 404 می‌دهد و job از `/pending` در دسترس نیست. job missing/complete skip می‌شود. کلید برای این one-off هاردکد شده؛ بعد از تأیید کامل‌شدن می‌توان مرحله را برداشت.
- نکتهٔ تاریخچه: نسخهٔ قبلی این مرحله state را به `docs/pr-test-bot-skill` push می‌کرد، در حالی که checkout `main` بود؛ به‌همین‌دلیل `state/topics/49025.json` add/add conflict می‌داد و ۹ اجرا fail می‌کرد. با commit `09a03c0` مقصد به `main` تغییر کرد.
- اگر notify ارسال شود ولی push state fail باشد، هر poll بعدی همان تغییر را تکراری notify می‌کند (مشاهده شد: ۹–۱۰ پیام تکراری برای 49226 در تپیک 4916). با push موفق به main، poll `51591936384` دیگر 49226 را notify نکرد.
- تأیید: `51591123233` (09a03c0) success و state `f377d85`؛ `51591936384` (f377d857) success. اجرای `51589496460` روی commit قدیمی است و با کد جدید معنای فعلی ندارد.

### scripts
- `fetch_shared_glossary.sh`: دریافت URL مشترک به مسیر داده‌شده.
- `publish_label_reference.php`: `--update` پیام‌های موجود را با شناسهٔ URL ویرایش می‌کند (`topic_not_modified` نادیده)؛ `--summary` خلاصه؛ حالت عادی رکوردهای فاقد لینک را منتشر می‌کند.
- `edit_label_reference.php`: ویرایش داده.
- `update_topic_icons.php`: رکوردهای topic را می‌خواند؛ برای PR شماره را از key/URL می‌گیرد، PR را از GitHub می‌خواند و آیکون را با `TopicIcon` می‌سازد (merged ✅، RTC 🔬، غیر آن 🧪)؛ اگر با `topic_icon` state یکسان بود دست نمی‌زند، وگرنه با `editForumTopicIconByEmoji` ست و `topic_icon` را save می‌کند. برای غیر PR آیکون 🧪 است. `TOPIC_NOT_MODIFIED` = unchanged؛ خطاها در stderr و exit ۱.
- `fix_code_message.php`: اسکریپت یک‌بارمصور پیام کد ۵۰۴۲ است؛ متن را از `data/code_message.txt` می‌گیرد، بلوک را به `<pre><code>` تبدیل و `Persian::rtl` را اعمال می‌کند، اول edit و بعد reply ارسال می‌کند و درخواست را processed علامت می‌زند. کد هیچ‌گاه تغییر داده نمی‌شود؛ دقیقاً همان چیزی که در PR/source است باید بیاید، بدون هیچ تغییری در منطق، کامنت‌ها، فاصله‌ها یا خطوط خالی. فقط قالب‌بندی PSR-12 مجاز است. PSR-12 استاندارد عمومی است؛ همهٔ کدهای این مخزن و هر کدی که در Telegram ارسال می‌شود باید مطابق PSR-12 قالب‌بندی شوند. این مخزن فرمت‌زن عمومی PHP ندارد و کد از یک گزارش جوملا می‌آید، اما مخزن جوملا دست نمی‌زنیم؛ همهٔ تغییرات در این ربات است.

---

### `edit_label_message.php` — ویرایش یک پیام label

- این اسکریپت و `edit-label-message.yml` روی main هم هستند (از برنچ منتقل شدند).
- هدف: ویرایش یک پیام موجود (مثلاً ۳۷۰۰) و افزودن یک لینک به انتها، بدون حذف/تکرار پیام.
- Bot API لاگ‌گیری پیام موجود را ندارد (هیچ `getMessage` در Bot API نیست)؛ بنابراین اسکریپت فقط با `--text` یا `--rebuild` متن مبنایی می‌سازد. `--rebuild` از `data/label_reference.json` (نام، description و لینک جست‌وجوی GitHub) متن استاندارد را بازسازی می‌کند و **هر ویرایش دستیِ قبلی را از بین می‌برد**؛ پس بدون بدن‌ن ضروری `--rebuild` ار نمی‌زند.
- خروجی: متن پایه + `\n\n<a href="link_url">link_text</a>`.
- پیام با `editMessageText` (rich/RTL) ویرایش می‌شود؛ `topic_not_modified` یعنی تغییری ایجاد نشده و با کد ۰ خروج می‌گیرد؛ خطای دیگر با کد ۱ و پیام کنترل‌شده (بدون raw body) terminates می‌شود.
- نیازمند: توکن بات با دسترسی ادمین/Edit در کانال و `PR_CHAT_ID`. بات باید بتواند پیام را edit کند.
- استفادهٔ موردی:
  ```bash
  php scripts/edit_label_message.php \
    --message-id 3700 \
    --link-url https://t.me/Joomla_PR_test/4142 \
    --link-text "راهنمای کامل لیبل‌ها" \
    --rebuild
  ```
- workflow دستی `edit-label-message.yml` همان کار را با inputs `message_id`, `link_url`, `link_text`, `rebuild` و secretهای `PR_BOT_TOKEN`/`PR_CHAT_ID` انجام می‌دهد و روی main هم هست (`checkout: ${{ github.ref }}`؛ با dispatch از main روی main اجرا می‌شود).
- اگر پیام ۳۷۰۰ ویرایش دستی شده باشد، `--rebuild` آن را بازنویسی می‌کند؛ در این حالت `--text` با متن دقیق موجود امن‌تر است.

### `edit_existing_label_message.php` — ویرایش پیام label با رنگ/مربع

- هدف: بازنویسی متن پیام label موجود با رنگ فعلی از GitHub، مربع رنگی و `<mark>`؛ برای پیام متنی (نه عکس) استفاده می‌شود.
- payload: `url` (شناسهٔ پیام)، `label`، `actor`، `event` (`labeled`/`unlabeled`).
- رنگ را از `/repos/joomla/joomla-cms/labels/<label>` می‌خواند؛ `GITHUB_TOKEN` اختیاری برای header Authorization و پرهیز از rate limit.
- خروجی: `$icon . ' <mark><a href="...">label</a></mark> ' . $icon` داخل متن `برچسب «...» توسط <a>actor</a> اضافه/حذف شد`.
- با `editMessageText` (rich/RTL) ویرایش می‌شود؛ `topic_not_modified` یعنی تغییری ایجاد نشده و با کد ۰ خروج می‌گیرد؛ خطای دیگر با کد ۱ و پیام کنترل‌شده (بدون raw body).
- روی main در `.github/workflows/edit-existing-label-message.yml` با `.github/label-edit.json` trigger می‌شود و checkout main را انجام می‌دهد. این اسکریپت و workflow روی main هستند.
- ترجیح: برای رنگ/مربع فعلی از این ویرایشگر نهایی استفاده کن؛ `edit_label_message.php` فقط برای افزودن لینک/متن دستی است و `--rebuild` دست‌های ویرایش قبلی را پاک می‌کند.

## ۱۳) تست‌ها (PHP سفارشی، بدون PHPUnit)

فایل‌ها: `GitHubTargetUrlTest.php`، `PrJobExecutorTest.php`، `PrServiceInitialLinksTest.php`، `PrServiceLabelLinkTest.php`، `PrServiceLabelColorsTest.php`، `PrServiceTargetImageTest.php`، `TopicIconTest.php`، `TelegramMessageFormatterTest.php`، `TelegramRateLimitTest.php`، `TranslatorAiPolicyTest.php`، `TranslatorDocumentationTest.php`، `TranslatorFencedCodeTest.php`، `TranslatorPullRequestLinkTest.php`، `TranslatorRedCircleTest.php`، `TranslatorWhiteCheckMarkTest.php`، `TranslatorBlockQuoteTest.php`، `CodeMessageTest.php`.

- `PrJobExecutorTest` با fake `TelegramSender` و temp store: preview counts، checkpoint بعد از خطای photo، نگه‌داشتن pending، thread/sent/next_action و action `topic_icon` با emoji 🧪/🔬.
- `TopicIconTest` اولویت merged ✅، RTC 🔬 و پیش‌فرض 🧪 را بررسی می‌کند.
- `PrServiceLabelColorsTest` با reflection `eventMessage` برای `#000000`، `#0e8a16` و `#8b4513` دو مربع/<mark> و بدون inline background را بررسی می‌کند؛ `#8b4513` باید قهوهای باشد.
- `TranslatorBlockQuoteTest` برای Markdown/HTML/تودرتو/فنس/تصویر درون نقل قول تست می‌شود.
- `TranslatorFencedCodeTest` برای فنس Markdown و بلوک HTML `<pre>`، حفظ محتوا/خط خالی و شروع LRM خطوط کد تست می‌شود.
- `CodeMessageTest` fixture پیام کد را بررسی می‌کند که بلوک PHP چندخطی و تودرتو/فاصله‌های PSR-12 دارد.
- workflow `php-tests` روی main فعال است و trigger را main دارد؛ نسخهٔ برنچ آن trigger شاخهٔ برنچ بود و به main کپی نشد. اجرای `a604e65` سبز بود (`51604947141`)؛ fix `topic_not_modified` در `b5270a3` هم سبز بود (`51609224977`).
- تست زندهٔ آیکون: topicهای RTC/merged درست ست شدند؛ باگ no-op topic normal اصلاح شد؛ تاپیکهای تست RTC/merged حذف شدند.
- رفع `bot.yml`: push state با retry/fetch/rebase؛ باگ ۴۹۰۰۶ (pending job در runner گم شد) اصلاح شد. چون worker هم job ۴۹۰۰۶ را از دست داد، recovery حالا state file را با `php bot.php --job` مستقیم اجرا می‌کند.
- بقیه تست‌های translator/format/rate limit/GitHub URL تست واحد رشته/فراخوانی‌اند؛ ظاهر واقعی Telegram یا API زنده را اثبات نمی‌کنند.

---

## ۱۴) تنظیمات و secretها

`config.php` از env (با precedence: env → `secrets.php` اگر array باشد) این کلیدها را دارد:
`bot_token` (`PR_BOT_TOKEN`)، `chat_id` (`PR_CHAT_ID`)، `github_token` (`GITHUB_TOKEN`)، `gemini_api_key` (`GEMINI_API_KEY`)، `gemini_model` (پیش‌فرض `gemini-3.5-flash,gemini-3.1-flash-lite`)، `fallback_api_key` (`FALLBACK_API_KEY`)، `fallback_base_url` (`FALLBACK_BASE_URL`، پیش‌فرض `https://tokenharbor.ai/v1`)، `fallback_model` (`FALLBACK_MODEL`، پیش‌فرض `mimo-v2.6-flash:free`)، `proxy` (`PR_BOT_PROXY`)، `state_dir`، `glossary_path` (`PR_GLOSSARY`)، `glossary_url` (URL jcm-bot master)، `link_commit_hashes` (true)، `allowed_user_ids` ([]).

- مقدارها را نخوان/گزارش نکن؛ فقط نام و وجود.
- Worker/bindingها (اگر deployment فعال باشد): `UPDATES`, `TELEGRAM_SECRET`, `BOT_SECRET`, `GH_TOKEN`, `REPO`, `GITHUB_WEBHOOK_SECRET`؛ namespace `pr-bot-updates` (بر اساس مستندات پروژه؛ در این repo فایل Worker نیست).

---

## ۱۵) باگ/ریسک‌ها و سناریوها

1. **action خالی → پیام 0/0 و رکورد نادرست**
   - `PrService::plan` update بدون آیتم جدید: warning ولی job.
   - `PrService::planTarget` update بدون کامنت جدید: job خالی بدون warning.
   - `PrJobExecutor::execute` بدون guard: حلقه صفر، completion 0/0؛ برای جدید topic با `thread_id=0` ساخته می‌شود.
   - سناریو: تست با actions=[] برای update و جدید؛ انتظار: job حذف/no-op بدون پیام 0/0 و بدون topic ناقص.
2. **poll فقط کامنت** است؛ تغییر review/event و ویرایش review در poll قابل اعلان نیست (webhook مسیر جداگانه دارد).
3. **`GitHub::request` و providerها** بدنه‌ی خام/URL در پیام exception/log می‌گذارند؛ گزارش نکن.
4. **`Http::json`/form** URL را در exception می‌گذارد؛ در لاگ/گزارش آگاهانه نکن.
5. **offset قبل از handler** ذخیره می‌شود؛ throw handler = update از دست رفته (at-most-once).
6. **push state بدون retry** می‌تواند pending job را از دست بدهد؛ هر دو `bot.yml` و `github-poll.yml` حالا fetch/rebase/retry دارند. برای ۴۹۰۰۶، آپدیت قبلی در runner گم شد؛ به‌همین‌دلیل scheduled poll حالا job را مستقیم از state با `--job` اجرا می‌کند (completeness-checked) و بعد از تأیید کامل‌شدن می‌توان مرحلهٔ recovery را بردار.
7. **style دکمه** استفاده نشده؛ Telegram Bot API در این مسیر `style` نمی‌گیرد (اگر می‌خواهید color، باید قرارداد API/نسخه را تأیید کنید).
8. **`PrService::plan` review comments را نمی‌گیرد** (فایل جداگانه `reviewComments` وجود دارد).
9. **`planTarget` برای PR معتبر نیست** (از `issue()` می‌خواند و `pull_request` را throw می‌کند).
10. **هدف push state در `github-poll` باید همان شاخهٔ چک‌اوت‌شده باشد**؛ push به شاخهٔ دیگر باعث conflict و باز گرفتن نوتیفیکاسیون‌های تکراری می‌شود.
11. **poll قبل از persist notify می‌کند**؛ اگر push state fail شود، تغییر دوباره notify می‌شود. retry state push و هدف درست را حفظ کن.
12. **استیکرهای 🔬/✅ باید در ست آیکون topic chat وجود داشته باشند**؛ اگر نبودند، edit icon با runtime error خطا می‌دهد و state `topic_icon` جلو نمی‌رود. پس از افزودن استیکر با `update_topic_icons` ترمیم شود.
13. **action `topic_icon` برای topic جدید عادی** با آیکون پیش‌فرض 🧪 اگر `topic_not_modified` مدیریت نشود job fail می‌کند؛ اکنون `editForumTopicIcon` آن را no-op موفق می‌کند.

---

## ۱۶) اعتبارسنجی

- فهرست تست‌ها را از checkout بخوان؛ از `for test in tests/*.php` استفاده نکن اگر خالی است.
```bash
for test in tests/*.php; do [ -f "$test" ] && php "$test"; done
find . -path './.git' -prune -o -path './state' -prune -o -name '*.php' -print0 | xargs -0 -n1 php -l
git diff --check
```
- اگر `php` نبود `not run: php unavailable` بگو؛ اگر tests خالی بود موفق تلقی نکن.
- برای Worker در این repo فایل نیست؛ ادعا نکن که `node --check` روی فایلی اجرا شده است.
- پس از تغییر glossary: `scripts/fetch_shared_glossary.sh` و بررسی non-empty.
- validator YAML فقط با تغییر workflow و ابزار موجود.
- بعد از انتقال `skill.md` به main: `test -f skill.md` و `git ls-remote --heads origin docs/pr-test-bot-skill` باید خالی/خطا باشد؛ `php-tests` باید روی main trigger و سبز باشد.
- برای همگام‌سازی/ترمیم آیکون‌ها: workflow input `update_topic_icons` یا `php scripts/update_topic_icons.php`؛ اگر 🔬/✅ نبود، اول استیکر را اضافه کن.
- unit test اثبات نمایش بصری Telegram یا موفقیت API واقعی نیست؛ live smoke فقط با مجوز.

---

## ۱۷) گزارش نهایی

به این ترتیب: یافته و علت، تغییرات و فایل‌ها، تست‌های واقعاً اجرا‌شده، محدودیت محیط، مقایسهٔ read-only با JCM در صورت انجام، و جداگانه CI/deploy/webhook/live Telegram. برای commit فقط مسیرهای صریح stage کن و هرگز `git add -A` نزن.

---

## ۱۸) وضعیت نهایی

- main: patch label (`LabelColorIcon` + `coloredLabelLink` + mark/squares)، اسکریپت/workflow ویرایش نهایی (`edit_existing_label_message.php` + `edit-existing-label-message.yml` + `.github/label-edit.json`)، ابزار قدیمی append-link (`edit_label_message.php` + `edit-label-message.yml`)، تست‌ها (`PrServiceLabelColorsTest` + `TranslatorBlockQuoteTest` + بقیه)، `skill.md`، و workflowهای `bot`/`github-poll`/`php-tests` روی main. `github-poll` state را به main push می‌کند.
- main: بلوک‌های کد فنس و HTML `<pre>` در `Translator` atom می‌شوند و جهت‌دهی LRM/RLM در `Persian::rtl` رعایت می‌شود (`TranslatorFencedCodeTest`).
- main: recovery ۴۹۰۰۶ با `--job` و یک‌بارمصور پیام کد ۵۰۴۲ با `scripts/fix_code_message.php` از `data/code_message.txt` (کد دقیق PR 49185، قالب‌بندی PSR-12) و `fix-code-message.request.json` (پرچم processed).
- branch `docs/pr-test-bot-skill`: حذف شد (local و remote). محتوای unique آن (skill.md و اسکریپت/workflow قدیمی editor) روی main کپی شد؛ state/runtime و فایل‌های موقت test/image منتقل نشد.
- کد core (`PrService`/`Translator`) در main بود؛ تفاوت دو-dot علاوه بر `skill.md` و اسکریپت/workflow قدیمی editor، حذف workflow/payload نهایی و تغییر trigger `php-tests` در برنچ بود. این تغییرات برنچ حذف شدند و نسخهٔ main (workflow/payload نهایی + trigger main) باقی ماند.
- برای اعمال تغییر از patch/cherry-pick/کپی فایل استفاده شد، نه merge؛ workflow `php-tests` با trigger main می‌ماند (نسخهٔ برنچ آن trigger branch بود و کپی نشد).
- اجرای لینک‌شدهٔ `51589496460` روی commit قدیمی (`e4a0469`) بوده؛ با `09a03c0` و `f377d85` pollها success شدند (`51591123233`, `51591936384`) و تکرار notify 49226 متوقف شد.
- آیکون topic: برای topic جدید PR action `topic_icon` اضافه می‌شود؛ رویدادهای `pull_request` (اضافه/حذف RTC، ادغام، دوبارهٔ باز شدن) با `syncTopicIcon` آیکون را به‌روز می‌کنند؛ ✅ merged، 🔬 RTC، 🧪 سایر. topicهای موجود با `update_topic_icons` یک‌بار همگام می‌شوند. اجرای `a604e65` و تست `51604947141` سبز بود.