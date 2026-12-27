<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Support\Str;
use RuntimeException;

class MetaCatalogController extends Controller
{
    public function __invoke()
    {
        $file = fopen('php://temp', 'w+b');
        try {
            $this->write($file, ['id', 'title', 'description', 'availability', 'condition', 'price', 'sale_price', 'link', 'image_link', 'additional_image_link', 'brand', 'product_type', 'item_group_id', 'color', 'size', 'gender', 'custom_label_0', 'custom_label_1']);

            foreach (Product::query()->where('status', 'published')->with([
                'category:id,name', 'brand:id,name', 'media:id,product_id,path,position,is_primary',
                'variants' => fn ($query) => $query->where('is_enabled', true)
                    ->select('id', 'product_id', 'sku', 'regular_price', 'sale_price', 'stock', 'image', 'images')->orderBy('id'),
                'variants.optionValues.option',
            ])->lazyById(200) as $product) {
                $row = $this->row($product);
                if ($row !== null) $this->write($file, $row);
            }
            rewind($file);
        } catch (\Throwable $error) {
            fclose($file);
            throw $error;
        }

        return response()->stream(function () use ($file) {
            try {
                fpassthru($file);
            } finally {
                fclose($file);
            }
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    private function row(Product $product): ?array
    {
        $variant = $product->product_type === 'variant'
            ? $product->variants->sortBy(fn ($item) => $item->price())->firstWhere('stock', '>', 0)
                ?? $product->variants->sortBy(fn ($item) => $item->price())->first()
            : null;
        $offer = $variant ?? $product;
        $stock = $product->product_type === 'variant' ? ($variant?->stock ?? 0) : $product->stock;
        $images = collect([$variant?->image])
            ->merge($variant?->images ?? [])
            ->merge($product->media->sortByDesc('is_primary')->pluck('path'))
            ->merge($product->variants->flatMap(fn ($item) => [$item->image, ...($item->images ?? [])]))
            ->filter()->map(fn ($path) => $this->httpsUrl($path))->filter()->unique()->values();
        $description = $this->plain($product->description) ?: $this->plain($product->seo_description);
        if ($images->isEmpty() || $description === '') return null;

        $options = $variant?->optionValues;
        $price = (float) $offer->regular_price;
        $sale = $offer->price();
        $link = route('product.show', ['slug' => $product->slug, ...($variant ? ['sku' => $variant->sku] : [])]);
        return [
            (string) $product->id, Str::limit($product->name, 200, ''), $description,
            $stock > 0 ? 'in stock' : 'out of stock', 'new', $this->money($price),
            $sale < $price ? $this->money($sale) : '',
            $this->httpsUrl($link), $images->first(), $images->slice(1, 20)->implode(','),
            $product->brand?->name ?? '', $product->category?->name ?? '', '',
            $options?->firstWhere('option.slug', 'colour')?->value ?? $product->color ?? '',
            $options?->firstWhere('option.slug', 'size')?->value ?? $product->size ?? '',
            '', $product->meta_featured ? 'featured_ads' : '', $product->category?->slug ?? '',
        ];
    }

    private function plain(?string $value): string
    {
        $value = preg_replace('/<(?:br\b[^>]*|\/(?:p|div|li))>/i', "\n", $value ?? '');
        return Str::limit(trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 9999, '');
    }

    private function httpsUrl(string $path): ?string
    {
        $url = preg_match('~^https?://~i', $path) ? $path : secure_asset(ltrim($path, '/'));
        $url = preg_replace('~^http://~i', 'https://', $url);
        return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '').' PKR';
    }

    private function write($file, array $row): void
    {
        if (fputcsv($file, $row, ',', '"', '') === false) {
            throw new RuntimeException('Unable to write Meta catalog CSV.');
        }
    }
}
