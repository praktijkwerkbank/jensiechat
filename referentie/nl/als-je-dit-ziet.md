# Als je dit ziet, doe dan dit

Bekende problemen bij installatie en gebruik. Vraag bij twijfel om een schermafbeelding, zonder token, geheim of wachtwoord erop.

## Hosting en dashboard

| Wat je ziet | Wat het is | Wat je doet |
|---|---|---|
| Witte pagina of "500 Internal Server Error" | Meestal een te oude PHP-versie, soms een bestand dat niet mee geüpload is | Open `keuring.php` (in dezelfde map moet ook `plek.php` staan). Staat PHP op rood: in het paneel van de host PHP 8.1 of hoger kiezen. Staat PHP op groen: de hele inhoud van `code/jensiechat/` opnieuw uploaden. |
| "Nog niet klaar" met "er is geen instellingenbestand" | Het instellingenbestand ontbreekt en het invulscherm `instellen.php` staat niet in de map | `instellen.php` opnieuw uploaden en `https://<adres>/` openen. Of met de hand: `config.voorbeeld.php` kopiëren naar `jensiechat-config-<mapnaam>.php` naast de map van je subdomein (heet je webmap `public_html`: naar `jensiechat-config.php` ernaast), of naar `config.php` in de map van Jensiechat, en invullen. |
| "Dit scherm staat dicht" | Het invulscherm werkt alleen in de eerste 24 uur na het uploaden | In de bestandsbeheerder een leeg bestand `instellen.aan` in de map van Jensiechat maken en de pagina opnieuw laden. |
| "Je host laat Jensiechat hier geen bestand schrijven..." | De host laat het invulscherm geen instellingenbestand schrijven | Op "Download config.php" drukken en dat bestand als `config.php` in de map van Jensiechat zetten, via de bestandsbeheerder. |
| "Jensiechat is al ingesteld", terwijl je het invulscherm zelf niet hebt doorlopen | Er staat al een andere Jensiechat op deze hosting (twee onder dezelfde `public_html` delen hun instellingen en gegevens), iemand anders heeft het scherm ingevuld, of er stond nog een oud instellingenbestand | **Kijk eerst of er nog een Jensiechat op deze hosting staat:** een andere map of een ander domein met `jensiechat.js` erin, of een cronjob voor een ander `cron.php`. Is die er, of twijfel je, wis dan niets: je raakt anders ook die installatie kwijt. Zet de nieuwe op een subdomein met een eigen map naast `public_html`, of op eigen hosting. Weet je zeker dat er geen andere is: in de bestandsbeheerder het instellingenbestand verwijderen: kijk op beide plekken (een map boven de webmap een bestand waarvan de naam begint met `jensiechat-config`, en `config.php` in de map van Jensiechat), en ook de database `jensiechat.db` (naast de webmap in een map waarvan de naam begint met `jensiechat-data`, of in `data/` in de map van Jensiechat): ook een bestaande database houdt het scherm dicht. Daarna het invulscherm opnieuw doorlopen, zo nodig na `instellen.aan`. Kies een nieuw wachtwoord dat je nergens anders gebruikt. |
| "Er zit een tikfout in ... rond regel ..." | Een aanhalingsteken of komma te veel of te weinig in het instellingenbestand | Die regel nakijken. Elke regel heeft de vorm `'naam' => 'tekst',` |
| "Het adres moet met https:// beginnen" | Het adres in het invulscherm of `adres` in het instellingenbestand staat op http of is leeg | Het volledige adres met https:// invullen, zonder / aan het eind. |
| "Het dashboard_wachtwoord ... is te kort" | Minder dan 12 tekens | Een langer wachtwoord kiezen in het instellingenbestand. |
| "Dit wachtwoord klopt niet" | Ander wachtwoord dan in het instellingenbestand | Kopieer het uit je wachtwoordmanager. Let op spaties. |
| "Te vaak een verkeerd wachtwoord" | 20 foute pogingen in een kwartier | Een kwartier wachten. |
| "De PHP-uitbreiding pdo_sqlite staat uit" | SQLite staat uit bij de host | In het paneel bij PHP-uitbreidingen aanvinken, of de host vragen. |
| "Jensiechat kan nergens gegevens opslaan" | Geen schrijfrechten | Buiten de webmap een map maken waar de server mag schrijven, bijvoorbeeld `jensiechat-data` naast de webmap, en het volledige pad bij `datamap` invullen. |
| "Jensiechat kan de map niet gebruiken die bij datamap in je instellingenbestand staat" | Het pad bij `datamap` klopt niet, de map bestaat nog niet, of de server mag er niet schrijven. Jensiechat staat stil en maakt geen nieuwe database | In de bestandsbeheerder kijken waar de map met `jensiechat.db` staat en dat volledige pad overnemen, beginnend met `/`. Bestaat de map nog niet, maak hem dan. Klopt het pad, kijk dan naar de schrijfrechten. Stond `datamap` al langer zo en werkte alles, dan staat je database waarschijnlijk in `data/` in de map van Jensiechat: maak `datamap` leeg, dan vindt Jensiechat hem daar. |
| Gezondheid: "Plek van je gegevens" rood | De database is via internet op te halen | Niets aanzetten. Zet de cronjob even uit, verplaats de hele map met `jensiechat.db` naar een plek buiten de webmap en vul dat pad in bij `datamap` in het instellingenbestand. Of vraag de host waarom `.htaccess` niet werkt. |
| Gezondheid: "Plek van je gegevens" oranje | De database staat binnen de webmap, wel afgeschermd | Werkt, maar buiten de webmap is beter. Zet de cronjob even uit, verplaats de hele map met `jensiechat.db` naar een plek buiten de webmap en vul dat pad in bij `datamap`. Alleen `datamap` wijzigen is niet genoeg: bestaat die map al en is hij leeg, dan begint Jensiechat met een lege database, en bestaat hij niet, dan stopt Jensiechat met een melding. |
| Een korte link geeft "Not Found" | De server leest `.htaccess` niet (vaak nginx) | In het instellingenbestand `mooie_links` op `false` zetten. Nieuwe berichten krijgen dan links met `?s=`. |

## Meta

| Wat je ziet | Wat het is | Wat je doet |
|---|---|---|
| Bij "Koppeling met Meta": "Er staat een spatie of vreemd teken in een sleutel. Kopieer hem nog een keer." | Bij het kopiëren kwam een spatie, regeleinde of ander teken mee | De sleutel opnieuw kopiëren uit je wachtwoordmanager en plakken, zonder spatie ervoor of erachter. |
| Bij "Koppeling met Meta": "Je host laat Jensiechat het instellingenbestand niet aanpassen..." | De host laat Jensiechat het instellingenbestand niet wijzigen | De sleutels zelf in het instellingenbestand zetten via de bestandsbeheerder: `meta_token`, `meta_app_id` en `meta_app_geheim`, tussen de aanhalingstekens. Claude zegt welke regel; jij plakt. |
| Meta vraagt om een identiteitscontrole en blijft hangen | Onbekende browser of ingebouwd venster | Je eigen, vertrouwde browser gebruiken waarin je al bij Facebook bent ingelogd. |
| Bij "App maken" staat je portfolio er niet bij, of is het grijs | Geen beheerder van het portfolio, of de koppeling lukt niet vanuit dit scherm | Kijk in Bedrijfsinstellingen of je beheerder bent. Probeer het andersom: Bedrijfsinstellingen, Accounts, Apps, app toevoegen met het app-ID. |
| Alleen "Instagram-login" te kiezen, geen Facebook-login | Ander scherm of andere volgorde | Zoek in de use case of instellingen naar "API-instelling met Facebook-login". Stuur een schermafbeelding. |
| De testeruitnodiging blijft "in afwachting" | Geaccepteerd op een ander account, of gezocht in de telefoon-app | Op instagram.com inloggen als je praktijkaccount: Instellingen, Apps en websites, Testeruitnodigingen. |
| Het token werkt niet (Gezondheid rood, code 190) | Verkeerd geplakt, verlopen of ingetrokken | Opnieuw kopiëren uit je wachtwoordmanager zonder spaties en plakken bij Gezondheid, "Koppeling met Meta"; anders een nieuw token maken bij de systeemgebruiker. |
| Token groen, maar "Instagram-account niet gevonden" | De systeemgebruiker heeft geen toegang tot het Instagram-account | In Bedrijfsinstellingen het Instagram-account toewijzen aan de systeemgebruiker en daarna een nieuw token maken. |
| Webhook-melding met een onjuiste handtekening geweigerd | Het opgeslagen app-geheim klopt niet | App-geheim opnieuw kopiëren (App-instellingen, Basis, Tonen) en plakken bij Gezondheid, "Koppeling met Meta". |
| Meta zegt dat het webhook-adres niet te verifiëren is | Controlewoord verkeerd, of geen geldig certificaat | Het woord opnieuw kopiëren uit het instellingenbestand, zonder spatie. Het adres in de browser openen: je moet "nee" zien, geen foutpagina. |
| "Nog geen melding ontvangen" bij de webhook | Normaal zonder App Review | Niets doen. De eigen controle vangt alle reacties op. |
| Fout over rechten bij versturen (code 10, 200 of 3) | Token mist een recht, of de schakelaar voor berichten staat uit | De drie rechten bij het token nalopen; in Instagram "Toegang tot berichten toestaan" aanzetten. |
| "(#4) Application request limit reached" of "Limiet van Meta" | Het uurbudget van de app is op | Wachten. Berichten staan in de wachtrij en gaan vanzelf. |

## Testen en gebruik

| Wat je ziet | Wat het is | Wat je doet |
|---|---|---|
| Reactie geplaatst, er gebeurt niets | Trefwoord komt niet overeen, automation staat uit, of je reageert met je praktijkaccount | "Probeer een reactie" in het dashboard gebruiken; reageren met je tweede account. |
| Activiteit: "Testmodus: dit account staat niet in de testlijst" | Het account staat niet in de testlijst | Je tweede account bij Testaccounts zetten, met de juiste schrijfwijze. |
| Activiteit: "Kreeg dit bericht al in de laatste 24 uur" | Zelfde persoon, zelfde automation | Zo bedoeld. Test met een andere automation of wacht een dag. |
| Bericht komt na ongeveer een minuut | De eigen controle pakte het op | Normaal zonder App Review. |
| Bericht komt als tekst met de link eronder, zonder knop | Meta weigerde de knopvorm | Werkt. Gezondheid zegt bij "Knoppen" wat er gebeurde. |
| Activiteit: "Meta staat dit bericht niet toe" | Reactie ouder dan 7 dagen, of al beantwoord door een andere dienst | Met de hand beantwoorden. Een andere dienst op dezelfde post eerst uitzetten. |
| Gezondheid: "Eigen controle" rood | De cronjob draait niet | De cronjob in het paneel van de host nakijken; de opdracht staat in Gezondheid. Bij sommige hosts staat de uitvoer van de taak in het paneel. |
| Gezondheid: "Wachtrij" loopt op | Limiet of storing bij Meta, of het token werkt niet | Kijk bij "Token" en in het logboek. Is het token stuk, plak dan een nieuw. Berichten blijven wachten en gaan daarna vanzelf, zolang de reactie jonger is dan 7 dagen. |
| Activiteit: "Antwoord mislukt" met "het lukte 6 uur lang niet" | Het privébericht kwam aan, maar het publieke antwoord kon door een limiet of storing niet geplaatst worden | Op "Antwoord opnieuw plaatsen" drukken. Lukt dat niet, kijk dan in Gezondheid bij "Token" en in het logboek. |
| "Deze automation is uitgezet" bij een bericht in Activiteit | De automation ging uit terwijl het bericht nog wachtte | Zo bedoeld: na uitzetten gaat er niets meer uit. |
| Een automation op "Alle posts" doet niets bij een oude post | Jensiechat volgt voor "Alle posts" je 50 nieuwste posts en reels | Maak een eigen automation en kies die post, als hij nog in de keuzelijst staat. Zo'n automation blijft meelezen, ook als de post later buiten de 50 nieuwste valt (dan elke paar minuten). Staat de post er niet bij, dan kan Jensiechat hem niet volgen: antwoord daar met de hand, of plaats een nieuwe post. |
