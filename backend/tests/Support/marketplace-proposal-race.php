<?php

use App\Models\User;
use App\Services\CalendarClassificationProvider;
use App\Services\ShiftMarketplaceService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
Carbon::setTestNow('2027-01-01 08:00:00 Europe/Bucharest');
$app->bind(CalendarClassificationProvider::class, fn () => new class implements CalendarClassificationProvider
{
    public function forDate(string $date): array
    {
        $dayClass = Carbon::parse($date)->isWeekend() ? 'weekend_holiday' : 'weekday';

        return ['day_class' => $dayClass, 'metadata' => ['classification' => $dayClass, 'underlying_day_class' => $dayClass, 'is_public_holiday' => false, 'public_holiday_name' => null, 'closure' => ['is_closed' => false], 'automatic_generation_allowed' => true]];
    }
});

$actor = User::query()->findOrFail((int) $argv[1]);
try {
    $result = $app->make(ShiftMarketplaceService::class)->propose($actor, $argv[2], (int) $argv[3], $argv[4]);
    fwrite(STDOUT, ($result['http_status'] ?? 201) === 201 ? "created\n" : "closed\n");
    exit(($result['http_status'] ?? 201) === 201 ? 0 : 2);
} catch (HttpExceptionInterface $exception) {
    fwrite(STDOUT, ($exception->getStatusCode() === 409 ? 'conflict: ' : 'http-error: ').$exception->getMessage()."\n");
    exit($exception->getStatusCode() === 409 ? 2 : 3);
}
