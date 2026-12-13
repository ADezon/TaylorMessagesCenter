<?php

namespace App\Livewire\Dashboard;

use App\Enums\ConversationLanguage;
use App\Enums\OperatorStatus;
use App\Models\User;
use App\Services\Dashboard\DashboardMetrics;
use App\Services\Dashboard\WhatsAppHealth;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts.app', ['title' => 'Dashboard'])]
class OperatorDashboard extends Component
{
    /** @var array<string, string> */
    public const array MANUAL_STATES = [
        'available' => 'Disponible',
        'busy' => 'Ocupado',
        'away' => 'Ausente',
    ];

    #[Locked]
    public int $range = 7;

    public string $language = 'all';

    /** @return array<string, string> */
    public function getListeners(): array
    {
        return [
            'echo-private:conversations,NewIncomingConversation' => '$refresh',
            'echo-private:conversations,NewIncomingMessage' => '$refresh',
            'echo-private:conversations,ConversationTaken' => '$refresh',
            'echo-private:conversations,ConversationClosed' => '$refresh',
            'echo-private:conversations,ConversationUpdated' => '$refresh',
        ];
    }

    public function setRange(int $range): void
    {
        abort_unless(in_array($range, [7, 30, 90], true), 422);
        abort_if($this->user()->isOperator(), 403);

        $this->range = $range;
    }

    public function setManualStatus(string $status): void
    {
        $user = $this->user();
        abort_unless($user->isOperator(), 403);
        abort_unless(isset(self::MANUAL_STATES[$status]), 422);

        $saved = $user->operatorStatus()->updateOrCreate(
            ['user_id' => $user->id],
            ['status' => OperatorStatus::from($status)],
        );
        $user->setRelation('operatorStatus', $saved);
    }

    public function render(DashboardMetrics $metrics, WhatsAppHealth $health): View
    {
        $user = $this->user();
        $analytic = $user->isAdmin() || $user->isSupervisor();
        $data = [
            'analytic' => $analytic,
            'queue' => $metrics->queue($user, todayOnly: ! $analytic),
            'team' => $metrics->team($user, $analytic, $this->range),
            'health' => $health->summary($user, $analytic),
            'manualLabels' => self::MANUAL_STATES,
        ];

        if ($analytic) {
            $data += Cache::remember("dashboard:analytics:v2:{$this->range}", 20, fn (): array => [
                'volume' => $metrics->volume($this->range),
                ...$metrics->breakdown($this->range),
            ]);
            $data['history'] = $metrics->queueHistory($user, $this->range);
            $data['pendingWait'] = $metrics->pendingWait();
        } else {
            $unanswered = $metrics->myUnanswered($user);
            $data += [
                'name' => $user->name,
                'manual' => $user->operatorStatus?->status?->value,
                'unansweredCount' => (clone $unanswered)->count(),
                'unanswered' => $unanswered->limit(5)->get(),
                'recent' => $metrics->recent($user, $this->language),
                'languageOptions' => ConversationLanguage::cases(),
                'activity' => $metrics->personalActivity($user),
            ];
        }

        return view('livewire.dashboard.operator-dashboard', $data);
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User && ($user->isOperator() || $user->isAdmin() || $user->isSupervisor()), 403);

        return $user;
    }
}
