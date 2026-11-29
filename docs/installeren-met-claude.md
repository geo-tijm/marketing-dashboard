# Installeren met Claude

Werk je met Claude Code? Dan kan Claude het meeste werk doen. Jij doet alleen wat Claude niet mag of kan: inloggen, sleutels aanmaken bij LinkedIn en Meta, en je authenticator-app koppelen.

## Eerst lokaal proberen

Wil je eerst zien hoe het werkt, zonder server? Open Claude Code in een lege map en plak:

> Haal https://github.com/geo-tijm/marketing-dashboard op in een map `marketingdashboard`. Lees README.md en docs/installeren.md. Installeer het lokaal: `composer install`, dan `php artisan dashboard:installeer --lokaal --url=http://localhost:8000`, en start het met `php artisan serve`. Vertel me waar ik de code voor /instellen vind. Plaats niets en verander niets buiten die map.

Je hebt PHP 8.3 en Composer nodig. Heb je die niet, vraag Claude dan om ze te installeren, of gebruik [Laravel Herd](https://herd.laravel.com) (Windows en Mac).

## Op je server

Zo werkt het als Claude Code via SSH bij je server kan:

> Installeer het marketingdashboard uit https://github.com/geo-tijm/marketing-dashboard op deze server, in de map van het domein https://marketing.jouwbedrijf.nl. Volg docs/installeren.md:
> 1. Haal de code op en draai `composer install --no-dev --optimize-autoloader`.
> 2. Draai `php artisan dashboard:installeer --url=https://marketing.jouwbedrijf.nl --productie`, daarna `php artisan config:cache` en `php artisan route:cache`.
> 3. Zeg me hoe ik de document root op de map `public` zet bij mijn hosting, als je dat niet zelf kunt.
> 4. Geef me de link voor de geplande taak en zeg hoe ik die elke 10 minuten laat openen.
> 5. Controleer dat `/inloggen` laadt en dat `storage/` en `database/` schrijfbaar zijn.
> Laat .env nooit in Git of in een openbare map komen.

Heeft je hosting geen SSH, dan kan Claude de stappen voor je uitschrijven voor het beheerpaneel (Plesk, cPanel, DirectAdmin).

## Daarna, met de hand

1. Open `/instellen` en maak je account. De code is `MARKETING_API_TOKEN` uit `.env`.
2. Koppel je authenticator-app en vul je naam, logo, kleur en schrijfregels in.
3. Koppel wat je wilt gebruiken:
   - [LinkedIn](linkedin.md): een eigen app maken op developer.linkedin.com (kwartier).
   - [Instagram en Facebook](meta.md): een systeemgebruiker en sleutel bij Meta (kwartier).
4. [Koppel Claude](claude.md). Daar staat het commando dat je Claude Code zelf laat uitvoeren:

   > Voeg de MCP-server van mijn marketingdashboard toe: `claude mcp add --transport http --scope user marketing https://marketing.jouwbedrijf.nl/api/mcp --header "Authorization: Bearer <MARKETING_API_TOKEN>"`. Test hem met de tool over_mij.

## Hulp nodig?

Kom je er niet uit, plak dan de foutmelding in Claude met de vraag: "Lees docs/ en zeg wat er mis is." De meeste problemen staan met oplossing in de tabellen onderaan [LinkedIn](linkedin.md#lukt-het-niet) en [Instagram en Facebook](meta.md#lukt-het-niet).
