<?php

namespace App\Http\Controllers\Api\Website;

use App\Models\SocialMedia;
use Illuminate\Http\Request;
use App\Traits\ApiResponseTrait;
use App\Http\Controllers\Controller;
use App\Http\Resources\Website\SocialMediaResource;

class SocialMediaController extends Controller
{
    use ApiResponseTrait;

    public function index(Request $request)
    {
        // Only links that are actually filled in the dashboard; empty ones would
        // otherwise come back as '#' and show as dead icons in the footer.
        $items = SocialMedia::whereNotNull('value')
            ->where('value', '!=', '')
            ->where('value', '!=', '#')
            ->orderBy('id')
            ->get();

        return $this->successResponse(SocialMediaResource::collection($items), 'تم جلب البانر بنجاح');
    }
}
