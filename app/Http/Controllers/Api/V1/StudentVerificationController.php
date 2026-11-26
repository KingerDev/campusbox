<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Mail\AppCode;
use App\Models\User;
use App\Services\Student\Accounts;
use App\Services\Student\LoginCodes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Overenie, že používateľ je vysokoškolák: preukaz ISIC alebo univerzitný e‑mail. */
class StudentVerificationController extends Controller
{
    public function __construct(private Accounts $accounts, private LoginCodes $codes) {}

    /**
     * ISIC: zatiaľ kontrolujeme tvar čísla a to, že ho nepoužíva iný účet.
     * Overenie platnosti v databáze ISIC (CKM SYTS) pribudne po dohode s vydavateľom.
     */
    public function isic(Request $request): UserResource
    {
        $number = Str::upper(preg_replace('/\s+/', '', (string) $request->input('number')));
        $request->merge(['number' => $number]);
        $request->validate(['number' => ['required', 'regex:/^[A-Z]?\d{12}[A-Z]?$/']], ['number.*' => 'Skontroluj číslo ISIC, má 12 číslic.']);

        $user = $request->user();
        if (User::where('isic_number', $number)->where('id', '!=', $user->id)->exists()) {
            throw ValidationException::withMessages(['number' => 'Tento preukaz je už použitý pri inom účte.']);
        }

        $this->accounts->markVerified($user, 'isic', ['isic_number' => $number]);

        return new UserResource($user);
    }

    public function email(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:255']], ['email.*' => 'Použi e‑mail od svojej univerzity.']);
        $email = Str::lower($data['email']);
        $user = $request->user();

        if (! Accounts::universityFor($email)) {
            throw ValidationException::withMessages(['email' => 'Použi e‑mail od svojej univerzity, napr. meno@student.umb.sk.']);
        }
        if (User::where('university_email', $email)->where('id', '!=', $user->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'Tento univerzitný e‑mail je už použitý pri inom účte.']);
        }

        [$code, $token] = $this->codes->issue('student', $email, $user);
        Mail::to($email)->send(new AppCode('student', $code, $token));

        return response()->json(['data' => ['sent' => true] + (app()->environment('local') ? ['debug_code' => $code] : [])], 202);
    }

    public function verifyEmail(Request $request): UserResource
    {
        $data = $request->validate([
            'token' => ['required_without:code', 'string', 'max:100'],
            'email' => ['required_with:code', 'string', 'email', 'max:255'],
            'code' => ['required_without:token', 'string', 'max:12'],
        ]);
        $user = $request->user();

        $record = isset($data['token'])
            ? $this->codes->redeemToken('student', $data['token'], $user)
            : $this->codes->redeemCode('student', $data['email'], $data['code'], $user);

        // Kód musí patriť prihlásenému účtu – cudzím odkazom sa overiť nedá (a ani ho tým nespotrebuje).
        if (! $record) {
            throw ValidationException::withMessages(['code' => 'Kód alebo odkaz neplatí alebo už vypršal. Pošli si nový.']);
        }

        $this->accounts->markVerified($user, 'mail', [
            'university_email' => $record->email,
            'university' => Accounts::universityFor($record->email),
        ]);

        return new UserResource($user);
    }
}
