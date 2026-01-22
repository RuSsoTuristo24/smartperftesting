# Module Modes and Settings (smartperftesting)

There are two levels of settings:
1. Global module options - via Bitrix admin (options.php).
2. Per-test settings - stored in `smart_perf_testing_test`.

---

## Global module options

Stored in `b_option` (module `smartperftesting`).

### LLM options
- check_mode (`batch` | `instant`) - global check mode (default `batch`).
- api_key - LLM API key; empty enables stub mode.
- llm_url - endpoint (OpenAI-compatible Chat Completions API expected).
- llm_model - model (default `gpt-4o`).
- llm_temperature - temperature (default `0.1`).

Stub mode (no api_key):
- FREE answer is correct if length > 10 chars.
- In instant mode, a stub comment is returned.
- In batch mode, AI comment may be empty (depends on stub format).

### Integration and access options
- webhook_url - user data fetch URL (usually `user.get`).
- webhook_message_send_url - send code URL (usually `imbot.message.add`).
- enable_two_factor_auth (Y/N) - enable 2FA (code + verify).
- bot_id - bot ID (default `1`).
- client_id - webhook client ID (default `smartperftesting_bot`).
- admin_external_ids - comma/space separated EXTERNAL_ID list.
- enable_debug_log (Y/N) - toggles `Logger`.
- system_prompt - stored in `/upload/smartperftesting/system_prompt.txt`.

---

## Per-test settings (`smart_perf_testing_test`)

Note:
- Defaults for the create form live in `TestService::getTestData()`.
- ORM defaults in `TestTable` may differ if created directly via ORM.

| Field | Description | Default (form) |
|------|-------------|----------------|
| PASSING_SCORE | Passing score (%) | 70 |
| DURATION | Duration, minutes | 40 |
| QUESTIONS_LIMIT | Question limit (0 = all) | 0 |
| RANDOMIZE_QUESTIONS | Randomize questions | N |
| RANDOMIZE_OPTIONS | Randomize options | N |
| ALLOWED_INCORRECT_ATTEMPTS | Incorrect attempts (FREE only) | 3 |
| UNLIMITED_FREE_ATTEMPTS | Unlimited FREE attempts | N |
| ALLOW_OVERDUE_WITH_PENALTY | Allow overdue with penalty | N |
| SHOW_AI_COMMENTS | Show AI comments (instant) | N |
| SHOW_AI_COMMENTS_IN_RESULTS | Show AI comments in results | N |
| SHOW_USER_ANSWERS | Show user answers | Y |
| SAVE_ADMIN_AI_COMMENT | Save admin AI comment | N |
| MAX_ATTEMPTS | Max attempts (0 = unlimited) | 0 |
| RESET_ATTEMPTS_PERIOD | Reset period, days (0 = none) | 0 |

### Notes
- ALLOWED_INCORRECT_ATTEMPTS applies only to FREE questions. SINGLE/MULTI are 1 attempt.
- UNLIMITED_FREE_ATTEMPTS disables the FREE attempts limit.
- SHOW_AI_COMMENTS controls showing/saving AI comments during instant checks.
- SHOW_AI_COMMENTS_IN_RESULTS controls result visibility for non-admins.
- Admins always see AI comments in results.
- ALLOW_OVERDUE_WITH_PENALTY: penalty = 1 point for being overdue + 1 per full 10 minutes; capped by current score.

Updated: 2026-01-22
