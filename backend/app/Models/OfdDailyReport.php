<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Wave F: one daily report (DReportInfo) of a VFM for one Tashkent calendar day, as sent to the OFD. A platform row:
 * totals over every store, never shown to a store. UNIQUE (terminal_id, report_date).
 *
 * @property int $id
 * @property string $terminal_id
 * @property \Illuminate\Support\Carbon $report_date
 * @property array<string, mixed> $totals the DReportInfo object
 * @property string $status pending | accepted | failed
 * @property array<string, mixed>|null $response
 * @property int $attempts
 * @property \Illuminate\Support\Carbon|null $sent_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class OfdDailyReport extends Model
{
    public const PENDING = 'pending';

    public const ACCEPTED = 'accepted';

    public const FAILED = 'failed';

    protected $fillable = ['terminal_id', 'report_date', 'totals', 'status', 'response', 'attempts', 'sent_at'];

    protected $attributes = [
        'status' => self::PENDING,
        'attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'report_date' => 'date',
            'totals' => 'array',
            'response' => 'array',
            'attempts' => 'integer',
            'sent_at' => 'datetime',
        ];
    }
}
