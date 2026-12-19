<?php

use App\Models\NotificationEvent;
use App\Models\User;
use App\Services\Notifications\NotificationMessageRenderer;
use App\Support\Localization\JsonGroupTranslationLoader;
use Illuminate\Support\Facades\Validator;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;

it('localizes system notification parameters for the configured delivery language', function () {
    config(['app.locale' => 'ja']);
    $event = new NotificationEvent([
        'title_key' => 'notifications.assignments.designation_assigned.title',
        'body_key' => 'notifications.assignments.designation_assigned.body',
        'message_params' => ['activity' => 'Test', 'character' => 'Alice', 'designation' => 'Raid Leader'],
        'payload' => ['designation_key' => 'raid_leader'],
    ]);
    $message = app(NotificationMessageRenderer::class)->render($event, new User);
    expect($message['body'])->toContain('レイドリーダー')->not->toContain('Raid Leader');
});

it('uses localized validation rules and field names without an English fallback', function () {
    app()->setLocale('fr');
    $errors = Validator::make(['email' => 'invalid'], ['username' => 'required', 'email' => 'email'])->errors();

    expect($errors->first('username'))
        ->toContain(__('validation.attributes.username'))
        ->not->toContain('The username field is required');
    expect($errors->first('email'))->not->toContain('must be a valid email address');
    expect(__('auth.failed'))->not->toContain('These credentials');
    expect(__('validation.array_keys'))->not->toContain('The :attribute field');
    expect(__('validation.base64'))->not->toContain('The :attribute field');
});

it('interpolates shared Vue placeholders with Laravel parameters and preserves PHP overrides', function () {
    $files = app('files');
    $path = sys_get_temp_dir().'/fullparty-localization-'.bin2hex(random_bytes(6));
    $files->makeDirectory($path.'/fr/sample', 0755, true);
    try {
        $files->put($path.'/fr/sample.json', json_encode(['greeting' => 'Bonjour {name}', 'override' => 'JSON']));
        $files->put($path.'/fr/sample/nested.json', json_encode(['label' => 'Imbriqué']));
        $files->put($path.'/fr/sample.php', "<?php return ['override' => 'PHP :name'];");
        $loader = new JsonGroupTranslationLoader(
            new FileLoader($files, $path), $files, $path,
        );
        $translator = new Translator($loader, 'fr');

        expect($translator->get('sample.greeting', ['name' => 'Alice']))->toBe('Bonjour Alice');
        expect($translator->get('sample.override', ['name' => 'Alice']))->toBe('PHP Alice');
        expect($translator->get('sample.nested.label'))->toBe('Imbriqué');
        expect($loader->load('../fr', 'sample'))->toBe([]);
    } finally {
        $files->deleteDirectory($path);
    }
});
