<?php

/**
 * The policy types Toss knows how to build.
 *
 * `lite` marks the two a free install gets. `requires` is a condition on the answers: a policy
 * type whose condition is false is not forbidden — people have reasons — but the audit says so,
 * because a shipping policy on a site that sells nothing physical is a page of lies nobody reads.
 *
 * `slug` seeds the URI. Changing it later does not move an existing policy; the handle is what
 * clauses and Twig look it up by, and moving a live legal URL silently is worse than a tidy one.
 *
 * @var array<string, array<string, mixed>>
 */

return [
    'privacy' => [
        'name' => 'Privacy Policy',
        'slug' => 'privacy-policy',
        'lite' => true,
        'order' => 100,
        'summary' => 'What you collect, why, who you give it to, and what people can do about it.',
    ],
    'terms' => [
        'name' => 'Terms of Service',
        'slug' => 'terms-of-service',
        'lite' => true,
        'order' => 200,
        'summary' => 'The contract between you and the people using the site.',
    ],
    'cookies' => [
        'name' => 'Cookie Policy',
        'slug' => 'cookie-policy',
        'order' => 300,
        'requires' => ['answerTruthy' => ['cookies.uses']],
        'summary' => 'Which cookies you set, in which categories, and how to change your mind.',
    ],
    'disclaimer' => [
        'name' => 'Disclaimer',
        'slug' => 'disclaimer',
        'order' => 400,
        'summary' => 'What the site is not: advice, a guarantee, or an endorsement.',
    ],
    'refund' => [
        'name' => 'Return and Refund Policy',
        'slug' => 'refund-policy',
        'order' => 500,
        'requires' => ['answerTruthy' => ['site.sellsGoods', 'site.sellsDigital']],
        'summary' => 'The window, the conditions, who pays postage, and what cannot come back.',
    ],
    'shipping' => [
        'name' => 'Shipping Policy',
        'slug' => 'shipping-policy',
        'order' => 600,
        'requires' => ['answerTruthy' => ['site.sellsGoods']],
        'summary' => 'Where you ship, how long it takes, and who pays the duty.',
    ],
    'acceptable-use' => [
        'name' => 'Acceptable Use Policy',
        'slug' => 'acceptable-use-policy',
        'order' => 700,
        'requires' => ['answerTruthy' => ['site.hasUserContent', 'site.hasAccounts']],
        'summary' => 'What people may not do with the site, spelled out so enforcement is not arbitrary.',
    ],
    'dmca' => [
        'name' => 'DMCA Policy',
        'slug' => 'dmca-policy',
        'order' => 800,
        'requires' => ['answerTruthy' => ['site.hasUserContent']],
        'summary' => 'How to send a takedown notice, how to counter one, and who receives them.',
    ],
    'eula' => [
        'name' => 'End User License Agreement',
        'slug' => 'eula',
        'order' => 900,
        'requires' => ['answerTruthy' => ['site.sellsDigital']],
        'summary' => 'What a buyer may do with the software they bought.',
    ],
    'affiliate' => [
        'name' => 'Affiliate Disclosure',
        'slug' => 'affiliate-disclosure',
        'order' => 1000,
        'requires' => ['answerTruthy' => ['disclosure.affiliate', 'disclosure.sponsored']],
        'summary' => 'The FTC material-connection disclosure, in one page you can link to.',
    ],
    'custom' => [
        'name' => 'Custom Legal Page',
        'slug' => 'legal',
        'order' => 1100,
        'custom' => true,
        'summary' => 'An empty document with the same versioning, acceptance and linking as the rest.',
    ],
];
