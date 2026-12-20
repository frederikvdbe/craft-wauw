# Staging feedback checklist

Dec 20, 2026 · @Bram

Feedback from Frederick’s review of staging (chat with Bram, 20 Dec). Unless noted, dev items are Bram’s; he planned to work through them the same afternoon and merge to staging himself.

## Front end & UI

- [ ] Product spec sheet: give the dimensions a max width

## Product page

- [ ] Fix the product sheet download error (“product-sheet.html isn’t available”)
- [ ] “You may also like”: always show at least 8 items. If related items (by category and/or tag) return fewer than 8, top up with random ones

## Login

- [ ] Remove the error toasts (missing asset)
- [ ] Replace aggressive inline validation with validation on submit

## CMS & assets

- [ ] Generate image transforms when a file is uploaded in the CMS, not on page load

## Email

- [ ] Find out which sender address the client will use, and configure it correctly from the start (add to backlog)

## Test accounts

## Process & next steps

- [ ] Bram: work through the feedback above and merge to staging
- [ ] Bram: make sure vnv is in order
- [ ] Bram: go through staging using the test document (also meant for the client)
- [ ] Frederick: deploy
- [ ] Frederick: meeting with Jan on 21 Dec, then report back to Bram
