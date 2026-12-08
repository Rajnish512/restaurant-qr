<?php

namespace App\Http\Controllers;

use App\Models\MenuItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff menu editor: add, change, sell out and remove dishes without a redeploy.
 * Existing orders keep their own copy of names and prices, so edits never change past orders.
 */
class MenuItemController extends Controller
{
    /** Uploaded dish photos live here, under public/, so no storage link is needed. */
    private const UPLOAD_DIR = 'menu/uploads';

    public function index(): Response
    {
        return Inertia::render('restaurant/staff-menu', [
            'items' => MenuItem::query()->inMenuOrder()->get()->map(fn (MenuItem $item) => [
                ...$item->only(['id', 'name', 'category', 'description', 'price', 'image', 'tag', 'sold_out']),
            ]),
            'categories' => config('restaurant.categories'),
            'currency' => config('restaurant.currency'),
            'locale' => config('restaurant.locale'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        MenuItem::create([
            ...$data,
            'slug' => $this->uniqueSlug($data['name']),
            'image' => $this->storePhoto($request->file('photo')),
            'sort_order' => (int) MenuItem::query()->where('category', $data['category'])->max('sort_order') + 1,
        ]);

        return to_route('restaurant.menu-items');
    }

    public function update(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $data = $this->validated($request);

        if ($photo = $request->file('photo')) {
            $this->deletePhoto($menuItem->image);
            $data['image'] = $this->storePhoto($photo);
        } elseif ($request->boolean('remove_photo')) {
            $this->deletePhoto($menuItem->image);
            $data['image'] = null;
        }

        $menuItem->update($data);

        return to_route('restaurant.menu-items');
    }

    public function soldOut(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $menuItem->update($request->validate(['sold_out' => ['required', 'boolean']]));

        return back(fallback: route('restaurant.menu-items'));
    }

    public function destroy(MenuItem $menuItem): RedirectResponse
    {
        $this->deletePhoto($menuItem->image);
        $menuItem->delete();

        return to_route('restaurant.menu-items');
    }

    /**
     * @return array<string, mixed>
     */
    /** The public demo keeps to the bundled photos, so visitors can't publish their own images. */
    private function noUploadsInDemo(string $attribute, mixed $value, \Closure $fail): void
    {
        if (config('restaurant.demo')) {
            $fail('Photo uploads are turned off in the demo. Everything else on this page works.');
        }
    }

    /**
     * @return array{name: string, category: string, description: string, price: int, tag: string|null}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'category' => ['required', Rule::in(array_keys(config('restaurant.categories')))],
            'description' => ['nullable', 'string', 'max:300'],
            // Staff type the price in normal units (e.g. 445 or 445.50); it is stored in hundredths.
            'price' => ['required', 'numeric', 'min:0', 'max:1000000', 'decimal:0,2'],
            'tag' => ['nullable', 'string', 'max:30'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', $this->noUploadsInDemo(...)],
        ], [
            'price.decimal' => 'Use at most two decimal places for the price.',
            'photo.max' => 'The photo must be 4 MB or smaller.',
        ]);

        return [
            'name' => $data['name'],
            'category' => $data['category'],
            'description' => $data['description'] ?? '',
            'price' => (int) round((float) $data['price'] * 100),
            'tag' => $data['tag'] ?? null,
        ];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'dish';
        $slug = $base;

        for ($n = 2; MenuItem::query()->where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    private function storePhoto(?UploadedFile $photo): ?string
    {
        if (! $photo) {
            return null;
        }

        $name = Str::random(24).'.'.$photo->extension();
        $photo->move(public_path(self::UPLOAD_DIR), $name);

        return '/'.self::UPLOAD_DIR.'/'.$name;
    }

    /**
     * Only removes photos uploaded here, never the bundled demo images.
     */
    private function deletePhoto(?string $path): void
    {
        if ($path && str_starts_with($path, '/'.self::UPLOAD_DIR.'/')) {
            File::delete(public_path(ltrim($path, '/')));
        }
    }
}
