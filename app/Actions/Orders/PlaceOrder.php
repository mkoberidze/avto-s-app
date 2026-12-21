<?php

namespace App\Actions\Orders;

use App\Enums\OrderStatus;
use App\Exceptions\Orders\OrderItemsUnavailable;
use App\Exceptions\Orders\OrderTotalChanged;
use App\Models\Order;
use App\Models\PromoCode;
use App\Models\PromoCodeVisit;
use App\Models\User;
use App\Services\Orders\OrderAttachments;
use App\Services\Orders\OrderPricer;
use App\Services\Orders\OrderQuote;
use App\Services\Sms\AdminNotifier;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Prices and saves a customer's order request.
 *
 * Idempotent per (user, client_token): a resubmit returns the existing order
 * (wasRecentlyCreated = false). Admins get an SMS after the response.
 *
 * @throws OrderItemsUnavailable when a product can't be ordered
 * @throws OrderTotalChanged when the server total differs from the expected total
 */
class PlaceOrder
{
    public function __construct(
        private readonly OrderPricer $pricer,
        private readonly OrderAttachments $attachments,
        private readonly AdminNotifier $notifier,
    ) {}

    public function handle(User $user, OrderSubmission $submission): Order
    {
        if ($existing = $this->existingOrder($user, $submission->clientToken)) {
            return $existing;
        }

        $promoCode = $submission->promoCode === '' ? null : PromoCode::findActiveByCode($submission->promoCode);
        $quote = $this->pricer->quote($submission->quantities, $promoCode);

        if ($quote->hasUnavailableItems()) {
            throw new OrderItemsUnavailable($quote->unavailable);
        }
        if ($submission->promoCode !== '' && ! $promoCode) {
            $this->promoCodeInvalid($quote, $submission);
        }
        if ($quote->totalCents() !== $submission->expectedTotalCents) {
            throw new OrderTotalChanged($quote, $submission->expectedTotalCents, OrderTotalChanged::REASON_PRICES_CHANGED);
        }

        try {
            $order = $this->persist($user, $submission, $quote);
        } catch (QueryException $e) {
            // A concurrent submit with the same client_token won the unique index.
            if ($existing = $this->existingOrder($user, $submission->clientToken)) {
                return $existing;
            }
            throw $e;
        }

        if (! $order) {
            $this->promoCodeInvalid($quote, $submission);
        }

        $this->notifier->notifyAfterResponse("ახალი შეკვეთა {$order->number}. ჯამი: {$order->total} ₾. ტელ: {$order->phone}");

        return $order;
    }

    /**
     * Saves the order, its items and the attachment in one transaction. The
     * attachment file is removed again if the transaction rolls back.
     * Returns null when the promo code stopped being active meanwhile.
     */
    private function persist(User $user, OrderSubmission $submission, OrderQuote $quote): ?Order
    {
        $storedPath = null;

        try {
            return DB::transaction(function () use ($user, $submission, $quote, &$storedPath) {
                $promoCode = $quote->promoCode;
                if ($promoCode && ! PromoCode::findActiveByCode($promoCode->code)) {
                    return null;
                }

                $customerName = trim($submission->customerName);
                $order = Order::query()->create([
                    'user_id' => $user->id,
                    'status' => OrderStatus::New,
                    'customer_name' => $customerName,
                    'phone' => $user->phone,
                    'address' => $submission->address,
                    'comment' => $submission->comment,
                    'total' => Money::fromCents($quote->totalCents()),
                    'promo_code' => $promoCode?->code,
                    'promo_visit_id' => $this->promoVisitId($promoCode, $submission->promoVisitKey),
                    'promo_discount' => Money::fromCents($quote->discountCents()),
                    'client_token' => $submission->clientToken,
                ]);
                $order->items()->createMany($quote->itemRows());

                if ($submission->attachment) {
                    $storedPath = $this->attachments->store($order, $submission->attachment);
                    $order->forceFill([
                        'attachment_path' => $storedPath,
                        'attachment_name' => $submission->attachment->getClientOriginalName(),
                    ])->save();
                }

                if (trim((string) $user->name) === '') {
                    $user->forceFill(['name' => $customerName])->save();
                }

                return $order->loadCount('items');
            });
        } catch (Throwable $e) {
            if ($storedPath !== null) {
                $this->attachments->delete($storedPath);
            }
            throw $e;
        }
    }

    private function existingOrder(User $user, ?string $clientToken): ?Order
    {
        if ($clientToken === null) {
            return null;
        }

        return $user->orders()->where('client_token', $clientToken)->withCount('items')->first();
    }

    private function promoVisitId(?PromoCode $promoCode, ?string $visitorKey): ?int
    {
        if (! $promoCode || ! $visitorKey) {
            return null;
        }

        return $promoCode->visits()
            ->where('visitor_key_hash', PromoCodeVisit::hashVisitorKey($visitorKey))
            ->value('id');
    }

    /**
     * @return never
     */
    private function promoCodeInvalid(OrderQuote $quote, OrderSubmission $submission): void
    {
        throw new OrderTotalChanged(
            new OrderQuote($quote->lines, [], null),
            $submission->expectedTotalCents,
            OrderTotalChanged::REASON_PROMO_CODE_INVALID,
        );
    }
}
