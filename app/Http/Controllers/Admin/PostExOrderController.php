<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\BulkPostExBookRequest;
use App\Http\Resources\OrderDetailsResource;
use App\Models\Order;
use App\Services\PostEx\PostExOrderService;
use Exception;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Log;
use Throwable;

class PostExOrderController extends AdminController implements HasMiddleware
{
    public function __construct(protected PostExOrderService $postExOrderService)
    {
        parent::__construct();
    }

    public static function middleware(): array
    {
        return [
            new Middleware('permission:online-orders', only: [
                'create',
                'bulkCreate',
                'track',
                'cancel',
                'clearBooking',
                'paymentStatus',
                'airwayBill',
                'bulkAirwayBill',
            ]),
        ];
    }

    public function create(Order $order): OrderDetailsResource|\Illuminate\Http\JsonResponse|\Illuminate\Http\Response
    {
        try {
            $result = $this->postExOrderService->createShipment($order);
            $booked = $result['order'];

            return (new OrderDetailsResource($booked))->additional([
                'status'  => true,
                'message' => 'PostEx booked successfully'
                    .(!empty($booked->postex_tracking_number)
                        ? (' — '.$booked->postex_tracking_number)
                        : '.'),
            ]);
        } catch (Throwable $exception) {
            Log::warning('PostEx create failed', [
                'order_id' => $order->id,
                'message'  => $exception->getMessage(),
            ]);

            $message = trim((string) $exception->getMessage());
            if ($message === '') {
                $message = 'Unable to book PostEx shipment. Please try again.';
            }

            return response()->json(['status' => false, 'message' => $message], 422);
        }
    }

    public function bulkCreate(BulkPostExBookRequest $request): \Illuminate\Http\Response|\Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\Routing\ResponseFactory
    {
        $success = 0;
        $failed  = 0;
        $results = [];

        $orders = Order::query()
            ->whereIn('id', $request->validated('ids'))
            ->get()
            ->keyBy('id');

        foreach ($request->validated('ids') as $orderId) {
            $order = $orders->get($orderId);
            if (!$order) {
                $failed++;
                $results[] = [
                    'id'      => (int) $orderId,
                    'ok'      => false,
                    'message' => 'Order not found.',
                ];
                continue;
            }

            try {
                $result = $this->postExOrderService->createShipment($order);
                $success++;
                $results[] = [
                    'id'                      => (int) $orderId,
                    'ok'                      => true,
                    'order_serial_no'         => $result['order']->order_serial_no,
                    'postex_tracking_number'  => $result['order']->postex_tracking_number,
                ];
            } catch (Exception $exception) {
                $failed++;
                $results[] = [
                    'id'              => (int) $orderId,
                    'ok'              => false,
                    'order_serial_no' => $order->order_serial_no,
                    'message'         => $exception->getMessage(),
                ];
            }
        }

        return response([
            'status'  => true,
            'message' => "Booked {$success} order(s). Failed: {$failed}.",
            'data'    => [
                'success' => $success,
                'failed'  => $failed,
                'results' => $results,
            ],
        ]);
    }

    public function track(Order $order): \Illuminate\Http\Response|\Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\Routing\ResponseFactory
    {
        try {
            $data = $this->postExOrderService->track($order);

            return response([
                'status' => true,
                'data'   => $data['dist'] ?? $data,
            ]);
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function cancel(Order $order): \Illuminate\Http\Response|\Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\Routing\ResponseFactory
    {
        try {
            $this->postExOrderService->cancel($order);

            return response(['status' => true, 'message' => 'PostEx order cancelled successfully.']);
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    /**
     * Clear shop-side PostEx tracking only (no call to PostEx).
     * Use after cancelling the parcel on the PostEx portal.
     */
    public function clearBooking(Order $order): OrderDetailsResource|\Illuminate\Http\Response
    {
        try {
            $cleared = $this->postExOrderService->clearLocalBooking($order);

            return (new OrderDetailsResource($cleared))->additional([
                'status'  => true,
                'message' => 'Local PostEx booking cleared. You can book again.',
            ]);
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function paymentStatus(Order $order): \Illuminate\Http\Response|\Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\Routing\ResponseFactory
    {
        try {
            $data = $this->postExOrderService->paymentStatus($order);

            return response([
                'status' => true,
                'data'   => $data['dist'] ?? $data,
            ]);
        } catch (Exception $exception) {
            return response(['status' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function airwayBill(Order $order): \Illuminate\Http\Response|\Illuminate\Http\JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse|\Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\Routing\ResponseFactory
    {
        try {
            if (empty($order->postex_tracking_number)) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Book this order with PostEx first, then open the airway bill.',
                ], 422);
            }

            $response = $this->postExOrderService->airwayBill($order);
            $body = $response->body();

            if (!$response->successful() || !str_starts_with($body, '%PDF')) {
                $message = $response->json('statusMessage')
                    ?? $response->json('message')
                    ?? 'Unable to generate airway bill.';

                return response()->json(['status' => false, 'message' => $message], 422);
            }

            return response($body, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Length'      => (string) strlen($body),
                'Content-Disposition' => 'inline; filename="postex-airway-bill-'.$order->order_serial_no.'.pdf"',
                'Cache-Control'       => 'private, max-age=60',
            ]);
        } catch (Throwable $exception) {
            Log::warning('PostEx airway bill failed', [
                'order_id' => $order->id,
                'tracking' => $order->postex_tracking_number,
                'message'  => $exception->getMessage(),
            ]);

            $message = trim((string) $exception->getMessage());
            if ($message === '') {
                $message = 'Unable to generate airway bill. Please try again.';
            }

            return response()->json(['status' => false, 'message' => $message], 422);
        }
    }

    /**
     * Print selected PostEx airway bills in one PDF (~3 labels per page).
     */
    public function bulkAirwayBill(BulkPostExBookRequest $request): \Illuminate\Http\Response|\Illuminate\Http\JsonResponse|\Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\Routing\ResponseFactory
    {
        try {
            $result = $this->postExOrderService->bulkAirwayBill($request->validated('ids'));
            $response = $result['response'];
            $body = $response->body();

            if (!$response->successful() || !str_starts_with($body, '%PDF')) {
                $message = $response->json('statusMessage')
                    ?? $response->json('message')
                    ?? 'Unable to generate airway bills.';

                return response()->json(['status' => false, 'message' => $message], 422);
            }

            $count = count($result['tracking_numbers']);

            return response($body, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Length'      => (string) strlen($body),
                'Content-Disposition' => 'inline; filename="postex-airway-bills-'.$count.'.pdf"',
                'Cache-Control'       => 'private, max-age=60',
                'X-Airway-Bill-Count' => (string) $count,
                'X-Airway-Bill-Skipped' => (string) ($result['skipped'] ?? 0),
            ]);
        } catch (Throwable $exception) {
            Log::warning('PostEx bulk airway bill failed', [
                'ids'     => $request->validated('ids'),
                'message' => $exception->getMessage(),
            ]);

            $message = trim((string) $exception->getMessage());
            if ($message === '') {
                $message = 'Unable to generate airway bills. Please try again.';
            }

            return response()->json(['status' => false, 'message' => $message], 422);
        }
    }
}
