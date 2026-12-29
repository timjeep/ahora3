<?php

namespace App\Http\Middleware;

use App\Models\Contractor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveContractorHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        if ($this->isApplicationHost($host)) {
            return $next($request);
        }

        $contractor = Contractor::findByHost($host);
        if (! $contractor) {
            return $next($request);
        }

        $request->attributes->set('brand_contractor', $contractor);

        if (! $request->session()->get('current_roleable_type') || ! $request->session()->get('current_roleable_id')) {
            $request->session()->put('current_roleable_type', Contractor::class);
            $request->session()->put('current_roleable_id', $contractor->id);
            $request->session()->put('ui.mode', 'contractor');
        }

        return $next($request);
    }

    private function isApplicationHost(string $host): bool
    {
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (! is_string($appHost) || $appHost === '') {
            return false;
        }

        return array_intersect(Contractor::hostNames($host), Contractor::hostNames($appHost)) !== [];
    }
}
