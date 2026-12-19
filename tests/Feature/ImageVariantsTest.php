<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    Cache::flush();
    Http::preventStrayRequests();
});

function storeVariantTestImage(string $path = 'activity-types/banner.png', int $width = 600, int $height = 600): void
{
    $image = imagecreatetruecolor($width, $height);
    foreach ([[255, 0, 0], [0, 255, 0], [0, 0, 255]] as $index => [$red, $green, $blue]) {
        imagefilledrectangle($image, 0, (int) ($height * $index / 3), $width - 1, (int) ($height * ($index + 1) / 3) - 1, imagecolorallocate($image, $red, $green, $blue));
    }
    ob_start();
    imagepng($image);
    Storage::disk('public')->put($path, ob_get_clean());
    imagedestroy($image);
}

function variantTestUrl(array $options = []): string
{
    return route('images.transform', array_merge(['path' => 'activity-types/banner.png', 'width' => 300], $options));
}

it('fits inside both dimensions without stretching and preserves transparency', function () {
    $image = imagecreatetruecolor(400, 200);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagefilledrectangle($image, 100, 50, 199, 150, imagecolorallocatealpha($image, 255, 0, 0, 64));
    imagefilledrectangle($image, 200, 50, 300, 150, imagecolorallocate($image, 255, 0, 0));
    ob_start();
    imagepng($image);
    Storage::disk('public')->put('activity-types/banner.png', ob_get_clean());
    imagedestroy($image);
    $response = $this->get(variantTestUrl(['height' => 100]))->assertOk();
    $result = imagecreatefromwebp($response->baseResponse->getFile()->getPathname());
    expect([imagesx($result), imagesy($result)])->toBe([200, 100])
        ->and(imagecolorsforindex($result, imagecolorat($result, 0, 0))['alpha'])->toBe(127)
        ->and(imagecolorsforindex($result, imagecolorat($result, 75, 50))['alpha'])->toBe(64)
        ->and(imagecolorsforindex($result, imagecolorat($result, 125, 50))['alpha'])->toBe(0);
    imagedestroy($result);
});

it('fills the exact banner dimensions and selects the requested crop position', function () {
    storeVariantTestImage();
    $response = $this->get(variantTestUrl(['width' => 300, 'height' => 100, 'fit' => 'crop', 'position' => 'bottom', 'upscale' => 1]))->assertOk();
    $image = imagecreatefromwebp($response->baseResponse->getFile()->getPathname());
    $color = imagecolorsforindex($image, imagecolorat($image, 150, 50));
    expect([imagesx($image), imagesy($image)])->toBe([300, 100])->and($color['blue'])->toBeGreaterThan(240);
    imagedestroy($image);
});

it('reuses normalized cached variants and supports conditional requests', function () {
    storeVariantTestImage(width: 600, height: 300);
    $before = Storage::disk('public')->get('activity-types/banner.png');
    config()->set('image_variants.generations_per_minute', 1);
    $response = $this->get(variantTestUrl())->assertOk()->assertHeader('Content-Type', 'image/webp')
        ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeaderMissing('Set-Cookie');
    expect(Storage::disk('public')->get('activity-types/banner.png'))->toBe($before);
    $this->get(variantTestUrl(['fit' => 'contain', 'position' => 'top', 'upscale' => 0]))->assertOk();
    $this->get(variantTestUrl(), ['If-None-Match' => $response->headers->get('ETag')])->assertStatus(304);
    expect(Storage::disk('local')->allFiles('image-variants'))->toHaveCount(1);
    $this->get(variantTestUrl(['width' => 299]))->assertStatus(429)->assertHeader('Retry-After');
});

it('invalidates cached results when the source changes and never serves deleted originals', function () {
    storeVariantTestImage();
    $first = $this->get(variantTestUrl())->assertOk();
    storeVariantTestImage(width: 600, height: 300);
    clearstatcache();
    $second = $this->get(variantTestUrl())->assertOk();
    expect($second->headers->get('ETag'))->not->toBe($first->headers->get('ETag'));
    Storage::disk('public')->delete('activity-types/banner.png');
    $this->get(variantTestUrl())->assertNotFound();
});

it('rejects paths outside approved public image directories without fetching anything', function (string $path) {
    storeVariantTestImage('group-resources/1/private.png', 10, 10);
    $this->get(variantTestUrl(['path' => $path]))->assertNotFound();
    Http::assertNothingSent();
    expect(Storage::disk('local')->allFiles())->toBe([]);
})->with(['groups/../../private/secret.png', 'https://example.com/image.png', 'group-resources/1/private.png']);

it('rejects malformed or excessive options as 422 even for regular image requests', function () {
    storeVariantTestImage();
    $this->get(variantTestUrl(['width' => 2049]))->assertStatus(422);
    $this->get(variantTestUrl(['crop' => '590,0,20,20']))->assertStatus(422);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('rejects disguised files and excessive source sizes before decoding', function () {
    Storage::disk('public')->put('activity-types/banner.png', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
    $this->get(variantTestUrl())->assertStatus(415);
    storeVariantTestImage();
    config()->set('image_variants.max_source_bytes', 1);
    $this->get(variantTestUrl())->assertStatus(413);
    config()->set('image_variants.max_source_bytes', 1000000);
    $binary = Storage::disk('public')->get('activity-types/banner.png');
    $binary = substr_replace($binary, pack('NN', 6000, 6000), 16, 8);
    $binary = substr_replace($binary, pack('N', crc32(substr($binary, 12, 17))), 29, 4);
    Storage::disk('public')->put('activity-types/banner.png', $binary);
    $this->get(variantTestUrl())->assertStatus(413);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('bounds inferred output dimensions before allocating a canvas', function () {
    storeVariantTestImage(width: 6000, height: 3);
    $this->get(route('images.transform', ['path' => 'activity-types/banner.png', 'height' => 2048, 'upscale' => 1]))->assertStatus(422);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('limits variant count and prunes only cached derivatives', function () {
    storeVariantTestImage();
    config()->set('image_variants.max_variants_per_image', 2);
    foreach ([100, 200, 300] as $width) {
        $this->get(variantTestUrl(['width' => $width]))->assertOk();
    }
    expect(Storage::disk('local')->allFiles('image-variants'))->toHaveCount(2);
    Storage::disk('local')->put('group-resources/private.png', 'private');
    config()->set('image_variants.cache_max_bytes', 0);
    $this->artisan('images:prune-variants')->expectsOutput('Removed 2 cached image variants.')->assertSuccessful();
    expect(Storage::disk('local')->allFiles('image-variants'))->toBe([]);
    Storage::disk('local')->assertExists('group-resources/private.png');
    Storage::disk('public')->assertExists('activity-types/banner.png');
});
