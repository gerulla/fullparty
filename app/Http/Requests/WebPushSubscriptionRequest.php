<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class WebPushSubscriptionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'endpoint' => ['bail', 'required', 'string', 'url:https', 'max:2048'],
            'keys' => ['required', 'array:p256dh,auth'],
            'keys.p256dh' => ['required', 'string', 'regex:/^B[A-P][A-Za-z0-9_-]{85}$/D'],
            'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/D'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // Only browser-operated push services may receive outbound requests.
            $parts = parse_url($this->input('endpoint'));
            $host = strtolower($parts['host'] ?? '');
            $trusted = in_array($host, ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'], true)
                || str_ends_with($host, '.push.apple.com')
                || str_ends_with($host, '.notify.windows.com');
            if (! $trusted || ($parts['port'] ?? 443) !== 443 || isset($parts['user']) || isset($parts['fragment']) || str_contains($this->input('endpoint'), '\\')) {
                $validator->errors()->add('endpoint', __('validation.url', ['attribute' => 'endpoint']));
            }

            // Validate the uncompressed P-256 point before it reaches a delivery worker.
            $point = base64_decode(strtr($this->input('keys.p256dh'), '-_', '+/'), true);
            $p256Header = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
            $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($p256Header.$point), 64, "\n").'-----END PUBLIC KEY-----';
            if (openssl_pkey_get_public($pem) === false) {
                $validator->errors()->add('keys.p256dh', __('validation.regex', ['attribute' => 'p256dh']));
            }
        }];
    }
}
