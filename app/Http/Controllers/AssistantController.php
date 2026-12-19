<?php

namespace App\Http\Controllers;

use App\Support\SystemAssistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssistantController extends Controller
{
    public function ask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:500'],
        ]);

        return response()->json(
            SystemAssistant::answer($request->user(), $validated['question'])
        );
    }
}
