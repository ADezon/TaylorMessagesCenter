<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Dashboard\WhatsAppHealth;
use App\Services\WhatsApp\WhatsAppClient;
use Illuminate\Http\RedirectResponse;

class RefreshWhatsAppHealthController extends Controller
{
    public function __invoke(WhatsAppHealth $health, WhatsAppClient $client): RedirectResponse
    {
        $health->refreshMeta($client);

        return redirect()->route('dashboard');
    }
}
