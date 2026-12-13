<?php

namespace App\Http\Controllers\Dashboard;

use App\Services\Dashboard\OperatorPresence;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OperatorPresenceController
{
    public function __invoke(Request $request, OperatorPresence $presence): Response
    {
        $data = $request->validate([
            'tab' => ['required', 'uuid'],
            'focused' => ['required', 'boolean'],
        ]);

        $presence->report($request->user()->id, $request->session()->getId(), $data['tab'], (bool) $data['focused']);

        return response()->noContent();
    }
}
