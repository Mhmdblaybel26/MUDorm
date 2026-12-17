<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Students are written to at their personal address (for example name@gmail.com),
 * not at a university address. The e-mail question of the published housing
 * application form gets the new wording, unless the office already reworded it.
 */
return new class extends Migration
{
    private const OLD = [
        'label_en' => 'University e-mail',
        'label_ar' => 'البريد الجامعي',
        'hint_en' => 'Your university ID followed by @{domain}.',
        'hint_ar' => 'رقمك الجامعي متبوعًا بـ ‎@{domain}.',
        'placeholder_en' => '24110457@{domain}',
        'placeholder_ar' => '24110457@{domain}',
    ];

    private const NEW = [
        'label_en' => 'Personal e-mail',
        'label_ar' => 'البريد الإلكتروني الشخصي',
        'hint_en' => 'Your own address, for example your Gmail. The dorm office sends its answer and your sign-in details there.',
        'hint_ar' => 'عنوانك الخاص، مثل بريدك على Gmail. يرسل إليه مكتب السكن ردّه وبيانات الدخول.',
        'placeholder_en' => 'name@gmail.com',
        'placeholder_ar' => 'name@gmail.com',
    ];

    public function up(): void
    {
        DB::table('application_form_fields')->where('key', 'email')->where('label_en', self::OLD['label_en'])
            ->update(self::NEW + ['updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('application_form_fields')->where('key', 'email')->where('label_en', self::NEW['label_en'])
            ->update(self::OLD + ['updated_at' => now()]);
    }
};
