# Toss — Craft CMS 5 Plugin

## Project Overview

Toss generates, maintains and integrates legal documents — terms of service, privacy policies and
the rest — for Craft sites. It is the Craft answer to WordPress's *Auto Terms of Service and
Privacy Policy*, US and English first. Distributed as `justinholtweb/craft-toss`, Lite (free) +
Pro ($79 / $59 renewal).

The EU/German equivalent is a **separate plugin**, `craft-jack`. They share no code and no
audience. Do not merge them, and do not port German clauses in here: a document written for the
DSGVO and one written for the CPRA are not translations of each other.

## Tech Stack

- **PHP 8.2+**, **Craft CMS 5.3+**, Yii2, Twig
- No build step and no framework on the front end. The runtime is two hand-written files in
  `src/web/assets/runtime/dist/` inlined into the response.
- No dependencies beyond Craft.

## Architecture

### Namespace & package

- Namespace: `justinholtweb\toss`
- Package: `justinholtweb/craft-toss`
- Handle: `toss`

### The three verbs

The plugin is three things, and the split is worth preserving.

**Create.** Nobody writes a privacy policy. They answer `services\Questionnaire` and
`services\Compiler` projects those answers, through `services\Library`, into a document.

**Maintain.** Publishing writes an immutable version. Because the compiler is pure, drift is
computable — and explainable, in terms of *inputs* rather than diffed text.

**Integrate.** `kits/` — footer links, update notices, cookie notice, cookie consent with real
script gating, FTC endorsement disclosures, agreement checkboxes. This is the half people install
the plugin for.

### The load-bearing ideas

**A policy is a projection.** `answers + library + type → bytes`, purely. Purity is the feature,
not tidiness: `Policy::isStale()` compares the stored stamp with a fresh one, which catches a
reworded clause from a `composer update`, a changed answer and a new vendor with one comparison.
`Policies::driftReasons()` then says *which*, which a text diff cannot.

**A published policy is a contract with a date on it.** `toss_versions` is append-only and
`toss_acceptances` points at a **version id**, never a policy. Storing the policy id would
silently rewrite the past every time somebody fixed a typo.

**A kit is a class.** Settings, placements, `render()`. Adding one is a class plus a line in
`Kits::types()`.

**Consent gates scripts, or it is theatre.** Tags live in `toss_scripts` as data. Non-necessary
ones are emitted into a JSON island (`JSON_HEX_TAG`), never as executable script, and the runtime
promotes them only for granted categories. A banner that lets Analytics fire anyway is worse than
no banner: it puts a broken promise in writing on every page.

### The two little languages

Clause bodies are not Twig — they are edited by people who are not developers, and a template
language there is an execution surface.

- `{{ dotted.key }}` interpolates a fact. Missing renders as **nothing** and is collected as a
  warning; literal braces never reach a published legal text.
- `[[ … ]]` is an optional run that vanishes whole if any placeholder inside it is empty. Nesting
  resolves innermost-first.

Everything is escaped except the facts `library/derived.php` marks `raw` — a closed list.

### Conditions

Declarative arrays in `helpers/Conditions.php`, not expressions. Named conditions are ANDed,
values within one are ORed, and the "none of these" forms (`answerFalsy`, `answerEmpty`,
`regimeNone`) are the exact complements of their partners. An unknown condition name **fails
closed** — a typo must not put a clause on a page it was written to stay off.

### Data model

Seven tables in three groups. See `migrations/Install.php`, which explains each.

## Rules the code does not break

- **Compiling and publishing are separate acts.** Compiling is cheap and automatic; publishing is
  deliberate, writes an immutable row, and is what somebody signs off.
- **The renderer never recompiles.** A half-typed address must not reach a live privacy policy the
  moment it is saved.
- **A lapsed licence never blanks a published policy, and never turns consent gating off.** A
  policy that 404s over billing is worse than anything the licence protects; a consent kit that
  stopped gating would fire every vendor tag on a site that had promised not to.
- **Only published policies are ever linked or offered for acceptance.** A footer link to a draft
  is a 404 in the first place a regulator looks.
- **Decline is a real button, with the same weight as accept.** Not negotiable.
- **The endorsement kit does not guess at markup.** After the first `<h1>` or before the last
  `</article>`; if neither exists it inserts nothing and the audit says so.
- **An empty document is reported, loudly.** A heading with nothing under it is invisible on every
  screen that lists what exists.
- **Every audit finding carries a remedy.** A list of problems with no fix trains people to ignore
  the screen.

## Testing

```bash
ddev exec php /var/www/craft-toss/tests/integration/checks.php   # 181 checks
docker exec -w /var/www/html ddev-plugin-testing-web php /var/www/craft-toss/tests/integration/security.php  # 15: policy HTML cleaning, custom-code and preset-param guards, subnav
docker exec -w /sites/craft-toss ddev-phpstan-runner-web bash -c 'vendor/bin/phpstan analyse --memory-limit=1G && vendor/bin/ecs check'
ddev craft toss/policies/validate-library
```

The harness is idempotent and self-cleaning, with cleanup in a shutdown handler so a fatal
halfway through still restores the questionnaire, the inventory, the settings and the edition.

## Traps found the hard way

- **`Component` is a `Model`.** `Library::validate()` and `Library::load()` both collided with
  `yii\base\Model` — one signature clash, one visibility clash, both **fatal compile errors** that
  take the whole console down before anything can report them. They are `problems()` and
  `readFile()` now. `craft\base\Component` also has a concrete `displayName()`, which is why `Kit`
  extends `yii\base\BaseObject`.
- **`elements_sites` is joined into the subquery only *after* `beforePrepare()` returns.** A join
  referencing `elements_sites.siteId` there works in the outer query and dies everywhere else.
  `PolicyQuery` joins the outer query only and uses a correlated `EXISTS` for the published filter,
  whose raw condition is evaluated at run time when the alias really exists.
- **Craft renders a front-end template under its own `template` response format**, which is
  neither `html` nor `raw`. Allow-listing those two silently skips every page. `shouldInject()`
  deny-lists instead.
- **`Response::EVENT_AFTER_PREPARE` fires after `data` has become `content`.** Writing back to
  `data` changes nothing.
- **Craft registers plugin templates as a CP root only.** `View::EVENT_REGISTER_SITE_TEMPLATE_ROOTS`
  is needed or every published policy 404s. A site's own `templates/toss/…` still wins — verified.
- **A partial `savePluginSettings()` looks safe and is not.** It reads back correctly in the same
  request and comes back empty on the next, because the model gets reloaded from a config change
  that has not been applied yet. Everything goes through `Plugin::saveSettings()`, which writes the
  whole attribute set. This is also why the consent revision is derived from the inventory's own
  timestamp rather than being a counter pushed through project config.
- **Bare `dateTime()` columns hold no zone.** Written with `Db::prepareDateForDb()` (UTC), they
  must be read back as UTC explicitly. Reading them in the site's zone moved the published
  effective date by a day and made every freshly published policy report itself as out of date.
- **One JSON encoder on both sides of a stamp comparison.** Craft's `Json::encode` adds
  `JSON_UNESCAPED_SLASHES`; mixing it with `json_encode` makes every policy containing a URL read
  as drifted the moment it is published.
- **`Consent::token()` must be memoized.** Without a cookie — a first request, and every console
  request — each call minted a new UUID, so an acceptance recorded under one token was invisible
  to the check that ran a moment later under another.
- **People's HTML is cleaned at compile time, after interpolation** (`helpers\PolicyHtml`, 5.0.1).
  Not on save: an override adapted from a library clause can carry `{{ … }}` inside an `href`, and
  the purifier would throw it away unfilled. Library clauses are not purified.
- **HTML Purifier: no `HTML.DefinitionID` together with Craft's `HtmlPurifier::configure()`.** That
  edits the raw definition, which a named, cacheable definition refuses ("Due to a documentation
  error…"). And create `Cache.SerializerPath` first — Purifier throws rather than making it.
- **Preset params land inside `<script>` unescaped**, so `ScriptEntry::PARAM_PATTERN` gates them on
  save and again at render. Custom code is admin-only.
- **Acceptances is nested under View policies**, and Craft drops a nested permission whose parent
  isn't granted.
- **Project config strips empty arrays**, so a kit setting saved as `[]` comes back missing rather
  than empty. Merge over `defaults()` on read.
