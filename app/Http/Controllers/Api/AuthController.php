<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const PHONE_RULE = 'regex:/^09\d{9}$/';

    private const PHONE_MESSAGES = [
        'phone.regex' => 'شماره موبایل باید ۱۱ رقم باشد و با ۰۹ شروع شود.',
        'phone.unique' => 'این شماره موبایل قبلاً ثبت شده است.',
    ];

    public function register(Request $request)
    {
        $this->normalizePhone($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', self::PHONE_RULE, 'unique:users,phone'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], self::PHONE_MESSAGES);

        $user = User::create($data);

        return response()->json([
            'user' => $user,
            'token' => $user->createToken('web')->plainTextToken,
        ], 201);
    }

    public function login(Request $request)
    {
        $this->normalizePhone($request);

        $data = $request->validate([
            'phone' => ['required', 'string', self::PHONE_RULE],
            'password' => ['required', 'string'],
        ], self::PHONE_MESSAGES);

        $user = User::where('phone', $data['phone'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'phone' => ['شماره موبایل یا رمز عبور اشتباه است.'],
            ]);
        }

        return response()->json([
            'user' => $user,
            'token' => $user->createToken('web')->plainTextToken,
        ]);
    }

    public function me(Request $request)
    {
        return $request->user();
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    /**
     * شماره را یک‌دست می‌کند تا یک نفر با چند شکلِ نوشتن دو حساب نسازد:
     * رقم فارسی و عربی به لاتین، حذف فاصله و خط تیره، و ‎+98 / 0098 / 98 به صفر.
     */
    private function normalizePhone(Request $request): void
    {
        $phone = $request->input('phone');

        if (! is_string($phone)) {
            return;
        }

        $phone = strtr($phone, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        $phone = preg_replace('/[\s\-()]+/u', '', $phone);
        $phone = preg_replace('/^(\+98|0098|98)(?=9\d{9}$)/', '0', $phone);

        if (preg_match('/^9\d{9}$/', $phone)) {
            $phone = '0'.$phone;
        }

        $request->merge(['phone' => $phone]);
    }
}
