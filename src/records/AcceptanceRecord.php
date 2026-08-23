<?php

namespace justinholtweb\toss\records;

use craft\db\ActiveRecord;

/**
 * Somebody agreed to a specific version, at a specific moment.
 *
 * @property int $id
 * @property int $policyId
 * @property int $siteId
 * @property int $versionId
 * @property int|null $userId
 * @property string|null $token
 * @property string|null $context
 * @property string|null $reference
 * @property string|null $evidence
 * @property string|null $ipHash
 * @property string|null $userAgent
 */
class AcceptanceRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%toss_acceptances}}';
    }
}
