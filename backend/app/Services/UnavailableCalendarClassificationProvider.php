<?php

namespace App\Services;

use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class UnavailableCalendarClassificationProvider implements CalendarClassificationProvider
{
    public function forDate(string $date): array
    {
        throw new ServiceUnavailableHttpException(null, 'Calendar classification is unavailable until the holiday and closure calendar is configured.');
    }
}
