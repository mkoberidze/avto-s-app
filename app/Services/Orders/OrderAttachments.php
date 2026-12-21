<?php

namespace App\Services\Orders;

use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Order attachments live on the private "local" disk and are only served
 * through authenticated endpoints. Very old orders may still point to a file
 * on the public disk via attachment_url; those are served the same way.
 */
class OrderAttachments
{
    private const DISK = 'local';

    /**
     * Stores the upload for an order and returns its path on the private disk.
     */
    public function store(Order $order, UploadedFile $file): string
    {
        $name = Str::random(40).'.'.strtolower($file->getClientOriginalExtension());

        return $file->storeAs('orders/'.$order->id, $name, self::DISK);
    }

    public function delete(string $path): void
    {
        Storage::disk(self::DISK)->delete($path);
    }

    public function url(Order $order, bool $admin): ?string
    {
        if (! $this->exists($order) && ! $this->hasLegacyUrl($order)) {
            return null;
        }

        return $admin
            ? route('admin.orders.attachment', $order)
            : route('orders.attachment', $order);
    }

    public function download(Order $order): StreamedResponse|JsonResponse
    {
        $downloadName = $order->attachment_name ?: 'attachment';

        if ($this->hasPrivatePath($order) && Storage::disk(self::DISK)->exists($order->attachment_path)) {
            return Storage::disk(self::DISK)->download($order->attachment_path, $downloadName);
        }

        $publicPath = $this->legacyPublicPath($order);
        if ($publicPath !== null && Storage::disk('public')->exists($publicPath)) {
            return Storage::disk('public')->download(
                $publicPath,
                $downloadName === 'attachment' ? basename($publicPath) : $downloadName
            );
        }

        return response()->json(['message' => 'Not found'], 404);
    }

    private function exists(Order $order): bool
    {
        if ($this->hasPrivatePath($order)) {
            return Storage::disk(self::DISK)->exists($order->attachment_path);
        }

        $publicPath = $this->legacyPublicPath($order);

        return $publicPath !== null && Storage::disk('public')->exists($publicPath);
    }

    private function hasPrivatePath(Order $order): bool
    {
        return is_string($order->attachment_path) && $order->attachment_path !== '';
    }

    private function hasLegacyUrl(Order $order): bool
    {
        return is_string($order->attachment_url) && $order->attachment_url !== '';
    }

    private function legacyPublicPath(Order $order): ?string
    {
        if (! $this->hasLegacyUrl($order)) {
            return null;
        }

        $path = parse_url($order->attachment_url, PHP_URL_PATH) ?: $order->attachment_url;

        return preg_match('#/storage/(.+)$#', $path, $match) ? $match[1] : null;
    }
}
