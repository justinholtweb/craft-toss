<?php

namespace justinholtweb\toss\records;

use craft\db\ActiveRecord;

/**
 * What a policy currently *says*, on one site.
 *
 * @property int $id
 * @property int $policyId
 * @property int $siteId
 * @property string|null $html
 * @property string|null $plainText
 * @property string|null $stamp
 * @property string|null $overrides
 * @property string|null $customSections
 * @property string|null $warnings
 * @property string|null $compiledAt
 * @property int|null $publishedVersionId
 * @property string|null $publishedAt
 */
class PolicySiteRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%toss_policysites}}';
    }
}
