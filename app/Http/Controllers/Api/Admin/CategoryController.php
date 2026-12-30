<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function store(Request $request)
    {
        return response()->json(Category::create($this->validated($request)), 201);
    }

    public function update(Request $request, Category $category)
    {
        $category->update($this->validated($request, $category));

        return $category;
    }

    public function destroy(Category $category)
    {
        abort_if($category->products()->exists(), 422, 'این دسته محصول دارد و قابل حذف نیست.');

        $category->delete();

        return response()->noContent();
    }

    private function validated(Request $request, ?Category $category = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required', 'string', 'max:255', 'regex:/^[a-z0-9-]+$/',
                Rule::unique('categories', 'slug')->ignore($category?->id),
            ],
        ], [
            'slug.unique' => 'این نامک قبلاً برای دسته‌ی دیگری استفاده شده است.',
            'slug.regex' => 'نامک فقط می‌تواند حروف کوچک انگلیسی، عدد و خط تیره داشته باشد.',
        ]);
    }
}
