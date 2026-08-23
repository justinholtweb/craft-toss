<?php

namespace justinholtweb\toss\records;

use craft\db\ActiveRecord;

/**
 * The questionnaire. One row with a null `siteId` is the global answer set; a row with a site id
 * holds only the keys that differ from it.
 *
 * @property int $id
 * @property int|null $siteId
 * @property string|null $answers
 */
class AnswerRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%toss_answers}}';
    }
}
