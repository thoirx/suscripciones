<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class VerifyTurnstile
{
    private const SERVER = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public const TEST_SITE = '1x00000000000000000000AA';

    public const TEST_SECRET = '1x0000000000000000000000000000000AA';

    public static function enabled(): bool
    {
        return app()->isProduction() || config('services.turnstile.enabled') === true;
    }

    public static function siteKey(): ?string
    {
        $site = config('services.turnstile.site_key');
        $secret = config('services.turnstile.secret_key');
        $hostname = config('services.turnstile.hostname');
        $mode = config('services.turnstile.mode');

        if (! self::enabled() || ! is_string($site) || $site === '' || ! is_string($secret) || $secret === ''
            || ! is_string($hostname) || $hostname === '' || ! in_array($mode, ['live', 'test'], true)) {
            return null;
        }
        if ($mode === 'test') {
            $sites = [self::TEST_SITE, '2x00000000000000000000AB', '1x00000000000000000000BB',
                '2x00000000000000000000BB', '3x00000000000000000000FF'];
            $secrets = [self::TEST_SECRET, '2x0000000000000000000000000000000AA', '3x0000000000000000000000000000000AA'];

            return app()->environment('local', 'testing') && in_array($site, $sites, true)
                && in_array($secret, $secrets, true) ? $site : null;
        }

        return preg_match('/\A[123]x0{15,}/', $site) || preg_match('/\A[123]x0{15,}/', $secret) ? null : $site;
    }

    public function handle(Request $request, Closure $next, string $action): Response
    {
        if (! self::enabled()) {
            return $next($request);
        }

        $token = $request->input('cf-turnstile-response');
        $request->request->remove('cf-turnstile-response');
        $request->query->remove('cf-turnstile-response');
        if ($request->isJson()) {
            $request->json()->remove('cf-turnstile-response');
        }

        $host = strtolower($request->getHost());
        $configuredHost = strtolower((string) config('services.turnstile.hostname'));
        $test = config('services.turnstile.mode') === 'test';
        $localAliases = ['127.0.0.1', 'localhost'];
        $localAlias = $test && app()->environment('local') && in_array($host, $localAliases, true)
            && in_array($configuredHost, $localAliases, true);
        if (self::siteKey() === null || ($host !== $configuredHost && ! $localAlias)) {
            return $this->retry($request, 'turnstile_unavailable');
        }
        if (! is_string($token) || $token === '' || strlen($token) > 2048) {
            return $this->retry($request, 'turnstile_required');
        }

        try {
            $result = Http::asForm()
                ->acceptJson()->withoutRedirecting()->connectTimeout(2)->timeout(5)
                ->post(self::SERVER, ['secret' => config('services.turnstile.secret_key'), 'response' => $token]);
        } catch (ConnectionException) {
            return $this->retry($request, 'turnstile_unavailable');
        }

        $payload = $result->json();
        if (! $result->successful() || ! is_array($payload) || ! is_bool($payload['success'] ?? null)) {
            return $this->retry($request, 'turnstile_unavailable');
        }
        $identityMatches = $test
            ? ($payload['hostname'] ?? null) === 'example.com' && ! isset($payload['action'])
            : ($payload['hostname'] ?? null) === $configuredHost && ($payload['action'] ?? null) === $action;
        if (! $payload['success'] || ! $identityMatches) {
            return $this->retry($request, 'turnstile_required');
        }

        return $next($request);
    }

    private function retry(Request $request, string $message): Response
    {
        $errors = ['cf-turnstile-response' => __('account.'.$message)];

        if (! $request->expectsJson() && $request->routeIs('password.email', 'password.challenge')) {
            return to_route($request->routeIs('password.email') ? 'password.request' : 'password.reset')->withErrors($errors);
        }

        return $request->expectsJson()
            ? response()->json(['errors' => $errors], 422)
            : back()->withErrors($errors)->withInput($request->only('name', 'email'));
    }
}
