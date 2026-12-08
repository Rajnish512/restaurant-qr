<?php

namespace Database\Seeders;

use App\Models\DineInOrder;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Sample data for the public demo: a staff login, six tables, and a day of
 * orders in every state so the staff, kitchen and summary screens have
 * something to show. Everything here is made up.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(20261202);

        User::query()->updateOrCreate(
            ['email' => config('restaurant.demo_login.email')],
            [
                'name' => 'Demo Staff',
                'password' => config('restaurant.demo_login.password'),
                'restaurant_staff' => true,
                'email_verified_at' => now(),
            ],
        );

        $tables = collect(range(1, 6))->map(fn (int $n) => DiningTable::query()->firstOrCreate(
            ['name' => 'Table '.$n],
            ['token' => Str::uuid()->toString()],
        ));

        $menu = MenuItem::query()->where('sold_out', false)->get();
        if ($menu->isEmpty()) {
            return;
        }

        $tz = config('restaurant.timezone');
        $now = CarbonImmutable::now($tz);
        $openedAt = $now->setTime(12, 0);

        // Earlier days, so the summary has history: all served, a few cancelled.
        foreach (range(1, 6) as $daysAgo) {
            $day = $now->subDays($daysAgo)->setTime(12, 0);
            foreach (range(1, mt_rand(14, 24)) as $i) {
                $at = $day->addMinutes(mt_rand(0, 600));
                $this->order($tables->random(), $menu, mt_rand(1, 100) <= 6 ? 'cancelled' : 'served', $at);
            }
        }

        // Today: served earlier, cooking now, and a few just in. Before noon,
        // spread the "earlier" orders over the morning instead.
        $start = $now->lt($openedAt) ? $now->subHours(3) : $openedAt;
        $span = max(30, (int) $start->diffInMinutes($now) - 30);
        foreach (range(1, 12) as $i) {
            $this->order($tables->random(), $menu, 'served', $start->addMinutes(mt_rand(0, $span)));
        }
        foreach (range(1, 3) as $i) {
            $this->order($tables->random(), $menu, 'preparing', $now->subMinutes(mt_rand(6, 20)));
        }
        foreach (range(1, 2) as $i) {
            $this->order($tables->random(), $menu, 'received', $now->subMinutes(mt_rand(1, 4)));
        }

        // Two tables waiting for their server.
        ServiceRequest::query()->create(['dining_table_id' => $tables[2]->id, 'type' => 'waiter', 'created_at' => $now->subMinutes(2), 'updated_at' => $now->subMinutes(2)]);
        ServiceRequest::query()->create(['dining_table_id' => $tables[4]->id, 'type' => 'bill', 'created_at' => $now->subMinute(), 'updated_at' => $now->subMinute()]);
    }

    /** @param Collection<int, MenuItem> $menu */
    private function order(DiningTable $table, Collection $menu, string $status, CarbonImmutable $at): void
    {
        $lines = $menu->random(min($menu->count(), mt_rand(1, 4)))->map(fn (MenuItem $item) => [
            'name' => $item->name,
            'unit_price' => $item->price,
            'quantity' => mt_rand(1, 100) <= 75 ? 1 : 2,
        ])->values();

        $order = new DineInOrder([
            'submission_id' => Str::uuid()->toString(),
            'dining_table_id' => $table->id,
            'items' => $lines->all(),
            'total' => $lines->sum(fn (array $l) => $l['unit_price'] * $l['quantity']),
            'currency' => config('restaurant.currency'),
            'status' => $status,
            'note' => mt_rand(1, 100) <= 15 ? collect(['No onions, please', 'Extra spicy', 'Bring the dessert later', 'One plate without cheese'])->random() : null,
        ]);
        $order->created_at = $at->utc();
        $order->updated_at = $at->utc();
        $order->save();
    }
}
