<?php

namespace App\Http\Controllers;

use App\Models\DineInOrder;
use App\Models\DiningTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RestaurantController extends Controller
{
    public function menu(?DiningTable $table = null): Response
    {
        return Inertia::render('restaurant/menu', [
            'restaurant' => $this->publicMenu(),
            'table' => $table?->only(['name', 'token']),
        ]);
    }

    /**
     * Only the settings guests see. Anything else added to config/restaurant.php
     * stays on the server.
     *
     * @return array<string, mixed>
     */
    private function publicMenu(): array
    {
        $config = config('restaurant');

        return [
            ...Arr::only($config, [
                'name', 'hero_image', 'hero_title', 'hero_subtitle', 'tagline',
                'description', 'currency', 'locale', 'categories',
            ]),
            'items' => array_map(
                fn (array $item) => Arr::only($item, ['id', 'name', 'category', 'description', 'price', 'image', 'tag']),
                $config['items'],
            ),
        ];
    }

    public function order(Request $request, DiningTable $table): RedirectResponse
    {
        $menu = collect(config('restaurant.items'))->keyBy('id');
        $data = $request->validate([
            'submission_id' => ['required', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:25'],
            'items.*.id' => ['required', 'string', 'distinct', Rule::in($menu->keys()->all())],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'note' => ['nullable', 'string', 'max:400'],
        ], [
            'items.required' => 'Add at least one dish to your order.',
            'items.max' => 'Your order has too many different dishes. Please split it into two orders.',
            'items.*.id.in' => 'Some dishes in your order are no longer available. We have updated the menu, so please check your order.',
            'items.*.id.*' => 'Something in your order could not be read. Please reopen your table menu and try again.',
            'items.*.quantity.*' => 'Each dish can be ordered from 1 to 20 times.',
            'note.max' => 'Please keep the kitchen note under 400 characters.',
        ]);

        $items = collect($data['items'])->map(function (array $line) use ($menu) {
            $item = $menu->get($line['id']);

            return [
                'name' => $item['name'],
                'unit_price' => $item['price'],
                'quantity' => (int) $line['quantity'],
            ];
        })->values();

        // createOrFirst relies on the unique submission_id, so two copies of the
        // same order arriving at once resolve to one row instead of a 500.
        $order = DineInOrder::createOrFirst(['submission_id' => $data['submission_id']], [
            'dining_table_id' => $table->id,
            'items' => $items->all(),
            'total' => $items->sum(fn (array $line) => $line['unit_price'] * $line['quantity']),
            'currency' => config('restaurant.currency'),
            'note' => $data['note'] ?? null,
        ]);

        if ($order->dining_table_id !== $table->id) {
            throw ValidationException::withMessages(['items' => 'Please reopen your table menu and try again.']);
        }

        $request->session()->put('restaurant.receipts.'.$order->submission_id, true);

        return to_route('restaurant.receipt', ['table' => $table->token, 'submission' => $order->submission_id]);
    }

    public function receipt(Request $request, DiningTable $table, string $submission): Response
    {
        abort_unless(Str::isUuid($submission) && $request->session()->get('restaurant.receipts.'.$submission), 404);

        $order = DineInOrder::query()->where('dining_table_id', $table->id)
            ->where('submission_id', $submission)->firstOrFail();

        return Inertia::render('restaurant/receipt', [
            'table' => $table->only(['name', 'token']),
            'order' => $order->only(['id', 'items', 'total', 'currency', 'status']),
            'locale' => config('restaurant.locale'),
        ]);
    }

    public function staff(): Response
    {
        return Inertia::render('restaurant/staff', [
            'tables' => DiningTable::orderBy('id')->get()->map(fn (DiningTable $table) => [
                'id' => $table->id,
                'name' => $table->name,
                'url' => route('restaurant.menu', ['table' => $table->token]),
            ]),
            'orders' => DineInOrder::with('diningTable:id,name')->latest('id')->paginate(20)->toArray(),
            'locale' => config('restaurant.locale'),
        ]);
    }

    public function table(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:50', 'unique:dining_tables']]);
        DiningTable::create(['name' => $data['name'], 'token' => Str::uuid()->toString()]);

        return to_route('restaurant.staff');
    }

    /**
     * Replace a table's token so its old QR code and links stop working.
     */
    public function newLink(DiningTable $table): RedirectResponse
    {
        $table->update(['token' => Str::uuid()->toString()]);

        return to_route('restaurant.staff');
    }

    public function status(Request $request, DineInOrder $order): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['preparing', 'served', 'cancelled'])]]);
        $previous = match ($data['status']) {
            'preparing' => ['received'],
            'served' => ['preparing'],
            'cancelled' => ['received', 'preparing'],
        };

        DineInOrder::whereKey($order->id)->whereIn('status', $previous)->update(['status' => $data['status']]);

        return to_route('restaurant.staff');
    }
}
