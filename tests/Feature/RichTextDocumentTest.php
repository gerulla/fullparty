<?php

use App\Services\Moderation\ReportContentPreview;
use App\Services\RichText\RichTextDocument;
use Illuminate\Validation\ValidationException;

it('renders document formatting and escapes literal HTML', function () {
    $document = ['type' => 'doc', 'content' => [[
        'type' => 'paragraph', 'attrs' => ['textAlign' => 'center'], 'content' => [[
            'type' => 'text', 'text' => '<script>alert(1)</script>', 'marks' => [
                ['type' => 'bold'], ['type' => 'textStyle', 'attrs' => ['color' => '#ff0000', 'fontSize' => '24px', 'fontFamily' => 'Georgia', 'lineHeight' => '1.5']],
            ],
        ]],
    ]]];
    $service = app(RichTextDocument::class);
    $html = $service->html($document);
    expect($html)->toContain('&lt;script&gt;', 'text-align: center', 'font-size: 24px', 'line-height: 1.5', '<strong>')
        ->not->toContain('<script>');
    expect($service->text($document))->toContain('<script>alert(1)</script>');
});

it('preserves grouped and inline image references through HTML conversion', function () {
    $service = app(RichTextDocument::class);
    $document = ['type' => 'doc', 'content' => [
        ['type' => 'imageGroup', 'attrs' => ['align' => 'center'], 'content' => [
            ['type' => 'image', 'attrs' => ['src' => '/first.png', 'width' => 240]],
            ['type' => 'image', 'attrs' => ['src' => '/second.png', 'width' => 320]],
        ]],
        ['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Position '],
            ['type' => 'inlineImage', 'attrs' => ['src' => '/marker.png', 'width' => 24, 'alt' => 'A']],
            ['type' => 'text', 'text' => ' here.'],
        ]],
    ]];
    $html = $service->html($document);
    $roundTrip = $service->validate($service->editor()->setContent($html)->getDocument());
    expect($roundTrip['content'][0]['type'])->toBe('imageGroup')
        ->and($roundTrip['content'][0]['content'][1]['attrs']['width'])->toBe(320)
        ->and($roundTrip['content'][1]['content'][1]['type'])->toBe('inlineImage')
        ->and($service->imageUrls($roundTrip))->toBe(['/first.png', '/second.png', '/marker.png']);
});

it('rejects nested and unsafe image groups', function (array $group) {
    expect(fn () => app(RichTextDocument::class)->validate(['type' => 'doc', 'content' => [$group]]))->toThrow(ValidationException::class);
})->with([
    'nested group' => [['type' => 'imageGroup', 'content' => [['type' => 'imageGroup', 'content' => [['type' => 'image', 'attrs' => ['src' => '/map.png']]]]]]],
    'unsafe source' => [['type' => 'imageGroup', 'content' => [['type' => 'image', 'attrs' => ['src' => 'javascript:alert(1)']]]]],
]);

it('keeps grouped and inline image evidence in moderation previews and uses authorized asset URLs', function () {
    $uuid = '11111111-1111-1111-1111-111111111111';
    $snapshot = ['content' => ['body' => ['type' => 'doc', 'content' => [[
        'type' => 'imageGroup', 'attrs' => ['align' => 'right'], 'content' => [
            ['type' => 'image', 'attrs' => ['src' => '/resource-assets/'.$uuid, 'width' => 240]],
            ['type' => 'image', 'attrs' => ['src' => '/another.png', 'width' => 200]],
        ],
    ], [
        'type' => 'paragraph', 'content' => [['type' => 'inlineImage', 'attrs' => ['src' => '/resource-assets/'.$uuid, 'width' => 24]]],
    ]]]]];
    $preview = app(ReportContentPreview::class);
    expect($preview->build($snapshot)['html'])->toContain('/resource-assets/'.$uuid, '/another.png')->not->toContain('<img');
    expect($preview->build($snapshot, [$uuid => '/admin/reports/1/asset/1'])['html'])->toContain('src="/admin/reports/1/asset/1"', 'data-image-group-align="right"', 'data-inline-image');
});

it('rejects unsafe inline images and image layouts', function (array $node) {
    expect(fn () => app(RichTextDocument::class)->validate(['type' => 'doc', 'content' => [$node]]))->toThrow(ValidationException::class);
})->with([
    'unsafe attribute' => [['type' => 'paragraph', 'content' => [['type' => 'inlineImage', 'attrs' => ['src' => '/map.png', 'onerror' => 'alert(1)']]]]],
    'layout injection' => [['type' => 'image', 'attrs' => ['src' => '/map.png', 'layout' => 'position:fixed']]],
]);

it('rejects unsafe or unsupported document structures', function (array $document) {
    expect(fn () => app(RichTextDocument::class)->validate($document))->toThrow(ValidationException::class);
})->with([
    'script node' => [['type' => 'doc', 'content' => [['type' => 'script']]]],
    'unsafe link' => [['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'bad', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]]]]]]],
    'image data URL' => [['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => ['src' => 'data:image/svg+xml,bad']]]]],
    'CSS injection' => [['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'bad', 'marks' => [['type' => 'textStyle', 'attrs' => ['color' => 'url(https://example.com)']]]]]]]]],
    'font CSS injection' => [['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'bad', 'marks' => [['type' => 'textStyle', 'attrs' => ['fontFamily' => 'Arial; background:url(https://example.com)']]]]]]]]],
    'prototype attributes' => [['type' => 'doc', 'content' => [['type' => 'paragraph', 'attrs' => ['__proto__' => ['onload' => 'alert(1)']]]]]],
]);

it('preserves supported formatting while ignoring foreign clipboard presentation styles', function () {
    $document = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [[
        'type' => 'text', 'text' => 'Demon Tablet', 'marks' => [
            ['type' => 'bold'],
            ['type' => 'textStyle', 'attrs' => ['fontFamily' => '"gg sans", "Noto Sans", Arial, sans-serif', 'fontSize' => '16px', 'lineHeight' => '22px', 'color' => 'rgb(219, 222, 225)', 'backgroundColor' => 'rgba(0, 0, 0, 0.2)']],
        ],
    ]]]]];
    $service = app(RichTextDocument::class);
    $normalized = $service->validate($document);
    expect($normalized['content'][0]['content'][0]['marks'][1]['attrs'])->toBe(['fontSize' => '16px', 'color' => 'rgb(219, 222, 225)'])
        ->and($service->text($normalized))->toBe('Demon Tablet')
        ->and($service->html($normalized))->toContain('<strong>', 'font-size: 16px')->not->toContain('gg sans', '22px', 'rgba');
});

it('limits document depth and text length', function () {
    $documents = app(RichTextDocument::class);
    $node = ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => '123456']]];
    expect(fn () => $documents->validate(['type' => 'doc', 'content' => [$node]], 'guide', 5))->toThrow(ValidationException::class);
    for ($i = 0; $i < 33; $i++) {
        $node = ['type' => 'blockquote', 'content' => [$node]];
    }
    expect(fn () => $documents->validate(['type' => 'doc', 'content' => [$node]]))->toThrow(ValidationException::class);
});
