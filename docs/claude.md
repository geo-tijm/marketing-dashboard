# Claude koppelen

Het dashboard is een MCP-server. Daarmee praat Claude er rechtstreeks mee: het leest wie je bent en hoe je schrijft, zet posts klaar met beelden, en plaatst als jij dat zegt.

## Koppelen

Je hebt de `MARKETING_API_TOKEN` uit `.env` nodig. Hieronder heet die JOUW_SLEUTEL. Wie de sleutel heeft, kan namens jou plaatsen: deel hem met niemand.

### Claude Code

```bash
claude mcp add --transport http --scope user marketing https://jouw-dashboard.nl/api/mcp --header "Authorization: Bearer JOUW_SLEUTEL"
```

Controleer met `claude mcp list`. Je ziet `marketing` met een vinkje.

### Claude Desktop

Claude Desktop praat via een klein hulpprogramma (`mcp-remote`) met de server. Daarvoor heb je [Node.js](https://nodejs.org) nodig.

Open in Claude Desktop Instellingen, Ontwikkelaar, **Config bewerken**, en zet erin:

```json
{
  "mcpServers": {
    "marketing": {
      "command": "npx",
      "args": ["-y", "mcp-remote", "https://jouw-dashboard.nl/api/mcp", "--header", "Authorization:${AUTH}"],
      "env": { "AUTH": "Bearer JOUW_SLEUTEL" }
    }
  }
}
```

Staat er al iets in het bestand, voeg dan alleen het blok `"marketing": {...}` toe binnen `mcpServers`. Start Claude Desktop opnieuw.

## Wat je kunt vragen

- "Lees over_mij en schrijf een LinkedIn-post over wat ik deze week deed."
- "Zet dit in het logboek: vandaag een warmtepomp geplaatst in een jaren-30-woning."
- "Maak van deze drie foto's een post voor Instagram en Facebook, voor zaterdag 10:00."
- "Welke posts staan er nog als concept?"
- "Zet post 12 morgenochtend om half negen op LinkedIn."

Claude schrijft volgens de schrijfregels uit Instellingen. Hoe beter je die invult, hoe minder je hoeft aan te passen.

## Elke dag vanzelf

Laat Claude elke avond kijken wat je die dag deed en een concept klaarzetten. Gebruik je een Claude met geplande taken (zoals Claude Code), maak er dan een met bijvoorbeeld deze opdracht:

> Lees over_mij en posts_lezen. Kijk in werk_lezen naar de laatste dag. Zit daar iets tussen dat het delen waard is en waar nog geen post over is, schrijf dan één LinkedIn-post als concept met post_maken. Plaats niets.

Je leest het concept de volgende ochtend in het dashboard, past aan en keurt goed.

## Veiligheid

- Claude zet posts standaard als concept klaar. De server vraagt Claude om nooit te plaatsen zonder jouw duidelijke ja voor die ene post.
- De tools die iets openbaar zetten (`linkedin_plaatsen`, `meta_nu_plaatsen`, `meta_post_maken`) zijn gemarkeerd als destructief. Claude Code en Claude Desktop vragen daar standaard toestemming voor.
- Nieuwe sleutel nodig? Draai `php artisan api:sleutel`, zet de nieuwe in `.env` en pas hem aan in Claude. De oude werkt dan niet meer.

## Alle tools

| Tool | Wat het doet |
| --- | --- |
| `over_mij` | Wie je bent, voor wie je schrijft, je schrijfregels |
| `koppelingen` | Of LinkedIn en Meta gekoppeld zijn |
| `werk_lezen`, `werk_toevoegen` | Het logboek |
| `ideeen_lezen`, `idee_opslaan` | Ideeën voor later |
| `posts_lezen`, `post_lezen`, `post_maken`, `post_bijwerken` | LinkedIn-posts |
| `post_beeld_toevoegen`, `post_beelden_wissen` | Foto's, video of PDF bij een post (base64, tot 20 MB) |
| `linkedin_plaatsen` | Op LinkedIn zetten, meteen of op een moment |
| `resultaten`, `linkedin_cijfers` | Wat je posts deden lezen, en LinkedIn-cijfers bewaren |
| `meta_wachtrij`, `meta_post_maken`, `meta_beeld_toevoegen`, `meta_post_bijwerken`, `meta_nu_plaatsen` | Instagram en Facebook |

## Zonder MCP

Alles kan ook via de gewone API, bijvoorbeeld met curl. Handig voor video's groter dan 20 MB:

```bash
curl -H "Authorization: Bearer JOUW_SLEUTEL" -F "bestand=@film.mp4" https://jouw-dashboard.nl/api/posts/12/media
```
