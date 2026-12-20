# Bestellingen

Ga naar **Commerce → Orders**. Links filter je op status.

## Statussen

Dezelfde statussen als in Lightspeed:

| Status | Betekenis |
|---|---|
| Awaiting payment | Nieuw, nog niet betaald |
| Reserved | Telefonisch verkocht, wacht op betaling (zie hieronder) |
| Awaiting shipment | Betaald, moet nog verstuurd worden |
| Awaiting pickup | Klant komt het ophalen |
| Ready for pickup | Klaar om op te halen |
| Shipped | Verstuurd (afgerond) |
| Picked up | Opgehaald (afgerond) |
| Cancelled | Geannuleerd |
| Withdrawn | Ingetrokken door de klant |

Status wijzigen: open de bestelling en kies een andere **Status**.

## Telefonische verkoop (Reserved)

Veel stukken worden telefonisch verkocht. Maak je zelf een bestelling aan in **Commerce → Orders → New order** en rond je die af, dan krijgt ze automatisch de status **Reserved** (in plaats van "Awaiting payment") en krijgt de klant meteen een mail met de betaalgegevens om de aankoop te bevestigen.

- Is de betaling al binnen op het moment dat je de bestelling afrondt? Vink dat dan mee aan - de bestelling krijgt dan gewoon de normale status, zonder betaalverzoek.
- Zodra een "Reserved"-bestelling betaald is, schuift ze automatisch door naar "Awaiting shipment" of "Awaiting pickup", net als bij "Awaiting payment".

## Een bestelling

- Bestelnummer (ORD…), datum, klant
- Producten, aantallen en prijzen zoals ze toen waren
- Verzendkosten, betaalkosten, btw, totaal
- Betaalstatus (Paid / Unpaid) en **Shipment status**
- Factuurnummers, creditnota's, betaalmethode, kortingscode, opmerking van de klant, memo

## Oude bestellingen uit Lightspeed

- Ze blijven zoals ze waren: niets wordt herberekend en er gaan geen mails naar klanten.
- Een product dat intussen verwijderd is, staat er nog in, maar zonder link naar het product.
- Bestellingen van klanten die vroegen om hun gegevens te wissen (GDPR), hebben geen klant en geen adres.
- Betaalde oude bestellingen hebben als betaalmethode **Lightspeed (old orders)**.
