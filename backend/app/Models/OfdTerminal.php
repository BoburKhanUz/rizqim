<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Wave F: a virtual fiscal module (VFM) of RIZQIM's marketplace receipts (App\Domain\Fiscal\Ofd\OfdTerminals): the
 * public certificate the OFD issued, the file name of its private key (the key is a file in OFD_MARKETPLACE_KEY_DIR,
 * never in the database) and the last ReceiptSeq handed out. A platform row: no store data.
 *
 * @property int $id
 * @property string $environment emulator | test | production
 * @property string $terminal_id the VFM serial (the certificate's CN)
 * @property string $certificate_pem
 * @property string $fingerprint sha256 of the certificate (hex)
 * @property string $key_name
 * @property \Illuminate\Support\Carbon $not_before
 * @property \Illuminate\Support\Carbon $not_after
 * @property int $last_receipt_seq
 * @property string $status standby | active | retired
 * @property \Illuminate\Support\Carbon|null $activated_at
 * @property \Illuminate\Support\Carbon|null $retired_at
 * @property \Illuminate\Support\Carbon|null $signature_rejected_at the OFD refused this VFM's signature (code 5)
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class OfdTerminal extends Model
{
    public const STANDBY = 'standby';

    public const ACTIVE = 'active';

    public const RETIRED = 'retired';

    protected $fillable = [
        'environment', 'terminal_id', 'certificate_pem', 'fingerprint', 'key_name', 'not_before', 'not_after',
        'last_receipt_seq', 'status', 'activated_at', 'retired_at', 'signature_rejected_at',
    ];

    protected $attributes = [
        'status' => self::STANDBY,
        'last_receipt_seq' => 0,
    ];

    protected function casts(): array
    {
        return [
            'not_before' => 'datetime',
            'not_after' => 'datetime',
            'last_receipt_seq' => 'integer',
            'activated_at' => 'datetime',
            'retired_at' => 'datetime',
            'signature_rejected_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    /**
     * Whether the certificate is valid at $at (now by default).
     */
    public function isValidAt(?\DateTimeInterface $at = null): bool
    {
        $at ??= now();

        return $this->not_before->lte($at) && $this->not_after->gt($at);
    }
}
