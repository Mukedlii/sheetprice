# Translations

The plugin is i18n-ready: all user-facing strings use the `sheetprice` text
domain. Generate the POT file from the plugin directory with WP-CLI:

```bash
wp i18n make-pot . languages/sheetprice.pot
```

Place compiled translations next to it as `sheetprice-{locale}.po/.mo`.
