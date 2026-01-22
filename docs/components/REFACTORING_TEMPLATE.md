# Component refactor template (compact)

## Minimal checklist
1. Read `docs/DEVELOPMENT.md` and current component docs.
2. Ensure business logic is in `Internal/Service`.
3. Component = glue code (params -> service -> template).
4. Update docs:
   - `overview.md`
   - `AI_CONTEXT.md` (if LLM is used)
   - `changelog.md`
   - `plan.md`
5. Add/update dev tests (if present).

## Docs structure
```
docs/components/<component>/
??? overview.md
??? AI_CONTEXT.md
??? changelog.md
??? plan.md
```

Updated: 2026-01-22
