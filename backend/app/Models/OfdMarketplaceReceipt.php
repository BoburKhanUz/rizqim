<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;

/**
 * Wave F: the send journal of RIZQIM's marketplace receipts (App\Domain\Fiscal\Ofd\OfdMarketplaceGateway): one row per
 * receipt and ReceiptSeq. Holds the JSON exactly as it was signed, the OFD's answer and the tiyin totals the daily
 * report adds up. UNIQUE (terminal_id, receipt_seq). Under row-level security (TenantRls::TABLES).
 *
 * Status: `allocated` (has a number, not accepted yet: every retry sends this row again; at most one such row per
 * receipt, a partial unique index), `accepted` (code 0), `rejected` (the OFD refused it for good), `replaced` (its
 * terminal was retired before it was accepted and the OFD cannot hold it: the receipt took a new number on the active
 * one). An `allocated` row that is `uncertain` is never replaced: it is finished on its own terminal.
 *
 * @property int $id
 * @property int $store_id
 * @property string $fiscal_receipt_uuid
 * @property string $terminal_id
 * @property int $receipt_seq
 * @property \Illuminate\Support\Carbon $receipt_time the receipt's `Time`
 * @property int $kind ReceiptType: 0 sale / refund, 1 advance, 2 credit
 * @property bool $is_refund
 * @property int $cash tiyin
 * @property int $card tiyin
 * @property int $vat tiyin
 * @property string $request_json
 * @property array<string, mixed>|null $response
 * @property string $status
 * @property int $sends
 * @property bool $uncertain set when a send leaves, cleared by its answer: while true the OFD may already hold this number
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class OfdMarketplaceReceipt extends Model
{
    use BelongsToStore;

    public const ALLOCATED = 'allocated';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public const REPLACED = 'replaced';

    // Every column but id (tests/Feature/ModelFillableTest.php)
    protected $fillable = [
        'store_id', 'fiscal_receipt_uuid', 'terminal_id', 'receipt_seq', 'receipt_time', 'kind', 'is_refund', 'cash',
        'card', 'vat', 'request_json', 'response', 'status', 'sends', 'uncertain', 'created_at', 'updated_at',
    ];

    // The signed document may hold the buyer's phone
    protected $hidden = ['request_json'];

    protected $attributes = [
        'status' => self::ALLOCATED,
        'kind' => 0,
        'is_refund' => false,
        'cash' => 0,
        'card' => 0,
        'vat' => 0,
        'sends' => 0,
        'uncertain' => false,
    ];

    protected function casts(): array
    {
        return [
            'receipt_seq' => 'integer',
            'receipt_time' => 'datetime',
            'kind' => 'integer',
            'is_refund' => 'boolean',
            'cash' => 'integer',
            'card' => 'integer',
            'vat' => 'integer',
            'response' => 'array',
            'sends' => 'integer',
            'uncertain' => 'boolean',
        ];
    }
}
