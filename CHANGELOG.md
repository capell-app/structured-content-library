# Changelog

All notable changes to `capell-app/structured-content-library` will be documented in this file.

## Unreleased

- **Show on a page** also lists a page whose layout other sites use. The page gets a layout of its own first, and the other sites keep theirs. The list also opens with fewer queries.
- What you type on the screens for reusable content is kept for you until you save. Come back after a closed tab and you are asked whether to continue. Needs Capell Admin 1.0.101.
- When a site is deleted for good, its reusable content goes with it. A global administrator still finds each item in the list, marked "Site deleted", and can give it to another site or delete it.
- With Layout Builder installed, **Show on a page** puts the published records of one kind on a page: questions that open and close, quotations, logos or cards. The widget has a heading and a number of records, and new records appear by themselves. It needs Layout Builder 1.0.68 or newer.
- Clearing the date of a record that was to appear later publishes it at once.
- Running an import again leaves a record you deleted in the bin.
- The list of earlier versions names the fields as the form does, in English and German.
- A role can be given the rights to delete several records at once, to restore records from the bin and to delete them for good.
- With a media package that replaces the admin's picture field, such as Media Library, the picture of an item has the site's upload limit again. The limit was 1024 times too high, so a file that was too large was never refused.
- Structured Content Items is now called Reusable content in the admin. The search still finds it by its old name. With the Core release that shortens the admin menu, it is listed on the Settings screen.
- Saving an item on current Filament versions keeps empty attributes such as `hidden` and `download`, and repeated formatting, in its content and summary. They were dropped, which could show text marked as hidden.
- Security: public adapter payloads are now filtered to plain text plus safe HTTP(S), relative URL, and valid email values before themes receive them.
- Published structured content now receives a `published_at` timestamp automatically when saved as published without an explicit date.
- Imports now deduplicate records by the generated title slug when no slug is supplied, and fresh installs create a scoped unique index for type/site/slug.

## 2026-06-03

- Security: sanitise structured content summaries through the portable HTML guard during create and update actions, rejecting scripts, inline event handlers, and designed markup before storage.
- Implemented real `StructuredContentLibraryHealthCheck` diagnostics for storage, model registration, protected table registration, and admin resource registration.
- Rewrote marketplace summary and package descriptions (`capell.json` and `composer.json`) to describe the typed, theme-safe content library.
