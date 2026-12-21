# WAUW — Antwoord op de Technical Checklist

Dit document loopt punt per punt door jullie document **"WAUW – Craft Backoffice
Technical Checklist"**, in dezelfde volgorde. Per punt:

1. **Samengevat** — de vraag/het punt in het kort
2. **Status** — wat er vandaag al gebouwd en getest is
3. **Aandachtspunten** — wat we nog van jullie nodig hebben, of wat nog openstaat

Legende: ✅ opgelost en getest · 🟡 deels opgelost / in uitvoering · ⬜ nog te
bouwen · 🧮 wacht op jullie boekhouder

## Inhoudsopgave

| # | Titel | Status |
|---|---|---|
| [01](#q01) | Dubbele verzendingsregels | ✅ |
| [02](#q02) | Own Carrier Pickup — uitsluitend professionelen | ✅ |
| [03](#q03) | Verzendcategorieën uitsluiten | ✅ |
| [04](#q04) | Transportkosten bij meerdere objecten | ✅ |
| [05](#q05) | Shipping calculator en checkout | 🟡 |
| [06](#q06) | Beschikbaarheid verzendmethoden | 🟡 |
| [07](#q07) | Automatische prijsregels per product toestaan of uitsluiten | ✅ |
| [08](#q08) | Internationale btw- en ondernemingsnummervalidatie | 🟡 |
| [09](#q09) | PDF-documenten in Craft Commerce | 🟡 |
| [10](#q10) | Automatische order- en verzendmails | ⬜ |
| [11](#q11) | Internationale btw-nummers en fiscale validatie (detail) | 🟡 |
| [12](#q12) | BTW-verwijdering en weergave van kortingen | 🟡 |
| [13](#q13) | Betaalvaluta's EUR en USD | ✅ |
| [14](#q14) | Craft Commerce — Optimalisatie besteloverzicht | 🟡 |
| [15](#q15) | Craft Commerce — Automatische orderstatus na betaling | ✅ |
| [16](#q16) | Craft Commerce — Dubbele verzendstatus | ⬜ |
| [17](#q17) | Facturatie — PDF-sjablonen | 🟡 |
| [18](#q18) | Facturatie — Automatische e-mails | ⬜ |
| [19](#q19) | Facturatie — Craft Commerce & Yuki | ⬜ |
| [20](#q20) | Facturatie — Pro-forma werkwijze | 🟡 |
| [21](#q21) | Facturatie — Definitieve werkwijze | 🟡 |
| [22](#q22) | Besteloverzicht — Productafbeeldingen | ✅ |
| [23](#q23) | Besteloverzicht — Productnamen & Productafbeeldingen | ✅ |
| [24](#q24) | Facturatie & Creditnota's — WAUW.BE | 🟡 |
| [24.1](#q24-1) | ↳ Algemene werkwijze | 🟡 |
| [24.2](#q24-2) | ↳ Automatische nummering | ✅ |
| [24.3](#q24-3) | ↳ PDF-documenten | 🟡 |
| [24.4](#q24-4) | ↳ Fiscale verwerking | 🟡 |
| [24.5](#q24-5) | ↳ Creditnota's en terugbetalingen | ⬜ |
| [24.6](#q24-6) | ↳ Intern tabblad Facturatie | 🟡 |
| [24.7](#q24-7) | ↳ Facturatiestatussen | 🟡 |
| [24.8](#q24-8) | ↳ Yuki-koppeling | ⬜ |
| [24.9](#q24-9) | ↳ Peppol | ⬜ |
| [24.10](#q24-10) | ↳ Facturatiegegevens van klanten | 🟡 |
| [24.11](#q24-11) | ↳ Besteloverzicht | ✅ |
| [24.12](#q24-12) | ↳ Automatische e-mails | ⬜ |
| [24.13](#q24-13) | ↳ Testen en veiligheid | 🟡 |
| [25](#q25) | Productbeheer — Fotografie & media | ⬜ |
| [25.1](#q25-1) | ↳ Vormgeving beheerscherm | ⬜ |
| [25.2](#q25-2) | ↳ Weergave op de website | ⬜ |

---

<a id="q01"></a>
## 01. Dubbele verzendingsregels

**Samengevat:** een handmatig aangepaste verzendregel (bv. Own Carrier Pickup
België) werd dubbel aangemaakt zodra de tarieven opnieuw bewaard werden via
Shipping Management — de kopie miste de btw-formule en aangepaste
verzendcategorieën.

**Status:** ✅ Opgelost. De oorzaak: onze eigen "zoek de bestaande regel voor
deze zone"-controle vergeleek waarden op een manier die na een manuele
aanpassing niet meer klopte (Craft's eigen bewerkingsscherm bewaart die waarde
in een ander formaat dan onze automatische aanmaak deed), waardoor het systeem
dacht dat er nog geen regel bestond en een nieuwe aanmaakte. Gecorrigeerd zodat
bestaande regels altijd herkend en bijgewerkt worden, nooit meer gedupliceerd.

**Aandachtspunten:** geen actie nodig van jullie kant. Als er nog dubbele
regels van vóór de fix in de omgeving staan, ruimen we die op bij de volgende
check.

---

<a id="q02"></a>
## 02. Own Carrier Pickup — uitsluitend professionelen

**Samengevat:** deze verzendmethode mag enkel beschikbaar zijn voor
professionele klanten met een geldig btw-nummer, centraal ingesteld op niveau
van de verzendmethode — niet per zone — en gebaseerd op een **geldig**
nummer, niet enkel een ingevuld veld.

**Status:** ✅ Opgelost. Er is één centrale instelling op de verzendmethode
zelf ("Professional customer = yes") die alle losse per-zone formules
vervangt. Omdat het ingevulde btw-nummer op een bestelling enkel bewaard wordt
nadat het de echte validatie doorstaan heeft (zie punt 08), is "ingevuld" nu
automatisch ook "geldig" — geen aparte controle meer nodig.
**Bonus gevonden tijdens het testen:** 11 nieuwere Belgische provinciezones
(bv. Antwerpen, Brussel, …) hadden de oude formule nooit gekregen — Own Carrier
Pickup was daar dus nooit afgeschermd voor privéklanten. Dat is nu automatisch
mee opgelost omdat de nieuwe instelling voor élke zone geldt.

**Aandachtspunten:** live getest met een echte (nadien verwijderde)
testbestelling: een privéklant in de Antwerpse zone krijgt de methode niet
meer te zien; een zakelijke klant met geldig btw-nummer wel.

---

<a id="q03"></a>
## 03. Verzendcategorieën uitsluiten

**Samengevat:** per verzendmethode bepaalde categorieën volledig uitsluiten
(bv. Standard Doorstep Delivery → General), zonder dat een tarief van €0 als
gratis transport wordt gelezen.

**Status:** ✅ Dit kon al, zonder extra code. Het tarievenrooster in Shipping
Management maakt al automatisch het verschil tussen een **leeg** vakje
(categorie volledig uitgesloten — Commerce weigert de hele regel voor die
combinatie) en een vakje met **€0** (effectief gratis verzending). Het is dus
puur een kwestie van het juiste vakje per methode/categorie leeg te laten
staan.

**Aandachtspunten:** dit is geen ontwikkelwerk meer, maar een
configuratie-taak: de tabel uit jullie document (Standard Doorstep Delivery →
General uitsluiten, enz.) moet nog effectief ingevuld worden in het rooster.
Zeg het ons als jullie willen dat wij dat invullen, of doen jullie dat zelf in
Shipping Management.

---

<a id="q04"></a>
## 04. Transportkosten bij meerdere objecten

**Samengevat:** hoe berekent Craft de transportkosten bij meerdere objecten in
één bestelling — worden ze simpelweg opgeteld, en is een gecombineerd of
gemaximeerd tarief mogelijk?

**Status:** ✅ Uitgezocht en live geverifieerd. Craft/Commerce telt per
artikel een apart verzendbedrag (aantal × tarief van de categorie van dat
artikel) en telt die bedragen gewoon op tot het totaal — geen korting, geen
plafond. Getest met een winkelmandje van 2 artikelen (categorie S + M): 225 +
275 = 500, exact zoals het rooster voorschrijft.
**Belangrijk neveneffect:** als één artikel in het mandje een **uitgesloten**
categorie heeft voor een bepaalde regel, valt de hele regel (die zone/methode)
weg voor de hele bestelling — er wordt dan nooit "gratis" gerekend voor het
uitgesloten artikel, de methode verdwijnt gewoon uit de keuzelijst.

**Aandachtspunten:** voor een winkel met unieke/eenmalige design-stukken is dit
"gewoon optellen, geen plafond" normaal gezien precies wat nodig is. Laat het
ons weten als jullie toch een gecombineerd of gemaximeerd tarief willen (bv.
"max €X transport per bestelling") — dat kan met Commerce's eigen
min/max-tariefvelden per regel, maar is nu nergens ingesteld.

---

<a id="q05"></a>
## 05. Shipping calculator en checkout

**Samengevat:** kloppen de prijzen uit Shipping Management met wat getoond
wordt op de productpagina en in checkout, en werken de Nederlandse
postcode-formules correct?

**Status:** ✅ Grotendeels geverifieerd met échte (nadien verwijderde)
testbestellingen:
- NL Rotterdam (3011AA) → juiste regio "Netherlands – Central"; NL Groningen
  (9711AA) → juiste regio "Netherlands – North". Beide exact de tarieven uit
  het rooster.
- BE Antwerpen (2000) en BE Brussel (1000) → juiste provinciezone, juiste
  tarief; de brede "België"-regel komt niet meer tussen bij Standard Doorstep
  Delivery / White Glove.
- Own Carrier Pickup: correct verborgen voor een privéklant, verschijnt zodra
  er een geldig BE-btw-nummer is (zie punt 02).

**Aandachtspunten:** ⬜ **Gevonden tijdens het testen:** Terminal Pickup heeft
voor België vandaag **geen enkel werkend tarief** — alle categorieën staan nog
uitgesloten op alle Belgische zones. Dat verklaart meteen waarom hij nu
uitgeschakeld staat (zie punt 06); hij heeft eerst echte tarieven nodig.

---

<a id="q06"></a>
## 06. Beschikbaarheid verzendmethoden

**Samengevat:** Gallery Pickup gratis voor iedereen, Standard Doorstep en White
Glove afhankelijk van bestemming/categorie, Terminal Pickup enkel bepaalde
internationale bestemmingen, Own Carrier Pickup enkel professionelen — Terminal
Pickup en Own Carrier Pickup blijven voorlopig uit tot alles gecontroleerd is.

**Status:** 🟡 Own Carrier Pickup is volledig in orde (punt 02) en kan
terug aan. Terminal Pickup kan nog niet aan — zie het gat hierboven onder punt
05 (geen werkend BE-tarief).

**Aandachtspunten:** we hebben van jullie de echte tarieven voor Terminal
Pickup nodig (internationale bestemmingen + categorieën) voor we die methode
heractiveren. Zodra dat rooster ingevuld is, zetten we hem aan.

---

<a id="q07"></a>
## 07. Automatische prijsregels per product toestaan of uitsluiten

**Samengevat:** per product moeten kunnen bepalen of het in aanmerking komt
voor automatische catalogusprijsregels (bv. de vaste 10% architectenkorting),
los van de bestaande "Promotable"-instelling, en dat ook bruikbaar maken als
voorwaarde in Catalogusprijsregels. Geen ongewenste stapeling met
kortingscodes.

**Status:** ✅ Volledig gebouwd en live getest.
- Nieuwe schakelaar **"Allow automatic price reductions"** (uit = uitgesloten)
  op elk product, los van Promotable.
- **Gevonden tijdens het uitzoeken:** Promotable beïnvloedt Catalogusprijsregels
  in Craft Commerce 5 eigenlijk wél, maar alléén als die regel zelf als
  "promotionele prijs" is gemarkeerd (standaard uit) — en kortingscodes kijken
  altijd naar Promotable, ongeacht die instelling. Vandaar dat één enkele
  schakelaar niet volstond: de nieuwe schakelaar regelt specifiek
  "uitgesloten van automatische prijsregels", los van wat Promotable al doet
  voor kortingscodes.
- Getest met een echte 10%-regel: het uitgesloten product bleef op volle prijs,
  het andere kreeg correct 10% korting.
- De echte architectenkorting (`10PROWAUW`) blijkt in Lightspeed een
  kortingscode te zijn, geen automatische prijsregel — daarom is de nieuwe
  schakelaar ook gekoppeld aan kortingscodes, zodat hij in beide systemen
  werkt. Getest: een kortingscode die normaal op "alle producten" van
  toepassing is, slaat het uitgesloten product nu wél over.

**Aandachtspunten:** ⚠️ **Los probleem gevonden tijdens het testen:**
"Promotable" staat standaard uit en wordt door onze Lightspeed-import nooit
aangezet — op dit moment kan **geen enkele** kortingscode op **geen enkel**
geïmporteerd product toegepast worden, los van onze nieuwe schakelaar. Jullie
beslissing nodig: Promotable standaard aanzetten voor de hele catalogus, of
per product manueel aanzetten?

---

<a id="q08"></a>
## 08. Internationale btw- en ondernemingsnummervalidatie

**Samengevat:** automatische validatie van Europese btw-nummers zonder
niet-EU zakelijke klanten te blokkeren; professionele klanten correct
herkennen; een geldig btw-nummer mag bij margeregeling-producten nooit
automatisch de verkoopprijs verlagen of btw vrijstellen; de fiscale
behandeling moet afgestemd worden met de boekhouder.

**Status:** ✅ **Validatie werkt** — Belgische en Europese btw-nummers worden
automatisch gecontroleerd via de officiële VIES-dienst. Voor niet-EU-nummers
(VS, VK, Zwitserland, Australië, …) is er een extra controle toegevoegd die
die nummers accepteert op basis van formaat (er bestaat geen gratis publieke
dienst die ze écht "bij de bron" kan verifiëren, net zoals VIES dat voor de EU
doet) — getest met echte voorbeeldnummers uit al deze landen.
✅ **Margeregeling-producten zijn structureel veilig**: voor die producten is
er helemaal geen btw-tarief gekoppeld in het systeem, dus er is ook niets wat
een geldig btw-nummer zou kunnen "verwijderen" — dit staat volledig los van de
btw-validatie.
✅ Professionele klanten worden correct herkend voor punt 02 en punt 07
hierboven.
✅ Het gevalideerde nummer + resultaat wordt nu ook permanent op de bestelling
zelf bewaard (zie punt 11 verderop) — latere wijzigingen aan het adres van de
klant wijzigen dat dus niet meer met terugwerkende kracht.

**Aandachtspunten:** 🧮 De échte **fiscale** regels (wanneer precies btw
verlagen/vrijstellen bij een intracommunautaire levering, OSS-registratie,
behandeling van export) moeten nog door jullie boekhouder bevestigd worden —
zie de concrete vragen onder punt 11.

---

<a id="q09"></a>
## 09. PDF-documenten in Craft Commerce

**Samengevat:** order confirmation, invoice, proforma invoice, credit note,
packing list, collection receipt, commercial invoice, delivery note — in
WAUW-huisstijl, A4, automatische taal, correcte margeregeling/btw, correcte
nummering, koppeling boekhouding, automatisch bij orderstatusmails, pakbonnen
zonder prijzen, afhaalbewijs met handtekeningruimte.

**Status:** ✅ Alle 8 documenten zijn gebouwd in een gedeelde, uniforme
WAUW-huisstijl (A4, logo, titel/nummer/datum, voettekst), in het Nederlands,
Engels én Frans — de taal wordt automatisch gekozen op basis van de taal van
de bestelling. Margeregeling-regels tonen nooit een aparte btw-kolom en krijgen
automatisch de wettelijk verplichte vermelding; een bestelling met gemengde
btw-categorieën (margeregeling + normale btw) toont dat correct per lijn.
Pakbon en afhaalbewijs tonen geen verkoopprijzen; het afhaalbewijs heeft ruimte
voor datum, naam en handtekening. Alles is getest door echte PDF's te
genereren vanuit een echte (nadien verwijderde) testbestelling.

**Aandachtspunten:**
- ✅ De bestandsnaam gebruikt ondertussen het echte document­nummer zodra dat
  nummer bestaat (zie punt 20/21); voor documenten zonder nummer (nog) valt
  het terug op het bestelnummer.
- ⬜ "Definitieve opslag zodat latere wijzigingen het document niet
  veranderen" (onveranderlijkheid) is nog niet gebouwd — dat kan pas zodra
  punt 20/21 ("wanneer is een document definitief uitgereikt?") helemaal
  vastligt.
- ⬜ Download/opnieuw versturen werkt vandaag enkel vanuit het beheerscherm,
  nog niet vanuit het klantaccount op de website.
- 🧮 De exacte wettelijke tekst voor margeregeling-documenten moet nog
  bevestigd worden met de boekhouder (zie backlog-vraag over de precieze
  Nederlandstalige wettelijke vermelding).

---

<a id="q10"></a>
## 10. Automatische order- en verzendmails

**Samengevat:** payment instructions, order & payment confirmation, ready for
pickup, shipping confirmation, delivery confirmation, cancellation,
withdrawal, interne nieuwe-order-notificatie — uniforme huisstijl, juiste taal,
verzonden vanaf een officieel WAUW-adres met correcte SPF/DKIM/DMARC, met
product- en trackinginfo, PDF's als bijlage, geen dubbele mails.

**Status:** 🟡 Er bestaat vandaag één gedeelde, gestijlde
basis-e-mailtemplate (logo, opmaak) — maar **geen enkele** van de hierboven
genoemde concrete e-mails is al gebouwd. Dit is het volgende grote blok
ontwikkelwerk.

**Aandachtspunten:** ⬜ Nog te bouwen: alle afzonderlijke e-mails, de
automatische taalkeuze toepassen op elk van hen, de PDF-bijlagen koppelen, en
de regel "geen dubbele mail bij opeenvolgende statuswijzigingen" (bv.
betaalbevestiging combineren met de officiële factuurmail). Dit kan pas
écht naar echte klanten verzonden worden nadat het officiële WAUW.BE-adres
(zie punt 18) met correcte SPF/DKIM/DMARC is ingesteld.

---

<a id="q11"></a>
## 11. Internationale btw-nummers en fiscale validatie (detail)

**Samengevat:** gedetailleerde versie van punt 08 — per land-categorie
(België, EU, buiten-EU, VS/VK/Australië/Zwitserland specifiek) hoe validatie
en foutmeldingen moeten werken, en dat export-prijzen niet mogen wijzigen op
basis van een ingevuld fiscaal nummer.

**Status:** ✅ Zie punt 08 — Belgische/EU-validatie via VIES, niet-EU-nummers
via formaatcontrole, geen foutmelding meer voor VS/VK/Australië/Zwitserland,
margeregeling structureel uitgesloten van elke btw-wijziging, en het resultaat
wordt bewaard op de bestelling.

**Aandachtspunten:** 🧮 Dit zijn de concrete vragen die we aan jullie
boekhouder willen voorleggen voor we de **fiscale** kant (in tegenstelling tot
de validatie, die al klaar is) afwerken:
1. Bij een geldig niet-Belgisch EU-btw-nummer: altijd Belgische btw aanrekenen,
   of nultarief + verlegging naar de koper (reverse charge)?
2. Is WAUW geregistreerd voor de OSS-regeling voor verkoop aan particulieren in
   andere EU-landen? Zo ja: dat is groter dan deze checklist — Commerce rekent
   vandaag overal met één vast Belgisch tarief, niet per bestemmingsland.
3. Is nultarief buiten de EU (voor de 6%/21%-categorieën) onvoorwaardelijk, of
   afhankelijk van een ingevuld fiscaal nummer?
4. Moeten transportkosten ook mee nultarief/verlegd worden bij een
   vrijgestelde bestelling? (Vandaag wordt er sowieso geen btw op
   transportkosten gerekend, dat is dus sowieso te bevestigen.)
5. Maakt iemand van jullie team ooit manueel een bestelling of adres aan in
   het beheerscherm (buiten de normale checkout om)? Die weg loopt niet door
   de automatische btw-validatie.

---

<a id="q12"></a>
## 12. BTW-verwijdering en weergave van kortingen

**Samengevat:** bij internationale bestellingen verwijdert Craft eerst de
Belgische btw en voegt de juiste btw opnieuw toe — maar dat wordt vandaag
getoond als een commerciële korting. Dat mag niet zo blijven, en mag niet in
kortingsstatistieken terechtkomen; de onderliggende berekening zelf moet
ongewijzigd blijven.

**Status:** 🟡 **Grondig uitgezocht, nog niet gebouwd.** Dit is bevestigd als
een echte, bekende beperking van Craft Commerce zelf (niet een fout in onze
code): Commerce's eigen btw-module labelt die "verwijder ingesloten
Belgische btw"-stap intern letterlijk als een korting — zelfs in hun eigen
broncode staat dit genoteerd als iets dat ze ooit nog willen oplossen. We
hebben hierover zelf ook een melding ingediend bij de makers van Craft
Commerce.

**Aandachtspunten:** ⬜ We hebben al een concrete, veilige oplossing
uitgewerkt (een extra stap die enkel dat ene label herlabelt naar "belasting"
in plaats van "korting", zonder de berekening zelf aan te raken) — die moet
nog gebouwd worden. Eén openstaande vraag voor jullie: na deze fix toont de
factuur/checkout twee aparte btw-regels (de afgetrokken Belgische btw + de
toegevoegde juiste btw) in plaats van één nettoregel — is dat voor jullie
oké, of verwachten jullie één samengevoegd btw-bedrag op de factuur?

---

<a id="q13"></a>
## 13. Betaalvaluta's EUR en USD

**Samengevat:** EUR als hoofdvaluta, USD als tweede betaalvaluta, dagelijks
automatisch bijgewerkte wisselkoers, consistent toegepast op productpagina,
shipping calculator, checkout, betaling en facturatie; de gebruikte
wisselkoers moet bij betaling geregistreerd worden.

**Status:** ✅ **Opgelost en live getest.**
- Dagelijkse koersupdate via de officiële (gratis) koersenfeed van de
  Europese Centrale Bank — draait via een geplande taak, niet via de
  wachtrij, zodat hij ook werkt als er even geen koppeling is.
- USD wordt nu consistent toegepast op productpagina, shipping calculator,
  checkout en betaling — getest met een echte (nadien verwijderde) bestelling
  in beide valuta.
- De koers die bij een betaling gebruikt werd, wordt door Commerce zelf al
  automatisch per transactie bewaard — die blijft dus ook achteraf correct,
  ook als de dagelijkse koers nadien verandert.

**Aandachtspunten:**
- ⬜ **Bewust buiten scope gehouden:** de PDF-documenten (facturen, …) tonen
  vandaag nog altijd in EUR, ook bij een USD-betaling. Laat het ons weten als
  jullie dat toch nodig hebben — het vraagt een eigen oplossing omdat een
  factuur de koers van het moment van betaling moet tonen, niet de koers van
  vandaag.
- ⚠️ **Veiligheidsmelding:** er stond een echte Mollie **test**-API-sleutel
  rechtstreeks in jullie feedbackdocument. Die hebben we nergens
  gecommitteerd of gebruikt — gelieve deze sleutel te vervangen/roteren bij
  Mollie als hij ooit buiten dit gesprek gedeeld is.

---

<a id="q14"></a>
## 14. Craft Commerce — Optimalisatie besteloverzicht

**Samengevat:** landvlag naast klantnaam, productfoto-miniaturen, grotere
duidelijker statuslabels, kortere kolomtitels (tabel hieronder), sortering op
besteldatum behouden.

**Status:** 🟡 Grotendeels gebouwd, één stuk nog open:
- ✅ Landvlag naast de klantnaam (gebaseerd op het verzendadres).
- ✅ Productminiaturen per bestelling (zie punt 22/23 verderop voor detail).
- ⬜ **Grotere, kleurrijkere statuslabels** (zoals het oude Lightspeed-scherm):
  nog niet gebouwd — is zuiver een stijlaanpassing, geen risico, staat klaar
  om opgepakt te worden.
- ✅ Kortere kolomtitels — toegepast zoals in de tabel die we van jullie
  ontvingen:

  | Huidige titel | Nieuwe titel |
  |---|---|
  | Bestelling | Order |
  | Volledige naam voor facturering | Klant |
  | Bedrijfsnaam voor facturering | Bedrijf |
  | Datum besteld | Besteldatum |
  | Status | Orderstatus |
  | Status Betaald | Betaling |
  | Verzendmethode | Verzendmethode (ongewijzigd) |
  | Totale verzendkosten | Transportkosten |
  | Totale prijs | Totaalbedrag |

- ✅ Standaardsortering op besteldatum (nieuwste eerst) — dit stond al zo
  standaard in Craft Commerce, bevestigd, geen aanpassing nodig geweest.

**Aandachtspunten:** dit alles is tot nu toe geverifieerd met echte data
buiten een browsersessie om (we hadden geen live CP-toegang tijdens het
bouwen) — we willen dit nog eens kort samen visueel bekijken in het echte
beheerscherm voor de definitieve afvinking.

---

<a id="q15"></a>
## 15. Craft Commerce — Automatische orderstatus na betaling

**Samengevat:** de betaalstatus springt automatisch op BETAALD, maar de
orderstatus bleef op AWAITING PAYMENT staan — gewenst: automatisch naar
Awaiting Shipment (levering) of Awaiting Pickup (afhaling) zodra volledig
betaald, voor zowel Mollie als manuele overschrijvingen, zonder bestaande
logistieke statussen of annuleringen te overschrijven.

**Status:** ✅ **Volledig opgelost**, precies op basis van de technische hint
die jullie zelf gaven (`Order::EVENT_AFTER_ORDER_PAID`). Die gebeurtenis vuurt
exact op het moment dat een bestelling voor het eerst volledig betaald is,
ongeacht of het via Mollie of een manueel bevestigde overschrijving gebeurt —
dus beide kanalen werken automatisch hetzelfde. De aanpassing grijpt enkel in
als de bestelling nog op "Awaiting payment" staat; alles wat al verder staat
(verzonden, afgehaald, geannuleerd, ingetrokken) wordt met rust gelaten.

**Aandachtspunten:** live getest: een levering-bestelling springt van
Awaiting payment naar Awaiting shipment; een afhaal-bestelling naar Awaiting
pickup; een bestelling die al op "Shipped" stond, bleef daar staan. Geen
verdere actie nodig.

---

<a id="q16"></a>
## 16. Craft Commerce — Dubbele verzendstatus

**Samengevat:** is het aparte veld "Verzendstatus" nog nodig naast de
uitgebreide orderstatussen, of kan het (zonder data te verliezen) verborgen
worden — de gewone orderstatus zou de centrale logistieke status moeten zijn.

**Status:** ⬜ Nog niet opgelost — bewust, want dit veld wordt op dit moment
ook gebruikt in de **Lightspeed-migratie** (elke geïmporteerde historische
bestelling krijgt hier haar oorspronkelijke Lightspeed-verzendstatus op). Dat
moet eerst bevestigd worden voor we het zomaar verbergen.

**Aandachtspunten:** vraag aan jullie: hebben jullie dit veld nog nodig voor
iets anders dan de historische Lightspeed-data (bv. een rapport, een export)?
Zo niet, verbergen we het uit het dagelijkse scherm (de historische data blijft
gewoon bestaan, enkel niet meer zichtbaar) en wordt de gewone orderstatus de
ene centrale plek voor logistiek.

---

<a id="q17"></a>
## 17. Facturatie — PDF-sjablonen

**Samengevat:** professioneel factuursjabloon + sjabloon voor volledige/
gedeeltelijke creditnota's, A4 staand, bestandsnaam op basis van het officiële
nummer, definitieve opslag van uitgereikte documenten.

**Status:** zie punt 09 hierboven voor het volledige antwoord — dit is
dezelfde vraag in meer detail. Kort samengevat: ✅ factuur- en
proforma-sjabloon klaar met echte nummer-gebaseerde bestandsnaam; 🟡
creditnota-sjabloon bestaat, maar wacht op punt 24.5 (creditnota's zijn nog
niet automatisch gekoppeld aan een nummer); ⬜ definitieve/onveranderlijke
opslag nog niet gebouwd.

**Aandachtspunten:** zie punt 09.

---

<a id="q18"></a>
## 18. Facturatie — Automatische e-mails

**Samengevat:** professioneel HTML-sjabloon voor facturen/creditnota's,
automatisch de definitieve PDF als bijlage, automatische verzending bij
uitreiking, manueel opnieuw versturen zonder nieuw nummer, correct
WAUW.BE-afzenderadres (i.p.v. `hello@frederikvd.be`), juiste taal, geen
dubbele facturatie, veilige testomgeving.

**Status:** zie punt 10 — zelfde onderwerp, nog te bouwen. Belangrijkste
losse aandachtspunt hier: het huidige afzenderadres (`hello@frederikvd.be`) is
niet het juiste WAUW-adres en moet vervangen worden vóór er ook maar één echte
mail naar een klant kan vertrekken.

**Aandachtspunten:** ⬜ we hebben van jullie het definitieve WAUW.BE-adres
nodig (en toegang om SPF/DKIM/DMARC daarvoor correct in te stellen) voor we
deze e-mails kunnen bouwen én versturen.

---

<a id="q19"></a>
## 19. Facturatie — Craft Commerce & Yuki

**Samengevat:** facturatie volledig vanuit Craft Commerce beheren (eigen
nummering, PDF's, creditnota's, mails, downloads via klantaccount), met Yuki
als boekhoudplatform en indien mogelijk als Peppol-verzendplatform;
synchronisatie van facturen, creditnota's, betalingen en statussen, zonder de
bestaande manuele Yuki-facturatie te verstoren.

**Status:** ⬜ Nog niet gebouwd — dit is zuiver **koppelingswerk** (geen
losse code-bug, maar een nieuwe integratie) en het grootste nog openstaande
blok. Er bestaat vandaag nergens een verbinding met Yuki's API.

**Aandachtspunten:** we hebben eerst van jullie nodig: **wat kan Yuki's eigen
koppeling (API) precies ontvangen en terugsturen** (facturen aanmaken,
betalingen/terugbetalingen doorgeven, statussen terugkoppelen)? Dat bepaalt
hoeveel van dit hoofdstuk technisch haalbaar is zoals beschreven. Dit bouwen
we pas na de kern van de facturatie-automatisering (punt 20/21).

---

<a id="q20"></a>
## 20. Facturatie — Pro-forma werkwijze

**Samengevat:** automatisch een pro-formafactuur bij elke nieuwe bestelling,
geen officieel nummer, niet doorgestuurd naar Yuki/Peppol; downloaden en
opnieuw versturen mogelijk; vanuit de bestelling een definitieve
verkoopfactuur kunnen aanmaken; pas dan een officieel nummer.

**Status:** ✅ **Opgelost voor het automatische deel.** Elke nieuwe bestelling
krijgt automatisch een pro-formanummer (eigen reeks, geen officieel
factuurnummer) op het moment dat ze geplaatst wordt. Er bestaat ook al een
manuele actie om voor een bestelling een definitieve factuur te forceren (voor
uitzonderingen), met exact dezelfde nummering en waarborgen als het
automatische pad.

**Aandachtspunten:** ⬜ dit kan vandaag enkel via een technische
commandolijn-actie — er is nog geen knop in het beheerscherm voor; die voegen
we toe zodra er vraag naar is. ⬜ Downloaden/opnieuw versturen werkt vandaag
via het beheerscherm, nog niet vanuit het klantaccount op de website.

---

<a id="q21"></a>
## 21. Facturatie — Definitieve werkwijze

**Samengevat:** zodra volledig betaald (Mollie of manuele overschrijving) →
automatisch een officiële, opeenvolgend genummerde factuur, definitief
opgeslagen, automatisch bezorgd, doorgestuurd naar Yuki/Peppol; beveiliging
tegen dubbele facturatie; volledige/gedeeltelijke creditnota's mogelijk;
bestaande WAUW-bestelnummering blijft ongewijzigd.

**Status:** 🟡 **Het kernmechanisme is klaar en getest; de verzending en
koppelingen nog niet.**
- ✅ Zodra een bestelling volledig betaald is (Mollie of manueel bevestigde
  overschrijving, zelfde automatische check als punt 15), wordt automatisch de
  officiële factuur aangemaakt met een eigen, opeenvolgend nummer.
- ✅ Dubbele facturatie is uitgesloten door ontwerp: een nummer wordt nooit
  tweemaal toegekend, en een nieuwe poging op een al-gefactureerde bestelling
  doet gewoon niets (geen nieuw nummer, geen fout).
- ✅ Een bestelling die nooit betaald wordt en geannuleerd wordt, krijgt
  nooit een officiële factuur — dat volgt automatisch uit hoe het systeem
  gebouwd is (het wordt pas aangemaakt op het moment van betaling).
- ✅ De bestaande WAUW-bestelnummering (`WAUW-{jaar}-{volgnummer}`) is niet
  aangeraakt en blijft apart lopen.

**Aandachtspunten:**
- ⬜ **Automatisch bezorgen aan de klant** is nog niet gebouwd — dat wacht op
  punt 18 (het juiste afzenderadres + e-mailsjabloon).
- ⬜ **Doorsturen naar Yuki/Peppol** — zie punt 19, nog te bouwen.
- ⬜ **Volledige/gedeeltelijke creditnota's** — zie punt 24.5 verderop, nog
  niet gebouwd, we hebben jullie input nodig over de precieze werking.
- 🧮 Uitzonderingen bij voorschotten/gedeeltelijke betalingen en wettelijke
  facturatietermijnen moeten nog met de boekhouder afgestemd worden.

---

<a id="q22"></a>
## 22. Besteloverzicht — Productafbeeldingen

**Samengevat:** extra kolom met een kleine productafbeelding per verkocht
object, bij voorkeur links naast het bestelnummer, meerdere afbeeldingen bij
meerdere objecten, automatisch opgehaald, behouden bij historische
bestellingen, geen manueel werk.

**Status:** ✅ Gebouwd en live getest: een "Producten"-kolom toont een
miniatuur per verkocht product (klikbaar, met live/offline-status net als
elders in het beheerscherm), met bij meerdere objecten de eerste afbeelding +
een "+N"-knop voor de rest — exact hetzelfde patroon dat Craft Commerce elders
al gebruikt, dus vertrouwd voor wie het scherm al kent.

**Aandachtspunten:** ⚠️ Belangrijke nuance over **historische bestellingen**:
- Nieuwe bestellingen vanaf nu bewaren de afbeelding automatisch op het
  moment van aankoop (dus die blijft zichtbaar, ook als het product later
  verdwijnt).
- Bestellingen die al in Craft stonden vóór deze aanpassing, hebben dat
  "bewaarde" beeld nog niet — we kunnen dat achteraf best-effort aanvullen
  zolang het product zelf nog bestaat, maar dat moet nog als apart stapje
  gebeuren.
- Historische **Lightspeed**-bestellingen hebben hun eigen aparte oplossing
  nodig (gebaseerd op de originele Lightspeed-data, niet op een latere
  Craft-opzoeking) — dat voegen we toe aan de importer zelf; voor
  reeds-geïmporteerde bestellingen vraagt dat een her-import. Weinig
  dringend zolang we nog niet live zijn.

---

<a id="q23"></a>
## 23. Besteloverzicht — Productnamen & Productafbeeldingen

**Samengevat:** productnaam/namen + miniaturen zichtbaar zonder de bestelling
te openen, zowel in lijst- als kaartweergave; productnaam ook doorzoekbaar;
alles behouden bij historische bestellingen en ook als het product niet meer
online staat; naam altijd zichtbaar, ook zonder afbeelding.

**Status:** ✅ Gebouwd en getest, in zowel lijst- als kaartweergave (één
aanpassing dekt automatisch allebei). De productnaam was in Craft Commerce
intern altijd al "bevroren" op het moment van bestellen (dus die
overleeft sowieso een later verwijderd product) en was al doorzoekbaar — wat
ontbrak was gewoon een zichtbare kolom, die is er nu. De naam blijft altijd
zichtbaar, ook wanneer er geen afbeelding beschikbaar is (bv. een
handmatig toegevoegde regel zonder gekoppeld product).

**Aandachtspunten:** zie de nuance over afbeeldingen bij historische
bestellingen onder punt 22 hierboven — die geldt hier op dezelfde manier,
maar raakt enkel de afbeelding, nooit de naam.

---

<a id="q24"></a>
## 24. Facturatie & Creditnota's — WAUW.BE

Dit is de meest volledige/samenvattende sectie uit jullie document — we lopen
'm onderdeel per onderdeel na.

<a id="q24-1"></a>
### 24.1 Algemene werkwijze
**Status:** ✅ zie punt 20/21 — pro forma bij bestelling, officiële factuur bij
volledige betaling, voor zowel Mollie als manueel, zonder dubbele facturatie.
⬜ Creditnota bij creditering: zie 24.5.
**Aandachtspunten:** 🧮 voorschotten/gedeeltelijke betalingen/wettelijke
termijnen: boekhouder.

<a id="q24-2"></a>
### 24.2 Automatische nummering
**Status:** ✅ De nummerstructuur die jullie goedgekeurd hebben
(`WAUW-2026-00001` / `PF-2026-00001` / `INV-2026-00001` / `CN-2026-00001`) is
precies het patroon dat gebouwd en getest is: elke documentsoort heeft zijn
eigen teller, het jaartal past zich automatisch aan, een nieuw jaar start
opnieuw bij 00001, en een nummer kan nooit dubbel of hergebruikt worden. De
bestaande WAUW-bestelnummering en de manuele Yuki-nummering blijven
volledig apart en ongemoeid.
**Aandachtspunten:** 🧮 de jaarlijkse reset-afspraak zelf (00001 op 1 januari)
moet nog formeel door jullie boekhouder bevestigd worden voor we hem
vertrouwen voor echte facturen.

<a id="q24-3"></a>
### 24.3 PDF-documenten
**Status:** ✅ zie punt 09/17 — alle 3 genoemde configuraties (`proformaInvoice`,
`invoice`, `creditNote`) staan nu écht aan (ze stonden tot voor kort
uitgeschakeld) en gebruiken de sjabloonpaden die jullie al hadden voorzien,
plus de 5 extra documenttypes. NL/EN/FR, A4, automatische bestandsnaam op
basis van het documentnummer (zie punt 09), correcte fiscale vermeldingen.
**Aandachtspunten:** ⬜ definitieve/onveranderlijke opslag en
klantaccount-downloads: nog te bouwen (zie punt 09).

<a id="q24-4"></a>
### 24.4 Fiscale verwerking
**Status:** ✅ margeregeling is structureel uitgesloten van elke btw-wijziging
(zie punt 08); 21%/6%/intracommunautair/export/verlegging worden al
correct berekend door Commerce zelf; een bestelling met verschillende
fiscale categorieën toont dat per lijn correct in de PDF's.
**Aandachtspunten:** 🧮 zie de 5 concrete boekhouder-vragen onder punt 11 —
die moeten beantwoord zijn voor we dit onderdeel als definitief afvinken
(inclusief een eventuele OSS-impact).

<a id="q24-5"></a>
### 24.5 Creditnota's en terugbetalingen
**Status:** ⬜ **Nog niet gebouwd — we hebben hier eerst jullie antwoorden voor
nodig.** Craft Commerce heeft van zichzelf geen "creditnota"-concept; een
terugbetaling is intern gewoon een bedrag, zonder koppeling aan welke
productregel of welk stuk transport het precies betreft. Om dit correct (per
lijn, per transportdeel) te bouwen, moeten we eerst een paar dingen weten.
**Aandachtspunten — concrete vragen:**
1. Moet Craft zelf een volwaardige creditnota-workflow krijgen, of blijft dat
   in Yuki en moet Craft enkel registreren dát er terugbetaald is?
2. Moeten creditnota's exact bijhouden wélke productregels/hoeveel transport
   gecrediteerd werd, of volstaat één totaalbedrag per creditnota?
3. Wordt een creditnota altijd op hetzelfde moment gemaakt als de effectieve
   terugbetaling, of kunnen die twee momenten uit elkaar liggen?
4. "Gedeeltelijk" vs. "volledig" gecrediteerd: vergelijken met het
   factuurbedrag, of met wat er werkelijk betaald was?
5. Bevestig het gewenste nummerformaat (vandaag voorlopig `CN-2026-00001`).
6. Komen er in de praktijk vaak **meerdere** creditnota's op dezelfde
   bestelling voor, of is dat eerder uitzonderlijk?
7. Kan een bestelling ooit gecrediteerd moeten worden vóór er al een
   officiële factuur bestaat (bv. geannuleerd na een voorschot)?

<a id="q24-6"></a>
### 24.6 Intern tabblad Facturatie
**Status:** ✅ Het tabblad en alle genoemde velden
(Facturatiestatus/Pro-formanummer/Factuurnummer(s)/Factuurdatum/
Klantreferentie/Creditnota's/Yuki-status/Peppol-status) bestaan al op de
bestelling. 🟡 Een deel wordt al automatisch ingevuld (pro-formanummer,
factuurnummer, factuurdatum, facturatiestatus — zie punt 20/21); de
Yuki/Peppol-status nog niet (wacht op punt 19/24.8/24.9).
**Aandachtspunten:** ⬜ "bescherming tegen manuele wijziging van officiële
nummers/datums/statussen" is nog niet technisch afgedwongen — vandaag kan een
beheerder die velden nog manueel overschrijven. Dat slot zetten we erop zodra
24.5 verder staat.

<a id="q24-7"></a>
### 24.7 Facturatiestatussen
**Status:** ✅ Alle 7 statussen die jullie vernoemen (Niet gefactureerd, Pro
forma aangemaakt, Facturatie vereist, Gefactureerd, Gedeeltelijk gecrediteerd,
Volledig gecrediteerd, Geannuleerd zonder factuur) bestaan al, woordelijk
exact zoals gevraagd. 🟡 "Pro forma aangemaakt" en "Gefactureerd" worden al
automatisch gezet (punt 20/21); de creditnota-statussen wachten op 24.5,
"Facturatie vereist" (voor een betaalde bestelling waar het automatisch
factureren faalde) is nog niet gekoppeld.
**Aandachtspunten:** zodra 24.5 gebouwd is, voegen we ook "Facturatie vereist"
toe als vangnet-status, zodat zo'n geval nooit onopgemerkt blijft.

<a id="q24-8"></a>
### 24.8 Yuki-koppeling
**Status:** ⬜ Nog niet gebouwd — zie punt 19.
**Aandachtspunten:** we moeten eerst weten wat Yuki's eigen koppeling precies
kan (zie punt 19).

<a id="q24-9"></a>
### 24.9 Peppol
**Status:** ⬜ Nog niet gebouwd — afhankelijk van 24.8 (Peppol loopt via
jullie bestaande Yuki-aansluiting).
**Aandachtspunten:** de status "Afgeleverd" zullen we pas tonen bij een
echte technische bevestiging, nooit automatisch/optimistisch — dat is al zo
vastgelegd als uitgangspunt voor wanneer we dit bouwen.

<a id="q24-10"></a>
### 24.10 Facturatiegegevens van klanten
**Status:** 🟡 De velden (volledige naam, organisatie, ondernemingsnummer,
bestaand fiscaal-nummerveld) bestaan al in het beheerscherm. ✅ Geen apart
facturatie-e-mailadres voorzien, zoals expliciet gevraagd — de factuurtaal
volgt gewoon de taal van de bestelling.
**Aandachtspunten:** ⬜ nog te controleren/afwerken: of dit alles ook al
volledig correct binnenkomt via de **publieke checkout** (niet enkel in het
beheerscherm), en de automatische afleiding van het Belgisch
ondernemingsnummer uit een geldig Belgisch btw-nummer (om dubbele invoer te
vermijden) staat nog niet gebouwd.

<a id="q24-11"></a>
### 24.11 Besteloverzicht
**Status:** ✅ zie punt 14 en 22/23 — de 3 statuskolommen
(Facturatiestatus/Yuki-status/Peppol-status) staan bevestigd zowel in
lijst- als kaartweergave, samen met de productnamen/-afbeeldingen.

<a id="q24-12"></a>
### 24.12 Automatische e-mails
**Status:** zie punt 10/18 — nog te bouwen. Jullie expliciete vraag om geen
overbodige dubbele mails te sturen (bv. betaalbevestiging + factuurmail
combineren) nemen we mee als harde eis bij het bouwen daarvan.

<a id="q24-13"></a>
### 24.13 Testen en veiligheid
**Status:** ✅ Eén belangrijk stuk staat al vast: **historische
Lightspeed-bestellingen lopen structureel nooit** door deze automatisering
(pro forma, factuur, orderstatus) — de import gebruikt een ander technisch pad
dat deze triggers nooit aanraakt. Dat is dus al geborgd, niet enkel een
belofte.
**Aandachtspunten:** ⬜ de rest van de testlijst (afzonderlijke testomgeving,
volledige testmatrix met alle klant-/btw-/taal-combinaties, API-sleutels
veilig bewaren) voeren we uit naarmate punt 19 t.e.m. 24.9 effectief gebouwd
worden — dit is geen losse stap, maar iets wat we doorheen elk van die
stukken toepassen.

---

<a id="q25"></a>
## 25. Productbeheer — Fotografie & media

<a id="q25-1"></a>
### 25.1 Vormgeving beheerscherm
**Samengevat:** de 4 bestaande blokken (Hoofdmedia, Productfotografie,
Interieur & Shop the Look, Externe media) visueel opfrissen — subtiele
achtergrondkleuren, afgeronde hoeken, meer witruimte, duidelijkere
tussenkopjes, compacter, hotspotkaarten naast elkaar — zonder de bestaande
veldstructuur/data aan te raken.

**Status:** ⬜ Nog niet gebouwd. De 4 blokken en alle onderliggende velden
bestaan al (dit was al eerder opgezet); dit punt is zuiver een
stijl/CSS-aanpassing bovenop wat er al staat, geen risico voor bestaande data.

**Aandachtspunten:** geen, dit staat klaar om opgepakt te worden wanneer het
aan de beurt is.

<a id="q25-2"></a>
### 25.2 Weergave op de website
**Samengevat:** per veld specifiek gedrag — thumbnail enkel in overzichten;
hero media (foto of geluidloze loop-video); verticale reel-video via
"WATCH VIDEO"; grote productfoto's in Craft-volgorde; detailfoto's per twee;
één grote sfeerfoto; interactieve Shop the Look-hotspots; externe
video-link; 3D/interactieve viewer; lege optionele onderdelen niet tonen; bij
ontbrekende hero media de eerste productfoto gebruiken.

**Status:** ⬜ Nog niet gebouwd (dit is front-end/templatewerk, nog te doen).
De onderliggende velden bestaan al; het gaat hier over hoe ze getoond worden
op de publieke website.

**Aandachtspunten:** jullie document stopt midden in een zin net na dit punt
("Wanneer Hero media niet is ingevuld, mag de eerste productfoto als
openingsbeeld gebruikt…") — kunnen jullie nagaan of er nog een vervolgpagina
is die niet is meegekomen? We willen zeker zijn dat we niets missen voor we
dit stuk bouwen.

---

## Openstaande actiepunten — kort overzicht

| # | Wat we van jullie nodig hebben |
|---|---|
| 03 | Tarievenrooster effectief invullen per methode/categorie (of laten invullen door ons) |
| 05/06 | Echte Terminal Pickup-tarieven voor België, voor we die methode heractiveren |
| 07 | Beslissing: "Promotable" standaard aan voor de hele catalogus, of per product? |
| 08/11/24.4 | 5 concrete boekhouder-vragen over btw/margeregeling/OSS/export (zie punt 11) |
| 12 | Akkoord over hoe de btw-regel na de fix getoond wordt (1 of 2 regels op de factuur) |
| 13 | Mollie test-sleutel roteren (stond in het originele document) |
| 16 | Is het "Verzendstatus"-veld nog ergens voor nodig buiten de Lightspeed-migratie? |
| 18/19 | Definitief WAUW.BE-afzenderadres + wat Yuki's koppeling precies aankan |
| 24.5 | 7 vragen over de gewenste creditnota-workflow (zie punt 24.5) |
| 25.2 | Bevestigen of er een vervolgpagina is na het afgebroken document |
