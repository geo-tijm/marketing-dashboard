# LinkedIn koppelen

Met een koppeling zet het dashboard posts op je eigen LinkedIn-profiel: meteen, of op een gepland moment. Zonder koppeling werkt het dashboard ook. Je kopieert dan de tekst, zet de beelden met één knop in een map en plaatst zelf.

## Waarom een eigen app?

LinkedIn laat alleen plaatsen via een geregistreerde app. Iedereen maakt er zelf een, onder het eigen account. Dan:

- post je onder je eigen naam, en staat er geen andere naam op het toestemmingsscherm;
- ben je niet afhankelijk van de app van een ander. Als LinkedIn die blokkeert, werkt het bij jou gewoon door;
- deel je de limieten van LinkedIn met niemand.

## Stap voor stap

1. Ga naar [developer.linkedin.com](https://developer.linkedin.com) en klik op **Create app**.
2. Vul een naam in (bijvoorbeeld "Marketingdashboard") en kies je **LinkedIn-bedrijfspagina**. LinkedIn vraagt dit voor elke app. Heb je geen pagina, maak dan eerst een kleine pagina aan voor je bedrijf. Je plaatst nog steeds op je eigen profiel.
3. Upload een logo en ga akkoord met de voorwaarden.
4. Klik bij de app op **Verify** en laat een beheerder van de pagina de link openen. Ben je zelf beheerder, dan doe je dat zelf.
5. Tabblad **Products**: vraag **Share on LinkedIn** en **Sign In with LinkedIn using OpenID Connect** aan. Die worden direct toegekend.
6. Tabblad **Auth**: zet bij Authorized redirect URLs
   `https://jouw-dashboard.nl/linkedin/terug`
7. Kopieer de **Client ID** en het **Primary Client Secret** naar `.env`:

   ```
   LINKEDIN_CLIENT_ID=...
   LINKEDIN_CLIENT_SECRET=...
   ```

   Draai daarna `php artisan config:cache`.
8. Ga in het dashboard naar Instellingen en klik op **Koppel LinkedIn**. Log in bij LinkedIn en geef toestemming.

## Wat het dashboard plaatst

| Bij de post | Op LinkedIn |
| --- | --- |
| Alleen tekst | Tekstpost |
| Eén foto | Post met foto |
| 2 tot 20 foto's | Post met meerdere foto's |
| Video (mp4) | Videopost |
| PDF | Document (carrousel) |

De eerste reactie komt direct na het plaatsen onder de post. Een `#woord` wordt een echte hashtag. Haakjes, sterretjes en andere tekens die LinkedIn als opmaak leest, zet het dashboard om zodat ze gewoon in je tekst blijven staan.

Maximaal 3000 tekens per post.

## Na 60 dagen opnieuw koppelen

LinkedIn geeft een koppeling van 60 dagen en verlengt die niet vanzelf. Een week van tevoren staat er bovenaan het dashboard een melding. Klik op **Opnieuw koppelen**: dat is twee klikken, en je hoeft niet opnieuw in te loggen als je nog bij LinkedIn bent ingelogd.

Een verlopen koppeling plaatst niets. Ingeplande posts blijven staan en gaan, zodra je opnieuw gekoppeld bent, bij de volgende ronde van de geplande taak alsnog de deur uit.

## Een bedrijfspagina

Op een bedrijfspagina plaatsen gaat met een ander recht: `w_organization_social`. Dat zit niet in Share on LinkedIn, maar in de **Community Management API**. Die krijg je niet zomaar:

- Je vraagt het product aan bij je app (tabblad Products). Je begint in de **Development tier**: alleen om te bouwen en te testen, met lage limieten.
- Voor echt gebruik vraag je de **Standard tier** aan, met een formulier en een schermopname die laat zien wat je app doet.
- LinkedIn kijkt onder meer naar een geldige privacyverklaring, een geverifieerd bedrijf met eigen website en domein, en een app die door de bedrijfspagina is geverifieerd.
- De goedkeuring is aan LinkedIn en kan weken duren. Bij een afwijzing moet je een nieuwe app maken.

Deze versie van het dashboard plaatst op je eigen profiel. Heb je de Community Management API rond, dan is plaatsen als bedrijf een kleine aanpassing: de afzender wordt `urn:li:organization:<id>` in plaats van je profiel.

In de praktijk werkt voor veel kleine bedrijven het eigen profiel beter dan de bedrijfspagina: posts van mensen krijgen meer bereik dan posts van pagina's. Je kunt een post van je profiel daarna vanaf de bedrijfspagina delen.

Bronnen: [Community Management API](https://developer.linkedin.com/product-catalog/marketing/community-management-api), [Increasing Access](https://learn.microsoft.com/en-us/linkedin/marketing/increasing-access), [App review](https://learn.microsoft.com/en-us/linkedin/marketing/community-management-app-review).

## Lukt het niet?

| Melding | Wat te doen |
| --- | --- |
| "redirect_uri does not match" | De redirect-URL bij Auth moet precies gelijk zijn aan wat Instellingen laat zien, inclusief https. |
| "Koppelen is niet gelukt (de controle klopte niet)" | Je kwam terug in een ander browservenster of de sessie was verlopen. Probeer opnieuw vanuit Instellingen. |
| "LinkedIn accepteert de sleutel niet meer" | Koppel opnieuw. Gebeurt het steeds, kijk dan of je de app bij LinkedIn hebt gewijzigd. |
| Fout over de versie ("LinkedIn-Version") | Zet `LINKEDIN_VERSIE` in `.env` op een recente maand als `202609`. |
| "Content is a duplicate" | LinkedIn weigert dezelfde tekst twee keer. Pas de tekst iets aan. |
