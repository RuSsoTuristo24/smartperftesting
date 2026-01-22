# Smart Performance Testing - docs

Bitrix D7 module for employee testing with AI checks for FREE answers.

## Start here
- `docs/LLM_GUIDE.md` - quick LLM entry.
- `docs/DEVELOPMENT.md` - architecture and coding rules.
- `docs/MODES_AND_SETTINGS.md` - modes and settings.
- `docs/components/README.md` - component docs index.
- `docs/CACHING.md` - caching details.
- `docs/IMPLEMENTATION_SUMMARY.md` - recent changes summary.
- `docs/components/FEATURES.md` - backlog / feedback.

## Stack
- Backend: PHP 8.1+, Bitrix D7 ORM.
- Frontend: Bitrix UI, `main.core` (Vue 3 not used in current code).
- AI: OpenAI-compatible Chat Completions API.

## Architecture (short)
- `lib/Infrastructure` - controllers, agents.
- `lib/Public` - public API.
- `lib/Internal` - domain logic, ORM, access.
- `install/components/smartperftesting` - components.

Updated: 2026-01-22
