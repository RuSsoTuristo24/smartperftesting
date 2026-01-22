---
name: smartperftesting-maintainer
description: SmartPerfTesting module maintenance and feature changes. Use when working in C:\bitrix_repos\www\local\modules\smartperftesting to edit services, controllers, components, module options, or module documentation.
---

# Smartperftesting Maintainer

## Quick start
- Read `docs/LLM_GUIDE.md` for architecture and flows.
- Read `docs/MODES_AND_SETTINGS.md` when touching options, tests, AI comments, or penalty logic.
- Read `docs/components/README.md` before editing or adding components.

## Core workflow
1. Identify the layer: Infrastructure (controllers/agents), Public (Command/Provider), or Internal (Service/Model).
2. Implement logic in Internal services; keep controllers and components as glue.
3. Register new classes in `include.php`.
4. Update DB changes in `install/db/mysql/install.sql` and ORM classes.
5. Update docs and `docs/LLM_PERSONAL_NOTES.md` when behavior changes.

## Key rules
- Treat EXTERNAL_ID as the authoritative user identity. Use AttemptTable/UserTestQuotaTable helper methods.
- Use ORM/Bitrix API by default. Use direct SQL only when justified and localized (see AuthService).
- Follow the file's existing style; comment only for complex logic and match file language.

## Common tasks
### Add an API action
- Add a controller in `lib/Infrastructure/Controller`.
- Use `fooAction` naming; call as `smartperftesting.Controller.foo`.
- Validate input and delegate to Internal services.

### Add or change a component
- Create component in `install/components/smartperftesting/<name>`.
- Add or update `docs/components/<name>.md` and list it in `docs/components/README.md`.

### Add or change a module option
- Update ModuleOptions logic and defaults.
- Update `docs/MODES_AND_SETTINGS.md`.

## References
- `docs/LLM_GUIDE.md`
- `docs/LLM_PERSONAL_NOTES.md`
- `.claude/skills_questions.md` (question DB templates)
