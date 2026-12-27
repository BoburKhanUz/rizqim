<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Alerts\AlertAudience;
use App\Domain\Partner\Enums\OrderAlertAckVia;
use App\Domain\Partner\Enums\OrderAlertChannel;
use App\Domain\Partner\Enums\OrderAlertClock;
use App\Domain\Partner\Enums\OrderAlertDeliveryStatus;
use App\Domain\Partner\Enums\OrderAlertMode;
use App\Domain\Partner\Enums\OrderAlertPriority;
use App\Domain\Partner\Enums\OrderAlertState;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Domain\Partner\Models\OrderAlertSubscription;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * docs/PARTNER_APP.md section 5: the queries of the pilot, read from the document itself and run on rows whose answer is
 * known. A column renamed, or a query edited into nonsense, fails here and not in front of the owner.
 */
class PilotSqlTest extends TestCase
{
    use PartnerFixtures;
    use RefreshDatabase;

    private const TITLES = ['5.1' => 'kun', '5.2' => 'davr', '5.3' => 'qayerdan', '5.4' => 'qurilma', '5.5' => 'filial', '5.6' => 'vaqt'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-20 07:00:00');
        $this->setUpLifecycleStore();
        $this->partnerApp(true);
    }

    private static function block(string $section): string
    {
        $text = (string) file_get_contents(base_path('../docs/PARTNER_APP.md'));
        $from = strpos($text, "\n### {$section}. ");
        self::assertIsInt($from, $section);
        self::assertSame(1, preg_match('/```sql\n(.*?)```/s', substr($text, $from), $found), $section);

        return $found[1];
    }

    /**
     * @param  array<string, string>  $replace
     * @return list<array<string, mixed>>
     */
    private function ask(string $section, array $replace = []): array
    {
        // The test is inside a transaction already: the settings of a block are checked on their own. PostgreSQL's
        // clock is the machine's, the rows are the test's
        $sql = strtr(self::block($section), $replace + ['now()' => "'" . now('UTC')->format('Y-m-d H:i:s') . "+00'::timestamptz"]);
        $rows = DB::select((string) preg_replace('/^(BEGIN READ ONLY|SET LOCAL [^;]+|COMMIT);$/m', '', $sql));

        return array_map(fn ($row) => (array) $row, $rows);
    }

    private function answered(int $seconds, OrderAlertAckVia $via = OrderAlertAckVia::PARTNER_APP, array $over = [], ?Order $order = null): OrderAlert
    {
        $started = now()->subHour();
        $at = $started->copy()->addSeconds($seconds);

        return $this->alert($this->acked($over + ['started_at' => $started, 'phone_ring_at' => $started, 'ring_until' => $started->copy()->addMinutes(10), 'acked_at' => $at, 'closed_at' => $at, 'ack_via' => $via, 'tier' => 1]), $order);
    }

    private function expired(array $over = []): OrderAlert
    {
        $started = now()->subHour();

        return $this->alert($over + ['state' => OrderAlertState::EXPIRED, 'started_at' => $started, 'phone_ring_at' => $started, 'ring_until' => $started->copy()->addMinutes(10), 'next_ring_at' => null, 'closed_at' => $started->copy()->addMinutes(10), 'tier' => 4]);
    }

    public function test_every_block_only_reads_has_a_time_limit_and_fails_where_rows_would_be_hidden(): void
    {
        $text = (string) file_get_contents(base_path('../docs/PARTNER_APP.md'));
        $this->assertSame(count(self::TITLES), substr_count($text, '```sql'), 'every query of the document is tried here');
        foreach (self::TITLES as $section => $column) {
            $sql = self::block($section);
            $this->assertMatchesRegularExpression("/^BEGIN READ ONLY;\nSET LOCAL statement_timeout = '\d0s';\nSET LOCAL row_security = off;\n(WITH|SELECT) .*;\nCOMMIT;\n$/s", $sql, $section);
            $this->assertSame(5, substr_count($sql, ';'), "{$section}: one query");
            $this->assertStringContainsString("AS {$column}", $sql, $section);
            // Nobody's name, number or money leaves with it
            $this->assertDoesNotMatchRegularExpression('/phone\b|customer|total_price|u\.name|first_name/', $sql, $section);
        }
    }

    public function test_the_time_to_the_answer_and_what_was_missed(): void
    {
        foreach ([20, 40, 60, 301] as $seconds) {
            $this->answered($seconds);
        }
        $this->expired();
        // The customer went away, and one before the fortnight: not counted
        $this->alert(['state' => OrderAlertState::VOID, 'next_ring_at' => null, 'closed_at' => now()]);
        $this->travel(-20)->days();
        $this->answered(5);
        $this->travelTo('2027-01-20 07:00:00');

        $this->assertSame([[
            'kun' => '2027-01-20', 'dokon' => 'Lifecycle Burger', 'filial' => (string) $this->branch->name, 'signallar' => 5,
            'mediana_s' => '50', 'p90_s' => '229', 'otkazilgan' => 2, 'otkazilgan_foiz' => '40.0',
        ]], array_map(fn (array $row) => array_merge($row, ['mediana_s' => (string) $row['mediana_s'], 'p90_s' => (string) $row['p90_s']]), $this->ask('5.1')));
    }

    public function test_the_day_is_tashkents(): void
    {
        $this->travelTo('2027-01-19 20:30:00');
        $this->answered(10);

        $this->assertSame(['2027-01-20'], array_column($this->ask('5.1'), 'kun'), '19:30 UTC is already the next day');
    }

    public function test_before_and_after_the_app_by_one_measure(): void
    {
        $late = fn (Order $order, string $stage = 'accept', string $state = 'late') => DB::table('order_sla_events')->insert(['order_id' => $order->id, 'stage' => $stage, 'state' => $state, 'limit_minutes' => 5, 'crossed_at' => now(), 'created_at' => now()]);
        $started = now()->subDays(3);
        $order = fn (int $days, array $over = []) => tap($this->makeOrder(OrderStatus::DELIVERED, $over), fn (Order $order) => DB::table('orders')->where('id', $order->id)->update(['created_at' => now()->subDays($days)]));

        $before = [$order(10), $order(9), $order(8), $order(7)];
        $late($before[0]);
        $late($before[1]);
        $late($before[1], 'accept', 'warning');
        $late($before[2], 'prepare');
        $late($order(40));
        $late($order(5, ['channel' => 'pos_hall']));
        $after = [$order(2), $order(1)];
        $late($after[1], 'accept', 'warning');
        $this->alert($this->acked(['started_at' => $started, 'phone_ring_at' => $started, 'ring_until' => $started->copy()->addMinutes(10)]), $after[0]);

        $this->assertSame([
            ['oldin', 4, 2, '50.0'],
            ['keyin', 2, 0, '0.0'],
        ], array_map(fn (array $row) => [$row['davr'], $row['buyurtmalar'], $row['kech_qabul'], $row['kech_foiz']], $this->ask('5.2')));
    }

    public function test_where_it_was_answered_and_how_far_it_went(): void
    {
        $this->answered(20);
        $this->answered(30);
        $this->answered(100, over: ['tier' => 2]);
        $this->answered(10, OrderAlertAckVia::TELEGRAM);
        $silent = $this->expired();
        foreach ([[now(), null], [null, OrderAlertDeliveryStatus::DROPPED]] as $i => [$sent, $status]) {
            OrderAlertDelivery::create(['store_id' => $silent->store_id, 'alert_id' => $silent->id, 'user_id' => [$this->owner, $this->manager][$i]->id, 'channel' => OrderAlertChannel::SMS, 'tier' => 3, 'sent_at' => $sent, 'provider_status' => $status]);
        }

        $this->assertEquals([
            ['partner_app', 3, 2, 1, 0, '0.0'],
            ['javobsiz', 1, 0, 0, 1, '100.0'],
            ['telegram', 1, 1, 0, 0, '0.0'],
        ], collect($this->ask('5.3'))->map(fn (array $row) => array_values(array_diff_key($row, ['dokon' => 0])))->sortBy(fn (array $row) => [-$row[1], $row[0]])->values()->all());
    }

    public function test_the_way_of_a_ring_through_the_phone(): void
    {
        $phone = $this->phone($this->manager);
        $phone->forceFill(['app_version' => '1.2.0'])->save();
        $alert = $this->answered(100);
        $sent = now()->subMinutes(30);
        $receipt = fn (int $seconds, array $over = []) => $over + ['sent_at' => $sent, 'provider_status' => OrderAlertDeliveryStatus::SENT, 'received_at' => $sent->copy()->addSeconds($seconds), 'received_clock' => OrderAlertClock::CORRECTED, 'shown' => true, 'priority_delivered' => OrderAlertPriority::HIGH, 'dnd' => false];
        $this->ring($alert, $phone, ['seq' => 1] + $receipt(2));
        $this->ring($alert, $phone, ['seq' => 2] + $receipt(3600, ['received_clock' => OrderAlertClock::PHONE, 'shown' => false, 'priority_delivered' => OrderAlertPriority::NORMAL, 'dnd' => true]));
        $this->ring($alert, $phone, ['seq' => 3, 'provider_status' => OrderAlertDeliveryStatus::SENT, 'sent_at' => $sent]);
        $this->ring($alert, $phone, ['seq' => 4, 'provider_status' => OrderAlertDeliveryStatus::FAILED, 'sent_at' => $sent]);
        // Never sent: the mute mark
        $this->ring($alert, $phone, ['seq' => 0, 'sent_at' => null, 'muted_at' => $sent]);

        $this->assertEquals([[
            'dokon' => 'Lifecycle Burger', 'qurilma' => $phone->id, 'ilova' => '1.2.0', 'yuborildi' => 4, 'firebase_oldi' => 3, 'rad_etildi' => 1,
            'telefon_oldi' => 2, 'korsatdi' => 1, 'oldi_foiz' => '50.0', 'pasaytirilgan' => 1, 'bezovta_qilmang' => 1, 'kechikish_p90_s' => '2.0',
        ]], $this->ask('5.4'));
    }

    public function test_the_branches_nobody_would_hear_are_the_engines(): void
    {
        $second = $this->store->branches()->where('name', 'Second Branch')->sole();
        $this->makeStore('Ilovasiz');
        $audience = app(AlertAudience::class);
        $agree = function (string $when) use ($second, $audience): array {
            $ready = $audience->readyBranches((int) $this->store->id, [(int) $this->branch->id, (int) $second->id]);
            $silent = array_values(array_diff([(int) $this->branch->id, (int) $second->id], $ready));
            $names = array_map(fn (int $id) => $id === (int) $second->id ? 'Second Branch' : (string) $this->branch->name, $silent);
            $found = array_column($this->ask('5.5'), 'filial');
            sort($names);
            sort($found);
            $this->assertSame($names, $found, $when);

            return $found;
        };
        $this->manager->forceFill(['branch_id' => $this->branch->id])->save();

        $this->assertCount(2, $agree('nobody has the app'));
        $phone = $this->phone($this->manager);
        $this->assertCount(2, $agree('the test alarm was not heard yet'));
        $phone->forceFill(['alert_ready_at' => now()])->save();
        $this->assertSame(['Second Branch'], $agree('the manager of the first branch'));
        $phone->forceFill(['alert_blocked_at' => now()])->save();
        $this->assertCount(2, $agree('the alarm was switched off in the phone'));
        $phone->forceFill(['alert_blocked_at' => null])->save();

        $all = OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $this->manager->id, 'branch_id' => null, 'away_until' => now()->addHour()]);
        $this->assertCount(2, $agree('not at work'));
        $all->update(['away_until' => now()->subHour(), 'mode' => OrderAlertMode::OFF]);
        $this->assertCount(2, $agree('off for every branch'));
        OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $this->manager->id, 'branch_id' => $this->branch->id, 'mode' => OrderAlertMode::ESCALATION]);
        $this->assertSame(['Second Branch'], $agree('but this branch later'));

        $cashier = $this->manager->replicate(['uuid', 'phone', 'telegram_id', 'email'])->forceFill(['role' => UserRole::CASHIER, 'branch_id' => null, 'name' => 'Kassir']);
        $cashier->save();
        $this->phone($cashier)->forceFill(['alert_ready_at' => now()])->save();
        $this->assertSame(['Second Branch'], $agree('a cashier is no listener'));
        $this->phone($this->owner)->forceFill(['alert_ready_at' => now()])->save();
        $this->assertSame([], $agree('the owner has every branch'));
    }

    public function test_the_story_of_one_alarm(): void
    {
        $zero = '00000000-0000-0000-0000-000000000000';
        $this->assertSame([], $this->ask('5.6'));
        $alert = $this->answered(100);
        $uuid = (string) Order::query()->findOrFail($alert->order_id)->uuid;
        $this->assertEquals([['acked', 'partner_app', null]], array_map(fn (array $row) => [$row['signal'], $row['javob'], $row['kanal']], $this->ask('5.6', [$zero => $uuid])), 'an alarm that went to nobody is still seen');

        $phone = $this->phone($this->manager);
        $this->ring($alert, $phone, ['seq' => 1, 'provider_status' => OrderAlertDeliveryStatus::SENT]);
        $this->ring($alert, $phone, ['seq' => 0, 'sent_at' => null, 'muted_at' => now()]);
        $this->ring($this->answered(10), $phone);
        $this->assertEquals([
            ['12:00:00', 'push', 1, $phone->id, 'sent', false, false],
            ['12:00:00', 'push', 0, $phone->id, '-', false, true],
        ], array_map(fn (array $row) => [$row['vaqt'], $row['kanal'], $row['takror'], $row['qurilma'], $row['yuborish'], $row['telefon_oldi'], $row['ovozi_ochirilgan']], $this->ask('5.6', [$zero => $uuid])));
    }
}
