<?php

use App\Models\DiningTable;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

Artisan::command('restaurant:staff {email}', function (string $email): int {
    $user = User::where('email', $email)->first();

    // Public sign-up is turned off, so this command is how staff accounts are made.
    if (! $user) {
        $name = (string) $this->ask('Name for the new staff account');
        $password = (string) $this->secret('Password (at least 8 characters)');
        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password],
            ['email' => ['required', 'email', 'max:255'], 'name' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'min:8', Password::defaults()]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return 1;
        }

        $user = User::create(['name' => $name, 'email' => $email, 'password' => $password]);
        $this->info('Staff account created.');
    }

    $user->forceFill([
        'restaurant_staff' => true,
        'email_verified_at' => $user->email_verified_at ?? now(),
    ])->save();

    $this->info('Staff access granted to '.$user->email.'.');

    return 0;
})->purpose('Create a staff account, or give staff access to an existing account');

Artisan::command('restaurant:backup', function (): int {
    if (DB::getDriverName() !== 'sqlite') {
        $this->warn('Automatic backups cover the default SQLite database only. Use your database host\'s backups instead.');

        return 0;
    }

    $directory = config('restaurant.backup_path') ?: storage_path('app/backups');
    File::ensureDirectoryExists($directory);
    $path = $directory.'/restaurant-'.now()->format('Y-m-d-His').'.sqlite';

    // VACUUM INTO writes a consistent copy even while guests are ordering.
    DB::statement('VACUUM INTO ?', [$path]);

    $keep = max(1, (int) config('restaurant.backups_to_keep'));
    collect(File::glob($directory.'/restaurant-*.sqlite'))->sort()->reverse()->slice($keep)
        ->each(fn (string $old) => File::delete($old));

    $this->info('Backup saved to '.$path);

    return 0;
})->purpose('Save a copy of the database to storage/app/backups');

// Runs daily at 03:00 restaurant time once the scheduler is set up (see README).
// Closures run inside the scheduler's own process; some shared hosts disable
// proc_open, which Schedule::command() needs to start a separate artisan.
Schedule::call(fn () => Artisan::call('restaurant:backup'))
    ->name('restaurant:backup')->dailyAt('03:00')->timezone(config('restaurant.timezone'));

Artisan::command('restaurant:demo-reset', function (): int {
    if (! config('restaurant.demo')) {
        $this->error('Only runs when RESTAURANT_DEMO=true.');

        return 1;
    }

    $this->call('migrate:fresh', ['--force' => true]);
    $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
    $this->info('Demo data reset.');

    return 0;
})->purpose('Wipe and reseed the public demo (RESTAURANT_DEMO=true only)');

Schedule::call(fn () => Artisan::call('restaurant:demo-reset'))
    ->name('restaurant:demo-reset')->dailyAt('03:30')->timezone(config('restaurant.timezone'))
    ->when(fn () => (bool) config('restaurant.demo'));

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
