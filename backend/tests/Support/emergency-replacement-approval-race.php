<?php

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
$app->bind(App\Services\CalendarClassificationProvider::class, fn () => new class implements App\Services\CalendarClassificationProvider
{
    public function forDate(string $date): array
    {
        $dayClass = Illuminate\Support\Carbon::parse($date)->isWeekend() ? 'weekend_holiday' : 'weekday';
        return ['day_class' => $dayClass, 'metadata' => ['classification' => $dayClass, 'underlying_day_class' => $dayClass, 'is_public_holiday' => false, 'public_holiday_name' => null, 'closure' => ['is_closed' => false], 'automatic_generation_allowed' => true]];
    }
});

$actor = App\Models\User::query()->findOrFail((int) $argv[1]);
$offer = App\Models\EmergencyReplacementOffer::query()->findOrFail((int) $argv[2]);

try {
    $result = app(App\Services\EmergencyReplacementService::class)->decide($offer, 'approve', $actor);
    fwrite(STDOUT, json_encode(['status' => $result['http_status'], 'chain' => $result['data']['chain']['status']], JSON_THROW_ON_ERROR));
} catch (Symfony\Component\HttpKernel\Exception\HttpException $exception) {
    fwrite(STDOUT, json_encode(['status' => $exception->getStatusCode()], JSON_THROW_ON_ERROR));
}
