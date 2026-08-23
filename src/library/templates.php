<?php

/**
 * Sentence templates for derived facts.
 *
 * A `select` answer is a key, not a sentence, and the sentence it becomes belongs here rather
 * than in a `match` buried in a service — an editor who disagrees with the wording should be able
 * to find it, and a translator should be able to translate it.
 *
 * Keyed by derived fact, then by the answer that selects the sentence. `default` is used when
 * nothing matches, which is what happens on a fresh install before the questionnaire is touched.
 *
 * @var array<string, array<string, string>>
 */

return [
    'commerce.returnShippingSentence' => [
        'customer' => 'You pay return postage, unless the item was faulty or we sent the wrong thing.',
        'us' => 'We pay return postage. Ask us for a label rather than buying one yourself.',
        'depends' => 'If the item was faulty, damaged or not what you ordered, we pay return postage and will send you a label. Otherwise it is yours to pay, and the original postage is not refunded.',
        'default' => 'Ask us about return postage when you start the return.',
    ],
    'commerce.digitalRefundSentence' => [
        'yes' => 'Digital goods are refundable within {{ commerce.refundDays }} days of purchase, whether or not you have downloaded them.',
        'no' => 'Digital goods are not refundable once downloaded or accessed, because they cannot be returned. If you have not downloaded it, ask us and we will refund it.',
        'default' => 'Ask us about a refund on a digital purchase and we will look at it.',
    ],
    'terms.changeSentence' => [
        'posting' => 'We may change these terms. When we do, we post the new version here with a new effective date.',
        'email' => 'We may change these terms. When we do, we email registered users before the change takes effect.',
        'both' => 'We may change these terms. When we do, we post the new version here with a new effective date, and email registered users before it takes effect.',
        'default' => 'We may change these terms, and we will post the new version here with a new effective date.',
    ],
    'eula.grantSentence' => [
        'personal' => 'We grant you a non-exclusive, non-transferable licence to use {{ eula.product }} yourself, on the computers you personally use.',
        'seat' => 'We grant you a non-exclusive, non-transferable licence to use {{ eula.product }} for the number of seats you bought. Each person using it needs a seat.',
        'site' => 'We grant you a non-exclusive, non-transferable licence to install and use {{ eula.product }} on the number of sites or installations you bought.',
        'unlimited' => 'We grant you a non-exclusive, non-transferable licence to use {{ eula.product }} throughout your organisation, without limit on users or installations.',
        'default' => 'We grant you a non-exclusive, non-transferable licence to use {{ eula.product }} on the terms you bought it under.',
    ],
    'children.consentSentence' => [
        'yes' => 'Before we collect personal information from a child under 13, we obtain verifiable consent from a parent or guardian, and we tell them what we will collect and what we will do with it.',
        'no' => 'We do not currently obtain verifiable parental consent, so we limit what we collect from children under 13 to what the law permits without it.',
        'default' => '',
    ],
];
