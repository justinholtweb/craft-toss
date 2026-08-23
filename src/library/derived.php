<?php

/**
 * Derived facts.
 *
 * Every dotted key a clause may use that is *not* a question. `Library::validate()` checks
 * placeholders against questions plus this list, so a clause referring to something nothing
 * produces is caught at build time rather than as a blank in a published legal document.
 *
 * `raw` marks a fact whose value is already HTML and must not be escaped again. It is a closed
 * list on purpose: everything else that reaches a clause is escaped, and adding to this list is
 * the one edit here with a security consequence.
 *
 * @var array<string, array<string, mixed>>
 */

return [
    'company.display' => ['description' => 'Trading name if there is one, otherwise the legal name.'],
    'company.addressBlock' => ['description' => 'The postal address as an HTML paragraph.', 'raw' => true],
    'company.addressInline' => ['description' => 'The postal address on one line, comma separated.'],
    'contact.link' => ['description' => 'The contact email as a mailto link.', 'raw' => true],
    'optOut.href' => ['description' => 'The Do Not Sell or Share opt-out URL, falling back to the contact email.'],
    'data.breachSentence' => ['description' => 'The data breach notification commitment, or nothing.'],
    'data.categoryList' => ['description' => 'Collected data categories as a readable list.'],
    'rights.appealSentence' => ['description' => 'The appeal process sentence, or nothing.'],
    'rights.gpcSentence' => ['description' => 'What we do with a Global Privacy Control signal, or nothing.'],
    'children.consentSentence' => ['description' => 'The verifiable parental consent sentence, from templates.'],
    'cookies.policyLink' => ['description' => 'A sentence linking to the cookie policy, if one is published.', 'raw' => true],
    'cookies.preferencesLink' => ['description' => 'A link that reopens the consent panel, if the consent kit is on.', 'raw' => true],
    'terms.governingLaw' => ['description' => 'Governing state and country, joined.'],
    'terms.forum' => ['description' => 'The courts named for disputes.'],
    'terms.changeSentence' => ['description' => 'How changes are announced, from templates.'],
    'commerce.returnShippingSentence' => ['description' => 'Who pays return postage, from templates.'],
    'commerce.digitalRefundSentence' => ['description' => 'Whether digital goods are refundable, from templates.'],
    'eula.product' => ['description' => 'The licensed product name, falling back to the site name.'],
    'eula.grantSentence' => ['description' => 'The licence grant, from templates.'],
    'dmca.email' => ['description' => 'The DMCA agent email, falling back to the general contact address.'],

    // Injected per policy by the compiler rather than derived from answers, because they differ
    // between two documents compiled from one identical questionnaire.
    'policy.effectiveDate' => ['description' => 'The date this version took effect.', 'perPolicy' => true],
    'policy.version' => ['description' => 'The published version number, empty until first published.', 'perPolicy' => true],
    'policy.name' => ['description' => 'The name of this policy.', 'perPolicy' => true],
    'policy.url' => ['description' => 'The URL this policy is published at.', 'perPolicy' => true],
];
