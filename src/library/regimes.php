<?php

/**
 * Legal regimes, derived from the answers rather than asked about.
 *
 * A regime is a *condition on the questionnaire*, not a checkbox, because nobody knows whether
 * the CPRA applies to them and everybody knows whether they sell to Californians. `Questionnaire`
 * evaluates these once and hands the compiler a flat list of active keys, which clauses then
 * gate on with `'when' => ['regime' => ['ccpa']]`.
 *
 * Order matters only for display.
 *
 * @var array<string, array<string, mixed>>
 */

return [
    'caloppa' => [
        'name' => 'CalOPPA',
        'description' => 'California Online Privacy Protection Act — the law that made a posted privacy policy mandatory in the first place.',
        'when' => ['answerTruthy' => ['rights.california']],
    ],
    'ccpa' => [
        'name' => 'CCPA / CPRA',
        'description' => 'California Consumer Privacy Act, as amended by the CPRA.',
        'when' => ['answerTruthy' => ['rights.california']],
    ],
    'us-state' => [
        'name' => 'US state privacy laws',
        'description' => 'Virginia, Colorado, Connecticut, Utah, Texas, Oregon, Montana and the rest of the wave, which share a common rights vocabulary.',
        'when' => ['answerTruthy' => ['rights.usStates']],
    ],
    'coppa' => [
        'name' => 'COPPA',
        'description' => 'Children’s Online Privacy Protection Act — applies to sites directed at children under 13.',
        'when' => ['answerIn' => ['children.audience' => ['under13']]],
    ],
    'gdpr' => [
        'name' => 'GDPR / UK GDPR',
        'description' => 'Applies to visitors in the EU and UK. Toss covers the essentials; a business established in the EU wants a purpose-built document.',
        'when' => ['answerTruthy' => ['rights.eu']],
    ],
    'pipeda' => [
        'name' => 'PIPEDA',
        'description' => 'Personal Information Protection and Electronic Documents Act, Canada.',
        'when' => ['answerTruthy' => ['rights.canada']],
    ],
    'can-spam' => [
        'name' => 'CAN-SPAM',
        'description' => 'Applies once you send commercial email.',
        'when' => ['answerTruthy' => ['site.hasNewsletter']],
    ],
    'dmca' => [
        'name' => 'DMCA §512',
        'description' => 'Safe harbour for user-posted content, conditional on a registered agent and a notice procedure.',
        'when' => ['answerTruthy' => ['site.hasUserContent']],
    ],
    'ftc-endorsements' => [
        'name' => 'FTC Endorsement Guides',
        'description' => 'Material connections — affiliate commission, gifts, sponsorship — must be disclosed clearly and near the claim.',
        'when' => ['answerTruthy' => ['disclosure.affiliate', 'disclosure.sponsored']],
    ],
];
