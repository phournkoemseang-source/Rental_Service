<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Keeps the answers of the public lists (shops, vehicles, cities), which are the
 * same for every visitor. Any change made through the API starts a fresh set, so
 * edits show at once; the time limit only covers changes made outside the API.
 */
class RememberPublicPages
{
    private const SECONDS = 300;

    public function handle(Request $request, Closure $next)
    {
        if (!$request->isMethodSafe()) {
            $response = $next($request);
            if ($response->getStatusCode() < 400 && !$request->is('api/auth/*')) {
                Cache::forever('public_pages_version', (string) Str::uuid());
            }

            return $response;
        }

        if (!$this->isPublicPage($request)) {
            return $next($request);
        }

        $query = $request->query();
        ksort($query);
        $key = 'public_page:' . md5(json_encode([
            Cache::get('public_pages_version', ''),
            $request->getSchemeAndHttpHost(),
            $request->path(),
            $query,
        ]));

        $body = Cache::get($key);
        if ($body !== null) {
            return response($body, 200, ['Content-Type' => 'application/json', 'X-Remembered' => '1']);
        }

        $response = $next($request);
        if ($response->getStatusCode() === 200) {
            Cache::put($key, $response->getContent(), self::SECONDS);
        }

        return $response;
    }

    private function isPublicPage(Request $request): bool
    {
        if (!$request->isMethod('GET') || !preg_match('#^api/(cities|shops|vehicles)(/\d+)?$#', $request->path())) {
            return false;
        }
        foreach ($request->query() as $name => $value) {
            if (!in_array($name, ['page', 'per_page', 'shop_id', 'active_only'], true) || !preg_match('/^(\d{1,9}|true|false)$/', (string) (is_array($value) ? '' : $value))) {
                return false;
            }
        }

        return true;
    }
}
