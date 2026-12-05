<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\PaginateRequest;
use App\Http\Requests\ProductMixtureRequest;
use App\Http\Resources\ProductMixtureResource;
use App\Models\ProductMixture;
use App\Services\ProductMixtureService;
use Exception;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class ProductMixtureController extends AdminController implements HasMiddleware
{
    public function __construct(private readonly ProductMixtureService $productMixtureService)
    {
        parent::__construct();
    }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:mixtures', only: ['index']),
            new Middleware('permission:mixtures_create', only: ['store']),
            new Middleware('permission:mixtures_edit', only: ['update']),
            new Middleware('permission:mixtures_show', only: ['show']),
            new Middleware('permission:mixtures_delete', only: ['destroy']),
        ];
    }

    public function index(PaginateRequest $request)
    {
        try {
            return ProductMixtureResource::collection($this->productMixtureService->list($request));
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function store(ProductMixtureRequest $request)
    {
        try {
            return new ProductMixtureResource($this->productMixtureService->store($request));
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function show(ProductMixture $productMixture)
    {
        try {
            return new ProductMixtureResource($this->productMixtureService->show($productMixture));
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function update(ProductMixtureRequest $request, ProductMixture $productMixture)
    {
        try {
            return new ProductMixtureResource($this->productMixtureService->update($request, $productMixture));
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function destroy(ProductMixture $productMixture)
    {
        try {
            $this->productMixtureService->destroy($productMixture);

            return response('', 202);
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }
}
