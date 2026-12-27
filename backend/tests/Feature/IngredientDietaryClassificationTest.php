<?php

namespace Tests\Feature;

use App\Enums\DietaryPropertyStatus as Status;
use App\Enums\DietaryPropertyType as Type;
use App\Enums\DietType;
use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Models\IngredientDietaryProperty;
use App\Services\Ingredients\DietaryClassificationConflict;
use App\Services\Ingredients\IngredientDietaryPropertyWriter;
use App\Services\Ingredients\StaleDietaryAssessment;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DietaryPropertySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AssertsDatabaseRejections;
use Tests\TestCase;

class IngredientDietaryClassificationTest extends TestCase
{
    use AssertsDatabaseRejections, RefreshDatabase;

    public function test_default_seeding_adds_the_shared_dictionary_without_product_assessments(): void
    {
        $existing = DietaryProperty::factory()->allergen()->create(['code' => 'milk', 'name' => 'Existing milk label'])->refresh();
        $this->seed(DatabaseSeeder::class);
        $properties = DietaryProperty::query()->orderBy('id')->get();

        $this->assertSame([
            'allergen' => ['celery', 'crustaceans', 'eggs', 'fish', 'gluten', 'lupin', 'milk', 'molluscs',
                'mustard', 'peanuts', 'sesame', 'soy', 'sulphites', 'tree_nuts'],
            'diet' => collect(DietType::values())->sort()->values()->all(),
            'intolerance' => ['fructose', 'gluten', 'lactose', 'sorbitol'],
            'restriction' => ['added_sugar', 'alcohol', 'beef', 'pork', 'processed_food'],
        ], $properties->groupBy(fn (DietaryProperty $property) => $property->type->value)
            ->sortKeys()->map(fn ($group) => $group->pluck('code')->sort()->values()->all())->all());
        $this->assertSame($existing->getAttributes(), $existing->fresh()->getAttributes());
        $this->assertDatabaseCount('ingredients', 0);
        $this->assertDatabaseCount('ingredient_dietary_properties', 0);

        $this->seed(DietaryPropertySeeder::class);
        $this->assertSame($properties->toArray(), DietaryProperty::query()->orderBy('id')->get()->toArray());
    }

    public function test_migration_preserves_legacy_rows_and_rolls_back_without_discarding_new_assessments(): void
    {
        $migration = require database_path('migrations/2026_12_27_100000_extend_ingredient_dietary_property_status.php');
        $integrity = require database_path('migrations/2026_12_27_100100_enforce_dietary_assessment_integrity.php');
        $integrity->down();
        $migration->down();

        $legacy = IngredientDietaryProperty::factory()->absent()->create(['source' => null, 'notes' => 'Legacy assessment']);
        $before = $legacy->refresh()->getAttributes();
        $this->assertDatabaseRejects(
            fn () => $legacy->update(['status' => Status::MayContain]),
            self::SQLSTATE_CHECK_VIOLATION,
        );

        $migration->up();
        $this->assertSame($before, $legacy->refresh()->getAttributes());
        $legacy->update(['status' => Status::MayContain, 'source' => 'review:legacy']);
        $this->assertDatabaseRejects($migration->down(...), self::SQLSTATE_CHECK_VIOLATION);
        $this->assertSame(Status::MayContain, $legacy->fresh()->status);
    }

    public function test_writer_records_statuses_and_updates_provenance_without_duplicating_assignments(): void
    {
        $ingredient = Ingredient::factory()->create();
        $property = DietaryProperty::factory()->allergen()->create();
        $writer = app(IngredientDietaryPropertyWriter::class);
        $unknown = $writer->write($ingredient->id, $property->id, Status::Unknown);
        $this->assertSame(Status::Unknown, $unknown->status);
        $this->assertNull($unknown->source);

        $possible = $writer->write($ingredient->id, $property->id, Status::MayContain, ' label:lot-2 ', 'May contain peanuts.');
        $this->assertSame($unknown->id, $possible->id);
        $this->assertSame(Status::MayContain, $possible->fresh()->status);
        $this->assertSame('label:lot-2', $possible->source);

        $updated = $writer->write($ingredient->id, $property->id, Status::MayContain, 'label:lot-2', 'Precautionary statement, page 2.');
        $this->assertSame('Precautionary statement, page 2.', $updated->refresh()->notes);
        $this->assertSame($updated->getAttributes(), $writer->write($ingredient->id, $property->id, Status::Unknown)->getAttributes());
        $this->assertSame($updated->getAttributes(), $writer->write($ingredient->id, $property->id, Status::MayContain, 'other:label')->getAttributes());
        $this->assertSame(1, $ingredient->dietaryProperties()->count());

        $diet = DietaryProperty::factory()->diet()->create();
        $restriction = DietaryProperty::factory()->restriction()->create();
        $intolerance = DietaryProperty::factory()->intolerance()->create();
        $this->assertSame(Status::Present, $writer->write($ingredient->id, $diet->id, Status::Present, 'review:1')->fresh()->status);
        $this->assertSame(Status::Absent, $writer->write($ingredient->id, $restriction->id, Status::Absent, 'review:1')->fresh()->status);
        $this->assertSame(Status::MayContain, $writer->write($ingredient->id, $intolerance->id, Status::MayContain, 'label:lot-2')->fresh()->status);
    }

    #[DataProvider('invalidAssessments')]
    public function test_writer_rejects_invalid_assessments(Type $type, Status $status, ?string $source): void
    {
        $ingredient = Ingredient::factory()->create();
        $property = DietaryProperty::factory()->create(['type' => $type]);

        try {
            app(IngredientDietaryPropertyWriter::class)->write($ingredient->id, $property->id, $status, $source);
            $this->fail('Invalid assessment was accepted.');
        } catch (InvalidArgumentException) {
            $this->assertFalse($ingredient->dietaryProperties()->exists());
        }
    }

    public static function invalidAssessments(): array
    {
        return [
            'potential diet compatibility' => [Type::Diet, Status::MayContain, 'review:1'],
            'potential restriction' => [Type::Restriction, Status::MayContain, 'review:1'],
            'present without source' => [Type::Allergen, Status::Present, null],
            'absent without source' => [Type::Intolerance, Status::Absent, null],
            'potential without source' => [Type::Allergen, Status::MayContain, null],
            'blank source' => [Type::Allergen, Status::Absent, '   '],
            'Unicode whitespace source' => [Type::Allergen, Status::Absent, "\u{00A0}"],
            'too long source' => [Type::Allergen, Status::Present, str_repeat('a', 256)],
        ];
    }

    public function test_conflicting_assessment_is_reported_without_changing_existing_evidence(): void
    {
        $ingredient = Ingredient::factory()->create();
        $property = DietaryProperty::factory()->allergen()->create();
        $writer = app(IngredientDietaryPropertyWriter::class);
        $existing = $writer->write($ingredient->id, $property->id, Status::Present, 'review:initial', 'Confirmed.');
        $before = $existing->refresh()->getAttributes();

        try {
            $writer->write($ingredient->id, $property->id, Status::Absent, 'label:other', 'Conflicting assessment.');
            $this->fail('Conflicting assessment was accepted.');
        } catch (DietaryClassificationConflict $conflict) {
            $this->assertSame($ingredient->id, $conflict->ingredientId);
            $this->assertSame($property->id, $conflict->propertyId);
            $this->assertSame(Status::Present, $conflict->existingStatus);
            $this->assertSame(Status::Absent, $conflict->proposedStatus);
            $this->assertSame('review:initial', $conflict->existingSource);
            $this->assertSame('label:other', $conflict->proposedSource);
        }

        $this->assertSame($before, $ingredient->dietaryProperties()->sole()->getAttributes());
    }

    public function test_explicit_correction_and_invalidation_preserve_evidence_and_reason(): void
    {
        $assessment = IngredientDietaryProperty::factory()->present()->create(['source' => 'label:1', 'notes' => 'Original.']);
        $writer = app(IngredientDietaryPropertyWriter::class);
        $reviewed = $writer->readForCorrection($assessment->id);

        try {
            $writer->write($assessment->ingredient_id, $assessment->dietary_property_id, Status::Absent, 'label:1');
            $this->fail('A conflicting assessment from the same source was accepted.');
        } catch (DietaryClassificationConflict $conflict) {
            $this->assertSame($conflict->existingSource, $conflict->proposedSource);
        }

        $corrected = $writer->correct($reviewed, Status::Absent, 'label:1', 'Original label was transcribed incorrectly.', 'Corrected.');
        $this->assertSame(Status::Absent, $corrected->status);
        $invalidated = $writer->correct($writer->readForCorrection($assessment->id), Status::Unknown, 'review:expiry', 'The label is outdated.');
        $this->assertSame(Status::Unknown, $invalidated->status);
        $this->assertSame('review:expiry', $invalidated->source);

        $history = DB::table('ingredient_dietary_property_corrections')->where('assessment_id', $assessment->id)->orderBy('id')->get();
        $this->assertCount(2, $history);
        $this->assertEquals(['status' => 'present', 'source' => 'label:1', 'notes' => 'Original.'], json_decode($history[0]->previous_assessment, true));
        $this->assertEquals(['status' => 'absent', 'source' => 'label:1', 'notes' => 'Corrected.'], json_decode($history[0]->corrected_assessment, true));
        $this->assertSame('Original label was transcribed incorrectly.', $history[0]->reason);
        $this->assertSame('The label is outdated.', $history[1]->reason);
    }

    public function test_replaying_an_invalidated_absent_assessment_requires_an_explicit_correction(): void
    {
        $writer = app(IngredientDietaryPropertyWriter::class);
        $assessment = IngredientDietaryProperty::factory()->absent()->create(['source' => 'label:old']);
        $writer->correct($writer->readForCorrection($assessment->id), Status::Unknown, 'review:expiry', 'The old label expired.');

        try {
            $writer->write($assessment->ingredient_id, $assessment->dietary_property_id, Status::Absent, 'label:old');
            $this->fail('The replay restored an invalidated assessment.');
        } catch (DietaryClassificationConflict $conflict) {
            $this->assertSame(Status::Unknown, $conflict->existingStatus);
            $this->assertSame('review:expiry', $conflict->existingSource);
            $this->assertSame('label:old', $conflict->proposedSource);
        }

        $this->assertSame(Status::Unknown, $assessment->refresh()->effectiveStatus());
        $this->assertSame('review:expiry', $assessment->source);
        $this->assertDatabaseCount('ingredient_dietary_property_corrections', 1);
        $reassessed = $writer->correct($writer->readForCorrection($assessment->id), Status::Absent, 'label:new', 'Reviewed the replacement label.');
        $this->assertSame(Status::Absent, $reassessed->effectiveStatus());
        $this->assertSame('label:new', $reassessed->source);
        $this->assertDatabaseCount('ingredient_dietary_property_corrections', 2);
    }

    public function test_unverified_legacy_status_remains_unknown_until_evidence_is_added(): void
    {
        $integrity = require database_path('migrations/2026_12_27_100100_enforce_dietary_assessment_integrity.php');
        $integrity->down();
        $legacy = IngredientDietaryProperty::factory()->absent()->create(['source' => null]);
        $unverified = IngredientDietaryProperty::factory()->present()->create(['source' => "\u{00A0}"]);
        $integrity->up();

        $writer = app(IngredientDietaryPropertyWriter::class);
        $this->assertSame(Status::Unknown, $legacy->effectiveStatus());
        $this->assertSame(Status::Unknown, $unverified->effectiveStatus());
        $writer->write($legacy->ingredient_id, $legacy->dietary_property_id, Status::Unknown);
        $this->assertSame(Status::Absent, $legacy->refresh()->status);
        $this->assertNull($legacy->source);

        $verified = $writer->write($legacy->ingredient_id, $legacy->dietary_property_id, Status::Present, 'label:verified');
        $this->assertSame($legacy->id, $verified->id);
        $this->assertSame(Status::Present, $verified->effectiveStatus());
        $this->assertSame('label:verified', $verified->source);
    }

    public function test_confirming_a_legacy_status_without_notes_preserves_the_original_note(): void
    {
        $integrity = require database_path('migrations/2026_12_27_100100_enforce_dietary_assessment_integrity.php');
        $integrity->down();
        $assessment = IngredientDietaryProperty::factory()->absent()->create([
            'source' => null,
            'notes' => 'Original note about the product.',
        ]);
        $integrity->up();

        $writer = app(IngredientDietaryPropertyWriter::class);
        $writer->write($assessment->ingredient_id, $assessment->dietary_property_id, Status::Absent, 'label:verified');

        $this->assertSame('label:verified', $assessment->refresh()->source);
        $this->assertSame('Original note about the product.', $assessment->notes);
    }

    public function test_replacing_a_legacy_status_without_notes_does_not_inherit_the_contradictory_note(): void
    {
        $integrity = require database_path('migrations/2026_12_27_100100_enforce_dietary_assessment_integrity.php');
        $integrity->down();
        $milk = DietaryProperty::factory()->allergen()->create(['code' => 'milk']);
        $assessment = IngredientDietaryProperty::factory()->for($milk)->absent()->create([
            'source' => null,
            'notes' => 'The product does not contain milk.',
        ]);
        $integrity->up();

        app(IngredientDietaryPropertyWriter::class)->write(
            $assessment->ingredient_id, $milk->id, Status::Present, 'label:verified',
        );

        $this->assertSame(Status::Present, $assessment->refresh()->status);
        $this->assertSame('label:verified', $assessment->source);
        $this->assertNull($assessment->notes);
    }

    public function test_renaming_a_property_after_review_invalidates_the_correction(): void
    {
        $property = DietaryProperty::factory()->allergen()->create(['code' => 'milk']);
        $assessment = IngredientDietaryProperty::factory()->for($property)->absent()->create(['source' => 'label:milk']);
        $writer = app(IngredientDietaryPropertyWriter::class);
        $reviewed = $writer->readForCorrection($assessment->id);

        $property->update(['code' => 'eggs']);

        try {
            $writer->correct($reviewed, Status::Present, 'label:milk:new', 'Reviewed the milk declaration.');
            $this->fail('A correction for the previous property code was accepted.');
        } catch (StaleDietaryAssessment) {
            $this->assertSame(Status::Absent, $assessment->refresh()->status);
            $this->assertSame('label:milk', $assessment->source);
            $this->assertDatabaseCount('ingredient_dietary_property_corrections', 0);
        }

        $corrected = $writer->correct($writer->readForCorrection($assessment->id), Status::Present, 'label:eggs', 'Reviewed the egg declaration.');
        $this->assertSame('label:eggs', $corrected->source);
    }

    public function test_review_of_an_unknown_assessment_does_not_prevent_later_first_evidence(): void
    {
        $writer = app(IngredientDietaryPropertyWriter::class);
        $assessment = IngredientDietaryProperty::factory()->unknown()->create(['source' => null]);
        $writer->correct($writer->readForCorrection($assessment->id), Status::Unknown, 'review:initial', 'No label was available.');

        $documented = $writer->write($assessment->ingredient_id, $assessment->dietary_property_id, Status::Present, 'label:first');
        $this->assertSame(Status::Present, $documented->effectiveStatus());
        $this->assertSame('label:first', $documented->source);
    }

    public function test_unicode_whitespace_only_sources_are_rejected_with_c_collation(): void
    {
        DB::statement('ALTER TABLE ingredient_dietary_properties ALTER COLUMN source TYPE varchar(255) COLLATE "C"');
        $ingredient = Ingredient::factory()->create();
        $allergen = DietaryProperty::factory()->allergen()->create();
        $source = "\u{00A0}";

        $this->assertDatabaseRejects(
            fn () => IngredientDietaryProperty::factory()->for($ingredient)->for($allergen)->present()->create(['source' => $source]),
            self::SQLSTATE_CHECK_VIOLATION,
        );
        $this->assertNull(IngredientDietaryProperty::normalizeSource($source));
        $assessment = IngredientDietaryProperty::factory()->for($ingredient)->for($allergen)->present()
            ->create(['source' => "\u{00A0}label:1\u{3000}"]);
        $this->assertSame(Status::Present, $assessment->effectiveStatus());
        $this->assertSame('label:1', IngredientDietaryProperty::normalizeSource($assessment->source));
    }

    public function test_correction_requires_a_source_reason_and_explicit_review(): void
    {
        $assessment = IngredientDietaryProperty::factory()->present()->create();
        $writer = app(IngredientDietaryPropertyWriter::class);
        $reviewed = $writer->readForCorrection($assessment->id);

        foreach ([[$assessment, 'review:1', 'Valid reason'], [$reviewed, '', 'Valid reason'], [$reviewed, 'review:1', ' ']] as [$record, $source, $reason]) {
            try {
                $writer->correct($record, Status::Unknown, $source, $reason);
                $this->fail('A correction without the required information was accepted.');
            } catch (InvalidArgumentException) {
                $this->assertSame(Status::Present, $assessment->fresh()->status);
            }
        }
        $this->assertDatabaseCount('ingredient_dietary_property_corrections', 0);
    }

    public function test_a_direct_change_after_review_invalidates_the_correction(): void
    {
        $assessment = IngredientDietaryProperty::factory()->present()->create();
        $writer = app(IngredientDietaryPropertyWriter::class);
        $reviewed = $writer->readForCorrection($assessment->id);
        DB::table('ingredient_dietary_properties')->where('id', $assessment->id)->update(['notes' => 'New evidence.']);

        try {
            $writer->correct($reviewed, Status::Unknown, 'review:1', 'Old evidence is outdated.');
            $this->fail('A stale correction was accepted.');
        } catch (StaleDietaryAssessment) {
            $this->assertSame('New evidence.', $assessment->fresh()->notes);
            $this->assertSame(Status::Present, $assessment->fresh()->status);
            $this->assertDatabaseCount('ingredient_dietary_property_corrections', 0);
        }
    }

    public function test_postgresql_enforces_source_and_potential_presence_for_direct_writes(): void
    {
        $diet = DietaryProperty::factory()->diet()->create();
        $restriction = DietaryProperty::factory()->restriction()->create();
        $allergen = DietaryProperty::factory()->allergen()->create();
        $ingredient = Ingredient::factory()->create();
        $this->assertDatabaseRejects(
            fn () => IngredientDietaryProperty::factory()->for($ingredient)->for($diet)->create(['status' => Status::MayContain]),
            self::SQLSTATE_FOREIGN_KEY_VIOLATION,
        );
        $this->assertDatabaseRejects(
            fn () => IngredientDietaryProperty::factory()->for($ingredient)->for($allergen)->present()->create(['source' => null]),
            self::SQLSTATE_CHECK_VIOLATION,
        );
        $dietAssessment = IngredientDietaryProperty::factory()->for($ingredient)->for($diet)->present()->create();
        $this->assertDatabaseRejects(
            fn () => $dietAssessment->update(['status' => Status::MayContain]),
            self::SQLSTATE_FOREIGN_KEY_VIOLATION,
        );
        $assessment = IngredientDietaryProperty::factory()->for($ingredient)->for($allergen)->create(['status' => Status::MayContain]);
        $this->assertDatabaseRejects(
            fn () => $assessment->update(['source' => null]),
            self::SQLSTATE_CHECK_VIOLATION,
        );
        $this->assertDatabaseRejects(
            fn () => DB::table('ingredient_dietary_properties')->where('id', $assessment->id)->update(['dietary_property_id' => $restriction->id]),
            self::SQLSTATE_FOREIGN_KEY_VIOLATION,
        );
        $this->assertDatabaseRejects(
            fn () => $allergen->update(['type' => Type::Restriction]),
            self::SQLSTATE_FOREIGN_KEY_VIOLATION,
        );
        $allergen->refresh()->update(['type' => Type::Intolerance]);
        $this->assertSame(Type::Intolerance, $allergen->fresh()->type);
        $this->assertSame(Status::MayContain, $assessment->fresh()->status);
    }

    public function test_writer_keeps_database_foreign_keys_and_assignment_uniqueness(): void
    {
        $record = IngredientDietaryProperty::factory()->create();
        $attributes = $record->only(['ingredient_id', 'dietary_property_id', 'status', 'created_at', 'updated_at']);
        $attributes['status'] = $record->status->value;

        $this->assertDatabaseRejects(
            fn () => DB::table('ingredient_dietary_properties')->insert($attributes),
            self::SQLSTATE_UNIQUE_VIOLATION,
        );
        $this->assertDatabaseRejects(
            fn () => DB::table('ingredient_dietary_properties')->insert(array_replace($attributes, ['dietary_property_id' => 0])),
            self::SQLSTATE_FOREIGN_KEY_VIOLATION,
        );
    }
}
