# Marketingdashboard

Een klein dashboard waarin Claude je posts voor LinkedIn, Instagram en Facebook klaarzet. Jij leest mee, past aan en keurt goed. Daarna plaatst het dashboard ze, meteen of op het moment dat jij kiest.

Gratis en open, onder de MIT-licentie. Je draait het op je eigen hosting, met je eigen koppelingen: je posts, sleutels en gegevens blijven bij jou.

## Wat het doet

- **Wat ik deed**: een logboek van je werk. Claude vult het, of je zet er zelf iets in met foto's erbij.
- **Ideeën**: onderwerpen voor later, met een datum om erop terug te komen.
- **LinkedIn**: conceptposts met beelden en een eerste reactie. Plaatsen op je profiel, meteen of ingepland: tekst, één of meer foto's, een video of een PDF als carrousel, met de eerste reactie eronder.
- **Instagram & Facebook**: een wachtrij die op het geplande moment vanzelf plaatst. Overslaan, aanpassen of meteen plaatsen kan altijd.
- **Resultaten**: wat je posts deden, per kanaal. Instagram en Facebook komen vanzelf binnen; de cijfers van LinkedIn vul je bij de post in (of laat je Claude invullen).
- **Claude**: via MCP leest Claude je schrijfregels, zet het posts klaar en plaatst het als jij ja zegt.
- **Jouw huisstijl**: naam, logo en kleur stel je in het dashboard in.
- Inloggen met wachtwoord en een authenticator-app.

## Snel aan de slag

Eerst lokaal proberen (PHP 8.3 en Composer nodig):

```bash
git clone https://github.com/geo-tijm/marketing-dashboard.git
cd marketing-dashboard
composer install
php artisan dashboard:installeer --lokaal --url=http://localhost:8000
php artisan serve
```

Open http://localhost:8000/instellen en maak je account. De code staat in `.env` bij `MARKETING_API_TOKEN`.

Werk je met Claude Code? Laat Claude het installeren: zie [Installeren met Claude](docs/installeren-met-claude.md).

De volledige uitleg, van server tot eerste post, staat in de gidsen:

| Gids | Over |
| --- | --- |
| [Installeren met Claude](docs/installeren-met-claude.md) | Opdrachten om te plakken in Claude Code |
| [Installeren](docs/installeren.md) | Hosting, `.env`, account, de geplande taak, bijwerken |
| [LinkedIn](docs/linkedin.md) | Eigen app maken, koppelen, 60 dagen, bedrijfspagina |
| [Instagram en Facebook](docs/meta.md) | Systeemgebruiker, sleutel, pagina kiezen, problemen |
| [Claude](docs/claude.md) | MCP in Claude Code en Claude Desktop, voorbeelden, alle tools |

## Wat je nodig hebt

- Hosting met PHP 8.3 of nieuwer, Composer en https. Een database-server is niet nodig (SQLite).
- Een geplande taak (cron) die elke 10 minuten een link opent, als het dashboard zelf moet plaatsen.
- Claude Code of Claude Desktop, als Claude met het dashboard moet werken.

## Veiligheid

- Sleutels van LinkedIn en Meta staan versleuteld in de database. De sleutel voor Claude en de app-sleutel staan alleen in `.env`.
- Inloggen vraagt een wachtwoord en een code uit je authenticator-app.
- De sleutel voor Claude (`MARKETING_API_TOKEN`) geeft toegang tot alles behalve het scherm zelf: posts, plaatsen en de koppelingen. Deel hem met niemand; maak een nieuwe met `php artisan api:sleutel` als je twijfelt.
- Standaard toont het dashboard geen foutdetails (`APP_DEBUG=false`). Zet dat alleen lokaal aan.
- Claude zet posts als concept klaar. Plaatsen gebeurt alleen als jij dat zegt, in het dashboard of in het gesprek met Claude.
- Zelf een probleem gevonden? Meld het via een issue zonder details, en vraag om een veilige manier om ze te sturen.

## Ontwikkelen

```bash
php artisan test
```

Teksten in het dashboard zijn Nederlands. Zie [CLAUDE.md](CLAUDE.md) voor hoe de code in elkaar zit.

## Licentie

MIT, zie [LICENSE](LICENSE).
