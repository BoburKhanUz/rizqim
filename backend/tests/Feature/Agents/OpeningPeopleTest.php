<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Enums\AgentEntryKind;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Pay\AgentPayRun;
use App\Domain\Agents\Pay\Models\AgentEntry;
use App\Domain\CustomerApp\Identity\DeviceAccountLink;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The pay for opening a place: three different people, each once, within its days (AgentPayOrders::typeTerms). */
class OpeningPeopleTest extends TestCase
{
    use AgentFixtures;
    use AgentPayFixtures;
    use AgentPayOrders;
    use RefreshDatabase;

    private Agent $agent;

    private AgentPlace $place;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAgents();
        $this->agent = $this->makeAgent(name: 'A');
        $this->makeContract($this->agent);
        $this->place = $this->openedPlace($this->agent, '2027-01-11 10:00');
        $this->typeTerms(['share_first' => null]);
    }

    /** Runs, and says how many people have counted so far. */
    private function counted(?AgentPlace $place = null): ?int
    {
        $this->runAll();

        return ($place ?? $this->place)->refresh()->pay_counted;
    }

    private function device(User $user, string $device): void
    {
        DeviceAccountLink::query()->create(['user_id' => $user->id, 'device_uuid_hash' => hash('sha256', $device), 'first_seen_at' => now(), 'last_seen_at' => now()]);
    }

    private static function door(string $lat, string $floor = '', string $flat = ''): array
    {
        return ['shipping_address' => array_filter(['address' => "Sinov ko'chasi", 'latitude' => $lat, 'longitude' => '69.25', 'floor' => $floor, 'apartment' => $flat])];
    }

    public function test_it_is_earned_on_the_day_the_last_of_them_had_their_food(): void
    {
        $orders = [$this->delivered($this->place, '2027-01-12 12:00', '0'), $this->delivered($this->place, '2027-01-13 12:00')];
        $this->assertSame(2, $this->counted());
        $this->assertSame([], $this->lines(AgentEntryKind::OPENING));
        $orders[] = $this->delivered($this->place, '2027-01-14 23:59:59', with: ['channel' => 'mobile', 'order_type' => 'pickup']);
        $this->delivered($this->place, '2027-01-15 12:00');
        $this->assertSame([1, 0, 0], [app(AgentPayRun::class)->recent(), $this->runAll(), app(AgentPayRun::class)->recent()]);

        $this->assertSame(['A 7777 2027-01-14 2027-01'], $this->lines(AgentEntryKind::OPENING));
        $entry = AgentEntry::query()->sole();
        $this->assertSame(["opening:{$this->place->id}:1", $this->place->id, null, null], [$entry->op_id, $entry->place_id, $entry->order_id, $entry->percent]);
        $this->assertSame([array_column($orders, 'id'), array_column($orders, 'user_id')], [$entry->facts['orders'], $entry->facts['customers']]);
        $this->assertSame(3, $this->place->refresh()->pay_counted);
        // Who counts must never look newer for it
        $this->assertEquals($this->place->updated_at, $this->place->fresh()?->updated_at);
    }

    /** Each by phone and by Telegram; the accounts of one person count once. */
    public function test_the_same_account_device_or_door_is_one_person(): void
    {
        [$a, $b, $c, $d] = [$this->customer(), $this->customer(), $this->customer(), $this->customer()];
        $this->delivered($this->place, '2027-01-12 12:00', by: $a, with: self::door('41.1', '3', '12'));
        $this->delivered($this->place, '2027-01-12 13:00', by: $a, with: self::door('41.9'));
        $this->assertSame(1, $this->counted(), 'one account');

        // a and b by the device, b and c by the door: a chain
        $this->device($a, 'one');
        $this->device($b, 'one');
        $this->delivered($this->place, '2027-01-12 14:00', by: $b, with: self::door('41.2', '5', '44'));
        $this->delivered($this->place, '2027-01-12 15:00', by: $c, with: self::door('41.2000000', ' 5', '44 '));
        $this->assertSame(1, $this->counted());
        $this->delivered($this->place, '2027-01-12 16:00', by: $d, with: self::door('41.2', '5', '45'));
        $this->assertSame(2, $this->counted(), 'next door');
        // Whoever joins two people makes them one
        $this->device($d, 'two');
        $this->device($c, 'two');
        $this->assertSame(1, $this->counted());
    }

    public function test_who_takes_the_food_away_has_no_door(): void
    {
        foreach (['12:00', '13:00'] as $time) {
            $this->delivered($this->place, "2027-01-12 {$time}", with: ['order_type' => 'pickup'] + self::door('41.3'));
        }
        $this->assertSame(2, $this->counted());
        $this->delivered($this->place, '2027-01-12 14:00', with: self::door('41.3'));
        $this->assertSame(3, $this->counted());
    }

    public function test_an_address_without_a_point_is_a_door_too(): void
    {
        foreach (["Navoiy ko'chasi 7", " navoiy KO'CHASI 7 ", "Navoiy ko'chasi 8"] as $i => $address) {
            $this->delivered($this->place, "2027-01-12 1{$i}:00", with: ['shipping_address' => ['address' => $address, 'latitude' => null, 'longitude' => null]]);
        }
        $this->assertSame(2, $this->counted());
    }

    /** However it is typed: the number is what says whose door it is, and a letter of it. */
    public function test_a_flat_written_otherwise_is_the_same_door(): void
    {
        foreach (['7', '7-', 'kv 7', 'Kv.№ 07', '7-xonadon'] as $i => $flat) {
            $this->delivered($this->place, "2027-01-12 1{$i}:00", with: self::door('41.3', $i % 2 === 0 ? '2' : '2-qavat', $flat));
            $this->assertSame(1, $this->counted(), $flat);
        }
        foreach (['7a' => 2, '7-A kv' => 2, '71' => 3] as $flat => $people) {
            $this->delivered($this->place, '2027-01-13 12:00', with: self::door('41.3', '2', (string) $flat));
            $this->assertSame($people, $this->counted(), (string) $flat);
        }
    }

    /** Neighbours are honest: they count, and the office sees how many of them there are. */
    public function test_people_who_live_side_by_side_count_and_are_told(): void
    {
        $this->typeTerms(['opening_orders' => '8', 'share_first' => null]);
        $to = fn (array $with) => $this->delivered($this->place, '2027-01-12 12:00', with: $with);
        $at = fn (string $address, string $flat) => ['shipping_address' => ['address' => $address, 'apartment' => $flat]];
        // The second some steps from the first, the third in another street
        $to(self::door('41.3000', '1', '1'));
        $to(self::door('41.3002', '1', '1'));
        $to(self::door('41.3200', '1', '1'));
        // Of no point: the same house
        $to($at("Navoiy ko'chasi 7", '1'));
        $to($at("navoiy ko'chasi 7", '2'));
        $to($at("Navoiy ko'chasi 9", '2'));
        // They took it away: their point is the restaurant's
        $to(['order_type' => 'pickup'] + self::door('41.3'));
        $to(['order_type' => 'pickup'] + self::door('41.3'));
        $this->assertSame(8, $this->counted());
        $marks = AgentEntry::query()->sole()->facts['marks'];
        $this->assertSame([8, 4], [$marks['counted'], $marks['near']]);
    }

    public function test_rizqims_and_the_restaurants_own_people_count_for_nothing(): void
    {
        $other = $this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'Sinov']);
        $store = $this->storeOf($this->place);
        $staff = new User();
        $staff->forceFill(['name' => 'Oshpaz', 'role' => UserRole::COOK, 'store_id' => $store->id, 'phone' => '+998935550077', 'telegram_id' => '77001'])->save();
        $member = new User();
        $member->forceFill(['name' => 'Jamoa', 'role' => UserRole::PLATFORM, 'platform_role' => 'support', 'platform_roles' => ['support'], 'phone' => '+998935550088', 'telegram_id' => '88001'])->save();

        foreach ([
            'the agent, by phone' => ['phone' => $this->agent->phone], 'by Telegram' => ['telegram_id' => (string) $this->agent->telegram_id],
            'another, blocked' => ['phone' => $other->phone], 'by Telegram too' => ['telegram_id' => (string) $other->telegram_id],
            'the owner' => ['phone' => $this->place->owner_phone], 'staff' => ['phone' => '998 93 555 00 77'], 'staff by Telegram' => ['telegram_id' => '77001'],
            'the team' => ['phone' => '+998935550088'], 'the team by Telegram' => ['telegram_id' => '88001'],
        ] as $who => $with) {
            $this->delivered($this->place, '2027-01-12 12:00', by: $this->customer($with));
            $this->assertSame(0, $this->counted(), $who);
        }
        // With everybody who is one with them, though they never ordered from that account
        $friend = $this->customer();
        $this->device($friend, 'shared');
        $this->delivered($this->place, '2027-01-12 13:00', by: $friend, with: self::door('41.4'));
        $this->delivered($this->place, '2027-01-12 14:00', with: self::door('41.4'));
        $this->assertSame(1, $this->counted());
        $this->device($staff, 'shared');
        $this->assertSame(0, $this->counted());
        // Somebody's staff elsewhere is a customer here
        $elsewhere = $this->openedPlace($this->agent, '2027-01-11 10:00');
        $this->delivered($elsewhere, '2027-01-12 12:00', by: $this->customer(['phone' => '+998935550077']));
        $this->assertSame(1, $this->counted($elsewhere));
    }

    public function test_only_delivered_orders_of_rizqims_apps_within_the_days(): void
    {
        $this->delivered($this->place, '2027-01-11 09:59:59');
        $early = $this->placed($this->place, '2027-01-11 09:59:59');
        $this->travelTo($this->at('2027-01-11 11:00'));
        $this->deliver($early);
        foreach (['pos_hall', 'pos_takeaway', 'aggregator'] as $channel) {
            $this->delivered($this->place, '2027-01-12 12:00', with: ['channel' => $channel]);
        }
        $this->delivered($this->place, '2027-01-12 12:00')->delete();
        $this->delivered($this->place, '2027-01-12 12:00')->forceFill(['status' => OrderStatus::CANCELED])->saveQuietly();
        $this->placed($this->place, '2027-01-12 12:00');
        $this->assertSame(0, $this->counted());

        $this->delivered($this->place, '2027-02-20 09:59:59');
        $this->delivered($this->place, '2027-02-20 10:00:00');
        $slow = $this->placed($this->place, '2027-02-20 09:00');
        $this->travelTo($this->at('2027-02-20 10:00'));
        $this->deliver($slow);
        $this->assertSame(1, $this->counted());
    }

    public function test_a_refund_undoes_it_until_it_is_in_a_list(): void
    {
        $orders = [];
        foreach (['12', '13', '14'] as $day) {
            $orders[] = $this->delivered($this->place, "2027-01-{$day} 12:00");
        }
        $this->refundPart($orders[1], '90000', '90000');
        $this->runAll();
        $this->travelTo($this->at('2027-02-02 12:00'));
        $this->refundWhole($orders[0]);
        $this->assertSame([2, 0], [$this->counted(), $this->runAll()]);
        $this->delivered($this->place, '2027-02-03 12:00');
        $this->runAll();
        $this->assertSame(['A 7777 2027-01-14 2027-01', 'A -7777 2027-01-14 2027-01', 'A 7777 2027-02-03 2027-02'], $this->lines(AgentEntryKind::OPENING), 'undone where it was written');

        $last = AgentEntry::query()->latest('id')->firstOrFail();
        $this->makePayout($list = $this->makeList($this->office, '2027-02-01', '2027-02-15'), $last->contract, '7777.00', $last);
        $this->refundWhole($orders[2]);
        $this->assertSame([0, 3], [$this->runAll(), $this->place->refresh()->pay_counted], 'it is settled');
        // The list came to nothing: it is looked at again
        $last->update(['payout_id' => null]);
        $list->update(['state' => 'rejected', 'decided_by' => $this->office->id, 'decided_at' => now(), 'reject_reason' => 'Sinov']);
        $this->assertSame(2, $this->counted());
        $this->assertSame(0, (int) AgentEntry::query()->sum('amount'));
    }

    /** Earned, undone and both lines listed: nothing was paid for it, so it can still be earned. */
    public function test_a_list_with_a_line_and_its_opposite_has_paid_nothing(): void
    {
        $orders = array_map(fn (string $day) => $this->delivered($this->place, "2027-01-{$day} 12:00"), ['12', '13', '14']);
        $this->runAll();
        $this->refundWhole($orders[2]);
        $this->runAll();
        $entries = AgentEntry::query()->orderBy('id')->get();
        $this->makePayout($this->makeList($this->office), $entries[0]->contract, '100.00', ...$entries);
        $this->delivered($this->place, '2027-02-03 12:00');
        $this->runAll();
        $this->assertSame('A 7777 2027-02-03 2027-02', $this->lines(AgentEntryKind::OPENING)[2] ?? null);
    }

    /** Taken out of the store, by the owner's own button, they are still its people of these days: that account, and who shares a device with it. */
    public function test_staff_who_left_since_the_opening_count_for_nothing(): void
    {
        $store = $this->storeOf($this->place);
        $cook = fn (string $phone): User => tap(new User(), fn (User $user) => $user->forceFill(['name' => 'Oshpaz', 'role' => UserRole::COOK, 'store_id' => $store->id, 'phone' => $phone, 'telegram_id' => '77' . substr($phone, -4)])->save());
        $before = $cook('+998935550071');
        $this->travelTo($this->at('2027-01-09 12:00'));
        $before->retireFromStore();
        $since = $cook('+998935550072');
        $this->delivered($this->place, '2027-01-12 12:00', by: $since);
        $this->assertSame(0, $this->counted());
        $this->travelTo($this->at('2027-01-13 12:00'));
        $since->retireFromStore();
        $this->assertSame(0, $this->counted());
        $other = $this->customer(['phone' => null, 'telegram_id' => null]);
        $this->device($other, 'of the cook');
        $this->device($since, 'of the cook');
        $this->delivered($this->place, '2027-01-14 12:00', by: $other);
        $this->assertSame(0, $this->counted());
        $this->delivered($this->place, '2027-01-14 13:00');
        $this->assertSame(1, $this->counted());
        // Who left before it was opened is a customer as any other
        $this->delivered($this->place, '2027-01-15 12:00', by: $before);
        $this->assertSame(2, $this->counted());
    }

    /** Nothing is left to tell whose they were: all of them together are one person. Whoever can be told counts for nothing as before. */
    public function test_erased_accounts_are_one_person(): void
    {
        $erase = function (User $user): void {
            DeviceAccountLink::query()->where('user_id', $user->id)->delete();
            $user->forceFill(['phone' => null, 'telegram_id' => null, 'erased_at' => now()])->save();
        };
        foreach (['12', '13', '14', '15'] as $day) {
            $this->delivered($this->place, "2027-01-{$day} 12:00", by: $customer = $this->customer());
            $erase($customer);
            $this->assertSame(1, $this->counted());
        }
        $this->delivered($this->place, '2027-01-16 12:00');
        $this->assertSame(2, $this->counted(), 'beside anybody else');
        $cook = new User();
        $cook->forceFill(['name' => 'Oshpaz', 'role' => UserRole::COOK, 'store_id' => $this->storeOf($this->place)->id, 'phone' => '+998935550073'])->save();
        $this->delivered($this->place, '2027-01-17 12:00', by: $cook);
        $cook->retireFromStore();
        $erase($cook);
        $this->assertSame(2, $this->counted(), 'a cook erased takes no honest one with them');
        $this->assertSame([], $this->lines(AgentEntryKind::OPENING));
    }

    /** One opening for one place, to whoever opened it, wherever the place goes. */
    public function test_who_opened_it_is_paid_and_once(): void
    {
        $b = $this->makeAgent(name: 'B');
        $this->makeContract($b);
        $this->move($this->place, $b, '2027-01-12 12:00');
        foreach (['13', '14', '15', '16', '17', '18'] as $day) {
            $this->delivered($this->place, "2027-01-{$day} 12:00");
        }
        $this->runAll();
        $this->move($this->place, $this->agent, '2027-01-19 12:00');
        $this->assertSame(0, $this->runAll());
        $this->assertSame(['A 7777 2027-01-15 2027-01'], $this->lines(AgentEntryKind::OPENING));
    }

    public function test_opened_by_hand_it_is_of_who_held_it_and_only_if_they_brought_the_owner(): void
    {
        $b = $this->makeAgent(name: 'B');
        $this->makeContract($b);
        $brought = $this->openedPlace($b, '2027-01-11 10:00', byHand: true);
        $not = $this->openedPlace($b, '2027-01-11 10:00', ['consent_at' => null], byHand: true);
        $this->move($brought, $this->agent, '2027-01-12 09:00');
        foreach ([$brought, $not] as $place) {
            foreach (['12', '13', '14'] as $hour) {
                $this->delivered($place, "2027-01-12 {$hour}:00");
            }
        }
        $this->runAll();
        $this->assertSame(['B 7777 2027-01-12 2027-01'], $this->lines(AgentEntryKind::OPENING));
        $this->assertNull($not->refresh()->pay_counted);
    }

    public function test_the_contract_covers_the_opening_and_the_day_it_is_earned(): void
    {
        $b = $this->makeAgent(name: 'B');
        $contract = $this->makeContract($b, ['starts_on' => '2027-01-12']);
        $place = $this->openedPlace($b, '2027-01-11 10:00');
        foreach (['13', '14', '15'] as $day) {
            $this->delivered($place, "2027-01-{$day} 12:00");
        }
        $this->runAll();
        $contract->update(['starts_on' => '2027-01-11', 'ends_on' => '2027-01-14']);
        $this->runAll();
        $this->assertSame([], $this->lines(AgentEntryKind::OPENING));
        $contract->update(['ends_on' => '2027-01-15']);
        $this->runAll();
        $this->assertSame(['B 7777 2027-01-15 2027-01'], $this->lines(AgentEntryKind::OPENING));
    }

    public function test_what_is_worth_a_look_is_written_beside_it(): void
    {
        $b = $this->makeAgent(name: 'B');
        $this->makeContract($b);
        $known = $this->customer(['created_at' => '2026-11-11 00:00:00']);
        $elsewhere = $this->openedPlace($b, '2027-01-11 10:00');
        $this->delivered($elsewhere, '2027-01-11 12:00', by: $known);
        $this->delivered($elsewhere, '2027-01-11 13:00');
        $this->delivered($elsewhere, '2027-01-11 14:00');
        $this->runAll();

        $this->delivered($this->place, '2027-01-12 12:00', by: $known, with: ['order_type' => 'pickup']);
        $this->delivered($this->place, '2027-01-12 13:00', by: $known);
        $this->delivered($this->place, '2027-01-12 14:00', by: $this->customer(['telegram_id' => (string) $b->telegram_id]));
        $this->delivered($this->place, '2027-01-13 12:00', with: ['order_type' => 'pickup', 'payment_method' => 'click']);
        $this->delivered($this->place, '2027-01-14 12:00');
        $this->storeOf($this->place)->forceFill(['credit_limit' => '-1'])->save();
        $this->runAll();
        $marks = AgentEntry::query()->where('place_id', $this->place->id)->sole()->facts['marks'];
        $this->assertSame([
            'counted' => 3, 'joined' => 1, 'left_out' => 1, 'near' => 0, 'elsewhere' => 1, 'new_accounts' => 2, 'cash_pickup' => 1,
            'first_at' => $this->at('2027-01-12 12:00')->toIso8601String(), 'last_at' => $this->at('2027-01-14 12:00')->toIso8601String(), 'debt_over_limit' => true,
        ], array_replace(array_fill_keys(['counted', 'joined', 'left_out', 'near', 'elsewhere', 'new_accounts', 'cash_pickup', 'first_at', 'last_at', 'debt_over_limit'], null), $marks));
    }
}
