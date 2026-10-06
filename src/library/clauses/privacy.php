<?php

/**
 * Privacy policy clauses — US-first: CalOPPA, CCPA/CPRA, the state privacy wave, COPPA, with a
 * GDPR and PIPEDA layer for sites that reach further.
 *
 * Written in the second person, in sentences, because a privacy policy that nobody finishes is
 * the same as no privacy policy. Where a statute demands a phrase — "sell", "share", "sensitive
 * personal information" — the statutory phrase wins over the readable one.
 *
 * `{{ dotted.key }}` interpolates an answer, `[[ … ]]` is an optional run that vanishes whole if
 * anything inside it is empty. Both come from `Compiler`.
 *
 * Returns array<int, array<string, mixed>>.
 */

$updated = '2026-08-19';

return [
    [
        'key' => 'privacy.intro',
        'policyTypes' => ['privacy'],
        'order' => 100,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Who we are',
        'body' => '<p>This policy explains what {{ company.display }} does with personal information collected through {{ site.name }} at {{ site.url }}. It applies to the website and to anything you send us through it.</p>'
            . '<p>You can reach us at:</p>{{ company.addressBlock }}'
            . '<p>Questions about this policy go to <a href="mailto:{{ contact.email }}">{{ contact.email }}</a>[[, or call {{ contact.phone }}]].</p>',
    ],
    [
        'key' => 'privacy.summary',
        'policyTypes' => ['privacy'],
        'order' => 150,
        'version' => '1.0.0',
        'updated' => $updated,
        'heading' => 'The short version',
        // Not a legal requirement. It is here because a plain-language summary above the fold is
        // the difference between a policy that informs and one that merely exists, and every
        // sentence in it is generated from the same answers as the detail below, so it cannot
        // drift away from what the rest of the document says.
        'generator' => 'privacySummary',
        'body' => '',
    ],
    [
        'key' => 'privacy.collect',
        'policyTypes' => ['privacy'],
        'order' => 200,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'What we collect',
        'generator' => 'dataCategories',
        'body' => '<p>We collect the following kinds of personal information:</p>',
    ],
    [
        'key' => 'privacy.sources',
        'policyTypes' => ['privacy'],
        'order' => 250,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerFilled' => ['data.sources']],
        'heading' => 'Where it comes from',
        'generator' => 'dataSources',
        'body' => '',
    ],
    [
        'key' => 'privacy.purposes',
        'policyTypes' => ['privacy'],
        'order' => 300,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Why we collect it',
        'generator' => 'dataPurposes',
        'body' => '<p>We use personal information for these purposes, and not for others without telling you first:</p>',
    ],
    [
        'key' => 'privacy.sharing',
        'policyTypes' => ['privacy'],
        'order' => 400,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Who we share it with',
        'generator' => 'sharingRecipients',
        'body' => '<p>We do not trade in personal information. We do disclose it to the following, for the purposes described above:</p>',
    ],
    [
        'key' => 'privacy.vendors',
        'policyTypes' => ['privacy', 'cookies'],
        'order' => 420,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerFilled' => ['sharing.vendors']],
        'heading' => 'The companies we use',
        'generator' => 'vendorTable',
        'body' => '<p>Naming them is more use to you than a category, so here they are:</p>',
    ],
    [
        'key' => 'privacy.sell',
        'policyTypes' => ['privacy'],
        'order' => 450,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerFalsy' => ['sharing.sellsData', 'sharing.sharesForAds']],
        'heading' => 'We do not sell your information',
        'body' => '<p>We do not sell personal information, and we do not share it for cross-context behavioural advertising, as those terms are used in California law. We have not done so in the twelve months before this policy took effect.</p>',
    ],
    [
        'key' => 'privacy.sellYes',
        'policyTypes' => ['privacy'],
        'order' => 450,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['sharing.sellsData', 'sharing.sharesForAds']],
        'heading' => 'Sale and sharing of personal information',
        'body' => '<p>California law uses "sell" and "share" broadly. Handing an advertising network an identifier in exchange for anything of value counts, even where no money moves and nothing is handed over that looks like a list.</p>'
            . '<p>Measured that way, we do sell or share personal information — specifically identifiers and information about your device and browsing. You can tell us to stop at any time, and we will not treat you differently for asking. Use the <a href="{{ optOut.href }}">Do Not Sell or Share My Personal Information</a> link, or write to <a href="mailto:{{ contact.email }}">{{ contact.email }}</a>.</p>'
            . '[[<p>We do not knowingly sell or share the personal information of anyone under {{ children.minimumAge }}.</p>]]',
    ],
    [
        'key' => 'privacy.gpc',
        'policyTypes' => ['privacy'],
        'order' => 460,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['rights.honorsGpc'], 'regime' => ['ccpa', 'us-state']],
        'heading' => 'Opt-out preference signals',
        'body' => '<p>If your browser sends a Global Privacy Control signal, we treat it as a request to stop selling or sharing your personal information, for that browser, without you having to ask us separately.</p>',
    ],
    [
        'key' => 'privacy.retention',
        'policyTypes' => ['privacy'],
        'order' => 500,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerFilled' => ['data.retention']],
        'heading' => 'How long we keep it',
        'body' => '<p>{{ data.retention }}</p>',
    ],
    [
        'key' => 'privacy.security',
        'policyTypes' => ['privacy'],
        'order' => 550,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerFilled' => ['data.security']],
        'heading' => 'How we protect it',
        'body' => '<p>{{ data.security }}</p>'
            . '[[<p>{{ data.breachSentence }}</p>]]',
    ],
    [
        'key' => 'privacy.transfers',
        'policyTypes' => ['privacy'],
        'order' => 570,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['data.internationalTransfer']],
        'heading' => 'Information held in other countries',
        'body' => '<p>We and the companies we use may store or process personal information outside {{ company.country }}, in countries whose privacy laws differ from your own. Where we do, we take steps to see that it stays protected to the standard described in this policy.</p>',
    ],

    // -----------------------------------------------------------------------------------------
    // Rights, by regime
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'privacy.rightsCcpa',
        'policyTypes' => ['privacy'],
        'order' => 600,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['regime' => ['ccpa']],
        'heading' => 'If you live in California',
        'body' => '<p>The California Consumer Privacy Act, as amended, gives you the right to:</p>'
            . '<ul>'
            . '<li><strong>Know</strong> what personal information we have collected about you, where we got it, why we collected it, and who we disclosed it to.</li>'
            . '<li><strong>Delete</strong> personal information we hold about you, with the exceptions the statute allows.</li>'
            . '<li><strong>Correct</strong> personal information that is wrong.</li>'
            . '<li><strong>Opt out</strong> of the sale or sharing of your personal information.</li>'
            . '<li><strong>Limit</strong> our use of sensitive personal information to what is needed to provide the service.</li>'
            . '<li><strong>Not be discriminated against</strong> for exercising any of these. We will not charge you more, give you less, or make the site worse because you asked.</li>'
            . '</ul>'
            . '<p>To make a request, email <a href="mailto:{{ contact.email }}">{{ contact.email }}</a>[[ or call {{ contact.phone }}]]. We will confirm we received it, and answer within {{ contact.responseDays }} days — occasionally we need longer, and if so we will tell you why before the time is up.</p>'
            . '<p>Someone may make a request on your behalf if you have given them written permission to. We will ask you to confirm that directly.</p>',
    ],
    [
        'key' => 'privacy.rightsState',
        'policyTypes' => ['privacy'],
        'order' => 620,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['regime' => ['us-state']],
        'heading' => 'If you live in another US state with a privacy law',
        'body' => '<p>Virginia, Colorado, Connecticut, Utah, Texas, Oregon, Montana and a growing number of other states give their residents broadly the same rights: to confirm whether we process personal data about you, to get a copy of it, to correct it, to delete it, and to opt out of targeted advertising, sale, and profiling that produces legal or similarly significant effects.</p>'
            . '<p>The route is the same for everyone: email <a href="mailto:{{ contact.email }}">{{ contact.email }}</a>, and we will answer within {{ contact.responseDays }} days.</p>'
            . '[[<p>{{ rights.appealSentence }}</p>]]',
    ],
    [
        'key' => 'privacy.rightsGdpr',
        'policyTypes' => ['privacy'],
        'order' => 640,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['regime' => ['gdpr']],
        'heading' => 'If you are in the EU or the UK',
        'body' => '<p>You have the right to access the personal data we hold about you, to have it corrected, to have it erased, to restrict or object to how we use it, and to receive it in a portable form. Where we rely on your consent, you may withdraw it at any time, and doing so does not make what we did before it unlawful.</p>'
            . '<p>We process personal data where it is necessary to provide the service you asked for, where we have a legitimate interest that does not override your rights, where the law requires it, or where you have consented.</p>'
            . '<p>Write to <a href="mailto:{{ contact.email }}">{{ contact.email }}</a>. You also have the right to complain to your national data protection authority.</p>',
    ],
    [
        'key' => 'privacy.rightsPipeda',
        'policyTypes' => ['privacy'],
        'order' => 660,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['regime' => ['pipeda']],
        'heading' => 'If you are in Canada',
        'body' => '<p>You may ask what personal information we hold about you and how we have used it, ask us to correct it, and withdraw consent, subject to legal and contractual limits. Write to <a href="mailto:{{ contact.email }}">{{ contact.email }}</a>. You may also complain to the Office of the Privacy Commissioner of Canada.</p>',
    ],
    [
        'key' => 'privacy.rightsGeneral',
        'policyTypes' => ['privacy'],
        'order' => 680,
        'version' => '1.0.0',
        'updated' => $updated,
        // Somebody has to be able to ask, wherever they live and whatever the statute says.
        'when' => ['regimeNone' => ['ccpa', 'us-state', 'gdpr', 'pipeda']],
        'heading' => 'Your choices',
        'body' => '<p>Wherever you live, you can ask us what personal information we hold about you, ask us to correct it, and ask us to delete it. Write to <a href="mailto:{{ contact.email }}">{{ contact.email }}</a> and we will answer within {{ contact.responseDays }} days.</p>',
    ],
    [
        'key' => 'privacy.marketingOptOut',
        'policyTypes' => ['privacy'],
        'order' => 700,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['site.hasNewsletter']],
        'heading' => 'Marketing email',
        'body' => '<p>Every marketing email we send has an unsubscribe link in it, and using it stops the marketing email within ten business days. We will still send you the messages the service itself requires — receipts, password resets, notices about your account — because those are not marketing and you cannot run an account without them.</p>',
    ],

    // -----------------------------------------------------------------------------------------
    // Children
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'privacy.childrenGeneral',
        'policyTypes' => ['privacy'],
        'order' => 750,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerIn' => ['children.audience' => ['no', 'teens']]],
        'heading' => 'Children',
        'body' => '<p>{{ site.name }} is not directed at children under {{ children.minimumAge }}, and we do not knowingly collect personal information from them. If you believe a child has given us personal information, write to <a href="mailto:{{ contact.email }}">{{ contact.email }}</a> and we will delete it.</p>',
    ],
    [
        'key' => 'privacy.childrenCoppa',
        'policyTypes' => ['privacy'],
        'order' => 750,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['regime' => ['coppa']],
        'heading' => 'Children under 13',
        'body' => '<p>Parts of {{ site.name }} are directed at children under 13, so the Children\'s Online Privacy Protection Act applies to them.</p>'
            . '[[<p>{{ children.consentSentence }}</p>]]'
            . '<p>We collect from a child only what the activity actually needs, and we do not condition a child\'s participation on giving us more than that. A parent or guardian may review the personal information we have collected from their child, refuse to let us collect any more, and ask us to delete what we hold. Write to <a href="mailto:{{ contact.email }}">{{ contact.email }}</a>[[ or call {{ contact.phone }}]] and we will verify the request before acting on it.</p>',
    ],

    [
        'key' => 'privacy.cookiesShort',
        'policyTypes' => ['privacy'],
        'order' => 800,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['cookies.uses']],
        'heading' => 'Cookies',
        'body' => '<p>We set cookies and use similar technologies. What they are, which categories we use, and how to change your mind are set out in our cookie policy.</p>'
            . '[[<p>{{ cookies.policyLink }}</p>]]',
    ],
    [
        'key' => 'privacy.dnt',
        'policyTypes' => ['privacy'],
        'order' => 820,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['regime' => ['caloppa']],
        'heading' => 'Do Not Track',
        'body' => '<p>Browsers can send a Do Not Track signal. There is still no agreed standard for what a website should do when it receives one, so we do not respond to it.[[ {{ rights.gpcSentence }}]]</p>',
    ],
    [
        'key' => 'privacy.changes',
        'policyTypes' => ['privacy'],
        'order' => 900,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Changes to this policy',
        'body' => '<p>We update this policy when what we do changes, or when the law does. The version you are reading took effect on {{ policy.effectiveDate }}[[, and this is version {{ policy.version }}]]. When we make a change that matters, we will say so on the site rather than quietly swapping the page.</p>',
    ],
];
