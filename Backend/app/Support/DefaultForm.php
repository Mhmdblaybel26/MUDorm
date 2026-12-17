<?php

namespace App\Support;

/**
 * The standard housing application form (the frontend's DEFAULT_FORM).
 * Used to seed application_form_fields, by "Restore the standard form", and to
 * word the answers to a standard question the office later removed.
 *
 * system: creates the student's account; can be renamed and moved, never deleted or made optional.
 */
class DefaultForm
{
    private static function opt(string $value, string $en, string $ar): array
    {
        return ['value' => $value, 'en' => $en, 'ar' => $ar];
    }

    /** [key, section, type, required, system, label en, label ar, hint en, hint ar, extra] */
    private static function rows(): array
    {
        $o = fn (...$a) => self::opt(...$a);
        $blood = array_map(fn ($b) => $o($b, $b, $b), config('dorm.blood_types'));
        $blood[] = $o('unknown', "I don't know", 'لا أعرف');

        return [
            ['first_name_en', 'personal', 'text', true, true, 'First name (English)', 'الاسم الأول (بالإنجليزية)', 'In Latin letters, as on your university ID card.', 'بالأحرف اللاتينية، كما على بطاقتك الجامعية.', ['lang' => 'en']],
            ['first_name_ar', 'personal', 'text', true, true, 'First name (Arabic)', 'الاسم الأول (بالعربية)', 'In Arabic letters, as on your identity card.', 'بالأحرف العربية، كما على بطاقة الهوية.', ['lang' => 'ar']],
            ['father_name_en', 'personal', 'text', true, false, "Father's name (English)", 'اسم الأب (بالإنجليزية)', '', '', ['lang' => 'en']],
            ['father_name_ar', 'personal', 'text', true, false, "Father's name (Arabic)", 'اسم الأب (بالعربية)', '', '', ['lang' => 'ar']],
            ['last_name_en', 'personal', 'text', true, true, 'Family name (English)', 'الشهرة (بالإنجليزية)', '', '', ['lang' => 'en']],
            ['last_name_ar', 'personal', 'text', true, true, 'Family name (Arabic)', 'الشهرة (بالعربية)', '', '', ['lang' => 'ar']],
            ['date_of_birth', 'personal', 'date', true, false, 'Date of birth', 'تاريخ الولادة', '', ''],
            ['place_of_birth', 'personal', 'text', true, false, 'Place of birth', 'مكان الولادة', '', ''],
            ['nationality', 'personal', 'select', true, false, 'Nationality', 'الجنسية', '', '', ['options' => [
                $o('lebanese', 'Lebanese', 'لبنانية'), $o('syrian', 'Syrian', 'سورية'), $o('palestinian', 'Palestinian', 'فلسطينية'),
                $o('iraqi', 'Iraqi', 'عراقية'), $o('jordanian', 'Jordanian', 'أردنية'), $o('other', 'Other', 'أخرى'),
            ]]],
            ['gender', 'personal', 'radio', true, true, 'Gender', 'الجنس', 'Female and male students live in separate wings.', 'تسكن الطالبات والطلاب في أجنحة منفصلة.', ['options' => [
                $o('female', 'Female', 'أنثى'), $o('male', 'Male', 'ذكر'),
            ]]],
            ['mother_name_en', 'family', 'text', true, false, "Mother's full name (English)", 'اسم الأم وشهرتها (بالإنجليزية)', 'First name and maiden family name.', 'الاسم الأول وشهرة العائلة قبل الزواج.', ['lang' => 'en']],
            ['mother_name_ar', 'family', 'text', true, false, "Mother's full name (Arabic)", 'اسم الأم وشهرتها (بالعربية)', '', '', ['lang' => 'ar']],
            ['guardian_name', 'family', 'text', true, false, 'Emergency contact (parent or guardian)', 'جهة الاتصال في الطوارئ (وليّ الأمر)', 'The person the dorm office calls in an emergency.', 'الشخص الذي يتصل به مكتب السكن في حالات الطوارئ.'],
            ['guardian_relation', 'family', 'select', true, false, 'Relation to you', 'صلة القرابة', '', '', ['options' => [
                $o('father', 'Father', 'الأب'), $o('mother', 'Mother', 'الأم'), $o('brother', 'Brother', 'الأخ'), $o('sister', 'Sister', 'الأخت'),
                $o('guardian', 'Legal guardian', 'الوصيّ القانوني'), $o('other', 'Other', 'أخرى'),
            ]]],
            ['guardian_phone', 'family', 'tel', true, false, 'Emergency contact phone', 'هاتف جهة الاتصال في الطوارئ', '', '', ['placeholder' => '+961 70 123 456']],
            ['university_id', 'contact', 'text', true, true, 'University ID', 'الرقم الجامعي', '8 digits, for example 24110457. It becomes your username.', '8 أرقام، مثل 24110457، ويصبح اسم المستخدم الخاص بك.', ['ltr' => true]],
            ['email', 'contact', 'email', true, true, 'Personal e-mail', 'البريد الإلكتروني الشخصي', 'Your own address, for example your Gmail. The dorm office sends its answer and your sign-in details there.', 'عنوانك الخاص، مثل بريدك على Gmail. يرسل إليه مكتب السكن ردّه وبيانات الدخول.', ['placeholder' => 'name@gmail.com']],
            ['phone', 'contact', 'tel', true, true, 'Mobile phone', 'الهاتف الخلوي', '', '', ['placeholder' => '+961 70 123 456']],
            ['governorate', 'contact', 'select', true, false, 'Governorate', 'المحافظة', '', '', ['options' => [
                $o('beirut', 'Beirut', 'بيروت'), $o('mount_lebanon', 'Mount Lebanon', 'جبل لبنان'), $o('north', 'North', 'الشمال'), $o('akkar', 'Akkar', 'عكار'),
                $o('bekaa', 'Bekaa', 'البقاع'), $o('baalbek_hermel', 'Baalbek-Hermel', 'بعلبك الهرمل'), $o('south', 'South', 'الجنوب'), $o('nabatieh', 'Nabatieh', 'النبطية'),
                $o('abroad', 'Outside Lebanon', 'خارج لبنان'),
            ]]],
            ['home_town', 'contact', 'text', true, false, 'Home town', 'البلدة', '', '', ['placeholder_en' => 'For example Tyre, Baalbek or Hermel', 'placeholder_ar' => 'مثل صور أو بعلبك أو الهرمل']],
            ['address', 'contact', 'textarea', false, false, 'Home address', 'عنوان السكن الدائم', 'Street, building and floor.', 'الشارع والمبنى والطابق.'],
            ['major', 'studies', 'select', true, true, 'Faculty and major', 'الكلية والاختصاص', '', ''],
            ['year', 'studies', 'select', true, true, 'Year of study', 'السنة الدراسية', '', ''],
            ['term', 'housing', 'select', true, true, 'Semester you are applying for', 'الفصل الذي تتقدّم له', 'Housing is given for one semester at a time.', 'يُمنح السكن لفصل دراسي واحد في كل مرة.'],
            ['room_type', 'housing', 'radio', true, true, 'Preferred room type', 'نوع الغرفة المفضّل', '', ''],
            ['reason', 'housing', 'textarea', true, false, 'Why do you need housing?', 'لماذا تحتاج إلى السكن؟', 'At least 30 characters.', '30 حرفًا على الأقل.'],
            ['blood_type', 'health', 'select', false, false, 'Blood type', 'فصيلة الدم', '', '', ['options' => $blood]],
            ['medical_notes', 'health', 'textarea', false, false, 'Medical notes and allergies', 'ملاحظات طبية وحساسية', 'Shared only with the dorm office and the on-site doctor.', 'لا يطّلع عليها إلا مكتب السكن وطبيب السكن.'],
            ['consent', 'confirm', 'checkbox', true, true, 'I have read the rules and guidelines and agree to follow them.', 'قرأت الأنظمة والإرشادات وأوافق على الالتزام بها.', '', ''],
        ];
    }

    /** The standard fields as rows of application_form_fields, positions 1, 2, 3 ... per section. */
    public static function fields(): array
    {
        $positions = [];

        return array_map(function ($r) use (&$positions) {
            $extra = $r[9] ?? [];
            $positions[$r[1]] = ($positions[$r[1]] ?? 0) + 1;

            return [
                'key' => $r[0], 'section' => $r[1], 'type' => $r[2], 'required' => $r[3], 'system' => $r[4], 'builtin' => true,
                'label_en' => $r[5], 'label_ar' => $r[6], 'hint_en' => $r[7], 'hint_ar' => $r[8],
                'placeholder_en' => $extra['placeholder_en'] ?? $extra['placeholder'] ?? '',
                'placeholder_ar' => $extra['placeholder_ar'] ?? $extra['placeholder'] ?? '',
                'options' => $extra['options'] ?? null, 'lang' => $extra['lang'] ?? null, 'ltr' => $extra['ltr'] ?? false,
                'position' => $positions[$r[1]],
            ];
        }, self::rows());
    }

    /** The standard wording of a built-in field, for answers to a field that was later removed. */
    public static function field(string $key): ?array
    {
        return collect(self::fields())->firstWhere('key', $key);
    }
}
