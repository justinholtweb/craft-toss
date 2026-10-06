---
title: Configuration
slug: configuration
order: 20
summary: Settings, the questionnaire, per-site overrides, and the vendor script inventory.
---

## Settings

**Settings → Plugins → Toss.**

| Setting | What it does |
| --- | --- |
| Policy URI format | Where published policies live. Must contain `{slug}`. |
| Recompile automatically | Rebuilds every policy when the questionnaire changes. Publishing stays deliberate either way. |
| Warn when a policy goes out of date | Compares what is published with what would be generated now. |
| Place kit markup automatically | Injects kits into every front-end page. Off means you place them in Twig. |
| Skip these paths | One per line, `*` allowed. Kit markup is not injected into a matching URI. |
| Consent cookie name / lifetime | The first-party cookie the consent token lives in. |
| Honour Global Privacy Control | Treats `Sec-GPC: 1` as an opt-out of the marketing category. |
| Log consent decisions | Stores each decision so you can show consent was given. |
| Record a hash of the IP address | Hashed with your security key — never the address itself. |
| Retention periods | Days to keep consent and acceptance records. `0` keeps them forever. |

Acceptance retention defaults to forever on purpose. An acceptance record exists to be produced
years later, and a schedule that quietly deletes it defeats the reason for collecting it.

## The questionnaire

About seventy typed questions in fourteen groups. Two behaviours are worth knowing:

**Questions that stop applying are blanked, not merely hidden.** Turning off *do you sell physical
goods* clears the shipping answers, so a stale shipping address cannot be picked up later by a
clause whose own condition happens to be true.

**Legal regimes are derived, not asked about.** Nobody knows off-hand whether the CPRA covers them,
and everybody knows whether they sell to Californians. Toss works out which of CalOPPA, CCPA/CPRA,
the state privacy laws, COPPA, GDPR, PIPEDA, CAN-SPAM, DMCA §512 and the FTC endorsement guides
apply, and shows you the list.

## Multi-site

The global answer set is your business. A site row holds **only the keys that differ** — a
translated site is the same company, and making somebody retype the address for it guarantees one
copy is eventually wrong.

A blank value in a site override falls back to the global answer. It does not erase it.

Use the scope switch at the top of the questionnaire to edit one site's overrides.

## The script inventory

**Toss → Scripts** is what makes the cookie policy true and what consent gates. Fourteen presets
ship with the plugin, each carrying the right category, the cookies it sets, and the vendor's
privacy policy:

Google Analytics 4, Google Tag Manager, Google Ads, Meta Pixel, LinkedIn Insight, TikTok Pixel,
Hotjar, Microsoft Clarity, Plausible, Fathom, YouTube embeds, Intercom, Stripe.js, reCAPTCHA.

Add your own with a category, a placement and the markup to inject. Custom markup runs on every
page, so **only an admin can write or change it**. Anyone with **Manage cookie scripts and kits**
can add presets and change a script's cookies, category and placement.

A preset's settings, such as a measurement ID, can only contain the characters vendor IDs use:
letters, numbers and `. _ : / -`. They're placed inside the preset's script, so anything else is
refused rather than trusted.

**A tag pasted into a template appears in neither the cookie policy nor the consent gate.** The
audit says so out loud rather than leaving it to be discovered.

### Categories

`necessary` runs immediately and cannot be switched off. `preferences`, `analytics` and
`marketing` wait for consent. A preset filed in the wrong category is the one bug in a consent
system that matters, so each one ships with its category already decided.

Three presets are `necessary` on purpose: Plausible and Fathom set no cookies and collect no
personal data, and Stripe.js is part of taking a payment — a checkout that will not load is not a
privacy win. All three still appear in the generated cookie table.

## Clause overrides

Open a policy and you get one panel per clause. Leave it alone and the wording improves when the
library does. Override it and your wording survives updates. Required clauses can be reworded but
not removed.

`{{ dotted.key }}` interpolates an answer. `[[ … ]]` is an optional run that vanishes whole if
anything inside it is empty — which is how you write "and call us on [[{{ contact.phone }}]]"
without publishing a dangling sentence.

Overrides and custom sections take ordinary HTML: paragraphs, lists, links, emphasis, headings and
tables. When the policy is compiled, after placeholders are filled in, anything else is removed:
scripts, styles, forms, frames, event handlers and `javascript:` links. The library's own clauses
are left as they are.

## Permissions

Six of them, and **publishing is separate from editing**. Editing a legal text and being the
person who signs it off are different jobs in most organisations that have both.

Two things need an admin whatever permissions someone holds: writing custom script code, because
it runs on every page, and the plugin's settings. The control panel only shows each person the
screens their permissions open.
