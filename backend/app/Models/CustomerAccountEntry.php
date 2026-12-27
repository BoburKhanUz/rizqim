<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * P3-17: one movement of a customer account's debt: a bill closed on credit (charge, +), a repayment with its CREDIT
 * receipt (−) or a manager's correction (adjustment, ±).
 *
 * @property \App\Domain\Pos\Accounts\CustomerAccountEntryType $type
 * @property numeric-string $amount
 * @property numeric-string $balance_after
 * @property int|null $member_id
 * @property int|null $shift_id audit au1 F1: the shift whose drawer took a cash repayment
 * @property \Illuminate\Support\Carbon|null $business_date
 */
class CustomerAccountEntry extends Model
{
    use BelongsToStore;
    use \App\Traits\HasPublicUuid;

    protected $guarded = ['id'];

    protected $casts = [
        'type' => \App\Domain\Pos\Accounts\CustomerAccountEntryType::class,
        'amount' => 'decimal:2',
        'balance_after' => 'decimal:2',
        'business_date' => 'date:Y-m-d',
    ];

    /**
     * @return BelongsTo<CustomerAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CustomerAccount::class, 'customer_account_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<CustomerAccountMember, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(CustomerAccountMember::class, 'member_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
