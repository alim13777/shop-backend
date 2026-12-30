<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Province;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * مدیریت استان‌ها و شهرستان‌ها.
 * آدرس‌ها و سفارش‌ها نام استان و شهرستان را به‌صورت متن نگه می‌دارند،
 * پس تغییر نام یا حذف در این‌جا آدرس‌ها و سفارش‌های قبلی را عوض نمی‌کند.
 */
class LocationController extends Controller
{
    private const MESSAGES = ['name.unique' => 'این نام قبلاً ثبت شده است.'];

    public function index()
    {
        return Province::with(['cities' => fn ($q) => $q->orderBy('name')])->orderBy('name')->get();
    }

    public function storeProvince(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:provinces,name'],
        ], self::MESSAGES);

        return response()->json(Province::create($data)->load('cities'), 201);
    }

    public function updateProvince(Request $request, Province $province)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('provinces', 'name')->ignore($province->id)],
        ], self::MESSAGES);

        $province->update($data);

        return $province->load('cities');
    }

    public function destroyProvince(Province $province)
    {
        $province->delete(); // شهرستان‌هایش هم با آن حذف می‌شوند

        return response()->noContent();
    }

    public function storeCity(Request $request, Province $province)
    {
        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('cities', 'name')->where('province_id', $province->id),
            ],
        ], self::MESSAGES);

        return response()->json($province->cities()->create($data), 201);
    }

    public function updateCity(Request $request, City $city)
    {
        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('cities', 'name')->where('province_id', $city->province_id)->ignore($city->id),
            ],
        ], self::MESSAGES);

        $city->update($data);

        return $city;
    }

    public function destroyCity(City $city)
    {
        $city->delete();

        return response()->noContent();
    }
}
