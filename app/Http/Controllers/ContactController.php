<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreContactMessageRequest;
use App\Models\ContactMessage;
use App\Services\Sms\AdminNotifier;
use Illuminate\Http\JsonResponse;

class ContactController extends Controller
{
    /**
     * Throttled by the "contact" limiter (routes/api.php).
     */
    public function store(StoreContactMessageRequest $request, AdminNotifier $notifier): JsonResponse
    {
        if ($request->isHoneypot()) {
            return response()->json(['status' => 'ok'], 201);
        }

        $message = ContactMessage::query()->create([
            'name' => trim($request->validated('name')),
            'phone' => $request->phone(),
            'email' => $request->validated('email') ?: null,
            'message' => $request->validated('message'),
            'handled' => false,
            'ip' => $request->ip(),
        ]);

        $notifier->notifyAfterResponse("ახალი შეტყობინება: {$message->name}, {$message->phone}");

        return response()->json(['status' => 'ok'], 201);
    }
}
