<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\WhatsAppWebhookEvent;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use JsonException;

class LogsController extends Controller
{
    private const array PAGE_SIZES = ['10', '25', '50', '100'];

    public function __invoke(Request $request): View|RedirectResponse
    {
        $source = $request->query('source') === 'meta' ? 'meta' : 'webhooks';
        $errorsOnly = $request->query('errors') === '1';
        $pageSizes = self::PAGE_SIZES;
        $requestedSize = $request->query('per_page');
        $perPage = in_array($requestedSize, $pageSizes, true) ? $requestedSize : '50';

        $query = $source === 'meta'
            ? DB::table('whatsapp_api_requests')->when($errorsOnly, fn ($query) => $query
                ->where(fn ($query) => $query->whereNull('http_status')->orWhereNotBetween('http_status', [200, 299])))
            : WhatsAppWebhookEvent::query()->select(['id', 'event_type', 'created_at', 'processed_at', 'failed_at'])
                ->when($errorsOnly, fn ($query) => $query->whereNull('processed_at')->whereNotNull('failed_at'));

        $logs = $query->latest('id')->paginate((int) $perPage)->appends([
            'source' => $source,
            'errors' => $errorsOnly ? '1' : null,
            'per_page' => $perPage,
        ]);

        if ($logs->currentPage() > $logs->lastPage()) {
            return redirect()->to($logs->url($logs->lastPage()));
        }

        return view('pages.logs', compact('source', 'errorsOnly', 'pageSizes', 'perPage', 'logs'));
    }

    public function showPayload(WhatsAppWebhookEvent $webhook): Response
    {
        $payload = $webhook->payload_json;

        try {
            $decoded = json_decode($payload, flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            $payload = json_encode($decoded, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        } catch (JsonException) {
            // Keep the original body available when it cannot be formatted as JSON.
        }

        return response($payload, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function destroy(): RedirectResponse
    {
        $deleted = DB::transaction(function (): int {
            $requests = DB::table('whatsapp_api_requests');
            $processedWebhooks = WhatsAppWebhookEvent::query()->whereNotNull('processed_at');
            $lastRequestId = $requests->max('id') ?? 0;
            $lastProcessedWebhookId = $processedWebhooks->max('id') ?? 0;

            $deletedRequests = $requests->where('id', '<=', $lastRequestId)->delete();
            $deletedWebhooks = $processedWebhooks->where('id', '<=', $lastProcessedWebhookId)->delete();

            return $deletedRequests + $deletedWebhooks;
        }, attempts: 3);

        return redirect()->route('logs.index')->with('logs_deleted', $deleted);
    }
}
