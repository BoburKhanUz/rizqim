<?php

namespace App\Domain\Fiscal\Ofd\Emulator;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use stdClass;

/**
 * A stand-in for the OFD server (spec 6): takes the DER document, answers in the spec's JSON shapes with the spec's
 * codes, and remembers what it accepted in the default cache store (array in tests, Redis on staging). Its receipts
 * are not fiscal: the links point at a domain that never resolves.
 */
class OfdEmulator
{
    public const QR_URL = 'https://fiscal-sandbox.invalid/check';

    private const PREFIX = 'ofd-emulator:';

    private const TTL_SECONDS = 2_592_000;

    private const LOCK_SECONDS = 10;

    public function __construct(private readonly EmulatorCa $ca) {}

    public function ca(): EmulatorCa
    {
        return $this->ca;
    }

    /**
     * POST /emp/v3/receipt
     *
     * @return array<string, int|string>
     */
    public function receipt(string $der): array
    {
        if ($fault = $this->takeFault()) {
            return $fault;
        }

        $context = [];
        try {
            $document = SignedDocument::open($der, $this->ca);
            $context['TerminalID'] = $document->terminalId;
            $receipt = ReceiptRules::decode($document->content);
            if (is_int($receipt->ReceiptSeq ?? null)) {
                $context['ReceiptSeq'] = $receipt->ReceiptSeq;
            }
            ReceiptRules::structure($receipt);

            return $this->locked(fn () => $this->accept($document, $receipt));
        } catch (OfdEmulatorError $e) {
            return ['Code' => $e->ofdCode, 'Message' => $e->getMessage()] + $context;
        }
    }

    /**
     * POST /emp/v3/dreport
     *
     * @return array<string, int|string>
     */
    public function dailyReport(string $der): array
    {
        if ($fault = $this->takeFault()) {
            return $fault;
        }

        try {
            $document = SignedDocument::open($der, $this->ca);
            $report = ReceiptRules::decode($document->content);
            ReceiptRules::report($report);
            Cache::put($this->reportKey($document->terminalId, $report->ReportDate), json_decode($document->content, true), self::TTL_SECONDS);

            return ['Code' => 0, 'Message' => 'accepted', 'TerminalID' => $document->terminalId, 'ReportDate' => $report->ReportDate];
        } catch (OfdEmulatorError $e) {
            return ['Code' => $e->ofdCode, 'Message' => $e->getMessage()];
        }
    }

    /**
     * What was accepted under this number.
     *
     * @return array{hash: string, answer: array<string, int|string>, data: array<string, mixed>, refunded: int}|null
     */
    public function accepted(string $terminalId, int $receiptSeq): ?array
    {
        return Cache::get($this->receiptKey($terminalId, $receiptSeq));
    }

    /** @return array<string, mixed>|null the last daily report accepted for the date (Y-m-d) */
    public function reportFor(string $terminalId, string $date): ?array
    {
        return Cache::get($this->reportKey($terminalId, $date));
    }

    /** The next $times documents are answered with this code, whatever they hold (1, 4, 11: the retryable ones). */
    public function fail(int $code, int $times = 1): void
    {
        Cache::put(self::PREFIX . 'fault', ['code' => $code, 'times' => $times], self::TTL_SECONDS);
    }

    /** The next document is processed as usual, but its answer never reaches the sender. */
    public function loseNextAnswer(): void
    {
        Cache::put(self::PREFIX . 'lose', true, self::TTL_SECONDS);
    }

    /** For the transports: whether the answer just produced must be dropped. */
    public function takeLostAnswer(): bool
    {
        return (bool) Cache::pull(self::PREFIX . 'lose');
    }

    /** Receipts with this MXIK code are refused with code 30. */
    public function rejectMxik(string $code): void
    {
        Cache::put(self::PREFIX . 'unknown-mxik', [...$this->unknownMxik(), $code], self::TTL_SECONDS);
    }

    /** @return array<string, int|string>|null */
    private function takeFault(): ?array
    {
        $fault = Cache::get(self::PREFIX . 'fault');
        if ($fault === null) {
            return null;
        }
        if ($fault['times'] > 1) {
            $this->fail($fault['code'], $fault['times'] - 1);
        } else {
            Cache::forget(self::PREFIX . 'fault');
        }

        return ['Code' => $fault['code'], 'Message' => 'emulated fault'];
    }

    /**
     * @return array<string, int|string>
     *
     * @throws OfdEmulatorError
     */
    private function accept(SignedDocument $document, stdClass $receipt): array
    {
        $terminalId = $document->terminalId;
        $seq = $receipt->ReceiptSeq;
        $hash = hash('sha256', $document->content);

        // The pair (VFM, ReceiptSeq) is the receipt: the same content again gets the first answer, however old it is
        if ($first = $this->accepted($terminalId, $seq)) {
            if ($first['hash'] !== $hash) {
                throw new OfdEmulatorError(10, "ReceiptSeq {$seq} is already used by another receipt");
            }

            return $first['answer'];
        }

        ReceiptRules::values($receipt, $this->unknownMxik());
        $time = ReceiptRules::time($receipt->Time);
        ReceiptRules::sum($receipt);
        $total = $receipt->ReceivedCash + $receipt->ReceivedCard;

        $original = null;
        if (isset($receipt->RefundInfo)) {
            $original = $this->original($receipt->RefundInfo, $receipt->ReceiptType);
            if ($original['entry']['refunded'] + $total > $original['entry']['data']['total']) {
                throw new OfdEmulatorError(10, 'the refunds exceed the original receipt');
            }
        }
        if (isset($receipt->SaleReceiptInfo)) {
            $this->original($receipt->SaleReceiptInfo, 0);
        }

        $sale = $receipt->ReceiptType === 0;
        $dateTime = $time->format('YmdHis');
        // 12 digits out of (VFM, number, content); an advance or credit receipt has none (spec 6.2.1)
        $fiscalSign = $sale
            ? str_pad((string) (hexdec(substr(hash('sha256', "{$terminalId}|{$seq}|{$hash}"), 0, 12)) % 1_000_000_000_000), 12, '0', STR_PAD_LEFT)
            : '';

        $answer = ['Code' => 0, 'Message' => 'accepted', 'TerminalID' => $terminalId, 'ReceiptSeq' => $seq]
            + ($sale ? ['DateTime' => $dateTime] : [])
            + [
                'FiscalSign' => $fiscalSign,
                'QRCodeURL' => self::QR_URL . '?' . http_build_query(['t' => $terminalId, 'r' => $seq, 'c' => $dateTime, 's' => $fiscalSign]),
            ];

        Cache::put($this->receiptKey($terminalId, $seq), [
            'hash' => $hash,
            'answer' => $answer,
            'data' => [
                'type' => $receipt->ReceiptType,
                'is_refund' => $receipt->IsRefund,
                'date_time' => $dateTime,
                'fiscal_sign' => $fiscalSign,
                'total' => $total,
                'json' => $document->content,
            ],
            'refunded' => 0,
        ], self::TTL_SECONDS);

        if ($original !== null) {
            $original['entry']['refunded'] += $total;
            Cache::put($original['key'], $original['entry'], self::TTL_SECONDS);
        }

        return $answer;
    }

    /**
     * The accepted sale (not refund) of the given type that RefundInfo / SaleReceiptInfo names.
     *
     * @return array{key: string, entry: array{hash: string, answer: array<string, int|string>, data: array<string, mixed>, refunded: int}}
     *
     * @throws OfdEmulatorError
     */
    private function original(stdClass $reference, int $type): array
    {
        $entry = preg_match('/^\d{1,12}$/D', $reference->ReceiptSeq) === 1
            ? $this->accepted($reference->TerminalID, (int) $reference->ReceiptSeq)
            : null;
        if ($entry === null) {
            throw new OfdEmulatorError(12, "receipt {$reference->TerminalID}/{$reference->ReceiptSeq} is not found");
        }
        $data = $entry['data'];
        if ($data['is_refund'] !== 0 || $data['type'] !== $type) {
            throw new OfdEmulatorError(10, 'the referenced receipt is not a receipt of this kind');
        }
        if ($reference->DateTime !== $data['date_time'] || ($reference->FiscalSign ?? '') !== $data['fiscal_sign']) {
            throw new OfdEmulatorError(10, 'DateTime or FiscalSign differ from the referenced receipt');
        }

        return ['key' => $this->receiptKey($reference->TerminalID, (int) $reference->ReceiptSeq), 'entry' => $entry];
    }

    /** @return list<string> */
    private function unknownMxik(): array
    {
        return Cache::get(self::PREFIX . 'unknown-mxik', []);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function locked(callable $work): mixed
    {
        $store = Cache::getStore();

        return $store instanceof LockProvider
            ? $store->lock(self::PREFIX . 'lock', self::LOCK_SECONDS)->block(self::LOCK_SECONDS, $work)
            : $work();
    }

    private function receiptKey(string $terminalId, int $seq): string
    {
        return self::PREFIX . "receipt:{$terminalId}:{$seq}";
    }

    private function reportKey(string $terminalId, string $date): string
    {
        return self::PREFIX . "report:{$terminalId}:{$date}";
    }
}
