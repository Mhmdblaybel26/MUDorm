<?php

namespace App\Services;

use App\Models\HousingApplication;
use App\Models\IssuedPassword;
use App\Models\MedicalProfile;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Support\ApiError;
use Illuminate\Support\Facades\DB;

/**
 * Student accounts. Students cannot sign up: only the administrator creates an
 * account, by hand on the Students page or from an accepted housing application.
 * The username is the university ID; the e-mail is the student's personal
 * address (for example name@gmail.com), the one given in the housing
 * application. Two accounts never share an address.
 * The first password is temporary; the student must replace it at the first
 * sign-in. A welcome e-mail with the sign-in details goes to the student.
 */
class AccountService
{
    /** The personal address in the form it is stored (trimmed, lower case). */
    public static function normalEmail(?string $email): string
    {
        return mb_strtolower(trim((string) $email));
    }

    /**
     * A temporary password such as "Mu@48213kx" (it meets the password rules).
     * Never a repeat: its digest is checked against every one issued before.
     */
    public function tempPassword(): string
    {
        $letters = 'abcdefghjkmnpqrstuvwxyz';
        do {
            $password = 'Mu@'.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT)
                .$letters[random_int(0, 22)].$letters[random_int(0, 22)];
            $digest = hash('sha256', $password);
        } while (IssuedPassword::query()->where('digest', $digest)->exists());
        IssuedPassword::create(['digest' => $digest, 'created_at' => now()]);

        return $password;
    }

    /**
     * Creates a student account.
     * data: university_id, email (personal address), name, name_ar?, gender, major, year,
     * phone?, and optionally password (otherwise a temporary one is generated) and the
     * medical profile fields.
     * Returns ['student' => Student, 'password' => string].
     */
    public function create(array $data, ?HousingApplication $application = null): array
    {
        $universityId = $data['university_id'];
        if (User::withTrashed()->where('username', $universityId)->exists() || Student::withTrashed()->where('university_id', $universityId)->exists()) {
            throw ApiError::make('studentExists', ['id' => $universityId], 'A student account with this university ID already exists.', 'university_id');
        }
        $email = self::normalEmail($data['email'] ?? null);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ApiError::make('emailMissing', [], 'The student needs a valid personal e-mail address.', 'email');
        }
        if (User::withTrashed()->where('email', $email)->exists()) {
            throw ApiError::make('emailTaken', ['email' => $email], 'Another account already uses this e-mail address.', 'email');
        }
        $password = $data['password'] ?? $this->tempPassword();

        $student = DB::transaction(function () use ($data, $universityId, $email, $password, $application) {
            $user = User::create([
                'role_id' => Role::idOf(Role::STUDENT),
                'username' => $universityId,
                'name' => $data['name'],
                'name_ar' => $data['name_ar'] ?? null,
                'email' => $email,
                'password' => $password,
                // Whoever picked the first password, the student replaces it at the first sign-in.
                'must_change_password' => true,
                'temp_password' => $password,
                'status' => 'active',
            ]);
            $student = Student::create([
                'user_id' => $user->id,
                'university_id' => $universityId,
                'gender' => $data['gender'],
                'major' => $data['major'],
                'year' => (int) $data['year'],
                'phone' => $data['phone'] ?? null,
                'announcements_seen_at' => now(),
            ]);

            $relation = in_array($data['emergency_relation'] ?? null, config('dorm.relations'), true) ? $data['emergency_relation'] : 'guardian';
            MedicalProfile::create([
                'student_id' => $student->id,
                'blood_type' => ($data['blood_type'] ?? '') === 'unknown' ? '' : (string) ($data['blood_type'] ?? ''),
                'allergies' => (string) ($data['allergies'] ?? ''),
                'conditions' => (string) ($data['conditions'] ?? ''),
                'medications' => (string) ($data['medications'] ?? ''),
                'emergency_name' => (string) ($data['emergency_name'] ?? ''),
                'emergency_relation' => $relation,
                'emergency_phone' => (string) ($data['emergency_phone'] ?? ''),
            ]);
            $application?->update(['student_id' => $student->id]);

            return $student;
        });

        Activity::log('account_created', ['name' => Formatting::names($student)]);
        // The welcome e-mail with the sign-in details goes to the student's personal address.
        // For an accepted application it also tells the acceptance and the meeting at the dorm office.
        $params = ['name' => Formatting::names($student), 'username' => $universityId, 'password' => $password];
        if ($application && $application->meeting_date) {
            Mailer::send($email, 'application_welcome', $params + [
                'ref' => $application->ref, 'note' => (string) $application->decision_note,
            ] + Formatting::meeting($application), $student->user_id);
        } else {
            Mailer::send($email, 'welcome', $params, $student->user_id);
        }

        return ['student' => $student->fresh(), 'password' => $password];
    }

    /** The account of an accepted applicant, with the health profile taken from the application. */
    public function createFromApplication(HousingApplication $app): array
    {
        if ($app->status !== 'accepted') {
            throw ApiError::make('appNotAccepted', [], 'Only accepted applications can become accounts.');
        }
        if ($app->student_id) {
            throw ApiError::make('studentExists', ['id' => $app->university_id], 'This application already has an account.');
        }

        return $this->create([
            'university_id' => $app->university_id,
            'email' => $app->email,
            'name' => $app->full_name,
            'name_ar' => $app->full_name_ar,
            'gender' => $app->gender,
            'major' => $app->major,
            'year' => $app->year,
            'phone' => $app->phone,
            'blood_type' => $app->blood_type,
            'allergies' => $app->medical_notes && strcasecmp($app->medical_notes, 'none') !== 0 ? mb_substr($app->medical_notes, 0, 255) : '',
            'emergency_name' => $app->guardian_name,
            'emergency_relation' => $app->guardian_relation,
            'emergency_phone' => $app->guardian_phone,
        ], $app);
    }

    /** Gives the student a new temporary password, to be changed at the next sign-in. */
    public function resetPassword(Student $student): string
    {
        $password = $this->tempPassword();
        $student->user->forceFill([
            'password' => $password, 'temp_password' => $password, 'must_change_password' => true,
        ])->save();
        // Signed-in devices must sign in again with the new password.
        $student->user->tokens()->delete();
        Activity::log('password_reset', ['name' => Formatting::names($student)]);
        Mailer::send($student->user->email, 'password_reset', [
            'name' => Formatting::names($student), 'username' => $student->university_id, 'password' => $password,
        ], $student->user_id);

        return $password;
    }
}
