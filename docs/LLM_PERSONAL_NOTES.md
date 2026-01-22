# Personal LLM Notes for SmartPerfTesting

These notes are my short operational checklist when working in this module.
Keep this file lean and update when behavior changes.

## Quick anchors
- Main docs: docs/README.md, docs/LLM_GUIDE.md, docs/MODES_AND_SETTINGS.md
- Components docs index: docs/components/README.md
- Code entry points: lib/Infrastructure/Controller, install/components/smartperftesting

## Critical gotchas
- EXTERNAL_ID: Always treat EXTERNAL_ID as the true user identity. Use AttemptTable/UserTestQuotaTable helper methods when reading attempts or quotas.
- Attempt EXTERNAL_USER_ID may store either external_user.ID or EXTERNAL_ID depending on table. Always join or use helper methods.
- Auth token update uses direct SQL for atomic update. Direct SQL is allowed only when justified and localized.

## Common workflows
- Add backend feature: Internal/Service -> optional Model -> register in include.php
- Add API action: Infrastructure/Controller/*Controller::actionAction
- Add component: install/components/smartperftesting/<name> + docs/components/<name>.md

## Module options
- Options live in Internal/Helper/ModuleOptions (read/write) and are used across services.
- When adding or changing an option, update docs/MODES_AND_SETTINGS.md.

## Logging and debugging
- Debug log: /upload/smartperftesting/debug.log (guarded by enable_debug_log)
- Security log: /upload/smartperftesting/security.log

## Tests and data
- Questions: see .claude/skills_questions.md for DB layout and insert templates.
- Quotas and attempts: validate via helper methods and AccessChecker.

## Documentation maintenance
- Keep docs concise and accurate. Prefer updating docs over adding new ones.
- If a component changes, update its doc and the components README list.
