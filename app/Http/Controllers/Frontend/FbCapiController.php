<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Services\FbCapiService;
use Illuminate\Http\Request;

class FbCapiController extends Controller
{
    /** Browser-mirrored standard events only — Purchase is server-authoritative. */
    private const ALLOWED_EVENTS = [
        'PageView',
        'ViewContent',
        'AddToCart',
        'InitiateCheckout',
        'Search',
        'AddToWishlist',
        'Lead',
        'CompleteRegistration',
        'Contact',
    ];

    protected FbCapiService $fbCapiService;

    public function __construct(FbCapiService $fbCapiService)
    {
        $this->fbCapiService = $fbCapiService;
    }

    public function track(Request $request)
    {
        $eventName = trim((string) $request->input('event_name', ''));
        if ($eventName === '') {
            return response()->json(['status' => false, 'message' => 'event_name required'], 422);
        }

        if (strcasecmp($eventName, 'Purchase') === 0) {
            // Do not accept browser-supplied Purchase values (spoof / double / unpaid risk).
            return response()->json(['status' => true, 'message' => 'purchase_server_only'], 202);
        }

        if (!in_array($eventName, self::ALLOWED_EVENTS, true)) {
            return response()->json(['status' => false, 'message' => 'event not allowed'], 422);
        }

        $customData = $request->input('custom_data', []);
        if (!is_array($customData)) {
            $customData = [];
        }

        // Cap payload size
        if (strlen(json_encode($customData) ?: '') > 8000) {
            return response()->json(['status' => false, 'message' => 'payload too large'], 422);
        }

        $userData = [];
        if (auth('sanctum')->check()) {
            $user = auth('sanctum')->user();
            $userData['email'] = $user->email;
            $userData['phone'] = $user->phone;
            $userData['country_code'] = $user->country_code ?? null;
            $userData['user_id'] = $user->id;
            $nameParts = preg_split('/\s+/', trim((string) $user->name)) ?: [];
            $userData['first_name'] = $nameParts[0] ?? null;
            if (count($nameParts) > 1) {
                $userData['last_name'] = end($nameParts);
            }
        }

        $incoming = $request->input('user_data', []);
        if (is_array($incoming)) {
            foreach ($incoming as $key => $value) {
                if ($value !== null && $value !== '' && empty($userData[$key])) {
                    $userData[$key] = $value;
                }
            }
        }

        $fbp = $request->input('fbp') ?: ($userData['fbp'] ?? null) ?: $request->cookie('_fbp');
        $fbc = $request->input('fbc') ?: ($userData['fbc'] ?? null) ?: $request->cookie('_fbc');
        if ($fbp) {
            $userData['fbp'] = $fbp;
        }
        if ($fbc) {
            $userData['fbc'] = $fbc;
        }

        $eventId = $request->input('event_id');
        $eventSourceUrl = $request->input('event_source_url');

        $this->fbCapiService->dispatchEvent($eventName, $userData, $customData, $eventId, $eventSourceUrl, 'website');

        return response()->json(['status' => 'success']);
    }
}
