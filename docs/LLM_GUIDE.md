# LLM Guide: smartperftesting

Short, practical guidance for working on this module.

## Quick path
1. `docs/README.md` - overview and navigation.
2. `docs/DEVELOPMENT.md` - architecture and coding rules.
3. `docs/MODES_AND_SETTINGS.md` - modes and settings.
4. `docs/components/README.md` - component docs index.
5. Read the specific component docs: `docs/components/<component>/`.

## Architecture (core)
- Layers: Infrastructure -> Public -> Internal (one direction only).
- Business logic lives in `lib/Internal/Service/`.
- Components (`install/components/...`) are glue-code: params -> service -> template.
- ORM tables live in `lib/Internal/Model/*Table.php`.

## Key flows
- check_mode (global): `batch` or `instant` (module option).
- BATCH: answers saved, finalization -> `AiCheckService::checkAttempt()`.
- INSTANT: per-answer check -> `InstantCheckService::checkAnswer()`.

## Users and access
- Always use EXTERNAL_ID (Bitrix24 user ID), not the `external_user` record ID.
- Current user: `AccessChecker::getExternalUserId()`.
- Attempts: `AttemptTable::getByIdWithExternalUser()`, `getListWithExternalUser()`, `getExternalUserId()`.
- Module admins: option `admin_external_ids`.

## Settings and AI
- Global options live in `options.php` and `docs/MODES_AND_SETTINGS.md`.
- System prompt path: `/upload/smartperftesting/system_prompt.txt`.
- LLM endpoint must be OpenAI-compatible.

## Caching
- `TestListService` caches:
  - question counts (TTL 7 days),
  - user stats (TTL 1 hour).
- Invalidate from `TestService`, `QuestionService`, `TestingEditService`.

## Where to change code
- New classes -> `include.php` (autoload).
- New tables -> `install/db/mysql/install.sql` + `lib/Internal/Model`.
- Components -> `install/components/smartperftesting/<component>/`.

## Practical constraints
- ORM / Bitrix API by default.
- Direct SQL only when justified (e.g., atomic updates).
- Logs: `Logger` (enabled by `enable_debug_log`).

Updated: 2026-01-22
