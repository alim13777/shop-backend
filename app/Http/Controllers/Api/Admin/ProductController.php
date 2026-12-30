<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    /** بیشترین تعداد عکسِ بیشتر برای هر محصول (جدا از عکس اصلی). */
    private const MAX_EXTRA_IMAGES = 8;

    public function index()
    {
        return Product::with(['category', 'images'])->latest('id')->get();
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['name']);
        $data['image'] = $request->hasFile('image') ? $this->storeFile($request->file('image')) : null;

        $product = Product::create($data);
        $this->storeExtraImages($request, $product);

        return response()->json($product->load(['category', 'images']), 201);
    }

    public function update(Request $request, Product $product)
    {
        $data = $this->validated($request, $product);

        if ($request->hasFile('image')) {
            $this->deleteFile($product->image);
            $data['image'] = $this->storeFile($request->file('image'));
        }

        $product->update($data);
        $this->storeExtraImages($request, $product);

        return $product->load(['category', 'images']);
    }

    public function destroy(Product $product)
    {
        $this->deleteFile($product->image);
        $product->images->each(fn (ProductImage $image) => $this->deleteFile($image->path));
        $product->delete();

        return response()->noContent();
    }

    /** حذف یکی از عکس‌های بیشتر محصول. */
    public function destroyImage(ProductImage $image)
    {
        $this->deleteFile($image->path);
        $image->delete();

        return response()->noContent();
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $room = self::MAX_EXTRA_IMAGES - ($product ? $product->images()->count() : 0);

        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'integer', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'max:2048'],
            'images' => ['nullable', 'array', 'max:'.max(0, $room)],
            'images.*' => ['image', 'max:2048'],
        ], [
            // uploaded: خود PHP فایل را نپذیرفته (معمولاً چون از upload_max_filesize بزرگ‌تر است).
            'image.uploaded' => 'تصویر بارگذاری نشد؛ حجم آن باید کمتر از ۲ مگابایت باشد.',
            'image.max' => 'حجم تصویر باید کمتر از ۲ مگابایت باشد.',
            'image.image' => 'فایل انتخاب‌شده باید تصویر باشد (jpg، png یا webp).',
            'images.max' => 'هر محصول حداکثر '.self::MAX_EXTRA_IMAGES.' عکس بیشتر می‌تواند داشته باشد.',
            'images.*.uploaded' => 'یکی از عکس‌ها بارگذاری نشد؛ حجم هر عکس باید کمتر از ۲ مگابایت باشد.',
            'images.*.max' => 'حجم هر عکس باید کمتر از ۲ مگابایت باشد.',
            'images.*.image' => 'همه‌ی فایل‌های انتخاب‌شده باید تصویر باشند (jpg، png یا webp).',
        ]);

        unset($data['image'], $data['images']);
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

    private function storeExtraImages(Request $request, Product $product): void
    {
        foreach ($request->file('images', []) as $file) {
            $product->images()->create(['path' => $this->storeFile($file)]);
        }
    }

    private function storeFile(UploadedFile $file): string
    {
        $name = Str::uuid().'.'.$file->extension();
        $file->move(public_path('uploads/products'), $name);

        return 'uploads/products/'.$name;
    }

    private function deleteFile(?string $path): void
    {
        // عکس‌های نمونه (commons-…) در مخزن کد هستند و با حذف محصول پاک نمی‌شوند.
        if ($path && str_starts_with($path, 'uploads/products/') && ! str_starts_with(basename($path), 'commons-')) {
            File::delete(public_path($path));
        }
    }
}
