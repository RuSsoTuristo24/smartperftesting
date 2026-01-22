# Component styles

## Basic rules
- Register styles with `Asset::getInstance()->addCss()`.
- Component class prefix: `.smart-perf-testing-<component>-*`.
- Avoid tag/ID selectors; use classes only.
- Common styles live in site template, component styles in `templates/.default/style.css`.

Updated: 2026-01-22
