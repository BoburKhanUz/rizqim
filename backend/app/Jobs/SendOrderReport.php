<?php

namespace App\Jobs;

use App\Services\Order\OrderReportService;
use App\Services\Telegram\TelegramBotApi;
use App\Services\Telegram\TelegramText;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;

/**
 * An owner's/manager's orders report, built by the worker as of the time it was requested and sent to Telegram
 * as a CSV document (retried like any other Telegram call). It goes to the queue in config('orders.reports.queue'),
 * which a worker of its own serves, so a long report never delays the Telegram alerts on the default queue.
 */
class SendOrderReport extends SendTelegramRequest
{
    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(
        public int $storeId,
        public ?int $branchId,
        public string $timeframe,
        public ?string $startDate,
        public ?string $endDate,
        int|string $chatId,
        public CarbonImmutable $asOf,
        public bool $withCustomer = false,
    ) {
        parent::__construct('sendDocument', ['chat_id' => $chatId]);

        $this->onQueue((string) config('orders.reports.queue', 'reports'));
    }

    protected function send(TelegramBotApi $telegram): Response
    {
        $response = $this->document($telegram, marks: true);

        // Not delivered for its caption's marks: once more without them (the file is written anew, it was read as it went)
        return $telegram->refusedForMarks($response) ? $this->document($telegram, marks: false) : $response;
    }

    private function document(TelegramBotApi $telegram, bool $marks): Response
    {
        $reports = app(OrderReportService::class);
        $report = $reports->build($this->storeId, $this->branchId, $this->timeframe, $this->startDate, $this->endDate, $this->asOf, $this->withCustomer);

        // The CSV stream is read as the request is sent; PHP closes it (and drops its temporary file) once the request
        // no longer holds it
        $params = $report['caption']->options(['chat_id' => $this->params['chat_id'], 'caption' => (string) $report['caption']]);

        return $telegram->call('sendDocument', $marks ? $params : TelegramText::withoutMarks($params) ?? $params, [
            'name' => 'document',
            'contents' => $report['csv'],
            'filename' => $reports->filename($this->timeframe, $this->asOf),
        ]);
    }
}
