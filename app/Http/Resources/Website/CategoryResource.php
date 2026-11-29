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
            // Active products directly in this category (lets the storefront show
            // counts without firing one request per sub-category)
            'products_count' => (int) $this->products()->where('status_id', 1)->count(),
            'order'       => $this->order,
            'image'       => $this->image ? get_user_image($this->image) : null,
            'sub_image'    => $this->sub_image ? get_user_image($this->sub_image) : null,
            'is_parent'   => $this->isParent(),
            'category_banners' => $this->categoryBanners ? BannerItemResource::collection($this->categoryBanners) : null,
        ];
    }
}
