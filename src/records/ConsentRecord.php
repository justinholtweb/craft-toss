<?php

namespace justinholtweb\toss\records;

use craft\db\ActiveRecord;

/**
 * A cookie consent decision, against an opaque token rather than a person.
 *
 * @property int $id
 * @property string $token
 * @property int $siteId
 * @property string|null $categories
 * @property int $revision
 * @property string|null $source
 * @property string|null $ipHash
 * @property string|null $userAgent
 * @property int|null $userId
 */
class ConsentRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%toss_consents}}';
    }
}
