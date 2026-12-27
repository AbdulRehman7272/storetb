<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Support\MetaPixel;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MetaCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_feed_tracks_product_lifecycle_and_preserves_pixel_id(): void
    {
        $product = Product::create([
            'name' => 'Lawn, "Ruby"', 'description' => '<p>Élan, cotton</p><p>Second line</p>',
            'status' => 'draft', 'regular_price' => 2000, 'sale_price' => 1500,
            'stock' => 1, 'meta_featured' => true, 'cost_price' => 900,
        ]);
        $media = $product->media()->create(['path' => 'assets/ruby.webp', 'is_primary' => true]);
        $this->assertSame([], $this->rows());

        $product->update(['status' => 'published']);
        $row = $this->rows()[0];
        $this->assertSame((string) $product->id, $row['id']);
        $this->assertSame('Lawn, "Ruby"', $row['title']);
        $this->assertSame("Élan, cotton\nSecond line", $row['description']);
        $this->assertSame('2000.00 PKR', $row['price']);
        $this->assertSame('1500.00 PKR', $row['sale_price']);
        $this->assertSame('in stock', $row['availability']);
        $this->assertSame('featured_ads', $row['custom_label_0']);
        $this->assertStringStartsWith('https://', $row['link']);
        $this->assertArrayNotHasKey('cost_price', $row);

        $order = new Order(['order_number' => 'TEST-FEED', 'grand_total' => 1500]);
        $order->setRelation('items', collect([new OrderItem(['product_id' => $product->id, 'quantity' => 1])]));
        $this->assertSame($row['id'], MetaPixel::purchaseData($order)['content_ids']->first());

        $product->update(['stock' => 0, 'sale_price' => null, 'meta_featured' => false]);
        $media->update(['path' => 'assets/ruby-new.webp']);
        $row = $this->rows()[0];
        $this->assertSame('out of stock', $row['availability']);
        $this->assertSame('', $row['sale_price']);
        $this->assertSame('', $row['custom_label_0']);
        $this->assertStringEndsWith('/assets/ruby-new.webp', $row['image_link']);

        $product->update(['status' => 'archived']);
        $this->assertSame([], $this->rows());
        $product->update(['status' => 'published', 'stock' => 2]);
        $this->assertSame('in stock', $this->rows()[0]['availability']);
        $product->delete();
        $this->assertSame([], $this->rows());
    }

    public function test_variants_use_one_product_id_and_only_enabled_offers(): void
    {
        $product = Product::create(['name' => 'Suit', 'description' => 'Cotton suit', 'status' => 'published', 'product_type' => 'variant']);
        $product->media()->create(['path' => 'assets/suit.webp']);
        $variant = $product->variants()->create(['sku' => 'SUIT-A', 'name' => 'A', 'is_enabled' => true, 'stock' => 2, 'regular_price' => 4200, 'image' => 'assets/suit-a.webp']);
        $rows = $this->rows();
        $this->assertCount(1, $rows);
        $this->assertSame((string) $product->id, $rows[0]['id']);
        $this->assertSame('4200.00 PKR', $rows[0]['price']);
        $this->assertStringContainsString('sku=SUIT-A', $rows[0]['link']);
        $this->assertStringEndsWith('/assets/suit-a.webp', $rows[0]['image_link']);
        $variant->update(['is_enabled' => false]);
        $row = $this->rows()[0];
        $this->assertSame('out of stock', $row['availability']);
        $this->assertStringNotContainsString('SUIT-A', $row['link']);
    }

    private function rows(): array
    {
        $response = $this->get('/feeds/meta-catalog.csv')->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $file = fopen('php://temp', 'w+b');
        fwrite($file, $response->streamedContent());
        rewind($file);
        $headers = fgetcsv($file, 0, ',', '"', '');
        $rows = [];
        while (($line = fgetcsv($file, 0, ',', '"', '')) !== false) {
            $rows[] = array_combine($headers, $line);
        }
        fclose($file);
        return $rows;
    }
}
