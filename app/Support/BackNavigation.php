<?php

namespace App\Support;

use Illuminate\Http\Request;

class BackNavigation
{
    /**
     * Resolve back-navigation target and dynamic label using precedence:
     * 1. Validated internal `returnTo` query parameter (or flashed `_return_to` after validation redirect)
     * 2. Same-origin Referer path + query (if not the current path)
     * 3. Hardcoded fallback URL and label
     *
     * @return array{url: string, label: string, returnTo: ?string}
     */
    public static function resolve(Request $request, string $fallbackUrl, string $fallbackLabel): array
    {
        $currentPath = '/'.ltrim($request->path(), '/');

        $explicit = $request->query('returnTo');
        if (! is_string($explicit) || $explicit === '') {
            $flashed = $request->old('_return_to');
            $explicit = is_string($flashed) ? $flashed : null;
        }

        $safeExplicit = self::sanitizeInternalPath($explicit, $currentPath);
        if ($safeExplicit !== null) {
            return [
                'url' => $safeExplicit,
                'label' => self::labelForPath($safeExplicit),
                'returnTo' => $safeExplicit,
            ];
        }

        $refererPath = self::extractSameOriginReferer($request, $currentPath);
        if ($refererPath !== null) {
            return [
                'url' => $refererPath,
                'label' => self::labelForPath($refererPath),
                'returnTo' => $refererPath,
            ];
        }

        return [
            'url' => $fallbackUrl,
            'label' => $fallbackLabel,
            'returnTo' => null,
        ];
    }

    /**
     * Validate that a target is a safe internal relative path starting with `/`.
     * Rejects full URLs, protocol-relative `//`, backslashes, schemes (`javascript:`, etc.), and self-loops.
     */
    public static function sanitizeInternalPath(?string $target, ?string $currentPath = null): ?string
    {
        if (! is_string($target)) {
            return null;
        }

        $target = trim($target);
        if ($target === '' || preg_match('/[\x00-\x1F\x7F]/', $target)) {
            return null;
        }

        if (! str_starts_with($target, '/') || str_starts_with($target, '//') || str_contains($target, '\\')) {
            return null;
        }

        $parts = parse_url($target);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $path = $parts['path'] ?? '/';
        if (! str_starts_with($path, '/')) {
            return null;
        }

        if ($currentPath !== null && rtrim($path, '/') === rtrim($currentPath, '/')) {
            return null;
        }

        return $target;
    }

    private static function extractSameOriginReferer(Request $request, string $currentPath): ?string
    {
        $referer = $request->headers->get('referer');
        if (! is_string($referer) || trim($referer) === '') {
            return null;
        }

        $parts = parse_url($referer);
        if ($parts === false || ! isset($parts['host'])) {
            return null;
        }

        $requestHost = strtolower($request->getHost());
        $refererHost = strtolower($parts['host']);
        if ($refererHost !== $requestHost) {
            return null;
        }

        $requestScheme = strtolower($request->getScheme());
        $refererScheme = strtolower($parts['scheme'] ?? $requestScheme);
        if ($refererScheme !== $requestScheme) {
            return null;
        }

        $path = $parts['path'] ?? '/';
        $query = isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';

        return self::sanitizeInternalPath($path.$query, $currentPath);
    }

    public static function labelForPath(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $normalized = '/'.trim($path, '/');

        return match (true) {
            preg_match('#^/admin/reports/\d+$#', $normalized) === 1 => '← Back to Concern Report',
            $normalized === '/admin/reports' => '← Back to Reports',
            preg_match('#^/admin/blotter/\d+$#', $normalized) === 1 => '← Back to Blotter Entry',
            $normalized === '/admin/blotter' => '← Back to Blotter Registry',
            preg_match('#^/admin/complaints/\d+$#', $normalized) === 1 => '← Back to Complaint',
            $normalized === '/admin/complaints' => '← Back to Complaints Intake',
            preg_match('#^/admin/cases/\d+$#', $normalized) === 1 => '← Back to Case',
            $normalized === '/admin/cases' => '← Back to Cases',
            $normalized === '/admin' => '← Back to Dashboard',
            default => '← Back',
        };
    }
}
