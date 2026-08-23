# Toss — build plan

## What it is

Toss does for a Craft site what *Auto Terms of Service and Privacy Policy* does for WordPress:
generate the legal pages from a questionnaire, keep them current, and wire them into the site.

US/English-first — CCPA/CPRA, the state privacy-law wave, COPPA, CalOPPA, DMCA, FTC endorsement
guides. The EU/German product is `craft-jack`; the two share no code and no audience.

## The three verbs

The user's ask names them, and they are the three halves of the plugin:

- **Create** — a questionnaire, a shipped clause library, a pure compiler.
- **Maintain** — versions, drift detection against a `composer update`d library, diffs, republish,
  re-acceptance.
- **Integrate** — kits: footer links, update notices, cookie notice, cookie consent with script
  gating, endorsement disclosures, agreement checkboxes. Plus a Twig API and console commands.

## Load-bearing ideas

### 1. A policy is a projection

Same idea Jack proved out, and correct for the same reason: `answers + library + type → bytes`,
purely. Purity is what makes drift computable, diffs meaningful, and a CI check possible.

### 2. A published policy is a contract with a date on it

This is where Toss departs from both Jack and the WordPress plugin. Publishing writes an
**immutable version**. Every acceptance — a registration checkbox, a checkout, a form — binds to
one exact version id. So the plugin can answer the only question anyone ever actually asks:
*what did this person agree to, and when?* And its inverse: *who has not accepted the current
terms?*

### 3. A kit is a class, not a checkbox

Each front-end integration is a `Kit` with settings, an enabled flag, and a render method. Adding
one is one class plus a registry line. The kits are the reason people install the WordPress
plugin, so they get first-class treatment rather than being settings sprawl.

### 4. Consent gates scripts, or it is theatre

A cookie banner that sets a cookie and lets Google Analytics fire anyway is worse than none. Toss
holds vendor scripts as *data* (`toss_scripts`), renders them as `type="text/plain"` with a
category attribute, and the runtime promotes them to real scripts only for granted categories.
Nothing fires before a decision.

## Data model

| table | holds |
|---|---|
| `toss_policies` | what a policy **is**: type, handle. Same on every site. |
| `toss_policysites` | what it currently **says**: compiled html, overrides, custom sections, warnings, published version pointer. Per site. |
| `toss_answers` | the questionnaire. One global row (`siteId` null) + per-site override rows holding only differing keys. |
| `toss_versions` | append-only published versions. Numbered per policy/site. Carries `requiresReacceptance`. |
| `toss_acceptances` | who agreed to which version, with evidence. |
| `toss_consents` | cookie consent decisions, by token, with the category set. |
| `toss_scripts` | the vendor script registry consent gates. |

## Editions

- **Lite (free)** — privacy policy + terms of service, primary site only, footer links kit,
  cookie notice kit, the whole clause library.
- **Pro ($79 / $59 renewal)** — every policy type, all sites and languages, cookie consent with
  script gating, acceptance capture and export, update notices, endorsements, clause overrides
  and custom sections, version history and diffs, drift detection, console commands.

A lapsed licence never blanks a published policy, and never turns consent gating *off* — dropping
gating on expiry would fire every vendor script on a site that had promised not to.

## Build order

1. Scaffolding — composer, Plugin, Settings, Install, docs
2. Library — questions, regimes, clauses, script presets
3. Models, records, element
4. Services — Library, Questionnaire, Compiler, Policies, Acceptance, Consent, Kits, Audit, Renderer
5. Kits — footer links, update notice, cookie notice, cookie consent, endorsements, agreement
6. Controllers, CP templates, front-end runtime asset
7. Twig variable and extension
8. Console commands
9. Integration checks; wire into `plugin-testing` and run them
