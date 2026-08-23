<?php

/**
 * The questionnaire.
 *
 * One flat list of typed questions, grouped for display. Every clause in the library reads its
 * facts from here by dotted key, and nothing else is allowed to invent one — a placeholder with
 * no question behind it is a hole in a legal document that nobody will ever be prompted to fill.
 * `Library::validate()` enforces exactly that.
 *
 * `when` hides a question that cannot apply, using the same condition vocabulary the clauses use.
 * A hidden question is not merely invisible: `Questionnaire::answers()` blanks it, so turning
 * "do you sell physical goods" off cannot leave a stale shipping address behind in a policy.
 *
 * Types: text, textarea, email, url, date, bool, select, multiselect, list, table.
 *
 * @var array<int, array<string, mixed>>
 */

return [
    // -----------------------------------------------------------------------------------------
    // Who you are
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'company.name',
        'group' => 'business',
        'type' => 'text',
        'label' => 'Legal business name',
        'instructions' => 'The name that would appear on a contract — not the brand, if they differ.',
        'required' => true,
    ],
    [
        'key' => 'company.tradingName',
        'group' => 'business',
        'type' => 'text',
        'label' => 'Trading name',
        'instructions' => 'Leave empty if you trade under your legal name.',
    ],
    [
        'key' => 'company.entityType',
        'group' => 'business',
        'type' => 'select',
        'label' => 'Entity type',
        'options' => [
            'sole' => 'Sole proprietor',
            'llc' => 'LLC',
            'corp' => 'Corporation',
            'partnership' => 'Partnership',
            'nonprofit' => 'Non-profit',
            'individual' => 'Individual',
            'other' => 'Other',
        ],
        'default' => 'llc',
    ],
    [
        'key' => 'company.street',
        'group' => 'business',
        'type' => 'text',
        'label' => 'Street address',
        'required' => true,
    ],
    [
        'key' => 'company.street2',
        'group' => 'business',
        'type' => 'text',
        'label' => 'Address line 2',
    ],
    [
        'key' => 'company.city',
        'group' => 'business',
        'type' => 'text',
        'label' => 'City',
        'required' => true,
    ],
    [
        'key' => 'company.state',
        'group' => 'business',
        'type' => 'text',
        'label' => 'State / province',
        'required' => true,
    ],
    [
        'key' => 'company.postalCode',
        'group' => 'business',
        'type' => 'text',
        'label' => 'ZIP / postal code',
        'required' => true,
    ],
    [
        'key' => 'company.country',
        'group' => 'business',
        'type' => 'text',
        'label' => 'Country',
        'default' => 'United States',
        'required' => true,
    ],
    [
        'key' => 'company.governingState',
        'group' => 'business',
        'type' => 'text',
        'label' => 'Governing law — state',
        'instructions' => 'The state whose law governs your terms. Usually where you are based.',
    ],
    [
        'key' => 'company.governingCountry',
        'group' => 'business',
        'type' => 'text',
        'label' => 'Governing law — country',
        'default' => 'United States',
    ],

    // -----------------------------------------------------------------------------------------
    // How to reach you
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'contact.email',
        'group' => 'contact',
        'type' => 'email',
        'label' => 'Contact email',
        'instructions' => 'Where privacy and legal enquiries should go.',
        'required' => true,
    ],
    [
        'key' => 'contact.phone',
        'group' => 'contact',
        'type' => 'text',
        'label' => 'Contact phone',
        'instructions' => 'The CCPA expects at least one toll-free number if you serve California consumers and are a covered business.',
    ],
    [
        'key' => 'contact.privacyOfficer',
        'group' => 'contact',
        'type' => 'text',
        'label' => 'Privacy contact name or role',
        'instructions' => 'A role ("Privacy Officer") outlasts a person.',
    ],
    [
        'key' => 'contact.responseDays',
        'group' => 'contact',
        'type' => 'text',
        'label' => 'Days to respond to a privacy request',
        'default' => '45',
    ],

    // -----------------------------------------------------------------------------------------
    // The site
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'site.name',
        'group' => 'website',
        'type' => 'text',
        'label' => 'Website name',
        'required' => true,
    ],
    [
        'key' => 'site.url',
        'group' => 'website',
        'type' => 'url',
        'label' => 'Website address',
        'required' => true,
    ],
    [
        'key' => 'site.kind',
        'group' => 'website',
        'type' => 'select',
        'label' => 'What kind of site is this?',
        'options' => [
            'informational' => 'Informational / brochure',
            'blog' => 'Blog or publication',
            'ecommerce' => 'Online store',
            'saas' => 'Software or web app',
            'marketplace' => 'Marketplace',
            'community' => 'Community or forum',
        ],
        'default' => 'informational',
    ],
    [
        'key' => 'site.hasAccounts',
        'group' => 'website',
        'type' => 'bool',
        'label' => 'Can visitors create accounts?',
    ],
    [
        'key' => 'site.hasUserContent',
        'group' => 'website',
        'type' => 'bool',
        'label' => 'Can users post content — comments, reviews, uploads?',
    ],
    [
        'key' => 'site.hasNewsletter',
        'group' => 'website',
        'type' => 'bool',
        'label' => 'Do you run a mailing list?',
    ],
    [
        'key' => 'site.sellsGoods',
        'group' => 'website',
        'type' => 'bool',
        'label' => 'Do you sell physical goods?',
    ],
    [
        'key' => 'site.sellsDigital',
        'group' => 'website',
        'type' => 'bool',
        'label' => 'Do you sell digital goods, downloads or subscriptions?',
    ],
    [
        'key' => 'site.hasSubscriptions',
        'group' => 'website',
        'type' => 'bool',
        'label' => 'Do you bill on a recurring basis?',
        'when' => ['answerTruthy' => ['site.sellsDigital']],
    ],

    // -----------------------------------------------------------------------------------------
    // What you collect
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'data.categories',
        'group' => 'data',
        'type' => 'multiselect',
        'label' => 'What personal information do you collect?',
        'instructions' => 'Tick everything that reaches your servers or your processors. Under-declaring is the failure mode that gets noticed.',
        'options' => [
            'identifiers' => 'Names, usernames, account identifiers',
            'contact' => 'Email addresses, phone numbers, postal addresses',
            'financial' => 'Payment card or bank details',
            'commercial' => 'Purchase and order history',
            'network' => 'IP address, browser and device information',
            'geolocation' => 'Approximate or precise location',
            'audiovisual' => 'Photos, audio or video you upload',
            'employment' => 'Employment or education history',
            'inferences' => 'Profiles and inferences drawn about you',
            'sensitive' => 'Sensitive information (precise location, health, race, religion, biometrics, contents of messages)',
        ],
        'default' => ['identifiers', 'contact', 'network'],
        'required' => true,
    ],
    [
        'key' => 'data.sources',
        'group' => 'data',
        'type' => 'multiselect',
        'label' => 'Where does it come from?',
        'options' => [
            'direct' => 'Directly from you, when you give it to us',
            'automatic' => 'Automatically, as you use the site',
            'thirdParty' => 'From third parties such as advertising and analytics partners',
            'public' => 'From publicly available sources',
        ],
        'default' => ['direct', 'automatic'],
    ],
    [
        'key' => 'data.purposes',
        'group' => 'data',
        'type' => 'multiselect',
        'label' => 'What do you use it for?',
        'options' => [
            'provide' => 'Providing and running the site',
            'accounts' => 'Creating and managing accounts',
            'orders' => 'Taking and fulfilling orders',
            'support' => 'Answering support requests',
            'marketing' => 'Marketing and promotional email',
            'advertising' => 'Advertising, including targeted advertising',
            'analytics' => 'Analytics and measuring how the site is used',
            'personalisation' => 'Personalising what you see',
            'security' => 'Security, fraud prevention and abuse detection',
            'legal' => 'Meeting legal obligations',
        ],
        'default' => ['provide', 'support', 'security', 'legal'],
        'required' => true,
    ],
    [
        'key' => 'data.retention',
        'group' => 'data',
        'type' => 'textarea',
        'label' => 'How long do you keep it?',
        'instructions' => 'One sentence per kind of record is plenty. Vague is fine; silent is not.',
        'default' => 'We keep personal information for as long as your account is active, and afterwards for as long as we need it to meet our legal, accounting and reporting obligations.',
    ],
    [
        'key' => 'data.security',
        'group' => 'security',
        'type' => 'textarea',
        'label' => 'What do you do to keep it safe?',
        'default' => 'We use encryption in transit, access controls, and regular review of who can reach personal information. No method of transmission or storage is completely secure, so we cannot promise absolute security.',
    ],
    [
        'key' => 'data.breachNotify',
        'group' => 'security',
        'type' => 'bool',
        'label' => 'Commit to notifying users of a data breach?',
        'default' => true,
    ],
    [
        'key' => 'data.internationalTransfer',
        'group' => 'data',
        'type' => 'bool',
        'label' => 'Is personal information stored or processed outside your own country?',
    ],

    // -----------------------------------------------------------------------------------------
    // Who you hand it to
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'sharing.recipients',
        'group' => 'sharing',
        'type' => 'multiselect',
        'label' => 'Who do you disclose personal information to?',
        'options' => [
            'processors' => 'Service providers acting on our instructions',
            'payment' => 'Payment processors',
            'analytics' => 'Analytics providers',
            'advertising' => 'Advertising and marketing partners',
            'affiliates' => 'Our affiliates and group companies',
            'legal' => 'Law enforcement and regulators, when required',
            'business' => 'A buyer, in a merger or sale of the business',
        ],
        'default' => ['processors', 'legal', 'business'],
    ],
    [
        'key' => 'sharing.vendors',
        'group' => 'sharing',
        'type' => 'table',
        'label' => 'Named third parties',
        'instructions' => 'Naming who you use is the single biggest difference between a policy that reads as honest and one that reads as boilerplate.',
        'columns' => [
            'name' => ['heading' => 'Provider', 'type' => 'singleline'],
            'purpose' => ['heading' => 'What they do for you', 'type' => 'singleline'],
            'url' => ['heading' => 'Their privacy policy', 'type' => 'singleline'],
        ],
    ],
    [
        'key' => 'sharing.sellsData',
        'group' => 'sharing',
        'type' => 'bool',
        'label' => 'Do you sell personal information?',
        'instructions' => 'Under the CCPA, "sell" is broad — sharing identifiers with an advertising network in exchange for anything of value usually counts.',
    ],
    [
        'key' => 'sharing.sharesForAds',
        'group' => 'sharing',
        'type' => 'bool',
        'label' => 'Do you share personal information for cross-context behavioural advertising?',
    ],
    [
        'key' => 'sharing.optOutUrl',
        'group' => 'sharing',
        'type' => 'url',
        'label' => 'Do Not Sell or Share opt-out link',
        'instructions' => 'Leave empty to point at your contact email instead.',
        'when' => ['answerTruthy' => ['sharing.sellsData', 'sharing.sharesForAds']],
    ],

    // -----------------------------------------------------------------------------------------
    // Rights and regimes
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'rights.california',
        'group' => 'rights',
        'type' => 'bool',
        'label' => 'Do you serve California residents?',
        'default' => true,
    ],
    [
        'key' => 'rights.usStates',
        'group' => 'rights',
        'type' => 'bool',
        'label' => 'Do you serve residents of other US states with privacy laws?',
        'instructions' => 'Virginia, Colorado, Connecticut, Utah, Texas, Oregon, Montana and the rest of the wave.',
        'default' => true,
    ],
    [
        'key' => 'rights.eu',
        'group' => 'rights',
        'type' => 'bool',
        'label' => 'Do you serve visitors in the EU or UK?',
        'instructions' => 'Toss covers the essentials. A business actually established in the EU wants a purpose-built GDPR document.',
    ],
    [
        'key' => 'rights.canada',
        'group' => 'rights',
        'type' => 'bool',
        'label' => 'Do you serve visitors in Canada?',
    ],
    [
        'key' => 'rights.honorsGpc',
        'group' => 'rights',
        'type' => 'bool',
        'label' => 'Do you honour Global Privacy Control signals?',
        'instructions' => 'California requires this of covered businesses. Toss can enforce it in the consent kit.',
        'default' => true,
    ],
    [
        'key' => 'rights.appealProcess',
        'group' => 'rights',
        'type' => 'bool',
        'label' => 'Offer an appeal if you refuse a privacy request?',
        'instructions' => 'Several state laws require one.',
        'default' => true,
    ],

    // -----------------------------------------------------------------------------------------
    // Children
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'children.audience',
        'group' => 'children',
        'type' => 'select',
        'label' => 'Is the site directed at children?',
        'options' => [
            'no' => 'No — general audience',
            'under13' => 'Yes, to children under 13',
            'teens' => 'Yes, to teenagers aged 13 to 17',
        ],
        'default' => 'no',
    ],
    [
        'key' => 'children.minimumAge',
        'group' => 'children',
        'type' => 'text',
        'label' => 'Minimum age to use the site',
        'default' => '13',
    ],
    [
        'key' => 'children.verifiableConsent',
        'group' => 'children',
        'type' => 'bool',
        'label' => 'Do you obtain verifiable parental consent?',
        'when' => ['answerIn' => ['children.audience' => ['under13']]],
    ],

    // -----------------------------------------------------------------------------------------
    // Cookies
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'cookies.uses',
        'group' => 'cookies',
        'type' => 'bool',
        'label' => 'Does the site set cookies beyond the strictly necessary ones?',
        'default' => true,
    ],
    [
        'key' => 'cookies.categories',
        'group' => 'cookies',
        'type' => 'multiselect',
        'label' => 'Which categories?',
        'options' => [
            'necessary' => 'Strictly necessary',
            'preferences' => 'Preferences',
            'analytics' => 'Analytics',
            'marketing' => 'Marketing and advertising',
        ],
        'default' => ['necessary', 'analytics'],
        'when' => ['answerTruthy' => ['cookies.uses']],
    ],
    [
        'key' => 'cookies.consentRequired',
        'group' => 'cookies',
        'type' => 'bool',
        'label' => 'Ask for consent before non-essential cookies?',
        'default' => true,
        'when' => ['answerTruthy' => ['cookies.uses']],
    ],

    // -----------------------------------------------------------------------------------------
    // Commerce
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'commerce.returnDays',
        'group' => 'commerce',
        'type' => 'text',
        'label' => 'Return window, in days',
        'default' => '30',
        'when' => ['answerTruthy' => ['site.sellsGoods']],
    ],
    [
        'key' => 'commerce.returnConditions',
        'group' => 'commerce',
        'type' => 'textarea',
        'label' => 'What condition must a return be in?',
        'default' => 'Unused, in its original condition, and in the packaging it arrived in.',
        'when' => ['answerTruthy' => ['site.sellsGoods']],
    ],
    [
        'key' => 'commerce.returnShippingPaidBy',
        'group' => 'commerce',
        'type' => 'select',
        'label' => 'Who pays return shipping?',
        'options' => [
            'customer' => 'The customer',
            'us' => 'We do',
            'depends' => 'We do if the item was faulty or wrong',
        ],
        'default' => 'depends',
        'when' => ['answerTruthy' => ['site.sellsGoods']],
    ],
    [
        'key' => 'commerce.nonReturnable',
        'group' => 'commerce',
        'type' => 'textarea',
        'label' => 'What cannot be returned?',
        'default' => 'Perishable goods, custom or personalised items, and gift cards.',
        'when' => ['answerTruthy' => ['site.sellsGoods']],
    ],
    [
        'key' => 'commerce.refundDays',
        'group' => 'commerce',
        'type' => 'text',
        'label' => 'Days to process a refund once received',
        'default' => '10',
        'when' => ['answerTruthy' => ['site.sellsGoods', 'site.sellsDigital']],
    ],
    [
        'key' => 'commerce.digitalRefundable',
        'group' => 'commerce',
        'type' => 'bool',
        'label' => 'Are digital goods refundable once downloaded or accessed?',
        'when' => ['answerTruthy' => ['site.sellsDigital']],
    ],
    [
        'key' => 'commerce.shipsFrom',
        'group' => 'commerce',
        'type' => 'text',
        'label' => 'Ships from',
        'when' => ['answerTruthy' => ['site.sellsGoods']],
    ],
    [
        'key' => 'commerce.processingDays',
        'group' => 'commerce',
        'type' => 'text',
        'label' => 'Order processing time, in business days',
        'default' => '1 to 2',
        'when' => ['answerTruthy' => ['site.sellsGoods']],
    ],
    [
        'key' => 'commerce.shippingRegions',
        'group' => 'commerce',
        'type' => 'text',
        'label' => 'Where do you ship?',
        'default' => 'the United States',
        'when' => ['answerTruthy' => ['site.sellsGoods']],
    ],
    [
        'key' => 'commerce.internationalDuties',
        'group' => 'commerce',
        'type' => 'bool',
        'label' => 'Do customers pay their own import duties?',
        'default' => true,
        'when' => ['answerTruthy' => ['site.sellsGoods']],
    ],

    // -----------------------------------------------------------------------------------------
    // Terms
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'terms.arbitration',
        'group' => 'terms',
        'type' => 'bool',
        'label' => 'Require binding arbitration for disputes?',
        'instructions' => 'Enforceability varies, and a consumer-facing arbitration clause is worth a lawyer’s eye.',
    ],
    [
        'key' => 'terms.classActionWaiver',
        'group' => 'terms',
        'type' => 'bool',
        'label' => 'Include a class action waiver?',
        'when' => ['answerTruthy' => ['terms.arbitration']],
    ],
    [
        'key' => 'terms.limitLiability',
        'group' => 'terms',
        'type' => 'bool',
        'label' => 'Include a limitation of liability?',
        'default' => true,
    ],
    [
        'key' => 'terms.liabilityCap',
        'group' => 'terms',
        'type' => 'text',
        'label' => 'Liability cap',
        'default' => 'the greater of one hundred US dollars or the amount you paid us in the twelve months before the claim',
        'when' => ['answerTruthy' => ['terms.limitLiability']],
    ],
    [
        'key' => 'terms.terminationGrounds',
        'group' => 'terms',
        'type' => 'textarea',
        'label' => 'When may you suspend or close an account?',
        'default' => 'If you break these terms, if we are required to by law, or if keeping the account open would put other users or the service at risk.',
        'when' => ['answerTruthy' => ['site.hasAccounts']],
    ],
    [
        'key' => 'terms.noticeOfChanges',
        'group' => 'terms',
        'type' => 'select',
        'label' => 'How will you tell people the terms changed?',
        'options' => [
            'posting' => 'By posting the new version, with a new effective date',
            'email' => 'By email to registered users',
            'both' => 'Both',
        ],
        'default' => 'both',
    ],
    // -----------------------------------------------------------------------------------------
    // Disclosures
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'disclosure.affiliate',
        'group' => 'disclosures',
        'type' => 'bool',
        'label' => 'Do you earn commission from affiliate links?',
    ],
    [
        'key' => 'disclosure.affiliatePrograms',
        'group' => 'disclosures',
        'type' => 'text',
        'label' => 'Which programmes?',
        'instructions' => 'The FTC wants the material connection named, not implied.',
        'when' => ['answerTruthy' => ['disclosure.affiliate']],
    ],
    [
        'key' => 'disclosure.sponsored',
        'group' => 'disclosures',
        'type' => 'bool',
        'label' => 'Do you publish sponsored or gifted content?',
    ],
    [
        'key' => 'disclosure.advice',
        'group' => 'disclosures',
        'type' => 'multiselect',
        'label' => 'Does the site touch on any of these?',
        'instructions' => 'Each one adds a "this is not professional advice" clause to the disclaimer.',
        'options' => [
            'medical' => 'Health or medical information',
            'legal' => 'Legal information',
            'financial' => 'Financial or investment information',
            'fitness' => 'Fitness or nutrition',
            'testimonials' => 'Testimonials or results claims',
        ],
    ],
    [
        'key' => 'disclosure.externalLinks',
        'group' => 'disclosures',
        'type' => 'bool',
        'label' => 'Do you link out to sites you do not control?',
        'default' => true,
    ],

    // -----------------------------------------------------------------------------------------
    // DMCA
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'dmca.agentName',
        'group' => 'dmca',
        'type' => 'text',
        'label' => 'Designated DMCA agent',
        'when' => ['answerTruthy' => ['site.hasUserContent']],
    ],
    [
        'key' => 'dmca.agentEmail',
        'group' => 'dmca',
        'type' => 'email',
        'label' => 'DMCA agent email',
        'when' => ['answerTruthy' => ['site.hasUserContent']],
    ],
    [
        'key' => 'dmca.registered',
        'group' => 'dmca',
        'type' => 'bool',
        'label' => 'Is the agent registered with the US Copyright Office?',
        'instructions' => 'Safe harbour under §512 depends on it. Toss will flag this if the policy exists and the answer is no.',
        'when' => ['answerTruthy' => ['site.hasUserContent']],
    ],

    // -----------------------------------------------------------------------------------------
    // Licence, for the EULA
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'eula.productName',
        'group' => 'licence',
        'type' => 'text',
        'label' => 'Licensed product name',
    ],
    [
        'key' => 'eula.licenceType',
        'group' => 'licence',
        'type' => 'select',
        'label' => 'Licence type',
        'options' => [
            'personal' => 'Personal, single user',
            'seat' => 'Per seat',
            'site' => 'Per site or installation',
            'unlimited' => 'Unlimited within the organisation',
        ],
        'default' => 'seat',
    ],
    [
        'key' => 'eula.perpetual',
        'group' => 'licence',
        'type' => 'bool',
        'label' => 'Is the licence perpetual?',
    ],
    [
        'key' => 'eula.updatesIncluded',
        'group' => 'licence',
        'type' => 'text',
        'label' => 'How long are updates included?',
        'default' => 'twelve months from purchase',
    ],
];
