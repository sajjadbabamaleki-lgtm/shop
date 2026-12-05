<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * «سئو برندها و دسته‌ها» — the words a search engine shows for a brand page
 * and a section page.
 *
 * The columns were there from the first migration — `brands.description`,
 * `categories.seo_title` and `categories.seo_description` — and since
 * December the storefront reads them (`ShopController::seo()`), but there was
 * no screen to write them, so the shop was told to fill in fields it had no way
 * to reach. This is that screen and nothing more: three columns, no slugs, no
 * names, because renaming a brand or moving a section's address changes the
 * address a search engine already holds.
 *
 * Not branch-scoped: a brand and a section are the platform's, so the gate is
 * the platform's `catalogue.manage`, the same as the product screens.
 */
class SeoController extends Controller
{
    public function index(): View
    {
        return view('admin.seo', [
            'brands' => Brand::query()->where('is_active', true)->orderBy('position')->orderBy('name')->get(),
            'categories' => Category::query()->where('is_active', true)->orderBy('position')->get(),
        ]);
    }

    public function brand(Request $request, Brand $brand): RedirectResponse
    {
        $data = $request->validate([
            'description' => ['nullable', 'string', 'max:500'],
            'seo_body' => ['nullable', 'string', 'max:8000'],
        ]);

        $brand->forceFill([
            'description' => $this->clean($data['description'] ?? null),
            'seo_body' => $this->body($data['seo_body'] ?? null),
        ])->save();

        return redirect()->route('admin.seo')->with('status', 'توضیح برند «'.$brand->name.'» ذخیره شد.');
    }

    public function category(Request $request, Category $category): RedirectResponse
    {
        $data = $request->validate([
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:300'],
            'seo_body' => ['nullable', 'string', 'max:8000'],
        ]);

        $category->forceFill([
            'seo_title' => $this->clean($data['seo_title'] ?? null),
            'seo_description' => $this->clean($data['seo_description'] ?? null),
            'seo_body' => $this->body($data['seo_body'] ?? null),
        ])->save();

        return redirect()->route('admin.seo')->with('status', 'سئو دسته «'.$category->name.'» ذخیره شد.');
    }

    /** One line of text, or nothing: an emptied box means «use the automatic sentence». */
    private function clean(?string $value): ?string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $value === '' ? null : $value;
    }

    /**
     * The guide keeps its line breaks — a blank line is what separates one
     * paragraph or question from the next — and loses only trailing space and
     * runs of more than one blank line.
     */
    private function body(?string $value): ?string
    {
        $value = str_replace(["\r\n", "\r"], "\n", trim((string) $value));
        $value = (string) preg_replace('/[ \t]+\n/u', "\n", $value);
        $value = (string) preg_replace('/\n{3,}/u', "\n\n", $value);

        return $value === '' ? null : $value;
    }
}
