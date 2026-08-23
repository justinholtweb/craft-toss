# Release Notes for Toss

## 5.0.0

Initial release.

### Create

- A questionnaire of about seventy typed questions, with conditional questions that blank
  themselves when they stop applying.
- A shipped clause library covering privacy policies, terms of service, cookie policies,
  disclaimers, return and refund policies, shipping policies, acceptable use policies, DMCA
  policies, EULAs and affiliate disclosures, plus custom pages.
- Legal regimes — CalOPPA, CCPA/CPRA, the US state privacy wave, COPPA, GDPR, PIPEDA, CAN-SPAM,
  DMCA §512, the FTC endorsement guides — derived from the answers rather than asked about.
- A pure compiler: same answers, same library, same bytes.

### Maintain

- Publishing writes an immutable version, numbered per policy per site.
- Drift detection comparing what is published with what would be generated now, and an
  explanation in terms of *inputs* — a reworded clause, a changed answer, a new vendor.
- Line diffs between any two versions, or between a version and what would compile now.
- `toss/policies/check` for CI, exiting non-zero over a policy that stopped being true.

### Integrate

- Footer links, update notices, cookie notice, cookie consent with real script gating,
  FTC endorsement disclosures, and agreement checkboxes with a signed, versioned record.
- A vendor script inventory with fourteen presets, feeding both the consent gate and the
  generated cookie table.
- `|tossGate` for holding iframes in existing content until consent arrives.
- Twig API for placing every kit by hand.
