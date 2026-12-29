<?php

/**
 * H2-P (e2e/pos/test/telegram_order_test.dart): what a paid online order needs and no route of the till gives: the store
 * has the partner app and a Click merchant, Click's own two signed calls, and what the alarm's row says. Run by the test
 * with the stack's own environment (support/backend.dart, `phpScript`), from the backend directory; one JSON answer:
 *
 *   php paid_order.php on <store id>       the flag `partner_app` and Click on
 *   php paid_order.php off <store id>      both off again
 *   php paid_order.php click <order uuid>  the forms of Prepare and Complete, signed with the store's key
 *   php paid_order.php alarm <order uuid>  the order's alarm, or null
 */

use App\Domain\Partner\Models\OrderAlert;
use App\Features\Features;
use App\Models\Order;
use App\Models\Store;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;

require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (!$app->environment('e2e')) {
    fwrite(STDERR, "paid_order.php is for the e2e stack only\n");
    exit(2);
}
[$action, $id] = [(string) ($argv[1] ?? ''), (string) ($argv[2] ?? '')];

$answer = match ($action) {
    'on', 'off' => (function () use ($action, $id) {
        $store = Store::findOrFail((int) $id);
        $settings = $store->payment_settings;
        unset($settings['click']);
        if ($action === 'on') {
            $settings['click'] = ['enabled' => true, 'service_id' => '49001', 'merchant_id' => '49002', 'merchant_user_id' => '49003', 'secret_key' => Str::random(20)];
        }
        $store->forceFill(['payment_settings' => $settings])->save();
        $action === 'on' ? Feature::for($store)->activate(Features::PARTNER_APP) : Feature::for($store)->deactivate(Features::PARTNER_APP);

        return true;
    })(),
    'click' => (function () use ($id) {
        $order = Order::where('uuid', $id)->firstOrFail();
        $click = $order->store->payment_settings['click'];
        $trans = (string) random_int(100000, 999999999);
        $form = function (int $action) use ($order, $click, $trans) {
            $form = ['click_trans_id' => $trans, 'service_id' => $click['service_id'], 'click_paydoc_id' => '1', 'merchant_trans_id' => $order->uuid, 'amount' => (string) $order->total_price,
                'action' => (string) $action, 'error' => '0', 'error_note' => 'Success', 'sign_time' => now()->format('Y-m-d H:i:s')] + ($action === 1 ? ['merchant_prepare_id' => (string) $order->id] : []);

            return $form + ['sign_string' => md5($trans . $click['service_id'] . $click['secret_key'] . $order->uuid . ($action === 1 ? $order->id : '') . $form['amount'] . $action . $form['sign_time'])];
        };

        return [$form(0), $form(1)];
    })(),
    'alarm' => (function () use ($id) {
        $alert = OrderAlert::query()->where('order_id', Order::where('uuid', $id)->firstOrFail()->id)->first();

        return $alert === null ? null : ['kind' => $alert->kind->value, 'state' => $alert->state->value, 'ack_via' => $alert->ack_via?->value, 'acked_by' => $alert->acked_by, 'version' => (int) $alert->version];
    })(),
};
echo json_encode($answer, JSON_THROW_ON_ERROR);
