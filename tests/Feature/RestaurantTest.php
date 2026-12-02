<?php

namespace Tests\Feature;

use App\Models\DiningTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RestaurantTest extends TestCase
{
    use RefreshDatabase;

    public function test_table_order_uses_server_prices_and_is_idempotent(): void
    {
        $table = DiningTable::create(['name' => 'Table 1', 'token' => Str::uuid()]);
        $url = '/table/'.$table->token;
        $id = Str::uuid()->toString();
        $receipt = $url.'/receipt/'.$id;
        $price = collect(config('restaurant.items'))->firstWhere('id', 'burrata')['price'];
        $total = $price * 2;
        $payload = [
            'submission_id' => $id,
            'items' => [['id' => 'burrata', 'quantity' => 2, 'price' => 1]],
            'note' => 'Bread on the side',
        ];

        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->component('restaurant/menu')->where('table.name', 'Table 1'));
        $this->get($receipt)->assertNotFound();
        $this->post($url.'/orders', $payload)->assertRedirect($receipt);
        $this->post($url.'/orders', $payload)->assertRedirect($receipt);
        $this->assertDatabaseCount('dine_in_orders', 1);
        $this->assertDatabaseHas('dine_in_orders', ['dining_table_id' => $table->id, 'total' => $total]);
        $this->get($receipt)->assertInertia(fn (Assert $page) => $page
            ->component('restaurant/receipt')->where('order.total', $total));
    }

    public function test_invalid_order_lines_are_rejected(): void
    {
        $table = DiningTable::create(['name' => 'Table 1', 'token' => Str::uuid()]);
        $this->postJson('/table/'.$table->token.'/orders', [
            'submission_id' => Str::uuid()->toString(),
            'items' => [['id' => 'missing', 'quantity' => 99]],
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'items.0.id' => 'no longer available',
            'items.0.quantity' => 'from 1 to 20',
        ]);

        $this->assertDatabaseCount('dine_in_orders', 0);
    }

    public function test_menu_only_sends_public_settings(): void
    {
        config(['restaurant.secret_key' => 'do-not-leak']);

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->component('restaurant/menu')
            ->has('restaurant.name')
            ->has('restaurant.items.0', fn (Assert $item) => $item
                ->hasAll(['id', 'name', 'category', 'description', 'price', 'image', 'tag', 'sold_out']))
            ->missing('restaurant.secret_key')
            ->missing('restaurant.backups_to_keep'));
    }

    public function test_staff_can_create_tables_and_update_order_status(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/staff')->assertForbidden();

        $user->forceFill(['restaurant_staff' => true])->save();
        $this->actingAs($user)->post('/staff/tables', ['name' => 'Patio'])->assertRedirect('/staff');
        $table = DiningTable::firstOrFail();
        $url = '/table/'.$table->token;
        $this->post($url.'/orders', [
            'submission_id' => Str::uuid()->toString(),
            'items' => [['id' => 'pizza', 'quantity' => 1]],
        ])->assertRedirect();

        $this->get('/staff')->assertInertia(fn (Assert $page) => $page
            ->component('restaurant/staff')->where('tables.0.name', 'Patio')->where('orders.data.0.status', 'received'));

        $this->patch('/staff/orders/1', ['status' => 'served'])->assertRedirect('/staff');
        $this->assertDatabaseHas('dine_in_orders', ['status' => 'received']);
        $this->patch('/staff/orders/1', ['status' => 'preparing'])->assertRedirect('/staff');
        $this->patch('/staff/orders/1', ['status' => 'served'])->assertRedirect('/staff');
        $this->assertDatabaseHas('dine_in_orders', ['status' => 'served']);
    }

    public function test_order_rate_limit_applies_per_table_not_per_ip(): void
    {
        $first = DiningTable::create(['name' => 'Table 1', 'token' => Str::uuid()]);
        $second = DiningTable::create(['name' => 'Table 2', 'token' => Str::uuid()]);
        $order = fn (DiningTable $table) => $this->post('/table/'.$table->token.'/orders', [
            'submission_id' => Str::uuid()->toString(),
            'items' => [['id' => 'pizza', 'quantity' => 1]],
        ]);

        foreach (range(1, 6) as $attempt) {
            $order($first)->assertRedirect();
        }
        $order($first)->assertTooManyRequests();

        // Guests at another table share the same IP but keep their own allowance.
        $order($second)->assertRedirect();
    }

    public function test_staff_can_replace_a_table_link(): void
    {
        $table = DiningTable::create(['name' => 'Table 1', 'token' => Str::uuid()]);
        $oldToken = $table->token;
        $user = User::factory()->create();

        $this->actingAs($user)->post('/staff/tables/'.$table->id.'/new-link')->assertForbidden();

        $user->forceFill(['restaurant_staff' => true])->save();
        $this->actingAs($user)->post('/staff/tables/'.$table->id.'/new-link')->assertRedirect('/staff');

        $table->refresh();
        $this->assertNotSame($oldToken, $table->token);
        $this->get('/table/'.$oldToken)->assertNotFound();
        $this->post('/table/'.$oldToken.'/orders', [
            'submission_id' => Str::uuid()->toString(),
            'items' => [['id' => 'pizza', 'quantity' => 1]],
        ])->assertNotFound();
        $this->get('/table/'.$table->token)->assertOk();
    }
}
