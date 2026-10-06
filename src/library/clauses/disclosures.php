<?php

/**
 * Disclaimer and affiliate disclosure clauses.
 *
 * The FTC's position on endorsements is that a disclosure has to be clear, near the claim, and
 * hard to miss — which is why Toss ships an endorsement *kit* that puts a line at the top of the
 * post as well as this page. A disclosure that only exists on a linked page has, in the FTC's
 * words, been placed where consumers will not see it.
 *
 * Returns array<int, array<string, mixed>>.
 */

$updated = '2026-08-19';

return [
    [
        'key' => 'disclaimer.general',
        'policyTypes' => ['disclaimer'],
        'order' => 100,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'General',
        'body' => '<p>The information on {{ site.name }} is published in good faith and for general information only. {{ company.display }} makes no warranty about how complete, accurate, reliable or current it is. Anything you do on the basis of what you read here is strictly at your own risk.</p>',
    ],
    [
        'key' => 'disclaimer.medical',
        'policyTypes' => ['disclaimer'],
        'order' => 200,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerIn' => ['disclosure.advice' => ['medical']]],
        'heading' => 'Not medical advice',
        'body' => '<p>Nothing on {{ site.name }} is medical advice, and reading it does not create a doctor-patient relationship. Talk to a qualified health professional about your own situation. Never delay seeking medical advice, or disregard advice you have been given, because of something you read here. If you think you have a medical emergency, call your doctor or emergency services.</p>',
    ],
    [
        'key' => 'disclaimer.legal',
        'policyTypes' => ['disclaimer'],
        'order' => 210,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerIn' => ['disclosure.advice' => ['legal']]],
        'heading' => 'Not legal advice',
        'body' => '<p>Nothing on {{ site.name }} is legal advice, and reading it does not make us your lawyers. Law varies by jurisdiction and changes; a general article cannot account for your facts. Talk to a lawyer licensed where you are.</p>',
    ],
    [
        'key' => 'disclaimer.financial',
        'policyTypes' => ['disclaimer'],
        'order' => 220,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerIn' => ['disclosure.advice' => ['financial']]],
        'heading' => 'Not financial advice',
        'body' => '<p>Nothing on {{ site.name }} is financial, investment or tax advice, and it is not a recommendation to buy or sell anything. Past performance does not predict future results, and investments can lose value. Talk to a licensed adviser who knows your circumstances.</p>',
    ],
    [
        'key' => 'disclaimer.fitness',
        'policyTypes' => ['disclaimer'],
        'order' => 230,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerIn' => ['disclosure.advice' => ['fitness']]],
        'heading' => 'Fitness and nutrition',
        'body' => '<p>Exercise and dietary information on {{ site.name }} is general. Talk to a doctor before starting a new programme, particularly if you have a condition, are pregnant, or are taking medication. Stop and seek help if something hurts.</p>',
    ],
    [
        'key' => 'disclaimer.testimonials',
        'policyTypes' => ['disclaimer'],
        'order' => 240,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerIn' => ['disclosure.advice' => ['testimonials']]],
        'heading' => 'Testimonials and results',
        'body' => '<p>Testimonials on {{ site.name }} are the honest experience of the people who gave them. They are individual results, not an average and not a promise. What happened for somebody else may not happen for you.</p>',
    ],
    [
        'key' => 'disclaimer.errors',
        'policyTypes' => ['disclaimer'],
        'order' => 300,
        'version' => '1.0.0',
        'updated' => $updated,
        'heading' => 'Errors and omissions',
        'body' => '<p>We try to keep {{ site.name }} accurate and current, and we still get things wrong. If you spot a mistake, tell us at <a href="mailto:{{ contact.email }}">{{ contact.email }}</a> and we will correct it.</p>',
    ],
    [
        'key' => 'disclaimer.affiliate',
        'policyTypes' => ['disclaimer', 'affiliate'],
        'order' => 100,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['disclosure.affiliate']],
        'required' => true,
        'heading' => 'Affiliate links',
        'body' => '<p>Some links on {{ site.name }} are affiliate links. If you buy something after clicking one, we may earn a commission, at no extra cost to you.[[ We take part in {{ disclosure.affiliatePrograms }}.]]</p>'
            . '<p>Commission does not buy a good review. We recommend what we would recommend anyway, and where we would not recommend something we say so.</p>',
    ],
    [
        'key' => 'disclaimer.sponsored',
        'policyTypes' => ['disclaimer', 'affiliate'],
        'order' => 150,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['disclosure.sponsored']],
        'required' => true,
        'heading' => 'Sponsored and gifted content',
        'body' => '<p>Some content on {{ site.name }} is sponsored, or covers products we were given. Where that is the case we label it on the page itself, at the top, so you know before you read rather than after.</p>'
            . '<p>Being paid or gifted does not give anybody approval over what we write.</p>',
    ],
    [
        'key' => 'affiliate.ftc',
        'policyTypes' => ['affiliate'],
        'order' => 200,
        'version' => '1.0.0',
        'updated' => $updated,
        'heading' => 'Why we tell you this',
        'body' => '<p>The US Federal Trade Commission requires anyone endorsing a product to disclose a material connection to the seller — commission, payment, free product, employment. This page, and the notice we put on individual posts, are how we do that.</p>',
    ],
];
