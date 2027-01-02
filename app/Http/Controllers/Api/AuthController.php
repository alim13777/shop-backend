<?php

namespace App\\Http\\Controllers\\Api;

use App\\Http\\Controllers\\Controller;
use App\\Models\\User;
use App\\Services\\MelipayamakSms;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Cache;
use Illuminate\\Support\\Facades\\Hash;
use Illuminate\\Validation\\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $request->merge(['phone' => $this->normalizePhone($request->input('phone'))]);
        $data = $request->validate([
            'phone' => ['required', 'regex:/^09\\d{9}$/'],
            'password' => ['required', 'string'],
        ], ['phone.regex' => 'شماره موبایل باید ۱۱ رقم باشد و با ۰۹ شروع شود.']);

        $user = User::where('phone', $data['phone'])->first();
        if (! $user || ! $user->password || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['phone' => ['شماره موبایل یا رمز عبور اشتباه است.']]);
        }

        return $this->authenticatedResponse($user);
    }

    public function sendOtp(Request $request, MelipayamakSms $sms)
    {
        $request->merge(['phone' => $this->normalizePhone($request->input('phone'))]);
        $data = $request->validate([
            'phone' => ['required', 'regex:/^09\\d{9}$/'],
            'purpose' => ['required', 'in:login,register,reset_password'],
            'name' => ['required_if:purpose,register', 'nullable', 'string', 'max:255'],
            'password' => ['required_if:purpose,register', 'nullable', 'string', 'min:8', 'max:128'],
        ], ['phone.regex' => 'شماره موبایل باید ۱۱ رقم باشد و با ۰۹ شروع شود.']);

        $user = User::where('phone', $data['phone'])->first();
        if ($data['purpose'] === 'register' && $user) {
            throw ValidationException::withMessages(['phone' => ['این شماره موبایل قبلاً ثبت شده است.']]);
        }
        if (in_array($data['purpose'], ['login', 'reset_password'], true) && ! $user) {
            throw ValidationException::withMessages(['phone' => ['حسابی با این شماره موبایل پیدا نشد.']]);
        }

        $key = 'auth-otp:'.$data['phone'];
        if (! Cache::add($key.':cooldown', true, now()->addSeconds(60))) {
            throw ValidationException::withMessages(['phone' => ['لطفاً قبل از درخواست کد جدید ۶۰ ثانیه صبر کنید.']]);
        }

        $code = (string) random_int(100000, 999999);
        Cache::put($key, [
            'hash' => Hash::make($code),
            'purpose' => $data['purpose'],
            'name' => $data['name'] ?? null,
            'password_hash' => isset($data['password']) ? Hash::make($data['password']) : null,
            'attempts' => 0,
        ], now()->addMinutes(5));

        try {
            $sms->sendOtp($data['phone'], $code);
        } catch (\\Throwable $e) {
            Cache::forget($key);
            Cache::forget($key.':cooldown');
            report($e);
            abort(503, 'ارسال پیامک انجام نشد. تنظیمات پنل پیامکی را بررسی کنید و دوباره تلاش کنید.');
        }

        return response()->json(['message' => 'کد تأیید ارسال شد.', 'expires_in' => 300, 'resend_after' => 60]);
    }

    public function verifyOtp(Request $request)
    {
        $request->merge(['code' => $this->normalizeDigits($request->input('code'))]);
        $request->merge(['phone' => $this->normalizePhone($request->input('phone'))]);
        $data = $request->validate([
            'phone' => ['required', 'regex:/^09\\d{9}$/'],
            'code' => ['required', 'digits:6'],
            'purpose' => ['required', 'in:login,register,reset_password'],
            'password' => ['required_if:purpose,reset_password', 'nullable', 'string', 'min:8', 'max:128'],
        ]);

        $key = 'auth-otp:'.$data['phone'];
        $otp = Cache::get($key);
        if (! $otp || $otp['purpose'] !== $data['purpose']) {
            throw ValidationException::withMessages(['code' => ['کد تأیید منقضی شده است. دوباره درخواست کد بدهید.']]);
        }
        if ($otp['attempts'] >= 5) {
            Cache::forget($key);
            throw ValidationException::withMessages(['code' => ['تعداد تلاش‌های ناموفق بیش از حد مجاز است.']]);
        }
        if (! Hash::check($data['code'], $otp['hash'])) {
            $otp['attempts']++;
            Cache::put($key, $otp, now()->addMinutes(5));
            throw ValidationException::withMessages(['code' => ['کد تأیید صحیح نیست.']]);
        }

        if ($data['purpose'] === 'register') {
            if (User::where('phone', $data['phone'])->exists()) {
                Cache::forget($key);
                throw ValidationException::withMessages(['phone' => ['این شماره موبایل قبلاً ثبت شده است.']]);
            }
            $user = User::create([
                'name' => $otp['name'],
                'phone' => $data['phone'],
                'password' => $otp['password_hash'],
            ]);
        } elseif ($data['purpose'] === 'reset_password') {
            $user = User::where('phone', $data['phone'])->first();
            if (! $user) {
                Cache::forget($key);
                throw ValidationException::withMessages(['phone' => ['حساب کاربری پیدا نشد.']]);
            }
            $user->password = Hash::make($data['password']);
            $user->save();
        } else {
            $user = User::where('phone', $data['phone'])->first();
            if (! $user) {
                Cache::forget($key);
                throw ValidationException::withMessages(['phone' => ['حساب کاربری پیدا نشد.']]);
            }
        }

        Cache::forget($key);
        Cache::forget($key.':cooldown');
        return $this->authenticatedResponse($user);
    }

    private function authenticatedResponse(User $user)
    {
        return response()->json([
            'user' => $user,
            'token' => $user->createToken('web')->plainTextToken,
        ]);
    }

    public function me(Request $request) { return $request->user(); }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->noContent();
    }

    private function normalizePhone(mixed $phone): ?string
    {
        if (! is_string($phone)) return null;
        $phone = strtr($phone, [
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        ]);
        $phone = preg_replace('/[\\s\\-()]+/u', '', $phone);
        $phone = preg_replace('/^(\\+98|0098|98)(?=9\\d{9}$)/', '0', $phone);
        if (preg_match('/^9\\d{9}$/', $phone)) $phone = '0'.$phone;
        return $phone;
    }

    private function normalizeDigits(mixed $value): mixed
    {
        return is_string($value) ? strtr($value, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']) : $value;
    }
}
