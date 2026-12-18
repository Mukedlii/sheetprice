# SheetPrice — wordpress.org beküldési csomag (2026-12-18)

## Kész
- `dist/sheetprice.zip` — beküldhető ZIP (27 KB). Javítva 2026-12-18: Tags 6→5
  (a directory csak 5-öt fogad), Tested up to 6.7→7.2 (a teszt valóban
  WordPress 7.2 alatt futott; a 7.2 a jelenlegi kiadás, 2026-12-08).
- `wporg-assets/` — screenshot-1.png (táblázat), screenshot-2.png (kártya),
  icon-128x128 / icon-256x256, banner-772x250 / banner-1544x500.
  Ezeket jóváhagyás után az SVN `assets/` mappájába kell tenni, nem a ZIP-be.
- Nincs meglévő "sheetprice" plugin a directoryban (keresés 2026-12-18: 0 találat).

## Mark lépései (egy ülés)
1. Fiók: https://login.wordpress.org/register — felhasználónévnek próbáld:
   `sheetprice` (a readme Contributors sora erre van állítva; ha foglalt,
   bármilyen név jó, csak szólj, és 1 perc alatt átírom a ZIP-ben).
2. Kapcsold be a kétfaktoros hitelesítést a profilban (2024 óta kötelező
   minden plugin-beküldő fióknál).
3. Beküldés: https://wordpress.org/plugins/developers/add/ — töltsd fel a
   `sheetprice.zip`-et. Slugnak: `sheetprice`.
4. Válasz e-mailben jön az elbírálásról (jellemzően napok–hetek); ha kérnek
   módosítást, továbbítsd, javítom.

## Utána (Szotyi)
- SVN trunk + tags/1.0.0 + assets feltöltése jóváhagyás után.
- Dodo-ellenőrzés után: €9/hó Pro termék + checkout link + ároldal.
- A readme-fixek GitHubra töltése (Mukedlii/sheetprice) — jóváhagyásra vár.
