<?php

use App\Models\User;
use App\Services\RichText\RichTextDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Limit discovery to one bundled icon instead of scanning the entire action catalog.
    $icon = 'reference-icons/character-classes/icons/pld.webp';
    $assets = Storage::fake('public');
    $assets->put($icon, file_get_contents(public_path($icon)));
    $this->app->usePublicPath($assets->path(''));
});

it('provides the cached catalog only on the authenticated editor surface', function () {
    $url = route('editor.game-icons');
    $this->getJson($url)->assertUnauthorized();
    $this->actingAs(User::factory()->create())->getJson($url)->assertOk()
        ->assertJsonPath('icons.0.key', 'class_pld')->assertHeader('Cache-Control', 'max-age=3600, private');
});

it('preserves inline game icons through HTML and JSON while canonicalizing client supplied URLs', function () {
    $service = app(RichTextDocument::class);
    $document = $service->validate(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
        ['type' => 'text', 'text' => 'Use '],
        ['type' => 'gameIcon', 'attrs' => ['key' => 'class_pld', 'src' => 'javascript:alert(1)', 'shortcode' => '<script>']],
        ['type' => 'text', 'text' => ' here.'],
    ]]]]);
    $html = $service->html($document);
    expect($html)->toContain('data-game-icon-key="class_pld"', 'alt=":pld:"', 'src="/reference-icons/character-classes/icons/pld.webp"')->not->toContain('javascript:', '<script>');
    expect($service->text($document))->toBe('Use :pld: here.')
        ->and($service->imageUrls($document))->toBe([]);
    $roundTrip = $service->validate($service->editor()->setContent($html)->getDocument());
    expect($roundTrip)->toBe($document);
});

it('rejects unknown keys and injected game icon attributes', function () {
    $validate = fn (array $attrs) => app(RichTextDocument::class)->validate(['type' => 'doc', 'content' => [[
        'type' => 'paragraph', 'content' => [['type' => 'gameIcon', 'attrs' => $attrs]],
    ]]]);
    expect(fn () => $validate(['key' => '../../secret']))->toThrow(ValidationException::class);
    expect(fn () => $validate(['key' => 'class_pld', 'onerror' => 'alert(1)']))->toThrow(ValidationException::class);
});
