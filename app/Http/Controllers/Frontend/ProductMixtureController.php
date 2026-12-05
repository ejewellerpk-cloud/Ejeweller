<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductMixtureResource;
use App\Services\ProductMixtureService;
use Exception;

class ProductMixtureController extends Controller
{
    public function __construct(private readonly ProductMixtureService $productMixtureService)
    {
    }

    public function index()
    {
        try {
            return ProductMixtureResource::collection($this->productMixtureService->frontendLiveList());
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }
}
