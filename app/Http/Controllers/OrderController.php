<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ServesOrderAttachments;
use App\Models\Order;
use App\Models\Product;
use App\Support\BrandPromotions;
use App\Support\PromoCodes;
use App\Support\PromoDiscountAllocator;
use App\Support\UbillSms;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    use ServesOrderAttachments;

    public function index(Request $request)
    {
        $orders = Order::query()
            ->where('user_id', $request->user()->id)
            ->withCount('items')
            ->latest('id')
            ->get();

        return response()->json([
            'orders' => $orders->map(fn (Order $order) => $this->listPayload($order))->values(),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $order = Order::query()
            ->where('user_id', $request->user()->id)
            ->with('items')
            ->find($id);

        if (! $order) {
            return response()->json(['message' => 'Not found'], 404);
        }

        return response()->json($this->detailPayload($order));
    }

    public function attachment(Request $request, int $id)
    {
        $order = Order::query()
            ->where('user_id', $request->user()->id)
            ->find($id);

        if (! $order) {
            return response()->json(['message' => 'Not found'], 404);
        }

        return $this->streamOrderAttachment($order);
    }

    public function store(Request $request, UbillSms $sms)
    {
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:500'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'client_token' => ['nullable', 'string', 'max:64'],
            'promo_code' => ['nullable', 'string', 'max:32'],
            'promo_visit_key' => ['nullable', 'string', 'size:64', 'regex:/^[a-f0-9]+$/i'],
            'expected_total' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'attachment' => ['sometimes', 'file', 'max:20480'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        if ($request->hasFile('attachment')) {
            $error = $this->attachmentError($request->file('attachment'));
            if ($error !== null) {
                return response()->json(['message' => $error], 422);
            }
        }

        $user = $request->user();
        $token = isset($data['client_token']) && $data['client_token'] !== ''
            ? $data['client_token']
            : null;

        if ($token) {
            $existing = Order::query()
                ->where('user_id', $user->id)
                ->where('client_token', $token)
                ->withCount('items')
                ->first();
            if ($existing) {
                return response()->json($this->listPayload($existing), 200);
            }
        }

        $merged = [];
        foreach ($data['items'] as $line) {
            $productId = (int) $line['product_id'];
            $qty = (int) $line['quantity'];
            $merged[$productId] = min(99, ($merged[$productId] ?? 0) + $qty);
        }

        $unavailable = [];
        $snapshots = [];
        $subtotalCents = 0;
        $promotions = BrandPromotions::activeMap();
        $promoCodeValue = trim((string) ($data['promo_code'] ?? ''));
        $promoCode = $promoCodeValue === '' ? null : PromoCodes::active($promoCodeValue);

        foreach ($merged as $productId => $quantity) {
            $product = Product::query()->find($productId);
            if (! $product || ! $product->in_feed || $product->is_hidden) {
                $unavailable[] = ['product_id' => (string) $productId, 'reason' => 'not_found'];

                continue;
            }
            if (! $product->in_stock) {
                $unavailable[] = ['product_id' => (string) $productId, 'reason' => 'out_of_stock'];

                continue;
            }
            if (! $product->isPriced()) {
                $unavailable[] = ['product_id' => (string) $productId, 'reason' => 'price_on_request'];

                continue;
            }
            $unitPriceCents = (int) round(BrandPromotions::pricing($product, $promotions)['price'] * 100);
            $lineTotalCents = $unitPriceCents * $quantity;
            $snapshots[] = [
                'product_id' => $product->id,
                'product_code' => $product->product_code,
                'name_snapshot' => $product->name_ka,
                'price_snapshot' => number_format($unitPriceCents / 100, 2, '.', ''),
                'quantity' => $quantity,
                'line_total_cents' => $lineTotalCents,
                'promo_eligible' => $promoCode?->appliesToBrand($product->brand) ?? true,
            ];
            $subtotalCents += $lineTotalCents;
        }

        if ($unavailable !== []) {
            return response()->json([
                'message' => 'items_unavailable',
                'items' => $unavailable,
            ], 422);
        }

        if ($promoCodeValue !== '' && ! $promoCode) {
            return $this->changedTotalResponse($data, $snapshots, $subtotalCents, 0, true);
        }

        $eligibleSubtotalCents = array_sum(array_map(
            fn (array $snapshot) => $snapshot['promo_eligible'] ? $snapshot['line_total_cents'] : 0,
            $snapshots
        ));
        $promoDiscountCents = $promoCode
            ? intdiv($eligibleSubtotalCents * $promoCode->discount_percent + 50, 100)
            : 0;
        $totalCents = max(0, $subtotalCents - $promoDiscountCents);
        $expectedTotalCents = (int) round((float) $data['expected_total'] * 100);

        if ($expectedTotalCents !== $totalCents) {
            return $this->changedTotalResponse($data, $snapshots, $subtotalCents, $promoDiscountCents, false);
        }

        $eligibleLineTotals = [];
        $eligibleIndexes = [];
        foreach ($snapshots as $index => $snapshot) {
            if ($snapshot['promo_eligible']) {
                $eligibleIndexes[] = $index;
                $eligibleLineTotals[] = $snapshot['line_total_cents'];
            }
        }
        $eligibleDiscounts = PromoDiscountAllocator::allocate(
            $eligibleLineTotals,
            $promoCode?->discount_percent ?? 0
        );
        $lineDiscounts = array_fill(0, count($snapshots), 0);
        foreach ($eligibleIndexes as $index => $snapshotIndex) {
            $lineDiscounts[$snapshotIndex] = $eligibleDiscounts[$index];
        }
        foreach ($snapshots as $index => &$snapshot) {
            $snapshot['promo_discount'] = number_format($lineDiscounts[$index] / 100, 2, '.', '');
            $snapshot['final_total'] = number_format(
                ($snapshot['line_total_cents'] - $lineDiscounts[$index]) / 100,
                2,
                '.',
                ''
            );
            unset($snapshot['line_total_cents']);
            unset($snapshot['promo_eligible']);
        }
        unset($snapshot);

        $promoVisitId = null;
        if ($promoCode && ! empty($data['promo_visit_key'])) {
            $promoVisitId = DB::table('promo_code_visits')
                ->where('promo_code_id', $promoCode->id)
                ->where('visitor_key_hash', hash('sha256', strtolower($data['promo_visit_key'])))
                ->value('id');
        }

        $customerName = trim($data['customer_name']);

        try {
            $order = DB::transaction(function () use ($request, $user, $data, $token, $snapshots, $totalCents, $promoCode, $promoVisitId, $promoDiscountCents, $customerName) {
                if ($promoCode && ! PromoCodes::active($promoCode->code)) {
                    return null;
                }

                $order = Order::query()->create([
                    'user_id' => $user->id,
                    'status' => 'new',
                    'customer_name' => $customerName,
                    'phone' => $user->phone,
                    'address' => $data['address'],
                    'comment' => $data['comment'] ?? null,
                    'attachment_url' => null,
                    'attachment_path' => null,
                    'attachment_name' => null,
                    'total' => number_format($totalCents / 100, 2, '.', ''),
                    'promo_code' => $promoCode?->code,
                    'promo_visit_id' => $promoVisitId,
                    'promo_discount' => number_format($promoDiscountCents / 100, 2, '.', ''),
                    'client_token' => $token,
                ]);

                foreach ($snapshots as $item) {
                    $order->items()->create($item);
                }

                if ($request->hasFile('attachment')) {
                    $file = $request->file('attachment');
                    $ext = strtolower($file->getClientOriginalExtension());
                    $stored = Str::random(40).'.'.$ext;
                    $path = $file->storeAs('orders/'.$order->id, $stored, 'local');
                    $order->attachment_path = $path;
                    $order->attachment_name = $file->getClientOriginalName();
                    $order->save();
                }

                if ($user->name === null || trim((string) $user->name) === '') {
                    $user->name = $customerName;
                    $user->save();
                }

                return $order->loadCount('items');
            });
        } catch (QueryException $e) {
            if ($token) {
                $existing = Order::query()
                    ->where('user_id', $user->id)
                    ->where('client_token', $token)
                    ->withCount('items')
                    ->first();
                if ($existing) {
                    return response()->json($this->listPayload($existing), 200);
                }
            }
            throw $e;
        }

        if (! $order) {
            return $this->changedTotalResponse($data, $snapshots, $subtotalCents, 0, true);
        }

        try {
            $sms->notifyAdmins("ახალი შეკვეთა {$order->number}. ჯამი: {$order->total} ₾. ტელ: {$order->phone}");
        } catch (\Throwable $e) {
            Log::error('Order SMS failed');
        }

        return response()->json($this->listPayload($order), 201);
    }

    private function changedTotalResponse(
        array $data,
        array $snapshots,
        int $subtotalCents,
        int $promoDiscountCents,
        bool $promoCodeInvalid,
    ) {
        return response()->json([
            'message' => 'order_total_changed',
            'reason' => $promoCodeInvalid ? 'promo_code_invalid' : 'prices_changed',
            'expected_total' => round((float) $data['expected_total'], 2),
            'current_subtotal' => round($subtotalCents / 100, 2),
            'current_promo_discount' => round($promoDiscountCents / 100, 2),
            'current_total' => round(max(0, $subtotalCents - $promoDiscountCents) / 100, 2),
            'items' => array_map(fn (array $item) => [
                'product_id' => (string) $item['product_id'],
                'unit_price' => (float) $item['price_snapshot'],
                'quantity' => $item['quantity'],
            ], $snapshots),
        ], 409);
    }

    private function attachmentError($file): ?string
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'dwg'];
        if (! in_array($ext, $allowed, true)) {
            return 'The attachment must be a file of type: pdf, jpg, jpeg, png, webp, dwg.';
        }

        if ($ext === 'dwg') {
            return null;
        }

        $mime = (string) $file->getMimeType();
        $expected = [
            'pdf' => ['application/pdf'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'webp' => ['image/webp'],
        ];
        if (! in_array($mime, $expected[$ext] ?? [], true)) {
            return 'The attachment file type is invalid.';
        }

        return null;
    }

    private function listPayload(Order $order): array
    {
        return [
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status,
            'total' => Order::money($order->total),
            'promo_code' => $order->promo_code,
            'promo_discount' => Order::money($order->promo_discount),
            'item_count' => (int) ($order->items_count ?? $order->items()->count()),
            'created_at' => $order->created_at?->toISOString(),
        ];
    }

    private function detailPayload(Order $order): array
    {
        return array_merge($this->listPayload($order), [
            'customer_name' => $order->customer_name,
            'phone' => $order->phone,
            'address' => $order->address,
            'comment' => $order->comment,
            'attachment_url' => $this->attachmentUrl($order, false),
            'items' => $order->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'product_code' => $item->product_code,
                'name' => $item->name_snapshot,
                'price' => (string) $item->price_snapshot,
                'quantity' => (int) $item->quantity,
            ])->values(),
        ]);
    }
}
