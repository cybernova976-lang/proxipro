<?php

namespace App\Http\Controllers;

use App\Services\GuestPresence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class GuestPresenceController extends Controller
{
    public function __invoke(Request $request): Response
    {
        if (! GuestPresence::allowed($request)) {
            return response()->noContent(403);
        }
        $rules = [
            'page' => ['required', 'string', Rule::in(array_keys(GuestPresence::pages()))],
            'tab_id' => ['required', 'uuid'],
            'sequence' => ['required', 'integer', 'between:1,2147483647'],
            'active' => ['required', 'boolean'],
        ];
        $validator = Validator::make($request->all(), $rules);
        if (array_diff(array_keys($request->all()), array_keys($rules)) || $validator->fails()) {
            return response()->noContent(422);
        }

        GuestPresence::signal($request, $validator->validated());

        return response()->noContent();
    }
}
