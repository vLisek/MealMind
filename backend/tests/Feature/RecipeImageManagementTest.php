<?php

namespace Tests\Feature;

use App\Enums\RecipeVisibility;
use App\Models\Recipe;
use App\Models\RecipeImage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\InteractsWithRecipeApi;
use Tests\TestCase;

class RecipeImageManagementTest extends TestCase
{
    use InteractsWithRecipeApi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('recipe_images');
    }

    private function imageDisk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('recipe_images');

        return $disk;
    }

    public function test_owner_can_upload_replace_and_delete_jpeg_png_and_webp_images(): void
    {
        $owner = $this->createApiUser();
        $headers = $this->bearerHeaders($owner);
        $recipe = Recipe::factory()->for($owner)->private()->create();

        // 1. Upload PNG
        $pngResponse = $this->withHeaders($headers)->post("/api/recipes/{$recipe->id}/image", [
            'image' => $this->makePngFile(400, 300, 'dish.png'),
        ]);
        $pngResponse->assertOk();
        $this->assertSame("/api/recipes/{$recipe->id}/image", $pngResponse->json('data.url'));
        $this->assertSame('image/png', $pngResponse->json('data.mime_type'));
        $this->assertSame(400, $pngResponse->json('data.width'));
        $this->assertSame(300, $pngResponse->json('data.height'));

        $firstImage = $recipe->fresh()->image;
        $this->assertNotNull($firstImage);
        $firstPath = $firstImage->path;
        $this->imageDisk()->assertExists($firstPath);

        // 2. Replace with JPEG — old file must be deleted
        $jpgResponse = $this->withHeaders($headers)->post("/api/recipes/{$recipe->id}/image", [
            'image' => $this->makeJpegFile(640, 480, 'dish.jpg'),
        ]);
        $jpgResponse->assertOk();
        $this->assertSame('image/jpeg', $jpgResponse->json('data.mime_type'));
        $this->assertSame(640, $jpgResponse->json('data.width'));

        $secondImage = $recipe->fresh()->image;
        $this->assertNotNull($secondImage);
        $secondPath = $secondImage->path;
        $this->assertNotSame($firstPath, $secondPath);
        $this->imageDisk()->assertMissing($firstPath);
        $this->imageDisk()->assertExists($secondPath);

        // 3. Replace with WebP
        $webpResponse = $this->withHeaders($headers)->post("/api/recipes/{$recipe->id}/image", [
            'image' => $this->makeWebpFile(800, 600, 'dish.webp'),
        ]);
        $webpResponse->assertOk();
        $this->assertSame('image/webp', $webpResponse->json('data.mime_type'));
        $thirdPath = $recipe->fresh()->image->path;
        $this->imageDisk()->assertMissing($secondPath);
        $this->imageDisk()->assertExists($thirdPath);

        // 4. Delete image removes DB row and file; second delete is idempotent
        $this->withHeaders($headers)
            ->deleteJson("/api/recipes/{$recipe->id}/image")
            ->assertOk()
            ->assertJsonPath('data.success', true);

        $this->assertNull($recipe->fresh()->image);
        $this->imageDisk()->assertMissing($thirdPath);

        $this->withHeaders($headers)
            ->deleteJson("/api/recipes/{$recipe->id}/image")
            ->assertOk();
    }

    public function test_failed_database_update_during_replace_preserves_previous_file_and_cleans_up_new_file(): void
    {
        $owner = $this->createApiUser();
        $headers = $this->bearerHeaders($owner);
        $recipe = Recipe::factory()->for($owner)->private()->create();

        $this->withHeaders($headers)->post("/api/recipes/{$recipe->id}/image", [
            'image' => $this->makePngFile(400, 300),
        ])->assertOk();

        $originalPath = $recipe->fresh()->image->path;

        RecipeImage::saving(function (): void {
            throw new RuntimeException('Simulated DB error while replacing image');
        });

        try {
            $this->withHeaders($headers)->post("/api/recipes/{$recipe->id}/image", [
                'image' => $this->makeJpegFile(600, 400),
            ])->assertStatus(500);
        } finally {
            RecipeImage::flushEventListeners();
        }

        // Previous record and file must remain intact, with zero orphan files
        $this->assertSame($originalPath, $recipe->fresh()->image?->path);
        $this->assertSame('image/png', $recipe->fresh()->image?->mime_type);
        $this->assertSame([$originalPath], $this->imageDisk()->allFiles('recipes'));
    }

    public function test_deleting_recipe_removes_its_stored_image_file(): void
    {
        $owner = $this->createApiUser();
        $headers = $this->bearerHeaders($owner);
        $recipe = Recipe::factory()->for($owner)->create();

        $this->withHeaders($headers)->post("/api/recipes/{$recipe->id}/image", [
            'image' => $this->makePngFile(400, 300),
        ])->assertOk();

        $storedPath = $recipe->fresh()->image->path;
        $this->imageDisk()->assertExists($storedPath);

        $this->withHeaders($headers)->deleteJson("/api/recipes/{$recipe->id}")->assertOk();

        $this->imageDisk()->assertMissing($storedPath);
    }

    public function test_invalid_images_and_oversized_files_are_rejected_without_storing_files(): void
    {
        $owner = $this->createApiUser();
        $headers = $this->bearerHeaders($owner);
        $recipe = Recipe::factory()->for($owner)->create();

        // Missing file
        $this->withHeaders($headers)->post("/api/recipes/{$recipe->id}/image", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['image'], 'error.details');

        // Plain text spoofed as JPEG
        $fakeJpg = UploadedFile::fake()->createWithContent('spoofed.jpg', 'not an image at all');
        $this->withHeaders($headers)->post("/api/recipes/{$recipe->id}/image", ['image' => $fakeJpg])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['image'], 'error.details');

        // SVG (disallowed for XSS safety)
        $svg = UploadedFile::fake()->createWithContent(
            'xss.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
        );
        $this->withHeaders($headers)->post("/api/recipes/{$recipe->id}/image", ['image' => $svg])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['image'], 'error.details');

        // Dimensions too small (< 100x100)
        $this->withHeaders($headers)->post("/api/recipes/{$recipe->id}/image", [
            'image' => $this->makePngFile(50, 50),
        ])->assertStatus(422)->assertJsonValidationErrors(['image'], 'error.details');

        // Dimensions too large (> 4096x4096)
        $this->withHeaders($headers)->post("/api/recipes/{$recipe->id}/image", [
            'image' => $this->makePngFile(5000, 300),
        ])->assertStatus(422)->assertJsonValidationErrors(['image'], 'error.details');

        // File exceeding 5 MB
        $this->withHeaders($headers)->post("/api/recipes/{$recipe->id}/image", [
            'image' => $this->makePngFile(400, 300, 'huge.png', 5 * 1024 * 1024 + 1024),
        ])->assertStatus(422)->assertJsonValidationErrors(['image'], 'error.details');

        // Unexpected extra field
        $this->withHeaders($headers)->post("/api/recipes/{$recipe->id}/image", [
            'image' => $this->makePngFile(400, 300),
            'path' => 'evil.png',
        ])->assertStatus(422)->assertJsonValidationErrors(['path'], 'error.details');

        $this->assertSame([], $this->imageDisk()->allFiles());
    }

    public function test_image_delivery_enforces_visibility_authorization_before_etag_and_prevents_private_leaks(): void
    {
        $owner = $this->createApiUser();
        $otherUser = $this->createApiUser();
        $admin = $this->createApiUser(admin: true);

        $ownerHeaders = $this->bearerHeaders($owner);
        $otherHeaders = $this->bearerHeaders($otherUser);
        $adminHeaders = $this->bearerHeaders($admin);

        $recipe = Recipe::factory()->for($owner)->public()->create();

        $this->withHeaders($ownerHeaders)->post("/api/recipes/{$recipe->id}/image", [
            'image' => $this->makePngFile(400, 300),
        ])->assertOk();

        // Public image accessible to guests with nosniff + ETag + 304 support
        $publicGet = $this->get("/api/recipes/{$recipe->id}/image");
        $publicGet->assertOk();
        $publicGet->assertHeader('Content-Type', 'image/png');
        $publicGet->assertHeader('X-Content-Type-Options', 'nosniff');
        $etag = (string) $publicGet->headers->get('ETag');
        $this->assertNotSame('', $etag);

        $this->withHeaders(['If-None-Match' => $etag])
            ->get("/api/recipes/{$recipe->id}/image")
            ->assertStatus(304);

        // Invalid Bearer token must return 401 even on a public image
        $this->withHeaders(['Authorization' => 'Bearer invalid.token.value'])
            ->get("/api/recipes/{$recipe->id}/image")
            ->assertUnauthorized();

        // Non-owners cannot replace or delete public recipe's image (403)
        foreach ([$otherHeaders, $adminHeaders] as $headers) {
            $this->withHeaders($headers)->post("/api/recipes/{$recipe->id}/image", [
                'image' => $this->makePngFile(400, 300),
            ])->assertForbidden();
            $this->withHeaders($headers)->deleteJson("/api/recipes/{$recipe->id}/image")->assertForbidden();
        }

        // Switch recipe to private — previously captured ETag must NEVER yield 304 to unauthorized callers
        $recipe->update(['visibility' => RecipeVisibility::Private]);

        $this->withHeaders(['If-None-Match' => $etag])
            ->get("/api/recipes/{$recipe->id}/image")
            ->assertNotFound();

        foreach ([$otherHeaders, $adminHeaders] as $headers) {
            $this->withHeaders($headers + ['If-None-Match' => $etag])
                ->get("/api/recipes/{$recipe->id}/image")
                ->assertNotFound();

            $this->withHeaders($headers)->post("/api/recipes/{$recipe->id}/image", [
                'image' => $this->makePngFile(400, 300),
            ])->assertNotFound();

            $this->withHeaders($headers)->deleteJson("/api/recipes/{$recipe->id}/image")->assertNotFound();
        }

        // Owner still receives private image with private, no-store cache headers
        $privateGet = $this->withHeaders($ownerHeaders)->get("/api/recipes/{$recipe->id}/image");
        $privateGet->assertOk();
        $privateGet->assertHeader('Content-Type', 'image/png');
        $privateGet->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $privateGet->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $privateGet->headers->get('Cache-Control'));
    }
}
