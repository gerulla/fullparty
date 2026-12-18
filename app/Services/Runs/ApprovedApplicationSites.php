<?php

namespace App\Services\Runs;

use App\Models\ApprovedApplicationSite;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Audit\AuditScope;
use App\Support\Audit\AuditSeverity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ApprovedApplicationSites
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function directory(): array
    {
        $rules = DB::table('approved_application_urls')->orderBy('id')->get()->groupBy('site_id');

        return ApprovedApplicationSite::with('group:id,name,slug')->orderBy('label')->orderBy('id')->get()
            ->map(fn ($site) => [
                'id' => $site->id, 'label' => $site->label, 'group' => $site->group?->only('name', 'slug'),
                'urls' => $rules->get($site->id, collect())->map(fn ($rule) => $rule->host.($rule->path === '/' ? '' : $rule->path))->all(),
            ])->all();
    }

    /** The browser checks the parsed destination against these rules before skipping its warning. */
    public function candidates(int $groupId, ?string $url): array
    {
        $host = $url ? parse_url($url, PHP_URL_HOST) : null;
        if (! is_string($host) || $host === '') {
            return [];
        }

        return DB::table('approved_application_urls as urls')->join('approved_application_sites as sites', 'sites.id', '=', 'urls.site_id')
            ->where('urls.host', strtolower($host))
            ->where(fn ($query) => $query->whereNull('sites.group_id')->orWhere('sites.group_id', $groupId))
            ->orderByRaw('length(urls.path) desc, case when sites.group_id is null then 1 else 0 end')
            ->orderBy('sites.id')->get(['sites.label', 'urls.host', 'urls.path'])->all();
    }

    public function save(ApprovedApplicationSite $site, string $label, ?int $groupId, array $urls, User $actor): void
    {
        $rules = [];
        foreach ($urls as $url) {
            $rule = $this->parseRule(trim($url));
            if ($rule === null) {
                throw ValidationException::withMessages(['urls' => __('approved_sites.invalid_url', ['url' => $url])]);
            }
            $rules[$rule['host'].$rule['path']] = $rule;
        }

        DB::transaction(function () use ($site, $label, $groupId, $rules, $actor) {
            if ($site->exists) {
                $site = ApprovedApplicationSite::lockForUpdate()->findOrFail($site->id);
            }
            $site->fill(['label' => $label, 'group_id' => $groupId])->save();
            DB::table('approved_application_urls')->where('site_id', $site->id)->delete();
            DB::table('approved_application_urls')->insert(array_values(array_map(fn ($rule) => ['site_id' => $site->id] + $rule, $rules)));
            $this->audit->log('application_site.saved', AuditSeverity::INFO, AuditScope::ADMIN, null,
                __('approved_sites.audit_saved', ['label' => $label]), $actor, $site, ['group_id' => $groupId, 'urls' => array_keys($rules)]);
        });
    }

    private function parseRule(string $input): ?array
    {
        // Rules contain an exact DNS hostname and optionally a directory. No wildcards or query matching.
        if (! preg_match('#\A(?:https://)?([a-z0-9.-]+)(?::443)?(/[-a-z0-9._~/]*)?\z#iD', $input, $parts)) {
            return null;
        }
        $host = strtolower($parts[1]);
        $path = rtrim($parts[2] ?? '', '/') ?: '/';
        if (! str_contains($host, '.') || str_ends_with($host, '.') || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || strlen($path) > 512 || preg_match('~(?:^|/)\.{1,2}(?:/|$)|//~', $path)) {
            return null;
        }

        return compact('host', 'path');
    }

    public function remove(ApprovedApplicationSite $site, User $actor): void
    {
        DB::transaction(function () use ($site, $actor) {
            $this->audit->log('application_site.removed', AuditSeverity::INFO, AuditScope::ADMIN, null,
                __('approved_sites.audit_removed', ['label' => $site->label]), $actor, $site);
            $site->delete();
        });
    }
}
