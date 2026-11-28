<?php

namespace App\Http\Controllers;

use App\Http\Requests\FeedRequest;
use App\Http\Resources\ItemResource;
use App\Services\RecommendationEngine;
use Illuminate\Http\JsonResponse;

class FeedController extends Controller
{
    public function index(FeedRequest $request, RecommendationEngine $engine): JsonResponse
    {
        $result = $engine->feed($request->user(), $request->validated());

        return response()->json([
            'data' => ItemResource::collection($result['items'])->resolve(),
            'is_exhausted' => $result['is_exhausted'],
        ]);
    }
}
