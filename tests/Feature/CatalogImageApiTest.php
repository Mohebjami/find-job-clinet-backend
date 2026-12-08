<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CatalogImageApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_upload_returns_401_without_authentication(): void
    {
        Storage::fake('local');

        $this->postJson('/api/v1/admin/images', ['image' => $this->image()])->assertUnauthorized();

        Storage::disk('local')->assertDirectoryEmpty('catalog-images');
    }

    public function test_upload_returns_403_for_customers(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(), 'api');

        $this->postJson('/api/v1/admin/images', ['image' => $this->image()])->assertForbidden();

        Storage::disk('local')->assertDirectoryEmpty('catalog-images');
    }

    public function test_admin_upload_is_stored_and_can_be_used_for_both_store_images(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create(), 'api');
        $store = Store::factory()->create();

        $response = $this->postJson('/api/v1/admin/images', ['image' => $this->image()])
            ->assertCreated()->assertHeader('Cache-Control', 'no-store, private');

        $url = $response->json('data.url');
        $filename = basename($url);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}\.png$/', $filename);
        Storage::disk('local')->assertExists('catalog-images/'.$filename);
        $this->patchJson('/api/v1/admin/stores/'.$store->id, ['logo_url' => $url, 'cover_url' => $url])
            ->assertOk()->assertJsonPath('data.logo_url', $url)->assertJsonPath('data.cover_url', $url);
        $this->assertDatabaseHas('stores', ['id' => $store->id, 'logo_url' => $url, 'cover_url' => $url]);
    }

    public function test_uploaded_images_can_be_viewed_without_signing_in(): void
    {
        Storage::fake('local');
        $filename = str_repeat('a', 40).'.png';
        $image = $this->image();
        $contents = file_get_contents($image->getPathname());
        Storage::disk('local')->put('catalog-images/'.$filename, $contents);

        $this->get('/api/v1/images/'.$filename)->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public')->assertStreamedContent($contents);

        Storage::disk('local')->assertExists('catalog-images/'.$filename);
    }

    public function test_missing_upload_returns_422_with_a_clear_message(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create(), 'api');

        $this->postJson('/api/v1/admin/images')->assertUnprocessable()
            ->assertJsonPath('errors.image.0', 'Choose an image to upload.');

        Storage::disk('local')->assertDirectoryEmpty('catalog-images');
    }

    public function test_oversized_upload_returns_422_without_storing_the_file(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create(), 'api');

        $this->postJson('/api/v1/admin/images', ['image' => $this->image()->size(2049)])
            ->assertUnprocessable()->assertJsonPath('errors.image.0', 'The image must be 2 MB or smaller.');

        Storage::disk('local')->assertDirectoryEmpty('catalog-images');
    }

    #[TestWith(['image.jpg', '<?php echo "unsafe"; ?>', 'text/x-php'])]
    #[TestWith(['image.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image/svg+xml'])]
    public function test_invalid_or_active_files_return_422_without_being_stored(string $filename, string $contents, string $mimeType): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->admin()->create(), 'api');

        $this->postJson('/api/v1/admin/images', ['image' => UploadedFile::fake()->createWithContent($filename, $contents)->mimeType($mimeType)])
            ->assertUnprocessable()->assertJsonPath('errors.image.0', 'Choose a valid JPG, PNG, or WebP image.');

        Storage::disk('local')->assertDirectoryEmpty('catalog-images');
    }

    #[TestWith(['missing.png'])]
    #[TestWith(['../.env'])]
    #[TestWith(['aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.svg'])]
    #[TestWith(['bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.png'])]
    public function test_missing_or_invalid_image_paths_return_404(string $image): void
    {
        Storage::fake('local');

        $this->getJson('/api/v1/images/'.$image)->assertNotFound();
    }

    private function image(): File
    {
        return UploadedFile::fake()->createWithContent('logo.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j8X8AAAAASUVORK5CYII=',
        ));
    }
}
