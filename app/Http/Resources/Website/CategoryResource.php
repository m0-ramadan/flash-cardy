<?php


namespace App\Http\Resources\Website;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name ?? 'A/N',
            'slug'        => $this->slug,
            'description' => $this->description ?? 'A/N',
            'parent'      => $this->whenLoaded('parent', fn() => new self($this->parent)),
            // Only active sub-categories are shown on the storefront
            'children'    => self::collection($this->children->where('status_id', 1)->values()),
            // Active products in this category and all its active sub-categories
            // (lets the storefront show counts without one request per sub-category)
            'products_count' => $this->activeProductsCount(),
            'order'       => $this->order,
            'image'       => $this->image ? get_user_image($this->image) : null,
            'sub_image'    => $this->sub_image ? get_user_image($this->sub_image) : null,
            'is_parent'   => $this->isParent(),
            'category_banners' => $this->categoryBanners ? BannerItemResource::collection($this->categoryBanners) : null,
        ];
    }

    /**
     * Count active products in this category and every active descendant.
     * Children are already loaded for the 'children' key, so this only adds
     * one COUNT query per category.
     */
    private function activeProductsCount(): int
    {
        $ids = [$this->id];
        $queue = [$this->resource];
        while ($queue) {
            $cat = array_shift($queue);
            foreach ($cat->children->where('status_id', 1) as $child) {
                if (!in_array($child->id, $ids, true)) {
                    $ids[] = $child->id;
                    $queue[] = $child;
                }
            }
        }

        return (int) \App\Models\Product::whereIn('category_id', $ids)
            ->where('status_id', 1)
            ->count();
    }
}
