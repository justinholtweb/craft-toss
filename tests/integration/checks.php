<?php
/**
 * Toss integration checks.
 *
 * Run inside the plugin-testing container, from the site root:
 *
 *     ddev exec php /var/www/craft-toss/tests/integration/checks.php
 *
 * Covers what fixtures cannot: the two little languages the clauses are written in, the condition
 * evaluator against a real questionnaire, whole policies compiled end to end, element saves
 * through Craft, the version and acceptance records that are the point of the plugin, and the
 * consent gate that is the point of the kits.
 *
 * Idempotent and self-cleaning. Cleanup runs from a shutdown handler rather than off the end of
 * the script, so a fatal halfway through still restores the questionnaire, the script inventory,
 * the settings and the edition — otherwise the next run fails for a reason that has nothing to do
 * with the code.
 */

$root = getcwd();
require $root . '/bootstrap.php';

/** @var craft\console\Application $app */
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';

// Plugin modules are instantiated lazily, so `Plugin::getInstance()` is null until something has
// asked the plugins service for them. Nothing else here would, and the failure it causes reads
// exactly like the plugin is not installed.
Craft::$app->getPlugins()->loadPlugins();

use craft\helpers\Json;
use justinholtweb\toss\elements\Policy;
use justinholtweb\toss\helpers\Conditions;
use justinholtweb\toss\kits\AgreementKit;
use justinholtweb\toss\kits\CookieConsentKit;
use justinholtweb\toss\kits\CookieNoticeKit;
use justinholtweb\toss\kits\EndorsementKit;
use justinholtweb\toss\kits\FooterLinksKit;
use justinholtweb\toss\kits\UpdateNoticeKit;
use justinholtweb\toss\models\Finding;
use justinholtweb\toss\models\ScriptEntry;
use justinholtweb\toss\models\Settings;
use justinholtweb\toss\Plugin;
use justinholtweb\toss\records\AcceptanceRecord;
use justinholtweb\toss\records\ScriptRecord;
use justinholtweb\toss\records\VersionRecord;
use justinholtweb\toss\twig\Extension;

$passed = 0;
$failed = 0;
$failures = [];

function check(string $label, callable $test): void
{
    global $passed, $failed, $failures;

    try {
        $result = $test();

        if ($result === true) {
            $passed++;
            echo "  ✓ $label\n";

            return;
        }

        $failed++;
        $detail = is_string($result) ? $result : 'returned ' . var_export($result, true);
        $failures[] = "$label — $detail";
        echo "  ✗ $label\n    $detail\n";
    } catch (Throwable $e) {
        $failed++;
        $failures[] = $label . ' — ' . $e->getMessage();
        echo "  ✗ $label\n    " . get_class($e) . ': ' . $e->getMessage()
            . "\n    " . $e->getFile() . ':' . $e->getLine() . "\n";
    }
}

function section(string $name): void
{
    echo "\n$name\n";
}

/** @var Plugin|null $plugin */
$plugin = Craft::$app->getPlugins()->getPlugin('toss');

if (!$plugin instanceof Plugin) {
    // A run that died partway through can leave the plugin disabled in project config, and the
    // symptom — every check erroring on a null plugin — reads like the code is broken rather than
    // the environment. Put it back rather than reporting a lie.
    Craft::$app->getPlugins()->enablePlugin('toss');
    $plugin = Craft::$app->getPlugins()->getPlugin('toss');
}

if (!$plugin instanceof Plugin) {
    echo "Toss is not installed in this environment.\n";
    exit(1);
}

$siteId = Craft::$app->getSites()->getPrimarySite()->id;

// ---------------------------------------------------------------------------------------------
// Save everything we are about to disturb, and put it back whatever happens.
// ---------------------------------------------------------------------------------------------

$originalAnswers = $plugin->questionnaire->stored(null);
$originalSiteAnswers = $plugin->questionnaire->stored($siteId);
$originalEdition = $plugin->edition;
$originalSettings = $plugin->getSettings()->toArray();
$createdPolicyIds = [];
$createdScriptIds = [];

register_shutdown_function(function() use ($plugin, $originalAnswers, $originalSiteAnswers, $originalEdition, $originalSettings, $siteId, &$createdPolicyIds, &$createdScriptIds) {
    foreach ($createdPolicyIds as $id) {
        $policy = Craft::$app->getElements()->getElementById($id, Policy::class);

        if ($policy) {
            Craft::$app->getElements()->deleteElement($policy, true);
        }
    }

    foreach ($createdScriptIds as $id) {
        ScriptRecord::deleteAll(['id' => $id]);
    }

    $plugin->questionnaire->save($originalAnswers, null);
    $plugin->questionnaire->save($originalSiteAnswers, $siteId);
    $plugin->questionnaire->flush();

    Craft::$app->getPlugins()->savePluginSettings($plugin, $originalSettings);

    if ($plugin->edition !== $originalEdition) {
        Craft::$app->getPlugins()->switchEdition('toss', $originalEdition);
    }

    // Project config writes are buffered until the end of a request, and a bare script has no end
    // of request. `saveModifiedConfigData()` persists to the `projectconfig` table; `flush()` is
    // the pair that also writes `config/project/*.yaml`.
    $projectConfig = Craft::$app->getProjectConfig();
    $persist = static function() use ($projectConfig) {
        if (method_exists($projectConfig, 'flush')) {
            $projectConfig->flush();
        } else {
            $projectConfig->saveModifiedConfigData();
        }
    };

    $persist();

    // …and then leave the plugin enabled, in its own flush. Switching edition twice in one script
    // can land a stale `enabled: false` in the table even when the file says otherwise, after
    // which every CP screen 404s and the next run reports "not installed" for a reason that has
    // nothing to do with the code. Writing it last, separately, is what makes it stick.
    Craft::$app->getPlugins()->enablePlugin('toss');
    $persist();

    echo "\n(cleaned up)\n";
});

Craft::$app->getPlugins()->switchEdition('toss', Plugin::EDITION_PRO);

// A complete-enough questionnaire for everything downstream.
$answers = [
    'company.name' => 'Acme Widgets, Inc.',
    'company.tradingName' => 'Acme',
    'company.street' => '1 Test Street',
    'company.city' => 'Charlotte',
    'company.state' => 'NC',
    'company.postalCode' => '28202',
    'company.country' => 'United States',
    'company.governingState' => 'North Carolina',
    'company.governingCountry' => 'United States',
    'contact.email' => 'legal@example.com',
    'contact.phone' => '+1 555 0100',
    'contact.responseDays' => '45',
    'site.name' => 'Acme',
    'site.url' => 'https://example.com',
    'site.kind' => 'ecommerce',
    'site.hasAccounts' => true,
    'site.hasUserContent' => true,
    'site.sellsGoods' => true,
    'site.sellsDigital' => true,
    'site.hasSubscriptions' => true,
    'site.hasNewsletter' => true,
    'data.categories' => ['identifiers', 'contact', 'network', 'financial'],
    'data.sources' => ['direct', 'automatic'],
    'data.purposes' => ['provide', 'orders', 'security'],
    'data.retention' => 'As long as your account is open.',
    'data.security' => 'Encryption in transit and access controls.',
    'data.breachNotify' => true,
    'sharing.recipients' => ['processors', 'payment', 'legal'],
    'sharing.vendors' => [
        ['name' => 'Stripe', 'purpose' => 'Payments', 'url' => 'https://stripe.com/privacy'],
    ],
    'sharing.sellsData' => false,
    'sharing.sharesForAds' => false,
    'rights.california' => true,
    'rights.usStates' => true,
    'rights.honorsGpc' => true,
    'rights.appealProcess' => true,
    'children.audience' => 'no',
    'children.minimumAge' => '13',
    'cookies.uses' => true,
    'cookies.categories' => ['necessary', 'analytics'],
    'cookies.consentRequired' => true,
    'commerce.returnDays' => '30',
    'commerce.returnConditions' => 'Unused and in its original packaging.',
    'commerce.returnShippingPaidBy' => 'depends',
    'commerce.nonReturnable' => 'Gift cards.',
    'commerce.refundDays' => '10',
    'commerce.digitalRefundable' => false,
    'commerce.processingDays' => '1 to 2',
    'commerce.shippingRegions' => 'the United States',
    'commerce.internationalDuties' => true,
    'terms.limitLiability' => true,
    'terms.liabilityCap' => 'one hundred US dollars',
    'terms.terminationGrounds' => 'If you break these terms.',
    'terms.noticeOfChanges' => 'both',
    'disclosure.affiliate' => true,
    'disclosure.affiliatePrograms' => 'the Amazon Associates programme',
    'disclosure.advice' => ['medical'],
    'disclosure.externalLinks' => true,
    'dmca.agentName' => 'Pat Agent',
    'dmca.agentEmail' => 'dmca@example.com',
    'dmca.registered' => true,
    'eula.productName' => 'Acme Pro',
    'eula.licenceType' => 'seat',
    'eula.updatesIncluded' => 'twelve months',
];

$plugin->questionnaire->save($answers, null);
$plugin->questionnaire->save([], $siteId);
$plugin->questionnaire->flush();

// ---------------------------------------------------------------------------------------------
section('Library');
// ---------------------------------------------------------------------------------------------

check('the questionnaire loads', fn() => count($plugin->library->questions()) > 50 ?: 'only ' . count($plugin->library->questions()));

check('every question has a group, a type and a label', function() use ($plugin) {
    foreach ($plugin->library->questions() as $key => $question) {
        if ($question->group === '' || $question->type === '' || $question->label === '') {
            return "“$key” is incomplete";
        }
    }

    return true;
});

check('the clause library loads', fn() => count($plugin->library->clauses()) > 50 ?: 'only ' . count($plugin->library->clauses()));

check('clauses come back in order', function() use ($plugin) {
    $last = -1;

    foreach ($plugin->library->clauses() as $clause) {
        if ($clause->order < $last) {
            return 'out of order at ' . $clause->key;
        }

        $last = $clause->order;
    }

    return true;
});

check('the library reports no structural problems', function() use ($plugin) {
    $problems = $plugin->library->problems();

    return $problems === [] ?: implode(' | ', $problems);
});

check('every policy type has clauses', function() use ($plugin) {
    foreach ($plugin->library->types() as $key => $definition) {
        if (!empty($definition['custom'])) {
            continue;
        }

        if ($plugin->library->clausesFor($key) === []) {
            return "$key has none";
        }
    }

    return true;
});

check('exactly two types are in the free edition', fn() => $plugin->library->liteTypes() === ['privacy', 'terms']
    ?: implode(',', $plugin->library->liteTypes()));

check('the library version is stable across calls', function() use ($plugin) {
    $a = $plugin->library->version();
    $b = (new justinholtweb\toss\services\Library())->version();

    return $a === $b ?: "$a vs $b";
});

check('the library version names a date', fn() => (bool)preg_match('/^\d{4}-\d{2}-\d{2}\./', $plugin->library->version())
    ?: $plugin->library->version());

check('every script preset declares a category and a placement', function() use ($plugin) {
    foreach ($plugin->library->scriptPresets() as $key => $preset) {
        if (empty($preset['category']) || empty($preset['placement'])) {
            return "$key is incomplete";
        }
    }

    return true;
});

check('no preset with code is filed as strictly necessary unless it truly is', function() use ($plugin) {
    // The three that are: cookieless analytics, Stripe.js and reCAPTCHA. Anything else in the
    // necessary category would be a tag escaping the consent gate.
    $allowed = ['plausible', 'fathom', 'stripe', 'recaptcha'];

    foreach ($plugin->library->scriptPresets() as $key => $preset) {
        if ($preset['category'] === 'necessary' && !in_array($key, $allowed, true)) {
            return "$key claims to be necessary";
        }
    }

    return true;
});

check('raw facts are a closed list', fn() => count($plugin->library->rawFacts()) <= 6
    ?: implode(',', $plugin->library->rawFacts()));

// ---------------------------------------------------------------------------------------------
section('Conditions');
// ---------------------------------------------------------------------------------------------

$facts = ['a' => true, 'b' => false, 'c' => 'yes', 'd' => '', 'e' => ['x', 'y'], 'f' => []];

check('answerTruthy is any', fn() => Conditions::evaluate(['answerTruthy' => ['b', 'a']], $facts) === true);
check('answerTruthy is false when none are', fn() => Conditions::evaluate(['answerTruthy' => ['b', 'd']], $facts) === false);
check('answerFalsy is none — the exact complement', fn() => Conditions::evaluate(['answerFalsy' => ['b', 'd']], $facts) === true);
check('answerFalsy is false when any is truthy', fn() => Conditions::evaluate(['answerFalsy' => ['b', 'a']], $facts) === false);
check('answerFilled sees a non-empty array', fn() => Conditions::evaluate(['answerFilled' => ['e']], $facts) === true);
check('answerFilled ignores an empty array', fn() => Conditions::evaluate(['answerFilled' => ['f']], $facts) === false);
check('answerEmpty is the complement of answerFilled', fn() => Conditions::evaluate(['answerEmpty' => ['d', 'f']], $facts) === true);
check('answerIn matches inside a multiselect', fn() => Conditions::evaluate(['answerIn' => ['e' => ['y']]], $facts) === true);
check('answerIn misses when nothing intersects', fn() => Conditions::evaluate(['answerIn' => ['e' => ['z']]], $facts) === false);
check('named conditions are ANDed', fn() => Conditions::evaluate(['answerTruthy' => ['a'], 'answerFalsy' => ['a']], $facts) === false);
check('regime is any', fn() => Conditions::evaluate(['regime' => ['ccpa', 'gdpr']], $facts, ['gdpr']) === true);
check('regimeNone is none', fn() => Conditions::evaluate(['regimeNone' => ['ccpa', 'gdpr']], $facts, ['pipeda']) === true);
check('policyType gates on the document being built', fn() => Conditions::evaluate(['policyType' => ['terms']], $facts, [], 'terms') === true);
check('an empty condition passes', fn() => Conditions::evaluate([], $facts) === true && Conditions::evaluate(null, $facts) === true);

check('an unknown condition name fails closed', function() use ($facts) {
    // A typo in a data file must not put a clause on a page it was written to stay off.
    return Conditions::evaluate(['answerTrythy' => ['a']], $facts) === false;
});

check('"0" is a truthy answer', fn() => Conditions::isTruthy('0') === true);
check('"no" is not', fn() => Conditions::isTruthy('no') === false);
check('dotted lookup falls back to nesting', fn() => Conditions::get(['x' => ['y' => 'z']], 'x.y') === 'z');
check('a flat key wins over nesting', fn() => Conditions::get(['x.y' => 'flat', 'x' => ['y' => 'nested']], 'x.y') === 'flat');

// ---------------------------------------------------------------------------------------------
section('Questionnaire');
// ---------------------------------------------------------------------------------------------

check('answers come back', fn() => $plugin->questionnaire->answers($siteId)['company.name'] === 'Acme Widgets, Inc.');

check('defaults fill in what was never answered', function() use ($plugin, $siteId) {
    $value = $plugin->questionnaire->answers($siteId)['company.entityType'] ?? null;

    return $value === 'llc' ?: var_export($value, true);
});

check('a hidden question is blanked, not merely hidden', function() use ($plugin, $siteId, $answers) {
    // Shipping questions hang off "do you sell physical goods".
    $plugin->questionnaire->save(array_merge($answers, ['site.sellsGoods' => false]), null);
    $plugin->questionnaire->flush();

    $value = $plugin->questionnaire->answers($siteId)['commerce.shippingRegions'] ?? 'still here';

    $plugin->questionnaire->save($answers, null);
    $plugin->questionnaire->flush();

    return $value === '' ?: var_export($value, true);
});

check('a per-site override wins', function() use ($plugin, $siteId) {
    $plugin->questionnaire->save(['site.name' => 'Acme UK'], $siteId);
    $plugin->questionnaire->flush();

    $value = $plugin->questionnaire->answers($siteId)['site.name'];

    return $value === 'Acme UK' ?: $value;
});

check('a blank override falls back rather than erasing', function() use ($plugin, $siteId) {
    $plugin->questionnaire->save(['site.name' => 'Acme UK', 'company.name' => ''], $siteId);
    $plugin->questionnaire->flush();

    $value = $plugin->questionnaire->answers($siteId)['company.name'];

    $plugin->questionnaire->save([], $siteId);
    $plugin->questionnaire->flush();

    return $value === 'Acme Widgets, Inc.' ?: $value;
});

check('an unknown key is not stored', function() use ($plugin, $siteId) {
    $plugin->questionnaire->save(['not.a.question' => 'x'], $siteId);
    $stored = $plugin->questionnaire->stored($siteId);
    $plugin->questionnaire->save([], $siteId);
    $plugin->questionnaire->flush();

    return !isset($stored['not.a.question']);
});

check('empty editable-table rows are dropped', function() use ($plugin, $siteId, $answers) {
    $plugin->questionnaire->save(array_merge($answers, [
        'sharing.vendors' => [
            ['name' => 'Stripe', 'purpose' => 'Payments', 'url' => ''],
            ['name' => '', 'purpose' => '', 'url' => ''],
        ],
    ]), null);
    $plugin->questionnaire->flush();

    $rows = $plugin->questionnaire->answers($siteId)['sharing.vendors'];
    $plugin->questionnaire->save($answers, null);
    $plugin->questionnaire->flush();

    return count($rows) === 1 ?: 'kept ' . count($rows);
});

check('derived: the trading name becomes the display name', fn() => $plugin->questionnaire->facts($siteId)['company.display'] === 'Acme');

check('derived: the address block is HTML', function() use ($plugin, $siteId) {
    $block = $plugin->questionnaire->facts($siteId)['company.addressBlock'];

    return str_contains($block, '<p>') && str_contains($block, 'Charlotte') ?: $block;
});

check('derived: the address block escapes what it interpolates', function() use ($plugin, $siteId, $answers) {
    $plugin->questionnaire->save(array_merge($answers, ['company.street' => '<script>x</script>']), null);
    $plugin->questionnaire->flush();

    $block = $plugin->questionnaire->facts($siteId)['company.addressBlock'];

    $plugin->questionnaire->save($answers, null);
    $plugin->questionnaire->flush();

    return !str_contains($block, '<script>') ?: $block;
});

check('derived: governing law joins state and country', fn() => $plugin->questionnaire->facts($siteId)['terms.governingLaw'] === 'North Carolina, United States');

check('derived: a sentence template resolves its own placeholders', function() use ($plugin, $siteId) {
    $sentence = $plugin->questionnaire->facts($siteId)['commerce.digitalRefundSentence'];

    return !str_contains($sentence, '{{') && $sentence !== '' ?: $sentence;
});

check('derived: the DMCA address falls back to the general one', function() use ($plugin, $siteId, $answers) {
    $plugin->questionnaire->save(array_merge($answers, ['dmca.agentEmail' => '']), null);
    $plugin->questionnaire->flush();

    $email = $plugin->questionnaire->facts($siteId)['dmca.email'];

    $plugin->questionnaire->save($answers, null);
    $plugin->questionnaire->flush();

    return $email === 'legal@example.com' ?: $email;
});

check('regimes are derived from the answers', function() use ($plugin, $siteId) {
    $regimes = $plugin->questionnaire->regimes($siteId);

    foreach (['ccpa', 'caloppa', 'us-state', 'dmca', 'can-spam', 'ftc-endorsements'] as $expected) {
        if (!in_array($expected, $regimes, true)) {
            return "missing $expected — got " . implode(',', $regimes);
        }
    }

    return !in_array('gdpr', $regimes, true) ?: 'gdpr should not apply';
});

check('COPPA turns on for a site aimed at under-13s', function() use ($plugin, $siteId, $answers) {
    $plugin->questionnaire->save(array_merge($answers, ['children.audience' => 'under13']), null);
    $plugin->questionnaire->flush();

    $regimes = $plugin->questionnaire->regimes($siteId);

    $plugin->questionnaire->save($answers, null);
    $plugin->questionnaire->flush();

    return in_array('coppa', $regimes, true) ?: implode(',', $regimes);
});

check('required questions that are answered are not reported missing', function() use ($plugin, $siteId) {
    $missing = $plugin->questionnaire->missingRequired($siteId);

    return $missing === [] ?: implode(',', array_map(fn($q) => $q->key, $missing));
});

check('an unanswered required question is reported', function() use ($plugin, $siteId, $answers) {
    $plugin->questionnaire->save(array_merge($answers, ['contact.email' => '']), null);
    $plugin->questionnaire->flush();

    $missing = array_map(fn($q) => $q->key, $plugin->questionnaire->missingRequired($siteId));

    $plugin->questionnaire->save($answers, null);
    $plugin->questionnaire->flush();

    return in_array('contact.email', $missing, true) ?: implode(',', $missing);
});

check('completeness is a percentage', function() use ($plugin, $siteId) {
    $value = $plugin->questionnaire->completeness($siteId);

    return $value > 50 && $value <= 100 ?: (string)$value;
});

// ---------------------------------------------------------------------------------------------
section('Compiler');
// ---------------------------------------------------------------------------------------------

$compile = function(string $type, array $overrides = [], array $custom = []) use ($plugin, $siteId) {
    return $plugin->compiler->compileFrom([
        'policyType' => $type,
        'facts' => $plugin->questionnaire->facts($siteId),
        'regimes' => $plugin->questionnaire->regimes($siteId),
        'overrides' => $overrides,
        'customSections' => $custom,
        'scripts' => $plugin->consent->scripts($siteId),
    ]);
};

check('a privacy policy compiles', function() use ($compile) {
    $result = $compile('privacy');

    return count($result->sections) > 8 && str_contains($result->html, 'Acme') ?: count($result->sections) . ' sections';
});

check('every policy type compiles to something', function() use ($plugin, $compile) {
    foreach (array_keys($plugin->library->types()) as $type) {
        if ($type === 'custom') {
            continue;
        }

        if ($compile($type)->isEmpty()) {
            return "$type came out empty";
        }
    }

    return true;
});

check('no literal braces survive into a compiled policy', function() use ($plugin, $compile) {
    foreach (array_keys($plugin->library->types()) as $type) {
        if ($type === 'custom') {
            continue;
        }

        $html = $compile($type)->html;

        if (str_contains($html, '{{') || str_contains($html, '[[')) {
            return "$type leaked a placeholder";
        }
    }

    return true;
});

check('an optional run disappears when its placeholder is empty', function() use ($plugin, $siteId, $answers, $compile) {
    $plugin->questionnaire->save(array_merge($answers, ['contact.phone' => '']), null);
    $plugin->questionnaire->flush();

    $html = $compile('privacy')->html;

    $plugin->questionnaire->save($answers, null);
    $plugin->questionnaire->flush();

    return !str_contains($html, 'or call') ?: 'the optional run survived';
});

check('an optional run survives when its placeholder is filled', fn() => str_contains($compile('privacy')->html, 'or call +1 555 0100')
    ?: 'the optional run was dropped');

check('a missing placeholder becomes a warning, not braces', function() use ($plugin) {
    $result = $plugin->compiler->compileFrom([
        'policyType' => 'privacy',
        'facts' => ['company.display' => 'X'],
        'regimes' => [],
        'overrides' => [],
        'customSections' => [],
        'scripts' => [],
    ]);

    $missing = array_filter($result->warnings, fn($w) => str_starts_with($w, 'missing:'));

    return !str_contains($result->html, '{{') && $missing !== [] ?: 'no warnings raised';
});

check('interpolated values are escaped', function() use ($plugin) {
    $result = $plugin->compiler->compileFrom([
        'policyType' => 'privacy',
        'facts' => ['company.display' => '<script>alert(1)</script>', 'site.name' => 'x', 'site.url' => 'y', 'contact.email' => 'a@b.c'],
        'regimes' => [],
        'overrides' => [],
        'customSections' => [],
        'scripts' => [],
    ]);

    return !str_contains($result->html, '<script>alert(1)</script>') ?: 'a script tag reached the output';
});

check('a raw fact is not escaped twice', function() use ($compile) {
    return str_contains($compile('privacy')->html, '<br>') ?: 'the address block was escaped';
});

check('an override replaces the shipped wording', function() use ($compile) {
    $html = $compile('privacy', ['privacy.intro' => ['body' => '<p>Bespoke.</p>']])->html;

    return str_contains($html, 'Bespoke.') ?: 'the override was ignored';
});

check('an override is interpolated like any other clause', function() use ($compile) {
    $html = $compile('privacy', ['privacy.intro' => ['body' => '<p>We are {{ company.display }}.</p>']])->html;

    return str_contains($html, 'We are Acme.') ?: 'the override was not interpolated';
});

check('a non-required clause can be switched off', function() use ($compile) {
    $with = $compile('privacy');
    $without = $compile('privacy', ['privacy.summary' => ['disabled' => true]]);

    return count($without->sections) === count($with->sections) - 1
        ?: count($with->sections) . ' → ' . count($without->sections);
});

check('a required clause cannot be switched off', function() use ($compile) {
    $html = $compile('privacy', ['privacy.changes' => ['disabled' => true]])->html;

    return str_contains($html, 'Changes to this policy') ?: 'a required section was removed';
});

check('custom sections are appended', function() use ($compile) {
    $result = $compile('privacy', [], [['heading' => 'Extra', 'body' => '<p>More.</p>']]);
    $last = end($result->sections);

    return $last->heading === 'Extra' && $last->custom ?: 'custom section missing';
});

check('an empty custom section is skipped', function() use ($compile) {
    $a = $compile('privacy', [], []);
    $b = $compile('privacy', [], [['heading' => '', 'body' => '']]);

    return count($a->sections) === count($b->sections);
});

check('anchors are URL-shaped, not clause keys', function() use ($compile) {
    foreach ($compile('privacy')->sections as $section) {
        if ($section->heading === '') {
            continue;
        }

        if (!preg_match('/^[a-z0-9-]+$/', $section->anchor())) {
            return 'bad anchor: ' . $section->anchor();
        }
    }

    return true;
});

check('a table of contents is produced', fn() => count($compile('privacy')->tableOfContents()) > 5);

check('plain text carries the words and none of the markup', function() use ($compile) {
    $text = $compile('privacy')->plainText;

    return str_contains($text, 'Acme') && !str_contains($text, '<p>') ?: 'markup leaked';
});

check('the compiler is pure — same inputs, same bytes', function() use ($compile) {
    return $compile('privacy')->html === $compile('privacy')->html;
});

check('the stamp is stable across compilations', function() use ($compile) {
    return $compile('privacy')->digest() === $compile('privacy')->digest();
});

check('the stamp changes when a used answer changes', function() use ($plugin, $siteId, $answers, $compile) {
    $before = $compile('privacy')->digest();

    $plugin->questionnaire->save(array_merge($answers, ['contact.email' => 'other@example.com']), null);
    $plugin->questionnaire->flush();

    $after = $compile('privacy')->digest();

    $plugin->questionnaire->save($answers, null);
    $plugin->questionnaire->flush();

    return $before !== $after ?: 'the stamp did not move';
});

check('the stamp ignores an answer this policy does not use', function() use ($plugin, $siteId, $answers, $compile) {
    $before = $compile('shipping')->digest();

    $plugin->questionnaire->save(array_merge($answers, ['eula.productName' => 'Something Else']), null);
    $plugin->questionnaire->flush();

    $after = $compile('shipping')->digest();

    $plugin->questionnaire->save($answers, null);
    $plugin->questionnaire->flush();

    return $before === $after ?: 'an unrelated answer moved the stamp';
});

check('the stamp records only the facts the policy touched', function() use ($compile) {
    $stamp = $compile('shipping')->stamp;

    return !array_key_exists('eula.productName', $stamp['facts']) ?: 'unused facts were stamped';
});

check('an empty document says so loudly', function() use ($plugin) {
    $result = $plugin->compiler->compileFrom([
        'policyType' => 'custom',
        'facts' => [],
        'regimes' => [],
        'overrides' => [],
        'customSections' => [],
        'scripts' => [],
    ]);

    return $result->isEmpty() && $result->warnings !== [] ?: 'no warning for an empty document';
});

check('the CCPA section appears for a Californian audience', fn() => str_contains($compile('privacy')->html, 'If you live in California'));

check('the GDPR section stays away when it does not apply', fn() => !str_contains($compile('privacy')->html, 'If you are in the EU'));

check('the GDPR section appears when it does', function() use ($plugin, $siteId, $answers, $compile) {
    $plugin->questionnaire->save(array_merge($answers, ['rights.eu' => true]), null);
    $plugin->questionnaire->flush();

    $html = $compile('privacy')->html;

    $plugin->questionnaire->save($answers, null);
    $plugin->questionnaire->flush();

    return str_contains($html, 'If you are in the EU') ?: 'the GDPR layer did not appear';
});

check('the "we do not sell" clause needs both answers to be no', function() use ($plugin, $siteId, $answers, $compile) {
    $plugin->questionnaire->save(array_merge($answers, ['sharing.sharesForAds' => true]), null);
    $plugin->questionnaire->flush();

    $html = $compile('privacy')->html;

    $plugin->questionnaire->save($answers, null);
    $plugin->questionnaire->flush();

    return !str_contains($html, 'We do not sell personal information, and we do not share')
        && str_contains($html, 'Sale and sharing of personal information')
        ?: 'the wrong sale clause was used';
});

check('the generic rights clause stays away when a specific one applies', fn() => !str_contains($compile('privacy')->html, 'Your choices</h2>'));

check('the vendor table is generated from the answers', function() use ($compile) {
    $html = $compile('privacy')->html;

    return str_contains($html, 'Stripe') && str_contains($html, '<table') ?: 'no vendor table';
});

check('the data categories list is generated', function() use ($compile) {
    $html = $compile('privacy')->html;

    return str_contains($html, 'Payment card or bank details') ?: 'category list missing';
});

check('the plain-language summary is generated from the same answers', function() use ($compile) {
    $html = $compile('privacy')->html;

    return str_contains($html, 'toss-summary') && str_contains($html, 'We do not sell') ?: 'no summary';
});

check('the cookie table lists the seeded cookies', function() use ($compile) {
    $html = $compile('cookies')->html;

    return str_contains($html, 'CraftSessionId') ?: 'the cookie table is empty';
});

// ---------------------------------------------------------------------------------------------
section('Policies');
// ---------------------------------------------------------------------------------------------

$privacy = null;
$terms = null;

check('a policy can be created', function() use ($plugin, $siteId, &$privacy, &$createdPolicyIds) {
    $privacy = $plugin->policies->create('privacy', $siteId);

    if (!$privacy) {
        return 'create returned null';
    }

    $createdPolicyIds[] = $privacy->id;

    return $privacy->handle !== '' && $privacy->policyType === 'privacy' ?: 'bad policy';
});

check('creating compiles it', fn() => $privacy && str_contains((string)$privacy->html, 'Acme'));

check('a second policy of the same type gets a distinct handle', function() use ($plugin, $siteId, $privacy, &$createdPolicyIds) {
    $second = $plugin->policies->create('privacy', $siteId);

    if (!$second) {
        return 'create returned null';
    }

    $createdPolicyIds[] = $second->id;
    $distinct = $second->handle !== $privacy->handle;
    Craft::$app->getElements()->deleteElement($second, true);
    array_pop($createdPolicyIds);

    return $distinct ?: 'handles collided';
});

check('a policy is findable by handle', fn() => $plugin->policies->findByHandle($privacy->handle, $siteId)?->id === $privacy->id);
check('a policy is findable by type', fn() => $plugin->policies->findByType('privacy', $siteId)?->id === $privacy->id);

check('an unpublished policy is not "stale"', fn() => $privacy->isStale() === false);

check('publishing writes version 1', function() use ($plugin, &$privacy) {
    $version = $plugin->policies->publish($privacy, 'First cut');

    return $version && $version->num === 1 ?: 'publish failed';
});

check('the policy now points at its version', function() use ($plugin, $siteId, $privacy) {
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);

    return $reloaded->publishedVersionId !== null && $reloaded->versionNumber() === 1
        ?: 'version pointer not set';
});

check('a published policy quotes its own version number', function() use ($plugin, $siteId, $privacy) {
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);

    // The second compile inside `publish()` exists precisely so that this is true.
    return str_contains((string)$reloaded->html, 'this is version 1') ?: 'the version was not interpolated';
});

check('a freshly published policy is not stale', function() use ($siteId, $privacy) {
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);

    return $reloaded->isStale() === false ?: 'stale immediately after publishing';
});

check('changing a used answer makes it stale', function() use ($plugin, $siteId, $privacy, $answers) {
    $plugin->questionnaire->save(array_merge($answers, ['data.retention' => 'Seven years.']), null);
    $plugin->questionnaire->flush();

    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);

    return $reloaded->isStale() === true ?: 'drift went undetected';
});

check('drift is explained in terms of the input that moved', function() use ($plugin, $siteId, $privacy) {
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);
    $reasons = $plugin->policies->driftReasons($reloaded);

    foreach ($reasons as $reason) {
        if (str_contains($reason, 'How long do you keep it')) {
            return true;
        }
    }

    return 'reasons were: ' . implode(' | ', $reasons);
});

check('the stale policy is listed as stale', function() use ($plugin, $siteId, $privacy) {
    $stale = array_map(fn(Policy $p) => $p->id, $plugin->policies->stale($siteId));

    return in_array($privacy->id, $stale, true) ?: 'not in the stale list';
});

check('a diff between the live version and now shows the change', function() use ($plugin, $siteId, $privacy) {
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);
    $fresh = $plugin->compiler->compile($reloaded, $siteId);
    $current = $plugin->policies->currentVersion($reloaded);

    $rows = $plugin->policies->diff($current, new VersionRecord(['num' => 0, 'plainText' => $fresh->plainText]));
    $added = array_filter($rows, fn(array $r) => $r['type'] === 'added');

    foreach ($added as $row) {
        if (str_contains($row['text'], 'Seven years')) {
            return true;
        }
    }

    return count($added) . ' additions, none of them the new sentence';
});

check('republishing clears the drift', function() use ($plugin, $siteId, $privacy) {
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);
    $version = $plugin->policies->publish($reloaded, 'Retention changed', true);

    $again = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);

    return $version && $version->num === 2 && !$again->isStale() ?: 'still stale after republishing';
});

check('versions are append-only and numbered in order', function() use ($plugin, $siteId, $privacy) {
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);
    $versions = $plugin->policies->versions($reloaded);

    return count($versions) === 2 && $versions[0]->num === 2 && $versions[1]->num === 1
        ?: count($versions) . ' versions';
});

check('the old version still says what it said', function() use ($plugin, $siteId, $privacy) {
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);
    $versions = $plugin->policies->versions($reloaded);
    $first = end($versions);

    return !str_contains((string)$first->html, 'Seven years') ?: 'version 1 was rewritten';
});

check('terms of service can be created and published', function() use ($plugin, $siteId, &$terms, &$createdPolicyIds) {
    $terms = $plugin->policies->create('terms', $siteId);

    if (!$terms) {
        return 'create failed';
    }

    $createdPolicyIds[] = $terms->id;
    $version = $plugin->policies->publish($terms, null, true);

    return $version !== null ?: 'publish failed';
});

check('suggested types reflect the answers', function() use ($plugin, $siteId) {
    $suggested = array_keys($plugin->policies->suggestedTypes($siteId));

    return in_array('refund', $suggested, true)
        && in_array('dmca', $suggested, true)
        && !in_array('privacy', $suggested, true)
        ?: implode(',', $suggested);
});

check('the free edition may not create a cookie policy', function() use ($plugin) {
    Craft::$app->getPlugins()->switchEdition('toss', Plugin::EDITION_LITE);
    $blocked = !$plugin->canCreateType('cookies');
    $allowed = $plugin->canCreateType('privacy');
    Craft::$app->getPlugins()->switchEdition('toss', Plugin::EDITION_PRO);

    return $blocked && $allowed ?: 'edition gating is wrong';
});

check('a lapsed licence does not blank what is already published', function() use ($plugin, $siteId, $privacy) {
    Craft::$app->getPlugins()->switchEdition('toss', Plugin::EDITION_LITE);
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);
    $html = (string)$plugin->renderer->html($reloaded);
    Craft::$app->getPlugins()->switchEdition('toss', Plugin::EDITION_PRO);

    return str_contains($html, 'Acme') ?: 'the policy went blank';
});

// ---------------------------------------------------------------------------------------------
section('Acceptance');
// ---------------------------------------------------------------------------------------------

check('an acceptance can be recorded', function() use ($plugin, $siteId, $privacy) {
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);
    $record = $plugin->acceptance->record($reloaded, 'registration', '/register');

    return $record !== null && $record->versionId === $reloaded->publishedVersionId ?: 'not recorded';
});

check('an acceptance binds to a named version, not the current one', function() use ($plugin, $siteId, $privacy) {
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);
    $versions = $plugin->policies->versions($reloaded);
    $old = end($versions);

    $record = $plugin->acceptance->recordVersion($reloaded, $old->id, 'form', '/old-page');

    return $record !== null && (int)$record->versionId === (int)$old->id ?: 'version was repointed';
});

check('an acceptance of a version belonging to another policy is refused', function() use ($plugin, $siteId, $privacy, $terms) {
    $p = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);
    $t = Craft::$app->getElements()->getElementById($terms->id, Policy::class, $siteId);

    return $plugin->acceptance->recordVersion($p, (int)$t->publishedVersionId) === null
        ?: 'a cross-policy acceptance was accepted';
});

check('an unpublished policy cannot be accepted', function() use ($plugin, $siteId, &$createdPolicyIds) {
    $draft = $plugin->policies->create('disclaimer', $siteId);
    $createdPolicyIds[] = $draft->id;

    return $plugin->acceptance->record($draft) === null ?: 'a draft was accepted';
});

check('acceptances are counted per version', function() use ($plugin, $siteId, $privacy) {
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);
    $summary = $plugin->policies->acceptanceSummary($reloaded);

    return $summary['total'] === 2 && $summary['current'] === 1 && $summary['outdated'] === 1
        ?: Json::encode($summary);
});

check('the export has a header row and one row per acceptance', function() use ($plugin, $siteId, $privacy) {
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);
    $rows = $plugin->acceptance->export($reloaded);

    return count($rows) === 3 && $rows[0][0] === 'Date' ?: count($rows) . ' rows';
});

check('the export does not contain a raw IP address', function() use ($plugin, $siteId, $privacy) {
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);
    $csv = Json::encode($plugin->acceptance->export($reloaded));

    return !preg_match('/\b\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}\b/', $csv) ?: 'an IP address leaked';
});

check('nothing is outstanding when everything has been accepted', function() use ($plugin, $siteId, $privacy) {
    // Only versions published as requiring re-acceptance count, and only for the current one.
    $outstanding = array_map(fn(Policy $p) => $p->handle, $plugin->acceptance->outstandingFor(null, $siteId));

    return !in_array($privacy->handle, $outstanding, true) ?: 'privacy is still outstanding';
});

check('a version published as requiring acceptance is outstanding until accepted', function() use ($plugin, $siteId, $terms) {
    $outstanding = array_map(fn(Policy $p) => $p->handle, $plugin->acceptance->outstandingFor(null, $siteId));

    return in_array($terms->handle, $outstanding, true) ?: implode(',', $outstanding);
});

check('pruning does nothing without a retention period', function() use ($plugin) {
    return $plugin->acceptance->prune() === 0;
});

// ---------------------------------------------------------------------------------------------
section('Consent');
// ---------------------------------------------------------------------------------------------

check('the seeded inventory is present and necessary', function() use ($plugin, $siteId) {
    $keys = array_map(fn(ScriptEntry $s) => $s->key, $plugin->consent->scripts($siteId));

    return in_array('craft-session', $keys, true) && in_array('craft-csrf', $keys, true) ?: implode(',', $keys);
});

check('a preset can be added', function() use ($plugin, &$createdScriptIds) {
    $entry = $plugin->consent->addPreset('ga4', ['measurementId' => 'G-TEST123']);

    if (!$entry) {
        return 'addPreset returned null';
    }

    $createdScriptIds[] = $entry->id;

    return $entry->category === 'analytics' ?: $entry->category;
});

check('preset params are substituted into the code', function() use ($plugin, $siteId) {
    foreach ($plugin->consent->scripts($siteId) as $script) {
        if ($script->key === 'ga4') {
            return str_contains($script->renderedCode(), 'G-TEST123')
                && !str_contains($script->renderedCode(), '{{')
                ?: 'placeholder survived';
        }
    }

    return 'ga4 not in the inventory';
});

check('missing params are reported', function() use ($plugin) {
    $entry = new ScriptEntry(['params' => ['measurementId' => '']]);

    return $entry->missingParams(['measurementId' => 'x']) === ['measurementId'];
});

check('a second preset can be added', function() use ($plugin, &$createdScriptIds) {
    $entry = $plugin->consent->addPreset('meta-pixel', ['pixelId' => '123']);

    if (!$entry) {
        return 'addPreset returned null';
    }

    $createdScriptIds[] = $entry->id;

    return $entry->category === 'marketing' ?: $entry->category;
});

check('the consent revision moves with the inventory, without a settings write', function() use ($plugin, &$createdScriptIds) {
    // The derived half of the revision is the minute of the newest change to any tag. Pushing a
    // row's timestamp forward is how you test that without waiting a minute for it.
    $before = $plugin->consent->currentRevision();
    $id = end($createdScriptIds);

    Craft::$app->getDb()->createCommand()
        ->update(ScriptRecord::tableName(), ['dateUpdated' => gmdate('Y-m-d H:i:s', time() + 3600)], ['id' => $id])
        ->execute();

    $after = $plugin->consent->currentRevision();

    return $after > $before ?: "$before → $after";
});

check('a manual bump raises the revision too', function() use ($plugin) {
    $before = $plugin->consent->currentRevision();
    $plugin->consent->bumpRevision();

    return $plugin->consent->currentRevision() > $before ?: 'the manual bump did nothing';
});

check('saving one setting does not wipe the others', function() use ($plugin) {
    // The trap: `savePluginSettings()` with a partial array reads back correctly in the same
    // request and comes back empty on the next one, because the model is reloaded from a project
    // config change that has not been applied yet. `Plugin::saveSettings()` writes the lot.
    $plugin->saveSettings(['kits' => ['footer-links' => ['enabled' => true]]]);
    $plugin->saveSettings(['consentRevision' => 7]);

    $kits = $plugin->getSettings()->kits;

    return !empty($kits['footer-links']['enabled']) ?: 'the kit settings were lost';
});

check('necessary tags are always allowed', fn() => $plugin->consent->allows('necessary', $siteId) === true);

check('a category with no decision is not granted', function() use ($plugin, $siteId) {
    return $plugin->consent->allows('marketing', $siteId) === false ?: 'marketing was granted by default';
});

check('gated tags do not reach the page as executable script', function() use ($plugin, $siteId) {
    $html = $plugin->consent->renderTags('head', $siteId);

    // The tag is present as data, and every <script> element in the output is the inert JSON
    // island — the URL still appears, as text inside it, which is the whole point.
    preg_match_all('/<script\b[^>]*>/i', $html, $tags);

    foreach ($tags[0] as $tag) {
        if (!str_contains($tag, 'application/json')) {
            return 'an executable script element was emitted: ' . $tag;
        }
    }

    return str_contains($html, 'application/json') ?: 'no island at all';
});

check('the JSON island cannot be terminated by a tag body', function() use ($plugin) {
    $entry = new ScriptEntry([
        'key' => 'evil',
        'name' => 'Evil',
        'category' => 'marketing',
        'placement' => 'head',
        'code' => '<script>var x = "</script>";</script>',
    ]);

    $encoded = Json::encode([['html' => $entry->renderedCode()]], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    return !str_contains($encoded, '</script>') ?: 'the island can be broken out of';
});

check('necessary tags with code are emitted immediately', function() use ($plugin, $siteId, &$createdScriptIds) {
    $entry = $plugin->consent->addPreset('stripe');
    $createdScriptIds[] = $entry->id;

    $html = $plugin->consent->renderTags('head', $siteId);

    return str_contains($html, 'js.stripe.com') ?: 'a necessary tag was gated';
});

check('scripts are grouped by category for the panel', function() use ($plugin, $siteId) {
    $grouped = $plugin->consent->scriptsByCategory($siteId);

    return isset($grouped['necessary'], $grouped['analytics'], $grouped['marketing'])
        ?: implode(',', array_keys($grouped));
});

check('a per-site row replaces the all-sites row of the same key', function() use ($plugin, $siteId, &$createdScriptIds) {
    $override = new ScriptEntry([
        'key' => 'ga4',
        'name' => 'GA4 (this site)',
        'category' => 'analytics',
        'placement' => 'head',
        'code' => '<script>site</script>',
        'siteId' => $siteId,
        'custom' => true,
    ]);

    $plugin->consent->saveScript($override);
    $createdScriptIds[] = $override->id;

    $matching = array_filter($plugin->consent->scripts($siteId), fn(ScriptEntry $s) => $s->key === 'ga4');

    if (count($matching) !== 1) {
        return count($matching) . ' rows for ga4';
    }

    $winner = reset($matching);

    return $winner->siteId === $siteId ?: 'the global row won';
});

check('recording a decision grants exactly what was chosen', function() use ($plugin, $siteId) {
    $state = $plugin->consent->record(['analytics', 'nonsense'], 'test', $siteId);

    return $state->granted === ['necessary', 'analytics'] ?: implode(',', $state->granted);
});

check('a decision makes the category allowed', fn() => $plugin->consent->allows('analytics', $siteId) === true);
check('an undecided category stays denied', fn() => $plugin->consent->allows('marketing', $siteId) === false);

check('the island carries no visitor\'s state, so a cached copy is right for anybody', function() use ($plugin, $siteId) {
    // A decision for analytics was recorded above; the island must not say so.
    $html = $plugin->consent->renderTags('head', $siteId);

    if (str_contains($html, '"granted"')) {
        return 'the island marks tags as granted for whoever rendered it';
    }

    return str_contains($html, 'data-state-endpoint=') && str_contains($html, 'data-cookie=')
        ?: 'the runtime is not told where to look the state up';
});

check('stale consent asks again', function() use ($plugin) {
    $state = new justinholtweb\toss\models\ConsentState(['decided' => true, 'revision' => 1]);

    return $state->isStale(2) && $state->needsAsking(2) && !$state->needsAsking(1);
});

check('an undecided visitor is asked', function() {
    $state = new justinholtweb\toss\models\ConsentState();

    return $state->needsAsking(1) === true;
});

// ---------------------------------------------------------------------------------------------
section('Kits');
// ---------------------------------------------------------------------------------------------

$enableKit = function(string $handle, array $settings = []) use ($plugin) {
    $kit = $plugin->kits->get($handle);
    $stored = is_array($plugin->getSettings()->kits) ? $plugin->getSettings()->kits : [];
    $stored[$handle] = array_merge($kit::defaults(), $settings, ['enabled' => true]);
    Craft::$app->getPlugins()->savePluginSettings($plugin, ['kits' => $stored]);

    // The registry memoizes, so a fresh one is needed to see the change within one request.
    return new (get_class($kit))(['settings' => $plugin->getSettings()->kitSettings($handle, $kit::defaults())]);
};

check('every kit is registered', function() use ($plugin) {
    $handles = array_keys($plugin->kits->all());

    foreach (['footer-links', 'update-notice', 'cookie-notice', 'cookie-consent', 'endorsements', 'agreement'] as $expected) {
        if (!in_array($expected, $handles, true)) {
            return "missing $expected";
        }
    }

    return true;
});

check('two kits are free', function() use ($plugin) {
    $free = array_keys(array_filter($plugin->kits->all(), fn($k) => !$k::isPro()));
    sort($free);

    return $free === ['cookie-notice', 'footer-links'] ?: implode(',', $free);
});

check('footer links only lists published policies', function() use ($enableKit, $siteId, $privacy) {
    /** @var FooterLinksKit $kit */
    $kit = $enableKit('footer-links');
    $handles = array_map(fn(array $l) => $l['handle'], $kit->links($siteId));

    return in_array($privacy->handle, $handles, true)
        && !in_array('disclaimer', $handles, true)
        ?: implode(',', $handles);
});

check('footer links renders a nav', function() use ($enableKit) {
    $kit = $enableKit('footer-links');
    $html = $kit->render(FooterLinksKit::PLACEMENT_BODY_END);

    return str_contains($html, '<nav') && str_contains($html, 'toss-links') ?: $html;
});

check('a chosen order is respected', function() use ($enableKit, $siteId, $privacy, $terms) {
    /** @var FooterLinksKit $kit */
    $kit = $enableKit('footer-links', ['policies' => [$terms->handle, $privacy->handle]]);
    $handles = array_map(fn(array $l) => $l['handle'], $kit->links($siteId));

    return $handles === [$terms->handle, $privacy->handle] ?: implode(',', $handles);
});

check('the update notice ignores a first publication', function() use ($enableKit, $siteId, $terms) {
    /** @var UpdateNoticeKit $kit */
    $kit = $enableKit('update-notice');
    $notice = $kit->currentNotice($siteId);

    // Terms is at v1 and privacy at v2, so the only notice should be privacy's.
    return $notice !== null && !str_starts_with($notice['key'], $terms->handle . ':')
        ?: 'a first publication was announced';
});

check('the update notice announces a republish', function() use ($enableKit, $siteId, $privacy) {
    $kit = $enableKit('update-notice');
    $notice = $kit->currentNotice($siteId);

    return $notice !== null && $notice['key'] === $privacy->handle . ':2' ?: Json::encode($notice);
});

check('the update notice expires', function() use ($enableKit, $siteId) {
    $kit = $enableKit('update-notice', ['days' => 0]);

    return $kit->currentNotice($siteId) === null ?: 'an expired notice was shown';
});

check('the cookie notice stands down when the consent kit is on', function() use ($plugin, $enableKit) {
    $enableKit('cookie-notice');
    $enableKit('cookie-consent');

    $notice = new CookieNoticeKit(['settings' => $plugin->getSettings()->kitSettings('cookie-notice', CookieNoticeKit::defaults())]);

    return $notice->isEnabled() === false ?: 'two bars would render';
});

check('the consent panel names the vendors in each category', function() use ($plugin, $enableKit, $siteId) {
    /** @var CookieConsentKit $kit */
    $kit = $enableKit('cookie-consent');
    $categories = $kit->categories($siteId);

    return isset($categories['analytics']) && str_contains($categories['analytics']['vendors'], 'GA4')
        ?: Json::encode($categories);
});

check('the consent panel drops a category with nothing in it', function() use ($plugin, $enableKit, $siteId) {
    $kit = $enableKit('cookie-consent');
    $categories = $kit->categories($siteId);

    return !isset($categories['preferences']) ?: 'an empty category was offered';
});

check('the consent panel renders nobody\'s answer', function() use ($plugin, $enableKit, $siteId) {
    $plugin->consent->record(['analytics', 'marketing'], 'test', $siteId);
    $kit = $enableKit('cookie-consent');
    $html = $kit->render(CookieConsentKit::PLACEMENT_BODY_END);

    preg_match('/data-toss-config="([^"]+)"/', $html, $m);
    $config = Json::decode(html_entity_decode($m[1] ?? '{}'));

    foreach (['granted', 'decided', 'needsAsking'] as $key) {
        if (array_key_exists($key, (array)$config)) {
            return "the panel config carries $key";
        }
    }

    if (preg_match('/<input[^>]*value="(analytics|marketing)"[^>]*checked/', $html)) {
        return 'a category box was ticked for whoever rendered the page';
    }

    return !empty($config['stateEndpoint']) && !empty($config['cookie']) ?: Json::encode($config);
});

check('the consent panel offers decline as a real button', function() use ($enableKit) {
    $kit = $enableKit('cookie-consent');
    $html = $kit->render(CookieConsentKit::PLACEMENT_BODY_END);

    return str_contains($html, 'toss-consent="decline"') && str_contains($html, 'toss-consent="accept"')
        ?: 'decline is missing';
});

check('the agreement checkbox is signed', function() use ($enableKit, $privacy) {
    /** @var AgreementKit $kit */
    $kit = $enableKit('agreement');
    $html = $kit->checkbox($privacy->handle);

    return str_contains($html, 'name="tossAccept[]"') && str_contains($html, 'type="checkbox"') ?: $html;
});

check('a signature round-trips', function() use ($enableKit, $privacy) {
    /** @var AgreementKit $kit */
    $kit = $enableKit('agreement');
    $signed = $kit->sign($privacy->id, (int)$privacy->publishedVersionId);

    return $kit->verify($signed) === [$privacy->id, (int)$privacy->publishedVersionId] ?: 'round trip failed';
});

check('a tampered signature is rejected', function() use ($enableKit, $privacy) {
    /** @var AgreementKit $kit */
    $kit = $enableKit('agreement');
    $signed = $kit->sign($privacy->id, (int)$privacy->publishedVersionId);

    return $kit->verify($signed . 'x') === null && $kit->verify('99:99') === null ?: 'a forged value was accepted';
});

check('no checkbox is offered for an unpublished policy', function() use ($enableKit, $plugin, $siteId, &$createdPolicyIds) {
    /** @var AgreementKit $kit */
    $kit = $enableKit('agreement');
    $draft = $plugin->policies->create('eula', $siteId);
    $createdPolicyIds[] = $draft->id;

    return $kit->checkbox($draft->handle) === '' ?: 'a draft got a checkbox';
});

check('the checkbox label escapes what it is given', function() use ($enableKit, $privacy) {
    /** @var AgreementKit $kit */
    $kit = $enableKit('agreement');
    $html = $kit->checkbox($privacy->handle, ['label' => '<img src=x onerror=1> {policy}']);

    return !str_contains($html, '<img') && str_contains($html, '<a href') ?: $html;
});

check('the endorsement disclosure goes in after the first h1', function() use ($enableKit) {
    /** @var EndorsementKit $kit */
    $kit = $enableKit('endorsements', ['position' => 'start']);
    $out = $kit->insert('<article><h1>Post</h1><p>Body</p></article>');

    return str_contains($out, '</h1><aside class="toss-disclosure"') ?: $out;
});

check('the endorsement disclosure goes in before the article ends', function() use ($enableKit) {
    /** @var EndorsementKit $kit */
    $kit = $enableKit('endorsements', ['position' => 'end']);
    $out = $kit->insert('<article><h1>Post</h1><p>Body</p></article>');

    return str_contains($out, 'toss-disclosure') && str_ends_with($out, '</aside></article>') ?: $out;
});

check('no anchor means no insertion rather than a guess', function() use ($enableKit) {
    /** @var EndorsementKit $kit */
    $kit = $enableKit('endorsements', ['position' => 'start']);
    $html = '<div><h2>Post</h2><p>Body</p></div>';

    return $kit->insert($html) === $html ?: 'it guessed';
});

check('the disclosure is not inserted twice', function() use ($enableKit) {
    /** @var EndorsementKit $kit */
    $kit = $enableKit('endorsements', ['position' => 'start']);
    $once = $kit->insert('<article><h1>Post</h1></article>');

    return substr_count($kit->insert($once), 'toss-disclosure') === 1 ?: 'inserted twice';
});

check('injection puts markup before </body>', function() use ($plugin) {
    $html = $plugin->kits->inject('<html><head></head><body><p>Hi</p></body></html>');

    return str_contains($html, 'toss-links') && str_contains($html, '</body>')
        && strpos($html, 'toss-links') < strpos($html, '</body>')
        ?: 'nothing was injected';
});

check('injection leaves a non-HTML string alone', function() use ($plugin) {
    $json = '{"a":1}';

    return $plugin->kits->inject($json) === $json;
});

check('the runtime is injected once', function() use ($plugin) {
    $plugin->renderer->reset();
    $html = $plugin->kits->inject('<html><head></head><body></body></html>');

    // The guard reads the flag and then sets it, so the identifier appears twice per copy —
    // count the assignment.
    $copies = substr_count($html, 'window.__tossRuntime = true');

    return $copies === 1 ?: $copies . ' copies';
});

// ---------------------------------------------------------------------------------------------
section('Twig');
// ---------------------------------------------------------------------------------------------

$extension = new Extension();

check('an iframe is held back when the category is denied', function() use ($extension) {
    $out = (string)$extension->gate('<p>Watch</p><iframe src="https://youtube.com/x"></iframe>', 'marketing');

    return !str_contains($out, '<iframe') && str_contains($out, 'toss-embed') ?: $out;
});

check('the original markup rides along, encoded', function() use ($extension) {
    $out = (string)$extension->gate('<iframe src="https://youtube.com/x"></iframe>', 'marketing');

    preg_match('/data-toss-embed-html="([^"]+)"/', $out, $m);

    return isset($m[1]) && str_contains(base64_decode($m[1]), 'youtube.com') ?: 'nothing recoverable';
});

check('non-iframe content is left alone', function() use ($extension) {
    $out = (string)$extension->gate('<p>Nothing to gate</p>', 'marketing');

    return $out === '<p>Nothing to gate</p>';
});

check('a granted category is still held back, so a cached copy gates for everybody', function() use ($extension) {
    // Analytics was granted above. The runtime releases it; the markup must not.
    $out = (string)$extension->gate('<iframe src="x"></iframe>', 'analytics');

    return !str_contains($out, '<iframe') && str_contains($out, 'data-toss-embed="analytics"') ?: $out;
});

// ---------------------------------------------------------------------------------------------
section('Renderer');
// ---------------------------------------------------------------------------------------------

check('the inlined runtime is one intact script element', function() use ($plugin) {
    // A closing script tag anywhere in toss.js — even in a comment — ends the inline element
    // early, and the runtime that shows the banner and releases the tags never runs.
    $plugin->renderer->reset();
    $html = $plugin->renderer->runtimeMarkup(true);
    $plugin->renderer->reset();

    $closings = substr_count(strtolower($html), '</script');

    return $closings === 1 && substr_count(strtolower($html), '</style') <= 1
        ?: "the runtime markup closes a script element $closings times";
});

check('the renderer serves the published text, not a fresh compile', function() use ($plugin, $siteId, $privacy, $answers) {
    $plugin->questionnaire->save(array_merge($answers, ['data.retention' => 'Twelve minutes.']), null);
    $plugin->questionnaire->flush();

    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);
    $html = (string)$plugin->renderer->html($reloaded);

    $plugin->questionnaire->save($answers, null);
    $plugin->questionnaire->flush();

    return !str_contains($html, 'Twelve minutes') ?: 'the renderer recompiled';
});

check('a table of contents is built from the stored HTML', function() use ($plugin, $siteId, $privacy) {
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);
    $toc = $plugin->renderer->tableOfContents($reloaded);

    return count($toc) > 5 && isset($toc[0]['anchor'], $toc[0]['heading']) ?: count($toc) . ' entries';
});

check('the effective date is read as UTC', function() use ($plugin, $siteId, $privacy) {
    $reloaded = Craft::$app->getElements()->getElementById($privacy->id, Policy::class, $siteId);
    $date = $plugin->renderer->effectiveDate($reloaded);

    return $date instanceof DateTime && abs($date->getTimestamp() - time()) < 86400 ?: 'bad date';
});

// ---------------------------------------------------------------------------------------------
section('Settings');
// ---------------------------------------------------------------------------------------------

check('a comma-separated string becomes a list', function() {
    $settings = new Settings(['excludedUris' => "checkout\nadmin, api"]);
    $settings->validate();

    return $settings->excludedUris === ['checkout', 'admin', 'api'] ?: Json::encode($settings->excludedUris);
});

check('necessary is forced to the front of the categories', function() {
    $settings = new Settings(['consentCategories' => ['marketing', 'necessary', 'analytics']]);
    $settings->validate();

    return $settings->consentCategories[0] === 'necessary' ?: Json::encode($settings->consentCategories);
});

check('necessary cannot be removed', function() {
    $settings = new Settings(['consentCategories' => ['marketing']]);
    $settings->validate();

    return in_array('necessary', $settings->consentCategories, true);
});

check('a URI format without {slug} is rejected', function() {
    $settings = new Settings(['uriFormat' => 'legal']);

    return $settings->validate() === false && $settings->hasErrors('uriFormat');
});

check('a leading slash is rejected', function() {
    $settings = new Settings(['uriFormat' => '/legal/{slug}']);

    return $settings->validate() === false;
});

check('nothing in the settings is required', function() {
    // A required plugin setting means a fresh install cannot save any setting at all.
    return (new Settings())->validate() === true ?: 'a blank settings model does not validate';
});

check('excluded paths match by prefix and wildcard', function() {
    $settings = new Settings(['excludedUris' => ['checkout', 'account/*']]);
    $settings->validate();

    return $settings->injectsInto('about') === true
        && $settings->injectsInto('checkout') === false
        && $settings->injectsInto('account/orders') === false
        ?: 'matching is wrong';
});

check('turning auto-injection off stops everything', function() {
    $settings = new Settings(['autoInject' => false]);

    return $settings->injectsInto('anything') === false;
});

// ---------------------------------------------------------------------------------------------
section('Audit');
// ---------------------------------------------------------------------------------------------

check('the audit runs', fn() => is_array($plugin->audit->findings($siteId)));

check('findings come back worst first', function() use ($plugin, $siteId) {
    $weights = array_map(fn(Finding $f) => $f->weight(), $plugin->audit->findings($siteId));
    $sorted = $weights;
    sort($sorted);

    return $weights === $sorted ?: implode(',', $weights);
});

check('every finding carries a remedy', function() use ($plugin, $siteId) {
    foreach ($plugin->audit->findings($siteId) as $finding) {
        if (trim($finding->remedy) === '') {
            return $finding->key . ' has no remedy';
        }
    }

    return true;
});

check('an unpublished policy is called out', function() use ($plugin, $siteId) {
    $keys = array_map(fn(Finding $f) => $f->key, $plugin->audit->findings($siteId));

    foreach ($keys as $key) {
        if (str_starts_with($key, 'unpublished:')) {
            return true;
        }
    }

    return implode(',', $keys);
});

check('promising consent without enforcing it is critical', function() use ($plugin, $siteId) {
    $stored = is_array($plugin->getSettings()->kits) ? $plugin->getSettings()->kits : [];
    $stored['cookie-consent']['enabled'] = false;
    Craft::$app->getPlugins()->savePluginSettings($plugin, ['kits' => $stored]);

    $findings = $plugin->audit->findings($siteId);
    $match = array_filter($findings, fn(Finding $f) => $f->key === 'consent-promised-not-enforced');

    $stored['cookie-consent']['enabled'] = true;
    Craft::$app->getPlugins()->savePluginSettings($plugin, ['kits' => $stored]);

    if ($match === []) {
        return 'not reported';
    }

    return reset($match)->severity === Finding::SEVERITY_CRITICAL ?: 'reported but not as critical';
});

check('a missing suggested policy is reported', function() use ($plugin, $siteId) {
    $keys = array_map(fn(Finding $f) => $f->key, $plugin->audit->findings($siteId));

    return in_array('missing-type:refund', $keys, true) ?: implode(',', $keys);
});

check('the problem count only counts problems', function() use ($plugin, $siteId) {
    $findings = $plugin->audit->findings($siteId);
    $problems = count(array_filter($findings, fn(Finding $f) => $f->isProblem()));

    return $plugin->audit->problemCount($siteId) === $problems;
});

// ---------------------------------------------------------------------------------------------
section('Deletion');
// ---------------------------------------------------------------------------------------------

check('deleting a policy takes its versions and acceptances with it', function() use ($plugin, $siteId, &$createdPolicyIds) {
    $throwaway = $plugin->policies->create('affiliate', $siteId);
    $version = $plugin->policies->publish($throwaway, 'temp');
    $plugin->acceptance->record($throwaway);

    $id = $throwaway->id;
    Craft::$app->getElements()->deleteElement($throwaway, true);

    $versions = VersionRecord::find()->where(['policyId' => $id])->count();
    $acceptances = AcceptanceRecord::find()->where(['policyId' => $id])->count();

    return $versions == 0 && $acceptances == 0 ?: "$versions versions, $acceptances acceptances left";
});

check('deleting a policy releases its handle', function() use ($plugin, $siteId) {
    $first = $plugin->policies->create('shipping', $siteId);
    $handle = $first->handle;
    Craft::$app->getElements()->deleteElement($first, true);

    $second = $plugin->policies->create('shipping', $siteId);
    $released = $second->handle === $handle;
    Craft::$app->getElements()->deleteElement($second, true);

    return $released ?: 'the handle was parked';
});

// ---------------------------------------------------------------------------------------------

echo "\n";

if ($failures !== []) {
    echo "Failures:\n";

    foreach ($failures as $failure) {
        echo "  - $failure\n";
    }

    echo "\n";
}

echo "$passed passed, $failed failed\n";

exit($failed === 0 ? 0 : 1);
