<?php
/**
 * What a non-admin can put into a policy or onto every page — checked in the plugin-testing
 * harness, partly over HTTP.
 *
 *     docker exec -w /var/www/html ddev-plugin-testing-web php /var/www/craft-toss/tests/integration/security.php
 *
 * Until 5.0.1: clause overrides and custom sections were published as written, so "Create and edit
 * policies" could put a <script> in a policy that ran for admins in the editor and for every
 * reader; "Manage cookie scripts" could write custom script for every page, and a preset's
 * parameters were substituted into its <script> unchecked; and the subnav offered screens that
 * answered 403.
 *
 * Self-cleaning.
 */

$root = getcwd();
require $root . '/bootstrap.php';

/** @var craft\console\Application $app */
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';

use craft\elements\User;
use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use justinholtweb\toss\models\ScriptEntry;
use justinholtweb\toss\Plugin;
use justinholtweb\toss\records\ScriptRecord;

$passed = 0;
$failed = 0;

function check(string $label, callable $test): void
{
    global $passed, $failed;

    try {
        $result = $test();
    } catch (Throwable $e) {
        $result = get_class($e) . ': ' . $e->getMessage();
    }

    if ($result === true) {
        $passed++;
        echo "  ✓ $label\n";
    } else {
        $failed++;
        echo "  ✗ $label\n    " . (is_string($result) ? $result : var_export($result, true)) . "\n";
    }
}

Craft::$app->getPlugins()->loadPlugins();

// craft-penny's broken beforeSaveElement handler (see craft-bird's checks.php) — detached in-process only.
if (Craft::$app->getPlugins()->isPluginEnabled('penny')) {
    yii\base\Event::off(craft\services\Elements::class, craft\services\Elements::EVENT_BEFORE_SAVE_ELEMENT);
}

$plugin = Plugin::getInstance();
$siteId = Craft::$app->getSites()->getPrimarySite()->id;
$run = bin2hex(random_bytes(3));
$password = 'Toss-' . bin2hex(random_bytes(6));
$cleanup = ['users' => [], 'policies' => [], 'scripts' => []];

register_shutdown_function(function() use (&$cleanup) {
    foreach ($cleanup['policies'] as $policy) {
        Craft::$app->getElements()->deleteElement($policy, true);
    }
    foreach ($cleanup['scripts'] as $id) {
        ScriptRecord::deleteAll(['id' => $id]);
    }
    foreach ($cleanup['users'] as $user) {
        Craft::$app->getElements()->deleteElement($user, true);
    }
});

$payload = "<script>window.tossOwned$run=1</script>";
$compile = static fn(array $overrides = [], array $custom = []) => $plugin->compiler->compileFrom([
    'policyType' => 'privacy',
    'facts' => $plugin->questionnaire->facts($siteId),
    'regimes' => $plugin->questionnaire->regimes($siteId),
    'overrides' => $overrides,
    'customSections' => $custom,
    'scripts' => $plugin->consent->scripts($siteId),
]);
$firstClause = array_key_first(array_filter(
    array_map(fn($s) => $s, $compile()->sections),
    fn($section) => !$section->custom,
));
$clauseKey = $compile()->sections[$firstClause]->key;

echo "\nWhat a policy will publish\n";

check('a script in a clause override is removed', function() use ($compile, $clauseKey, $payload, $run) {
    $html = $compile([$clauseKey => ['body' => "<p>Kept $run</p>$payload"]])->html;

    return str_contains($html, "Kept $run") && !str_contains($html, "tossOwned$run") && !str_contains($html, '<script') ?: 'script survived';
});

check('…and so are event handlers and javascript: links', function() use ($compile, $clauseKey, $run) {
    $html = $compile([$clauseKey => ['body' => "<p onclick=\"alert(1)\">Click $run</p><a href=\"javascript:alert(1)\">x</a><img src=x onerror=alert(1)>"]])->html;

    return str_contains($html, "Click $run") && !str_contains($html, 'onclick') && !str_contains($html, 'javascript:') && !str_contains($html, 'onerror')
        ?: 'a handler survived';
});

check('a script in a custom section is removed', function() use ($compile, $payload, $run) {
    $html = $compile([], [['heading' => "Extra $run", 'body' => "<p>Custom $run</p>$payload"]])->html;

    return str_contains($html, "Custom $run") && !str_contains($html, "tossOwned$run") ?: 'script survived';
});

check('ordinary markup, and a placeholder inside a link, still come through', function() use ($compile, $clauseKey, $plugin, $siteId) {
    // Any fact with a plain value: the point is that the placeholder is filled in *before* the
    // purifier sees the link, which would otherwise mangle `{{ … }}` inside an href.
    $raw = array_flip($plugin->library->rawFacts());
    $key = null;
    foreach ($plugin->questionnaire->facts($siteId) as $k => $v) {
        if (!isset($raw[$k]) && is_string($v) && preg_match('/^[A-Za-z0-9]{3,40}$/', $v)) {
            $key = $k;
            break;
        }
    }
    if ($key === null) {
        return 'no plain fact to put in a link';
    }
    $value = $plugin->questionnaire->facts($siteId)[$key];
    $html = $compile([$clauseKey => ['body' => "<p>See <a href=\"https://example.com/{{ $key }}\">this</a>.</p><ul><li><strong>One</strong></li></ul>"]])->html;

    return str_contains($html, 'href="https://example.com/' . $value . '"') && str_contains($html, '<ul><li><strong>One</strong></li></ul>')
        ?: "the link to “{$value}” or the list was lost";
});

check('the library’s own text and tables are left exactly as they were', function() use ($compile) {
    $html = $compile()->html;

    // Sections are <section id=…> — an element and an attribute the purifier would strip.
    return str_contains($html, '<section id="') ?: 'library markup was purified';
});

$policy = $plugin->policies->create('privacy', $siteId);
$cleanup['policies'][] = $policy;
$policy->overrides = [$clauseKey => ['body' => "<p>Override $run</p>$payload"]];
$plugin->policies->compileAndSave($policy);

$user = static function(string $name, array $permissions) use (&$cleanup, $run, $password): User {
    $u = new User(['username' => "toss-$name-$run", 'email' => "toss-$name-$run@example.com", 'newPassword' => $password]);
    Craft::$app->getElements()->saveElement($u, false);
    Craft::$app->getUsers()->activateUser($u);
    Craft::$app->getUserPermissions()->saveUserPermissions($u->id, $permissions);
    $cleanup['users'][] = $u;

    return $u;
};

function client(string $username, string $password): array
{
    $http = new Client(['base_uri' => 'http://localhost/', 'cookies' => new CookieJar(), 'http_errors' => false, 'allow_redirects' => false]);
    $csrf = static fn() => (string)(json_decode((string)$http->get('index.php?p=actions/users/session-info', ['headers' => ['Accept' => 'application/json']])->getBody(), true)['csrfTokenValue'] ?? '');
    $http->post('index.php?p=actions/users/login', ['headers' => ['Accept' => 'application/json'], 'form_params' => ['loginName' => $username, 'password' => $password, 'CRAFT_CSRF_TOKEN' => $csrf()]])->getStatusCode() === 200
        or throw new RuntimeException("Could not sign in as $username");

    return [$http, $csrf];
}

[$adminHttp] = client('admin', 'claudepassword');

check('the editor’s preview shows the override without its script', function() use ($adminHttp, $policy, $run) {
    $html = (string)$adminHttp->get("index.php?p=admin/toss/policies/{$policy->id}")->getBody();

    // The override's own text is in the editor's textarea too, escaped — what matters is that no
    // live <script> carrying it reaches the page.
    return str_contains($html, "Override $run") && !str_contains($html, "<script>window.tossOwned$run") ?: 'preview carries the script, or the override is missing';
});

check('…and so does the stored, publishable HTML', function() use ($policy, $run) {
    $html = (string)$policy->html;

    return str_contains($html, "Override $run") && !str_contains($html, "tossOwned$run") ?: 'stored HTML carries the script';
});

echo "\nCookie scripts\n";

$consentManager = $user('consent', ['accesscp', 'accessplugin-toss', 'toss:viewpolicies', 'toss:manageconsent']);
[$managerHttp, $managerCsrf] = client($consentManager->username, $password);

$custom = new ScriptEntry(['name' => "Custom $run", 'custom' => true, 'category' => 'marketing', 'placement' => 'head', 'code' => '<script>/* admin wrote this */</script>']);
$plugin->consent->saveScript($custom) or throw new RuntimeException(json_encode($custom->getErrors()));
$cleanup['scripts'][] = $custom->id;
$storedCode = static fn(int $id) => (string)ScriptRecord::findOne($id)?->code;

$save = static fn(Client $http, callable $csrf, array $fields) => $http->post('index.php?p=admin/actions/toss/scripts/save', [
    'form_params' => $fields + ['CRAFT_CSRF_TOKEN' => $csrf()],
]);

check('“Manage cookie scripts” can’t change custom code', function() use ($save, $managerHttp, $managerCsrf, $custom, $storedCode, $payload) {
    $status = $save($managerHttp, $managerCsrf, ['scriptId' => $custom->id, 'name' => $custom->name, 'category' => 'marketing', 'placement' => 'head', 'code' => $payload])->getStatusCode();

    return $status === 403 && $storedCode($custom->id) === '<script>/* admin wrote this */</script>' ?: "status $status";
});

check('…or create a custom script with code', function() use ($save, $managerHttp, $managerCsrf, $payload, $run) {
    $status = $save($managerHttp, $managerCsrf, ['name' => "New $run", 'category' => 'marketing', 'placement' => 'head', 'code' => $payload])->getStatusCode();
    $made = ScriptRecord::find()->where(['name' => "New $run"])->exists();

    return $status === 403 && !$made ?: "status $status, created " . var_export($made, true);
});

check('…but can still recategorise one, leaving its code alone', function() use ($save, $managerHttp, $managerCsrf, $custom, $storedCode) {
    $status = $save($managerHttp, $managerCsrf, ['scriptId' => $custom->id, 'name' => $custom->name, 'category' => 'analytics', 'placement' => 'head', 'code' => $custom->code])->getStatusCode();

    return in_array($status, [200, 302], true) && ScriptRecord::findOne($custom->id)->category === 'analytics' && $storedCode($custom->id) === $custom->code ?: "status $status";
});

check('an admin can write custom code', function() use ($save, $adminHttp, $custom, $storedCode, $run) {
    [$http, $csrf] = client('admin', 'claudepassword');
    $status = $save($http, $csrf, ['scriptId' => $custom->id, 'name' => $custom->name, 'category' => 'analytics', 'placement' => 'head', 'code' => "<script>/* $run */</script>"])->getStatusCode();

    return in_array($status, [200, 302], true) && $storedCode($custom->id) === "<script>/* $run */</script>" ?: "status $status";
});

$preset = $plugin->consent->addPreset('ga4', ['measurementId' => 'G-ABC1234567']);
$preset or throw new RuntimeException('Could not add the GA4 preset.');
$cleanup['scripts'][] = $preset->id;

check('a preset’s ID can’t carry script', function() use ($save, $managerHttp, $managerCsrf, $preset) {
    $evil = "G-1');alert(document.cookie);//";
    $save($managerHttp, $managerCsrf, ['scriptId' => $preset->id, 'name' => $preset->name, 'category' => 'analytics', 'placement' => 'head', 'params' => ['measurementId' => $evil]]);
    $stored = json_decode((string)ScriptRecord::findOne($preset->id)->params, true);

    return ($stored['measurementId'] ?? null) === 'G-ABC1234567' ?: 'saved as ' . json_encode($stored);
});

check('…and one already stored renders as nothing rather than as script', function() use ($preset) {
    $entry = new ScriptEntry(['code' => $preset->code, 'params' => ['measurementId' => "G-1');alert(1);//"], 'placement' => 'head']);

    return !str_contains($entry->renderedCode(), 'alert') && str_contains($entry->renderedCode(), "gtag('config','')") ?: 'rendered: ' . substr($entry->renderedCode(), -120);
});

check('a real ID still renders', function() use ($preset) {
    return str_contains($preset->renderedCode(), "gtag('config','G-ABC1234567')") ?: 'not rendered';
});

echo "\nNavigation\n";

check('the subnav only offers screens the user can open', function() use ($plugin, $user) {
    $viewer = $user('viewer', ['accesscp', 'accessplugin-toss', 'toss:viewpolicies']);
    // Acceptances is nested under View policies, and Craft drops a nested permission without its parent.
    $reader = $user('reader', ['accesscp', 'accessplugin-toss', 'toss:viewpolicies', 'toss:viewacceptances']);
    $nav = static function(User $u) use ($plugin): array {
        Craft::$app->getUser()->setIdentity(User::find()->id($u->id)->status(null)->one());

        return array_keys($plugin->getCpNavItem()['subnav'] ?? []);
    };

    $viewerNav = $nav($viewer);
    $readerNav = $nav($reader);
    Craft::$app->getUser()->setIdentity(null);

    return !in_array('acceptances', $viewerNav, true) && in_array('policies', $viewerNav, true)
        && in_array('acceptances', $readerNav, true)
        ?: json_encode(['viewer' => $viewerNav, 'reader' => $readerNav]);
});

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
