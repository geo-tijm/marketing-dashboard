# Instagram en Facebook koppelen

Het dashboard plaatst op je Facebookpagina en op het Instagram-account dat aan die pagina hangt. Posts staan in een wachtrij en gaan op het geplande moment vanzelf de deur uit. Overslaan, aanpassen of meteen plaatsen kan altijd.

## Voordat je begint

- Een **Facebookpagina** voor je bedrijf, waarvan jij beheerder bent.
- Een **zakelijk Instagram-account** (Business of Creator), gekoppeld aan die pagina. Dat doe je in de Instagram-app bij Instellingen, Accounttype en tools, of in Meta Business Suite.
- Een **bedrijfsportfolio** op [business.facebook.com](https://business.facebook.com) waar de pagina in staat.

## Stap voor stap

1. **App maken.** Ga naar [developers.facebook.com](https://developers.facebook.com), Mijn apps, App maken. Kies als type **Zakelijk** en koppel hem aan je bedrijfsportfolio. De app hoeft niet door Meta beoordeeld te worden, zolang alleen je eigen pagina hem gebruikt.
2. **Systeemgebruiker.** Ga in business.facebook.com naar Instellingen, Gebruikers, **Systeemgebruikers**, en voeg er een toe met de rol Medewerker.
3. **Pagina toewijzen.** Klik bij de systeemgebruiker op **Items toewijzen**, kies je Facebookpagina en geef volledige controle. Wijs ook de app toe.
4. **Sleutel maken.** Klik op **Token genereren**, kies je app, kies bij verlopen **Nooit** en vink deze rechten aan:
   - `pages_show_list`
   - `pages_read_engagement`
   - `pages_manage_posts`
   - `instagram_basic`
   - `instagram_content_publish`
   - `instagram_manage_insights` (voor weergaven en bereik bij Resultaten)
   - `read_insights`
5. **Plakken.** Ga in het dashboard naar Instellingen, blok Instagram en Facebook, plak de sleutel en klik op **Controleren en koppelen**.

Het dashboard zoekt de pagina's waar de sleutel bij kan. Is het er één, dan is hij meteen gekoppeld; zijn het er meer, dan kies je er één. Daarna zie je welke pagina en welk Instagram-account gekoppeld zijn, en of er rechten ontbreken.

De sleutel staat versleuteld in de database. Liever in `.env`? `META_TOKEN` en `META_PAGE_ID` werken ook. Een koppeling in het scherm gaat daarvoor.

## Soorten posts

| Soort | Instagram | Facebook |
| --- | --- | --- |
| afbeelding | Eén foto | Eén foto |
| carrousel | Carrousel (tot 10 foto's) | Eén bericht met meerdere foto's |
| reel | Reel | Video |

- Instagram accepteert alleen JPEG. Een PNG zet het dashboard bij het uploaden om.
- Instagram haalt de bestanden zelf op via een onraadbare link op je dashboard. Daarom moet het dashboard via https bereikbaar zijn.
- Een video verwerkt Instagram eerst. Het dashboard maakt het plaatsen bij de volgende ronde van de geplande taak af.
- Instagram laat hoogstens 50 posts per 24 uur toe.

## Lukt het niet?

| Melding | Wat te doen |
| --- | --- |
| "Met deze sleutel is geen pagina te zien" | Wijs de pagina toe aan de systeemgebruiker (stap 3), of vul het pagina-ID zelf in. Dat staat bij de pagina onder Over, Paginatransparantie. |
| "Aan deze pagina hangt geen Instagram-account" | Koppel een zakelijk Instagram-account aan de pagina. Facebook werkt intussen wel. |
| Ontbrekende rechten | Maak een nieuwe sleutel met alle vijf rechten en plak die opnieuw. |
| "Only photo or video can be accepted as media type" | Instagram kon het bestand niet ophalen. Kijk of het dashboard via https bereikbaar is. |
| De wachtrij blijft staan | De geplande taak draait niet. Op de pagina Instagram & Facebook staat wanneer hij het laatst langskwam. Zie [installeren](installeren.md#6-de-geplande-taak). |

Bronnen: [Content Publishing](https://developers.facebook.com/docs/instagram-platform/content-publishing/), [Systeemgebruikers en sleutels](https://developers.facebook.com/docs/business-management-apis/system-users/install-apps-and-generate-tokens), [Publicatielimiet](https://developers.facebook.com/docs/instagram-platform/instagram-graph-api/reference/ig-user/content_publishing_limit).
