<?php

namespace Tests\Feature;

use App\Models\DineInOrder;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoModeTest extends TestCase
{
    use RefreshDatabase;

    private function enableDemo(): User
    {
        config(['restaurant.demo' => true]);
        $this->seed(DemoSeeder::class);

        return User::where('email', config('restaurant.demo_login.email'))->firstOrFail();
    }

    public function test_demo_seeder_creates_staff_tables_and_orders(): void
    {
        $staff = $this->enableDemo();

        $this->assertTrue($staff->restaurant_staff);
        $this->assertSame(6, DiningTable::count());
        $this->assertGreaterThan(50, DineInOrder::count());
        $this->assertTrue(DineInOrder::whereIn('status', ['received', 'preparing'])->exists());
        $this->actingAs($staff)->get('/staff')->assertOk();
        $this->actingAs($staff)->get('/staff/kitchen')->assertOk();
    }

    public function test_login_page_and_menu_show_the_demo_only_in_demo_mode(): void
    {
        $this->get('/login')->assertOk()->assertDontSee(config('restaurant.demo_login.email'));
        $this->get('/')->assertOk()->assertDontSee('Open Table 1');

        $this->enableDemo();
        $token = DiningTable::orderBy('id')->value('token');
        $this->get('/login')->assertOk()->assertSee(config('restaurant.demo_login.email'));
        $this->get('/')->assertOk()->assertSee($token);
    }

    public function test_demo_login_cannot_change_its_account(): void
    {
        $staff = $this->enableDemo();

        $this->actingAs($staff)->from('/settings/security')
            ->put('/settings/password', ['current_password' => config('restaurant.demo_login.password'), 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'])
            ->assertSessionHasErrors('demo');
        $this->actingAs($staff)->patch('/settings/profile', ['name' => 'Changed', 'email' => 'changed@example.com'])->assertSessionHasErrors('demo');
        $this->actingAs($staff)->delete('/settings/profile', ['password' => config('restaurant.demo_login.password')])->assertSessionHasErrors('demo');

        $staff->refresh();
        $this->assertSame(config('restaurant.demo_login.email'), $staff->email);
        $this->assertTrue(Hash::check(config('restaurant.demo_login.password'), $staff->password));
    }

    public function test_photo_uploads_are_off_in_demo_but_edits_work(): void
    {
        $staff = $this->enableDemo();
        $dish = MenuItem::firstOrFail();
        $fields = ['name' => 'Renamed dish', 'category' => $dish->category, 'description' => 'x', 'price' => '100'];

        $this->actingAs($staff)->post('/staff/menu/'.$dish->id, [...$fields, 'photo' => UploadedFile::fake()->image('dish.png')])
            ->assertSessionHasErrors(['photo' => 'Photo uploads are turned off in the demo. Everything else on this page works.']);
        $this->actingAs($staff)->post('/staff/menu/'.$dish->id, $fields)->assertSessionHasNoErrors();
        $this->assertSame('Renamed dish', $dish->fresh()->name);
    }

    public function test_demo_reset_refuses_outside_demo_mode(): void
    {
        $this->artisan('restaurant:demo-reset')->assertFailed();
    }
}
