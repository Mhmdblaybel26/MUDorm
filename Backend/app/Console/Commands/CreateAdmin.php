<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Support\Passwords;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Installation step: creates THE administrator account (there is only one, and
 * the API has no way to create another). Run it once on the server:
 *
 *   php artisan mudorm:create-admin                  generates a strong password
 *   php artisan mudorm:create-admin --username=admin --password="..."
 *
 * The administrator must complete the first-login setup (full name, personal
 * username, new password) before the console opens; after that these initial
 * credentials no longer work.
 *
 * --reset gives the existing administrator new initial credentials and asks for
 * the first-login setup again (for a forgotten password). It needs server access,
 * which is what makes it safe.
 */
class CreateAdmin extends Command
{
    protected $signature = 'mudorm:create-admin
        {--username=admin : Initial username}
        {--password= : Initial password (leave empty to generate one)}
        {--reset : Give the existing administrator new initial credentials}';

    protected $description = 'Create the MU Dorm administrator account (installation), or reset its credentials';

    public function handle(): int
    {
        $username = Str::lower(trim((string) $this->option('username')));
        $password = (string) ($this->option('password') ?: $this->generate());
        $generated = ! $this->option('password');

        $check = Validator::make(['username' => $username, 'password' => $password], [
            'username' => ['required', 'min:3', 'max:30', 'regex:/^[a-z][a-z0-9._-]*$/'],
            'password' => ['required', Passwords::rule()],
        ]);
        if ($check->fails()) {
            foreach ($check->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $roleId = Role::idOf(Role::ADMIN);
        if (! $roleId) {
            $this->error('The roles are missing. Run "php artisan migrate --seed" first.');

            return self::FAILURE;
        }
        $existing = User::query()->admins()->first();

        if ($existing && ! $this->option('reset')) {
            $this->error('An administrator account already exists. Use --reset to give it new initial credentials.');

            return self::FAILURE;
        }
        if (User::query()->where('username', $username)->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->exists()) {
            $this->error("The username \"$username\" is already taken.");

            return self::FAILURE;
        }

        $values = [
            'role_id' => $roleId, 'username' => $username, 'password' => $password,
            'must_change_password' => true, 'setup_completed_at' => null, 'status' => 'active',
        ];
        if ($existing) {
            $existing->forceFill($values)->save();
            $existing->tokens()->delete();
            $this->info('The administrator has new initial credentials and must complete the first-login setup again.');
        } else {
            User::create($values + ['name' => 'Administrator', 'email' => null]);
            $this->info('The administrator account was created.');
        }

        $this->newLine();
        $this->line("  Username: <comment>$username</comment>");
        $this->line('  Password: <comment>'.($generated ? $password : '(the one you gave)').'</comment>');
        $this->newLine();
        $this->line('Give these to the administrator. At the first sign-in they must choose a full name,');
        $this->line('a personal username and a new password; these initial credentials then stop working.');

        return self::SUCCESS;
    }

    /** 16 characters that always meet the password rules. */
    private function generate(): string
    {
        $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789', '@#%&*+=?!'];
        $chars = array_map(fn ($set) => $set[random_int(0, strlen($set) - 1)], $sets);
        $all = implode('', $sets);
        while (count($chars) < 16) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        shuffle($chars);

        return implode('', $chars);
    }
}
