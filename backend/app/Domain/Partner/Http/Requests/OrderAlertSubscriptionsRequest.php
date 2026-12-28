<?php

namespace App\Domain\Partner\Http\Requests;

use App\Domain\Partner\Enums\OrderAlertMode;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * PUT /me/order-alert-subscriptions: the whole list; what it leaves out goes back to the default of the role.
 */
class OrderAlertSubscriptionsRequest extends PartnerRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Each branch at most once; may be empty. */
            'subscriptions' => 'present|array|max:500',
            /** null: every branch without a row of its own. */
            'subscriptions.*.branch_id' => 'present|nullable|integer|min:1|distinct',
            /** null: the default of the role. */
            'subscriptions.*.mode' => ['present', 'nullable', Rule::enum(OrderAlertMode::class)],
        ];
    }

    /**
     * `distinct` does not look at a null: two rows for "every branch" are a repeat too.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $rows = (array) $this->input('subscriptions');
            $all = array_keys(array_filter($rows, fn ($row) => is_array($row) && array_key_exists('branch_id', $row) && $row['branch_id'] === null));
            foreach (array_slice($all, 1) as $index) {
                $validator->errors()->add("subscriptions.{$index}.branch_id", 'Bir filial ikki marta yozilgan.');
            }
        }];
    }
}
