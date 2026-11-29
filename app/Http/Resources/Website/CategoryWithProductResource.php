<?php


namespace App\Http\Resources\Website;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryWithProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'slug'        => $this->slug,
            'description' => $this->description,
            'parent'      => $this->whenLoaded('parent', fn() => new self($this->parent)),
            'children'    => self::collection(CategoryResource::collection($this->children->where('status_id', 1)->values())),
            'order'       => $this->order,
            'image'       => $this->image ? get_user_image($this->image) : null,
            'sub_image' => $this->sub_image,
            'is_parent'   => $this->isParent(),
            // Only active products: disabled ones (unavailable at the supplier or
            // switched off from the dashboard) must not be shown or bought
            'products'    => ProductResource::collection($this->products->where('status_id', 1)->values()),
            'category_banners' => $this->categoryBanners ? BannerItemResource::collection($this->categoryBanners) : null,
        ];
    }
}
