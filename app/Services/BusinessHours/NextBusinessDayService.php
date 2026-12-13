<?php

namespace App\Services\BusinessHours;

use Carbon\Carbon;

class NextBusinessDayService
{
    public function __construct(
        private BusinessHoursService $hoursService,
    ) {}

    public function calculate(Carbon $from): Carbon
    {
        return $this->hoursService->nextBusinessOpeningAfter($from);
    }

    public function getHumanReadableSchedule(): string
    {
        $days = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];

        return '';
    }
}
