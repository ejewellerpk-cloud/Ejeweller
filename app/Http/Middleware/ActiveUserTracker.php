<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class ActiveUserTracker
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        // Skip noise on static-ish assets / public GETs that must stay fast under load.
        if ($request->is(
            'manifest.json',
            'sw.js',
            'service-worker.js',
            'sitemap.xml',
            'feeds/*',
            'build/*',
            'storage/*',
            'analytics/*'
        )) {
            return $next($request);
        }

        $response = $next($request);

        if (Auth::check()) {
            $user = Auth::user();
            $now = now()->timestamp;
            $activeUsers = Cache::get('active-users', []);
            $previous = $activeUsers[$user->id] ?? null;

            // Throttle writes: skip cache rewrite if same user was seen < 60s ago.
            if (is_array($previous) && isset($previous['last_seen']) && ($now - (int) $previous['last_seen']) < 60) {
                return $response;
            }

            $roleId = $previous['role_id'] ?? null;
            if ($roleId === null) {
                $roleId = $user->relationLoaded('roles')
                    ? ($user->roles[0]->id ?? null)
                    : ($user->roles()->value('id'));
            }

            $activeUsers[$user->id] = [
                'id' => $user->id,
                'role_id' => $roleId,
                'last_seen' => $now,
            ];

            $threshold = now()->subMinutes(5)->timestamp;
            $activeUsers = array_filter($activeUsers, function ($activeUser) use ($threshold) {
                return ($activeUser['last_seen'] ?? 0) >= $threshold;
            });

            Cache::put('active-users', $activeUsers, now()->addMinutes(10));
        }

        return $response;
    }
}
