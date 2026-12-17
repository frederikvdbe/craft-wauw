# Project config changes found on staging (merged 2026-12-09)

Context: the client/colleague built a sizeable amount of project config directly
on the staging server (never committed to git). It was pulled down, merged with
local's `memberZone` work via a 3-way merge (base = `origin/staging` @ `65d1fd9`),
and applied locally. Full commit: `db52be8` on branch `sync-staging-project-config`.

This reads like **three separate feature areas** bundled together, all serving a
vintage/design-furniture resale business: (1) consignment selling, (2) Belgian
invoicing/accounting integration, and (3) richer product catalog metadata +
a "Shop the Look" interactive photo feature. Purpose guesses below are inferred
from field names/instructions (mostly Dutch) — worth confirming with the client.

## 1. Consignment selling

Lets WAUW list items that belong to a third-party owner and sell them on
commission, rather than only selling items WAUW owns outright.

| Field | Type | Purpose (guess) |
|---|---|---|
| `consignmentField` | Lightswitch | Toggle: is this product a consignment item (owned by a third party) vs. WAUW's own stock? |
| `consignmentOwnerField` | Plain Text | Owner's name / company name |
| `consignmentAddressField` | Plain Text | Owner's address |
| `consignmentPhoneField` | Plain Text | Owner's phone number |
| `consignmentEmailField` | Email | Owner's email |
| `consignmentContactField` | Content Block | Groups the above owner-contact fields together in the UI |
| `consignmentCommissionField` | Number | WAUW's commission % on the sale (instructions note a default of 30% + VAT) |
| `consignmentStartDateField` | Date | Start of the consignment period |
| `consignmentEndDateField` | Date | End of the consignment period (instructions note default ~10 weeks after first publish) |
| `consignmentAgreementField` | Assets | Upload of the signed consignment agreement document |
| `companyRegistrationNumberField` | Plain Text | Owner's business registration number (for professional/company owners) |

Supporting structures:
- **Volume `consignmentDocuments`** — dedicated asset storage for the signed agreements.
- **Entry type `dimensionComponent`** ("Onderdeel") — a sub-item of a multi-piece set, with its own name, quantity, width/depth/height, seat height, diameter. Pairs with `multipleComponentsField` and `componentDimensionsField` (Matrix of these).

## 2. Belgian invoicing / accounting integration

Tracks order-level invoicing status and ties into two Belgian/Dutch
accounting tools: **Yuki** (bookkeeping SaaS) and **Peppol** (EU e-invoicing
network, increasingly required for Belgian B2B).

| Field | Type | Purpose (guess) |
|---|---|---|
| `invoiceStatusField` | Dropdown | Internal invoicing status tracking per order |
| `invoiceDateField` | Date | Official sales invoice date |
| `proFormanummer` | Plain Text | Pro-forma invoice number (e.g. `PF-2026-00001`); note this field's handle breaks the project's `...Field` naming convention |
| `purchaseOrderReferenceField` | Plain Text | Customer's own PO/reference number, shown on the invoice |
| `werkelijkeTransportkosten` | Money | Actual shipping cost WAUW pays for the order (vs. what the customer was charged); also breaks the `...Field` convention |
| `yukiStatusField` | Dropdown | Sync status with Yuki accounting |
| `peppolStatusField` | Dropdown | Sync status for Peppol e-invoicing |

Supporting structures:
- **3 PDF templates**: `invoice`, `creditNote`, `proformaInvoice` (all currently `enabled: false` — built but not yet switched on).
- **Gateway `bankTransfer`** (manual/offline payment) — currently restricted via an order condition to one specific customer ID (`1927`), suggesting it's in testing with a single pilot customer before wider rollout.
- **User group `bankTransferAllowed`** ("Klanten overschrijving toestaan") — customers permitted to pay by bank transfer; presumably assigned manually per B2B customer rather than offered to everyone.
- Order field layout gained a new tab with the fields above.
- Order statuses `preparingShipment` and `delivered` were added (filling gaps in the fulfillment flow between existing statuses), and English descriptions were filled in / sort order renumbered on several existing statuses.
- Store settings tightened: billing address, shipping address, and shipping-method selection are now all **required** at checkout; VAT/tax-ID validation for organizations turned on; order reference format changed to `WAUW-{year}-{sequence}`.

## 3. Richer product catalog metadata + "Shop the Look"

Design/provenance metadata for vintage pieces, and an Instagram-style
shoppable-photo feature.

| Field | Type | Purpose (guess) |
|---|---|---|
| `designerField` | Tags | Designer(s) of the piece |
| `designerMakerField` | Plain Text | Free-text on designer/maker/attribution and significance |
| `designHistoryField` | Plain Text | Design philosophy / historical background |
| `designPeriodField` | Multi-select | Original design period |
| `productionPeriodField` | Multi-select | Actual production period of this specific piece (can differ from design period) |
| `conditionField` | Dropdown | General condition rating |
| `conditionDetailsField` | Multi-select | Specific condition attributes (damage, restoration, etc.) |
| `conditionPatinaField` | Plain Text | Free-text on condition, originality, patina |
| `materialsField` | Multi-select | Materials used |
| `countryOfOriginField` | Country | Country of production |
| `diameterField` / `seatHeightField` | Number | Extra dimension fields beyond the native width/height/depth |
| `aboutItemField` | Plain Text | General descriptive copy about the object |
| `internalNotesField` | Plain Text | Internal-only notes, not shown on the site |
| `purchaseDateField` / `purchasePriceField` | Date / Number | When & how much WAUW paid to acquire the piece (internal) |
| `purchaseQuantityStepField` | Number | Purchased in sets (e.g. "per pair") rather than individually |
| `firstPublishedDateField` / `soldDateField` | Date | Auto-tracked publish/sale dates |
| `specificationSheetField` | Content Block | Structured 4-part extended product description |
| `priceVisibilityField` | Dropdown | Who can see the price (incl. a "price on request" option for exceptional pieces) |
| `heroMediaField` | Assets | Main photo/video at the top of the product page |
| `detailImagesField` | Assets | Smaller detail photos |
| `lifestyleImageField` | Assets | Styled/lifestyle photo |
| `productVideoField` | Assets | Vertical video (Instagram Reel format, 9:16) |

Shop the Look feature:
- **Entry type `shopTheLookHotspot`** — an interactive point on a photo, linked to a product via `hotspotProductField`.
- `shopTheLookImageField` (the interior photo) + `shopTheLookHotspotsField` (Matrix of hotspots placed on it) — i.e. a clickable-hotspot interior photo, similar to shoppable Instagram posts.
- **Tag group `designers`** — simple title-only tag group backing the `designerField` above.

Product type/layout changes: `fullTitleField` and `shortDescriptionField` (already defined fields) were added to the product edit layout along with `specificationSheetField`; the main title field was relabeled "Thumbnailtitel" (thumbnail title) with guidance to keep it short, since the full descriptive title now lives separately; variants no longer get their own title field (`hasVariantTitleField: false`).

Address field layout: now requires a full name + organization field (previously optional / country-code-only in the diffed region) — likely tightening data quality for consignment-owner or billing addresses.

## Anomalies worth a second look

- **`hoogte` field** (handle: `hoogte`, not `...Field`) has its own `instructions` property literally set to the string `componentHeightField` — looks like a copy-paste mistake (the correct Dutch instructions text only exists on the field-layout-element override inside `dimensionComponent`, not on the field's own definition). Also breaks the project's "every handle ends in `Field`" convention, alongside `proFormanummer` and `werkelijkeTransportkosten`.
- **PDF templates** (`invoice`, `creditNote`, `proformaInvoice`) are all `enabled: false` — the feature looks built but intentionally not yet switched on.
- **`bankTransfer` gateway** is scoped to a single customer ID via an order condition — likely a pilot/test, not ready for general use.
- Two schemaVersion bumps appeared in `project.yaml` (Commerce-related, and another plugin) from migrations that ran on staging but weren't yet reflected in git — resolved automatically by `ddev craft migrate/all` + `project-config/apply` during the sync.

## Not yet checked

This document covers **project config** (structure) only. It does not cover
whether templates/front-end code for these features exist anywhere (they
weren't part of this sync — only `config/project/` was pulled from staging).
Worth asking the client/colleague whether matching template/PHP code exists
elsewhere before building against these fields.
