<?php

namespace App\Http\Controllers;

use App\Models\DineInOrder;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\ServiceRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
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
        return [
            ...Arr::only(config('restaurant'), [
                'name', 'hero_image', 'hero_title', 'hero_subtitle', 'tagline',
                'description', 'currency', 'locale', 'categories',
            ]),
            'items' => MenuItem::query()->inMenuOrder()->get()
                ->map(fn (MenuItem $item) => $item->toGuestArray())->values(),
        ];
    }

    public function order(Request $request, DiningTable $table): RedirectResponse
    {
        $menu = MenuItem::query()->where('sold_out', false)->get()->keyBy('slug');
        $data = $request->validate([
            'submission_id' => ['required', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:25'],
            'items.*.id' => ['required', 'string', 'distinct', Rule::in($menu->keys()->all())],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'note' => ['nullable', 'string', 'max:400'],
        ], [
            'items.required' => 'Add at least one dish to your order.',
            'items.max' => 'Your order has too many different dishes. Please split it into two orders.',
            'items.*.id.in' => 'Some dishes in your order are sold out or no longer available. We have updated the menu, so please check your order.',
            'items.*.id.*' => 'Something in your order could not be read. Please reopen your table menu and try again.',
            'items.*.quantity.*' => 'Each dish can be ordered from 1 to 20 times.',
            'note.max' => 'Please keep the kitchen note under 400 characters.',
        ]);

        /** @var list<array{id: string, quantity: int|string}> $lines shape guaranteed by the rules above */
        $lines = $data['items'];

        $items = collect($lines)->map(function (array $line) use ($menu) {
            /** @var MenuItem $item */
            $item = $menu->get($line['id']);

            return [
                'name' => $item->name,
                'unit_price' => $item->price,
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

    /**
     * A guest calls their server or asks for the bill. Repeated taps while a
     * request is still open don't create duplicates.
     */
    public function requestService(Request $request, DiningTable $table): RedirectResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(ServiceRequest::TYPES)]]);

        ServiceRequest::firstOrCreate([
            'dining_table_id' => $table->id,
            'type' => $data['type'],
            'resolved_at' => null,
        ]);

        return back(fallback: route('restaurant.menu', ['table' => $table->token]));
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
            'requests' => $this->openRequests(),
            'summary' => $this->todaySummary(),
            'currency' => config('restaurant.currency'),
            'locale' => config('restaurant.locale'),
        ]);
    }

    /**
     * Full-screen list of orders the kitchen still has to make, oldest first.
     */
    public function kitchen(): Response
    {
        return Inertia::render('restaurant/kitchen', [
            'orders' => DineInOrder::with('diningTable:id,name')
                ->whereIn('status', ['received', 'preparing'])
                ->orderBy('id')->limit(60)->get(),
            'requests' => $this->openRequests(),
            'locale' => config('restaurant.locale'),
        ]);
    }

    /**
     * @return Collection<int, array{id: int, type: string, table: string, created_at: string|null}>
     */
    private function openRequests(): Collection
    {
        return ServiceRequest::with('diningTable:id,name')->whereNull('resolved_at')->orderBy('id')->get()
            ->map(fn (ServiceRequest $request) => [
                'id' => $request->id,
                'type' => $request->type,
                'table' => $request->diningTable->name,
                'created_at' => $request->created_at?->toIso8601String(),
            ]);
    }

    /**
     * Orders, revenue and best sellers since midnight in the restaurant's time zone.
     * Cancelled orders are counted separately and left out of revenue.
     *
     * @return array<string, mixed>
     */
    private function todaySummary(): array
    {
        $start = now(config('restaurant.timezone'))->startOfDay()->utc();
        $orders = DineInOrder::query()->where('created_at', '>=', $start)->get(['items', 'total', 'status']);
        $kept = $orders->where('status', '!=', 'cancelled');

        $dishes = $kept->flatMap(fn (DineInOrder $order) => $order->items)
            ->groupBy('name')
            ->map(fn (Collection $lines, string $name) => [
                'name' => $name,
                'quantity' => $lines->sum('quantity'),
                'revenue' => $lines->sum(fn (array $line) => $line['quantity'] * $line['unit_price']),
            ])
            ->sortByDesc('quantity')->take(5)->values();

        return [
            'orders' => $kept->count(),
            'revenue' => $kept->sum('total'),
            'average' => $kept->count() > 0 ? intdiv((int) $kept->sum('total'), $kept->count()) : 0,
            'cancelled' => $orders->count() - $kept->count(),
            'top_dishes' => $dishes,
        ];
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
        // Each new status may only follow these earlier ones.
        $previous = [
            'preparing' => ['received'],
            'served' => ['preparing'],
            'cancelled' => ['received', 'preparing'],
        ][$data['status']];

        DineInOrder::whereKey($order->id)->whereIn('status', $previous)->update(['status' => $data['status']]);

        // The orders page and the kitchen view both use this, so return to whichever sent it.
        return back(fallback: route('restaurant.staff'));
    }

    public function resolveRequest(ServiceRequest $serviceRequest): RedirectResponse
    {
        $serviceRequest->update(['resolved_at' => now()]);

        return back(fallback: route('restaurant.staff'));
    }
}
