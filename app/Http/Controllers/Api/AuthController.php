<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmailChangeOtp;
use App\Models\EmailOtp;
use App\Models\PhoneChangeOtp;
use App\Models\PhoneOtp;
use App\Models\User;
use App\Models\UserAppRegistration;
use App\Services\ContactChangeOtpService;
use App\Services\EmailOtpService;
use App\Services\OtpService;
use App\Services\ProfilePayload;
use App\Services\WhatsAppNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        try {
            $phone = User::normalizePhone((string) $request->input('phone', ''));
            $request->merge(['phone' => $phone]);

            $validator = Validator::make($request->all(), [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'unique:users,email'],
                'phone' => ['required', 'string', 'unique:users,phone'],
                'password' => ['required', 'string', 'min:8', 'confirmed'],
                'app_code' => ['required', 'in:trolia,cukon,dmove,boncengin'],
            ], [
                'name.required' => 'Nama wajib diisi',
                'name.string' => 'Nama harus berupa teks',
                'name.max' => 'Nama maksimal 255 karakter',
                'email.required' => 'Email wajib diisi',
                'email.email' => 'Format email tidak valid',
                'email.unique' => 'Email sudah terdaftar, silakan login',
                'phone.required' => 'Nomor HP wajib diisi',
                'phone.string' => 'Nomor HP harus berupa teks',
                'phone.unique' => 'Nomor HP sudah terdaftar, silakan login',
                'password.required' => 'Password wajib diisi',
                'password.string' => 'Password harus berupa teks',
                'password.min' => 'Password minimal 8 karakter',
                'password.confirmed' => 'Konfirmasi password tidak cocok',
                'app_code.required' => 'Aplikasi wajib dipilih',
                'app_code.in' => 'Aplikasi tidak valid',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first(),
                ], 422);
            }

            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $phone,
                'password' => $request->password,
                'avatar' => null,
            ]);

            $user->userAppRegistrations()->create([
                'app_code' => $request->app_code,
                'first_registered_at' => now(),
            ]);

            $token = $user->createToken($request->app_code)->plainTextToken;

            return response()->json([
                'success' => true,
                'message' => 'Registrasi berhasil',
                'data' => array_merge(ProfilePayload::from($user), [
                    'token' => $token,
                ]),
            ], 201);
        } catch (\Throwable $e) {
            Log::error('Auth register error: ' . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server',
            ], 500);
        }
    }

    public function login(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'email_or_phone' => ['required', 'string'],
                'password' => ['required', 'string'],
                'app_code' => ['required', 'in:trolia,cukon,dmove,boncengin'],
            ], [
                'email_or_phone.required' => 'Email/No HP wajib diisi',
                'email_or_phone.string' => 'Email/No HP harus berupa teks',
                'password.required' => 'Password wajib diisi',
                'password.string' => 'Password harus berupa teks',
                'app_code.required' => 'Aplikasi wajib dipilih',
                'app_code.in' => 'Aplikasi tidak valid',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first(),
                ], 422);
            }

            $phone = User::normalizePhone($request->email_or_phone);

            $user = User::where('email', $request->email_or_phone)
                ->orWhere('phone', $phone)
                ->first();

            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Email atau nomor HP belum terdaftar',
                ], 404);
            }

            if (! Hash::check($request->password, $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Kata sandi yang Anda masukkan salah',
                ], 401);
            }

            $isNewToThisApp = ! $user->userAppRegistrations()
                ->where('app_code', $request->app_code)
                ->exists();

            if ($isNewToThisApp) {
                $user->userAppRegistrations()->create([
                    'app_code' => $request->app_code,
                    'first_registered_at' => now(),
                ]);
            }

            $token = $user->createToken($request->app_code)->plainTextToken;

            return response()->json([
                'success' => true,
                'message' => 'Login berhasil',
                'data' => array_merge(ProfilePayload::from($user), [
                    'token' => $token,
                    'is_new_to_this_app' => $isNewToThisApp,
                ]),
            ]);
        } catch (\Throwable $e) {
            Log::error('Auth login error: ' . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server',
            ], 500);
        }
    }

    public function registerExisting(Request $request)
    {
        try {
            $phone = User::normalizePhone((string) $request->input('phone', ''));
            $request->merge(['phone' => $phone]);

            $validator = Validator::make($request->all(), [
                'name' => ['required', 'string'],
                'email' => ['required', 'email'],
                'phone' => ['required', 'string'],
                'password_hash' => ['required', 'string'],
                'app_code' => ['required', 'in:trolia,cukon,dmove,boncengin'],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first(),
                ], 422);
            }

            $result = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $phone) {
                $user = User::where('email', $request->email)
                    ->orWhere('phone', $phone)
                    ->first();

                if ($user) {
                    $user->userAppRegistrations()->firstOrCreate([
                        'app_code' => $request->app_code,
                    ], [
                        'first_registered_at' => now(),
                    ]);

                    return [
                        'status' => 200,
                        'message' => 'User sudah ada, registrasi app diperbarui',
                        'user_uuid' => $user->uuid,
                    ];
                }

                $user = User::create([
                    'name' => $request->name,
                    'email' => $request->email,
                    'phone' => $phone,
                    'password' => $request->password_hash,
                ]);

                $user->userAppRegistrations()->create([
                    'app_code' => $request->app_code,
                    'first_registered_at' => now(),
                ]);

                return [
                    'status' => 201,
                    'message' => 'User berhasil di-backfill',
                    'user_uuid' => $user->uuid,
                ];
            });

            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'data' => [
                    'user_uuid' => $result['user_uuid'],
                ],
            ], $result['status']);
        } catch (\Throwable $e) {
            Log::error('Auth register existing error: ' . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->except('password_hash'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server',
            ], 500);
        }
    }

    public function updateProfileInternal(Request $request)
    {
        try {
            $genderRule = ['sometimes', 'nullable', 'string', Rule::in([
                'male',
                'female',
                'Laki-laki',
                'Perempuan',
                'laki-laki',
                'perempuan',
            ])];
            $maritalStatusRule = ['sometimes', 'nullable', 'string', Rule::in([
                'single',
                'married',
                'divorced',
                'Belum menikah',
                'Belum Menikah',
                'Sudah Menikah',
                'Sudah menikah',
                'sudah menikah',
                'belum menikah',
                'Cerai',
                'belum_menikah',
                'sudah_menikah',
                'cerai',
            ])];

            $validator = Validator::make($request->all(), [
                'user_uuid' => ['required', 'string', 'exists:users,uuid'],
                'name' => ['sometimes', 'required', 'string', 'max:255'],
                'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($request->user_uuid, 'uuid')],
                'phone' => ['sometimes', 'required', 'string', 'max:50'],
                'tanggal_lahir' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
                'date_of_birth' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
                'jenis_kelamin' => $genderRule,
                'gender' => $genderRule,
                'status_pernikahan' => $maritalStatusRule,
                'marital_status' => $maritalStatusRule,
                'only_if_empty' => ['sometimes', 'boolean'],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first(),
                ], 422);
            }

            $validated = $validator->validated();
            $user = User::where('uuid', $validated['user_uuid'])->firstOrFail();
            $onlyIfEmpty = (bool) ($validated['only_if_empty'] ?? false);

            $updates = [];
            foreach ([
                'name' => ['name'],
                'tanggal_lahir' => ['date_of_birth', 'tanggal_lahir'],
                'jenis_kelamin' => ['gender', 'jenis_kelamin'],
                'status_pernikahan' => ['marital_status', 'status_pernikahan'],
            ] as $field => $inputNames) {
                $inputName = null;
                foreach ($inputNames as $name) {
                    if (array_key_exists($name, $validated)) {
                        $inputName = $name;
                        break;
                    }
                }

                if ($inputName === null) {
                    continue;
                }

                if ($onlyIfEmpty && ! blank($user->{$field})) {
                    continue;
                }

                $updates[$inputName] = $validated[$inputName];
            }

            if (array_key_exists('email', $validated) && filled($validated['email'])) {
                $user->email = $validated['email'];
            }
            if (array_key_exists('phone', $validated) && filled($validated['phone'])) {
                $user->phone = User::normalizePhone((string) $validated['phone']);
            }

            $user->fill($updates);
            $user->save();
            $user->refresh();

            return response()->json([
                'success' => true,
                'message' => 'Profil berhasil diperbarui',
                'data' => ProfilePayload::from($user),
            ]);
        } catch (\Throwable $e) {
            Log::error('Auth update profile internal error: ' . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server',
            ], 500);
        }
    }

    public function updatePasswordInternal(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'user_uuid' => ['required', 'string', 'exists:users,uuid'],
                'password' => ['required', 'string', 'min:6'],
            ], [
                'user_uuid.required' => 'User UUID wajib diisi',
                'user_uuid.exists' => 'User tidak ditemukan',
                'password.required' => 'Password baru wajib diisi',
                'password.min' => 'Password minimal 6 karakter',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first(),
                ], 422);
            }

            $user = User::where('uuid', $request->user_uuid)->firstOrFail();
            $user->password = Hash::make($request->password);
            $user->save();
            $user->tokens()->delete();

            return response()->json([
                'success' => true,
                'message' => 'Password berhasil diperbarui di Hub Auth.',
            ]);
        } catch (\Throwable $e) {
            Log::error('updatePasswordInternal error: ' . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->except(['password']),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui password di Hub Auth.',
            ], 500);
        }
    }

    public function updateAvatarInternal(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'user_uuid' => ['required', 'string', 'exists:users,uuid'],
                'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
                'only_if_empty' => ['sometimes', 'boolean'],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first(),
                ], 422);
            }

            $validated = $validator->validated();
            $user = User::where('uuid', $validated['user_uuid'])->firstOrFail();

            if (! (($validated['only_if_empty'] ?? false) && ! blank($user->avatar))) {
                $newAvatarPath = $request->file('photo')->store('avatars', 'public');

                if (! $newAvatarPath) {
                    throw new \RuntimeException('Avatar file could not be stored');
                }

                $oldAvatar = $user->avatar;
                $user->avatar = $newAvatarPath;
                $user->save();

                if ($oldAvatar && ! preg_match('~^https?://~i', $oldAvatar)) {
                    Storage::disk('public')->delete($oldAvatar);
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Foto profil berhasil diperbarui',
                'data' => ProfilePayload::from($user),
            ]);
        } catch (\Throwable $e) {
            Log::error('Auth update avatar internal error: ' . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->except('photo'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server',
            ], 500);
        }
    }

    public function updateEmailInternal(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'identifier' => ['required', 'string'],
                'password' => ['required', 'string'],
                'new_email' => ['required', 'email'],
                'app_code' => ['required', 'in:trolia,cukon,dmove,boncengin'],
            ], [
                'identifier.required' => 'Identifier wajib diisi',
                'identifier.string' => 'Identifier harus berupa teks',
                'password.required' => 'Password wajib diisi',
                'password.string' => 'Password harus berupa teks',
                'new_email.required' => 'Email baru wajib diisi',
                'new_email.email' => 'Format email baru tidak valid',
                'app_code.required' => 'Aplikasi wajib dipilih',
                'app_code.in' => 'Aplikasi tidak valid',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first(),
                ], 422);
            }

            $identifier = trim((string) $request->input('identifier', ''));
            $newEmail = trim((string) $request->input('new_email', ''));
            $phone = User::normalizePhone($identifier);

            $user = User::where('email', $identifier)
                ->orWhere('phone', $phone)
                ->first();

            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User tidak ditemukan',
                ], 404);
            }

            if (! Hash::check((string) $request->input('password', ''), $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Password salah',
                ], 401);
            }

            $existingUser = User::where('email', $newEmail)
                ->whereKeyNot($user->getKey())
                ->first();

            if ($existingUser) {
                return response()->json([
                    'success' => false,
                    'message' => 'Email sudah digunakan oleh akun lain',
                ], 422);
            }

            $result = DB::transaction(function () use ($user, $newEmail) {
                $user->email = $newEmail;
                $user->save();
                $user->tokens()->delete();

                return $user;
            });

            return response()->json([
                'success' => true,
                'data' => [
                    'user_uuid' => $result->uuid,
                    'email' => $result->email,
                ],
                'message' => 'Email berhasil diubah',
            ]);
        } catch (\Throwable $e) {
            Log::error('Auth update email internal error: ' . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->except('password'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server',
            ], 500);
        }
    }

    public function requestEmailChangeInternal(Request $request, ContactChangeOtpService $contactChangeOtpService)
    {
        try {
            if ($response = $this->rateLimit($request, 'new_email', 'contact-change')) {
                return $response;
            }

            $validator = Validator::make($request->all(), [
                'identifier' => ['required_without:user_uuid', 'nullable', 'string'],
                'user_uuid' => ['sometimes', 'nullable', 'string'],
                'password' => ['required', 'string'],
                'new_email' => ['required', 'email'],
            ], [
                'identifier.required' => 'Identifier wajib diisi',
                'identifier.string' => 'Identifier harus berupa teks',
                'password.required' => 'Password wajib diisi',
                'password.string' => 'Password harus berupa teks',
                'new_email.required' => 'Email baru wajib diisi',
                'new_email.email' => 'Format email baru tidak valid',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first(),
                ], 422);
            }

            $identifier = trim((string) $request->input('identifier', ''));
            $newEmail = trim((string) $request->input('new_email', ''));

            if ($request->filled('user_uuid')) {
                $user = User::where('uuid', $request->input('user_uuid'))->first();
            } else {
                $phone = User::normalizePhone($identifier);
                $user = User::where('email', $identifier)
                    ->orWhere('phone', $phone)
                    ->first();
            }

            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User tidak ditemukan',
                ], 404);
            }

            if (! Hash::check((string) $request->input('password', ''), $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Password salah',
                ], 401);
            }

            $existingUser = User::where('email', $newEmail)
                ->whereKeyNot($user->getKey())
                ->first();

            if ($existingUser) {
                return response()->json([
                    'success' => false,
                    'message' => 'Email sudah digunakan oleh akun lain',
                ], 422);
            }

            $otp = $contactChangeOtpService->generateEmailChangeOtp($user->uuid, $newEmail);

            Mail::send('emails.otp-verification', [
                'otp' => $otp,
                'title' => 'Verifikasi Perubahan Email',
                'purpose' => 'mengubah alamat email',
            ], function ($message) use ($newEmail, $otp) {
                $message->to($newEmail)
                    ->subject('[Pastelindo ID] Kode Verifikasi Perubahan Alamat Email');
            });

            return response()->json([
                'success' => true,
                'message' => 'Kode OTP telah dikirim ke email baru',
            ]);
        } catch (\Throwable $e) {
            Log::error('Auth request email change internal error: ' . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->except('password'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server',
            ], 500);
        }
    }

    public function confirmEmailChangeInternal(Request $request, ContactChangeOtpService $contactChangeOtpService)
    {
        try {
            $validator = Validator::make($request->all(), [
                'identifier' => ['required_without:user_uuid', 'nullable', 'string'],
                'user_uuid' => ['sometimes', 'nullable', 'string'],
                'new_email' => ['required', 'email'],
                'otp' => ['required', 'string', 'size:6'],
            ], [
                'identifier.required' => 'Identifier wajib diisi',
                'identifier.string' => 'Identifier harus berupa teks',
                'new_email.required' => 'Email baru wajib diisi',
                'new_email.email' => 'Format email baru tidak valid',
                'otp.required' => 'OTP wajib diisi',
                'otp.string' => 'OTP harus berupa teks',
                'otp.size' => 'OTP harus 6 digit',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first(),
                ], 422);
            }

            $identifier = trim((string) $request->input('identifier', ''));
            $newEmail = trim((string) $request->input('new_email', ''));

            if ($request->filled('user_uuid')) {
                $user = User::where('uuid', $request->input('user_uuid'))->first();
            } else {
                $phone = User::normalizePhone($identifier);
                $user = User::where('email', $identifier)
                    ->orWhere('phone', $phone)
                    ->first();
            }

            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User tidak ditemukan',
                ], 404);
            }

            $isValid = $contactChangeOtpService->verifyEmailChangeOtp($user->uuid, $newEmail, (string) $request->input('otp'));
            if (! $isValid) {
                return response()->json([
                    'success' => false,
                    'message' => 'OTP email berubah tidak valid atau sudah kedaluwarsa',
                ], 400);
            }

            $existingUser = User::where('email', $newEmail)
                ->whereKeyNot($user->getKey())
                ->first();

            if ($existingUser) {
                return response()->json([
                    'success' => false,
                    'message' => 'Email sudah digunakan oleh akun lain',
                ], 422);
            }

            $user->email = $newEmail;
            $user->save();
            $user->tokens()->delete();

            return response()->json([
                'success' => true,
                'message' => 'Email berhasil diubah',
                'data' => [
                    'user_uuid' => $user->uuid,
                    'email' => $user->email,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Auth confirm email change internal error: ' . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server',
            ], 500);
        }
    }

    public function requestPhoneChange(
        Request $request,
        ContactChangeOtpService $contactChangeOtpService,
        WhatsAppNotifier $whatsAppNotifier
    ) {
        $newPhone = User::normalizePhone((string) $request->input('new_phone', ''));
        $request->merge(['new_phone' => $newPhone]);

        if ($response = $this->rateLimit($request, 'new_phone', 'contact-change')) {
            return $response;
        }

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'exists:users,email'],
            'current_password' => ['required', 'string'],
            'new_phone' => ['required', 'string', 'regex:/^[0-9]{10,15}$/'],
        ], [
            'email.required' => 'Email wajib diisi',
            'email.email' => 'Format email tidak valid',
            'email.exists' => 'User tidak ditemukan',
            'current_password.required' => 'Password saat ini wajib diisi',
            'new_phone.required' => 'Nomor HP baru wajib diisi',
            'new_phone.regex' => 'Format nomor HP baru tidak valid',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $validated = $validator->validated();
        $user = User::where('email', $validated['email'])->first();

        if (! Hash::check($validated['current_password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Password saat ini salah',
            ], 401);
        }

        if ($validated['new_phone'] === $user->phone) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor HP baru sama dengan nomor saat ini',
            ], 422);
        }

        if (User::where('phone', $validated['new_phone'])->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor HP sudah digunakan oleh akun lain',
            ], 422);
        }

        try {
            $otp = $contactChangeOtpService->generatePhoneChangeOtp($user->uuid, $validated['new_phone']);
            $whatsAppNotifier->sendOtp($validated['new_phone'], $otp, 'phone-change');

            return response()->json([
                'success' => true,
                'message' => 'Kode OTP telah dikirim ke nomor HP baru',
            ]);
        } catch (\Throwable $e) {
            Log::error('Auth request phone change error: ' . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->except(['current_password', 'otp']),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server',
            ], 500);
        }
    }

    public function confirmPhoneChange(Request $request, ContactChangeOtpService $contactChangeOtpService)
    {
        $request->merge([
            'new_phone' => User::normalizePhone((string) $request->input('new_phone', '')),
        ]);

        if ($response = $this->rateLimit($request, 'email', 'phone-change-confirm')) {
            return $response;
        }

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'exists:users,email'],
            'new_phone' => ['required', 'string', 'regex:/^[0-9]{10,15}$/'],
            'otp' => ['required', 'digits:6'],
        ], [
            'email.required' => 'Email wajib diisi',
            'email.email' => 'Format email tidak valid',
            'email.exists' => 'User tidak ditemukan',
            'new_phone.required' => 'Nomor HP baru wajib diisi',
            'new_phone.regex' => 'Format nomor HP baru tidak valid',
            'otp.required' => 'OTP wajib diisi',
            'otp.digits' => 'OTP harus terdiri dari 6 digit',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $validated = $validator->validated();
        $user = User::where('email', $validated['email'])->first();

        if (User::where('phone', $validated['new_phone'])->whereKeyNot($user->getKey())->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor HP sudah digunakan oleh akun lain',
            ], 422);
        }

        if (! $contactChangeOtpService->verifyPhoneChangeOtp(
            $user->uuid,
            $validated['new_phone'],
            $validated['otp']
        )) {
            return response()->json([
                'success' => false,
                'message' => 'OTP tidak valid atau sudah kedaluwarsa',
            ], 422);
        }

        try {
            $user->phone = $validated['new_phone'];
            $user->save();
            $user->tokens()->delete();

            return response()->json([
                'success' => true,
                'message' => 'Nomor HP berhasil diubah',
                'data' => [
                    'user_uuid' => $user->uuid,
                    'phone' => $user->phone,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Auth confirm phone change error: ' . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->except(['current_password', 'otp']),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server',
            ], 500);
        }
    }

    public function requestPhoneChangeInternal(Request $request, ContactChangeOtpService $contactChangeOtpService)
    {
        try {
            if ($response = $this->rateLimit($request, 'new_phone', 'contact-change')) {
                return $response;
            }

            $validator = Validator::make($request->all(), [
                'identifier' => ['required_without:user_uuid', 'nullable', 'string'],
                'user_uuid' => ['sometimes', 'nullable', 'string'],
                'password' => ['required', 'string'],
                'new_phone' => ['required', 'string'],
            ], [
                'identifier.required' => 'Identifier wajib diisi',
                'identifier.string' => 'Identifier harus berupa teks',
                'password.required' => 'Password wajib diisi',
                'password.string' => 'Password harus berupa teks',
                'new_phone.required' => 'Nomor HP baru wajib diisi',
                'new_phone.string' => 'Nomor HP baru harus berupa teks',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first(),
                ], 422);
            }

            $identifier = trim((string) $request->input('identifier', ''));
            $newPhone = User::normalizePhone((string) $request->input('new_phone', ''));

            if ($request->filled('user_uuid')) {
                $user = User::where('uuid', $request->input('user_uuid'))->first();
            } else {
                $phone = User::normalizePhone($identifier);
                $user = User::where('email', $identifier)
                    ->orWhere('phone', $phone)
                    ->first();
            }

            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User tidak ditemukan',
                ], 404);
            }

            if (! Hash::check((string) $request->input('password', ''), $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Password salah',
                ], 401);
            }

            $existingUser = User::where('phone', $newPhone)
                ->whereKeyNot($user->getKey())
                ->first();

            if ($existingUser) {
                return response()->json([
                    'success' => false,
                    'message' => 'Nomor HP sudah digunakan oleh akun lain',
                ], 422);
            }

            $otp = $contactChangeOtpService->generatePhoneChangeOtp($user->uuid, $newPhone);

            $notifier = app(WhatsAppNotifier::class);
            $notifier->sendOtp($newPhone, $otp, 'phone-change');

            return response()->json([
                'success' => true,
                'message' => 'Kode OTP telah dikirim ke nomor HP baru',
            ]);
        } catch (\Throwable $e) {
            Log::error('Auth request phone change internal error: ' . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->except('password'),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server',
            ], 500);
        }
    }

    public function confirmPhoneChangeInternal(Request $request, ContactChangeOtpService $contactChangeOtpService)
    {
        try {
            $validator = Validator::make($request->all(), [
                'identifier' => ['required_without:user_uuid', 'nullable', 'string'],
                'user_uuid' => ['sometimes', 'nullable', 'string'],
                'new_phone' => ['required', 'string'],
                'otp' => ['required', 'string', 'size:6'],
            ], [
                'identifier.required' => 'Identifier wajib diisi',
                'identifier.string' => 'Identifier harus berupa teks',
                'new_phone.required' => 'Nomor HP baru wajib diisi',
                'new_phone.string' => 'Nomor HP baru harus berupa teks',
                'otp.required' => 'OTP wajib diisi',
                'otp.string' => 'OTP harus berupa teks',
                'otp.size' => 'OTP harus 6 digit',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first(),
                ], 422);
            }

            $identifier = trim((string) $request->input('identifier', ''));
            $newPhone = User::normalizePhone((string) $request->input('new_phone', ''));

            if ($request->filled('user_uuid')) {
                $user = User::where('uuid', $request->input('user_uuid'))->first();
            } else {
                $phone = User::normalizePhone($identifier);
                $user = User::where('email', $identifier)
                    ->orWhere('phone', $phone)
                    ->first();
            }

            if (! $user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User tidak ditemukan',
                ], 404);
            }

            $isValid = $contactChangeOtpService->verifyPhoneChangeOtp($user->uuid, $newPhone, (string) $request->input('otp'));
            if (! $isValid) {
                return response()->json([
                    'success' => false,
                    'message' => 'OTP phone berubah tidak valid atau sudah kedaluwarsa',
                ], 400);
            }

            $existingUser = User::where('phone', $newPhone)
                ->whereKeyNot($user->getKey())
                ->first();

            if ($existingUser) {
                return response()->json([
                    'success' => false,
                    'message' => 'Nomor HP sudah digunakan oleh akun lain',
                ], 422);
            }

            $user->phone = $newPhone;
            $user->save();
            $user->tokens()->delete();

            return response()->json([
                'success' => true,
                'message' => 'Nomor HP berhasil diubah',
                'data' => [
                    'user_uuid' => $user->uuid,
                    'phone' => $user->phone,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Auth confirm phone change internal error: ' . $e->getMessage(), [
                'exception' => $e,
                'request' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server',
            ], 500);
        }
    }

    public function showInternal(string $uuid)
    {
        $user = User::where('uuid', $uuid)->first();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak ditemukan',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => ProfilePayload::from($user),
        ]);
    }

    public function me(Request $request)
    {
        try {
            $user = $request->user();

            return response()->json([
                'success' => true,
                'data' => array_merge(ProfilePayload::from($user), [
                    'email_verified_at' => $user->email_verified_at,
                    'phone_verified_at' => $user->phone_verified_at,
                ]),
            ]);
        } catch (\Throwable $e) {
            Log::error('Auth me error: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server',
            ], 500);
        }
    }

    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string'],
            'old_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8'],
        ], [
            'identifier.required' => 'Identifier wajib diisi.',
            'old_password.required' => 'Kata sandi lama wajib diisi.',
            'new_password.required' => 'Kata sandi baru wajib diisi.',
            'new_password.min' => 'Kata sandi baru minimal 8 karakter.',
        ]);

        $identifier = trim($validated['identifier']);
        $user = User::where('email', $identifier)
            ->orWhere('phone', User::normalizePhone($identifier))
            ->first();

        if (! $user || $user->isNot($request->user())) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak ditemukan.',
            ], 404);
        }

        if (! Hash::check($validated['old_password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Kata sandi lama tidak sesuai.',
            ], 400);
        }

        if (Hash::check($validated['new_password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Kata sandi baru tidak boleh sama dengan kata sandi sebelumnya.',
            ], 422);
        }

        $user->forceFill([
            'password' => bcrypt($validated['new_password']),
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'Kata sandi berhasil diperbarui.',
        ]);
    }

    public function logout(Request $request)
    {
        try {
            $request->user()->currentAccessToken()->delete();

            return response()->json([
                'success' => true,
                'message' => 'Logout berhasil',
            ]);
        } catch (\Throwable $e) {
            Log::error('Auth logout error: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server',
            ], 500);
        }
    }

    public function logoutAll(Request $request)
    {
        try {
            $request->user()->tokens()->delete();

            return response()->json([
                'success' => true,
                'message' => 'Berhasil keluar dari semua perangkat',
            ]);
        } catch (\Throwable $e) {
            Log::error('Auth logoutAll error: ' . $e->getMessage(), [
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal keluar dari semua perangkat: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function logoutAllInternal(Request $request)
    {
        $configuredSecret = (string) (
            config('services.internal_secret')
            ?: config('services.hub_auth.internal_secret')
            ?: config('app.internal_secret')
            ?: env('HUB_AUTH_INTERNAL_SECRET')
            ?: env('INTERNAL_API_SECRET', '')
        );
        $providedSecret = (string) ($request->header('X-Internal-Secret') ?: $request->input('secret', ''));

        if ($configuredSecret === '' || ! hash_equals($configuredSecret, $providedSecret)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized internal call.',
            ], 403);
        }

        $validated = $request->validate([
            'uuid' => ['required', 'uuid'],
        ]);

        $user = User::where('uuid', $validated['uuid'])->first();
        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak ditemukan',
            ], 404);
        }

        $user->tokens()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Seluruh sesi perangkat user berhasil dicabut.',
        ]);
    }

    public function createSsoTicket(Request $request)
    {
        $user = $request->user();
        $ticket = Str::random(64);
        $payload = [
            'uuid' => (string) $user->uuid,
            'email' => (string) $user->email,
            'phone' => (string) $user->phone,
            'name' => (string) $user->name,
            'created_at' => now()->timestamp,
        ];

        Cache::put('sso_ticket:' . $ticket, $payload, now()->addSeconds(120));

        return response()->json([
            'success' => true,
            'ticket' => $ticket,
            'expires_in' => 120,
            'message' => 'Tiket SSO berhasil dibuat',
        ]);
    }

    public function createSsoTicketInternal(Request $request)
    {
        $configuredSecret = (string) (
            config('services.internal_secret')
            ?: config('services.hub_auth.internal_secret')
            ?: config('app.internal_secret')
            ?: env('HUB_AUTH_INTERNAL_SECRET')
            ?: env('INTERNAL_API_SECRET', '')
        );
        $providedSecret = (string) ($request->header('X-Internal-Secret') ?: $request->input('secret', ''));

        if ($configuredSecret === '' || ! hash_equals($configuredSecret, $providedSecret)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized internal call.',
            ], 403);
        }

        $validated = $request->validate([
            'uuid' => ['required', 'uuid'],
        ]);

        $user = User::where('uuid', $validated['uuid'])->first();
        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak ditemukan',
            ], 404);
        }

        $ticket = Str::random(64);
        $payload = [
            'uuid' => (string) $user->uuid,
            'email' => (string) $user->email,
            'phone' => (string) $user->phone,
            'name' => (string) $user->name,
            'created_at' => now()->timestamp,
        ];

        Cache::put('sso_ticket:' . $ticket, $payload, now()->addSeconds(120));

        return response()->json([
            'success' => true,
            'ticket' => $ticket,
            'expires_in' => 120,
            'message' => 'Tiket SSO berhasil dibuat',
        ]);
    }

    public function validateSsoTicketInternal(Request $request)
    {
        $configuredSecret = (string) (
            config('services.internal_secret')
            ?: config('services.hub_auth.internal_secret')
            ?: config('app.internal_secret')
            ?: env('HUB_AUTH_INTERNAL_SECRET')
            ?: env('INTERNAL_API_SECRET', '')
        );
        $providedSecret = (string) ($request->header('X-Internal-Secret') ?: $request->input('secret', ''));

        if ($configuredSecret === '' || ! hash_equals($configuredSecret, $providedSecret)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized internal call.',
            ], 403);
        }

        $validated = $request->validate([
            'ticket' => ['required', 'string'],
        ]);
        $ticket = $validated['ticket'];
        $payload = Cache::pull('sso_ticket:' . $ticket);

        if (! $payload) {
            return response()->json([
                'success' => false,
                'message' => 'Tiket SSO tidak valid atau sudah kedaluwarsa.',
            ], 422);
        }

        $user = User::where('uuid', $payload['uuid'])->first();
        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'User pemilik tiket SSO tidak ditemukan.',
            ], 404);
        }

        $hubToken = $user->createToken('hub-sso-token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Tiket SSO valid.',
            'token' => $hubToken,
            'user' => [
                'uuid' => (string) $user->uuid,
                'name' => (string) $user->name,
                'email' => (string) $user->email,
                'phone' => (string) $user->phone,
                'avatar' => $user->avatar,
                'avatar_url' => $user->avatar_url,
            ],
        ]);
    }

    public function deleteAccount(Request $request)
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        $user = $request->user();

        if (! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Kata sandi yang Anda masukkan salah.',
            ], 422);
        }

        $this->purgeUserData($user);

        return response()->json([
            'success' => true,
            'message' => 'Akun Anda telah berhasil dihapus secara permanen.',
        ]);
    }

    public function deleteAccountInternal(Request $request)
    {
        $validated = $request->validate([
            'uuid' => ['required', 'string'],
            'password' => ['nullable', 'string'],
        ]);

        $user = User::where('uuid', $validated['uuid'])->first();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Pengguna tidak ditemukan di Hub Auth.',
            ], 404);
        }

        if ($request->filled('password') && ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Kata sandi yang Anda masukkan salah.',
            ], 422);
        }

        $this->purgeUserData($user);

        return response()->json([
            'success' => true,
            'message' => 'Akun berhasil dihapus dari sistem terpusat.',
        ]);
    }

    private function purgeUserData(User $user): void
    {
        $uuid = (string) $user->uuid;
        $this->cascadePurgeToEcosystem($uuid);

        if ($user->avatar && Storage::disk('public')->exists($user->avatar)) {
            Storage::disk('public')->delete($user->avatar);
        }

        if ($user->email) {
            EmailOtp::where('email', $user->email)->delete();
            EmailChangeOtp::where('user_uuid', $user->uuid)->delete();
        }

        if ($user->phone) {
            PhoneOtp::where('phone', $user->phone)->delete();
            PhoneChangeOtp::where('user_uuid', $user->uuid)->delete();
        }

        $user->tokens()->delete();
        $user->delete();
    }

    private function cascadePurgeToEcosystem(string $uuid): void
    {
        $secret = (string) (
            config('services.internal_secret')
            ?: config('services.hub_auth.internal_secret')
            ?: config('app.internal_secret')
            ?: env('HUB_AUTH_INTERNAL_SECRET')
            ?: env('INTERNAL_API_SECRET', '')
        );

        $troliaBase = rtrim(config('services.apps.trolia.url', env('TROLIA_BASE_URL', 'https://trolia.coglinetech.com')), '/');
        $cukonBase = rtrim(config('services.apps.cukon.url', env('CUKON_BASE_URL', 'https://cukon.cgn.my.id')), '/');

        $targets = [
            'trolia' => $troliaBase . '/api/internal/purge-user',
            'cukon' => $cukonBase . '/api/v1/internal/purge-user',
        ];

        foreach ($targets as $app => $url) {
            try {
                $response = Http::timeout(5)
                    ->withHeaders(['X-Internal-Secret' => $secret])
                    ->post($url, ['uuid' => $uuid]);

                if (! $response->successful()) {
                    Log::warning('Ecosystem account purge request failed.', [
                        'app' => $app,
                        'uuid' => $uuid,
                        'status' => $response->status(),
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('Ecosystem account purge request failed.', [
                    'app' => $app,
                    'uuid' => $uuid,
                    'exception' => $e,
                ]);
            }
        }
    }

    public function forgotPasswordEmail(Request $request, EmailOtpService $emailOtpService)
    {
        if ($response = $this->rateLimit($request, 'email')) {
            return $response;
        }

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email'],
        ], [
            'email.required' => 'Email wajib diisi',
            'email.email' => 'Format email tidak valid',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        if (User::where('email', $request->email)->exists()) {
            $otp = $emailOtpService->generate($request->email);

            try {
                Mail::send('emails.otp-verification', [
                    'otp' => $otp,
                    'title' => 'Verifikasi Reset Kata Sandi',
                    'purpose' => 'mereset kata sandi',
                ], function ($message) use ($request, $otp) {
                    $message->to($request->email)
                        ->subject('[Pastelindo ID] Kode Verifikasi Reset Kata Sandi Akun Anda');
                });
            } catch (\Throwable $e) {
                Log::error('Email OTP send error: ' . $e->getMessage(), [
                    'exception' => $e,
                    'email' => $request->email,
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Jika email terdaftar, kode OTP reset password telah dikirim.',
        ]);
    }

    public function resetPasswordEmail(Request $request, EmailOtpService $emailOtpService)
    {
        if ($response = $this->rateLimit($request, 'email')) {
            return $response;
        }

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email'],
            'otp' => ['required', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'email.required' => 'Email wajib diisi',
            'email.email' => 'Format email tidak valid',
            'otp.required' => 'OTP wajib diisi',
            'otp.digits' => 'OTP harus terdiri dari 6 digit.',
            'password.required' => 'Password wajib diisi',
            'password.min' => 'Password minimal 8 karakter',
            'password.confirmed' => 'Konfirmasi password tidak cocok',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        if (! $emailOtpService->verify($request->email, $request->otp)) {
            return response()->json([
                'success' => false,
                'status' => 'error',
                'message' => 'Kode OTP tidak valid atau sudah kadaluarsa',
            ], 422);
        }

        $user = User::where('email', $request->email)->first();

        if (! $user) {
            return response()->json([
                'success' => false,
                'status' => 'error',
                'message' => 'Kode OTP tidak valid atau sudah kadaluarsa',
            ], 422);
        }

        if (Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'status' => 'error',
                'message' => 'Kata sandi baru tidak boleh sama dengan kata sandi sebelumnya.',
            ], 422);
        }

        if (! $emailOtpService->verifyAndConsume($request->email, $request->otp)) {
            return response()->json([
                'success' => false,
                'status' => 'error',
                'message' => 'Kode OTP tidak valid atau sudah kadaluarsa',
            ], 422);
        }

        $user->forceFill(['password' => Hash::make($request->password)])->save();
        $user->tokens()->delete();

        return response()->json([
            'success' => true,
            'status' => 'success',
            'message' => 'Kode OTP valid',
        ], 200);
    }

    public function verifyOtpEmail(Request $request, EmailOtpService $emailOtpService)
    {
        if ($response = $this->rateLimit($request, 'email', 'email-otp-verify')) {
            return $response;
        }

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email'],
            'otp' => ['required', 'digits:6'],
        ]);

        if ($validator->fails() || ! $emailOtpService->verify((string) $request->input('email'), (string) $request->input('otp'))) {
            return response()->json([
                'success' => false,
                'status' => 'error',
                'message' => 'Kode OTP salah atau telah kadaluarsa.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'status' => 'success',
            'message' => 'Kode OTP valid.',
        ], 200);
    }

    public function forgotPasswordPhone(Request $request, OtpService $otpService)
    {
        $request->merge([
            'phone' => User::normalizePhone((string) $request->input('phone', '')),
        ]);

        if ($response = $this->rateLimit($request, 'phone')) {
            return $response;
        }

        $validator = Validator::make($request->all(), [
            'phone' => ['required', 'string'],
        ], [
            'phone.required' => 'Nomor HP wajib diisi',
            'phone.string' => 'Nomor HP harus berupa teks',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        if (User::where('phone', $request->phone)->exists()) {
            $otpService->generate($request->phone);
        }

        return response()->json([
            'success' => true,
            'message' => 'Jika nomor HP terdaftar, OTP telah dikirim melalui WhatsApp.',
        ]);
    }

    public function verifyOtp(Request $request, OtpService $otpService)
    {
        $request->merge([
            'phone' => User::normalizePhone((string) $request->input('phone', '')),
        ]);

        if ($response = $this->rateLimit($request, 'phone')) {
            return $response;
        }

        $validator = Validator::make($request->all(), [
            'phone' => ['required', 'string'],
            'otp' => ['required', 'digits:6'],
        ], [
            'phone.required' => 'Nomor HP wajib diisi',
            'otp.required' => 'OTP wajib diisi',
            'otp.digits' => 'OTP harus terdiri dari 6 digit.',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $resetToken = $otpService->verify($request->phone, $request->otp);

        if (! $resetToken) {
            return response()->json([
                'success' => false,
                'message' => 'OTP tidak valid, sudah kedaluwarsa, atau batas percobaan telah tercapai.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'OTP berhasil diverifikasi.',
            'data' => ['reset_token' => $resetToken],
        ]);
    }

    public function resetPasswordPhone(Request $request, OtpService $otpService)
    {
        $request->merge([
            'phone' => User::normalizePhone((string) $request->input('phone', '')),
        ]);

        if ($response = $this->rateLimit($request, 'phone')) {
            return $response;
        }

        $validator = Validator::make($request->all(), [
            'phone' => ['required', 'string'],
            'reset_token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'phone.required' => 'Nomor HP wajib diisi',
            'reset_token.required' => 'Token reset wajib diisi',
            'password.required' => 'Password wajib diisi',
            'password.min' => 'Password minimal 8 karakter',
            'password.confirmed' => 'Konfirmasi password tidak cocok',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $otp = $otpService->validateResetToken($request->phone, $request->reset_token);
        $user = User::where('phone', $request->phone)->first();

        if (! $otp || ! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Token reset tidak valid atau sudah kedaluwarsa.',
            ], 422);
        }

        if (Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Kata sandi baru tidak boleh sama dengan kata sandi sebelumnya.',
            ], 422);
        }

        $user->forceFill(['password' => Hash::make($request->password)])->save();
        $user->tokens()->delete();
        $otpService->invalidate($otp);

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil direset.',
        ]);
    }

    private function rateLimit(Request $request, string $field, string $prefix = 'password-reset')
    {
        $value = strtolower(trim((string) $request->input($field, '')));
        $key = $prefix . ':' . $field . ':' . $request->ip() . ':' . $value;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json([
                'success' => false,
                'message' => 'Terlalu banyak percobaan. Silakan coba lagi nanti.',
            ], 429);
        }

        RateLimiter::hit($key, 900);

        return null;
    }

    private function validationError($validator)
    {
        return response()->json([
            'success' => false,
            'message' => $validator->errors()->first(),
        ], 422);
    }
}
