# Marketingdashboard

Laravel 13, SQLite, Blade zonder build-stap (stijl in `public/stijl.css`). Teksten in de interface en in de docs zijn Nederlands.

- Tests: `php artisan test`. Draai ze na elke wijziging.
- Installeren: `php artisan dashboard:installeer` (`App\Console\Commands\Installeer`). Gidsen voor gebruikers staan in `docs/`.
- Claude praat met het dashboard via `/api/*` met de bearer-sleutel uit `MARKETING_API_TOKEN` (middleware `ApiToken`). De MCP-server (`McpController`, `/api/mcp`) roept die API intern aan, zodat de controles op één plek staan.
- LinkedIn: `App\Support\LinkedIn` (OAuth, Posts API) en `App\Support\LinkedInPlaatsen` (meteen of gepland, met slot per post).
- Instagram en Facebook: `App\Support\Meta` (Graph API, koppeling) en `App\Support\MetaPlaatsen` (de wachtrij).
- Koppelingen staan in de tabel `koppelingen`, met de sleutel versleuteld (`Koppeling`-model).
- Naam, logo, kleur en schrijfregels: `App\Support\Instellingen`, in elke view beschikbaar als `$huisstijl`.
- De geplande taak opent `/cron/{sleutel}`; die plaatst alles wat aan de beurt is.
- Geen persoonlijke gegevens, sleutels of huisstijl in de code: alles wat per gebruiker verschilt hoort in `.env` of in Instellingen.
- Uitleg voor gebruikers staat in `docs/`. Pas die mee aan als je gedrag verandert.
