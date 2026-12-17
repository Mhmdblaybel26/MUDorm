<?php

namespace App\Services;

use App\Models\ApplicationFormField;
use App\Models\HousingApplication;
use App\Support\ApiError;
use App\Support\FormErrors;
use App\Support\Term;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A housing application sent from the public homepage, checked against the form
 * the office currently publishes (the same rules as the form in main.js):
 * required answers, Latin or Arabic letters where the field asks for them,
 * e-mail and phone formats, the 8-digit university ID, a reason of at least 30
 * characters and an age from 16 to 60. The e-mail is the applicant's personal
 * address (for example name@gmail.com): the office's answer and, once accepted,
 * the sign-in details are sent there.
 *
 * Standard answers go to their own columns; the office's own questions go to
 * `extra` with a copy of the question, so they stay readable later.
 */
class ApplicationIntake
{
    public function submit(array $input): HousingApplication
    {
        $fields = ApplicationFormField::ordered();
        $values = [];
        foreach ($fields as $field) {
            $raw = $input[$field->key] ?? null;
            $values[$field->key] = $field->type === 'checkbox' ? filter_var($raw, FILTER_VALIDATE_BOOL) : trim((string) $raw);
        }

        $errors = $this->check($fields, $values);
        if ($errors) {
            throw new FormErrors($errors);
        }

        [$year, $semester] = array_pad(explode('|', (string) $values['term']), 2, '');
        if (! in_array($semester, Term::SEMESTERS, true) || ! $this->offered((int) $year, $semester)) {
            throw new FormErrors(['term' => 'err.required']);
        }

        $email = strtolower($values['email']);
        $open = HousingApplication::query()->where('status', 'pending')
            ->where(fn ($q) => $q->where('email', $email)->orWhere('university_id', $values['university_id']))->first();
        if ($open) {
            throw ApiError::make('applyDuplicate', ['ref' => $open->ref], 'An application with this e-mail or university ID is already waiting for a decision.');
        }

        $record = ['status' => 'pending', 'submitted_at' => now(), 'extra' => [], 'academic_year' => (int) $year, 'semester' => $semester];
        $columns = (new HousingApplication)->getFillable();
        foreach ($fields as $field) {
            $key = $field->key;
            if ($key === 'consent' || $key === 'term') {
                continue;
            }
            $value = $values[$key];
            if (! $field->builtin) {
                $record['extra'][] = [
                    'key' => $key, 'type' => $field->type, 'label_en' => $field->label_en, 'label_ar' => $field->label_ar,
                    'options' => $field->options, 'value' => $value,
                ];
            } elseif (in_array($key, $columns, true)) {
                $record[$key] = $value === '' ? null : match ($key) {
                    'year' => (int) $value,
                    'email' => strtolower($value),
                    default => $value,
                };
            }
        }
        $record['full_name'] = trim($values['first_name_en'].' '.$values['last_name_en']);
        $record['full_name_ar'] = trim($values['first_name_ar'].' '.$values['last_name_ar']);

        $application = DB::transaction(fn () => HousingApplication::create($record));
        $application->refresh();
        Activity::log('application_submitted', ['name' => ['en' => $application->full_name, 'ar' => $application->full_name_ar]]);
        Mailer::send($application->email, 'application_received', [
            'name' => ['en' => $application->full_name, 'ar' => $application->full_name_ar], 'ref' => $application->ref,
        ]);

        return $application;
    }

    /** The semesters an applicant can choose: the current one and the next two. */
    private function offered(int $year, string $semester): bool
    {
        $term = Term::current();
        for ($i = 0; $i < 3; $i++) {
            if ($term['year'] === $year && $term['semester'] === $semester) {
                return true;
            }
            $term = match ($term['semester']) {
                'fall' => ['year' => $term['year'], 'semester' => 'spring'],
                'spring' => ['year' => $term['year'], 'semester' => 'summer'],
                default => ['year' => $term['year'] + 1, 'semester' => 'fall'],
            };
        }

        return false;
    }

    /** field key => frontend translation key, for every answer that is not acceptable. */
    private function check($fields, array $v): array
    {
        $e = [];
        foreach ($fields as $f) {
            $value = $v[$f->key];
            if ($value === '' || $value === false || $value === null) {
                if ($f->required) {
                    $e[$f->key] = $f->key === 'consent' ? 'apply.errConsent' : ($f->type === 'checkbox' ? 'apply.errTick' : 'err.required');
                }

                continue;
            }
            if ($f->type === 'checkbox') {
                continue;
            }
            if (mb_strlen((string) $value) > ($f->type === 'textarea' ? 800 : 120)) {
                $e[$f->key] = 'err.tooLong';
            } elseif ($f->lang === 'en' && ! preg_match("/^[A-Za-z][A-Za-z' .-]*$/", $value)) {
                $e[$f->key] = 'apply.errLatin';
            } elseif ($f->lang === 'ar' && (! preg_match('/\p{Arabic}/u', $value) || preg_match('/[A-Za-z]/', $value))) {
                $e[$f->key] = 'apply.errArabic';
            } elseif ($f->type === 'email' && ! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $e[$f->key] = 'err.email';
            } elseif ($f->type === 'tel' && ! preg_match('/^\+?[0-9][0-9\s-]{6,18}$/', $value)) {
                $e[$f->key] = 'err.phone';
            } elseif ($f->type === 'number' && ! is_numeric($value)) {
                $e[$f->key] = 'apply.errNumber';
            } elseif ($f->type === 'date' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $e[$f->key] = 'apply.errDate';
            } elseif (in_array($f->type, ['select', 'radio'], true) && $f->options && ! collect($f->options)->pluck('value')->contains($value)) {
                $e[$f->key] = 'err.required';
            }
        }

        // Rules of the standard fields.
        if (! isset($e['university_id']) && $v['university_id'] !== '' && ! preg_match('/^\d{8}$/', $v['university_id'])) {
            $e['university_id'] = 'err.uniId';
        }
        if (! isset($e['reason']) && ($v['reason'] ?? '') !== '' && mb_strlen($v['reason']) < 30) {
            $e['reason'] = 'apply.errReasonShort';
        }
        if (! isset($e['major']) && $v['major'] !== '' && ! array_key_exists($v['major'], config('dorm.majors'))) {
            $e['major'] = 'err.required';
        }
        if (! isset($e['year']) && $v['year'] !== '' && ! in_array((int) $v['year'], [1, 2, 3, 4, 5], true)) {
            $e['year'] = 'err.required';
        }
        if (! isset($e['room_type']) && $v['room_type'] !== '' && ! array_key_exists($v['room_type'], config('dorm.room_types'))) {
            $e['room_type'] = 'err.required';
        }
        if (! isset($e['gender']) && $v['gender'] !== '' && ! in_array($v['gender'], ['male', 'female'], true)) {
            $e['gender'] = 'err.required';
        }
        if (! isset($e['date_of_birth']) && ($v['date_of_birth'] ?? '') !== '') {
            try {
                $age = CarbonImmutable::parse($v['date_of_birth'])->age;
                if ($age < 16 || $age > 60) {
                    $e['date_of_birth'] = 'apply.errAge';
                }
            } catch (\Throwable) {
                $e['date_of_birth'] = 'apply.errDate';
            }
        }

        return $e;
    }
}
