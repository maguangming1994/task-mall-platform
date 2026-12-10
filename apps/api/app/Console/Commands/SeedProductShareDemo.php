<?php

namespace App\Console\Commands;

use App\Modules\Community\Models\CommunityPost;
use App\Modules\Community\Models\CommunityPostVersion;
use App\Modules\Store\Models\StoreProduct;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SeedProductShareDemo extends Command
{
    protected $signature = 'demo:share-product {--off-shelf}';
    protected $description = '造 2 条社区帖子：一条挂在售商品，一条挂后下架；--off-shelf 把第二条商品下架';

    public function handle(): int
    {
        $productOnSale = StoreProduct::query()->where('status', StoreProduct::STATUS_ON_SALE)->first();
        $productOffShelf = StoreProduct::query()->where('status', StoreProduct::STATUS_ON_SALE)->skip(1)->first();
        if (! $productOnSale) {
            $this->error('没有在售商品，先造 StoreProduct');
            return self::FAILURE;
        }
        if (! $productOffShelf) {
            $productOffShelf = $productOnSale;
        }

        $author = \App\Models\User::query()->where('status', 'active')->first();
        if (! $author) {
            $this->error('没有活跃用户');
            return self::FAILURE;
        }

        $this->postWithSnapshot($author, $productOnSale, '在售好物推荐：这个杯子保温效果真的很棒');
        $this->postWithSnapshot($author, $productOffShelf, '曾经卖过这个笔袋，真的很可爱（已下架快照测试）');

        if ($this->option('off-shelf')) {
            $productOffShelf->update(['status' => StoreProduct::STATUS_OFF_SHELF]);
            $this->info("已将商品 {$productOffShelf->public_id} 下架");
        }

        return self::SUCCESS;
    }

    private function postWithSnapshot($author, StoreProduct $product, string $content): CommunityPost
    {
        $price = $product->original_price_amount ?: 1290;
        $coverUrl = $product->cover_url;
        $store = $product->store()->first();

        return DB::transaction(function () use ($author, $product, $price, $coverUrl, $content, $store) {
            $post = CommunityPost::query()->create([
                'user_id' => $author->id,
                'campus_id' => null,
                'circle_id' => null,
                'visibility' => 'public',
                'category_code' => 'experience',
                'title' => mb_substr($content, 0, 32),
                'content' => $content,
                'status' => 'published',
                'published_at' => now(),
                'idempotency_key_hash' => hash('sha256', 'demo-'.uniqid('', true)),
                'store_product_id' => $product->id,
                'product_name' => $product->name,
                'product_cover_url' => $coverUrl,
                'product_price_amount' => $price,
                'product_store_id' => $store?->id,
                'product_store_name' => $store?->name,
            ]);
            $this->info("帖子 {$post->id} 挂商品 {$product->public_id} (status={$product->status}) price=$price");
            return $post;
        });
    }
}
