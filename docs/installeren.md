# Installeren

Van een lege server tot je eerste post. Reken op een uur als je dit voor het eerst doet.

Werk je met Claude Code? Dan kan Claude de meeste stappen doen: zie [Installeren met Claude](installeren-met-claude.md).

## 1. Wat je nodig hebt

- **Hosting met PHP 8.3 of nieuwer**, met Composer en de PHP-uitbreidingen `pdo_sqlite`, `gd`, `mbstring`, `openssl` en `fileinfo`. De meeste pakketten met Plesk, cPanel of DirectAdmin hebben dit.
- **Een (sub)domein met https**, bijvoorbeeld `marketing.jouwbedrijf.nl`. Instagram haalt je foto's zelf op, dus https is nodig.
- **Een geplande taak (cron)** die elke 10 minuten een link opent. Alleen nodig als je wilt dat het dashboard zelf plaatst.
- **Een authenticator-app** op je telefoon (Google Authenticator, Microsoft Authenticator, 1Password of vergelijkbaar).

Een database-server is niet nodig: alles staat in één SQLite-bestand.

## 2. De code op de server zetten

Haal de code op in de map van je (sub)domein, via Git of als zip van GitHub:

```bash
git clone https://github.com/geo-tijm/marketing-dashboard.git marketing
cd marketing
composer install --no-dev --optimize-autoloader
```

Zet de **document root** van het domein op de map `public`. In Plesk: Hosting-instellingen, Documentroot. In cPanel: bij Domeinen.

## 3. Instellingen

```bash
php artisan dashboard:installeer --url=https://marketing.jouwbedrijf.nl --productie
php artisan config:cache
php artisan route:cache
```

Dit maakt `.env`, de app-sleutel, de sleutel voor Claude, de database en de tabellen, en de sleutel voor de geplande taak. Bewaar de link die het aan het eind laat zien: die heb je bij stap 6 nodig. Je kunt het commando veilig opnieuw draaien; wat al is ingevuld, blijft staan.

Liever met de hand? Kopieer `.env.example` naar `.env`, draai `php artisan key:generate` en `php artisan api:sleutel`, en vul in:

| Regel | Waarde |
| --- | --- |
| `APP_NAME` | Naam van het dashboard (kun je later in het scherm aanpassen) |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | Het adres, met https, zonder `/` aan het eind |
| `MARKETING_API_TOKEN` | De regel die `api:sleutel` gaf |

Laat `.env` nooit in Git of in een openbare map terechtkomen. Er staan sleutels in.

**Achter een proxy?** Draait je hosting nginx voor Apache, of zit er een Cloudflare-achtige dienst voor, zet dan het adres van die proxy in `TRUSTED_PROXIES` (bijvoorbeeld `127.0.0.1`). Anders ziet het dashboard alle bezoekers als hetzelfde adres en tellen de inloglimieten voor iedereen samen. Zonder proxy laat je hem leeg; dan kan niemand met een vals adres de limieten omzeilen.

## 4. Database en mappen

Heb je het installatiecommando gebruikt, dan staan database en tabellen er al. Met de hand:

```bash
touch database/database.sqlite
php artisan migrate --force
php artisan config:cache
php artisan route:cache
```

De webserver moet kunnen schrijven in `storage/`, `bootstrap/cache/` en `database/`. Lukt inloggen of uploaden niet, kijk dan eerst daar.

## 5. Account aanmaken

Ga naar `https://jouw-dashboard.nl/instellen`.

1. Vul als code de `MARKETING_API_TOKEN` in, met je naam, e-mail en een wachtwoord van minstens 12 tekens.
2. Voeg in je authenticator-app een account toe met de sleutel die het scherm laat zien ("sleutel invoeren"), en typ de zes cijfers.
3. Vul je naam, logo, kleur en schrijfregels in. Dat leest Claude voordat het schrijft.

Deze pagina werkt maar één keer. Daarna log je in via `/inloggen`.

Liever via de terminal? `php artisan gebruiker:maak jij@example.com "Je Naam"`.

## 6. De geplande taak

Het installatiecommando liet een link zien die eindigt op `/cron/...`. Kwijt, of met de hand geïnstalleerd? Draai `php artisan cron:sleutel`, zet de regel `CRON_SLEUTEL_HASH=...` in `.env` en draai `php artisan config:cache` opnieuw.

Laat de server elke 10 minuten die link openen:

- **Plesk:** Geplande taken, Taak toevoegen, "URL ophalen", elke 10 minuten.
- **cPanel:** Cron Jobs, met `curl -fsS https://jouw-dashboard.nl/cron/JOUW_CRON_SLEUTEL > /dev/null`
- **Eigen server:** dezelfde regel in `crontab -e`, met `*/10 * * * *` ervoor.

Die ene link plaatst de geplande posts voor LinkedIn, Instagram en Facebook. Op de pagina Instagram & Facebook zie je wanneer de taak voor het laatst langskwam.

## 7. Koppelen

- [LinkedIn](linkedin.md)
- [Instagram en Facebook](meta.md)
- [Claude](claude.md)

## Bijwerken

```bash
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
```

Maak vooraf een kopie van `database/database.sqlite` en `storage/app/`. Daar staan je posts en beelden.

## Telefoon kwijt?

```bash
php artisan gebruiker:app-opnieuw jij@example.com
```

Daarna log je in met je wachtwoord en koppel je een nieuwe app.
