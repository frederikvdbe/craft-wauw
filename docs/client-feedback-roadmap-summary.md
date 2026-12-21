# Client feedback — quick overview

The client's actual requests, one sentence each, same structure/numbering as `client-feedback-roadmap.md`. Status (✓ done / ○ open) reflects where we stand, not what they asked.

## Epic A — Shipping Management
- ✓ A1. Fix a bug where editing a shipping rule creates a duplicate instead of updating it.
- ✓ A2. Make "professional customers only" (Own Carrier Pickup) a single reliable setting instead of a per-zone formula that only checks a VAT field is filled, not valid.
- ✓ A3. Let them centrally configure which product categories each shipping method excludes, and make sure €0 on an excluded category is never mistaken for free shipping — already possible today by leaving that category blank in the rate matrix, no code needed.
- ✓ A4. Explain/decide how shipping cost is totaled when an order has multiple items — confirmed it's a plain per-item sum (qty × rate per line), no cap/combining, which already fits their one-off furniture catalog.
- ✓ A5. Double-check shipping prices match across product page/checkout, and that Dutch postcode-based rates pick the right region automatically — verified live with real test orders for both NL and BE postcodes; found Terminal Pickup has no working BE rate at all yet.
- ✓ A6. Turn Terminal Pickup and Own Carrier Pickup back on once the above is solid.

## Epic B — Opt out of automatic price rules per product
- ✓ B1. Add a product-level switch to exclude a product from automatic catalog price rules (separate from the existing "Promotable" flag, e.g. for the architect discount) — new "Exclude from automatic price reductions" toggle added to every product.
- ✓ B2. Let that switch be used as a condition inside Catalog Price Rules — works automatically, verified with a real 10%-off rule.
- ✓ B3. Make sure a discount code and an automatic rule can't both silently apply to the same line — the real architect discount (`10PROWAUW`) turns out to be a coupon-code Discount, not a Catalog Pricing Rule, so added a small hook making the same toggle work there too; verified live. Found along the way: no discount can touch any imported product yet until `Promotable` is turned on for the catalog.

## Epic C — International VAT / tax-ID validation
- ✓ C1. Validate Belgian VAT numbers.
- ✓ C2. Validate EU VAT numbers via VIES.
- ✓ C3. Accept non-EU tax IDs (US, UK, Australia, Switzerland, …) without wrongly rejecting them as invalid.
- ✓ C4. Margin-scheme products must never get VAT removed automatically just because the customer has a valid VAT number.
- ○ C5. Export pricing outside the EU shouldn't change just because a tax ID was entered.
- ✓ C6. Use the VAT check to know who's a "professional customer" elsewhere in the system.
- ✓ C7. Keep a record of the validated tax number and result on the order/invoice.
- ○ C8. Needs their accountant to confirm the fiscal rules (margin scheme, exports, OSS) before the above can be finished.

## Epic D — Don't show the VAT correction as a discount
- ○ D1. Stop displaying the automatic VAT adjustment (for international orders) as if it were a commercial discount — show only the real price/shipping/VAT. Analysed: confirmed as a genuine Craft Commerce core limitation (not our bug); GitHub issue opened upstream, our own workaround fix planned but not yet built.
- ○ D2. Keep this adjustment out of discount statistics.
- ○ D3. The underlying VAT math itself should stay exactly as it is — this is purely about what's shown.

## Epic E — Multi-currency (EUR / USD)
- ○ E1. Update the EUR→USD exchange rate automatically every day.
- ○ E2. Show the chosen currency consistently everywhere: product page, shipping, checkout, payment, invoice.
- ○ E3. Record which exchange rate was used at the moment of payment.
- ⚠️ They pasted a live Mollie test API key into their document — flagged for rotation, not committed anywhere.

## Epic F — Order overview grid
- ○ F1. Show a country flag next to the customer name.
- ○ F2. Show a product photo per order, even for old/no-longer-live products.
- ○ F3. Bigger, more colorful order-status labels (like the old Lightspeed grid).
- ○ F4. Shorter column headers (exact wording was lost in their document, need to re-ask).
- ○ F5. Keep sorting newest-order-first.
- ○ F6. Show the product name(s) directly in the grid (list and card view) and make it searchable, even for old orders.
- ○ F7. Confirm the invoicing-status columns we already added answer their ask here too.

## Epic G — Automatically update order status after payment
- ✓ G1–G4. Fix: payment shows as "paid" but the order stays stuck on "Awaiting payment" — it should move itself to Awaiting shipment/pickup, for both online and manual payments, without ever bumping back an order that's already further along.

## Epic H — Drop the separate "Shipment status" field
- ○ H1. Check whether this field is still needed for anything (e.g. the Lightspeed migration) before touching it.
- ○ H2. If not needed, hide it without losing the historical data.
- ○ H3. Use the main order status as the one place logistics status lives.

## Epic I — Invoicing & credit notes (their biggest ask)
- ✓ I1. Design real branded PDF templates (invoice, credit note, pro forma, order confirmation, packing list, collection receipt, commercial invoice, delivery note) in NL/EN/FR, correct VAT handling (including margin scheme) — all 8 built, verified by actually rendering real PDFs. Still open: filenames use the order reference until I3/I4 generate real document numbers, and "locked once issued" (immutability) is explicitly out of scope here, it needs I3/I4 to define what "issued" means first.
- ✓ I2. Separate auto-numbered series per document type, resetting yearly — the numbering mechanism itself is built and verified; not wired to any real document yet (that's I3/I4), and the yearly-reset policy still needs their accountant's OK before go-live.
- ○ I3. Auto-create a pro forma on order, auto-create the real numbered invoice (and send it) once payment is confirmed, with a manual fallback.
- ○ I4. Full and partial credit notes, including partial shipping refunds, each separately numbered and linked to refunds.
- ○ I5. A "Facturatie" tab/status set (Niet gefactureerd → … → Geannuleerd) that actually drives and locks the invoicing process, not just displays it.
- ○ I6. Automatically send invoices/credit notes to Yuki, matching VAT codes, without duplicating what's already done manually there.
- ○ I7. Send e-invoices via Peppol (through their existing Yuki/Peppol setup) and sync delivery status back.
- ○ I8. Collect and correctly pass through all billing info (company, VAT, registration number, PO reference) from checkout to invoice/Yuki/Peppol — explicitly no separate "invoice email" field.
- ○ I9. Same invoicing-status columns ask as F7.
- ○ I10. Send a full set of automatic, branded, multilingual order and invoicing emails (confirmation, shipping, pickup, cancellation, invoice, credit note, etc.) from a real WAUW.BE address, without sending duplicates for the same event.
- ○ I11. Test all of this safely (sandbox, no real emails/Yuki/Peppol calls) before it ever touches real customers or old Lightspeed orders.

## Epic J — Product photography & media screen
- ○ J1. Make the CP screen for product media look cleaner/better organized (visual only, no data change).
- ○ J2. Hide empty optional sections on the front-end instead of leaving blank space.
- ○ J3. Use the first product photo as the hero image when no hero image is set.
- ○ J4. Their document cuts off mid-sentence right here — need to confirm if there's more.

## Gaps in their document
- A few tables they referenced didn't come through in the paste (column titles, invoice numbering, Facturatie tab fields) — need the original file or a quick follow-up question.
- The document ends mid-sentence — worth asking if there are more pages.
