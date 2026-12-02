<?php

namespace Tests\Feature;

use App\Models\DineInOrder;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RestaurantFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['restaurant_staff' => true])->save();

        return $user;
    }

    private function table(string $name = 'Table 1'): DiningTable
    {
        return DiningTable::create(['name' => $name, 'token' => Str::uuid()->toString()]);
    }

    public function test_public_sign_up_is_turned_off(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Someone', 'email' => 'someone@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertNotFound();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_staff_command_creates_a_staff_account(): void
    {
        $this->artisan('restaurant:staff', ['email' => 'chef@example.com'])
            ->expectsQuestion('Name for the new staff account', 'Chef')
            ->expectsQuestion('Password (at least 8 characters)', 'long-enough-password')
            ->assertSuccessful();

        $user = User::where('email', 'chef@example.com')->firstOrFail();
        $this->assertTrue($user->restaurant_staff);
        $this->assertNotNull($user->email_verified_at);

        $this->artisan('restaurant:staff', ['email' => 'short@example.com'])
            ->expectsQuestion('Name for the new staff account', 'Short')
            ->expectsQuestion('Password (at least 8 characters)', 'short')
            ->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => 'short@example.com']);
    }

    public function test_starter_menu_is_copied_into_the_database(): void
    {
        $this->assertSame(count(config('restaurant.items')), MenuItem::count());
        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('restaurant.items.0.id', 'burrata')
            ->where('restaurant.items.0.sold_out', false));
    }

    public function test_staff_can_add_edit_and_delete_dishes(): void
    {
        $staff = $this->staff();
        $this->actingAs(User::factory()->create())->get('/staff/menu')->assertForbidden();

        $this->actingAs($staff)->post('/staff/menu', [
            'name' => 'Paneer Tikka', 'category' => 'small', 'description' => 'Charred and smoky.',
            'price' => '349.50', 'tag' => 'Vegetarian',
        ])->assertRedirect('/staff/menu');

        $dish = MenuItem::where('slug', 'paneer-tikka')->firstOrFail();
        $this->assertSame(34950, $dish->price);

        $this->post('/staff/menu', ['name' => 'Paneer Tikka', 'category' => 'small', 'price' => '300'])->assertRedirect();
        $this->assertDatabaseHas('menu_items', ['slug' => 'paneer-tikka-2']);

        $this->post('/staff/menu/'.$dish->id, ['name' => 'Paneer Tikka', 'category' => 'small', 'price' => '399'])
            ->assertRedirect('/staff/menu');
        $this->assertSame(39900, $dish->fresh()->price);
        $this->assertSame('paneer-tikka', $dish->fresh()->slug, 'The public ID must not change on edit.');

        $this->post('/staff/menu', ['name' => 'Bad', 'category' => 'nope', 'price' => '1.234'])
            ->assertSessionHasErrors(['category', 'price']);

        $this->delete('/staff/menu/'.$dish->id)->assertRedirect('/staff/menu');
        $this->assertModelMissing($dish);
    }

    public function test_staff_can_upload_and_remove_a_dish_photo(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $path = tempnam(sys_get_temp_dir(), 'dish');
        file_put_contents($path, $png);
        $photo = new UploadedFile($path, 'dish.png', 'image/png', null, true);

        $this->actingAs($this->staff())->post('/staff/menu', [
            'name' => 'Photo Dish', 'category' => 'small', 'price' => '100', 'photo' => $photo,
        ])->assertRedirect('/staff/menu');

        $dish = MenuItem::where('slug', 'photo-dish')->firstOrFail();
        $this->assertStringStartsWith('/menu/uploads/', $dish->image);
        $file = public_path(ltrim($dish->image, '/'));
        $this->assertFileExists($file);

        $this->post('/staff/menu/'.$dish->id, [
            'name' => 'Photo Dish', 'category' => 'small', 'price' => '100', 'remove_photo' => '1',
        ])->assertRedirect();
        $this->assertNull($dish->fresh()->image);
        $this->assertFileDoesNotExist($file);
    }

    public function test_sold_out_dishes_cannot_be_ordered(): void
    {
        $dish = MenuItem::where('slug', 'pizza')->firstOrFail();
        $this->actingAs($this->staff())->patch('/staff/menu/'.$dish->id.'/sold-out', ['sold_out' => true])->assertRedirect();
        $this->assertTrue($dish->fresh()->sold_out);

        $table = $this->table();
        $this->get('/table/'.$table->token)->assertInertia(fn (Assert $page) => $page
            ->where('restaurant.items.5.id', 'pizza')
            ->where('restaurant.items.5.sold_out', true));

        $this->postJson('/table/'.$table->token.'/orders', [
            'submission_id' => Str::uuid()->toString(),
            'items' => [['id' => 'pizza', 'quantity' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['items.0.id' => 'sold out']);
        $this->assertDatabaseCount('dine_in_orders', 0);
    }

    public function test_guests_can_call_a_waiter_and_staff_can_clear_it(): void
    {
        $table = $this->table();
        $url = '/table/'.$table->token.'/requests';

        $this->post($url, ['type' => 'waiter'])->assertRedirect();
        $this->post($url, ['type' => 'waiter'])->assertRedirect();
        $this->post($url, ['type' => 'bill'])->assertRedirect();
        $this->post($url, ['type' => 'dance'])->assertSessionHasErrors('type');
        $this->assertSame(2, ServiceRequest::whereNull('resolved_at')->count(), 'Repeated taps should not duplicate a request.');

        $staff = $this->staff();
        $this->actingAs($staff)->get('/staff')->assertInertia(fn (Assert $page) => $page
            ->has('requests', 2)
            ->where('requests.0.table', 'Table 1')
            ->where('requests.0.type', 'waiter'));

        $request = ServiceRequest::where('type', 'waiter')->firstOrFail();
        $this->patch('/staff/requests/'.$request->id)->assertRedirect();
        $this->assertNotNull($request->fresh()->resolved_at);

        $this->get('/staff/kitchen')->assertInertia(fn (Assert $page) => $page->has('requests', 1));
    }

    public function test_kitchen_shows_only_orders_still_to_make(): void
    {
        $table = $this->table();
        foreach (['received', 'preparing', 'served', 'cancelled'] as $status) {
            DineInOrder::create([
                'submission_id' => Str::uuid()->toString(), 'dining_table_id' => $table->id,
                'items' => [['name' => 'Pizza', 'unit_price' => 100, 'quantity' => 1]],
                'total' => 100, 'currency' => 'INR', 'status' => $status,
            ]);
        }

        $this->actingAs($this->staff())->get('/staff/kitchen')->assertInertia(fn (Assert $page) => $page
            ->component('restaurant/kitchen')
            ->has('orders', 2)
            ->where('orders.0.status', 'received')
            ->where('orders.1.status', 'preparing'));
    }

    public function test_daily_summary_counts_todays_orders_in_restaurant_time(): void
    {
        config(['restaurant.timezone' => 'Asia/Kolkata']);
        $this->travelTo(now('Asia/Kolkata')->setTime(12, 0));
        $table = $this->table();
        $order = fn (array $items, string $status = 'received', $at = null) => DineInOrder::create([
            'submission_id' => Str::uuid()->toString(), 'dining_table_id' => $table->id, 'items' => $items,
            'total' => collect($items)->sum(fn ($line) => $line['unit_price'] * $line['quantity']),
            'currency' => 'INR', 'status' => $status,
        ])->forceFill(['created_at' => $at ?? now()])->save();

        $order([['name' => 'Pizza', 'unit_price' => 50000, 'quantity' => 2], ['name' => 'Espresso', 'unit_price' => 10000, 'quantity' => 1]]);
        $order([['name' => 'Pizza', 'unit_price' => 50000, 'quantity' => 1]], 'served');
        $order([['name' => 'Tiramisu', 'unit_price' => 30000, 'quantity' => 5]], 'cancelled');
        // 11:30 pm yesterday in Kolkata: must not count as today.
        $order([['name' => 'Negroni', 'unit_price' => 40000, 'quantity' => 9]], 'served', now('Asia/Kolkata')->subDay()->setTime(23, 30)->utc());

        $this->actingAs($this->staff())->get('/staff')->assertInertia(fn (Assert $page) => $page
            ->where('summary.orders', 2)
            ->where('summary.revenue', 160000)
            ->where('summary.average', 80000)
            ->where('summary.cancelled', 1)
            ->where('summary.top_dishes.0.name', 'Pizza')
            ->where('summary.top_dishes.0.quantity', 3)
            ->has('summary.top_dishes', 2));
    }

    public function test_backup_command_saves_a_copy_and_keeps_only_the_newest(): void
    {
        // A throwaway folder, so the test never touches real backups.
        $directory = sys_get_temp_dir().'/restaurant-backup-test-'.Str::random(8);
        File::ensureDirectoryExists($directory);
        touch($directory.'/restaurant-2000-01-01-000000.sqlite');
        config(['restaurant.backup_path' => $directory, 'restaurant.backups_to_keep' => 1]);

        // SQLite can't VACUUM inside the transaction RefreshDatabase opens. Nothing
        // is written in this test, so ending that transaction is harmless.
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }

        try {
            $this->artisan('restaurant:backup')->assertSuccessful();
            $files = File::glob($directory.'/restaurant-*.sqlite');
            $this->assertCount(1, $files, 'The oldest backup should be removed.');
            $this->assertStringNotContainsString('2000-01-01', $files[0]);
            $this->assertGreaterThan(0, filesize($files[0]));
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
