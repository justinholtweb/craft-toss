<?php

/**
 * Terms of service, acceptable use, EULA.
 *
 * The house style is a contract somebody can read. Where a clause has teeth — arbitration, class
 * action waiver, limitation of liability — it says what it does in the heading rather than
 * hiding behind "Miscellaneous", because a term buried under a neutral heading is the one a court
 * is most likely to throw out.
 *
 * Returns array<int, array<string, mixed>>.
 */

$updated = '2026-08-19';

return [
    [
        'key' => 'terms.agreement',
        'policyTypes' => ['terms'],
        'order' => 100,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Agreement',
        'body' => '<p>These terms are an agreement between you and {{ company.display }} about your use of {{ site.name }} at {{ site.url }}. By using the site you accept them. If you do not accept them, do not use the site.</p>'
            . '<p>Our address is:</p>{{ company.addressBlock }}',
    ],
    [
        'key' => 'terms.eligibility',
        'policyTypes' => ['terms'],
        'order' => 150,
        'version' => '1.0.0',
        'updated' => $updated,
        'heading' => 'Who may use the site',
        'body' => '<p>You must be at least {{ children.minimumAge }} years old to use {{ site.name }}. If you are using it on behalf of an organisation, you are telling us you have the authority to bind that organisation to these terms.</p>',
    ],
    [
        'key' => 'terms.accounts',
        'policyTypes' => ['terms'],
        'order' => 200,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['site.hasAccounts']],
        'heading' => 'Your account',
        'body' => '<p>You are responsible for what happens under your account and for keeping your password to yourself. Tell us straight away if you think someone else has got into it.</p>'
            . '<p>Give us accurate information when you register, and keep it current. We may refuse or close an account whose details are false.</p>',
    ],
    [
        'key' => 'terms.userContent',
        'policyTypes' => ['terms'],
        'order' => 250,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['site.hasUserContent']],
        'heading' => 'Content you post',
        'body' => '<p>What you post stays yours. By posting it you give us a non-exclusive, worldwide, royalty-free licence to store, display and distribute it as part of running {{ site.name }} — that is what makes it possible for us to show your post to anybody at all. The licence ends when you delete the content, except for copies already made in backups or by other users.</p>'
            . '<p>You are telling us you have the right to post what you post, and that it does not infringe anyone else\'s rights.</p>'
            . '<p>We may remove content that breaks these terms. We are not obliged to review anything before it appears, and not reviewing it is not the same as approving it.</p>',
    ],
    [
        'key' => 'terms.acceptableUse',
        'policyTypes' => ['terms', 'acceptable-use'],
        'order' => 300,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'What you may not do',
        'body' => '<p>Do not use {{ site.name }} to:</p>'
            . '<ul>'
            . '<li>break the law, or help anybody else break it;</li>'
            . '<li>post anything that infringes someone\'s copyright, trademark, privacy or other rights;</li>'
            . '<li>harass, threaten, impersonate or defame anyone;</li>'
            . '<li>post malware, or anything designed to interfere with the site or the people using it;</li>'
            . '<li>scrape, crawl or harvest the site beyond what a normal visitor does, or bypass any measure we use to limit access;</li>'
            . '<li>probe, scan or test the security of the site, or try to reach data or accounts that are not yours;</li>'
            . '<li>send unsolicited commercial messages through the site;</li>'
            . '<li>put load on the site that degrades it for other people.</li>'
            . '</ul>'
            . '<p>This list is not a complete inventory of every bad idea. Behaviour that is plainly abusive is covered whether or not it is written down here.</p>',
    ],
    [
        'key' => 'terms.purchases',
        'policyTypes' => ['terms'],
        'order' => 350,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['site.sellsGoods', 'site.sellsDigital']],
        'heading' => 'Orders and payment',
        'body' => '<p>Prices are shown in the currency stated at checkout and may change before you order — the price you see at checkout is the price you pay. Taxes are added where they apply.</p>'
            . '<p>An order is an offer to buy. We accept it when we confirm the order[[, or when we ship it, whichever comes first]]. We may refuse an order, including one placed at a price listed in error, and if we do we will refund anything you have paid.</p>'
            . '<p>Payment is taken by our payment processor. We do not store full card numbers.</p>',
    ],
    [
        'key' => 'terms.subscriptions',
        'policyTypes' => ['terms'],
        'order' => 380,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['site.hasSubscriptions']],
        'heading' => 'Subscriptions and renewals',
        'body' => '<p>A subscription renews automatically at the end of each billing period, at the rate then in force, until you cancel it. You can cancel at any time from your account, and cancelling stops the next renewal rather than refunding the period you are in.</p>'
            . '<p>We will tell you before a renewal price goes up, with enough notice for you to cancel first.</p>',
    ],
    [
        'key' => 'terms.ip',
        'policyTypes' => ['terms'],
        'order' => 400,
        'version' => '1.0.0',
        'updated' => $updated,
        'heading' => 'Our content',
        'body' => '<p>Everything on {{ site.name }} that is not yours is ours or our licensors\' — the text, the images, the code, the name and the logo. You may read it, link to it and quote it as the law allows. You may not copy it wholesale, resell it, or pass it off as your own.</p>',
    ],
    [
        'key' => 'terms.thirdPartyLinks',
        'policyTypes' => ['terms', 'disclaimer'],
        'order' => 450,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['disclosure.externalLinks']],
        'heading' => 'Links to other sites',
        'body' => '<p>{{ site.name }} links to sites we do not run. We do not control them, we are not responsible for what they contain or do, and a link is not an endorsement. Their terms and their privacy policies apply once you leave, not ours.</p>',
    ],
    [
        'key' => 'terms.termination',
        'policyTypes' => ['terms'],
        'order' => 500,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['site.hasAccounts']],
        'heading' => 'Suspension and closure',
        'body' => '<p>We may suspend or close your account in the following circumstances: {{ terms.terminationGrounds }}</p>'
            . '<p>Where we reasonably can, we will tell you first and give you a chance to put it right. You may close your account at any time. Closing it does not refund amounts already paid, and the terms that by their nature should survive — ownership, disclaimers, limits on liability, the dispute clauses — do survive.</p>',
    ],
    [
        'key' => 'terms.warrantyDisclaimer',
        'policyTypes' => ['terms'],
        'order' => 550,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'No warranty',
        'body' => '<p>{{ site.name }} is provided as it is and as it happens to be available. To the fullest extent the law allows, we disclaim all warranties, express or implied, including the implied warranties of merchantability, fitness for a particular purpose and non-infringement. We do not promise the site will be uninterrupted, error-free or secure, or that anything on it is accurate or current.</p>'
            . '<p>Some states do not allow the exclusion of implied warranties, so parts of this may not apply to you.</p>',
    ],
    [
        'key' => 'terms.liability',
        'policyTypes' => ['terms'],
        'order' => 600,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['terms.limitLiability']],
        'heading' => 'Limitation of liability',
        'body' => '<p>To the fullest extent the law allows, {{ company.display }} is not liable for indirect, incidental, special, consequential or punitive damages, or for lost profits, revenue, data or goodwill, arising out of your use of {{ site.name }} — whatever the theory of liability, and even if we were told the damage was possible.</p>'
            . '<p>Our total liability for all claims relating to {{ site.name }} is limited to {{ terms.liabilityCap }}.</p>'
            . '<p>Nothing here limits liability that cannot be limited by law, including for fraud, or for death or personal injury caused by negligence. Some states do not allow these limits, so parts of this may not apply to you.</p>',
    ],
    [
        'key' => 'terms.indemnity',
        'policyTypes' => ['terms'],
        'order' => 620,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['site.hasUserContent', 'site.hasAccounts']],
        'heading' => 'Indemnity',
        'body' => '<p>If somebody brings a claim against us because of what you did on {{ site.name }} — what you posted, how you used it, or a term of this agreement you broke — you agree to cover our reasonable costs and damages in defending it. We will tell you promptly about any such claim and let you take over the defence, and we will not settle it in a way that admits fault on your behalf without asking you.</p>',
    ],
    [
        'key' => 'terms.arbitration',
        'policyTypes' => ['terms'],
        'order' => 650,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['terms.arbitration']],
        'heading' => 'Arbitration — please read, this affects your rights',
        'body' => '<p><strong>You and {{ company.display }} agree to resolve disputes by binding individual arbitration rather than in court, except that either of us may bring a claim in small claims court.</strong> Arbitration means a private arbitrator decides the dispute instead of a judge or jury.</p>'
            . '<p>Before starting arbitration, tell us about the dispute in writing at <a href="mailto:{{ contact.email }}">{{ contact.email }}</a> and give us sixty days to resolve it. Most disputes end there.</p>'
            . '<p>The arbitration will be administered under the rules of a recognised arbitration provider, seated in {{ terms.forum }}, and the arbitrator\'s award may be entered as a judgment in any court with jurisdiction.</p>',
    ],
    [
        'key' => 'terms.classAction',
        'policyTypes' => ['terms'],
        'order' => 660,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['terms.classActionWaiver']],
        'heading' => 'Class action waiver',
        'body' => '<p><strong>Claims must be brought individually.</strong> You and {{ company.display }} each waive the right to bring or take part in a class, collective or representative action. If this waiver is found unenforceable for a particular claim, that claim goes to court rather than to arbitration, and the rest of the arbitration clause still stands.</p>',
    ],
    [
        'key' => 'terms.governingLaw',
        'policyTypes' => ['terms', 'eula'],
        'order' => 700,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Governing law',
        'body' => '<p>These terms are governed by the law of {{ terms.governingLaw }}, without regard to its conflict of laws rules.[[ Any dispute not subject to arbitration will be brought in the courts of {{ terms.forum }}, and we each agree to their jurisdiction.]]</p>',
    ],
    [
        'key' => 'terms.severability',
        'policyTypes' => ['terms', 'eula', 'acceptable-use'],
        'order' => 750,
        'version' => '1.0.0',
        'updated' => $updated,
        'heading' => 'The rest',
        'body' => '<p>If one part of these terms turns out to be unenforceable, the rest still stands. Not enforcing a term on one occasion does not waive it. You may not transfer this agreement without our consent; we may transfer it as part of a merger or sale of the business. These terms, with the policies they link to, are the whole agreement between us about {{ site.name }}.</p>',
    ],
    [
        'key' => 'terms.changes',
        'policyTypes' => ['terms', 'acceptable-use', 'eula'],
        'order' => 800,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Changes to these terms',
        'body' => '<p>{{ terms.changeSentence }} The version you are reading took effect on {{ policy.effectiveDate }}[[, and this is version {{ policy.version }}]]. Carrying on using {{ site.name }} after a change takes effect means you accept the new version.</p>',
    ],
    [
        'key' => 'terms.contact',
        'policyTypes' => ['terms', 'acceptable-use', 'eula', 'disclaimer', 'refund', 'shipping', 'affiliate', 'cookies'],
        'order' => 900,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Contact',
        'body' => '<p>Questions about this document go to <a href="mailto:{{ contact.email }}">{{ contact.email }}</a>[[, or call {{ contact.phone }}]].</p>{{ company.addressBlock }}',
    ],

    // -----------------------------------------------------------------------------------------
    // Acceptable use — the standalone document adds enforcement and reporting to the shared
    // prohibited-conduct clause above.
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'aup.intro',
        'policyTypes' => ['acceptable-use'],
        'order' => 100,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Scope',
        'body' => '<p>This policy sets out what you may not do with {{ site.name }}. It forms part of our terms of service, and it applies to everybody who uses the site, with or without an account.</p>',
    ],
    [
        'key' => 'aup.enforcement',
        'policyTypes' => ['acceptable-use'],
        'order' => 400,
        'version' => '1.0.0',
        'updated' => $updated,
        'heading' => 'How we enforce it',
        'body' => '<p>What we do depends on what happened and whether it has happened before. In rough order: we remove the content, we warn you, we limit what your account can do, and we close it. Where the behaviour is serious — anything that puts other people at risk — we may skip straight to closing the account, and we may report it.</p>'
            . '<p>If you think we got it wrong, write to <a href="mailto:{{ contact.email }}">{{ contact.email }}</a> and a person will look at it again.</p>',
    ],
    [
        'key' => 'aup.reporting',
        'policyTypes' => ['acceptable-use'],
        'order' => 450,
        'version' => '1.0.0',
        'updated' => $updated,
        'heading' => 'Reporting a problem',
        'body' => '<p>To report something that breaks this policy, email <a href="mailto:{{ contact.email }}">{{ contact.email }}</a> with a link to it and a sentence about what is wrong. We look at every report.</p>',
    ],

    // -----------------------------------------------------------------------------------------
    // EULA
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'eula.grant',
        'policyTypes' => ['eula'],
        'order' => 100,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Licence',
        'body' => '<p>This agreement is between you and {{ company.display }}, and it covers {{ eula.product }}.</p>'
            . '<p>{{ eula.grantSentence }} The software is licensed, not sold: we keep ownership of it, and you get the right to use it on the terms set out here.</p>',
    ],
    [
        'key' => 'eula.restrictions',
        'policyTypes' => ['eula'],
        'order' => 200,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'What the licence does not allow',
        'body' => '<p>You may not sublicense, rent, resell or redistribute {{ eula.product }}, remove or obscure its notices, or use it to build a competing product. You may not reverse engineer it, except where the law gives you that right regardless of what this agreement says.</p>',
    ],
    [
        'key' => 'eula.updates',
        'policyTypes' => ['eula'],
        'order' => 300,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerFilled' => ['eula.updatesIncluded']],
        'heading' => 'Updates and support',
        'body' => '<p>Updates are included for {{ eula.updatesIncluded }}. After that the version you have keeps working[[ — the licence is perpetual]] — but new versions require a renewal.</p>',
    ],
    [
        'key' => 'eula.termination',
        'policyTypes' => ['eula'],
        'order' => 400,
        'version' => '1.0.0',
        'updated' => $updated,
        'heading' => 'Ending the licence',
        'body' => '<p>The licence ends if you break this agreement. When it ends you must stop using {{ eula.product }} and remove your copies of it.</p>',
    ],
];
