<?php

namespace Database\Seeders;

use App\Models\ApplicationFormField;
use App\Models\Role;
use App\Support\DefaultForm;
use Illuminate\Database\Seeder;

/**
 * Reference data only. MU Dorm starts as an empty system: no students, rooms,
 * applications, meals, requests or announcements are seeded. The administrator
 * account is created separately with `php artisan mudorm:create-admin`.
 *
 * Safe to run more than once.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Role::query()->updateOrCreate(['slug' => Role::ADMIN], ['name' => 'Administrator']);
        Role::query()->updateOrCreate(['slug' => Role::STUDENT], ['name' => 'Student']);

        // The standard housing application form, which the office can then edit.
        if (ApplicationFormField::query()->doesntExist()) {
            foreach (DefaultForm::fields() as $field) {
                ApplicationFormField::create($field);
            }
        }
    }
}
