<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\FbCapiService;

class FbCapiController extends Controller
{
    protected FbCapiService $fbCapiService;

    public function __construct(FbCapiService $fbCapiService)
    {
        $this->fbCapiService = $fbCapiService;
    }

    public function track(Request $request)
    {
        $eventName = $request->input('event_name');
        if (!$eventName) {
            return response()->json(['status' => false, 'message' => 'event_name required'], 422);
        }

        $customData = $request->input('custom_data', []);
        if (!is_array($customData)) {
            $customData = [];
        }

        $userData = [];
        if (auth('sanctum')->check()) {
            $user = auth('sanctum')->user();
            $userData['email'] = $user->email;
            $userData['phone'] = $user->phone;
            $userData['user_id'] = $user->id;
            $nameParts = preg_split('/\s+/', trim((string) $user->name)) ?: [];
            $userData['first_name'] = $nameParts[0] ?? null;
            if (count($nameParts) > 1) {
                $userData['last_name'] = end($nameParts);
            }
        }

        $incoming = $request->input('user_data', []);
        if (is_array($incoming)) {
            $userData = array_merge($userData, array_filter($incoming, static fn ($v) => $v !== null && $v !== ''));
        }

        $fbp = $request->input('fbp')
            ?: ($userData['fbp'] ?? null)
            ?: $request->cookie('_fbp');
        $fbc = $request->input('fbc')
            ?: ($userData['fbc'] ?? null)
            ?: $request->cookie('_fbc');

        if ($fbp) {
            $userData['fbp'] = $fbp;
        }
        if ($fbc) {
            $userData['fbc'] = $fbc;
        }

        $eventId = $request->input('event_id');
        $eventSourceUrl = $request->input('event_source_url');

        $this->fbCapiService->dispatchEvent($eventName, $userData, $customData, $eventId, $eventSourceUrl);

        return response()->json(['status' => 'success']);
    }
}
