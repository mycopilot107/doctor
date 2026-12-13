<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\StoreCmsPageRequest;
use App\Http\Requests\SuperAdmin\UpdateCmsPageRequest;
use App\Models\CmsPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CmsPageController extends Controller
{
    public function index(): View
    {
        return view('superadmin.cms-pages.index', [
            'pages' => CmsPage::query()->with('updatedBy')->latest('id')->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('superadmin.cms-pages.create', ['page' => new CmsPage]);
    }

    public function store(StoreCmsPageRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $page = CmsPage::create([
            ...$data,
            'published_at' => $data['is_published'] ? now() : null,
            'updated_by' => $request->user()->id,
        ]);

        return redirect()
            ->route('superadmin.cms-pages.index')
            ->with('status', "Page \"{$page->title}\" created.");
    }

    public function edit(CmsPage $cms_page): View
    {
        return view('superadmin.cms-pages.edit', ['page' => $cms_page]);
    }

    public function update(UpdateCmsPageRequest $request, CmsPage $cms_page): RedirectResponse
    {
        $data = $request->validated();

        $cms_page->update([
            ...$data,
            'published_at' => $data['is_published'] ? ($cms_page->published_at ?? now()) : null,
            'updated_by' => $request->user()->id,
        ]);

        return redirect()
            ->route('superadmin.cms-pages.index')
            ->with('status', "Page \"{$cms_page->title}\" updated.");
    }

    public function destroy(CmsPage $cms_page): RedirectResponse
    {
        $cms_page->delete();

        return redirect()
            ->route('superadmin.cms-pages.index')
            ->with('status', "Page \"{$cms_page->title}\" deleted.");
    }

    public function togglePublish(CmsPage $cms_page): RedirectResponse
    {
        $publish = ! $cms_page->is_published;

        $cms_page->update([
            'is_published' => $publish,
            'published_at' => $publish ? now() : null,
            'updated_by' => auth()->id(),
        ]);

        return back()->with('status', "Page \"{$cms_page->title}\" ".($publish ? 'published' : 'unpublished').'.');
    }
}
