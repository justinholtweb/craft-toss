<?php

namespace justinholtweb\toss\records;

use craft\db\ActiveRecord;

/**
 * A published version. Append-only: nothing in Toss updates one of these after it is written,
 * because a version that can be edited is not a record of what was published.
 *
 * @property int $id
 * @property int $policyId
 * @property int $siteId
 * @property int $num
 * @property string|null $html
 * @property string|null $plainText
 * @property string|null $stamp
 * @property string|null $note
 * @property string|null $summary
 * @property string|null $libraryVersion
 * @property string|null $effectiveDate
 * @property bool $requiresAcceptance
 * @property int|null $publishedBy
 */
class VersionRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%toss_versions}}';
    }
}
