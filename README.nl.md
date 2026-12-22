# Jensiechat (basisversie)

[English: README.md](README.md), [Español: README.es.md](README.es.md)

Je eigen automatische antwoord voor Instagram, op je eigen webhosting, zonder abonnement. Iemand reageert onder je post of reel met een woord dat jij kiest (bijvoorbeeld GIDS), en Jensiechat stuurt die persoon een privébericht met een knop naar je link, zet een kort antwoord onder de reactie en telt de kliks. In een dashboard zie je wat er gebeurde en of alles werkt.

Gemaakt door Jens Kemna, Praktijkwerkbank (praktijkwerkbank.nl). Gratis, MIT-licentie. Geen product van ManyChat of Meta: het gebruikt de officiële Instagram API van Meta, voor je eigen account.

Deze map is ook een Claude-skill: Claude loodst je stap voor stap door de installatie. Bron: github.com/praktijkwerkbank/jensiechat.

## Wat het doet

- Automations op een trefwoord, voor een post of reel, voor alle posts (je 50 nieuwste posts en reels), of voor "de volgende post die ik plaats".
- Een privébericht met tekst en hooguit twee knoppen. Weigert Meta de knoppen, dan gaat dezelfde tekst met de links eronder.
- Een publiek antwoord onder de reactie, wisselend uit een paar zinnen.
- Korte links die kliks tellen, zonder IP-adres of cookie; voorbeeldweergaven van robots tellen niet mee.
- Een eigen controle via een cronjob (de hoofdweg, want zonder App Review stuurt Meta meldingen over reacties alleen voor accounts met een rol op de app), plus de webhook van Meta voor als die wel komt.
- Remt af op het verbruik dat Meta meldt, pauzeert bij limieten, werkt met een wachtrij en probeert opnieuw, een bericht per persoon per automation per etmaal, anonimiseert na 90 dagen.
- Dashboard in het Nederlands, Engels of Spaans: Overzicht, Automations (editor met voorbeeld), Activiteit, Mensen (met labels), Gezondheid (stand met volgende stap, logboek, gegevens van iemand wissen).

Niet in deze basisversie: e-mailadressen ophalen, een gesprek in de chat. Een uitgebreide versie komt later; volg @praktijkwerkbank op Instagram om het te horen.

## Wat je nodig hebt voor je begint

| Wat je nodig hebt | Zo kijk je | Heb je het niet |
|---|---|---|
| Een Instagram-account dat zakelijk of maker is, en openbaar | Instagram, Instellingen: een kopje voor professionele accounts; "Privéaccount" staat uit | Gratis omzetten: Instellingen, Accounttype en tools |
| Een Facebook-pagina die aan dat Instagram-account gekoppeld is | Instagram, Profiel bewerken, "Pagina" | Pagina maken en koppelen via Profiel bewerken of het Accountcentrum van Meta |
| Beheerrechten op die pagina en op een bedrijfsportfolio (business.facebook.com) met de pagina en het Instagram-account erin, met tweestapsverificatie | Bedrijfsinstellingen, Accounts en Gebruikers | Portfolio maken (gratis), pagina en account toevoegen, tweestapsverificatie aanzetten |
| Webhosting met PHP 8.1+, pdo_sqlite, curl, mbstring, HTTPS en een cronjob per minuut; liefst Apache of LiteSpeed | `keuring.php` en `plek.php` samen uploaden en `keuring.php` openen; in het paneel van je host zoeken naar "Cronjobs" | Een klein hostingpakket en een subdomein zoals `chat.jouwpraktijk.nl` |
| Toegang tot de bestandsbeheerder of FTP van je host | Inloggen bij je host | Vragen aan je host of je websitebouwer |
| Een eigen website met een privacypagina | Kun je je privacyverklaring zelf aanpassen? | Een privacypagina maken; er zit een sjabloon bij |
| Een tweede Instagram-account van jezelf, om te testen | | Een account toevoegen in Instagram |
| Een wachtwoordmanager | | Die van je telefoon of browser is genoeg |
| Twee tot drie uur, mag in stukken | | |
| Claude (de Claude-app of Claude Code) met deze skill | | Zie "Installatie" |

Volledige lijst: [referentie/nl/benodigdheden.md](referentie/nl/benodigdheden.md).

## Installatie

**Met Claude (aanbevolen).** Voeg deze map toe als skill (in Claude Code: zet hem in `~/.claude/skills/jensiechat`; in de Claude-app: upload de zip bij skills in de instellingen, als je abonnement skills ondersteunt). Vraag Claude daarna: "Installeer Jensiechat". Claude loopt eerst de benodigdheden met je na en gaat dan fase voor fase verder. Jij logt zelf in en klikt zelf; je sleutels komen nooit in de chat.

**Met de hand.** De stappen kort (uitgebreid in [referentie/nl/installatiepad.md](referentie/nl/installatiepad.md)):
1. Maak in het paneel van je host een subdomein met HTTPS en een eigen map naast die van je website, bijvoorbeeld `chat.jouwpraktijk.nl`. Kun je geen subdomein maken, dan is een map binnen je website (bijvoorbeeld `public_html/chat`) de tweede keus: die heeft hetzelfde adres als je site, dus een lek in de site raakt ook de chat.
2. Upload de inhoud van `code/jensiechat/` naar die map, ook de verborgen `.htaccess`-bestanden.
3. Open `https://<adres>/keuring.php` (de taal volgt je browser; met `?lang=nl`, `?lang=en` of `?lang=es` erachter kies je zelf) en los alles op wat rood is.
4. Open het adres van de map. Het invulscherm vraagt de taal, een naam, een kleur en een dashboardwachtwoord, en maakt het instellingenbestand voor je (het staat 24 uur na het uploaden open). Liever met de hand: kopieer `config.voorbeeld.php` naar `jensiechat-config-<mapnaam>.php` naast de map van je subdomein (heet je webmap `public_html`, dan naar `jensiechat-config.php` ernaast), of als dat niet kan naar `config.php` in de map zelf, en vul `adres`, `dashboard_wachtwoord` (12+ tekens), `taal` (`nl`, `en` of `es`), `naam` en `kleur` in.
5. Maak de app bij Meta (type Bedrijf, Instagram met Facebook-login), een systeemgebruiker met toegang tot de app, de pagina en het Instagram-account, en een token met `instagram_basic`, `instagram_manage_comments` en `instagram_manage_messages`. Zet in de Instagram-app "Toegang tot berichten toestaan" aan.
6. In het dashboard, Gezondheid, "Koppeling met Meta": plak het toegangstoken, de app-ID en het app-geheim en druk op Bewaren en controleren. (Of zet `meta_token`, `meta_app_id` en `meta_app_geheim` zelf in het instellingenbestand.)
7. Maak een cronjob die elke minuut draait, met de opdracht uit Gezondheid.
8. Naar keuze: de webhook bij Meta met het adres uit Gezondheid en het `webhook_controlewoord` uit je instellingenbestand, geabonneerd op `comments`.
9. Maak je eerste automation in testmodus, test hem vanaf je tweede account, en zet de testmodus daarna uit.
10. Zet de privacytekst uit `code/privacy/` op je privacypagina.

## Bijwerken

Maak eerst een backup: kopieer het instellingenbestand en de datamap naar een plek buiten je webmap, of download ze (Gezondheid laat bij "Plek van je gegevens" zien waar beide staan). Upload daarna de nieuwe code over de oude map heen, ook de verborgen `.htaccess`-bestanden. Je instellingenbestand en datamap blijven staan. Overschrijf je `config.php` nooit met `config.voorbeeld.php`. Werkt alles na het bijwerken, gooi die backup dan weg: er staan je sleutels in en de namen en reacties van mensen, en wat je in Jensiechat wist, blijft in die kopie staan.

## Verwijderen

Zet de automations uit, verwijder de cronjob, wis de map van Jensiechat, de datamap en het instellingenbestand, trek het token in bij Meta (bij de systeemgebruiker), verwijder daar de app en pas je privacytekst aan. Kijk ook een map boven je webmap: daar staat meestal de datamap, met een naam die begint met `jensiechat-data`, en het instellingenbestand, met een naam die begint met `jensiechat-config`. In het instellingenbestand staan je token, je app-geheim en je dashboardwachtwoord, dus laat het niet achter. Gezondheid laat zien waar beide staan; zoek dat op voordat je de map wist. Staat er nog een andere Jensiechat op deze hosting, kijk dan eerst in Gezondheid van die andere of hij dezelfde datamap en hetzelfde instellingenbestand gebruikt. Zo ja, laat die twee dan staan.

## Privacy

Jensiechat bewaart de Instagram-gebruikersnaam en -ID, de reactie, de post, het tijdstip, of het bericht verstuurd is, of er op de link getikt is, en de labels die jij aan iemand hangt. Jensiechat bewaart geen IP-adressen, cookies of profielfoto's; je webhost houdt wel een tijdje een technisch logboek bij, zoals bij elke website. Na 90 dagen worden naam, ID en tekst gewist, en de labels zodra er van iemand geen reactie meer over is; de tellingen blijven. Het dashboard heeft "Gegevens van iemand wissen" voor verzoeken. De gegevens blijven op je eigen hosting, standaard buiten de webmap. Jij bent verantwoordelijk voor deze gegevens (AVG); in `code/privacy/` staat een sjabloontekst. Geen juridisch advies.

## Eerlijke grenzen

- Meta bepaalt de regels en verandert schermen. Getest in november 2026 door de maker, en tegen een nagebootste Meta API; andere hosts zijn nog niet getest.
- Zonder App Review komt een bericht binnen ongeveer een minuut, en heeft de app ongeveer 200 aanroepen per uur. Bij drukte wachten mensen in de rij.
- Er is geen helpdesk. Het tabblad Gezondheid zegt wat er mis is en wat de volgende stap is.

## Licentie en maker

MIT, zie [LICENSE](LICENSE). Wat dit is en wie waarvoor verantwoordelijk is: [BOUWPAKKET.md](BOUWPAKKET.md). Kort: een Claude skill met voorbeeldcode die jij bouwt, host en bezit, zoals hij is. Copyright (c) 2026 Jens Kemna, Praktijkwerkbank (praktijkwerkbank.nl). Laat de regel "Gemaakt met Jensiechat van Jens Kemna, Praktijkwerkbank" in de voet van het dashboard staan.

Jensiechat is geen product van ManyChat of Meta en wordt niet door hen ondersteund. Instagram en Facebook zijn merken van Meta Platforms, Inc. ManyChat is een merk van de eigenaar.

Versies: [CHANGELOG.md](CHANGELOG.md). Een beveiligingsprobleem gevonden? Zie [SECURITY.md](SECURITY.md).
