<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    public function index()
    {
        return Product::with('category')->latest('id')->get();
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['name']);
        $data['image'] = $this->storeImage($request);

        return response()->json(Product::create($data)->load('category'), 201);
    }

    public function update(Request $request, Product $product)
    {
        $data = $this->validated($request);

        if ($image = $this->storeImage($request)) {
            $this->deleteImage($product);
            $data['image'] = $image;
        }

        $product->update($data);

        return $product->load('category');
    }

    public function destroy(Product $product)
    {
        $this->deleteImage($product);
        $product->delete();

        return response()->noContent();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'integer', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'max:2048'],
        ], [
            // uploaded: خود PHP فایل را نپذیرفته (معمولاً چون از upload_max_filesize بزرگ‌تر است).
            'image.uploaded' => 'تصویر بارگذاری نشد؛ حجم آن باید کمتر از ۲ مگابایت باشد.',
            'image.max' => 'حجم تصویر باید کمتر از ۲ مگابایت باشد.',
            'image.image' => 'فایل انتخاب‌شده باید تصویر باشد (jpg، png یا webp).',
        ]);

        unset($data['image']);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }

    private function uniqueSlug(string $name): string
    {
        // Str::slug حروف فارسی را حذف می‌کند، پس اسلاگ را خودمان می‌سازیم.
        $base = trim(preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower($name)), '-') ?: 'product';
        $slug = $base;

        while (Product::where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }

        return $slug;
    }

    private function storeImage(Request $request): ?string
    {
        if (! $request->hasFile('image')) {
            return null;
        }

        $file = $request->file('image');
        $name = Str::uuid().'.'.$file->extension();
        $file->move(public_path('uploads/products'), $name);

        return 'uploads/products/'.$name;
    }

    private function deleteImage(Product $product): void
    {
        if ($product->image && str_starts_with($product->image, 'uploads/products/')) {
            File::delete(public_path($product->image));
        }
    }
}
