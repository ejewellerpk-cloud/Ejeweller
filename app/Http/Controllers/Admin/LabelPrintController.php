<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\LabelPrintRequest;
use App\Http\Resources\LabelPrintResource;
use App\Services\LabelPrintSettingsService;
use Exception;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class LabelPrintController extends AdminController implements HasMiddleware
{
    public function __construct(protected LabelPrintSettingsService $labelPrintSettingsService)
    {
        parent::__construct();
    }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:settings', only: ['index', 'resolved', 'update']),
        ];
    }

    public function index(): LabelPrintResource|\Illuminate\Http\Response
    {
        try {
            return new LabelPrintResource($this->labelPrintSettingsService->list());
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function resolved(): \Illuminate\Http\JsonResponse|\Illuminate\Http\Response
    {
        try {
            return response()->json([
                'data' => $this->labelPrintSettingsService->resolved(),
            ]);
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function update(LabelPrintRequest $request): LabelPrintResource|\Illuminate\Http\Response
    {
        try {
            return new LabelPrintResource($this->labelPrintSettingsService->update($request));
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }
}
