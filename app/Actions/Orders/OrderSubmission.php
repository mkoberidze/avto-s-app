<?php

namespace App\Actions\Orders;

use Illuminate\Http\UploadedFile;

/**
 * A validated order request.
 */
final class OrderSubmission
{
    /**
     * @param  array<int, int>  $quantities  product id => quantity
     */
    public function __construct(
        public readonly array $quantities,
        public readonly string $customerName,
        public readonly string $address,
        public readonly ?string $comment,
        public readonly int $expectedTotalCents,
        public readonly string $promoCode = '',
        public readonly ?string $promoVisitKey = null,
        public readonly ?string $clientToken = null,
        public readonly ?UploadedFile $attachment = null,
    ) {}
}
