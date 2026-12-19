<?php

use App\Models\CharacterClass;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

it('converts remote reference icon urls to tracked local webp files', function () {
    $sourceRoot = storage_path('app/testing/reference-icon-source');
    $targetRoot = storage_path('app/testing/reference-icon-target');
    $sourcePath = $sourceRoot.DIRECTORY_SEPARATOR.'character-classes'.DIRECTORY_SEPARATOR.'icons'.DIRECTORY_SEPARATOR.'96px-Bard_Icon_3.png';
    $targetPath = $targetRoot.DIRECTORY_SEPARATOR.'character-classes'.DIRECTORY_SEPARATOR.'icons'.DIRECTORY_SEPARATOR.'brd.webp';

    File::deleteDirectory($sourceRoot);
    File::deleteDirectory($targetRoot);
    File::ensureDirectoryExists(dirname($sourcePath));

    CharacterClass::query()->create([
        'name' => 'Bard',
        'shorthand' => 'BRD',
        'role' => 'physical ranged dps',
        'icon_url' => 'https://ffxiv.gamerescape.com/w/images/thumb/b/b3/Bard_Icon_3.png/96px-Bard_Icon_3.png',
        'flaticon_url' => null,
    ]);

    $canvas = imagecreatetruecolor(1, 1);
    ob_start();
    imagepng($canvas);
    $png = ob_get_clean();
    imagedestroy($canvas);

    file_put_contents($sourcePath, $png);

    $this->artisan('reference-icons:convert-webp', [
        '--only' => 'character-classes',
        '--source-root' => $sourceRoot,
        '--target-root' => $targetRoot,
    ])
        ->assertSuccessful();

    $bard = CharacterClass::query()->where('shorthand', 'BRD')->sole();

    expect($bard->icon_url)->toBe('/reference-icons/character-classes/icons/brd.webp')
        ->and(is_file($targetPath))->toBeTrue();

    File::deleteDirectory($sourceRoot);
    File::deleteDirectory($targetRoot);
});
