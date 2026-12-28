<?php

use App\Models\EmergencyReplacementOffer;
use App\Models\User;
use App\Services\CalendarClassificationProvider;
use App\Services\EmergencyReplacementService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\HttpException;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(CalendarClassificationProvider::class, fn () => new class implements CalendarClassificationProvider
{
    public function forDate(string $date): array
    {
        $dayClass = Carbon::parse($date)->isWeekend() ? 'weekend_holiday' : 'weekday';

        return ['day_class' => $dayClass, 'metadata' => ['classification' => $dayClass, 'underlying_day_class' => $dayClass, 'is_public_holiday' => false, 'public_holiday_name' => null, 'closure' => ['is_closed' => false], 'automatic_generation_allowed' => true]];
    }
});

$actor = User::query()->findOrFail((int) $argv[1]);
$offer = EmergencyReplacementOffer::query()->findOrFail((int) $argv[2]);

try {
    $result = app(EmergencyReplacementService::class)->decide($offer, 'approve', $actor);
    fwrite(STDOUT, json_encode(['status' => $result['http_status'], 'chain' => $result['data']['chain']['status']], JSON_THROW_ON_ERROR));
} catch (HttpException $exception) {
    fwrite(STDOUT, json_encode(['status' => $exception->getStatusCode()], JSON_THROW_ON_ERROR));
}
