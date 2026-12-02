<?php

use App\Models\DiningTable;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

Artisan::command('restaurant:staff {email}', function (string $email): int {
    $user = User::where('email', $email)->first();

    if (! $user) {
        $this->error('Create an account before granting staff access.');

        return 1;
    }

    $user->forceFill([
        'restaurant_staff' => true,
        'email_verified_at' => $user->email_verified_at ?? now(),
    ])->save();

    $this->info('Staff access granted.');

    return 0;
})->purpose('Grant staff access to an account whose owner you have verified');

Artisan::command('restaurant:demo', function (): void {
    if (! app()->environment('local')) {
        $this->error('Demo tables can only be added in the local environment.');

        return;
    }

    foreach (range(1, 4) as $number) {
        $table = DiningTable::firstOrCreate(
            ['name' => 'Table '.$number],
            ['token' => Str::uuid()->toString()],
        );
        $this->line($table->name.'  '.route('restaurant.menu', ['table' => $table->token]));
    }
})->purpose('Create sample tables and print their menu links');
