# Visual Redesign TODO

Goal: make the Youth Profiling System more attractive, cohesive, and interactive while preserving existing page behavior and accessibility.

## Design Targets

- Establish a recognizable visual direction with intentional typography, a balanced color palette, clear hierarchy, and consistent spacing.
- Keep the original blue as the shared system and login background color; do not assign different page backgrounds by user role.
- Make navigation, forms, tables, alerts, status indicators, and dialogs feel like parts of one polished system.
- Add useful hover, focus, active, loading, success, and error feedback; keep motion subtle and respect reduced-motion preferences.
- Ensure pages work at mobile and desktop sizes and in both light and dark themes.
- Preserve PHP workflows, permissions, form nonces, APIs, and existing user-facing content unless a separate functional issue is identified.

## Progress

- [x] Inventory page groups and shared layout
- [x] Define visual style direction and design tokens
- [x] Redesign shared authenticated navigation and page shell (`includes/header.php`, `includes/footer.php`)
- [x] Refresh common UI patterns in the shared design system (`assets/css/design-system.css`)
- [x] Redesign Settings as the pilot page (`pages/settings.php`)
- [ ] Apply the design system to authenticated pages
- [ ] Refresh standalone public and informational pages (`index-public.php`, `pages/about.php`, `pages/privacy-policy.php`, `pages/terms-of-service.php`)
- [ ] Refresh login, signup, and provider registration pages
- [ ] Add and verify interaction states and transitions
- [ ] Verify mobile, desktop, light mode, and dark mode
- [ ] Test key workflows and fix visual regressions

## Page Groups To Cover

- Authenticated LYDO/admin pages: dashboards, youth profiles, opportunities, reports, approvals, notifications, settings, and management pages.
- SK Chairman pages: dashboard, youth verification, barangay registry, and notifications.
- Provider pages: employer and training-provider dashboards, listings, applicants, and notifications.
- Youth pages: dashboard, profile, opportunities, applications, and notifications.
- Public and onboarding pages: home, login, youth signup, provider registration, verification, help, and legal/information pages.

## Validation Checklist

- [ ] Shared navigation and active states work for each user role.
- [ ] Forms remain readable and usable with validation errors and success messages.
- [ ] Tables and dense data remain usable on narrow screens.
- [ ] Keyboard navigation, visible focus, and contrast are acceptable.
- [ ] Tab, modal, menu, password-toggle, and theme interactions still work.
- [ ] Existing form submissions, permissions, and page workflows are unchanged.
- [ ] Check representative pages at mobile and desktop viewport sizes in both themes.

## Notes

- Authenticated pages share `includes/header.php` and `includes/footer.php` and load `assets/css/design-system.css`.
- Public, login, and registration pages may have standalone document/layout markup and need explicit coverage outside the authenticated shell.
- Settings changes pass PHP lint and workspace diagnostics; visual review of the authenticated page requires a LYDO session.
- LYDO, SK Chairman, provider, and youth login panels use the same blue gradient.
- Update this checklist as tasks are completed; keep the VS Code task list in sync during implementation.