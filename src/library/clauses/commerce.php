<?php

/**
 * Return, refund, shipping and DMCA clauses.
 *
 * The refund clauses are the ones a customer actually reads, usually while annoyed, so they lead
 * with the number: how many days, who pays postage, what cannot come back.
 *
 * Returns array<int, array<string, mixed>>.
 */

$updated = '2026-08-19';

return [
    // -----------------------------------------------------------------------------------------
    // Returns and refunds
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'refund.window',
        'policyTypes' => ['refund'],
        'order' => 100,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'when' => ['answerTruthy' => ['site.sellsGoods']],
        'heading' => 'The return window',
        'body' => '<p>You have {{ commerce.returnDays }} days from delivery to return an item. To be accepted it must be: {{ commerce.returnConditions }}</p>'
            . '<p>Start a return by emailing <a href="mailto:{{ contact.email }}">{{ contact.email }}</a> with your order number. We will send you the return address and, where one is needed, a return authorisation. Items sent back without starting a return may not be accepted.</p>',
    ],
    [
        'key' => 'refund.nonReturnable',
        'policyTypes' => ['refund'],
        'order' => 200,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerFilled' => ['commerce.nonReturnable']],
        'heading' => 'What cannot be returned',
        'body' => '<p>The following cannot be returned: {{ commerce.nonReturnable }}</p>'
            . '<p>This does not affect your rights if an item arrives faulty, damaged or not what you ordered — that is always our problem to fix, whatever the item is.</p>',
    ],
    [
        'key' => 'refund.shipping',
        'policyTypes' => ['refund'],
        'order' => 300,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['site.sellsGoods']],
        'heading' => 'Who pays for return postage',
        'body' => '<p>{{ commerce.returnShippingSentence }}</p>'
            . '<p>Until it reaches us the item is your responsibility, so use a tracked service for anything valuable.</p>',
    ],
    [
        'key' => 'refund.processing',
        'policyTypes' => ['refund'],
        'order' => 400,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Refunds',
        'body' => '<p>Once we have the return and have checked it, we refund to the payment method you used, within {{ commerce.refundDays }} business days. Your bank or card issuer may take a few days more to show it, which is out of our hands.</p>'
            . '<p>If a refund has not arrived after that, check with your bank first, then email <a href="mailto:{{ contact.email }}">{{ contact.email }}</a> and we will chase it.</p>',
    ],
    [
        'key' => 'refund.faulty',
        'policyTypes' => ['refund'],
        'order' => 500,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['site.sellsGoods']],
        'heading' => 'Damaged, faulty or wrong items',
        'body' => '<p>Check your order when it arrives. If something is damaged, faulty, or not what you ordered, email <a href="mailto:{{ contact.email }}">{{ contact.email }}</a> with a photograph and we will put it right — replacement or refund, your choice — and we pay the postage.</p>',
    ],
    [
        'key' => 'refund.digital',
        'policyTypes' => ['refund'],
        'order' => 600,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['site.sellsDigital']],
        'heading' => 'Digital goods',
        'body' => '<p>{{ commerce.digitalRefundSentence }}</p>'
            . '<p>If a download will not work, tell us before asking for a refund — most of the time it is something we can fix in an hour.</p>',
    ],
    [
        'key' => 'refund.subscriptions',
        'policyTypes' => ['refund'],
        'order' => 700,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['site.hasSubscriptions']],
        'heading' => 'Subscriptions',
        'body' => '<p>Cancelling a subscription stops the next renewal. We do not refund the period you are in by default, though if you cancel within a few days of a renewal you did not expect, write to us — we would rather sort it out than argue about it.</p>',
    ],

    // -----------------------------------------------------------------------------------------
    // Shipping
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'shipping.processing',
        'policyTypes' => ['shipping'],
        'order' => 100,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Processing time',
        'body' => '<p>Orders are processed in {{ commerce.processingDays }} business days[[, and ship from {{ commerce.shipsFrom }}]]. Orders placed at a weekend or on a public holiday start on the next working day.</p>'
            . '<p>If something is going to take longer than that, we will email you rather than letting you wonder.</p>',
    ],
    [
        'key' => 'shipping.destinations',
        'policyTypes' => ['shipping'],
        'order' => 200,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Where we ship',
        'body' => '<p>We ship to {{ commerce.shippingRegions }}. Rates and available services are shown at checkout before you pay, and delivery estimates are the carrier\'s, not a guarantee.</p>',
    ],
    [
        'key' => 'shipping.duties',
        'policyTypes' => ['shipping'],
        'order' => 300,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['commerce.internationalDuties']],
        'heading' => 'Customs, duties and taxes',
        'body' => '<p>International orders may attract import duties and taxes, charged by the destination country and payable by you. We cannot calculate them in advance and we cannot refund them. Carriers sometimes add a handling fee of their own on top.</p>'
            . '<p>Refusing a parcel to avoid duty does not produce a full refund — the outbound and return carriage still cost what they cost.</p>',
    ],
    [
        'key' => 'shipping.lost',
        'policyTypes' => ['shipping'],
        'order' => 400,
        'version' => '1.0.0',
        'updated' => $updated,
        'heading' => 'Late, lost and damaged parcels',
        'body' => '<p>Tracking is emailed when the parcel leaves us. If it stops moving for a week, or arrives damaged, email <a href="mailto:{{ contact.email }}">{{ contact.email }}</a> and we will open a claim with the carrier and sort you out. Do not wait for the carrier to reply to you — most carriers only accept claims from the sender.</p>'
            . '<p>We are not responsible for a parcel delivered to an address you gave us incorrectly, though we will help you chase it.</p>',
    ],

    // -----------------------------------------------------------------------------------------
    // DMCA
    // -----------------------------------------------------------------------------------------
    [
        'key' => 'dmca.intro',
        'policyTypes' => ['dmca'],
        'order' => 100,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Copyright complaints',
        'body' => '<p>{{ company.display }} respects copyright and responds to notices that comply with the Digital Millennium Copyright Act. If you own a copyright and believe material on {{ site.name }} infringes it, send a notice to our designated agent.</p>',
    ],
    [
        'key' => 'dmca.agent',
        'policyTypes' => ['dmca'],
        'order' => 200,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Designated agent',
        'body' => '<p>Notices go to:</p>'
            . '<p>[[{{ dmca.agentName }}<br>]]{{ company.display }}<br><a href="mailto:{{ dmca.email }}">{{ dmca.email }}</a></p>'
            . '{{ company.addressBlock }}',
    ],
    [
        'key' => 'dmca.notice',
        'policyTypes' => ['dmca'],
        'order' => 300,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'What a notice must contain',
        'body' => '<p>To be effective under §512(c)(3), a notice must include all of the following:</p>'
            . '<ol>'
            . '<li>A physical or electronic signature of the copyright owner, or someone authorised to act for them.</li>'
            . '<li>Identification of the copyrighted work you say has been infringed.</li>'
            . '<li>Identification of the material you say is infringing, with enough detail — a URL is best — for us to find it.</li>'
            . '<li>Your address, telephone number and email address.</li>'
            . '<li>A statement that you believe in good faith that the use is not authorised by the copyright owner, its agent, or the law.</li>'
            . '<li>A statement that the information in the notice is accurate, and, under penalty of perjury, that you are authorised to act for the copyright owner.</li>'
            . '</ol>'
            . '<p>A notice missing these may not have legal effect, and we may not act on it. Misrepresenting that material is infringing can make you liable for damages under §512(f), so make sure of your ground first.</p>',
    ],
    [
        'key' => 'dmca.counter',
        'policyTypes' => ['dmca'],
        'order' => 400,
        'version' => '1.0.0',
        'updated' => $updated,
        'heading' => 'Counter-notices',
        'body' => '<p>If your material was removed and you believe that was a mistake or a misidentification, you may send a counter-notice to the same address. It must include your signature, the material and where it was, a statement under penalty of perjury that you believe in good faith it was removed by mistake, and your name, address and telephone number, along with your consent to the jurisdiction of the federal court for your district.</p>'
            . '<p>We will pass a valid counter-notice to whoever complained. If they do not go to court within ten business days, we may put the material back.</p>',
    ],
    [
        'key' => 'dmca.repeat',
        'policyTypes' => ['dmca'],
        'order' => 500,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Repeat infringers',
        'body' => '<p>We close the accounts of people who repeatedly infringe copyright. This is not discretionary — the safe harbour that protects us depends on having such a policy and actually following it.</p>',
    ],
];
