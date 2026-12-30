<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    private const MESSAGES = [
        'phone.regex' => 'شماره موبایل باید ۱۱ رقم باشد و با ۰۹ شروع شود.',
        'phone.unique' => 'این شماره موبایل قبلاً ثبت شده است.',
        'password.min' => 'رمز عبور باید دست‌کم ۸ نویسه باشد.',
    ];

    public function index()
    {
        return User::withCount('orders')
            // جمع خرید فقط از سفارش‌هایی که پولشان دریافت شده.
            ->withSum(['orders as spent' => fn ($q) => $q->whereIn('status', ['paid', 'processing', 'shipped', 'delivered'])], 'total')
            ->latest('id')
            ->get()
            ->map(fn (User $user) => $this->present($user));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, null);

        $user = new User(['name' => $data['name'], 'phone' => $data['phone'], 'password' => $data['password']]);
        $user->is_admin = $data['is_admin'];
        $user->save();

        return response()->json($this->present($user), 201);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);

        // مدیر نمی‌تواند دسترسی مدیریت خودش را بردارد، تا فروشگاه بی‌مدیر نماند.
        if ($user->is($request->user()) && ! $data['is_admin']) {
            abort(422, 'نمی‌توانید دسترسی مدیریت خودتان را بردارید.');
        }

        $user->fill(['name' => $data['name'], 'phone' => $data['phone']]);
        $user->is_admin = $data['is_admin'];

        if (! empty($data['password'])) {
            $user->password = $data['password'];
            $user->tokens()->delete(); // با رمز تازه، ورودهای قبلی باطل می‌شوند
        }
        $user->save();

        return $this->present($user->loadCount('orders'));
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->is($request->user())) {
            abort(422, 'نمی‌توانید حساب خودتان را حذف کنید.');
        }
        // سفارش‌ها سابقه‌ی فروش‌اند و نباید با حذف کاربر از بین بروند.
        if ($user->orders()->exists()) {
            abort(422, 'این کاربر سفارش ثبت‌شده دارد و قابل حذف نیست.');
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->noContent();
    }

    private function validated(Request $request, ?User $user): array
    {
        // همان یک‌دست‌سازی صفحه‌ی ورود: رقم فارسی/عربی، فاصله و پیش‌شماره‌ی ‎+98
        if (is_string($request->input('phone'))) {
            $phone = strtr($request->input('phone'), [
                '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
                '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            ]);
            $phone = preg_replace('/[\s\-()]/', '', $phone);
            $phone = preg_replace('/^(\+98|0098|98)(?=9\d{9}$)/', '0', $phone);
            $request->merge(['phone' => $phone]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^09\d{9}$/', Rule::unique('users', 'phone')->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', 'string', Password::min(8)],
            'is_admin' => ['nullable', 'boolean'],
        ], self::MESSAGES);

        $data['is_admin'] = $request->boolean('is_admin');

        return $data;
    }

    private function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'is_admin' => (bool) $user->is_admin,
            'orders_count' => (int) ($user->orders_count ?? 0),
            'spent' => (int) ($user->spent ?? 0),
            'created_at' => $user->created_at,
        ];
    }
}
