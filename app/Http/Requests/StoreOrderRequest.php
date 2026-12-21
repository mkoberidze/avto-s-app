<?php

namespace App\Http\Requests;

use App\Actions\Orders\OrderSubmission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\UploadedFile;

class StoreOrderRequest extends FormRequest
{
    public const MAX_QUANTITY = 99;

    /**
     * Allowed attachment extensions => accepted MIME types (null = not checked).
     */
    private const ATTACHMENT_TYPES = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'dwg' => null,
    ];

    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:500'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'client_token' => ['nullable', 'string', 'max:64'],
            'promo_code' => ['nullable', 'string', 'max:32'],
            'promo_visit_key' => ['nullable', 'string', 'size:64', 'regex:/^[a-f0-9]+$/i'],
            'expected_total' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'attachment' => ['sometimes', 'file', 'max:20480'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_QUANTITY],
        ];
    }

    /**
     * The attachment type check answers with {"message": "..."} only, after
     * the regular validation passed.
     */
    protected function passedValidation(): void
    {
        $file = $this->file('attachment');
        if ($file instanceof UploadedFile && ($error = $this->attachmentError($file)) !== null) {
            throw new HttpResponseException(response()->json(['message' => $error], 422));
        }
    }

    private function attachmentError(UploadedFile $file): ?string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (! array_key_exists($extension, self::ATTACHMENT_TYPES)) {
            return 'The attachment must be a file of type: '.implode(', ', array_keys(self::ATTACHMENT_TYPES)).'.';
        }

        $mimes = self::ATTACHMENT_TYPES[$extension];
        if ($mimes !== null && ! in_array((string) $file->getMimeType(), $mimes, true)) {
            return 'The attachment file type is invalid.';
        }

        return null;
    }

    /**
     * Quantities per product id, duplicate lines merged (capped at MAX_QUANTITY).
     *
     * @return array<int, int>
     */
    public function quantities(): array
    {
        $merged = [];
        foreach ($this->validated('items') as $line) {
            $productId = (int) $line['product_id'];
            $merged[$productId] = min(self::MAX_QUANTITY, ($merged[$productId] ?? 0) + (int) $line['quantity']);
        }

        return $merged;
    }

    public function clientToken(): ?string
    {
        $token = $this->validated('client_token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    public function promoCode(): string
    {
        return trim((string) $this->validated('promo_code'));
    }

    public function expectedTotalCents(): int
    {
        return (int) round((float) $this->validated('expected_total') * 100);
    }

    public function toSubmission(): OrderSubmission
    {
        $comment = $this->validated('comment');
        $visitKey = $this->validated('promo_visit_key');

        return new OrderSubmission(
            quantities: $this->quantities(),
            customerName: $this->validated('customer_name'),
            address: $this->validated('address'),
            comment: $comment,
            expectedTotalCents: $this->expectedTotalCents(),
            promoCode: $this->promoCode(),
            promoVisitKey: is_string($visitKey) && $visitKey !== '' ? $visitKey : null,
            clientToken: $this->clientToken(),
            attachment: $this->file('attachment'),
        );
    }
}
