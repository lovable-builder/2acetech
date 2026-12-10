# 2ACE Seasons

Occasion looks for the shop, switched from **wp-admin > Occasions**.

- **Modes:** Automatic (each occasion runs on its dates), Manual (one occasion until you turn it off), Off.
- **Built in:** Black Friday, Cyber Monday, Christmas, New Year, Valentine's Day, Easter, 3 May, Mother's Day, Father's Day, 11 November, Halloween. Black Friday and Easter dates are worked out each year.
- **Each occasion:** banner strip text and link, accent colours (override the theme's `--accent` tokens), effect (snow, confetti, leaves, hearts), countdown to the last day, own dates, footer mascot picture.
- **Preview:** `https://2acetech.pl/?ace_season=christmas` (administrators only; `?ace_season=off` shows the normal look).
- **Cache:** saving purges LiteSpeed; a nightly check (00:10 Warsaw) purges it again when the active occasion changes.
- **Theme hook:** the footer mascot URL goes through the `ace_footer_mascot_url` filter.
- Effects are skipped for visitors who ask for reduced motion. No tracking, no external requests.

Tests: `playground/test-seasons.php` with `playground/blueprint.seasons-test.json`.
