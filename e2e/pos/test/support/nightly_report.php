<?php

/**
 * Wave R (e2e/pos/test/full_day_stock_test.dart): sends one store's nightly owner report for one business day through
 * the REAL job (App\Jobs\SendOwnerDailyReport: the day report, then the profit message, then the stock message), with
 * only the Telegram Bot API faked, and prints what would have reached Telegram as JSON:
 *
 *   {"status": "sent", "error": null, "messages": [{"chat_id": "...", "text": "..."}, ...]}
 *
 * The stack has no bot token and the job talks to api.telegram.org itself, so this is the one way to see the messages
 * the owner would get. Run by the test with the stack's own environment (support/backend.dart, `phpScript`), from
 * the backend directory:
 *
 *   php nightly_report.php <store id> <business date YYYY-MM-DD>
 *
 * It writes one owner_report_runs row (the dispatcher's own insert), as `reports:dispatch-daily` does at the send time.
 */

use App\Jobs\SendOwnerDailyReport;
use App\Models\OwnerReportRun;
use App\Services\Telegram\TelegramBotApi;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (!$app->environment('e2e')) {
    fwrite(STDERR, "nightly_report.php is for the e2e stack only\n");
    exit(2);
}
[$storeId, $date] = [(int) ($argv[1] ?? 0), (string) ($argv[2] ?? '')];

// Not a real token: every call to the Bot API is answered here
config(['services.telegram.bot_token' => 'pos-e2e-fake-bot']);
Http::preventStrayRequests();
Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);

$now = now()->format('Y-m-d H:i:s');
DB::table('owner_report_runs')->insertOrIgnore([
    'store_id' => $storeId,
    'business_date' => $date,
    'status' => OwnerReportRun::PENDING,
    'due_at' => $now,
    'created_at' => $now,
    'updated_at' => $now,
]);
$run = OwnerReportRun::where('store_id', $storeId)->where('business_date', $date)->firstOrFail();

(new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, $storeId, $date, (int) $run->id))->handle(app(TelegramBotApi::class));

$run->refresh();
$messages = [];
foreach (Http::recorded() as [$request]) {
    /** @var Request $request */
    $messages[] = ['chat_id' => (string) $request['chat_id'], 'text' => (string) $request['text']];
}
echo json_encode(['status' => (string) $run->status, 'error' => $run->error, 'messages' => $messages], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
