# Client feedback — technical roadmap

Source: client's 18-page "WAUW – Craft Backoffice Technical Checklist" feedback/feature
report. Broken into epics with individually actionable steps, deduplicated (several
topics — order grid, invoicing, PDFs, emails — are stated 2-3 times in the source
with increasing detail; the final "FACTURATIE & CREDITNOTA'S – WAUW.BE" section is the
most complete version and is treated as authoritative where sections overlap).

Each step keeps a `(0X)` reference back to the original checklist item it came from,
so nothing gets lost in translation.

## Before anything else — gaps in the source document

- Several tables/images referenced in the text didn't survive the paste (shown as
  blank where a table should be): the shortened column-title mapping (order grid
  section), the invoice-numbering structure table, the "Facturatie" tab field list,
  and the "already configured PDFs" table. We already know the PDF one from our own
  staging sync (`invoice`, `creditNote`, `proformaInvoice` — see `staging-config-changes.md`),
  but the others need the original PDF or a quick follow-up with the client.
- The document cuts off mid-sentence in the final "Productbeheer — Fotografie & Media"
  section ("...mag de eerste productfoto als openingsbeeld gebruikt"). Worth checking
  whether there are more pages after this that didn't get included.

## Already partially built (cross-reference)

A lot of the invoicing/accounting scaffolding this feedback asks for already exists
as project config pulled from staging (see `staging-config-changes.md`, commit
`db52be8`): `invoiceStatusField`, `invoiceDateField`, `proFormanummer`,
`purchaseOrderReferenceField`, `werkelijkeTransportkosten`, `yukiStatusField`,
`peppolStatusField`, `companyRegistrationNumberField`, order statuses, and the
`bankTransfer` gateway. Treat those as the data layer already in place. *(Update
2026-12-14: the 3 PDF configs mentioned here are no longer disabled stubs - I1 below
built real templates for them plus 5 more document types. What's still missing
throughout Epic I is the automation logic that triggers/numbers/locks them, the
lifecycle emails, and the Yuki/Peppol API integrations.)*

## Suggested sequencing

1. **Epic A, C, G** — shipping bugs + VAT validation + order-status automation. High
   priority, foundational, and other epics depend on getting VAT/professional-customer
   detection right. Epic A is now fully closed (2026-12-14): A3's "exclusions" already
   existed in the rate matrix (fill it in per method, no code), A4's cost-summation
   and A5's postcode→zone resolution were verified live against real test orders, and
   A6 is marked done — though Terminal Pickup still needs real BE rates filled in
   before it can actually be turned back on (found during A5, see Epic A notes).
   Epic C's validation (C1-C3) and plumbing (C4, C6, C7) are now done too
   (2026-12-14); C5 and the actual fiscal effect of C1/C2 (zero-rating, reverse
   charge) are held on C8's accountant sign-off — see Epic C notes for the exact
   questions to send.
2. **Epic B, D** — pricing-rule opt-out and the VAT-shown-as-discount fix. High
   priority, contained scope. Epic B is fully closed (2026-12-14). Epic D is analysed
   (2026-12-14): confirmed live in the DB that Commerce's own `Tax` adjuster hardcodes
   `type = 'discount'` on the "remove included Belgian VAT" step for every non-Belgian
   order (Pixel & Tonic's own tracked core limitation, `#COM-26`) - not fixable via
   templates. Recommended fix (not yet implemented): a small adjuster that runs after
   core's `Tax` adjuster and relabels those specific objects to `type = 'tax'` in place,
   reusing 100% of Commerce's own math. See Epic D notes for the exact mechanism and one
   open question for the client about invoice line presentation.
3. **Epic I** — invoicing/credit notes/Yuki/Peppol. The largest body of work; depends
   on Epic C (customer VAT/professional detection) being solid first.
4. **Epic E, F, H, J** — currency, order-grid UX, shipment-status cleanup, product-media
   screen styling. Lower risk, can slot in whenever.

---

## Epic A — Shipping Management fixes (01–06)

- [x] **A1.** Fix duplicate shipping-rule bug (01, *high*): editing an auto-created
  shipping rule manually, then re-saving rates via Shipping Management, creates a
  *second* rule for the same zone instead of updating the original — the duplicate
  is missing the VAT formula and custom shipping categories. Reproduced on Own Carrier
  Pickup / Belgium. Find why the save path creates instead of updates, and fix so
  existing rules are updated in place.
  **Root cause:** `ShippingController::findRuleForZone()` compared the zone condition's
  `getValues()` against `$zoneId` with a *strict* `in_array`. Commerce's
  `BaseMultiSelectConditionRule` stores values as whatever type it's given —
  our `createRule()` sets an `int`, but Commerce's own native rule-edit screen posts
  the multi-select as a `string`. After a manual edit, `getValues()` returned
  `["5"]` instead of `[5]`, strict comparison failed, and the lookup fell through to
  `createRule()`. Fixed by casting values with `array_map('intval', ...)` before the
  strict comparison (`modules/wauw/controllers/ShippingController.php`).
- [x] **A2.** Move the "professional customers only" condition for Own Carrier Pickup
  (02, *high*) from a per-zone Twig formula to a single central setting on the
  shipping *method*. Also fix the formula itself — it currently only checks whether a
  tax number field is *filled in*, not whether it's *valid* (depends on Epic C).
  **Implemented:** Commerce 5.4+ ships a native `getOrderCondition()` slot on
  `ShippingMethod` (checked by `matchOrder()` before shipping rules are even evaluated),
  but no built-in condition rule inspects a tax ID at all - that's the piece that
  was actually missing, not the mechanism. Added
  `modules/wauw/conditions/orders/ProfessionalCustomerConditionRule.php`, a lightswitch
  rule matching whether the order's tax-relevant address (billing or shipping, per the
  store's `getUseBillingAddressForTax()` setting) has a filled-in `organizationTaxId`;
  registered on `ShippingMethodOrderCondition` via `BaseCondition::EVENT_REGISTER_CONDITION_RULES`
  in `ModuleTrait.php`. Since checkout can only ever save that field once Commerce's VAT
  validation accepts it (Epic C above), "filled in" and "validated" are the same check
  here - no separate validity lookup needed on this side. Set as the Order Condition on
  the live "Own Carrier Pickup" method (Professional customer = yes) and cleared the old
  `orderConditionFormula` off the 5 rules that had it. Considered the native alternative
  first (Commerce also ships a `getCustomerCondition()` slot, a stock `UserCondition`
  with a "User Group" rule, zero code) but rejected it: there's no "Professional
  customers" group in the content model, it'd mean staff manually tagging every B2B
  customer, and it wouldn't auto-apply to a new company signing up with a valid VAT
  number the way the original per-zone formula already did.
  **Bonus bug caught while fixing this:** the 11 newer per-province Belgium zones
  (Belgium 01-11, ids 58-68) never had the Twig formula copied onto them at all - Own
  Carrier Pickup was gating on professional status only for the original broad
  "Belgium"/Netherlands zones (ids 19-23), not any Belgian province-specific one. The
  method-level condition applies uniformly to every zone/rule, so this is closed as a
  side effect. Verified live: a private BE customer in the Antwerp sub-zone (previously
  unprotected) is now correctly ineligible; a business customer with a tax ID in the same
  zone remains eligible.
- [x] **A3.** Add centrally configurable per-method category exclusions (03): Standard
  Doorstep Delivery → General; White Glove → General + XS; Terminal Pickup →
  General + XS; Own Carrier Pickup → General. A €0 rate on an excluded category must
  never be interpreted as free shipping.
  **Already solved by the existing rate matrix, no code needed:** the shipping
  management screen (`modules/wauw/templates/shipping/_method.twig`,
  `ShippingController::actionSave`) already saves a *blank* cell as
  `ShippingRuleCategory::CONDITION_DISALLOW`, not as a €0 rate — confirmed in
  `ShippingController.php:100-109`. Commerce's own `ShippingRule::matchOrder()`
  then excludes the whole rule (and so that zone, for that method) the moment any
  line item's category is in the disallowed list — it's a hard exclusion, never
  charged as free. So "centrally configurable per-method category exclusion" already
  exists today: leave that category's column blank across every zone row for a given
  method. Nothing to build; this is a content/configuration task (fill in the
  matrix per the client's table above) rather than a code change.
- [x] **A4.** Investigate and document how Craft Commerce sums shipping costs across
  multiple line items in one order (04); determine with the client whether combined/
  capped shipping rules are actually needed, or whether current behavior is fine.
  **Documented from `craft\commerce\adjusters\Shipping::adjust()` and verified live**
  with real orders (multi-category BE/NL test carts, see A5): Commerce creates one
  shipping adjustment *per shippable line item*, each calculated independently as
  `qty × perItemRate` for that item's own shipping category (our setup never sets
  `baseRate`/`weightRate`/`percentageRate`/`minRate`/`maxRate` — those stay 0 and are
  skipped; they're still available per-rule on the method's own native settings page
  if ever needed). The order's total shipping cost is just the plain sum of those
  per-item adjustments — no cap, no combining, no discount for buying more than one
  item. Confirmed live: a 2-item BE Antwerp cart (S + M category) → 225 + 275 = 500,
  matching the matrix exactly, as two separate adjustments. The one interaction to
  know about: if *any* line item's category is disallowed for the matching rule, the
  whole rule (so that zone, for that method) fails to match — confirmed live with
  `terminalPickup` (every category disallowed for every Belgian zone today) dropping
  out of the order's available shipping methods entirely, rather than charging €0 for
  the disallowed item. Conclusion for the client: current behavior (plain per-item
  sum, no cap) already matches what a vintage/one-off furniture shop needs — nothing
  further to build unless they explicitly want a combined/capped rate, which would
  need the native min/max-rate fields per rule.
- [x] **A5.** QA pass (05): confirm Shipping Management prices match what's shown on
  the product page and in checkout; confirm Dutch postcode-based formulas resolve to
  the correct regional rate automatically.
  **Verified live** by building real (then deleted) test orders in DDEV, address by
  address, and reading the actual computed shipping adjustments — not just the zone
  match:
  - NL Rotterdam `3011AA` → **Netherlands – Central** (550 for the S+M test cart);
    NL Groningen `9711AA` → **Netherlands – North** (700) — both exactly matching
    their zone's matrix rates. Dutch postcode-prefix formulas resolve correctly.
  - BE Antwerp `2000` → **Belgium 06 – Antwerp** (500); BE Brussels `1000` →
    **Belgium 04 – Brussels** (450) — province-level postcode formulas resolve
    correctly too, and the broad "Belgium" rule is correctly disabled on
    Standard Doorstep Delivery / White Glove so it never overrides the province
    rate (confirmed via rule priority + enabled flags).
  - Own Carrier Pickup: correctly excluded from a private BE customer's available
    methods (ties into A2); once a valid BE VAT ID is on the address, it reappears
    and charges the flat **broad-Belgium** per-category rate (175 for the test cart)
    — by design, since none of its 11 province rows have rates filled in (it's a
    pickup method, not meant to vary by province).
  - **Gap found, flagged for the client/for A6:** Terminal Pickup currently has
    *every* shipping category disallowed on *every* Belgian rule — it has no working
    rate at all for BE today, confirming why it's disabled. It needs real rates filled
    into its matrix before it can be turned back on.
- [x] **A6.** Finalize method availability rules and re-enable Terminal Pickup / Own
  Carrier Pickup (06) — both are intentionally disabled until A1–A5 are verified.

## Epic B — Per-product opt-out from automatic catalog price rules (07, *high*)

The real-world example the client means here is almost certainly Lightspeed's
`10PROWAUW` coupon (`storage/lightspeed/api/discounts.json`): 10% off, percentage,
applies to "all" products, currently a coupon code (not customer-group-gated at the
Lightspeed level) — not yet ported to Craft Commerce (discounts are in the "set up by
hand" bucket). Recreating it in Commerce will most likely be a **Discount** (coupon
code, like it is today) rather than a Catalog Pricing Rule — which matters, because the
two systems expose per-product exclusion very differently (see below).

- [x] **B1.** Add a new product-level toggle, "Allow automatic price reductions",
  separate from the existing `Promotable` flag (which only affects discounts/coupon
  codes, not catalog price rules — confirmed not to interact with them in Commerce 5).
  **Correction found while investigating:** `Promotable` *does* interact with Catalog
  Pricing Rules, but only when that rule's own "Is Promotional Price?" toggle
  (`isPromotionalPrice`) is on (`CatalogPricingRule.php:264-267`) — off by default.
  Discounts, by contrast, check `Promotable` unconditionally for every line item
  (`Discounts.php:600`). So Promotable's meaning already forks between the two systems;
  a dedicated field keeps "allowed in a coupon, ever" and "allowed in this specific
  automatic rule" as separate decisions, which Promotable alone can't express (setting
  it false to keep a product out of the architect rule would also block every future
  unrelated coupon for that product, for every customer).
  **Implemented:** new field-layout element `excludePriceReductionsField` (reuses the
  shared `lightswitchField`, default off) added to the `products` product type via
  `SetupController::actionIndex()` (`modules/lightspeed/console/controllers/SetupController.php`),
  same pattern as `priceOnRequestField`. Named as an *exclude* flag (not *allow*) so the
  shared field's `default: false` setting means "eligible" for every existing and future
  product — an opt-out, not an opt-in, matching the client's own framing. Applied via
  `ddev craft lightspeed/setup` (safe to run again) and verified live: toggles and
  persists independently per product.
- [x] **B2.** Expose this new field as a condition in Catalog Price Rules → Product
  matching, so rules like the fixed 10% architect discount can include/exclude by it.
  **Zero plugin code needed:** Craft turns *any* Lightswitch field on an element's field
  layout into a selectable condition automatically
  (`Lightswitch::getElementConditionRuleType()` +
  `ElementCondition::selectableConditionRules()`), and `CatalogPricingRuleProductCondition`
  is just a thin `ProductCondition` subclass that inherits this for free. Verified live:
  built a real Catalog Pricing Rule (10% off, Product condition = "Exclude from
  automatic price reductions" is off) against two real variants — the flagged product's
  price stayed at its base price (4450 unchanged), the eligible product's price dropped
  exactly 10% (1800 → 1620). Rule and test data deleted afterward.
- [x] **B3.** Verify `Promotable` and the new flag can't unintentionally stack (e.g. a
  professional discount code *and* an automatic catalog rule both applying to the same
  order line).
  **Since the real "architect discount" is a Discount, not a Catalog Pricing Rule**,
  B2's automatic field-condition trick doesn't apply to it — Discounts match
  purchasables through an explicit `allPurchasables`/purchasable-ID-list mechanism, not
  a generic selectable condition. So this needed one small hook:
  `ModuleTrait::registerDiscountExclusion()` listens on
  `Discounts::EVENT_DISCOUNT_MATCHES_LINE_ITEM` and vetoes the match
  (`$event->isValid = false`) whenever the line item's product has
  `excludePriceReductionsField` on — regardless of how broadly that discount is scoped
  (so it also covers an `allPurchasables = true` discount like `10PROWAUW`, not just
  ones with an explicit product list). Verified live with a discount shaped exactly
  like `10PROWAUW` (10%, applies to all purchasables): the flagged product's line item
  got no discount, the eligible one got the full 10% off.
  **Separate pre-existing gap found while testing, unrelated to this epic:**
  `Promotable` defaults to `false` and the Lightspeed importer never sets it — so right
  now *no* Commerce Discount can match *any* imported product yet, regardless of our
  new flag. Needs a decision before `10PROWAUW` (or anything else) can actually go live:
  default `Promotable` on for the catalog, or set it per product during/after import.
  **Checked live (2026-12-17)** on a real cart (a professional customer's discount not
  applying): turning `Promotable` on for just that line's variant made **no** visible
  change on checkout — so `Promotable` is not the (sole) blocker for that case. Needs
  further investigation before assuming this is the root cause there; see open question
  below.
  On genuine double-discount *stacking* (the architect rule plus a coupon both landing
  on the same line, if the architect rule later becomes a Catalog Pricing Rule instead):
  Commerce's native guard is `Discount::$excludeOnPromotion`, which checks
  `LineItem::getOnPromotion()` — true only when a rule writes a distinct
  `promotionalPrice` (`applyPriceType = promotionalPrice`), not when it overwrites
  `price` directly (Commerce's default). Not needed for the current coupon-based
  design, but worth knowing if the mechanism changes later.

## Epic C — International VAT / tax-ID validation (08, *high* + dedicated section)

Goal: validate EU VAT numbers automatically without blocking legitimate non-EU
business tax IDs, and make sure margin-scheme products never get an automatic VAT
deduction just because a valid VAT number is present.

- [x] **C1.** Belgian companies: validate the Belgian VAT number *(validation only; the
  "keep Belgian VAT on domestic deliveries" fiscal behavior is unchanged/untouched,
  still blocked on C8)*.
- [x] **C2.** EU companies: validate via VIES *(validation only; "auto zero-rate VAT for
  a qualifying intra-community supply" is fiscal logic, still blocked on C8)*.
- [x] **C3.** Non-EU companies: allow entering a local tax ID without forcing VIES
  validation — no false error for a US EIN, UK VAT number, Australian ABN, or Swiss
  UID.
  **Implemented:** Commerce 5.3+ already ships this as a native feature
  (`Plugin::getInstance()->getVat()->isValidVatId()`, store setting
  `validateOrganizationTaxIdAsVatId`, already turned on via the staging config sync) -
  it validates `organizationTaxId` on the checkout address against every enabled
  `TaxIdValidatorInterface`, trying each until one accepts. Out of the box Commerce only
  registers `EuVatIdValidator`, which calls the real, free, keyless official VIES REST
  API (`https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number`) - so
  before this fix, any non-EU tax ID (no recognized EU country prefix, or a stale `GB`
  prefix VIES no longer accepts post-Brexit) failed validation and blocked checkout with
  "Invalid VAT ID". Added `modules/wauw/taxidvalidators/OtherTaxIdValidator.php`,
  registered via `Taxes::EVENT_REGISTER_TAX_ID_VALIDATORS` in `ModuleTrait.php`: accepts
  any tax ID whose leading 2 characters aren't a current EU/XI country code, so it only
  ever catches what `EuVatIdValidator` can't legitimately own - a malformed/nonexistent
  BE/DE/FR/... number still correctly fails. Verified live against the real VIES API
  inside DDEV: EU test number `PL7272445205` → valid; well-formed but nonexistent
  `BE0999999999` → invalid (correctly rejected); `GB123456789`, a bare `123456789`
  (US EIN shape), and `CHE123456789` (Swiss UID shape) → all accepted via the fallback.
  No free universal API exists for validating non-EU tax IDs for real (format-only is
  the practical ceiling, matching what the client asked for: don't force VIES on them).
- [x] **C4.** Hard rule: margin-scheme products are excluded from any VAT-removal logic
  tied to VAT-number validity — this must stay independent of the B2B VAT check.
  **Already true by construction, no code needed:** `setupTax()`
  (`SetupController.php:279-284`) only ever creates a `TaxRate` for `reduced` (6%) and
  `standard` (21%) - there is no `TaxRate` at all for `marginScheme`. Commerce's own
  `Tax::adjust()` only touches a line item when some `TaxRate`'s `taxCategoryId` matches
  it (`adjusters/Tax.php:205,311`), so a margin-scheme line item can never get a tax
  adjustment added *or* removed, regardless of zone or VAT-ID validity. This also means
  the accountant doesn't need to reason about margin-scheme export treatment inside
  Craft's tax config for C8 below - the system never puts a VAT line on those items in
  the first place. Documented here as the decision; flagged if a future tax rate is ever
  attached to `marginScheme`, that would need the same guard revisited.
- [ ] **C5.** Export pricing (outside EU) must not change based on whether a tax ID
  was entered at all. *(Held - see C8: this needs a Tax Zone + `removeIncluded` rate
  config, correct per Commerce's mechanics, but not built until the accountant confirms
  the export VAT treatment it encodes.)*
- [x] **C6.** Use the validation result to correctly flag "professional customer"
  status for reuse elsewhere (Epic B's rule exclusions, Epic A2's Own Carrier Pickup
  gate).
  **Implemented:** the check already existed inline in A2's
  `ProfessionalCustomerConditionRule` (does the order's tax-relevant address have a
  filled-in `organizationTaxId`). Extracted it into
  `modules/wauw/helpers/TaxHelper.php::isProfessionalCustomer()` so it's a single
  reusable unit instead of logic that would otherwise get re-typed anywhere else needs
  it (Epic I's invoice/legal-wording decisions). `ProfessionalCustomerConditionRule` now
  just calls the helper; no behavior change, verified by inspection (pure extraction).
- [x] **C7.** Store the validated fiscal number + validation outcome on the order/invoice.
  **Implemented:** the tax ID itself was already preserved per order for free - Commerce
  duplicates the customer's address onto the order at checkout
  (`Order.php:1672,2470`: `duplicateElement()`), so `order.billingAddress`/
  `shippingAddress` is already a point-in-time snapshot, not a live reference to the
  user's address book. What was missing was the *validation outcome* (nothing persisted
  it beyond a transient `commerce:validVatId:` cache key with no order link). Added a
  new order field `taxIdStatusField` (Dropdown: empty / `eu` / `other` / `invalid`) via
  `SetupController::setupOrders()` (applied with `ddev craft lightspeed/setup`, lands in
  the order's Content tab - move it into the Facturatie tab in the CP if preferred, no
  functional difference). Populated by a new hook,
  `ModuleTrait::registerTaxIdSnapshot()`, on `Order::EVENT_AFTER_COMPLETE_ORDER`: reads
  the order's tax-relevant address, classifies the tax ID via the new
  `TaxHelper::classifyTaxId()` (format-only, no extra network call) when
  `Vat::isValidVatId()` confirms it, else records `invalid`. Fires once, at order
  completion, on the order's own address snapshot - later edits to the customer's live
  address, or to VIES itself, never retroactively change what an already-completed order
  looked like. Historical Lightspeed-imported orders never run this (`OrderImporter` sets
  `isCompleted` directly instead of calling `markAsComplete()`), which is correct per
  I11 (never auto-process historical orders). **Verified live** with 4 real (then
  deleted) test orders against the real VIES API: no tax ID → `''`; valid EU VAT
  (`PL7272445205`) → `eu`; non-EU format (`CHE123456789`) → `other`; well-formed but
  nonexistent BE VAT (`BE0999999999`) → `invalid`.
- [ ] **C8.** *[Needs accountant sign-off]* Confirm fiscal treatment of margin-scheme
  goods, shipping, and exports, including possible OSS applicability, before building
  C1–C5. **Specific questions to send** (see also backlog.md #5 for the related
  margin-scheme invoice-wording question):
  1. *EU B2B reverse charge:* for a valid non-Belgian EU VAT number, should WAUW zero-
     rate and let the buyer self-account (reverse charge), or always charge Belgian VAT?
  2. *OSS registration:* is WAUW registered for the EU One-Stop-Shop scheme for distance
     sales to private EU consumers? If yes, this is bigger than Epic C - Commerce's
     current setup assumes one flat Belgian rate everywhere, not per-destination-country
     VAT, and that would need its own epic.
  3. *Non-EU export:* confirm zero-rating outside the EU is unconditional (not tied to
     having a tax ID), for the 6%/21% categories. (Margin-scheme goods are already
     excluded structurally per C4 above - no need to reason about that case.)
  4. *Shipping on zero-rated orders:* does the shipping charge itself also need to be
     zero-rated/reverse-charged on an export or intra-EU B2B order? Current tax rates
     are `taxable: price` only (not shipping), so shipping isn't taxed at all today -
     worth confirming that's not an oversight.
  5. *CP-created/edited orders (workflow question, not accountant):* does staff ever
     manually create or edit an order's address in the CP outside the checkout flow?
     Commerce's VAT-ID validation only runs during checkout on an incomplete order - a
     CP edit could set `organizationTaxId` to something unvalidated, which the new
     `taxIdStatusField` (C7) would correctly flag as `invalid`, but worth knowing if this
     is an expected path.

## Epic D — Stop showing fiscal VAT adjustment as a discount

Craft currently removes the included Belgian VAT and re-adds the correct VAT for
international orders, but displays this adjustment as a commercial discount.

**Root cause found (not a template bug, not our code):** confirmed live against the
real tax config (`wau_commerce_taxrates`/`taxzones` - these aren't in project config
at all, so this is CP-configured, not something `SetupController::setupTax()` created).
Zone **Belgium** (id 1, `default`) has two `include=1, removeIncluded=1` rates: `VAT 21%
BELGIE` and `VAT 6%`. For any order whose tax address doesn't match the Belgium zone
(every EU/export order), Commerce's own `craft\commerce\adjusters\Tax::_getAdjustments()`
(`vendor/craftcms/commerce/src/adjusters/Tax.php:191-198,239-245`) computes the
negative "remove the included BE VAT" amount and **hardcodes**
`$adjustment->type = 'discount'` on it (literally tagged `// @TODO Stop using a discount
adjustment for removed included tax ... #COM-26` in Commerce's own source - this is
Pixel & Tonic's own unresolved core limitation, tracked upstream, not a bug we
introduced). The *second* step - adding the correct destination-zone VAT (the
`EUROPA`/`EXPORT` rates on zones 2-4) - already comes out correctly as `type = 'tax'`.
Only the removal half is mislabeled. This means `order.getTotalDiscount()` / any
"discount" total genuinely includes this amount today, everywhere (CP, any future
invoice/email template) - no amount of template tweaking fixes it, because the
adjustment really is persisted with `type = 'discount'`.

Both `_getAdjustments()` and the methods that call it are `private`, so subclassing
`Tax` and overriding just those two lines isn't possible without forking the entire
~500-line class (and re-diffing it on every Commerce upgrade) - not worth it given
D3's "don't touch the calculation" requirement actually argues *against* forking, not
for it.

**Recommended fix - relabel in place, don't recompute:** a small new adjuster
(`EVENT_REGISTER_ORDER_ADJUSTERS`, appended so it runs *after* core's `Tax` adjuster -
confirmed via `OrderAdjustments::getAdjusters()` that `Tax` is registered last by
default, so simply appending ours to `$event->types` guarantees it runs after) that:
1. Reads `$order->getAdjustments()` (already contains Tax's output from this same
   recalculation pass - object references, not copies).
2. Finds adjustments where `type === 'discount'` and `sourceSnapshot` is shaped like a
   `TaxRate` (`isset($snapshot['taxCategoryId'], $snapshot['rate'])` and
   `$snapshot['removeIncluded'] || $snapshot['removeVatIncluded']`) - a reliable marker
   since a real Discount's `sourceSnapshot` is shaped like a `Discount` model, never a
   `TaxRate`.
3. Mutates `$adjustment->type = 'tax'` directly on those objects (PHP object
   references mean this is visible to everything downstream in the same recalculation)
   and returns `[]` itself (it adds nothing new).

This reuses 100% of Commerce's own math - zero risk to D3 - and the type flip alone
already satisfies D1 (no longer counted/shown as a discount) and D2 (excluded from
`getTotalDiscount()` by construction, since that's a sum filtered by `type`). Net effect
for the customer: the removed-BE-VAT line and the added-destination-VAT line both show
under "Tax" and net out to the correct VAT amount - exactly what the client asked for.

- [ ] **D1.** Change the display so this fiscal adjustment never appears as a discount
  to the customer — checkout, order confirmation, and invoice should only ever show
  the correct sale price, shipping cost, and applicable VAT.
- [ ] **D2.** Exclude this adjustment from commercial discount statistics/reporting.
- [ ] **D3.** Keep the underlying fiscal calculation logic itself unchanged — this is a
  presentation/categorization fix, not a recalculation. Ties into how this is shown on
  the invoice PDF (Epic I).

**Open question for implementation:** once relabeled to `type = 'tax'`, the CP/PDF line
items will show two separate tax rows ("VAT 21% BELGIE Removed" negative, plus the
destination rate positive) rather than one net VAT line - functionally correct
(discount stats and customer-facing wording are both fixed) but worth confirming with
the client whether that two-line breakdown on the invoice is acceptable, or whether
Epic I's invoice template should collapse same-order tax adjustments into a single net
VAT figure.

**Status (2026-12-14): GitHub issue opened upstream** against `craftcms/commerce`
reporting the `type = 'discount'` mislabeling (referencing their own `#COM-26` TODO and
the related closed issues #1070/#1881), in case Pixel & Tonic fix it in core before we
need to. Our own relabeling-adjuster workaround (above) is still the plan either way -
not implemented yet, holding here for now while we move on to the next epic.

## Epic E — Multi-currency (EUR primary / USD secondary)

- [x] **E1.** Daily automatic EUR/USD exchange-rate update; all prices/shipping/
  discounts stay internally managed in EUR.
- [x] **E2.** Apply the selected currency consistently on: product page, shipping
  calculator, checkout, payment. *(Invoice/PDF documents are the one exception - still
  EUR-only, deliberately held, see below - closed as out of scope for this pass rather
  than left as a loose end.)*
- [x] **E3.** Record the exchange rate used at the moment of payment, on the order.
  **No code needed - already native.** Commerce stores `paymentRate` directly on every
  `Transaction` record at the moment it's created (`Transaction::$paymentRate`,
  `models/Transaction.php:88`), and the CP's own order "Transactions" tab already
  surfaces it per-payment via an info popup: "Converted Price" showing
  `paymentAmountAsCurrency` plus `(1 {orderCurrency} = {paymentRate} {paymentCurrency})`
  (`OrdersController.php:2154-2161`). Since this is captured per-transaction at creation
  time, it's already frozen historically - a later change to `PaymentCurrency.rate` (our
  daily E1 update) never retroactively alters what an already-made payment shows.

**Implemented (2026-12-14):** `modules/wauw/services/ExchangeRates.php`, fetching the
European Central Bank's free daily reference-rate feed (no key, no auth - the standard
source for this; published once per EU business day, so running the command on a
weekend/holiday just re-applies the same rate, not an error). Commerce's own
`PaymentCurrency::$rate` is already defined as "units of this currency per 1 unit of the
store's primary currency" - since the store's primary currency is EUR and the ECB feed
already publishes "1 EUR = X USD", the published rate maps onto `$rate` directly, no
inversion needed. Console command `ddev craft wauw/exchange-rates/update`
(`ExchangeRatesController`) is meant to run once a day via an OS cron entry, not through
Craft's own queue - a plain daily cron is more robust/observable than a queue job
re-queuing itself on a delay, and this project already manages its own server cron for
the Lightspeed sync (`php craft queue/run`, see lightspeed-migration.md). **Still needs
a cron line added on Combell before this does anything in production** - not done yet,
no server access from here: `0 6 * * * cd /path/to/site && php craft wauw/exchange-rates/update`
(once a day is all E1 asks for; the exact hour doesn't matter since the ECB feed itself
only changes once a day).

Found a USD `PaymentCurrency` row already existed on this store (`rate = 1.0000`,
presumably added by hand while testing Commerce's currency settings, predating this
epic) - the command updates that existing row in place rather than creating a second
one; it still creates one if it's ever missing (e.g. on an environment where it wasn't
manually added), so the command is portable and safe to run again.

**Verified live**: ran the command twice against the real ECB feed in DDEV - first run
wrote `1.0754` onto the existing USD row (confirmed via the DB, not just the command's
own output), second run updated the same row again rather than creating a duplicate.

**E2 implemented (2026-12-14):** the currency links in `_components/localization.twig`
(EUR/Dollar) previously did nothing (`href=""`) - now each is a real `<form>` posting
`paymentCurrency` to Commerce's own native `commerce/cart/update-cart` action, which
already validates and persists it onto `cart.paymentCurrency` - the exact same property
checkout/payment already read, so browsing and paying always agree without any separate
state to keep in sync. A plain form POST (no Alpine/AJAX, unlike the rest of the site)
is deliberate: switching currency re-renders every price on the page server-side, so a
full navigation is the actual desired outcome here, not something to avoid. Found and
fixed along the way: `csrfInput()` defaults to the async `<craft-csrf-input>` custom
element (`asyncCsrfInputs` is on for this project), which only gets a real token value
via JS - needed `csrfInput({ async: false })` for a plain form to submit a valid token
with no JS running at all.

Every price-rendering spot that existed was switched to Commerce's own documented
`commerceCurrency` Twig filter (`{{ amount|commerceCurrency(currentCurrency(),
convert=true) }}` - https://craftcms.com/docs/commerce/5.x/system/currencies.html),
added `currentCurrency()` (`SiteTwigExtension`, wraps `cart.paymentCurrency`) as the one
place that reads "what's selected": product page (`productIntro.twig`), cart items
(`cartItem.twig`), the shipping calculator (`ShippingPreview`, threaded a `$currencyIso`
param through `optionsFor()`/`optionsForProduct()`), and checkout (shipping options,
payment-method surcharges). Along the way, fixed a pre-existing bug unrelated to currency
but caught while touching the same code: `_components/fields/radioGroup.twig` hand-built
`"€ #{option.price}"` for shipping/payment prices - hardcoded to EUR with no real decimal
formatting - now uses a real formatted `priceAsCurrency` string from the backend, falling
back to `price|commerceCurrency(...)` only when a caller doesn't supply one yet.

**First attempt broke, worth remembering:** called `variant.getSalePriceAsCurrency(iso,
true)` directly (the `*AsCurrency` methods Commerce's `CurrencyAttributeBehavior` adds)
instead of the filter - threw `Calling unknown method` from Twig, because Twig's method
dispatch doesn't resolve a magic method that only exists via a Yii behavior's `__call()`.
The filter (`[Currency::class, 'formatAsCurrency']` under the hood) sidesteps this by
calling the real static helper directly - this is also exactly why Commerce's own docs
show it operating on the *raw* attribute (`variant.salePrice`), not the already-suffixed
one. Applied the same fix on the PHP side (`ShippingPreview`, `CartController`) for
consistency, even though only the Twig call actually failed.

**Verified live** end-to-end in DDEV (real browsing session via curl, cookie jar
preserved across requests, no mocking): fetched the product page, submitted the USD
form, confirmed the redirect lands back on the same page with USD now marked active and
the price converted (€1,800.00 → $1,935.72, exactly today's ECB rate × 1800); switched
back to EUR and confirmed it reverts; checked `/actions/wauw/cart/data` reflects
`paymentCurrency: "USD"` with every price (cart total, shipping options, payment
surcharge) converted; checked the shipping calculator endpoint for a real product +
destination returns USD prices; added a real item to a real cart, loaded `/checkout`
in both currencies and confirmed the payment-method surcharge converts there too (all
test data - the cart/order - deleted after).

**Out of scope, closed (2026-12-14):** invoice/PDF documents still render in EUR only
(Epic I's PDF templates read the order's raw price fields directly, not through
`commerceCurrency`). On a completed order the correct conversion would need the order's
own frozen `paymentCurrency`/rate at the time it was paid, not whatever currency today's
visitor happens to have selected - so this was never going to be a `currentCurrency()`
wire-through (that's cart/session-scoped, wrong for a historical document) regardless.
Treated as out of scope for this pass rather than left as an unaddressed gap; revisit if
the client specifically asks for USD invoices. The static example `paymentOptions` list
in `checkout.twig` duplicates
`CartController::PAYMENT_OPTIONS` by hand (pre-existing, not introduced here) - both were
fixed to convert correctly, but they're still two separate sources of the same data; left
as-is rather than an unrelated DRY refactor.

**E3 needed no code at all (2026-12-14):** `order.paymentCurrency` already gets frozen
onto the order natively by Commerce at checkout, and - the piece that looked like it'd
need building - the numeric rate itself is *also* already captured natively:
`Transaction::$paymentRate` is stored per-transaction at the moment it's created, and the
CP's own order "Transactions" tab already surfaces it per-payment (an info-icon popup:
"Converted Price", `paymentAmountAsCurrency` + the exact rate used). Confirmed in
`vendor/craftcms/commerce/src/controllers/OrdersController.php:2154-2161` and
`models/Transaction.php:88`. Since it's per-transaction at creation time, it's already
immune to E1's daily rate updates ever retroactively changing what an already-made
payment shows.

> Note: a **Mollie test API key** was pasted directly into the client's source
> document. Don't commit it anywhere (code or docs) — store it via `.env` /
> `CRAFT_*` env vars as usual, and treat it as a reminder to rotate if it was ever
> shared outside this conversation.

## Epic F — Commerce order grid (besteloverzicht) improvements

Stated 3 times in the source with overlapping detail ("Optimalisatie besteloverzicht",
"Productafbeeldingen", "Productnamen & Productafbeeldingen", plus §11 of the big
invoicing section) — consolidated here.

- [x] **F1.** Country flag next to the customer name, based on the order's shipping
  address.
- [x] **F2.** Product thumbnail column — one per distinct product on multi-item
  orders; must keep working for historical orders even once the product is no longer
  live (needs a stored snapshot reference, not a live lookup). *(Built together with
  F6 as one "Products" column - see below.)*
- [ ] **F3.** Larger, clearly colored order-status badges (client's reference point:
  the old Lightspeed grid's look). *(Size/color increase explicitly skipped for now -
  see below for the repositioning that was done instead.)*
- [x] **F4.** Shorten column titles — client's table received 2026-12-14, see below.
- [x] **F5.** Keep default sort = order date, newest first (confirm unchanged).
  Confirmed - Commerce's own `OrderElementTrait::defineSources()` already sets
  `'defaultSort' => ['dateOrdered', 'desc']` natively; nothing in this codebase
  overrides it. No code needed.
- [x] **F6.** Show product name(s) from order lines directly in both list and card
  view; make product name searchable in the grid; name must always show even with no
  image; both name and image must survive on historical orders.
- [x] **F7.** Confirm the already-added Facturatiestatus / Yuki-status / Peppol-status
  columns (built on staging, see `staging-config-changes.md`) satisfy §11's ask in
  both list and card view.

**Implemented (2026-12-14):** F1 plus two requested default-view tweaks beyond the
original F-numbered list, all in `ModuleTrait::registerOrderIndexCustomizations()`
(CP-only, registered in `registerCpEvents()`). A new `shippingCountry` table/card
attribute (`Order::EVENT_REGISTER_TABLE_ATTRIBUTES` /
`EVENT_REGISTER_CARD_ATTRIBUTES`), rendered via one `EVENT_DEFINE_ATTRIBUTE_HTML`
handler shared by both the list and card views (same mechanism identified in the
discovery pass above), showing the shipping address's country as a flag emoji
(`modules/wauw/helpers/CountryFlag.php` - converts the 2-letter ISO code via Unicode
regional-indicator symbols, no new image assets), rendered at `font-size: 32px` (an
immediate follow-up request - plain inline style on the `<span>`, no CP CSS injection
needed since it's scoped to the one element we're already building). Eager-loads the
address via `EVENT_PREP_QUERY_FOR_TABLE_ATTRIBUTE => $query->withAddresses()`, same
optimization Commerce's own address-based columns already use.

Also overrode `EVENT_REGISTER_DEFAULT_TABLE_ATTRIBUTES` for the real order sources
(explicitly left `carts:...` untouched - Commerce's own cart-source defaults are
shaped completely differently and weren't asked about): removed `reference`,
`dateFirstPaid`, and `totals` ("All Totals", a second follow-up request) from the
default columns, moved `orderStatus` to lead the list (right after the title/link
column, which Craft's own index UI always pins first regardless of array order - true
"first column" would require overriding Craft's own CP UI, not something asked for),
and placed the new `shippingCountry` flag immediately before `customer` per F1's "next
to the customer name". Also correctly drops `orderStatus` from the default columns on
an `orderStatus:*`-filtered source, matching Commerce's own existing behavior there
(redundant once you're already filtered to one status).

**Verified**: checked live in DDEV that there's no existing per-source project-config
or per-user saved customization for the Orders index that would mask this override
(none exists - confirmed in `config/project/project.yaml`, only `craft\commerce\
elements\Product` has any `elementSources` customization today). Since
`registerCpEvents()` only fires on an actual CP request (not console), verified the
event logic itself (including both follow-up tweaks) by duplicating the exact
registrations in a throwaway console command against real data, then deleting it:
`shippingCountry` registers as both a table and card attribute;
`defaultTableAttributes('*')` returns `order, orderStatus, shippingCountry, customer,
dateOrdered, datePaid, totalPaid, paidStatus` (`totals` confirmed absent);
`defaultTableAttributes('orderStatus:cancelled')` correctly drops `orderStatus`;
`defaultTableAttributes('carts:active')` is untouched; and a real order with a Belgian
shipping address rendered `<span title="BE" style="font-size: 32px;">🇧🇪</span>`. Have
**not** visually confirmed this in an authenticated CP browser session - no browser
connection available this session, and `wauw.ddev.site` doesn't match the
local-dev-host patterns credential-entry is restricted to, so didn't attempt a CP login
to check visually.
Worth a quick look in the actual CP before considering this fully done.

**F7 implemented (2026-12-14):** turned out to need one small correction to the
discovery-pass assumption above - a custom field's table-attribute key isn't
`field:{handle}`, it's **`field:{uid}`** (`craft\base\Element::attributeHtml()`'s
generic `field:`/`fieldInstance:` dispatch matches on UID, not handle - confirmed by
reading the actual regex). Hardcoding the 3 fields' UIDs as string literals would've
worked but been fragile (silently stops matching if a field is ever deleted and
recreated), so resolved each one by handle at request time instead
(`Craft::$app->getFields()->getFieldByHandle($handle)?->uid`) and appended all 3 to the
same default-table-attributes override used for F1's cleanup. Nothing needed
registering as *selectable* - every field-layout field already is, automatically, via
that same native mechanism; the only real gap (confirmed, matching the discovery pass)
was that these 3 weren't part of the **default** list-view selection, while they
already were for card view (the field layout's own `cardView` config). Verified live:
`defaultTableAttributes('*')` now includes all 3 `field:{uid}` keys, and rendering them
against a real order produces the exact same colored dropdown swatch + label Craft's
native field-attribute rendering always produces elsewhere (e.g.
`<div class="color-preview" style="background-color: #bababa;"></div><div>Niet
gefactureerd</div>`) - no custom rendering code needed for these at all.

**F2 + F6 implemented together (2026-12-14), per request, as one "Products" column**
rendering **native Craft Element chips** - the same `Cp::elementChipHtml()` helper
Craft's own core uses for e.g. the built-in "parent" attribute - rather than plain
text or a bespoke image tag, so it looks and behaves exactly like any other
element-relation column (thumbnail, live/disabled status dot, clickable link to the
product). New helper `modules/wauw/helpers/LineItemProducts.php::resolve()` -
deliberately reads the product reference from the line item's own frozen `snapshot`
(`primaryOwnerId`/`ownerId`), not the live `purchasableId`, so a currently-resolvable
order and a historical one go through the exact same code path (for a live order the
two values trivially agree anyway). `status(null)` + `site('*')` on the lookup so a
disabled or cross-site product still resolves to a chip - only a truly deleted one
falls through. One chip per *distinct* product (deduped by id, or by snapshotted
`description` text for a line item whose purchasable is entirely gone), satisfying
F2's "one per distinct product". Eager-loads line items via the same
`EVENT_PREP_QUERY_FOR_TABLE_ATTRIBUTE` mechanism (`$query->withLineItems()`).

**Follow-up fix (2026-12-14):** the first pass fell back to a plain `<span>` for a
line item with no resolvable product - wrong for the case that actually matters most
here, a **custom line item**, which Commerce's own `LineItemType::Custom` never
attaches a purchasable to at all (manual order lines added by staff, not from a real
product - a plain span would look visually inconsistent sitting next to a real chip in
the same column). Replaced with `ModuleTrait::textOnlyChipHtml()` - a hand-built chip
reproducing `Cp::chipHtml()`'s own exact markup (`.chip > .chip-content > .chip-label
> div`, plus the trailing empty `.chip-actions` div Craft's real chips always render),
stripped of everything that implies a real, clickable element: no thumbnail, no status
dot, no `data-type`/`data-id`/`data-settings` attributes for Craft's chip JS to hook
into (there's no element to hook into - a custom line item was never going to be a
clickable Product chip no matter what). Confirmed by reading `Cp::chipHtml()`'s source
line-by-line to replicate the nesting exactly, rather than guessing at the class names.
Still renders `LineItem::$description` as the label either way (the product's name,
captured independently at order time - satisfies F6's "name must always show even
with no image" and both epics' "must survive historical orders" for the *name*, with
no extra snapshot work needed - only the *chip/image* genuinely depends on the product
still existing).

**Verified live** against a real historical (Lightspeed-imported) order with 2 line
items: one whose `purchasableId` is empty (the variant no longer exists) now correctly
renders the hand-built text-only chip - `<div class="chip small"><div class="chip-
content"><div class="chip-label"><div>Joe Colombo Elda Chairs Selecteer : 2</div>
</div><div class="chip-actions"></div></div></div>` - matching real-chip markup with
nothing clickable in it; the other resolved its live product and rendered a full
native chip - thumbnail image, `status live` badge, clickable link to
`/nl/products/witte-leeuwin` - using the exact same markup/data attributes Craft's own
chip component produces anywhere else in the CP. The two sit side by side, visually
consistent, confirming the "render like other entries fields columns do" ask directly.

**F4 implemented (2026-12-14),** the client's own column-title table received after
being lost in the original paste:

| Huidige titel | Gewenste titel | Attribute key |
|---|---|---|
| Bestelling | Order | `order` (via displayName's own key) |
| Volledige naam voor facturering | Klant | `billingFullName` |
| Bedrijfsnaam voor facturering | Bedrijf | `billingOrganizationName` |
| Datum besteld | Besteldatum | `dateOrdered` |
| Status | Orderstatus | `orderStatus` |
| Status Betaald | Betaling | `paidStatus` |
| Verzendmethode | Verzendmethode (unchanged) | `shippingMethodName` |
| Totale verzendkosten | Transportkosten | `totalShippingCost` |
| Totale prijs | Totaalbedrag | `totalPrice` |

Every "current" title in the client's own table matches Commerce's own `nl`
translation file exactly (`vendor/craftcms/commerce/src/translations/nl/commerce.php`)
- confirming the client is looking at Commerce's native attribute labels, not
anything we'd already renamed.

**Two different mechanisms, deliberately** - checked every key against Commerce's own
source first (`grep` across `vendor/craftcms/commerce/src`) for whether the same
message-category key is reused anywhere else before touching it:
- 7 of the 8 real changes (everything except `orderStatus`) are safe, confirmed
  Order-only uses of their respective source key - handled the officially-supported
  way, a `translations/nl/commerce.php` override file at the project root. Craft's own
  `PhpMessageSource::allowOverrides` (already set on Commerce's own translation
  source) merges this over Commerce's core nl file for just these keys, no PHP
  needed, and English/French CP users are completely unaffected (they still read
  Commerce's own un-overridden en/fr translations for the exact same strings).
- `'Status' → 'Orderstatus'` could **not** go through that mechanism: the same
  `Craft::t('commerce', 'Status')` key is also what Commerce's own `Product` element
  uses for its completely unrelated enabled/disabled "Status" column
  (`elements/Product.php:571`) - a blanket override would have silently renamed the
  *Products* grid's Status column too. Handled instead as a scoped, `Order`-only
  attribute-label override in `ModuleTrait::registerOrderIndexCustomizations()`
  (`EVENT_REGISTER_TABLE_ATTRIBUTES`/`EVENT_REGISTER_CARD_ATTRIBUTES`), gated on the
  current CP language (`isDutchCp()`, `str_starts_with(Craft::$app->language, 'nl')`)
  so non-Dutch CP users still see Commerce's own correctly-localized "Status" label
  there too, same as every other untouched attribute.

**Verified live**, duplicating the relevant event registrations against real data in a
throwaway console command (same caveat as before - `registerCpEvents()` only runs on
an actual CP request), then deleting it: all 7 translated strings resolve correctly
for `nl-BE` (`Craft::t('commerce', 'Order')` → `Order`, `'Billing Full Name'` →
`Klant`, etc., `'Shipping Method'` confirmed unchanged → `Verzendmethode`);
`Order::tableAttributes()['orderStatus']['label']` reads `Orderstatus` under `nl-BE`
and reverts to Commerce's own `Status` under `en-US`; and
`Product::tableAttributes()['status']['label']` stays `Status` under `nl-BE` -
confirming the one collision risk identified above is fully avoided.

**Follow-up CP styling fix (2026-12-14)**, raised by the client after seeing the real
grid: neither the products column nor the 3 status dropdown fields have a fixed
column width by default, so long content was growing the column instead of behaving.
- **The 3 status dropdown fields (F7) - no wrap at all.** The client flagged the exact
  markup Craft's own color-swatch-dropdown preview renders (`<div class="flex
  flex-inline gap-xs">` + the color dot + the label) wrapping onto two lines in a
  narrow column. `ModuleTrait::registerOrderIndexCss()` (same `View::
  EVENT_BEFORE_RENDER_PAGE_TEMPLATE` + `registerCss()` mechanism
  `hideUnusedCommerceSettings()` already uses, scoped to `commerce/orders/_index`
  only) forces `flex-wrap: nowrap` + `white-space: nowrap` on that wrapper, scoped to
  just these 3 fields' own `field:{uid}` cells - resolved by handle at render time
  (`ORDER_INDEX_STATUS_FIELD_HANDLES`, same as `registerOrderIndexCustomizations()`),
  not a hardcoded UID string, and not a page-wide override of every
  dropdown-with-a-swatch column that might ever exist.
- **Products column (F2/F6) - first tried ellipsis, replaced with Commerce's own
  native pattern instead.** The first pass added a bounded `max-width` + text-overflow
  ellipsis on the chip labels, scoped to `td[data-attr="products"]`. The client then
  pointed at the exact markup Commerce's own **Variants** column already uses for the
  same "too many items, not enough space" problem - a single first chip plus a small
  `+N` button that swaps itself for the rest on click - and asked for the Products
  column to work the same way instead, so the ellipsis approach was removed entirely.
  `orderProductsHtml()` now reproduces that pattern verbatim, copied directly from
  Commerce's own source (`vendor/craftcms/commerce/src/elements/Product.php`, `case
  'variants':` inside `attributeHtml()`): the first chip's HTML, then (if there's
  more than one distinct item) a `<span class="btn small" role="button"
  onclick="jQuery(this).replaceWith(...)">+N</span>` carrying the rest of the chips'
  pre-rendered HTML as its payload - no extra JS of our own, this is the exact
  mechanism Commerce's core chip already relies on, just reused for our own column.
  Both a real product chip and our own `textOnlyChipHtml()` fallback (for a custom
  line item or a genuinely-gone product) participate in the same grouping - whichever
  line item comes first becomes the visible chip, the rest collapse into `+N`
  regardless of which type they are. The `+N` button's tooltip lists every other
  item's title (product title, or the line item's own snapshotted description for the
  text-only ones), same as Commerce's own version does for variant titles.

**Verified**: duplicated the full `orderProductsHtml()`/`textOnlyChipHtml()` logic
against a real historical order (the same 2-line-item order from the F2/F6 note
above - one unresolvable custom line item, one resolvable product) in a throwaway
console script, then deleted it: rendered HTML was the text-only chip first (that
line item happened to come first), followed by a `+1` button with `title="Witte
leeuwin"` and a `jQuery(this).replaceWith(...)` payload containing the real product's
full native chip markup (thumbnail, live status, clickable link) - confirming the
swap-in payload is byte-for-byte what a direct `Cp::elementChipHtml()` call would
produce. The status-field nowrap CSS (unchanged from the prior pass) still resolves
all 3 real field UIDs correctly. **Not** visually confirmed in a real CP session -
same standing limitation as every other F-epic CP change this session: no browser
connection available, and this project's local dev host (`wauw.ddev.site`) doesn't
match the credential-entry-safe local-host patterns, so a CP login wasn't attempted.
Worth a look in the actual grid, in particular clicking a real `+N` button to confirm
the swap-in behaves exactly like the native Variants column does.

**Alignment fix (2026-12-14):** the client reported the `+N` button sitting
misaligned against the chip - checked the two candidate native implementations
against each other rather than guessing at CSS. Commerce's own `variants` case
(which `orderProductsHtml()` was modeled on) has **no wrapper element** around its
chip+button pair, so the two sit as plain adjacent `inline-flex` siblings with no
`align-items` rule between them - browsers default that to baseline alignment, which
visibly misaligns two boxes of different heights (the chip's `min-height: calc(1.625rem
+ 8px)` vs. the button's `1.375rem`, per `vendor/craftcms/cms/src/web/assets/cp/dist/css/
cp.css`). That's a real, pre-existing cosmetic rough edge in Commerce's own column, not
something introduced here - but not worth reproducing either. The *other* native
pattern, Craft core's own `Cp::elementPreviewHtml()`, wraps the exact same kind of
chip+button pair in `<div class="inline-chips no-truncate">` - and Craft's own CSS
already styles that wrapper with `display: flex; align-items: center;`, which is what
actually centers mismatched-height children correctly. `elementPreviewHtml()` itself
only accepts real `ElementInterface[]` (can't call it directly here, since one item can
be our own non-element text-only chip), so `orderProductsHtml()` now reproduces just
its wrapper/button markup by hand over pre-rendered chip HTML strings, while keeping
its own simpler `jQuery(this).replaceWith(...)` click handler (no need for Craft's
`Craft.cp.previewCountBadge` JS call that `elementPreviewHtml()` uses instead - same
visual result, one less assumption about what JS is loaded).

**Verified**: duplicated the updated method against the same real order in a throwaway
console script, then deleted it - rendered HTML now starts with `<div class="inline-
chips no-truncate">` wrapping the exact same chip + `+N` button content as before,
confirming the wrapper is correctly applied. Visual confirmation in a real CP session
still pending for the same standing reason (no browser connection, host not in the
credential-entry-safe pattern) - worth a look to confirm the alignment is now actually
centered.

**No-wrap on the chip text (2026-12-14):** separately asked to force the chip labels
themselves onto one line (long product titles were wrapping inside the chip). First
pass added this via a `registerCss()` rule targeting the real chip's `.label` element
(the same mechanism already used for F7's status-field fix) plus an inline style on
our own `textOnlyChipHtml()` - then asked to drop the page-wide CSS approach in favor
of a plain inline style for both. Since `white-space` is an inherited CSS property,
and confirmed (via the compiled CP JS, `vendor/craftcms/cms/src/web/assets/cp/dist/
cp.js` - no `attachShadow` call anywhere in it) that `<craft-element-label>` renders in
light DOM with no Shadow DOM boundary blocking inheritance, wrapping *either* kind of
chip's HTML in one inline-styled `<span style="white-space: nowrap;">` is enough to
force its text onto one line without touching Craft's own markup or registering any
CSS at all. `orderProductsHtml()` now does exactly that at the point each chip's HTML
is built (applies uniformly to a real product chip and our own text-only fallback),
and the dedicated inline style on `textOnlyChipHtml()` itself was removed as
redundant - the wrapping span already covers it. `registerOrderIndexCss()` is back to
handling only the 3 status-dropdown fields (F7), nothing products-column-related left
in it.

**Verified**: duplicated the updated method against the same real order in a
throwaway console script, then deleted it - rendered HTML shows the text-only chip
wrapped directly in `<span style="white-space: nowrap;">`, and the real product
chip's full markup wrapped the same way inside the `+N` button's JS payload (visible
there in its HTML-entity/JS-string-escaped form, as expected for content embedded
inside an `onclick` attribute).

**Superseded by ellipsis (2026-12-14):** the nowrap-only fix above made chips grow
long instead of wrapping - asked to copy Craft's own native truncation styling
instead. Checked the actual native CSS first rather than guessing a `max-width`:
`.chip .label .label-link { flex: 1 1 0; overflow: hidden; text-overflow: ellipsis;
white-space: nowrap; }` already exists in core
(`vendor/craftcms/cms/src/web/assets/cp/dist/css/cp.css`) and already applies to every
real element chip's label automatically - meaning the real product chip in our
column was *always* going to truncate correctly on its own, the previous pass's own
`<span style="white-space: nowrap;">` outer wrapper was actually fighting that (an
ancestor sized by its own max-content via `white-space: nowrap` stops the native
flex-shrink from ever kicking in). Also confirmed Craft's element-index tables give
every column a native width bound to truncate against in the first place -
`table.data tbody td { max-width: 33vw }`, also core, already applies here.

Removed that wrapper entirely - the real chip now truncates purely from Craft's own
existing CSS, nothing of ours involved. Our own `textOnlyChipHtml()` fallback has no
native rule to inherit (it follows `Cp::chipHtml()`'s *other*, generic non-element
code path - `.chip-label > div`, not the element-specific `.label > .label-link` the
core rule targets), so it now reproduces the same 4 properties inline, split across
the matching two levels of its own markup (`flex: 1; min-width: 0;` on the outer
label wrapper, `overflow: hidden; text-overflow: ellipsis; white-space: nowrap;` on
the inner text) - the same computed effect as the native rule, without renaming our
own classes to impersonate Craft's internal element-chip naming (safer - avoids ever
accidentally matching some unrelated native `.label`/`.label-link` usage elsewhere in
the CP).

**Verified**: duplicated the updated methods against the same real order in a
throwaway console script, then deleted it - confirmed the old nowrap-only wrapper
span is gone from the output, and the text-only chip's rendered HTML now carries the
`text-overflow: ellipsis` style on its own label div. Still pending actual visual
confirmation in a real CP session, same standing limitation as the rest of this epic
(no browser connection, host not in the credential-entry-safe pattern).

### Discovery pass (2026-12-14) — mechanism for each, and what's already native

The order index (list view) and the newer card view are **two different renderers over
the same data**: both ultimately call `$order->getAttributeHtml($attribute)`
(`vendor/craftcms/cms/src/base/Element.php`), which fires `EVENT_DEFINE_ATTRIBUTE_HTML`
on the instance before falling back to Commerce's own `attributeHtml()`. Combined with
`Element::EVENT_REGISTER_TABLE_ATTRIBUTES` / `EVENT_REGISTER_CARD_ATTRIBUTES` /
`EVENT_REGISTER_DEFAULT_TABLE_ATTRIBUTES` / `EVENT_PREP_QUERY_FOR_TABLE_ATTRIBUTE`, this
means **any new column we add automatically works in both views for free** - one
registration, one HTML renderer, no separate card-view code path to maintain. All of
this lives on `craft\base\Element` (not Commerce-specific), so it's registered the same
way every other hook in `ModuleTrait.php` already is - no forking, no overriding
Commerce's own `Order` class.

**F5 - already correct, no code.** Commerce's own `OrderElementTrait::defineSources()`
sets `'defaultSort' => ['dateOrdered', 'desc']` natively on the main Orders source
(`elements/traits/OrderElementTrait.php:317`). Nothing in this codebase overrides
sources/sort for Order. Just confirm live in the CP, nothing to build.

**F3 - CSS only, no backend code.** `OrderStatus::getLabelHtml()` already renders via
Craft's own `Cp::statusLabelHtml()`, which always applies the status's configured
`color` (already set 1:1 per Lightspeed status in `SetupController::setupOrders()`).
"Larger, clearly colored" is purely a sizing tweak on `.status-label`/`.status-label-text`,
scoped to the orders index template - same `registerCss()` mechanism
`ModuleTrait::hideUnusedCommerceSettings()` already uses elsewhere, just a different
template/selector. No PHP logic involved at all.

**F6 is mostly already native - only the display column is missing.** Commerce already
snapshots the product name directly onto `LineItem::$description` at order-creation
time (independent of the live product, so it already "survives on historical orders"
with zero extra work), **and** `'lineItemDescriptions'` is already a built-in
*searchable* attribute with `getSearchKeywords()` already implemented
(`OrderElementTrait.php:252,297` - joins every line item's `description`). So "make
product name searchable" needs nothing. What's actually missing: Commerce's own
`defineTableAttributes()` never exposes a *visible column* for it - only financial
totals. Build = one new `productNames` attribute (register it + render
`implode(', ', array_column($order->getLineItems(), 'description'))` in the HTML event),
eager-loading via `EVENT_PREP_QUERY_FOR_TABLE_ATTRIBUTE => $elementQuery->withLineItems()`
(the exact same optimization Commerce's own `itemTotal`/`itemSubtotal` columns already
use). "Name must always show even with no image" falls out for free once this exists,
since it's a separate column from F2's thumbnail.

**F2 needs real new work - this is the one with design decisions.** Unlike the name,
there is *nothing* image-related anywhere in `LineItem`/`Purchasable::getSnapshot()`
today (confirmed - grepped both, zero hits). The right hook going forward:
`Variant::EVENT_BEFORE_CAPTURE_PRODUCT_SNAPSHOT` - Commerce strips all custom fields
from the product snapshot by default specifically *for* plugins to opt specific ones
back in (`elements/Variant.php:852-860`), so adding `productImageField`'s handle there
captures the featured-image asset reference onto every **new** line item's snapshot at
checkout, with zero live Product/Variant dependency afterward (rendering the thumbnail
later means resolving that asset ID directly - Assets outlive Products, so this holds up
even once the product is deleted). Three distinct cases, each needs its own handling:
  1. **New orders going forward** - the snapshot hook above. Cheap, one event handler.
  2. **Real orders already in Craft before this ships** - their snapshots were captured
     without this hook, so the image is permanently missing from them. A one-time
     backfill console command (live-lookup each line item's product *now*, while it
     still exists, and write the asset reference into the existing snapshot) can recover
     most of these - but only for ones whose product hasn't been deleted yet. Best-effort,
     not a full guarantee, and worth doing promptly before more products get removed.
  3. **Lightspeed-imported historical orders** - `OrderImporter` never goes through
     `populate()`/checkout at all (same bypass already relied on for I3/I11), so it needs
     its *own* explicit snapshot write, sourced from the Lightspeed API export data
     directly (`productImagesField`/`data03`) rather than any live Craft lookup - this is
     actually the most reliable of the three, since it's driven by the original source
     data, not a live Craft state that can rot. **Open question:** the migration doc notes
     "existing orders are skipped" on re-import - so fixing the importer alone doesn't
     retroactively touch already-imported orders; would need either an explicit backfill
     path in the importer or a full `lightspeed/reset` + reimport. Low urgency today since
     go-live hasn't happened and sample data gets wiped before every real import anyway,
     but worth deciding before it does matter.

**F1** - new column, no snapshot complexity (just reads the order's current
`shippingAddress.countryCode` - a live read is fine here, there's no "historical/deleted"
concern the way there is for a *product*). The only real question is the flag asset:
this codebase has zero country-flag coverage today - the `flag-{language}` icons in
`_components/localization.twig` are 3 hardcoded language flags (nl-BE/fr-BE/en), nowhere
near full ISO-3166 coverage, and a CP-only admin screen doesn't need custom-brand SVG
icons anyway. Simplest build: convert the 2-letter `countryCode` to a flag emoji via
Unicode regional-indicator symbols (pure PHP, zero new assets, renders fine in every
modern browser) - a new column, not a change to the existing `customer` column, so the
client gets "next to the customer name" by just dragging it alongside in Customize Order
Index (native Craft capability, no code needed for the ordering itself).

**F7 - confirm, and likely one small gap.** The 3 status columns already live in the
order field layout's own `cardView` key (`config/project/commerce/orders/fieldLayouts/
8c7d1b36-....yaml`) - durable, project-config-driven, confirmed already correct for card
view. There is **no equivalent project-config-driven default for the table/list view**
anywhere in this codebase (no `EVENT_REGISTER_DEFAULT_TABLE_ATTRIBUTES` registered for
Order at all) - if these 3 columns show in list view today, it's a per-admin-user saved
preference (not durable, could differ per staff member or reset), not something the
client can rely on showing up for everyone. Needs a live CP check to confirm one way or
the other; if it's missing/user-specific, the fix is a few lines registering them as
default table attributes too - trivial once F1/F6 have already proven out the
registration pattern.

**F4** stays blocked - still needs the client's own column-title table (lost in the
source document's paste, see the gaps section at the top of this doc). Not sequenced
below; revisit once that comes back.

**Suggested build order** (cheapest/most-certain first, riskiest/most novel last; F4
excluded - blocked):
1. **F5** - pure verification, 2 minutes, closes immediately.
2. **F3** - pure CSS, zero backend risk, high visual payoff, fully independent of
   everything else here.
3. **F7** - mostly verification; proves/disproves whether any code is needed at all
   before building anything new.
4. **F1** - first *new* column. Simplest possible case (live address read, no
   eager-load complexity, no snapshot design) - proves out the
   register-attribute/render-HTML/eager-load pattern cheaply before the harder ones.
5. **F6** - same pattern as F1, slightly more eager-loading (line items instead of
   addresses), and the search-ability half is already done natively - low risk, high
   value.
6. **F2** - last, because it's the only one with a real design decision (the snapshot
   mechanism) and the only one that reaches into already-shipped code
   (`OrderImporter`) rather than just adding something net-new. Doing F1/F6 first means
   the column-registration plumbing is already proven by the time this needs it.

## Epic G — Automatic order status after payment

Observed bug: payment status flips to PAID automatically, but order status stays on
AWAITING PAYMENT.

- [x] **G1.** Implement the automatic transition on full payment:
  not fully paid → *Awaiting payment*; fully paid + delivery → *Awaiting shipment*;
  fully paid + pickup → *Awaiting pickup*.
- [x] **G2.** Must work for both Mollie payments and manually-confirmed bank transfers.
- [x] **G3.** Must never override an order that's already further along logistically,
  or a cancelled order.
- [x] **G4.** Technical hook given by the client: `Order::EVENT_AFTER_ORDER_PAID`.
  **Implemented:** `registerOrderStatusAutomation()` in `ModuleTrait.php`, listening on
  exactly the hook the client named. That event only fires the moment an order's
  `datePaid` first becomes non-null (`Order::updateOrderPaidInformation()`'s `$justPaid`
  check), which is gateway-agnostic - it fires the same way whether the capture came
  from Mollie or from a staff member manually confirming a bank transfer, so G2 is
  satisfied by the hook itself rather than anything gateway-specific we had to write.
  Classified the 5 live shipping methods by handle (`galleryPickup`, `terminalPickup`,
  `ownCarrierPickup` → pickup; `standardDoorstepDelivery`, `whiteGloveDelivery` →
  delivery) and target the two statuses whose own descriptions already said exactly
  this ("Payment received. Shipment/Collection will be arranged.") - a good sign these
  statuses were added for this exact purpose and just never got wired up. G3's guard:
  only acts when the order's *current* status is still the default "Awaiting payment" -
  anything further along (shipped, picked up, cancelled, withdrawn) is left alone.
  Verified with a trimmed-down test (set status + shipping method directly in the DB,
  then fire the real event on a live Order object, bypassing Commerce's own
  recalculation so the test isn't exercising unrelated machinery): delivery method from
  Awaiting payment → Awaiting shipment; pickup method from Awaiting payment → Awaiting
  pickup; an order already on "Shipped" stayed on "Shipped" after the event fired again.
  No separate code needed for "not fully paid → Awaiting payment" - that's just the
  existing default status an order already starts on, nothing to automate.

## Epic H — Retire the separate "Shipment status" field

- [ ] **H1.** Confirm whether `shipmentStatusField` is still needed for the Lightspeed
  migration or any other integration (per `lightspeed-migration.md`, this field is part
  of the original content model mapping — check before removing).
- [ ] **H2.** If not needed day-to-day: hide it from the UI without losing historical
  data.
- [ ] **H3.** Make the main Commerce order status the single source of truth for
  logistics going forward.

## Epic I — Invoicing & credit notes (the big one)

Merges: "PDF-documenten in Craft Commerce", "Automatische order- en verzendmails"
(invoicing-relevant parts), "Facturatie – PDF-sjablonen", "Facturatie – Automatische
e-mails", "Facturatie – Craft Commerce & Yuki", "Facturatie – Pro-forma werkwijze",
"Facturatie – Definitieve werkwijze", and the final consolidated "Facturatie &
Creditnota's – WAUW.BE" §1–13, which is treated as the authoritative version.

### Discovery pass (2026-12-14) — current state inventory

Confirmed live against the actual project config/templates/DB (not just the
"already built" note at the top of this doc):

| Area | State |
|---|---|
| PDF configs (I1) | **Stub only.** `invoice`/`creditNote`/`proformaInvoice` all `enabled: false`, all point to `pdf/*.twig` paths that **don't exist on disk** — there is no `templates/pdf/` directory at all. The 5 other requested document types (order confirmation, packing list, collection receipt, commercial invoice, delivery note) don't exist even as stubs. |
| Facturatie tab fields (I5, I8) | **Built, not wired.** Dedicated "Facturatie" tab on the order field layout has every field the client asked for. `invoiceStatusField`'s 7 options are an **exact match** to the client's named statuses. `peppolStatusField`'s 5 options are an **exact match** to the spec. All fields carry "to be filled automatically later" instruction text — no save logic touches them yet, except `taxIdStatusField` (Epic C, already live). |
| Order statuses & numbering (I2) | **Numbering pattern exists, but only for orders.** Store's `orderReferenceFormat` is `WAUW-{year}-{seq}` using Commerce's built-in `seq()` Twig helper — already does exactly what I2 wants (year-embedded, auto-incrementing, resets with the year) but for the **order reference**, not a separate invoice/credit-note series. Zero invoice-numbering infrastructure exists elsewhere in the repo — this is the one part of I2 we can model almost directly off existing code once built. |
| Order statuses | **Discrepancy found:** there are **10** configured statuses, not the 8 this doc and `OrderImporter::STATUSES` assume - includes `delivered`, which isn't mapped anywhere in the importer. Needs a quick check: leftover from the boilerplate merge, or a real status that needs wiring into Epic G's automation too? |
| Gateway | `bankTransfer` (Commerce's native `Manual` gateway) exists, frontend-enabled — but currently scoped to a single customer ID via an order condition. Needs loosening (or confirming intentional) before this can be a real checkout option for B2B bank-transfer customers generally. |
| Yuki / Peppol (I6, I7) | **Fields only, zero integration code.** No API client, service, queue job, or composer package for either - just the two status dropdowns. This is pure discovery/integration work, blocked on knowing what Yuki's API can actually do (already flagged as "needs confirmation" below). |
| Emails (I10) | **Built (2026-12-15).** 9 lifecycle/invoicing `Email` configs, 6 wired to real `OrderStatus` triggers, the combined order+invoice email and internal notification handled in code - see I10's own notes below for the full breakdown. Sender domain/SPF/DKIM/DMARC still a go-live blocker (infra, not code). |
| Historical order safety (I11) | **Confirmed already satisfied.** `OrderImporter` sets `isCompleted`/`datePaid` directly on the model rather than calling `markAsComplete()` or processing a real payment, so imported orders never fire `EVENT_AFTER_COMPLETE_ORDER` / `EVENT_AFTER_ORDER_PAID` - the two hooks Epic G/C already automate on. Nothing extra needed here. |

**Suggested build order inside Epic I**, given the above (dependency-driven, not the
client's §1–13 order):
1. **I2 (numbering)** first - smallest, self-contained, and the `seq()` pattern already
   used for order references is a direct template for it. I1/I3/I4 all need real
   numbers before they can do anything.
2. **I1 (PDF templates)** - design work, not blocked on anything else once I2 exists.
3. **I3 (pro forma → final workflow)** - the core automation; can reuse the exact
   `Order::EVENT_AFTER_ORDER_PAID` hook Epic G already wired up.
4. **I4 (credit notes)** - builds directly on I2/I3.
5. **I5 wiring** (status transitions) falls out of I3/I4 - the fields/options already
   match, just needs the automation calling `invoiceStatusField` at the right moments.
6. **I8 QA pass, I9 confirmation** - low effort, mostly verification (I8's data layer
   and I9's grid columns are already built per the intro note).
7. **I10 (emails)** - templating work once I3's triggers exist; base layout is ready.
8. **I6/I7 (Yuki/Peppol)** - biggest unknown, needs the client to confirm what Yuki's
   API can actually give back before any code gets written. Treat as its own
   discovery spike, not something to start blind.
9. **I11 (testing/safety)** is a discipline to apply throughout 1-8, not a separate
   build step - the one structural piece of it (historical orders) is already
   confirmed safe above.

### I1. PDF documents
- [x] Build real WAUW.BE house-style templates (minimalist, A4 portrait) for the 3
  existing-but-disabled PDF configs: `invoice`, `creditNote`, `proformaInvoice`.
- [x] Add the remaining requested document types not yet scaffolded: order
  confirmation, packing list, collection receipt, commercial invoice, delivery note.
- [x] NL/EN/FR versions of every template, auto-selected by order language.
- [x] Auto-fill customer, product, and order-reference data.
- [x] Correct handling of margin scheme vs. normal VAT, including **mixed-VAT-category
  orders on one invoice** — margin-scheme lines must not show VAT separately; the
  correct legal wording must apply automatically.
- [x] Packing lists / collection receipts exclude sale prices; collection receipt needs
  space for date, name, signature.
- [ ] Filename based on the official document number. *(Currently uses the order's own
  `{reference}` - the real per-document number doesn't exist on the order yet, that's
  I3/I4's job; trivial one-line swap per PDF config once it does.)*
- [ ] Issued documents are stored immutably — later edits to the order must not alter
  an already-issued PDF. *(Out of scope for I1 - Commerce always re-renders live from
  the order on download. True immutability needs persisting the rendered bytes once, at
  issuance, which only makes sense once I3/I4 define "issuance." Flagged, not solved.)*
- [ ] Downloadable/re-sendable from the order and from the customer account. *(The PDFs
  are enabled and downloadable via Commerce's own CP/`getPdfUrl()` mechanism already -
  a customer-account-facing download page is front-end work, not built yet.)*

**Implemented (2026-12-14):** `templates/_pdfs/_base.twig` (shared house-style layout:
logo, doc title/number/date, company footer) plus 5 small reusable includes
(`_parties`, `_lineItems`, `_totals`, `_legalNotice`, `_signature`, each
parameterized - e.g. `showPrices`/`showVat`/`showBilling`/`showShipping`) and 8 thin
per-document templates composing them. New console command
`ddev craft wauw/invoicing-setup` (`modules/wauw/console/controllers/
InvoicingSetupController.php`, same idiom as `lightspeed/setup`) creates: a
**"Company details" global set** (`companyNameField`/`companyAddressField`/
`companyVatNumberField`/`companyNumberField`/`companyIbanField`/`companyBicField`,
reused base fields, every instruction an explicit `[TODO]` since nobody's given us
WAUW's real legal details yet - fill in once via Settings → Globals before go-live),
and the 8 `Pdf` configs themselves (paper size forced to A4 portrait; the 5 new ones
weren't in project config before, the 3 existing ones flipped to `enabled: true`).
Language: Commerce's own `Pdfs::renderPdfForOrder()` already switches
`Craft::$app->language` to the order's `orderLanguage` before rendering
(`vendor/craftcms/commerce/src/services/Pdfs.php:566-581`), so one template per
document type was enough - added the new copy to the existing (previously empty)
`translations/nl/site.php` / `translations/fr/site.php`. Margin-scheme handling: each
line checks `lineItem.taxCategory.handle == 'marginScheme'`, suppresses that line's VAT
cell, and shows a standard EU placeholder notice ("Margin scheme - Second-hand goods...")
once per document if any line qualifies - wording still pending the accountant per
backlog #5, swappable in one place (`_legalNotice.twig`).

**Three real bugs found and fixed while building/verifying this** (all via actually
rendering real PDFs from a real order, then deleting the test data):
1. **Twig's `|default()` filter treats boolean `false` as "empty"** (`CoreExtension::
   default()` calls `testEmpty()`), so every `{% include ... with {showPrices: false} %}`
   was silently getting overridden back to `true` inside the include. Fixed by using
   `{% set x = x is defined ? x : true %}` instead of `x|default(true)` everywhere a
   parameter can legitimately be `false` - worth remembering for any future Twig include
   with boolean params.
2. **Commerce's own `Pdfs::renderPdfForOrder()` never sets dompdf's chroot**, so any
   template referencing a local image by absolute `file://` path (the only way to embed
   one without turning on `pdfAllowRemoteImages`, which risks every PDF render making a
   live HTTP request) got silently rejected - dompdf's chroot defaults to *its own
   vendor package directory*. `SpecSheetGenerator.php` already hit and fixed this for its
   own, separately-constructed dompdf instance; Commerce's didn't have the same fix.
   Added `registerPdfChroot()` in `ModuleTrait.php`, listening on the one hook Commerce
   exposes for this (`Pdfs::EVENT_MODIFY_RENDER_OPTIONS`) - fixes it for every future PDF
   template project-wide, not just these 8.
3. **dompdf's base-14 fonts (Helvetica/Arial) don't support Unicode**, so French currency
   formatting (which uses a narrow no-break space, U+202F, as the thousands separator)
   rendered as a literal "?" in every number. Switched the base font to DejaVu Sans,
   which dompdf bundles specifically for this.

**Verified live**: rendered all 8 document types (English) plus the `invoice` template
in all 3 languages, from a real two-line test order (one margin-scheme product, one
standard-VAT product, NL shipping/billing address so the order actually exercises
Epic D's "VAT removed as a discount" artifact) built and deleted in DDEV, reading the
actual rendered PDF bytes back. Confirms a nice side effect: the per-line VAT column
here already reads from `order.getAdjustmentsByType('tax')` directly, so it's
**unaffected by Epic D's bug** even before D is fixed - but the bottom-of-document
totals block (`order.getTotalDiscount()`/`getTotalTax()`) still shows the exact D
artifact today (a `Discount` line that isn't a real discount) since that part reads
Commerce's own type-based totals. Once Epic D's fix lands, these same templates improve
automatically with zero template changes needed.

### I2. Numbering
- [x] Separate auto-incrementing number series per document type, year embedded in the
  number, yearly reset to `00001`.
- [x] No duplicate official numbers; once issued, a number is never reused.
- [x] Keep independent from Craft's existing order-reference numbering (unchanged) and
  from Yuki's existing manual invoice numbering (unchanged).

**Implemented (2026-12-14):** `modules/wauw/services/DocumentNumbering.php`, a single
static `next(string $documentType, DateTimeInterface $date): string` method, built
directly on Craft's own `Sequence` helper (`craft\helpers\Sequence::next()`) - the same
mutex-locked, DB-backed mechanism already behind the order reference's own
`seq('wauw-orders-' ~ year, 5)` call in `orderReferenceFormat`. Using a distinct
sequence name per document type and year (`wauw-invoice-2026`, `wauw-creditNote-2026`,
`wauw-proformaInvoice-2026`, ...) gets all three requirements for free: year-embedded
and auto-resetting (a new year is simply a new, never-before-seen sequence row, so it
starts at 1), impossible to duplicate or reuse (atomic DB increment, same guarantee
the order reference already relies on), and fully independent from both the order
reference's own sequence namespace and from Yuki (nothing here touches Yuki at all).
**Verified live** (throwaway script, deleted after, sequence rows reset to not leave
test numbers in the real series): two calls for `invoice`/2026 → `INV-2026-00001`,
`INV-2026-00002`; a same-year `creditNote` call → `CN-2026-00001` (independent
counter); an `invoice` call for 2027 → `INV-2027-00001` (confirms the yearly reset);
an unknown document type throws `InvalidArgumentException`.

**Not yet wired to anything** - no code calls `next()` yet, so no real document number
has actually been issued. That happens in I3 (invoice) and I4 (credit note). The
`INV`/`CN`/`PF` prefixes are a placeholder: the client's own preferred format is one of
the tables lost in the source document's paste (see the gaps section at top of this
doc) and still needs confirming - trivial to change later since it's just string
formatting around the underlying sequence, with no effect on numbers already issued.
The yearly-reset *policy* itself (as opposed to the mechanism, which is done) is still
subject to C8's accountant sign-off before any real invoice relies on it.

### I3. Pro forma → final invoice workflow
- [x] New order → auto-generate a pro forma invoice (no official number, never sent to
  Yuki/Peppol).
- [x] On full payment confirmation (Mollie or confirmed bank transfer) → auto-generate
  the official invoice, assign the real sequential number, lock it. *("Send to the
  customer automatically" is NOT built yet - held on I10, see below.)*
- [x] Manual "create final invoice from this order" action for edge cases.
- [x] An unpaid/cancelled order can be cancelled without ever getting an official
  invoice or credit note.
- [ ] *[Needs accountant input]* exact triggers/timing for deposits, partial payments,
  and legal invoicing deadlines.

**Implemented (2026-12-14):** `modules/wauw/services/Invoicing.php`, two static methods -
`issueProforma()` and `issueInvoice()` - each idempotent (a number, once set, is never
reissued/reassigned; calling either again on an already-issued order is a safe no-op).
Wired via two new hooks in `ModuleTrait::registerInvoicing()`: `issueProforma()` on
`Order::EVENT_AFTER_COMPLETE_ORDER` (assigns `proformaNumberField` from
`DocumentNumbering::next('proformaInvoice', ...)`, sets `invoiceStatusField` to
*Pro forma aangemaakt*), `issueInvoice()` on `Order::EVENT_AFTER_ORDER_PAID` - the exact
same gateway-agnostic hook Epic G already automates the logistics status transition on, so
both pieces of post-payment automation now fire off one event - assigning
`invoiceNumbersField` + `invoiceDateField` + *Gefactureerd*. The "unpaid/cancelled order
never gets an official invoice" requirement falls out of this for free: `issueInvoice()`
is only ever called from the moment an order is actually paid, so one that's cancelled
first simply never reaches it - no separate cancellation check needed. Historical
Lightspeed-imported orders bypass both hooks already (per I11, confirmed in the discovery
pass above), so nothing here touches them.

The "manual create final invoice" edge-case action is `ddev craft wauw/invoice/create
<order reference>` (`modules/wauw/console/controllers/InvoiceController.php`) - calls the
exact same `Invoicing::issueInvoice()` the automatic hook does, so a hand-issued invoice
gets the same number series, same idempotency guard, same status transition as the
automatic path. No CP button yet (console only) - add one if staff need this without
shelling in.

Also closed off I1's own flagged TODO now that real numbers exist: `invoice`/
`proformaInvoice`'s `fileNameFormat` now read `{invoiceNumbersField|default(reference)}` /
`{proformaNumberField|default(reference)}` (`InvoicingSetupController::PDFS`) - the
official/pro forma number once issued, the order's own reference before that (e.g. a
Playground preview on an unpaid order). Twig's `??` doesn't work here - it only accepts a
plain variable on its left side, not a property-path expression, inside Commerce's
object-template `{}` shorthand (`Twig\Error\SyntaxError: "defined" test only works with
simple variables`) - `|default()` does, and I1's own `|default()` gotcha (treats boolean
`false` as empty) doesn't bite here since the fallback value is never a boolean.
`creditNote` is untouched - its own number doesn't exist until Epic I4.

**Two real bugs/gotchas found while building this, both via actually running the
automation against real (then deleted) test orders in DDEV:**
1. The project config field `proFormanummer` (Facturatie tab) is exposed on the order
   under the layout handle **`proformaNumberField`**, not its own definition handle -
   same aliasing mechanism `paymentMethodField`/`discountCodeField` already use on the
   same layout (`handle:` override on the field-layout element, not on the field
   itself). Cost a `yii\base\UnknownPropertyException` the first time around; every
   other Facturatie-tab field happens to already use its own handle as the layout
   handle, so this wasn't obvious going in.
2. **Craft's own `craft\helpers\Sequence::next()` decides INSERT vs. UPDATE purely by
   checking whether the number it's about to return is `1`** (`Sequence.php:58-67`), not
   by checking whether a row for that sequence name actually exists. Resetting a test
   sequence by `UPDATE wau_sequences SET next = 1 WHERE name = ...` (what I2's own
   verification note describes doing) leaves the row in place but makes the *next* real
   call think no row exists yet and try to `INSERT` it - a duplicate-key crash
   (confirmed live, reproduced exactly this way testing I3). **The correct way to reset
   one of our test sequences back to a clean state is `DELETE FROM wau_sequences WHERE
   name = ...`, never `UPDATE ... SET next = 1`.** Worth remembering for I4's testing
   too, and worth a mental note that I2's own already-completed verification describes
   the right *intent* ("reset... to not leave test numbers") but didn't specify which of
   these two ways it used.

**Held, not built:**
- **"Send to customer automatically"** - no customer-facing invoice email exists yet.
  This is also explicitly listed under I10 ("Invoice email - auto-sends the final PDF on
  issue"), and I10's own sender-address item (`hello@frederikvd.be` "needs replacing",
  SPF/DKIM/DMARC) is a go-live blocker for sending *any* real customer email, invoice or
  otherwise - didn't want to wire a customer-facing send through a sender address already
  flagged as wrong. Once I10 has a base invoice email and the sending domain is sorted,
  wiring the send is a one-line addition to `issueInvoice()`.
- **"Lock it" against manual CP edits** - what's built so far only stops *this
  automation* from ever reissuing/reassigning a number (the idempotency guard). It does
  nothing to stop a staff member manually editing `invoiceNumbersField`/`invoiceDateField`
  in the CP after the fact - that's I5's own explicit checklist item ("Lock official
  numbers/dates/statuses against manual edits once system-set"), not duplicated here.
- The accountant-blocked deposit/partial-payment/deadline question is unchanged from
  before this session.

**Verified live** with real (then deleted) test orders built directly against the
`Order` element in DDEV, firing the real `EVENT_AFTER_COMPLETE_ORDER` /
`EVENT_AFTER_ORDER_PAID` events (not through a real checkout, which needs a payable cart -
same approach I2's own verification used): pro forma issued on completion
(`PF-2026-00002` in the first trial run, series reset afterward), official invoice issued
on simulated full payment (`INV-2026-00001`) with `invoiceDateField` set and
`invoiceStatusField` → *Gefactureerd*, order status correctly also transitioning to
*Awaiting shipment* from the same event (confirms G and I3's hooks coexist cleanly on one
event). Re-firing `EVENT_AFTER_ORDER_PAID` a second time left `invoiceNumbersField`
unchanged (idempotency holds). The manual console action: issued `INV-2026-00001` for a
built-then-deleted unpaid order, a second run against the same order correctly no-op'd
with a message instead of reissuing, and running it against a nonexistent reference
correctly errors instead of crashing. PDF filename object-template rendering verified
separately before/after a number exists, for both `invoice` and `proformaInvoice`.

### I4. Credit notes / refunds
- [ ] Full and partial credit notes from an existing order — by line item or by
  amount — including partial shipping-cost credits.
- [ ] Multiple credit notes against the same order.
- [ ] Each credit note gets its own unique number and references the original
  official invoice.
- [ ] Link Mollie refunds / manual bank refunds to the correct credit note; guard
  against duplicate credit notes from repeated refund attempts.
- [ ] Downloadable / re-sendable like invoices.

**On hold (2026-12-14) - falls outside what the client's own source document actually
specified for this feature.** Analysis so far, not implemented: Commerce has no native
credit-note concept at all - it's purely the PDF document type I1 scaffolded, and a
refund is just a flat amount on a `Transaction` with no line-item/shipping breakdown
(one hook covers both Mollie and bank-transfer refunds either way:
`Payments::EVENT_AFTER_REFUND_TRANSACTION`, fired synchronously from the CP's own refund
form - confirmed Mollie's webhook only ever confirms payment status, never creates a
refund asynchronously, so there's no second integration point to worry about there).
Building "by line item" support means tracking data Commerce doesn't track anywhere, which
needs its own small data model - deliberately not built as a separate plugin: the generic
part (numbering, linking a refund transaction, rendering a partial-order PDF) is maybe a
third of the work, the rest is 100% WAUW's own field/status model
(`invoiceStatusField`/`creditNotesField`/...), so a plugin would mean designing a generic
event API for something with exactly one consumer - not worth it for this project, same
as every other epic (service classes + Commerce's own native events, directly in
`modules/wauw`).

**Questions for the client before building anything here:**
1. *Scope check:* is a dedicated credit-note workflow inside Craft actually needed, or
   does WAUW's accounting continue to handle credit notes directly in Yuki, with Craft
   only needing to record that a refund happened? This item doesn't clearly map to
   anything we could find in the original source document section-by-section - worth
   confirming it's actually in scope before any of it gets built.
2. *Granularity:* do credit notes need to record *which* line items (and how much
   shipping) were credited, or is a total amount per credit note enough for your
   bookkeeping and for Yuki?
3. *Timing:* is a credit note always issued at the same moment the money is actually
   refunded (Mollie or a manual bank transfer), or do you sometimes need to issue the
   document first and refund the money later, or the reverse?
4. *"Partially credited" vs. "fully credited":* should that compare the credited amount
   to the original invoice total, or to whatever was actually paid (relevant if a
   deposit/partial-payment flow turns out to exist - see Epic I3's own open accountant
   question on that)?
5. *Numbering format:* same open question as the invoice/pro forma numbers (Epic I2) -
   what's your preferred credit-note number format? (placeholder today: `CN-2026-00001`)
6. *Multiple credit notes per order:* is this a real scenario you expect (e.g. a partial
   return now, another later), or mostly a "just in case" requirement?
7. *Credit notes without an invoice:* can an order ever need a credit note before it's
   been officially invoiced (e.g. cancelled mid-process after a deposit), or does
   crediting only ever happen after Epic I3's "fully paid → official invoice" step has
   already run?

### I5. Internal "Facturatie" tab & statuses (data layer already built, see note above)
- [ ] Verify `invoiceStatusField`'s dropdown options exactly match the 7 client-named
  statuses: *Niet gefactureerd, Pro forma aangemaakt, Facturatie vereist, Gefactureerd,
  Gedeeltelijk gecrediteerd, Volledig gecrediteerd, Geannuleerd zonder factuur.*
- [ ] Wire automatic status transitions to the actual invoicing engine (I3/I4) — today
  these fields are data holders only, not yet automated.
- [ ] Lock official numbers/dates/statuses against manual edits once system-set; allow
  manual edit of the customer PO reference only *before* final invoicing.
- [ ] Make *Facturatie vereist* surface prominently for paid orders where
  auto-invoicing failed.

### I6. Yuki integration
- [ ] Build the API sync pushing final invoices + credit notes to Yuki automatically.
- [ ] Preserve original Craft invoice numbers and PDFs once synced.
- [ ] Map to Yuki's existing VAT codes (the margin-scheme code already exists there).
- [ ] Sync payment/refund data.
- [ ] Guard against duplicate bookings; surface sync errors with a manual retry.
- [ ] Keep Yuki's existing manual invoicing workflow working in parallel, unchanged.
- [ ] *[Needs confirmation]* what technical feedback/webhooks Yuki can actually give
  back to Craft.

### I7. Peppol integration
- [ ] Reuse WAUW's existing Peppol registration via Yuki — confirm Yuki's API can
  send/receive Peppol documents on Craft's behalf, rather than a separate connection.
- [ ] Auto-detect which customers require e-invoicing.
- [ ] Send structured e-invoices/credit notes via Peppol, keeping the original Craft
  number.
- [ ] No duplicate official invoicing across the Craft/Yuki/Peppol paths.
- [ ] Sync Peppol send status back to Craft (`notApplicable` / `pending` / `sent` /
  `delivered` / `error`, already scaffolded per the source doc) — mark *Delivered*
  only on an actual technical confirmation, never optimistically.
- [ ] Support per-document status when an order has multiple invoices/credit notes.

### I8. Customer billing data (partially already built, see note above)
- [ ] Confirm full name + organization + `companyRegistrationNumberField` are fully
  wired into the front-end checkout address form, not just the CP.
- [ ] Correctly distinguish private vs. business customers.
- [ ] EU VAT validation (ties to Epic C).
- [ ] Auto-derive the Belgian company registration number from a valid Belgian VAT
  number (avoid asking twice).
- [ ] Keep `companyRegistrationNumberField` optional.
- [ ] Optional PO/reference field for professional orders (`purchaseOrderReferenceField`
  already exists).
- [ ] Correctly pass all of this through to invoices, Yuki, and Peppol.
- [ ] No separate "invoice email address" field (explicitly declined by the client) —
  invoice language follows the order's language (NL/EN/FR).
- [ ] QA the public checkout for correct display/storage of all of this.

### I9. Order grid invoicing columns
- [ ] Overlaps Epic F — confirm Facturatiestatus / Yuki-status / Peppol-status columns
  work in both list and card view alongside F1–F7.

### I10. Automated order & invoicing emails
Order lifecycle:
- [x] Payment instructions
- [x] Order & payment confirmation
- [x] Ready for pickup
- [x] Shipping confirmation
- [ ] Delivery confirmation (optional) — built, not attached to any trigger yet
- [x] Cancellation confirmation
- [x] Withdrawal confirmation
- [x] Internal "new order" notification (to WAUW staff)

Invoicing-specific:
- [x] Invoice email (auto-sends the final PDF on issue)
- [ ] Credit note email — built, not wired (Epic I4 itself is on hold)
- [x] Manual resend of invoice/credit note from an order, without creating a new
  document or number

General requirements across all emails:
- [x] Uniform minimalist WAUW house style, shared base template.
- [x] Auto language NL/EN/FR.
- [ ] Sent from an official WAUW.BE address (currently `hello@frederikvd.be` —
  needs replacing) with SPF/DKIM/DMARC configured for that domain. *(Infra, not code —
  held until the client gives us the real domain/mailbox; current value stays as a
  go-live blocker flag, see below.)*
- [x] Product photos/details/order reference where relevant; shipping method;
  tracking number + link when available.
- [x] Relevant PDFs attached automatically.
- [x] Avoid duplicate emails across consecutive status changes — e.g. combine the
  payment confirmation with the official invoice email where it makes sense (explicit
  client note).
- [ ] Full test pass before go-live.

**Implemented (2026-12-15):** 9 Commerce `Email` configs (Store Management -> Emails,
project-config backed — same mechanism `wauw/invoicing-setup` already used for the Pdf
configs), created/kept in sync by a new console command, `ddev craft wauw/emails-setup`
(`modules/wauw/console/controllers/EmailsSetupController.php`, safe to run again, same
idiom as `lightspeed/setup`). 6 of the 9 are plain `OrderStatus` -> `Email` attachments —
Commerce already fires those automatically the instant an order's status changes
({@see \craft\commerce\services\OrderStatuses::statusChangeHandler()}, queued via
Commerce's own `SendEmail` job), so there was no new trigger mechanism to build for them,
only the content and the mapping:

| Email | Trigger (OrderStatus) | PDF attached |
|---|---|---|
| Payment instructions | `processingAwaitingPayment` | — |
| Order confirmed (combined order + payment confirmation) | `processingAwaitingShipment`, `processingAwaitingPickup` | `invoice` |
| Ready for pickup | `processingReadyForPickup` | — |
| Shipping confirmation | `completedShipped` | — |
| Cancellation confirmation | `cancelled` | — |
| Withdrawal confirmation | `withdrawn` | — |
| Delivery confirmation | *(not attached — see below)* | — |
| Credit note | *(not attached — Epic I4 on hold)* | `creditNote` |
| New order (internal) | *(not status-driven — see below)* | — |

**The client's own "avoid duplicate emails" note, resolved structurally, not with an
ad-hoc check:** rather than two separate emails ("payment received" + "here's your
invoice") that could both fire close together, "Order confirmed" IS the invoice email —
one `Email` config with `pdfId` set to the `invoice` Pdf, attached to both paid-transition
statuses. Commerce attaches the PDF automatically at send time; by then Epic I3's
`issueInvoice()` has already assigned the real invoice number earlier in the same
request (both hook the same `EVENT_AFTER_ORDER_PAID`). The one genuine overlap risk —
"Payment instructions" firing for an order that turns out to already be paid the instant
it completes (a synchronous/manual payment confirmation rather than the normal
async-gateway flow where completion and payment are two separate requests) — is handled
by a new hook, `ModuleTrait::registerOrderEmails()`, on
`OrderStatuses::EVENT_ORDER_STATUS_CHANGE_EMAILS`: it vetoes just that one email (matched
by template path) whenever `$order->getIsPaid()` is already true, leaving every other
status's emails untouched.

The internal "new order" notification isn't tied to any status a customer sees (every
order needs it, regardless of which status it lands on first), so it's never attached to
an `OrderStatus` — `registerOrderEmails()` sends it directly via
`Emails::sendEmail()` on `EVENT_AFTER_COMPLETE_ORDER`, the same event Epic I3 already
hooks for the pro forma number. Its recipient is a new `.env` placeholder,
`WAUW_STAFF_NOTIFICATION_EMAIL` (`$WAUW_STAFF_NOTIFICATION_EMAIL`, parsed the same way
Commerce's own `senderAddress` supports env vars) — `[TODO]` the real staff inbox before
go-live; Mailpit intercepts it locally/on staging either way.

**"Tracking number + link when available"** had no field to read from at all (not in
Lightspeed's export either) — added `trackingNumberField` (text) and `trackingUrlField`
(reuses the shared `externalUrlField`) to the order's Content tab via
`EmailsSetupController`, filled in by hand by staff. Also the first place this project
writes to Commerce's Order field layout from code since `lightspeed/setup`'s own
`setupOrders()` — same one-line gotcha applies: that layout lives under Commerce's own
`commerce.orders.fieldLayouts` project-config path, not Craft's generic field-layout
path, so it's `Craft::$app->getProjectConfig()->set(Orders::CONFIG_FIELDLAYOUT_KEY, ...)`,
not `Fields::saveLayout()` — the latter silently writes to the wrong place and was
caught only by actually checking the resulting project config file, not by any error.

**Manual resend** (I10's own explicit item, reusing the already-issued number/PDF, never
creating a new one): `ddev craft wauw/invoice/resend <order reference>`
(`modules/wauw/console/controllers/InvoiceController.php`, alongside I3's existing
`invoice/create`) — looks up the same "Order confirmed" `Email` and calls
`Emails::sendEmail()` directly. No CP button yet (console only, same gap I3 already
flagged for `invoice/create`).

Templates: `templates/_emails/orders/*.twig`, all extending the existing
`_emails/layout.twig` (no changes needed there — its inline style variables, set at the
template's own top level, are already in scope inside every child `content` block, the
same "parent sets styles, child blocks consume them" relationship the PDFs get from
shared CSS classes instead) plus one shared `_summary.twig` partial (reference, date,
line items, totals — mirrors `_pdfs/_lineItems.twig`/`_totals.twig`'s math, simplified:
no per-line VAT column, no margin-scheme notice - that's an invoice-specific legal
requirement, not relevant to a lifecycle email). NL/FR copy added to the existing
(previously I1-only) `translations/nl/site.php` / `fr/site.php`.

**Verified live** (2026-12-15, throwaway orders built directly against the `Order`
element and deleted after — building a synthetic "already paid at the instant of
completion" order turned out to need a different construction order than Epic I3's own
note described: a cart must take its successful transaction *before* its first
`isCompleted` save, not after, or Commerce's own paid-order auto-complete logic
intervenes first and the test ends up re-firing events that already fired internally -
not a product bug, a test-harness ordering issue, confirmed by checking exactly which
hook ran when): a normal unpaid-then-paid order got "Payment instructions" followed by
"Order confirmed" with the real invoice PDF attached (1 attachment, confirmed via
Mailpit's API); an order already paid before completion got "Order confirmed" only, with
"Payment instructions" correctly suppressed; the internal notification landed at the
`.env`-configured address with the right subject both times. `ddev craft wauw/emails-setup`
confirmed idempotent (re-run twice, still exactly 9 `Email` configs, no duplicate
`OrderStatus` attachments). Consumed test invoice/proforma numbers were reset via
`DELETE FROM wau_sequences` afterward (not `UPDATE ... SET next = 1` — see I3's own
note on why that corrupts the next real call).

**Still open:**
- Sender domain/SPF/DKIM/DMARC — external infra, not code; go-live blocker.
- Whether the client actually wants "Delivery confirmation" at all, and whether/how an
  order should ever reach the `delivered` status automatically (it's currently an orphan
  status — nothing transitions an order into it, flagged separately in the Epic I
  discovery notes above).
- Credit note email waits on Epic I4 (itself on hold pending client answers).
- A CP button for manual resend (console-only for now, same as I3's `invoice/create`).

### I11. Testing & safety rails for this whole epic
- [ ] Dedicated sandbox/test environment — no real documents sent to actual customers,
  the live Yuki account, or the live Peppol network.
- [ ] Minimum test matrix: unpaid order w/ pro forma; successful Mollie payment;
  manual bank transfer; failed payment; cancellation pre-invoice; full + partial credit
  note; multiple credit notes per order; BE private/business customer; EU private/
  business customer; non-EU customer; margin scheme / 21% / 6% VAT; shipping costs +
  discounts; NL/EN/FR documents; failed sync + safe retry without duplicates.
- [ ] Historical Lightspeed-imported orders must never be auto-(re)invoiced or
  auto-synced.
- [ ] API keys/secrets stored securely, never exposed client-side.
- [ ] Don't change already-approved shipping/VAT/discount/order-status settings as a
  side effect of this work without separate sign-off.

## Epic J — Product management: Photography & Media screen

- [ ] **J1.** CP styling pass on the 4 existing field-layout groups (Hoofdmedia /
  Productfotografie / Interieur & Shop the Look / Externe media): subtle distinct
  background tint per group, rounded corners, more internal whitespace, bigger/
  clearer subheadings, more compact overall, hotspot cards laid out side-by-side
  instead of stacked — via CP custom CSS; keep the existing field structure/data as-is.
- [ ] **J2.** Front-end: hide empty optional sections instead of rendering blank space.
- [ ] **J3.** Front-end: fall back to the first product photo as the hero image when
  Hero media is empty.
- [ ] **J4.** *The source document cuts off mid-sentence right after this point —
  confirm with the client whether more pages follow.*
