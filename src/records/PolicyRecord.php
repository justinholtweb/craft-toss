<?php

namespace justinholtweb\toss\records;

use craft\db\ActiveRecord;

/**
 * What a policy *is*. Not localized — a privacy policy is a privacy policy on every site.
 *
 * @property int $id
 * @property string $policyType
 * @property string $handle
 * @property int $sortOrder
 */
class PolicyRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%toss_policies}}';
    }
}
