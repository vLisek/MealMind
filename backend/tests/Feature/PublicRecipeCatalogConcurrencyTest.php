<?php

namespace Tests\Feature;

use App\Enums\UnitDimension;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeImage;
use App\Models\RecipeIngredient;
use App\Models\RecipeStep;
use App\Models\RecipeTag;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithRecipeApi;
use Tests\TestCase;

/**
 * Verifies MVCC snapshot consistency for public catalog list, recipe detail,
 * scaling, and image delivery when an owner concurrently switches a recipe to
 * private and updates its content or replaces/deletes its image on another
 * PostgreSQL connection.
 */
class PublicRecipeCatalogConcurrencyTest extends TestCase
{
    use InteractsWithRecipeApi;

    private const WRITER = 'public_catalog_concurrency_writer';

    private ?User $owner = null;

    private ?Recipe $recipe = null;

    private ?Ingredient $publicIngredient = null;

    private ?Ingredient $secretIngredient = null;

    private ?Unit $createdGram = null;

    private Unit $gram;

    private ?RecipeTag $secretTag = null;

    private RecipeIngredient $position;

    private RecipeStep $step;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mealmind_test', DB::selectOne('SELECT current_database() AS name')->name);
        $this->assertSame(0, DB::transactionLevel());
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        config(['database.connections.'.self::WRITER => config('database.connections.pgsql')]);

        Storage::fake('recipe_images');

        $this->owner = $this->createApiUser();
        $this->publicIngredient = Ingredient::factory()->create(['name' => 'Publiczny produkt']);
        $this->secretIngredient = Ingredient::factory()->create(['name' => 'Tajny produkt']);
        $this->secretTag = RecipeTag::factory()->create(['name' => 'Tajny tag', 'slug' => 'tajny-tag-concurrency']);

        $gram = Unit::query()->where('dimension', UnitDimension::Mass->value)->where('is_base', true)->first();
        if ($gram === null) {
            $this->createdGram = Unit::factory()->base(UnitDimension::Mass)->create();
            $gram = $this->createdGram;
        }
        $this->gram = $gram;

        $this->recipe = Recipe::factory()->for($this->owner)->public()->create([
            'title' => 'Publiczny przepis bazowy',
            'servings' => 2,
        ]);
        $this->position = RecipeIngredient::factory()
            ->for($this->recipe)
            ->for($this->publicIngredient)
            ->for($this->gram)
            ->create(['quantity' => '100', 'position' => 1]);
        $this->step = RecipeStep::factory()
            ->for($this->recipe)
            ->create(['instruction' => 'Publiczny krok', 'position' => 1]);
    }

    protected function tearDown(): void
    {
        try {
            DB::purge(self::WRITER);
            $this->recipe?->delete();
            $this->publicIngredient?->delete();
            $this->secretIngredient?->delete();
            $this->secretTag?->delete();
            $this->createdGram?->delete();
            $this->owner?->delete();
        } finally {
            parent::tearDown();
        }
    }

    public function test_in_flight_public_detail_never_leaks_changes_written_after_switching_to_private(): void
    {
        $committed = false;
        $reader = DB::getDefaultConnection();

        DB::listen(function (QueryExecuted $event) use ($reader, &$committed): void {
            if ($committed || $event->connectionName !== $reader || ! preg_match('/\bfrom\s+"?recipes\b/i', $event->sql)) {
                return;
            }

            $writer = DB::connection(self::WRITER);
            $writer->transaction(function () use ($writer): void {
                $now = now();
                $writer->table('recipes')->where('id', $this->recipe->id)->update([
                    'visibility' => 'private',
                    'title' => 'Tajny przepis po zmianie',
                ]);
                $writer->table('recipe_ingredients')->where('id', $this->position->id)->update([
                    'ingredient_id' => $this->secretIngredient->id,
                    'quantity' => '999.000000',
                ]);
                $writer->table('recipe_steps')->where('id', $this->step->id)->update([
                    'instruction' => 'Tajny krok po zmianie',
                ]);
                $writer->table('recipe_tag')->insert([
                    'recipe_id' => $this->recipe->id,
                    'recipe_tag_id' => $this->secretTag->id,
                ]);
                $writer->table('recipe_images')->insert([
                    'recipe_id' => $this->recipe->id,
                    'disk' => 'recipe_images',
                    'path' => 'recipes/secret-detail.png',
                    'mime_type' => 'image/png',
                    'size_bytes' => 1024,
                    'width' => 400,
                    'height' => 300,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
            $committed = true;
        });

        $this->getJson("/api/recipes/{$this->recipe->id}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Publiczny przepis bazowy')
            ->assertJsonPath('data.ingredients.0.ingredient.name', 'Publiczny produkt')
            ->assertJsonPath('data.ingredients.0.quantity', '100.000000')
            ->assertJsonPath('data.steps.0.instruction', 'Publiczny krok')
            ->assertJsonPath('data.tags', [])
            ->assertJsonPath('data.image', null);

        $this->assertTrue($committed);
        $this->getJson("/api/recipes/{$this->recipe->id}")->assertNotFound();
    }

    public function test_in_flight_public_scaling_never_leaks_changes_written_after_switching_to_private(): void
    {
        $committed = false;
        $reader = DB::getDefaultConnection();

        DB::listen(function (QueryExecuted $event) use ($reader, &$committed): void {
            if ($committed || $event->connectionName !== $reader || ! preg_match('/\bfrom\s+"?recipes\b/i', $event->sql)) {
                return;
            }

            $writer = DB::connection(self::WRITER);
            $writer->transaction(function () use ($writer): void {
                $writer->table('recipes')->where('id', $this->recipe->id)->update([
                    'visibility' => 'private',
                    'servings' => 10,
                ]);
                $writer->table('recipe_ingredients')->where('id', $this->position->id)->update([
                    'ingredient_id' => $this->secretIngredient->id,
                    'quantity' => '500.000000',
                ]);
            });
            $committed = true;
        });

        $this->getJson("/api/recipes/{$this->recipe->id}/scaled?servings=4")
            ->assertOk()
            ->assertJsonPath('data.base_servings', 2)
            ->assertJsonPath('data.ingredients.0.ingredient.name', 'Publiczny produkt')
            ->assertJsonPath('data.ingredients.0.scaled_quantity', '200.000000');

        $this->assertTrue($committed);
        $this->getJson("/api/recipes/{$this->recipe->id}/scaled?servings=4")->assertNotFound();
    }

    public function test_in_flight_public_catalog_list_keeps_total_items_tags_and_image_in_one_snapshot(): void
    {
        $committed = false;
        $reader = DB::getDefaultConnection();

        DB::listen(function (QueryExecuted $event) use ($reader, &$committed): void {
            if ($committed || $event->connectionName !== $reader || ! preg_match('/\bcount\(/i', $event->sql)) {
                return;
            }

            $writer = DB::connection(self::WRITER);
            $writer->transaction(function () use ($writer): void {
                $now = now();
                $writer->table('recipes')->where('id', $this->recipe->id)->update([
                    'visibility' => 'private',
                ]);
                $writer->table('recipe_tag')->insert([
                    'recipe_id' => $this->recipe->id,
                    'recipe_tag_id' => $this->secretTag->id,
                ]);
                $writer->table('recipe_images')->insert([
                    'recipe_id' => $this->recipe->id,
                    'disk' => 'recipe_images',
                    'path' => 'recipes/secret-list.png',
                    'mime_type' => 'image/png',
                    'size_bytes' => 1024,
                    'width' => 400,
                    'height' => 300,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
            $committed = true;
        });

        $response = $this->getJson('/api/recipes/public?q=Publiczny%20przepis%20bazowy')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $this->recipe->id)
            ->assertJsonPath('data.items.0.tags', [])
            ->assertJsonPath('data.items.0.image', null);

        $this->assertSame(1, $response->json('data.pagination.total'));
        $this->assertTrue($committed);

        $this->getJson('/api/recipes/public?q=Publiczny%20przepis%20bazowy')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 0)
            ->assertJsonCount(0, 'data.items');
    }

    public function test_in_flight_public_image_read_never_serves_image_added_after_switching_to_private(): void
    {
        $secretPath = 'recipes/secret-private-image.png';
        $pngBytes = $this->makePngFile(400, 300)->get();
        Storage::disk('recipe_images')->put($secretPath, $pngBytes);

        $committed = false;
        $reader = DB::getDefaultConnection();

        DB::listen(function (QueryExecuted $event) use ($reader, &$committed, $secretPath, $pngBytes): void {
            if ($committed || $event->connectionName !== $reader || ! preg_match('/\bfrom\s+"?recipes\b/i', $event->sql)) {
                return;
            }

            $writer = DB::connection(self::WRITER);
            $writer->transaction(function () use ($writer, $secretPath, $pngBytes): void {
                $now = now();
                $writer->table('recipes')->where('id', $this->recipe->id)->update([
                    'visibility' => 'private',
                ]);
                $writer->table('recipe_images')->insert([
                    'recipe_id' => $this->recipe->id,
                    'disk' => 'recipe_images',
                    'path' => $secretPath,
                    'mime_type' => 'image/png',
                    'size_bytes' => strlen($pngBytes),
                    'width' => 400,
                    'height' => 300,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
            $committed = true;
        });

        // Guest request authorized on the public snapshot (without image) must NOT serve the new private image
        $this->get("/api/recipes/{$this->recipe->id}/image")->assertNotFound();
        $this->assertTrue($committed);

        // Subsequent guest request stays 404, while the owner can access their private image
        $this->get("/api/recipes/{$this->recipe->id}/image")->assertNotFound();
        $this->get("/api/recipes/{$this->recipe->id}/image", $this->bearerHeaders($this->owner))->assertOk();
    }

    public function test_concurrent_replace_before_stream_open_serves_consistent_replacement_image_and_etag(): void
    {
        $oldPath = 'recipes/existing-v1.png';
        $oldBytes = $this->makePngFile(400, 300)->get();
        Storage::disk('recipe_images')->put($oldPath, $oldBytes);

        $image = new RecipeImage([
            'disk' => 'recipe_images',
            'path' => $oldPath,
            'mime_type' => 'image/png',
            'size_bytes' => strlen($oldBytes),
            'width' => 400,
            'height' => 300,
        ]);
        $image->recipe_id = $this->recipe->id;
        $image->save();

        // Capture initial ETag of V1
        $initialResponse = $this->get("/api/recipes/{$this->recipe->id}/image")->assertOk();
        $oldEtag = (string) $initialResponse->headers->get('ETag');
        $this->assertNotSame('', $oldEtag);
        $this->assertSame($oldBytes, $initialResponse->streamedContent());

        $newPath = 'recipes/replaced-v2.webp';
        $newBytes = $this->makeWebpFile(800, 600)->get();

        $replaced = false;
        $reader = DB::getDefaultConnection();

        DB::listen(function (QueryExecuted $event) use ($reader, &$replaced, $oldPath, $newPath, $newBytes): void {
            if ($replaced || $event->connectionName !== $reader || ! preg_match('/\bfrom\s+"?recipe_images\b/i', $event->sql)) {
                return;
            }

            // Simulate RecipeImageService::replace() completing between DB snapshot read and stream open:
            // write new file, commit DB update, and unlink the old file.
            Storage::disk('recipe_images')->put($newPath, $newBytes);

            $writer = DB::connection(self::WRITER);
            $writer->transaction(function () use ($writer, $newPath, $newBytes): void {
                $writer->table('recipe_images')
                    ->where('recipe_id', $this->recipe->id)
                    ->update([
                        'path' => $newPath,
                        'mime_type' => 'image/webp',
                        'size_bytes' => strlen($newBytes),
                        'width' => 800,
                        'height' => 600,
                        'updated_at' => now()->addSeconds(5),
                    ]);
            });

            Storage::disk('recipe_images')->delete($oldPath);
            $replaced = true;
        });

        // Client sends stale V1 ETag while V1 is replaced and unlinked mid-flight:
        // controller retries on a fresh snapshot and returns consistent V2 headers + bytes (never 304/500/truncated 200).
        $response = $this->get("/api/recipes/{$this->recipe->id}/image", [
            'If-None-Match' => $oldEtag,
        ]);

        $this->assertTrue($replaced);
        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/webp');
        $response->assertHeader('Content-Length', (string) strlen($newBytes));
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertNotSame($oldEtag, (string) $response->headers->get('ETag'));
        $this->assertSame($newBytes, $response->streamedContent());
    }

    public function test_opened_image_stream_completes_even_if_existing_image_is_replaced_before_streaming_body(): void
    {
        $ownerHeaders = $this->bearerHeaders($this->owner);

        // Upload V1 via the real API endpoint
        $uploadV1 = $this->post("/api/recipes/{$this->recipe->id}/image", [
            'image' => $this->makePngFile(400, 300, 'v1.png'),
        ], $ownerHeaders)->assertOk();
        $this->assertSame('image/png', $uploadV1->json('data.mime_type'));

        $v1Record = $this->recipe->image()->firstOrFail();
        $v1Path = $v1Record->path;
        $v1Bytes = (string) Storage::disk('recipe_images')->get($v1Path);

        // Start guest GET: controller authorizes, opens the V1 file descriptor, and returns StreamedResponse
        // before the body callback has executed.
        $inFlightResponse = $this->get("/api/recipes/{$this->recipe->id}/image");
        $inFlightResponse->assertOk();
        $inFlightResponse->assertHeader('Content-Type', 'image/png');
        $inFlightResponse->assertHeader('Content-Length', (string) strlen($v1Bytes));
        $v1Etag = (string) $inFlightResponse->headers->get('ETag');

        // Concurrently replace V1 with V2 via the real service — this commits V2 and unlinks V1 on disk.
        $this->post("/api/recipes/{$this->recipe->id}/image", [
            'image' => $this->makeWebpFile(800, 600, 'v2.webp'),
        ], $ownerHeaders)->assertOk();

        $this->assertFalse(Storage::disk('recipe_images')->exists($v1Path));

        // Streaming the already-authorized V1 response completes cleanly with the exact V1 bytes
        // matching its already-sent Content-Type, Content-Length, and ETag.
        $this->assertSame($v1Bytes, $inFlightResponse->streamedContent());

        // Subsequent guest request sees V2 with a fresh ETag and complete V2 bytes.
        $v2Record = $this->recipe->image()->firstOrFail();
        $v2Bytes = (string) Storage::disk('recipe_images')->get($v2Record->path);

        $nextResponse = $this->get("/api/recipes/{$this->recipe->id}/image", [
            'If-None-Match' => $v1Etag,
        ])->assertOk();
        $nextResponse->assertHeader('Content-Type', 'image/webp');
        $nextResponse->assertHeader('Content-Length', (string) strlen($v2Bytes));
        $this->assertNotSame($v1Etag, (string) $nextResponse->headers->get('ETag'));
        $this->assertSame($v2Bytes, $nextResponse->streamedContent());
    }

    public function test_concurrent_replace_with_privatization_returns_404_for_guest_and_200_for_owner(): void
    {
        $oldPath = 'recipes/public-before-private.png';
        $oldBytes = $this->makePngFile(400, 300)->get();
        Storage::disk('recipe_images')->put($oldPath, $oldBytes);

        $image = new RecipeImage([
            'disk' => 'recipe_images',
            'path' => $oldPath,
            'mime_type' => 'image/png',
            'size_bytes' => strlen($oldBytes),
            'width' => 400,
            'height' => 300,
        ]);
        $image->recipe_id = $this->recipe->id;
        $image->save();

        $privatePath = 'recipes/private-replacement.webp';
        $privateBytes = $this->makeWebpFile(800, 600)->get();

        $switched = false;
        $reader = DB::getDefaultConnection();

        DB::listen(function (QueryExecuted $event) use ($reader, &$switched, $oldPath, $privatePath, $privateBytes): void {
            if ($switched || $event->connectionName !== $reader || ! preg_match('/\bfrom\s+"?recipe_images\b/i', $event->sql)) {
                return;
            }

            Storage::disk('recipe_images')->put($privatePath, $privateBytes);

            $writer = DB::connection(self::WRITER);
            $writer->transaction(function () use ($writer, $privatePath, $privateBytes): void {
                $writer->table('recipes')
                    ->where('id', $this->recipe->id)
                    ->update(['visibility' => 'private']);

                $writer->table('recipe_images')
                    ->where('recipe_id', $this->recipe->id)
                    ->update([
                        'path' => $privatePath,
                        'mime_type' => 'image/webp',
                        'size_bytes' => strlen($privateBytes),
                        'width' => 800,
                        'height' => 600,
                        'updated_at' => now()->addSeconds(5),
                    ]);
            });

            Storage::disk('recipe_images')->delete($oldPath);
            $switched = true;
        });

        // Guest retry must re-authorize on the fresh snapshot and receive 404 (never the new private image).
        $this->get("/api/recipes/{$this->recipe->id}/image")->assertNotFound();
        $this->assertTrue($switched);

        // Owner still receives the new private replacement image with private, no-store caching.
        $ownerResponse = $this->get(
            "/api/recipes/{$this->recipe->id}/image",
            $this->bearerHeaders($this->owner),
        )->assertOk();
        $ownerResponse->assertHeader('Content-Type', 'image/webp');
        $ownerResponse->assertHeader('Content-Length', (string) strlen($privateBytes));
        $this->assertStringContainsString('no-store', (string) $ownerResponse->headers->get('Cache-Control'));
        $this->assertSame($privateBytes, $ownerResponse->streamedContent());
    }
}
