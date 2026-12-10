---
name: SIGMA UI and Localization
description: Use when changing Blade pages, Tailwind styling, Alpine behaviour, JavaScript page modules, accessibility, responsive layouts, or user-facing translations.
---

# SIGMA UI and localization

The UI is server-rendered with Blade, styled with Tailwind CSS 4, enhanced with
Alpine.js and focused JavaScript modules, and bundled with Vite. Do not introduce
React, Vue, or another frontend framework for a local change.

## Implementation workflow

1. Inspect the target Blade template, its page module under `resources/js/pages`, and
   the nearest CSS/component README before editing.
2. Keep markup, behaviour, and styling aligned with the existing component patterns.
   Prefer existing Blade components and CSS tokens over one-off variants.
3. Use Alpine only for small view state. Keep substantial page behaviour in the existing
   JavaScript modules and shared services.
4. Preserve semantic HTML, labels, keyboard interaction, visible focus, contrast, and
   responsive behaviour. Do not remove accessibility attributes to simplify markup.
5. Keep event handlers resilient when optional elements are absent, but do not use
   optional chaining to silently hide a broken selector or mismatched element ID.

## Localization and safe DOM updates

- The default and fallback locale is `en-US`; `lang/en-US` is the single translation
  source of truth (only `lang/` is active). Lookup keys are English semantic keys in every
  locale file; translate other locales from the `en-US` meaning, never from `pt-PT` or
  `en-GB`. Portuguese text lives only as values in `lang/pt-PT`.
- User-facing JavaScript strings must come from the page's existing localization bridge
  (for example `window.SGM_UI_I18N` or `window.SGM_AUTH_I18N`) with an intentional
  fallback, not from new hard-coded labels.
- Reuse `resources/js/utils/escape.js` before interpolating untrusted values into DOM
  markup. Prefer `textContent` over `innerHTML` when rich markup is unnecessary.
- Keep translation key parity tests passing; do not modify the parity check to hide
  missing translations.

## Verification

Run the relevant PHPUnit feature/unit tests and `npm run build`. If the change affects
labels or locale bridges, run the translation parity test as well. Report browser-level
checks separately; a successful Vite build does not prove that interactions work in a
real browser.
