<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\Province;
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
        return Province::with(['cities' => fn ($q) => $q->orderBy('name')])
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Province $p) => [$p->name => $p->cities->pluck('name')]);
    }

    private function validated(Request $request): array
    {
        $province = is_string($request->input('province'))
            ? Province::where('name', $request->input('province'))->first()
            : null;

        return $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'recipient' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'province' => ['required', 'string', Rule::exists('provinces', 'name')],
            // شهرستان باید متعلق به همان استان انتخاب‌شده باشد.
            'city' => ['required', 'string', Rule::exists('cities', 'name')->where('province_id', $province?->id ?? 0)],
            'address' => ['required', 'string', 'max:1000'],
            'postal_code' => ['required', 'string', 'max:20'],
        ], [
            'province.exists' => 'استان را از فهرست انتخاب کنید.',
            'city.exists' => 'شهرستان را از فهرست همان استان انتخاب کنید.',
        ]);
    }
}
