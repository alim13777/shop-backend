<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function categories()
    {
        // عکس دسته همان عکس یکی از محصولات فعالِ عکس‌دار آن دسته است.
        return Category::withCount(['products' => fn ($q) => $q->where('is_active', true)])
            ->addSelect(['image' => Product::select('image')
                ->whereColumn('category_id', 'categories.id')
                ->where('is_active', true)
                ->whereNotNull('image')
                ->orderBy('id')
                ->limit(1)])
            ->orderBy('name')
            ->get()
            ->each(function (Category $category) {
                $category->image_url = $category->image ? url($category->image) : null;
                unset($category->image);
            });
    }

    public function launchProduct()
    {
        return Product::with('category')
            ->where('is_active', true)
            ->where('is_launch_featured', true)
            ->whereNotNull('launch_at')
            ->first();
    }

    public function products(Request $request)
    {
        $query = Product::with('category')->where('is_active', true);

        if ($search = trim((string) $request->query('q'))) {
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%"));
        }

        if ($category = $request->query('category')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $category));
        }

        match ($request->query('sort')) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            default => $query->latest('id'),
        };

        return $query->paginate(12);
    }

    public function product(string $slug)
    {
        return Product::with(['category', 'images'])
            ->where('is_active', true)
            ->where('slug', $slug)
            ->firstOrFail();
    }
}
