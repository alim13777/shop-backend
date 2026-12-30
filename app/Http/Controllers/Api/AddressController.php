<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Address;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AddressController extends Controller
{
    public function index(Request $request)
    {
        return $request->user()->addresses()->latest('id')->get();
    }

    public function store(Request $request)
    {
        return response()->json(
            $request->user()->addresses()->create($this->validated($request)),
            201
        );
    }

    public function update(Request $request, Address $address)
    {
        abort_unless($address->user_id === $request->user()->id, 404);

        $address->update($this->validated($request));

        return $address;
    }

    public function destroy(Request $request, Address $address)
    {
        abort_unless($address->user_id === $request->user()->id, 404);

        $address->delete();

        return response()->noContent();
    }

    /**
     * فهرست استان‌ها و شهرستان‌ها برای فرم آدرس.
     */
    public function provinces()
    {
        return config('iran.provinces');
    }

    private function validated(Request $request): array
    {
        $provinces = config('iran.provinces');
        $cities = $provinces[$request->input('province')] ?? [];

        return $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'recipient' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'province' => ['required', 'string', Rule::in(array_keys($provinces))],
            // شهرستان باید متعلق به همان استان انتخاب‌شده باشد.
            'city' => ['required', 'string', Rule::in($cities)],
            'address' => ['required', 'string', 'max:1000'],
            'postal_code' => ['required', 'string', 'max:20'],
        ], [
            'province.in' => 'استان را از فهرست انتخاب کنید.',
            'city.in' => 'شهرستان را از فهرست همان استان انتخاب کنید.',
        ]);
    }
}
