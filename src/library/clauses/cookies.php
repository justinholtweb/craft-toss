<?php

/**
 * Cookie policy clauses.
 *
 * The table of actual cookies is generated from `toss_scripts`, not written — a hand-maintained
 * cookie table is wrong within a month of being written, and a cookie policy that lists cookies
 * the site no longer sets is evidence that nobody is reading it.
 *
 * Returns array<int, array<string, mixed>>.
 */

$updated = '2026-08-19';

return [
    [
        'key' => 'cookies.intro',
        'policyTypes' => ['cookies'],
        'order' => 100,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'What cookies are',
        'body' => '<p>A cookie is a small file a website asks your browser to keep. It lets the site remember something between one page and the next — that you are signed in, what is in your basket, which language you chose. Some cookies are set by us; some are set by companies whose services we use.</p>'
            . '<p>This policy covers cookies and the technologies that do the same job: local storage, pixels, and software development kits.</p>',
    ],
    [
        'key' => 'cookies.categories',
        'policyTypes' => ['cookies'],
        'order' => 200,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'The categories we use',
        'generator' => 'cookieCategories',
        'body' => '',
    ],
    [
        'key' => 'cookies.table',
        'policyTypes' => ['cookies'],
        'order' => 300,
        'version' => '1.0.0',
        'updated' => $updated,
        'heading' => 'The cookies we set',
        'generator' => 'cookieTable',
        'body' => '',
    ],
    [
        'key' => 'cookies.consent',
        'policyTypes' => ['cookies'],
        'order' => 400,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerTruthy' => ['cookies.consentRequired']],
        'required' => true,
        'heading' => 'Your choice',
        'body' => '<p>Strictly necessary cookies are set as soon as you arrive, because the site cannot work without them. Everything else waits until you say yes.</p>'
            . '<p>You can change your mind at any time[[ — {{ cookies.preferencesLink }}]]. Withdrawing consent stops the cookies in that category being set from then on; it does not reach back and delete what your browser already holds, which you can clear yourself in your browser settings.</p>',
    ],
    [
        'key' => 'cookies.noConsent',
        'policyTypes' => ['cookies'],
        'order' => 400,
        'version' => '1.0.0',
        'updated' => $updated,
        'when' => ['answerFalsy' => ['cookies.consentRequired']],
        'heading' => 'Your choice',
        'body' => '<p>Every browser lets you block or delete cookies, usually under Privacy or Settings. Blocking the strictly necessary ones will stop parts of {{ site.name }} working, which is the trade you are making.</p>',
    ],
    [
        'key' => 'cookies.browser',
        'policyTypes' => ['cookies'],
        'order' => 500,
        'version' => '1.0.0',
        'updated' => $updated,
        'heading' => 'Managing cookies in your browser',
        'body' => '<p>Each browser handles this differently, and the menus move. Search your browser\'s help for "cookies" and you will find the current instructions for Chrome, Safari, Firefox and Edge. Most browsers also offer a private window that discards cookies when you close it.</p>',
    ],
    [
        'key' => 'cookies.changes',
        'policyTypes' => ['cookies'],
        'order' => 600,
        'version' => '1.0.0',
        'updated' => $updated,
        'required' => true,
        'heading' => 'Changes to this policy',
        'body' => '<p>We update this policy when the cookies we set change. This version took effect on {{ policy.effectiveDate }}[[, and is version {{ policy.version }}]].</p>',
    ],
];
