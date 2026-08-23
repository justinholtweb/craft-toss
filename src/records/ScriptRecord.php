<?php

namespace justinholtweb\toss\records;

use craft\db\ActiveRecord;

/**
 * A vendor tag, held as data so consent can hold it back.
 *
 * @property int $id
 * @property string $scriptKey
 * @property string $name
 * @property string $category
 * @property string $placement
 * @property string|null $code
 * @property string|null $params
 * @property string|null $cookies
 * @property string|null $privacyUrl
 * @property string|null $purpose
 * @property int|null $siteId
 * @property bool $enabled
 * @property bool $custom
 * @property int $sortOrder
 */
class ScriptRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%toss_scripts}}';
    }
}
