<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE dietary_properties
            ADD COLUMN allows_may_contain boolean
                GENERATED ALWAYS AS (type IN ('allergen', 'intolerance')) STORED,
            ADD CONSTRAINT dietary_properties_may_contain_target UNIQUE (id, allows_may_contain)
        ");

        // The extra foreign key only applies to may_contain rows. The original FK remains in use for all statuses.
        // NOT VALID preserves legacy rows with missing sources while checking all future inserts and updates.
        DB::statement(<<<'SQL'
            ALTER TABLE ingredient_dietary_properties
            ADD COLUMN requires_may_contain boolean
                GENERATED ALWAYS AS (CASE WHEN status = 'may_contain' THEN TRUE END) STORED,
            ADD CONSTRAINT ingredient_dietary_properties_may_contain_type_fk
                FOREIGN KEY (dietary_property_id, requires_may_contain)
                REFERENCES dietary_properties (id, allows_may_contain),
            ADD CONSTRAINT ingredient_dietary_properties_documented_source_check
                CHECK (
                    (status = 'unknown' AND source IS NULL)
                    OR (source IS NOT NULL AND
                        btrim(source, U&'\0009\000A\000B\000C\000D\0020\0085\00A0\1680\2000\2001\2002\2003\2004\2005\2006\2007\2008\2009\200A\2028\2029\202F\205F\3000')
                            COLLATE "C" !~ U&'^$|[\0001-\001F\007F-\009F]')
                ) NOT VALID
            SQL);
    }

    public function down(): void
    {
        DB::statement('
            ALTER TABLE ingredient_dietary_properties
            DROP CONSTRAINT ingredient_dietary_properties_may_contain_type_fk,
            DROP CONSTRAINT ingredient_dietary_properties_documented_source_check,
            DROP COLUMN requires_may_contain
        ');
        DB::statement('
            ALTER TABLE dietary_properties
            DROP CONSTRAINT dietary_properties_may_contain_target,
            DROP COLUMN allows_may_contain
        ');
    }
};
