<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Models\Student;
use App\Services\AccountService;
use App\Services\Activity;
use App\Services\Formatting;
use App\Services\Mailer;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * E-mail sent on purpose by the dorm office (administrator), at once, so the
 * console can say whether it went out:
 *
 *   POST /api/mail/test                  a test e-mail, to check the Gmail settings
 *   POST /api/students/{student}/email   a message written to one student, sent to
 *                                        the personal address the student gave
 *
 * Every attempt is recorded in email_logs (Settings → E-mail). A failure answers
 * 502 with a code: mailAuth (Gmail refused the address or App Password),
 * mailOffline (Gmail could not be reached) or mailFailed.
 */
class MailController extends Controller
{
    public function test(Request $request): JsonResponse
    {
        $request->merge(['to' => AccountService::normalEmail($request->input('to'))]);
        $data = $request->validate(['to' => ['required', 'string', 'max:120', 'email:rfc,strict']]);
        $admin = $request->user();

        return $this->result(Mailer::deliver($data['to'], 'test', ['name' => ['en' => $admin->name, 'ar' => $admin->name_ar ?: $admin->name]], $admin->id));
    }

    public function toStudent(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'min:3', 'max:150'],
            'message' => ['required', 'string', 'min:3', 'max:5000'],
        ]);
        $email = $student->user?->email;
        if (! $email) {
            throw ApiError::make('emailMissing', [], 'This student has no e-mail address. Add one with Edit.');
        }

        $log = Mailer::message($email, $data['subject'], $data['message'], Formatting::names($student), $student->user_id);
        if ($log->status !== 'failed') {
            Activity::log('email_sent', ['name' => Formatting::names($student)]);
        }

        return $this->result($log);
    }

    private function result(EmailLog $log): JsonResponse
    {
        if ($log->status === 'failed') {
            throw new ApiError(Mailer::failureCode($log->error), ['to' => $log->to], 'The e-mail could not be sent: '.$log->error, 502);
        }

        return response()->json([
            'message' => $log->status === 'logged' ? 'E-mail written to the log (sending is not set up).' : 'E-mail sent.',
            'data' => ['to' => $log->to, 'status' => $log->status, 'mailer' => config('mail.default')],
        ]);
    }
}
