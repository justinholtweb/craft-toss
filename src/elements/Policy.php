<?php

namespace justinholtweb\toss\elements;

use Craft;
use craft\base\Element;
use craft\elements\actions\Delete;
use craft\elements\db\ElementQueryInterface;
use craft\helpers\Cp;
use craft\helpers\Db;
use craft\helpers\Html;
use craft\helpers\Json;
use craft\helpers\UrlHelper;
use craft\models\FieldLayout;
use craft\web\CpScreenResponseBehavior;
use justinholtweb\toss\elements\db\PolicyQuery;
use justinholtweb\toss\models\Compilation;
use justinholtweb\toss\Plugin;
use justinholtweb\toss\records\PolicyRecord;
use justinholtweb\toss\records\PolicySiteRecord;
use yii\web\Response;

/**
 * A legal policy.
 *
 * Localized, with URIs, because a policy is a page people link to — and because on a multi-site
 * install the German privacy policy and the English one are the same policy saying different
 * things, which is exactly what Craft's localized elements are for.
 *
 * The element carries the per-site half of the row. `$html` is the *compiled* text, and reading
 * it never compiles: a half-typed address must not appear on a live privacy policy the moment
 * somebody saves the questionnaire, and a compile does not belong on a page view.
 */
class Policy extends Element
{
    public string $policyType = 'privacy';
    public string $handle = '';
    public int $sortOrder = 0;

    // Per-site.
    //
    // The JSON and date columns are deliberately untyped. `ElementQuery` populates an element by
    // assigning raw database columns straight onto public properties, so a typed `?array $stamp`
    // takes a TypeError on the JSON string the driver hands back — before any code of ours runs.
    // They are normalised once, in `init()`, which runs after the row has been assigned.
    public ?string $html = null;
    public ?string $plainText = null;

    /** @var array|string|null */
    public $stamp = null;

    /** @var array|string|null */
    public $overrides = null;

    /** @var array|string|null */
    public $customSections = null;

    /** @var array|string|null */
    public $warnings = null;

    /** @var \DateTime|string|null */
    public $compiledAt = null;

    public ?int $publishedVersionId = null;

    /** @var \DateTime|string|null */
    public $publishedAt = null;

    private ?Compilation $_compilation = null;

    public function init(): void
    {
        foreach (['stamp', 'overrides', 'customSections', 'warnings'] as $property) {
            $value = $this->$property;

            if (is_string($value)) {
                $decoded = Json::decodeIfJson($value);
                $this->$property = is_array($decoded) ? $decoded : [];
            }
        }

        // Read back **as UTC, explicitly**. These columns hold bare `Y-m-d H:i:s` strings with no
        // zone, and `afterSave()` writes them through `Db::prepareDateForDb()`, which converts to
        // UTC. Letting the default zone decide here instead moves the published effective date by
        // a day for anybody west of Greenwich — and since that date is a *fact* the text quotes,
        // the policy then reads as drifted the moment it is published.
        foreach (['compiledAt', 'publishedAt'] as $property) {
            if ($this->$property !== null && !$this->$property instanceof \DateTime) {
                $this->$property = \DateTime::createFromFormat(
                    'Y-m-d H:i:s',
                    (string)$this->$property,
                    new \DateTimeZone('UTC')
                ) ?: null;
            }
        }

        parent::init();
    }

    public static function displayName(): string
    {
        return Craft::t('toss', 'Policy');
    }

    public static function pluralDisplayName(): string
    {
        return Craft::t('toss', 'Policies');
    }

    public static function lowerDisplayName(): string
    {
        return Craft::t('toss', 'policy');
    }

    public static function pluralLowerDisplayName(): string
    {
        return Craft::t('toss', 'policies');
    }

    public static function refHandle(): ?string
    {
        return 'policy';
    }

    public static function hasTitles(): bool
    {
        return true;
    }

    public static function hasUris(): bool
    {
        return true;
    }

    public static function isLocalized(): bool
    {
        return true;
    }

    public static function hasStatuses(): bool
    {
        return true;
    }

    /** @return PolicyQuery */
    public static function find(): ElementQueryInterface
    {
        return new PolicyQuery(static::class);
    }

    /**
     * The base `ElementQuery` stores `ref` and applies it nowhere — each element type has to do it
     * itself, or `{policy:privacy:url}` silently resolves to whichever policy sorts first.
     */
    public function getRef(): ?string
    {
        return $this->handle;
    }

    protected static function defineSources(?string $context = null): array
    {
        $sources = [
            [
                'key' => '*',
                'label' => Craft::t('toss', 'All policies'),
                'defaultSort' => ['sortOrder', 'asc'],
            ],
        ];

        $types = Plugin::getInstance()->library->types();
        $inUse = PolicyRecord::find()->select(['policyType'])->distinct()->column();

        if ($inUse) {
            $sources[] = ['heading' => Craft::t('toss', 'Type')];

            foreach ($types as $key => $definition) {
                if (!in_array($key, $inUse, true)) {
                    continue;
                }

                $sources[] = [
                    'key' => 'type:' . $key,
                    'label' => $definition['name'],
                    'criteria' => ['policyType' => $key],
                    'defaultSort' => ['sortOrder', 'asc'],
                ];
            }
        }

        return $sources;
    }

    protected static function defineActions(?string $source = null): array
    {
        return [
            [
                'type' => Delete::class,
                'confirmationMessage' => Craft::t('toss', 'Delete this policy? Its published versions and the record of who accepted them go with it.'),
                'successMessage' => Craft::t('toss', 'Policies deleted.'),
            ],
        ];
    }

    protected static function defineTableAttributes(): array
    {
        return [
            'title' => Craft::t('toss', 'Policy'),
            'policyType' => Craft::t('toss', 'Type'),
            'handle' => Craft::t('toss', 'Handle'),
            'publishedState' => Craft::t('toss', 'Published'),
            'driftState' => Craft::t('toss', 'Current'),
            'uri' => Craft::t('toss', 'URI'),
            'dateUpdated' => Craft::t('toss', 'Updated'),
        ];
    }

    protected static function defineDefaultTableAttributes(string $source): array
    {
        return ['policyType', 'publishedState', 'driftState', 'uri'];
    }

    protected static function defineSortOptions(): array
    {
        return [
            'title' => Craft::t('toss', 'Title'),
            'policyType' => Craft::t('toss', 'Type'),
            [
                'label' => Craft::t('toss', 'Date updated'),
                'orderBy' => 'elements.dateUpdated',
                'attribute' => 'dateUpdated',
            ],
        ];
    }

    protected static function defineSearchableAttributes(): array
    {
        return ['title', 'handle', 'policyType', 'plainText'];
    }

    protected function attributeHtml(string $attribute): string
    {
        return match ($attribute) {
            'policyType' => Html::encode($this->typeName()),
            'handle' => Html::tag('code', Html::encode($this->handle)),
            'publishedState' => $this->publishedVersionId
                ? Cp::statusLabelHtml(['color' => 'green', 'label' => Craft::t('toss', 'v{num}', ['num' => $this->versionNumber() ?? '?'])])
                : Cp::statusLabelHtml(['color' => 'gray', 'label' => Craft::t('toss', 'Draft')]),
            'driftState' => $this->isStale()
                ? Cp::statusLabelHtml(['color' => 'orange', 'label' => Craft::t('toss', 'Out of date')])
                : Cp::statusLabelHtml(['color' => 'green', 'label' => Craft::t('toss', 'Current')]),
            default => parent::attributeHtml($attribute),
        };
    }

    public function getFieldLayout(): ?FieldLayout
    {
        return null;
    }

    public function canView(mixed $user): bool
    {
        return $user->can(Plugin::PERMISSION_VIEW);
    }

    public function canSave(mixed $user): bool
    {
        return $user->can(Plugin::PERMISSION_MANAGE);
    }

    public function canDelete(mixed $user): bool
    {
        return $user->can(Plugin::PERMISSION_MANAGE);
    }

    public function canCreateDrafts(mixed $user): bool
    {
        return false;
    }

    public function getCpEditUrl(): ?string
    {
        return UrlHelper::cpUrl('toss/policies/' . $this->id);
    }

    protected function cpEditUrl(): ?string
    {
        return $this->getCpEditUrl();
    }

    public function prepareEditScreen(Response $response, string $containerId): void
    {
        /** @var CpScreenResponseBehavior $response @phpstan-ignore varTag.nativeType (the behavior is attached at runtime) */
        $response->crumbs([
            ['label' => Craft::t('toss', 'Toss'), 'url' => UrlHelper::cpUrl('toss/policies')],
            ['label' => Craft::t('toss', 'Policies'), 'url' => UrlHelper::cpUrl('toss/policies')],
        ]);
    }

    public function typeName(): string
    {
        return Plugin::getInstance()->library->typeName($this->policyType);
    }

    /** The compilation this policy *would* produce right now. Never written by reading it. */
    public function freshCompilation(): Compilation
    {
        return $this->_compilation ??= Plugin::getInstance()->compiler->compile($this, $this->siteId);
    }

    public function versionNumber(): ?int
    {
        if (!$this->publishedVersionId) {
            return null;
        }

        return Plugin::getInstance()->policies->versionNumber($this->publishedVersionId);
    }

    /**
     * Whether what is published has fallen behind what the answers and library now say.
     *
     * Comparing stamps rather than HTML catches all three causes at once — a reworded clause from
     * a `composer update`, a changed answer, a newly added vendor — where checking clause versions
     * alone would catch only the first.
     */
    public function isStale(): bool
    {
        if (!$this->publishedVersionId) {
            return false;
        }

        $stored = $this->stamp;

        if (!is_array($stored) || $stored === []) {
            return true;
        }

        return $this->freshCompilation()->digest() !== hash('sha256', Json::encode($stored));
    }

    public function afterSave(bool $isNew): void
    {
        if (!$this->propagating) {
            $record = $isNew ? new PolicyRecord() : PolicyRecord::findOne($this->id);

            if (!$record) {
                $record = new PolicyRecord();
            }

            $record->id = $this->id;
            $record->policyType = $this->policyType;
            $record->handle = $this->handle;
            $record->sortOrder = $this->sortOrder;
            $record->save(false);
        }

        $siteRecord = PolicySiteRecord::findOne(['policyId' => $this->id, 'siteId' => $this->siteId])
            ?? new PolicySiteRecord(['policyId' => $this->id, 'siteId' => $this->siteId]);

        $siteRecord->html = $this->html;
        $siteRecord->plainText = $this->plainText;
        $siteRecord->stamp = $this->stamp !== null ? Json::encode($this->stamp) : null;
        $siteRecord->overrides = Json::encode($this->overrides ?? []);
        $siteRecord->customSections = Json::encode($this->customSections ?? []);
        $siteRecord->warnings = Json::encode($this->warnings ?? []);
        $siteRecord->compiledAt = $this->compiledAt ? Db::prepareDateForDb($this->compiledAt) : null;
        $siteRecord->publishedVersionId = $this->publishedVersionId;
        $siteRecord->publishedAt = $this->publishedAt ? Db::prepareDateForDb($this->publishedAt) : null;
        $siteRecord->save(false);

        parent::afterSave($isNew);
    }

    public function getUriFormat(): ?string
    {
        $settings = Plugin::getInstance()->getSettings();

        if (trim($settings->uriFormat) === '') {
            return null;
        }

        return str_replace('{slug}', $this->slug ?: $this->handle, $settings->uriFormat);
    }

    protected function route(): array|string|null
    {
        return [
            'templates/render',
            [
                'template' => 'toss/_render/policy.twig',
                'variables' => ['policy' => $this],
            ],
        ];
    }

    protected function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['policyType', 'handle'], 'required'];
        $rules[] = [['handle'], 'string', 'max' => 64];
        $rules[] = [['handle'], 'match', 'pattern' => '/^[a-z][a-z0-9\-]*$/', 'message' => Craft::t('toss', 'A handle is lower case letters, numbers and hyphens.')];

        return $rules;
    }
}
