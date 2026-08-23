<?php

namespace justinholtweb\toss\migrations;

use craft\db\Migration;
use craft\db\Table;
use craft\helpers\Db;
use craft\helpers\StringHelper;

/**
 * Toss's schema.
 *
 * Seven tables, in three groups.
 *
 * **The policy** splits across `toss_policies` and `toss_policysites` for the same reason Craft
 * splits elements: what a document *is* — a privacy policy, handle `privacy` — is the same on
 * every site, and what it *says* is not. Conflating them is how a site ends up serving one site's
 * compiled text under another site's URL.
 *
 * **The record** is `toss_versions` and `toss_acceptances`, and it is append-only in both. The
 * question a business eventually has to answer is "what did this customer agree to, and when",
 * and no amount of current-state modelling answers it. An acceptance points at a version id, not
 * at a policy: a policy changes, and what somebody agreed to does not.
 *
 * **The consent machinery** is `toss_consents` and `toss_scripts`. Consent is stored against an
 * opaque token that lives in a first-party cookie, not against a user, because most of the people
 * making the decision are not signed in — and the ones who are made it before they signed in.
 */
class Install extends Migration
{
    public function safeUp(): bool
    {
        $this->createTables();
        $this->createIndexes();
        $this->addForeignKeys();
        $this->seed();

        return true;
    }

    public function safeDown(): bool
    {
        // Children first: Postgres will not drop a table another still references.
        $this->dropTableIfExists('{{%toss_acceptances}}');
        $this->dropTableIfExists('{{%toss_versions}}');
        $this->dropTableIfExists('{{%toss_policysites}}');
        $this->dropTableIfExists('{{%toss_policies}}');
        $this->dropTableIfExists('{{%toss_consents}}');
        $this->dropTableIfExists('{{%toss_scripts}}');
        $this->dropTableIfExists('{{%toss_answers}}');

        return true;
    }

    private function createTables(): void
    {
        $this->createTable('{{%toss_policies}}', [
            'id' => $this->integer()->notNull(),
            'policyType' => $this->string(32)->notNull(),
            'handle' => $this->string(64)->notNull(),
            'sortOrder' => $this->integer()->notNull()->defaultValue(0),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
            'PRIMARY KEY([[id]])',
        ]);

        $this->createTable('{{%toss_policysites}}', [
            'id' => $this->primaryKey(),
            'policyId' => $this->integer()->notNull(),
            'siteId' => $this->integer()->notNull(),
            'html' => $this->mediumText(),
            'plainText' => $this->mediumText(),
            // The exact inputs this text was compiled from. Comparing a fresh stamp with a stored
            // one is the whole of drift detection.
            'stamp' => $this->text(),
            'overrides' => $this->text(),
            'customSections' => $this->text(),
            'warnings' => $this->text(),
            'compiledAt' => $this->dateTime(),
            'publishedVersionId' => $this->integer(),
            'publishedAt' => $this->dateTime(),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);

        $this->createTable('{{%toss_answers}}', [
            'id' => $this->primaryKey(),
            // Null is the global questionnaire. A site row holds only the keys that differ, so
            // that a translated site does not have to restate the company's address.
            'siteId' => $this->integer(),
            'answers' => $this->text(),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);

        $this->createTable('{{%toss_versions}}', [
            'id' => $this->primaryKey(),
            'policyId' => $this->integer()->notNull(),
            'siteId' => $this->integer()->notNull(),
            // Numbered per policy per site, from 1. Shown to humans; never reused.
            'num' => $this->integer()->notNull(),
            'html' => $this->mediumText(),
            'plainText' => $this->mediumText(),
            'stamp' => $this->text(),
            'note' => $this->string(255),
            'summary' => $this->text(),
            'libraryVersion' => $this->string(32),
            'effectiveDate' => $this->dateTime(),
            // Set when the change is material enough that everyone should agree again.
            'requiresAcceptance' => $this->boolean()->notNull()->defaultValue(false),
            'publishedBy' => $this->integer(),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);

        $this->createTable('{{%toss_acceptances}}', [
            'id' => $this->primaryKey(),
            'policyId' => $this->integer()->notNull(),
            'siteId' => $this->integer()->notNull(),
            // Not null, and never repointed. An acceptance whose version can move is not evidence.
            'versionId' => $this->integer()->notNull(),
            'userId' => $this->integer(),
            'token' => $this->string(64),
            'context' => $this->string(64),
            'reference' => $this->string(255),
            'evidence' => $this->text(),
            // Hashed, not stored. The audit value of an IP is "was it the same one", and a hash
            // answers that without keeping a personal identifier in a table nobody prunes.
            'ipHash' => $this->string(64),
            'userAgent' => $this->string(512),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);

        $this->createTable('{{%toss_consents}}', [
            'id' => $this->primaryKey(),
            'token' => $this->string(64)->notNull(),
            'siteId' => $this->integer()->notNull(),
            'categories' => $this->text(),
            // Bumped when the script inventory changes, which is what re-asks a returning visitor
            // who consented to a set of vendors that no longer exists.
            'revision' => $this->integer()->notNull()->defaultValue(1),
            'source' => $this->string(32),
            'ipHash' => $this->string(64),
            'userAgent' => $this->string(512),
            'userId' => $this->integer(),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);

        $this->createTable('{{%toss_scripts}}', [
            'id' => $this->primaryKey(),
            'scriptKey' => $this->string(64)->notNull(),
            'name' => $this->string(128)->notNull(),
            'category' => $this->string(32)->notNull()->defaultValue('marketing'),
            'placement' => $this->string(16)->notNull()->defaultValue('head'),
            'code' => $this->text(),
            'params' => $this->text(),
            'cookies' => $this->text(),
            'privacyUrl' => $this->string(255),
            'purpose' => $this->string(255),
            // Null means every site. A per-site row wins over the null one with the same key.
            'siteId' => $this->integer(),
            'enabled' => $this->boolean()->notNull()->defaultValue(true),
            'custom' => $this->boolean()->notNull()->defaultValue(false),
            'sortOrder' => $this->integer()->notNull()->defaultValue(0),
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);
    }

    private function createIndexes(): void
    {
        $this->createIndex(null, '{{%toss_policies}}', ['handle'], true);
        $this->createIndex(null, '{{%toss_policies}}', ['policyType'], false);
        $this->createIndex(null, '{{%toss_policysites}}', ['policyId', 'siteId'], true);
        $this->createIndex(null, '{{%toss_policysites}}', ['siteId'], false);
        $this->createIndex(null, '{{%toss_answers}}', ['siteId'], false);
        $this->createIndex(null, '{{%toss_versions}}', ['policyId', 'siteId', 'num'], true);
        $this->createIndex(null, '{{%toss_versions}}', ['policyId', 'siteId', 'dateCreated'], false);
        $this->createIndex(null, '{{%toss_acceptances}}', ['versionId'], false);
        $this->createIndex(null, '{{%toss_acceptances}}', ['policyId', 'siteId'], false);
        $this->createIndex(null, '{{%toss_acceptances}}', ['userId'], false);
        $this->createIndex(null, '{{%toss_acceptances}}', ['token'], false);
        $this->createIndex(null, '{{%toss_consents}}', ['token', 'siteId'], true);
        $this->createIndex(null, '{{%toss_consents}}', ['siteId'], false);
        $this->createIndex(null, '{{%toss_scripts}}', ['scriptKey', 'siteId'], true);
        $this->createIndex(null, '{{%toss_scripts}}', ['category'], false);
    }

    private function addForeignKeys(): void
    {
        $this->addForeignKey(null, '{{%toss_policies}}', ['id'], Table::ELEMENTS, ['id'], 'CASCADE', null);
        $this->addForeignKey(null, '{{%toss_policysites}}', ['policyId'], '{{%toss_policies}}', ['id'], 'CASCADE', null);
        $this->addForeignKey(null, '{{%toss_policysites}}', ['siteId'], Table::SITES, ['id'], 'CASCADE', 'CASCADE');
        $this->addForeignKey(null, '{{%toss_answers}}', ['siteId'], Table::SITES, ['id'], 'CASCADE', 'CASCADE');
        $this->addForeignKey(null, '{{%toss_versions}}', ['policyId'], '{{%toss_policies}}', ['id'], 'CASCADE', null);
        $this->addForeignKey(null, '{{%toss_versions}}', ['siteId'], Table::SITES, ['id'], 'CASCADE', 'CASCADE');
        $this->addForeignKey(null, '{{%toss_versions}}', ['publishedBy'], Table::USERS, ['id'], 'SET NULL', null);
        $this->addForeignKey(null, '{{%toss_acceptances}}', ['policyId'], '{{%toss_policies}}', ['id'], 'CASCADE', null);
        $this->addForeignKey(null, '{{%toss_acceptances}}', ['versionId'], '{{%toss_versions}}', ['id'], 'CASCADE', null);
        // An acceptance outlives the account that made it. Deleting a user must not shred the
        // evidence that the terms were agreed to, only the link to who agreed.
        $this->addForeignKey(null, '{{%toss_acceptances}}', ['userId'], Table::USERS, ['id'], 'SET NULL', null);
        $this->addForeignKey(null, '{{%toss_acceptances}}', ['siteId'], Table::SITES, ['id'], 'CASCADE', 'CASCADE');
        $this->addForeignKey(null, '{{%toss_consents}}', ['siteId'], Table::SITES, ['id'], 'CASCADE', 'CASCADE');
        $this->addForeignKey(null, '{{%toss_consents}}', ['userId'], Table::USERS, ['id'], 'SET NULL', null);
        $this->addForeignKey(null, '{{%toss_scripts}}', ['siteId'], Table::SITES, ['id'], 'CASCADE', 'CASCADE');
    }

    /**
     * A fresh install is not blank.
     *
     * Every Craft site sets a session cookie and a CSRF cookie whether or not anybody writes them
     * down, so they are in the script inventory from the first minute, in the necessary category,
     * and they carry no code because there is nothing to inject — they exist so the cookie policy
     * lists what the site actually sets rather than only what an editor remembered to add.
     */
    private function seed(): void
    {
        $now = Db::prepareDateForDb(new \DateTime());

        $this->insert('{{%toss_answers}}', [
            'siteId' => null,
            'answers' => '{}',
            'dateCreated' => $now,
            'dateUpdated' => $now,
            'uid' => StringHelper::UUID(),
        ]);

        $seeded = [
            [
                'scriptKey' => 'craft-session',
                'name' => 'Session',
                'purpose' => 'Keeps you signed in and remembers your session between pages.',
                'cookies' => '["CraftSessionId"]',
            ],
            [
                'scriptKey' => 'craft-csrf',
                'name' => 'Security token',
                'purpose' => 'Protects forms against cross-site request forgery.',
                'cookies' => '["CRAFT_CSRF_TOKEN"]',
            ],
        ];

        foreach ($seeded as $order => $row) {
            $this->insert('{{%toss_scripts}}', $row + [
                'category' => 'necessary',
                'placement' => 'none',
                'code' => '',
                'params' => '{}',
                'siteId' => null,
                'enabled' => true,
                'custom' => false,
                'sortOrder' => $order,
                'dateCreated' => $now,
                'dateUpdated' => $now,
                'uid' => StringHelper::UUID(),
            ]);
        }
    }
}
