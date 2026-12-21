<?php

namespace App\Services\Catalog;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Fetches a Neotech feed (categories or products) as a decoded JSON list.
 *
 * A source is either an HTTP(S) URL or a local file path (absolute path or
 * file:// URL). Requests to the configured catalog proxy host carry its basic
 * auth credentials; no other host ever receives them.
 */
class FeedClient
{
    /**
     * @return list<mixed>
     *
     * @throws FeedException
     */
    public function fetch(string $source): array
    {
        $path = $this->localPath($source);
        if ($path !== null) {
            return $this->decode($this->readFile($path));
        }

        return $this->fetchRemote($source, withProxyAuth: true);
    }

    /**
     * @return list<mixed>
     *
     * @throws FeedException
     */
    public function fetchRemote(string $url, bool $withProxyAuth = false): array
    {
        $request = Http::timeout((int) config('catalog.timeout', 60))->retry(2, 200);

        if ($withProxyAuth && $this->isProxyHost($url)) {
            if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
                throw new FeedException(FeedException::MISCONFIGURED, 'the configured proxy must use HTTPS');
            }

            $username = (string) config('catalog.proxy.client_username');
            $password = (string) config('catalog.proxy.client_password');
            if ($username === '' || $password === '') {
                throw new FeedException(FeedException::MISCONFIGURED, 'proxy credentials are not configured');
            }

            $request = $request->withBasicAuth($username, $password);
        }

        try {
            $response = $request->get($url);
        } catch (RequestException $e) {
            $message = $e->response->json('message');

            throw new FeedException(
                FeedException::REQUEST_FAILED,
                is_string($message) ? $message : $e->getMessage(),
                httpStatus: $e->response->status(),
                previous: $e,
            );
        } catch (Throwable $e) {
            throw new FeedException(FeedException::REQUEST_FAILED, $e->getMessage(), previous: $e);
        }

        if (! $response->successful()) {
            throw new FeedException(FeedException::HTTP_STATUS, 'HTTP '.$response->status(), httpStatus: $response->status());
        }

        return $this->decode($response->body(), $response->status());
    }

    /**
     * Host name for logs, or "local_file".
     */
    public function sourceName(string $source): string
    {
        if ($this->localPath($source) !== null) {
            return 'local_file';
        }

        $host = parse_url($source, PHP_URL_HOST);

        return is_string($host) ? $host : 'configured_source';
    }

    private function isProxyHost(string $url): bool
    {
        $proxyHost = strtolower(trim((string) config('catalog.proxy.client_host')));

        return $proxyHost !== '' && strtolower((string) parse_url($url, PHP_URL_HOST)) === $proxyHost;
    }

    private function localPath(string $source): ?string
    {
        if (str_starts_with($source, 'file://')) {
            $path = parse_url($source, PHP_URL_PATH);

            return is_string($path) && $path !== '' ? $path : null;
        }

        return str_starts_with($source, '/') && ! str_contains($source, '://') ? $source : null;
    }

    private function readFile(string $path): string
    {
        $raw = is_readable($path) ? file_get_contents($path) : false;
        if ($raw === false) {
            throw new FeedException(FeedException::UNREADABLE, "cannot read {$path}");
        }

        return $raw;
    }

    /**
     * @return list<mixed>
     */
    private function decode(string $raw, ?int $httpStatus = null): array
    {
        $data = json_decode($raw, true);
        if (! is_array($data) || $data === [] || ! array_is_list($data)) {
            throw new FeedException(
                FeedException::INVALID,
                'feed is empty or not a JSON array',
                httpStatus: $httpStatus,
                responseBytes: strlen($raw),
            );
        }

        return $data;
    }
}
