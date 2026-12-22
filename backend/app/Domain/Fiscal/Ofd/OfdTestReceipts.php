<?php

namespace App\Domain\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalDocument;
use App\Domain\Fiscal\FiscalLine;
use App\Domain\Fiscal\FiscalPayment;
use App\Domain\Fiscal\FiscalPaymentForm;
use App\Domain\Fiscal\FiscalReceiptStatus;
use App\Domain\Fiscal\FiscalReceiptType;
use App\Domain\Fiscal\FiscalService;
use App\Domain\Fiscal\FiscalSettings;
use App\Domain\Fiscal\FiscalVat;
use App\Domain\Fiscal\Gateways\FiscalGatewayException;
use App\Domain\Fiscal\TaxRegime;
use App\Models\FiscalReceipt;
use App\Models\OfdMarketplaceReceipt;
use App\Models\OfdTerminal;
use App\Models\Product;
use App\Models\Store;
use App\Support\Money;
use App\Support\Quantity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Wave F: the receipt samples the OFD's conclusion asks for (technical instruction v6.5, 4.2.1-4.2.6): a sale, its
 * refund, an advance, its refund, a credit receipt (with the sale on credit it pays off) and its refund, issued on the
 * active VFM of a non-production environment for one demo store (`php artisan ofd:test-receipts`).
 *
 * The first samples are ordinary receipts through FiscalService::issueWith, exactly as an order's receipt is issued.
 * The refund of a credit receipt (4.2.6) cannot be written as a FiscalDocument: the validator, rightly for the tills,
 * refuses a refund of a credit receipt. That one sample is therefore built here from the credit receipt's own signed
 * JSON (IsRefund 1, RefundInfo naming the credit receipt, the same SaleReceiptInfo and lines), numbered through
 * OfdTerminals::allocate and sent with the same signer and client. It has a journal row (it counts in the daily
 * report, as it does at the OFD) and no fiscal_receipts row. Nothing in the tills' validation is loosened and nothing
 * outside this class can issue such a receipt.
 *
 * Refused in the `production` environment: these are samples, not sales. Every row they write is non_fiscal from the
 * moment it is written (FiscalService marks a receipt of a non-production environment so), and the command asks the
 * operator to confirm that the store is a demo store (--force): stores carry no such mark of their own.
 */
class OfdTestReceipts
{
    public const SAMPLES = ['sale', 'sale_refund', 'advance', 'advance_refund', 'credit_sale', 'credit', 'credit_refund'];

    public function __construct(
        private readonly FiscalService $fiscal,
        private readonly OfdTerminals $terminals,
        private readonly OfdReceiptMapper $mapper,
        private readonly OfdSigner $signer,
        private readonly OfdClient $client,
    ) {}

    /**
     * Issues the samples in order and returns what happened to each; stops at the first one the OFD did not accept
     * (the later ones refer to the earlier ones).
     *
     * @param  array{mxik?: string|null, package?: string|null, name?: string|null}  $line  the sale line, when the
     *                                                                                      store's menu should not be used
     * @return list<array{sample: string, title: string, ok: bool, status: string, receipt_uuid: string|null, terminal_id: string|null, receipt_seq: int|null, fiscal_sign: string|null, qr_url: string|null, error: string|null, request: array<string, mixed>|null, answer: array<string, mixed>|null}>
     *
     * @throws InvalidArgumentException with an Uzbek text when the samples cannot be issued at all
     */
    public function run(Store $store, array $line = []): array
    {
        $environment = OfdMarketplace::environment();
        if (OfdMarketplace::isFiscal($environment)) {
            throw new InvalidArgumentException("Sinov cheklari production muhitida chiqarilmaydi (OFD_MARKETPLACE_ENV={$environment}): ular haqiqiy fiskal chek bo'lib qoladi.");
        }
        $terminal = $this->terminals->active($environment);
        if ($terminal === null || !$terminal->isValidAt()) {
            throw new InvalidArgumentException("\"{$environment}\" muhiti uchun amal qilayotgan faol VFM yo'q: ofd:cert:install, so'ng ofd:cert:activate.");
        }
        $tin = OfdReadiness::komitentId($store);
        if ($tin === null) {
            throw new InvalidArgumentException("Ovqatxonaning STIRi (yoki JShShIR) ko'rsatilmagan: chekda komitent bo'lmaydi.");
        }

        $rate = TaxRegime::ofStore($store->tax_regime)->defaultVatRate();
        $dish = $this->dishLine($store, $line, $tin, $rate);
        $fallbackPackage = (string) $dish('1000')->packageCode;
        $deposit = $this->chargeLine($store, 'deposit', $tin, $rate, $fallbackPackage);
        $credit = $this->chargeLine($store, 'credit', $tin, $rate, $fallbackPackage);

        $run = 'ofd-test:' . now()->format('YmdHis') . '-' . Str::lower(Str::random(6));
        $results = [];
        // An object, not an array: the steps below are built before the receipts they refer to exist
        /** @var \ArrayObject<string, string> $issued */
        $issued = new \ArrayObject;

        $steps = [
            'sale' => ['Sotuv cheki (4.2.1)', fn () => $this->document($store, FiscalReceiptType::SALE, $dish('25000'), [$this->card('25000', "{$run}-1")], "{$run}:sale")],
            'sale_refund' => ['Sotuv chekini qaytarish (4.2.2)', fn () => $this->document($store, FiscalReceiptType::REFUND, $dish('25000'), [$this->card('25000', "{$run}-1")], "{$run}:sale-refund", $issued['sale'])],
            'advance' => ['Avans cheki (4.2.3)', fn () => $this->document($store, FiscalReceiptType::ADVANCE, $deposit('10000'), [$this->card('10000', "{$run}-2")], "{$run}:advance")],
            'advance_refund' => ['Avans chekini qaytarish (4.2.4)', fn () => $this->document($store, FiscalReceiptType::REFUND, $deposit('10000'), [$this->card('10000', "{$run}-2")], "{$run}:advance-refund", $issued['advance'])],
            // The sale a credit receipt pays off: 10 000 received now, 20 000 on credit
            'credit_sale' => ['Kreditga sotuv cheki (4.2.5 uchun asos)', fn () => $this->document($store, FiscalReceiptType::SALE, $dish('30000'), [
                $this->card('10000', "{$run}-3"),
                new FiscalPayment(FiscalPaymentForm::CASH, Money::of('20000'), credit: true),
            ], "{$run}:credit-sale")],
            'credit' => ['Kredit cheki (4.2.5)', fn () => $this->document($store, FiscalReceiptType::CREDIT, $credit('5000'), [$this->card('5000', "{$run}-4")], "{$run}:credit", $issued['credit_sale'])],
        ];

        foreach ($steps as $sample => [$title, $build]) {
            $result = $this->issue($sample, $title, $build());
            $results[] = $result;
            if (!$result['ok']) {
                return $results;
            }
            $issued[$sample] = (string) $result['receipt_uuid'];
        }

        $results[] = $this->creditRefund($store, $terminal, $issued['credit']);

        return $results;
    }

    /**
     * Writes each sample's signed JSON and the OFD's answer, and a summary, into $directory (created 0700). Returns
     * the files written.
     *
     * @param  list<array<string, mixed>>  $results  run()'s result
     * @return list<string>
     */
    public function save(array $results, string $directory): array
    {
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException("Papka yaratilmadi: {$directory}");
        }

        $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $files = [];
        $summary = [];
        foreach ($results as $index => $result) {
            $base = sprintf('%s/%02d-%s', rtrim($directory, '/'), $index + 1, $result['sample']);
            if ($result['request'] !== null) {
                file_put_contents($files[] = "{$base}.request.json", json_encode($result['request'], $flags) . "\n");
            }
            if ($result['answer'] !== null) {
                file_put_contents($files[] = "{$base}.answer.json", json_encode($result['answer'], $flags) . "\n");
            }
            $summary[] = array_diff_key($result, ['request' => true, 'answer' => true]);
        }
        file_put_contents($files[] = rtrim($directory, '/') . '/summary.json', json_encode([
            'environment' => OfdMarketplace::environment(),
            'vat_rule' => self::vatRule(),
            'generated_at' => CarbonImmutable::now(OfdMarketplace::timezone())->toIso8601String(),
            'receipts' => $summary,
        ], $flags) . "\n");

        return $files;
    }

    /**
     * @return array{sample: string, title: string, ok: bool, status: string, receipt_uuid: string|null, terminal_id: string|null, receipt_seq: int|null, fiscal_sign: string|null, qr_url: string|null, error: string|null, request: array<string, mixed>|null, answer: array<string, mixed>|null}
     */
    private function issue(string $sample, string $title, FiscalDocument $document): array
    {
        try {
            $result = $this->fiscal->issueWith($document, OfdMarketplace::DRIVER);
        } catch (Throwable $e) {
            return $this->result($sample, $title, false, 'refused', error: $e->getMessage());
        }

        // Outside a transaction the first attempt has already run: the row says how it ended
        $receipt = FiscalReceipt::where('store_id', $document->storeId)->where('uuid', $result->receiptUuid)->first();
        if ($receipt === null) {
            return $this->result($sample, $title, false, $result->status, $result->receiptUuid, error: $result->error);
        }
        $row = OfdMarketplaceReceipt::where('store_id', $receipt->store_id)->where('fiscal_receipt_uuid', $receipt->uuid)->orderByDesc('id')->first();

        return $this->result(
            $sample,
            $title,
            $receipt->status === FiscalReceiptStatus::ISSUED,
            $receipt->status->value,
            $receipt->uuid,
            $row,
            $receipt->fiscal_sign,
            $receipt->qr_url,
            $receipt->status === FiscalReceiptStatus::ISSUED ? null : ($receipt->error ?? 'OFD hali javob bermadi: chek navbatda, keyinroq qayta yuboriladi.'),
        );
    }

    /**
     * The refund of a credit receipt (4.2.6): ReceiptType 2, IsRefund 1, RefundInfo names the credit receipt (an
     * answer to a credit receipt carries no fiscal sign, so none is given), SaleReceiptInfo and the lines are the
     * credit receipt's own.
     *
     * @return array{sample: string, title: string, ok: bool, status: string, receipt_uuid: string|null, terminal_id: string|null, receipt_seq: int|null, fiscal_sign: string|null, qr_url: string|null, error: string|null, request: array<string, mixed>|null, answer: array<string, mixed>|null}
     */
    private function creditRefund(Store $store, OfdTerminal $terminal, string $creditUuid): array
    {
        $sample = 'credit_refund';
        $title = 'Kredit chekini qaytarish (4.2.6)';

        try {
            $credit = FiscalReceipt::where('store_id', $store->id)->where('uuid', $creditUuid)->firstOrFail();
            $creditRow = OfdMarketplaceReceipt::where('store_id', $store->id)->where('fiscal_receipt_uuid', $creditUuid)
                ->where('status', OfdMarketplaceReceipt::ACCEPTED)->orderByDesc('id')->firstOrFail();
            $info = json_decode($creditRow->request_json, true, flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
            if (!is_array($info) || ($info['ReceiptType'] ?? null) !== OfdReceiptMapper::RECEIPT_TYPE_CREDIT || !isset($info['SaleReceiptInfo'])) {
                throw new RuntimeException("Kredit chekining yuborilgan JSON'i topilmadi.");
            }
            $reference = $this->mapper->reference($credit, withSign: false);

            $time = CarbonImmutable::now()->startOfSecond();
            $pseudo = (new FiscalReceipt)->forceFill(['store_id' => (int) $store->id, 'uuid' => (string) Str::uuid()]);
            $row = $this->terminals->allocate($terminal, $pseudo, function (int $seq) use ($info, $reference, $time) {
                $refund = ['ReceiptSeq' => $seq, 'IsRefund' => 1, 'Time' => $time->setTimezone(OfdMarketplace::timezone())->format(OfdReceiptMapper::TIME_FORMAT), 'RefundInfo' => $reference] + $info;

                return OfdReceiptMapper::totals($refund) + ['request_json' => OfdReceiptMapper::encode($refund), 'receipt_time' => $time->utc()];
            });
        } catch (FiscalGatewayException|RuntimeException|\JsonException|\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return $this->result($sample, $title, false, 'refused', error: $e->getMessage());
        }

        try {
            $der = $this->signer->sign($row->request_json, $terminal);
            $row->forceFill(['sends' => 1])->save();
            $answer = $this->client->sendReceipt($der, $terminal->environment);
        } catch (OfdSigningException $e) {
            $row->forceFill(['status' => OfdMarketplaceReceipt::REJECTED])->save();

            return $this->result($sample, $title, false, 'refused', $row->fiscal_receipt_uuid, $row, error: $e->getMessage());
        } catch (OfdTransportException $e) {
            // No answer: the OFD may hold the number. A sample is not retried; the next run takes a new number
            $row->forceFill(['uncertain' => true])->save();

            return $this->result($sample, $title, false, 'unknown', $row->fiscal_receipt_uuid, $row, error: $e->getMessage());
        }

        $accepted = $answer->accepted() && $answer->terminalId === $row->terminal_id && $answer->receiptSeq === (int) $row->receipt_seq;
        $row->forceFill(['status' => $accepted ? OfdMarketplaceReceipt::ACCEPTED : OfdMarketplaceReceipt::REJECTED, 'response' => $answer->raw])->save();
        if ($answer->code === OfdErrorCode::SIGNATURE->value) {
            $this->terminals->flagSignatureRejected($terminal);
        }

        return $this->result(
            $sample,
            $title,
            $accepted,
            $accepted ? 'issued' : 'failed',
            $row->fiscal_receipt_uuid,
            $row,
            $answer->fiscalSign,
            OfdMarketplaceGateway::qrUrl($answer->qrCodeUrl),
            $accepted ? null : 'OFD: ' . $answer->describe(),
        );
    }

    /**
     * @return array{sample: string, title: string, ok: bool, status: string, receipt_uuid: string|null, terminal_id: string|null, receipt_seq: int|null, fiscal_sign: string|null, qr_url: string|null, error: string|null, request: array<string, mixed>|null, answer: array<string, mixed>|null}
     */
    private function result(string $sample, string $title, bool $ok, string $status, ?string $uuid = null, ?OfdMarketplaceReceipt $row = null, ?string $fiscalSign = null, ?string $qrUrl = null, ?string $error = null): array
    {
        $request = $row !== null ? json_decode($row->request_json, true) : null;

        return [
            'sample' => $sample,
            'title' => $title,
            'ok' => $ok,
            'status' => $status,
            'receipt_uuid' => $uuid,
            'terminal_id' => $row?->terminal_id,
            'receipt_seq' => $row !== null ? (int) $row->receipt_seq : null,
            'fiscal_sign' => $fiscalSign !== null && $fiscalSign !== '' ? $fiscalSign : null,
            'qr_url' => $qrUrl,
            'error' => $error,
            'request' => is_array($request) ? $request : null,
            'answer' => $row?->response,
        ];
    }

    /**
     * The sale line: the given MXIK and package code, else the store's first dish that has both.
     *
     * @param  array{mxik?: string|null, package?: string|null, name?: string|null}  $line
     * @return \Closure(string): FiscalLine
     */
    private function dishLine(Store $store, array $line, string $tin, string $rate): \Closure
    {
        $mxik = trim((string) ($line['mxik'] ?? ''));
        $package = trim((string) ($line['package'] ?? ''));
        $name = trim((string) ($line['name'] ?? ''));

        if ($mxik === '' || $package === '') {
            $product = Product::where('store_id', $store->id)->whereNotNull('mxik_code')->whereNotNull('package_code')->orderBy('id')->limit(200)->get(['id', 'name', 'mxik_code', 'package_code'])
                ->first(fn (Product $product) => preg_match(FiscalSettings::MXIK_PATTERN, (string) $product->mxik_code) === 1 && preg_match(FiscalSettings::PACKAGE_CODE_PATTERN, (string) $product->package_code) === 1);
            if ($product === null) {
                throw new InvalidArgumentException("Ovqatxona menyusida MXIK va qadoq kodi bor taom yo'q: --mxik= va --package= bilan bering.");
            }
            $mxik = $mxik !== '' ? $mxik : (string) $product->mxik_code;
            $package = $package !== '' ? $package : (string) $product->package_code;
            $name = $name !== '' ? $name : (string) $product->name;
        }
        if (preg_match(FiscalSettings::MXIK_PATTERN, $mxik) !== 1 || preg_match(FiscalSettings::PACKAGE_CODE_PATTERN, $package) !== 1) {
            throw new InvalidArgumentException("MXIK kodi 17 ta raqam, qadoq kodi faqat raqam bo'lishi kerak.");
        }
        $name = $name !== '' ? $name : 'Sinov taomi';

        return fn (string $amount) => $this->line($name, $mxik, $package, 'dona', $amount, $rate, $tin);
    }

    /**
     * The one line of an advance (`deposit`) or credit (`credit`) receipt: the store's charge, as the validator
     * wants it. A charge without a package code of its own borrows the sale line's (said in the command's output).
     *
     * @return \Closure(string): FiscalLine
     */
    private function chargeLine(Store $store, string $charge, string $tin, string $rate, string $fallbackPackage): \Closure
    {
        $settings = FiscalSettings::of($store)->charge($charge);
        if (!is_string($settings['mxik']) || preg_match(FiscalSettings::MXIK_PATTERN, $settings['mxik']) !== 1) {
            throw new InvalidArgumentException("\"{$settings['name']}\" ({$charge}) uchun MXIK kodi ko'rsatilmagan (Fiskal sozlamalar).");
        }
        $package = filled($settings['package_code']) ? (string) $settings['package_code'] : $fallbackPackage;

        return fn (string $amount) => $this->line($settings['name'], (string) $settings['mxik'], $package, $settings['unit'], $amount, $rate, $tin);
    }

    /**
     * "gross/floor": the base and the rounding the lines' VAT is computed by (config vat_base / vat_rounding, as
     * OfdReceiptMapper::vat reads them). Printed with the samples and written into summary.json.
     */
    public static function vatRule(): string
    {
        $base = config('fiscal.ofd_marketplace.vat_base') === OfdReceiptMapper::VAT_BASE_NET ? OfdReceiptMapper::VAT_BASE_NET : 'gross';
        $rounding = config('fiscal.ofd_marketplace.vat_rounding') === OfdReceiptMapper::VAT_ROUNDING_HALF_UP ? OfdReceiptMapper::VAT_ROUNDING_HALF_UP : 'floor';

        return "{$base}/{$rounding}";
    }

    /**
     * Whether a charge has no package code of its own (the sample then borrows the sale line's).
     */
    public static function chargeBorrowsPackage(Store $store, string $charge): bool
    {
        return blank(FiscalSettings::of($store)->charge($charge)['package_code']);
    }

    private function line(string $name, string $mxik, string $package, string $unit, string $amount, string $rate, string $tin): FiscalLine
    {
        return new FiscalLine(
            name: $name,
            mxikCode: $mxik,
            packageCode: $package,
            unit: $unit,
            quantity: Quantity::of(1),
            unitPrice: Money::of($amount),
            amount: Money::of($amount),
            vatRate: $rate,
            vatAmount: FiscalVat::included(Money::of($amount), $rate),
            commissionerTin: $tin,
        );
    }

    private function card(string $amount, string $transactionId): FiscalPayment
    {
        return new FiscalPayment(FiscalPaymentForm::CARD, Money::of($amount), cardType: 'personal', transactionId: $transactionId);
    }

    /**
     * @param  list<FiscalPayment>  $payments
     */
    private function document(Store $store, FiscalReceiptType $type, FiscalLine $line, array $payments, string $key, ?string $original = null): FiscalDocument
    {
        return new FiscalDocument(
            type: $type,
            storeId: (int) $store->id,
            branchId: null,
            deviceId: null,
            lines: [$line],
            payments: $payments,
            total: $line->amount,
            idempotencyKey: $key,
            originalReceiptUuid: $original,
        );
    }
}
