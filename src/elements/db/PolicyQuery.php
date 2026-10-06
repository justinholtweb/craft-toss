<?php

namespace justinholtweb\toss\elements\db;

use craft\db\Query;
use craft\elements\db\ElementQuery;
use craft\helpers\Db;

/**
 * @method \justinholtweb\toss\elements\Policy[] all($db = null)
 * @method \justinholtweb\toss\elements\Policy|null one($db = null)
 */
class PolicyQuery extends ElementQuery
{
    public mixed $policyType = null;
    public mixed $handle = null;
    public ?bool $published = null;

    protected array $defaultOrderBy = ['toss_policies.sortOrder' => SORT_ASC];

    public function policyType(mixed $value): static
    {
        $this->policyType = $value;

        return $this;
    }

    public function handle(mixed $value): static
    {
        $this->handle = $value;

        return $this;
    }

    public function published(?bool $value = true): static
    {
        $this->published = $value;

        return $this;
    }

    protected function beforePrepare(): bool
    {
        if (!parent::beforePrepare()) {
            return false;
        }

        $this->joinElementTable('toss_policies');

        // The per-site half is joined into the **outer** query only.
        //
        // Craft joins `elements_sites` into the outer query while `beforePrepare()` is running,
        // but into the subquery only *after* it returns. A join here that references
        // `elements_sites.siteId` therefore works in the outer query and dies in the subquery
        // with "Unknown column elements_sites.siteId" — which surfaces on `all()`, `one()` and
        // `exists()` alike, i.e. everywhere.
        $this->query->leftJoin(
            ['toss_policysites' => '{{%toss_policysites}}'],
            '[[toss_policysites.policyId]] = [[elements.id]] AND [[toss_policysites.siteId]] = [[elements_sites.siteId]]'
        );

        $this->query->addSelect([
            'toss_policies.policyType',
            'toss_policies.handle',
            'toss_policies.sortOrder',
            'toss_policysites.html',
            'toss_policysites.plainText',
            'toss_policysites.stamp',
            'toss_policysites.overrides',
            'toss_policysites.customSections',
            'toss_policysites.warnings',
            'toss_policysites.compiledAt',
            'toss_policysites.publishedVersionId',
            'toss_policysites.publishedAt',
        ]);

        if ($this->policyType !== null) {
            $this->subQuery->andWhere(Db::parseParam('toss_policies.policyType', $this->policyType));
        }

        if ($this->handle !== null) {
            $this->subQuery->andWhere(Db::parseParam('toss_policies.handle', $this->handle));
        }

        if ($this->published !== null) {
            // A correlated EXISTS rather than a join, for the same reason: its condition is a raw
            // string evaluated when the query runs, by which time `elements_sites` really is in
            // the subquery.
            $exists = (new Query())
                ->from(['toss_ps' => '{{%toss_policysites}}'])
                ->where('[[toss_ps.policyId]] = [[elements.id]] AND [[toss_ps.siteId]] = [[elements_sites.siteId]] AND [[toss_ps.publishedVersionId]] IS NOT NULL');

            $this->subQuery->andWhere([$this->published ? 'exists' : 'not exists', $exists]);
        }

        return true;
    }

    /** `ref` is stored by the base query and applied by nobody, so a ref tag needs this. */
    public function ref(mixed $value): static
    {
        return $this->handle($value);
    }
}
