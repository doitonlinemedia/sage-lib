# Upgraden van sage-lib 9.1 naar 9.2 (Laravel 8 → 13)

sage-lib 9.2.0 laat Sage 9-thema's draaien op Laravel 12/13 (`illuminate/*`) met Carbon 3. 9.1.x blijft op Laravel 8 (end-of-life) en Carbon 2 (security-advisories), en Composer 2.9+ weigert die bij `composer update`.

- **Vereist:** PHP ^8.3 (lokaal én productie).
- **Wijziging:** `Template/BladeProvider.php` slaat de `$app->terminating()`-hooks van Laravel 12+ over, omdat de kale container van Sage die methode niet heeft.
- **Bestaande projecten op `"9.1.*"`** blijven ongewijzigd op 9.1.2: hun versie-eis én hun `illuminate/support 8.*` sluiten 9.2 uit. Alleen projecten die `dev-master` vragen krijgen een resolve-fout bij `composer update`.

## Prompt voor Claude Code

Plak het onderstaande als eerste bericht in Claude Code, vanuit de root van het Bedrock-project. Het dekt ook het projectwerk rond sage-lib: de root-`composer.json` en een bekende warning in de banner-partial.

---

Dit is een Bedrock + Sage 9-project (thema in `web/app/themes/sage`, met een eigen `composer.json`) dat op Lerd draait. Zet het thema over naar Laravel 13 en zorg dat `composer update` weer werkt. Werk op een nieuwe branch `feature/laravel-13`. Commit of push niets voordat ik het zeg. Lees `.env` niet (daar staan secrets in): noem welke sleutel ontbreekt, dan pas ik het aan.

**Achtergrond**
- Sage 9 gebruikt geen volledige Laravel-app, alleen losse `illuminate/*`-componenten, die `doitonlinemedia/sage-lib` opzet. sage-lib 9.1.x zit vast op Laravel 8.
- Sinds **sage-lib 9.2.0** werkt Laravel 12/13. Die versie vraagt PHP ^8.3; check dat `.lerd.yaml` en productie dat draaien.
- Composer 2.9+ weigert bij een update package-versies met een security-advisory. Daardoor faalt `composer update` nu.

**Stappen**
1. Draai eerst dry-runs, in de root en in het thema, om de fouten te zien:
   `lerd composer update --dry-run --no-scripts -W` en `lerd composer -d web/app/themes/sage update --dry-run --no-scripts -W`.
2. Root-`composer.json`:
   - `"composer/installers": "^2.4"`. Alle versies onder 2.4.0 hebben advisory PKSA-34nn-8jjm-w4x3.
   - Haal `roave/security-advisories` weg uit `require-dev`. Die conflicteert met PHP 8.5.13 (de nieuwste 8.5 in Lerd), en Composer 2.9+ doet hetzelfde werk al zelf.
   - `"wp-cli/wp-cli-bundle": "^3.0"` mag.
3. Thema-`composer.json`:
   - `"illuminate/support": "^13.0"`
   - `"doitonlinemedia/sage-lib": "9.2.*"`
   - `composer/installers` eruit
   - `"symfony/var-dumper": "^7.4|^8.0"` in `require-dev`
   - Een `config.policy.advisories.ignore-id`-blok voor Carbon kan weg, als het er is. Laravel 13 gebruikt Carbon 3.16+, en daarin zijn die advisories opgelost.
4. Draai `lerd composer -d web/app/themes/sage update -W`, daarna `lerd composer update -W` in de root, en dan `lerd composer audit`. Verwacht: illuminate v13.x, Carbon 3.16+, sage-lib 9.2.0 en geen advisories.
5. Na de update:
   - `lerd wp core update-db`
   - Blade-cache legen: `rm -f web/app/uploads/cache/*.php`
   - Als `dist/` ontbreekt: `lerd-run install && lerd-run build`
   - Faalt `installwpcore.php` op `ADMIN_USER is missing`, of geeft de site een databasefout met `localhost`? Dan ontbreekt `ADMIN_USER` of `DB_HOST` in `.env` (bij Lerd is dat `lerd-mysql`). Vraag het mij.
   - Is de database leeg? Vraag mij om een dump, en maak zelf geen SSH-verbinding met productie.
6. Test, en kijk daarbij in de HTML naar PHP-warnings, fatals en exceptions:
   - de homepage en `/wp/wp-login.php`
   - een paar berichten van elk post-type, ook types die alleen publiek opvraagbaar zijn
   - een categoriearchief, zoeken en een 404
   wp-admin test ik zelf.

**Bekende problemen**
- `Undefined variable $banner_option` in `resources/views/partials/banner.blade.php`. Dat gebeurt op archieven en op berichten zonder de banner-ACF-groep, en komt niet door Laravel. Zet dit bovenaan die partial:
  ```blade
  @php
      // ACF fields from the controller; archives and posts without the banner group don't have them.
      $banner_option = $banner_option ?? null;
      $banner_images = $banner_images ?? null;
      $banner_video = $banner_video ?? null;
  @endphp
  ```
- Krijg je `Call to undefined method Illuminate\Container\Container::terminating()`? Dan draait het thema nog een sage-lib ouder dan 9.2 met illuminate 12 of hoger.
- Eigen themacode die Illuminate direct aanroept (`app/`, `resources/functions*.php`): zoek op `Illuminate\`, `collect(`, `Str::` en `Arr::`, en controleer ze als er iets breekt.
- Niet updaten:
  - `oscarotero/env` naar 2.x: `Env::init()` en de globale `env()` verdwijnen dan, en die worden gebruikt in `config/application.php`, in plugins en in het thema.
  - `eftec/bladeone`: kan niet, `wp-cli/i18n-command` zet die vast.
  - phpcs 4: hoeft niet.

**Afronden.** Geef een overzicht van wat er veranderd is en van de testresultaten. Stel daarna twee commits voor:
1. `Update dependencies; theme to Laravel 13 via sage-lib 9.2`, met de redenen voor installers, roave en Carbon in de body.
2. Eventueel `Fix undefined $banner_option warnings`.

Commit nooit `.env`, `auth.json` of database-dumps.

**Terugdraaien.** Zet in het thema weer `"illuminate/support": "8.*"` en `"doitonlinemedia/sage-lib": "9.1.*"`, en zet de oude `composer.lock` van het thema terug.
