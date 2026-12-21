<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListMessagesRequest;
use App\Http\Requests\Admin\UpdateMessageRequest;
use App\Http\Resources\Admin\ContactMessageResource;
use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;

class MessageController extends Controller
{
    public function index(ListMessagesRequest $request): JsonResponse
    {
        $page = $request->page();
        $perPage = $request->perPage();
        $handled = $request->handled();

        $query = ContactMessage::query()->when($handled !== null, fn ($query) => $query->where('handled', $handled));

        return response()->json([
            'messages' => ContactMessageResource::collection((clone $query)->latest('id')->forPage($page, $perPage)->get()),
            'total' => $query->count(),
            'page' => $page,
            'per_page' => $perPage,
        ]);
    }

    public function update(UpdateMessageRequest $request, ContactMessage $message): ContactMessageResource
    {
        $message->update($request->validated());

        return new ContactMessageResource($message);
    }
}
