<?php

namespace App\Http\Responses;

use App\Enums\OperatorStatus as OperatorStatusEnum;
use App\Events\OperatorStatusChanged;
use App\Http\Responses\Concerns\RedirectsToCurrentTeam;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse implements LoginResponseContract
{
    use RedirectsToCurrentTeam;

    public function toResponse($request): Response
    {
        $user = $request->user();

        if ($user) {
            $user->operatorStatus()->firstOrCreate(
                ['user_id' => $user->id],
                [
                    'status' => OperatorStatusEnum::Available,
                    'last_seen_at' => now(),
                ],
            );

            try {
                OperatorStatusChanged::dispatch($user);
            } catch (\Exception $e) {
                logger()->warning('Failed to broadcast OperatorStatusChanged: '.$e->getMessage());
            }
        }

        return $request->wantsJson()
            ? new JsonResponse(['two_factor' => false], 200)
            : redirect()->intended(route('dashboard'));
    }
}
