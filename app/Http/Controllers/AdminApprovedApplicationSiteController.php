<?php

namespace App\Http\Controllers;

use App\Models\ApprovedApplicationSite;
use App\Models\Group;
use App\Services\Runs\ApprovedApplicationSites;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AdminApprovedApplicationSiteController extends Controller
{
    public function __construct(private readonly ApprovedApplicationSites $sites) {}

    public function index(): Response
    {
        return Inertia::render('Admin/ApprovedApplicationSites', ['sites' => $this->sites->directory()]);
    }

    public function save(Request $request, ?ApprovedApplicationSite $site = null): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'group_slug' => ['nullable', 'string', 'max:255', 'exists:groups,slug'],
            'urls' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'urls.*' => ['required', 'string', 'max:800'],
        ]);
        $groupId = isset($data['group_slug']) ? Group::where('slug', $data['group_slug'])->firstOrFail(['id'])->id : null;
        $this->sites->save($site ?? new ApprovedApplicationSite, $data['label'], $groupId, $data['urls'], $request->user());

        return back();
    }

    public function destroy(Request $request, ApprovedApplicationSite $site): RedirectResponse
    {
        $this->sites->remove($site, $request->user());

        return back();
    }
}
