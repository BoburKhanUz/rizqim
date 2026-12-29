<?php

namespace Tests\Feature\Courier\Cash;

use App\Domain\Courier\Cash\RetryCourierCashBookings;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Enums\OrderStatus;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Phase 7, K2-FM2: a street with couriers, foods and cash, and what the store's books should say of it. The street is played first and is
 * true whatever the program writes: who carries which food, where each one ended, who has the customer's money. The program hears of it only
 * through its routes: a courier's phone (which may be out of the network, and sends what was pressed later), and the staff's screens. Then
 * its books are held against the street, order by order and courier by courier.
 *
 * The people here do what people can do. A courier says what is so (they may forget to say that they took the food, never that they did
 * not; and now and then somebody presses "delivered" of the wrong order: cashGoesAstray(), foundAndTakenAgain()). Whoever takes over an order that
 * is out takes the food from the one who has it in hand, else from the store. The staff decide an
 * issue after they have asked: by the street. Where they cannot ask (the phone is off) they may be wrong, and it is put right later.
 *
 * Until something is told, or decided, the books cannot know it: pending() says of an order that there is such a thing, out of the street's
 * own knowledge and the issues the staff see. Each order comes to its end (finish()), nothing is pending there, and the books are exact.
 */
trait CourierWorld
{
    use FoodFixtures;

    /** @var array<int, array{device: \App\Models\Device, token: string, user: User}> by courier id */
    protected array $crew = [];

    /**
     * By order id. A food: `at` = c:ID (in the courier's hands) | store | gone | customer; `owed` = who it was written off to; `lost` = who
     * had lost it; `took` = the moment it was taken last; `off` = who it was ever written off to. `cash`: whose hands the customer's money is in (id), or null.
     *
     * @var array<int, array{delivery: Delivery, worth: int, foods: list<array{at: string, owed: int|null, lost: int|null, took: int, off?: int}>, cash: int|null, by: int|null, silent: array<int, bool>, had: array<int, int>, extra: array<int, int>, closed: array<int, int>, dish: bool, over: bool, unsaid?: bool, stale?: int, mistaken?: bool}>
     */
    protected array $street = [];

    /** @var array<int, array{on: bool, queue: list<array<string, mixed>>, view: array<int, array{state: string, pending: bool, back: bool, named: int|null}>}> */
    protected array $net = [];

    /** @var array<int, int> what a courier paid in less what they were given, and other sums that are about no order */
    protected array $paid = [];

    /** @var array<int, int> paid in for food that was found later, and handed back past the books (which owe a courier nothing for it) */
    private array $byHand = [];

    /** @var array<string, int> */
    protected array $did = [];

    /** How often an order was held against the books, and how often there was something the books could not know yet */
    protected int $agreed = 0;

    protected int $waited = 0;

    protected int $orders = 0;

    /** @var array<int, array<int, array{state: string, pending: bool, back: bool, named: int|null}>> what the phones show, until something happens */
    private array $screens = [];

    /** @var list<string> what happened, to read a failure by */
    protected array $diary = [];

    private int $moment = 0;

    private bool $booksRefuse = false;

    /** @param  list<array{device: \App\Models\Device, token: string, user: User}>  $phones */
    protected function openStreet(array $phones): void
    {
        foreach ($phones as $phone) {
            $id = (int) $phone['user']->id;
            $this->crew[$id] = $phone;
            $this->net[$id] = ['on' => true, 'queue' => [], 'view' => []];
            $this->paid[$id] = 0;
        }
        CourierCashEntry::creating(function () {
            if ($this->booksRefuse) {
                throw new \RuntimeException('no line now');
            }
        });
    }

    protected function closeStreet(): void
    {
        CourierCashEntry::flushEventListeners();
        CourierCashEntry::clearBootedModels();
    }

    /** One action chosen by the dice; false: there was nothing it could be done to. */
    protected function something(): bool
    {
        $actions = ['take' => 18, 'takeSilently' => 12, 'arrive' => 5, 'failsAtTheDoor' => 16, 'deliver' => 9, 'find' => 12, 'bringFound' => 1, 'say' => 3,
            'goOff' => 7, 'goOn' => 7, 'give' => 8, 'again' => 22, 'cancel' => 4, 'backOrLost' => 20, 'decideOne' => 6, 'paysIn' => 3, 'givenBack' => 2,
            'writeOff' => 1, 'dish' => 1, 'transfer' => 1, 'retry' => 2, 'daysLater' => 6,
            'cashGoesAstray' => 25, 'foundAndTakenAgain' => 10];
        $dice = mt_rand(1, array_sum($actions));
        foreach ($actions as $action => $weight) {
            if (($dice -= $weight) <= 0) {
                break;
            }
        }
        $this->travel(3)->seconds();
        $done = $this->{$action}();
        if ($done) {
            $this->screens = [];
            $this->did[$action] = ($this->did[$action] ?? 0) + 1;
        }

        return $done;
    }

    // --- what couriers do

    private function take(bool $say = true): bool
    {
        [$c, $o] = $this->pick(fn (int $c, int $o, array $view) => $this->inHand($o, $c, false) === null && ($view['state'] === 'accepted' || $view['pending']) && ($say || $view['pending']));
        if ($o === null) {
            return false;
        }
        $screen = $this->net[$c]['view'][$o];
        if ($say) {
            $answer = $this->press($c, 'picked_up', $o);
            if (($answer['reason'] ?? null) === 'cash_limit') {
                $due = (int) (float) $answer['data']['due'];
                $this->note("{$this->who($c)} owes {$due} first");
                $this->assertGreaterThan(0, $due);
                if (mt_rand(1, 4) > 1) {
                    $this->receive($this->crew[$c]['user'], (string) $due)->assertOk();
                    $this->paid[$c] += $due;
                    $answer = $this->press($c, 'picked_up', $o);
                }
            }
            if (($answer['reason'] ?? null) === 'cash_limit') {
                return true;
            }
            $this->assertContains($answer['status'], ['applied', 'queued'], json_encode($answer) . $this->story());
        }
        $this->takes($c, $o, $screen, !$say);

        return true;
    }

    private function takeSilently(): bool
    {
        return $this->take(false);
    }

    /**
     * From whoever has it on the way: the one their app names, or one whose own app has no such order any more (who still reads it as theirs
     * takes it to the customer). Else what lies in the store, or what is cooked now.
     *
     * @param  array{state: string, pending: bool, back: bool, named: int|null}  $screen  what their app showed when they went for it
     */
    private function takes(int $c, int $o, array $screen, bool $silent = false): void
    {
        $from = null;
        $gives = array_filter(array_keys($this->crew), fn (int $other) => $screen['pending'] && $other !== $c
            && ($other === $screen['named'] || !isset($this->look($other)[$o])));
        foreach ($this->street[$o]['foods'] as $i => $food) {
            if ($food['owed'] === null && (($food['at'] === 'store' && !isset($food['off'])) || in_array($food['at'], array_map(fn (int $other) => "c:{$other}", $gives), true))
                && ($from === null || [$food['at'] !== 'store', $food['took']] > [$this->street[$o]['foods'][$from]['at'] !== 'store', $this->street[$o]['foods'][$from]['took']])) {
                $from = $i;
            }
        }
        if ($from === null) {
            $this->street[$o]['foods'][] = ['at' => 'store', 'owed' => null, 'lost' => null, 'took' => 0];
            $from = array_key_last($this->street[$o]['foods']);
        }
        $was = $this->street[$o]['foods'][$from]['at'];
        $this->street[$o]['foods'][$from]['at'] = "c:{$c}";
        $this->street[$o]['foods'][$from]['took'] = ++$this->moment;
        $this->street[$o]['had'][$c] = $from;
        if ($silent) {
            $this->street[$o]['silent'][$c] = $this->street[$o]['unsaid'] = true;
        }
        $this->note("{$this->who($c)} takes food " . ($from + 1) . " of #{$o} from " . (str_starts_with($was, 'c:') ? $this->who((int) substr($was, 2)) : $was) . ($silent ? ', says nothing' : ''));
    }

    /** They have food nobody knows of, and their app still asks for the pickup. */
    private function say(): bool
    {
        [$c, $o] = $this->pick(fn (int $c, int $o, array $view) => $this->inHand($o, $c, false) !== null && ($view['state'] === 'accepted' || $view['pending']));
        if ($o === null) {
            return false;
        }
        $answer = $this->press($c, 'picked_up', $o);
        if (($answer['reason'] ?? null) === 'cash_limit') {
            $due = (int) (float) $answer['data']['due'];
            $this->receive($this->crew[$c]['user'], (string) $due)->assertOk();
            $this->paid[$c] += $due;
            $answer = $this->press($c, 'picked_up', $o);
        }
        $this->assertContains($answer['status'], ['applied', 'queued'], json_encode($answer) . $this->story());

        return true;
    }

    private function arrive(): bool
    {
        [$c, $o] = $this->pick(fn (int $c, int $o, array $view) => $view['state'] === 'picked_up' && $this->inHand($o, $c) !== null);
        if ($o === null) {
            return false;
        }
        $this->press($c, 'arrived', $o, ok: true);

        return true;
    }

    private function failsAtTheDoor(): bool
    {
        [$c, $o] = $this->pick(fn (int $c, int $o, array $view) => in_array($view['state'], ['picked_up', 'at_customer'], true) && $this->inHand($o, $c) !== null);
        if ($o === null) {
            return false;
        }
        if ($this->net[$c]['view'][$o]['state'] === 'picked_up') {
            $this->press($c, 'arrived', $o, ok: true);
        }
        $this->travel(601)->seconds();
        $this->press($c, 'failed', $o, ['reason' => 'absent'], true);

        return true;
    }

    /** The customer takes one food, and pays for it once. */
    private function deliver(): bool
    {
        [$c, $o] = $this->pick(fn (int $c, int $o, array $view) => !$view['back'] && $view['state'] !== 'offered' && $this->inHand($o, $c) !== null && $this->street[$o]['by'] === null);
        if ($o === null) {
            return false;
        }
        $this->handsOver($c, $o);

        return true;
    }

    private function handsOver(int $c, int $o): void
    {
        $food = $this->inHand($o, $c) ?? $this->fail("Nothing to hand over: #{$o}" . $this->story());
        $this->street[$o]['foods'][$food]['at'] = 'customer';
        $this->street[$o]['foods'][$food]['owed'] = null;
        $this->street[$o]['by'] = $c;
        $this->street[$o]['cash'] = $this->street[$o]['worth'] > 0 ? $c : null;
        $this->note("{$this->who($c)} hands over food " . ($food + 1) . " of #{$o}");
        $this->booksRefuse = $this->net[$c]['on'] && mt_rand(1, 12) === 1;
        $this->press($c, 'delivered', $o, ok: true);
        $this->booksRefuse = false;
    }

    /** What was written off turns up, with the one who had lost it. */
    private function find(): bool
    {
        $found = [];
        foreach ($this->street as $o => $order) {
            foreach ($order['foods'] as $i => $food) {
                if (!$order['over'] && $food['at'] === 'gone' && $food['lost'] !== null && $this->inHand($o, $food['lost']) === null) {
                    $found[] = [$o, $i, $food['lost']];
                }
            }
        }
        if ($found === []) {
            return false;
        }
        [$o, $i, $c] = $found[mt_rand(0, count($found) - 1)];
        $this->street[$o]['foods'][$i]['at'] = "c:{$c}";
        $this->street[$o]['foods'][$i]['took'] = ++$this->moment;
        $this->note("{$this->who($c)} finds food " . ($i + 1) . " of #{$o}");

        return true;
    }

    /** Found, and brought to the store: the staff take the debt off. */
    private function bringFound(): bool
    {
        foreach ($this->street as $o => $order) {
            foreach ($order['foods'] as $i => $food) {
                if (str_starts_with($food['at'], 'c:') && $food['owed'] !== null && !$this->pending($o)) {
                    $this->bringsBack($o, $i);

                    return true;
                }
            }
        }

        return false;
    }

    private function goOff(): bool
    {
        $c = array_rand($this->crew);
        if (!$this->net[$c]['on']) {
            return false;
        }
        $this->look($c);
        $this->net[$c]['on'] = false;
        $this->note("{$this->who($c)} is out of the network");

        return true;
    }

    private function goOn(?int $c = null): bool
    {
        $c ??= array_rand($this->crew);
        if ($this->net[$c]['on']) {
            return false;
        }
        $this->net[$c]['on'] = true;
        $queue = $this->net[$c]['queue'];
        $this->net[$c]['queue'] = [];
        $this->note("{$this->who($c)} is back: " . implode(', ', array_map(fn (array $op) => "{$op['type']} #{$op['order']}", $queue)));
        if ($queue !== []) {
            $results = $this->sync($this->crew[$c], array_map(fn (array $op) => array_diff_key($op, ['order' => true]), $queue))->assertOk()->json('data.results');
            $this->note('  ' . implode(', ', array_map(fn (array $one) => $one['status'] . (isset($one['reason']) ? ":{$one['reason']}" : ''), $results)));
            foreach ($results as $one) {
                $this->assertContains($one['status'], ['applied', 'duplicate', 'rejected'], $this->story());
            }
        }

        return true;
    }

    // --- what the staff do

    private function order(): ?int
    {
        $on = array_keys(array_filter($this->net, fn (array $net) => $net['on']));
        if ($on === []) {
            return null;
        }
        $c = $on[mt_rand(0, count($on) - 1)];
        $worth = [50000, 50000, 30000, 80000, 0][mt_rand(0, 4)];
        $order = $this->deliveryOrder(OrderStatus::READY, $worth > 0 ? ['payment_method' => 'cash', 'total_price' => $worth] : ['payment_method' => 'paylov', 'payment_status' => 'paid', 'total_price' => 50000]);
        $this->assign($order, $this->crew[$c]['user']);
        $delivery = $this->deliveryOf($order) ?? $this->fail('no delivery');
        $o = (int) $order->id;
        $this->street[$o] = ['delivery' => $delivery, 'worth' => $worth, 'foods' => [], 'cash' => null, 'by' => null, 'silent' => [], 'had' => [], 'extra' => [], 'closed' => [], 'dish' => false, 'over' => false];
        $this->note("#{$o} ({$worth}) is given to {$this->who($c)}");
        $this->look($c);

        return $o;
    }

    /** A new order, or one that is going goes to another courier, or to the same. */
    private function give(): bool
    {
        $going = $this->going();
        if (count($going) < 2) {
            return $this->order() !== null;
        }

        return $this->reassign($going[mt_rand(0, count($going) - 1)]);
    }

    private function again(): bool
    {
        // Where the food is off everybody's hands, as the staff see it, somebody is sent for the next
        $free = array_values(array_filter($this->going(), fn (int $o) => $this->row($o)->state === 'failed'));

        return $free !== [] && $this->reassign($free[mt_rand(0, count($free) - 1)]);
    }

    private function reassign(int $o, ?int $c = null): bool
    {
        $c ??= array_rand($this->crew);
        $answer = $this->dispatch($this->manager, 'POST', "deliveries/{$this->street[$o]['delivery']->uuid}/reassign", ['courier_id' => $c]);
        $this->assertContains($answer->getStatusCode(), [200, 409, 422], $answer->getContent() . $this->story());
        $this->note("#{$o} goes to {$this->who($c)}: {$answer->getStatusCode()}");
        $this->look($c);

        return true;
    }

    private function cancel(): bool
    {
        $going = $this->going();
        if ($going === []) {
            return false;
        }
        $o = $going[mt_rand(0, count($going) - 1)];
        $this->cancels($o);

        return true;
    }

    private function cancels(int $o): void
    {
        $answer = $this->setStatus($this->street[$o]['delivery']->order, $this->owner, 'canceled');
        $this->note("#{$o} is cancelled: {$answer->getStatusCode()}");
        $answer->assertOk();
    }

    /** The staff write down what became of the food of whoever has it on paper: after they saw it, or were told, or by guess. */
    private function backOrLost(?int $o = null): bool
    {
        $rows = [];
        foreach ($o !== null ? [$o] : array_keys($this->street) as $one) {
            $row = $this->row($one);
            if (!$this->street[$one]['over'] && $row->cash_held_by !== null && in_array($row->state, ['failed', 'canceled', 'delivered'], true)) {
                $rows[$one] = (int) $row->cash_held_by;
            }
        }
        if ($rows === []) {
            return false;
        }
        $at = array_rand($rows);
        $c = $rows[$at];
        $food = $this->inHand($at, $c, false);
        $result = $o !== null ? 'received' : (mt_rand(1, 3) === 1 ? 'received' : 'lost');
        if ($food === null) {
            // They do not have it, and the staff cannot know yet: the phone that would say so is off, or nobody has looked at what it said
            // (Of an order that was paid before, there is no money to ask about: they write down what they see)
            $this->assertTrue($this->pending($at) || $this->street[$at]['worth'] === 0, "{$this->who($c)} is said to have food of #{$at}, and nothing is left to be told" . $this->story());
            $food = $this->street[$at]['had'][$c] ?? null;
            if ($food === null || $this->street[$at]['foods'][$food]['owed'] !== null) {
                return false;
            }
        }
        $answer = $this->dispatch($this->manager, 'POST', "deliveries/{$this->street[$at]['delivery']->uuid}/returned", ['result' => $result, 'note' => 'Yiqilib tushgan'])->assertOk();
        $real = $this->street[$at]['foods'][$food]['at'] === "c:{$c}";
        $this->note("staff: {$this->who($c)}'s food of #{$at} is {$result}" . ($real ? '' : ' (they are wrong)'));
        if ($real) {
            $this->street[$at]['foods'][$food]['at'] = $result === 'lost' ? 'gone' : 'store';
        }
        if ($result === 'lost') {
            $this->street[$at]['foods'][$food]['lost'] = $real ? $c : null;
            // What the customer has by now is not owed for: the books learn it later
            $this->street[$at]['foods'][$food]['owed'] = $this->street[$at]['foods'][$food]['at'] === 'customer' ? null : $c;
            $this->street[$at]['foods'][$food]['off'] = $c;
        }

        return $answer->getStatusCode() === 200;
    }

    /** An issue is decided after a word with the courier: by the street. */
    private function decideOne(?int $only = null): bool
    {
        $issues = array_values(array_filter($this->dispatch($this->manager, 'GET', 'issues')->assertOk()->json('data.issues'), function (array $issue) use ($only) {
            $o = $this->orderBy($issue['delivery_uuid']);

            // They ask the courier first: one who does not answer is asked later
            return ($only === null || $o === $only) && $this->net[$issue['courier']['id']]['on'];
        }));
        if ($issues === []) {
            return false;
        }
        $issue = $issues[$only !== null ? 0 : mt_rand(0, count($issues) - 1)];
        $o = $this->orderBy($issue['delivery_uuid']);
        $c = $issue['courier']['id'];
        $order = $this->street[$o];
        $can = $issue['decisions'];
        $theirs = $order['by'] === $c;
        $customers = array_search('customer', array_column($order['foods'], 'at'), true);
        $has = $order['cash'] === $c;
        $decision = match (true) {
            // Was it the one they had lost (or, if they had lost none, the one that somebody else is said to have lost), or another?
            $issue['reason'] === 'lost_then_delivered' => (in_array($c, array_column($order['foods'], 'off'), true) ? ($order['foods'][$customers]['off'] ?? null) === $c : isset($order['foods'][$customers]['off']))
                ? 'dismiss' : (in_array('cash_kept', $can, true) ? 'cash_kept' : 'cash_returned'),
            in_array('mark_delivered', $can, true) => $theirs ? 'mark_delivered' : 'dismiss',
            in_array('cash_kept', $can, true) && $has => in_array('cash_returned', $can, true) && mt_rand(1, 3) === 1 ? 'cash_returned' : 'cash_kept',
            $theirs && in_array('cash_returned', $can, true) => 'cash_returned',
            in_array('cash_settled', $can, true) => 'cash_settled',
            default => 'dismiss',
        };
        $this->assertContains($decision, $can, $this->story());
        if ($has && $issue['reason'] !== 'over_limit' && in_array($decision, ['dismiss', 'cash_settled'], true) && $issue['reason'] !== 'lost_then_delivered') {
            $this->assertContains($o, $this->alreadyBooked($c), "{$this->who($c)} has the cash of #{$o}, and no decision writes it ({$issue['reason']}: " . implode(',', $can) . ')' . $this->story());
        }
        $answer = $this->dispatch($this->manager, 'POST', "issues/{$issue['uuid']}/resolve", ['decision' => $decision]);
        $this->note("staff: {$issue['reason']}:{$issue['type']} of {$this->who($c)}, #{$o}: {$decision} -> {$answer->getStatusCode()}" . ($answer->getStatusCode() === 200 ? '' : $answer->getContent()));
        $this->assertSame(200, $answer->getStatusCode(), $answer->getContent() . $this->story());
        $this->did["{$issue['reason']}: {$decision}"] = ($this->did["{$issue['reason']}: {$decision}"] ?? 0) + 1;
        if ($decision === 'cash_returned') {
            $this->street[$o]['cash'] = null;
        }
        if (in_array($decision, ['dismiss', 'cash_settled'], true) && $issue['reason'] !== 'over_limit') {
            $this->settleTheRest($o, $c);
        }

        return true;
    }

    /** The issue is closed without a word about the food that the courier turned out to have: they bring it, or pay for it by hand. */
    private function settleTheRest(int $o, int $c): void
    {
        $view = $this->look($c)[$o] ?? null;
        $this->street[$o]['unsaid'] = true;
        foreach ($this->street[$o]['foods'] as $i => $food) {
            if ($food['at'] !== "c:{$c}" || ($food['owed'] === $c)) {
                continue;
            }
            if ((int) $this->row($o)->cash_held_by === $c && $food['owed'] === null) {
                continue;
            }
            if ($view !== null && !$view['back'] && $food['owed'] === null) {
                // Theirs still: they go on with it, and the app asks for the pickup
                $this->street[$o]['silent'][$c] = true;

                continue;
            }
            $this->takeOffPaper($o, $i);
            if ($food['owed'] !== null || mt_rand(0, 1) === 0) {
                $this->bringsBack($o, $i);
            } else {
                $this->street[$o]['foods'][$i]['at'] = 'gone';
                $this->street[$o]['foods'][$i]['owed'] = $c;
                $this->note("{$this->who($c)} has lost food " . ($i + 1) . " of #{$o}, on no paper: a charge by hand");
                $this->byHand($o, $c, $this->street[$o]['worth'], 'Ovqat yo\'qolgan');
            }
        }
        unset($this->street[$o]['silent'][$c]);
        if ($view !== null && !$view['back'] && $this->inHand($o, $c, false) !== null && (int) $this->row($o)->cash_held_by !== $c) {
            $this->street[$o]['silent'][$c] = true;
        }
    }

    /**
     * The staff have seen what became of this food, and the paper has it with somebody the courier took it from: it is written down as back.
     * Not possible while the order is on its way with the next one: whoever takes food then is written down for it.
     */
    private function takeOffPaper(int $o, int $i): void
    {
        $holder = $this->row($o)->cash_held_by;
        if ($holder === null || ($this->street[$o]['had'][$holder] ?? null) !== $i) {
            return;
        }
        $answer = $this->dispatch($this->manager, 'POST', "deliveries/{$this->street[$o]['delivery']->uuid}/returned", ['result' => 'received']);
        $this->note("staff: food " . ($i + 1) . " of #{$o} is not with {$this->who($holder)}: {$answer->getStatusCode()}");
        $this->assertContains($answer->getStatusCode(), [200, 409], $answer->getContent());
        if ($answer->getStatusCode() === 409) {
            $this->street[$o]['stale'] = $holder;
        }
    }

    /** A sum about the order on $c's account, with the order where it may be. */
    private function byHand(int $o, int $c, int $sum, string $why): void
    {
        if ($sum === 0) {
            return;
        }
        $body = ['amount' => (string) $sum, 'reason' => $why];
        $answer = $this->cash("{$c}/charge", $body + ['order_uuid' => $this->street[$o]['delivery']->order->uuid]);
        if ($answer->getStatusCode() === 200) {
            return;
        }
        $answer->assertStatus(409)->assertJsonPath('data.reason', 'already_charged');
        $this->cash("{$c}/charge", $body)->assertOk();
        // Not a line of this order: the books of the order lack it, the account does not
        $this->street[$o]['closed'][$c] = ($this->street[$o]['closed'][$c] ?? 0) - $sum;
    }

    /** The food comes to the store. Whoever it was written off to owes nothing any more. */
    private function bringsBack(int $o, int $i): void
    {
        $food = $this->street[$o]['foods'][$i];
        $this->street[$o]['foods'][$i]['at'] = 'store';
        $this->note('food ' . ($i + 1) . " of #{$o} is brought back" . ($food['owed'] !== null ? ", {$this->who($food['owed'])} was charged for it" : ''));
        if ($food['owed'] === null) {
            return;
        }
        $this->street[$o]['foods'][$i]['owed'] = null;
        $worth = $this->street[$o]['worth'];
        if ($worth > 0) {
            // Off the account by hand: at the most what they owe in all, else it is given back at the till
            $balance = (int) (float) $this->balance($this->crew[$food['owed']]['user']);
            if ($balance >= $worth) {
                $this->cash("{$food['owed']}/shortage", ['amount' => (string) $worth, 'reason' => 'Ovqat topildi'])->assertOk();
            } else {
                $this->note("  {$worth} are given back by hand: they had paid it in");
                $this->byHand[$food['owed']] = ($this->byHand[$food['owed']] ?? 0) + $worth;
            }
        }
        $this->street[$o]['closed'][$food['owed']] = ($this->street[$o]['closed'][$food['owed']] ?? 0) + $worth;
    }

    private function paysIn(): bool
    {
        $c = array_rand($this->crew);
        $sum = mt_rand(1, 60) * 1000;
        $answer = $this->receive($this->crew[$c]['user'], (string) $sum);
        $this->assertContains($answer->getStatusCode(), [200, 422]);
        $this->paid[$c] += $answer->getStatusCode() === 200 ? $sum : 0;

        return $answer->getStatusCode() === 200;
    }

    private function givenBack(): bool
    {
        $c = array_rand($this->crew);
        $sum = mt_rand(1, 30) * 1000;
        $answer = $this->payout($this->crew[$c]['user'], (string) $sum);
        $this->assertContains($answer->getStatusCode(), [200, 422]);
        $this->paid[$c] -= $answer->getStatusCode() === 200 ? $sum : 0;

        return $answer->getStatusCode() === 200;
    }

    private function writeOff(): bool
    {
        $c = array_rand($this->crew);
        $answer = $this->cash("{$c}/shortage", ['amount' => '500', 'reason' => 'Kamomad']);
        $this->assertContains($answer->getStatusCode(), [200, 422]);
        $this->paid[$c] += $answer->getStatusCode() === 200 ? 500 : 0;

        return $answer->getStatusCode() === 200;
    }

    /** The customer kept a dish, and the courier is asked for it: once per order. */
    private function dish(): bool
    {
        foreach ($this->street as $o => $order) {
            foreach (array_keys($order['had']) as $c) {
                if (!$order['dish'] && !$this->pending($o)) {
                    $answer = $this->cash("{$c}/charge", ['amount' => '7000', 'reason' => 'Idish', 'order_uuid' => $order['delivery']->order->uuid]);
                    if ($answer->getStatusCode() === 404) {
                        // They had it from another courier and gave it on, and never said so: the staff charge them without the order
                        $this->assertFalse(DB::table('courier_ops')->where('delivery_id', $order['delivery']->id)->where('courier_id', $c)->where('status', 'applied')->exists(), "{$this->who($c)} carried #{$o}" . $this->story());

                        return false;
                    }
                    $this->assertContains($answer->getStatusCode(), [200, 409], "{$this->who($c)}, #{$o}: " . $answer->getContent() . $this->story());
                    $this->street[$o]['dish'] = true;
                    if ($answer->getStatusCode() === 200) {
                        $this->street[$o]['extra'][$c] = ($this->street[$o]['extra'][$c] ?? 0) + 7000;
                        $this->note("{$this->who($c)} pays for a dish of #{$o}");

                        return true;
                    }
                }
            }
        }

        return false;
    }

    /** The customer had paid to the store's card, not in cash. */
    private function transfer(): bool
    {
        foreach ($this->street as $o => $order) {
            if ($order['cash'] !== null && !$this->pending($o) && $this->row($o)->state === 'delivered') {
                $this->byTransfer($o, $order['cash']);

                return true;
            }
        }

        return false;
    }

    /**
     * A courier lost the food, is sent again and hands over another one without a word of taking it: which one it was is asked. Meanwhile
     * another courier who was given the order for a moment presses "delivered" by mistake, and is believed: the cash is theirs in the books,
     * until the question is answered. The customer had paid by transfer, which the staff knew: they say it again then.
     */
    private function cashGoesAstray(): bool
    {
        foreach ($this->going() as $o) {
            $order = $this->street[$o];
            $lost = end($order['foods']);
            $c = $lost['off'] ?? null;
            $others = array_values(array_filter(array_keys($this->crew), fn (int $one) => $one !== $c && $this->net[$one]['on'] && $this->inHand($o, $one) === null
                && !in_array($one, array_column($order['foods'], 'off'), true)));
            if ($c === null || !$this->net[$c]['on'] || $lost['at'] !== 'gone' || $order['worth'] === 0 || $order['by'] !== null || $others === [] || $this->pending($o) || $this->row($o)->state !== 'failed') {
                continue;
            }
            $this->reassign($o, $others[0]);
            $this->reassign($o, $c);
            $this->takes($c, $o, $this->look($c)[$o], true);
            $this->handsOver($c, $o);
            $question = $this->issueOf($o, $c, 'lost_then_delivered');
            if ($question === null) {
                // Not booked yet: it is asked later
                $this->assertSame('due', $this->row($o)->cash_booking, $this->story());

                return true;
            }
            $this->byTransfer($o, $c);
            $this->press($others[0], 'delivered', $o);
            $this->decided($this->issueOf($o, $others[0]) ?? $this->fail("Nobody asks about {$this->who($others[0])}'s word" . $this->story()), 'cash_kept');
            $this->decided($question, 'cash_kept');
            $this->byTransfer($o, $c);

            return true;
        }

        return false;
    }

    private function byTransfer(int $o, int $c): void
    {
        $this->note("#{$o} was paid by transfer, not to {$this->who($c)}");
        $answer = $this->cash("{$c}/non-cash", ['order_uuid' => $this->street[$o]['delivery']->order->uuid, 'note' => "Kartaga o'tkazgan"]);
        $this->assertSame(200, $answer->getStatusCode(), $answer->getContent() . $this->story());
        $this->street[$o]['cash'] = null;
    }

    /**
     * The order is cancelled, and what was written off is found. Its courier presses "delivered" by mistake and is believed; the cash is taken off
     * them again, and they say that they have the food: it is on paper again, and may be lost again.
     */
    private function foundAndTakenAgain(): bool
    {
        foreach ($this->street as $o => $order) {
            foreach ($order['foods'] as $i => $food) {
                $c = $food['owed'];
                if ($order['over'] || isset($order['mistaken']) || $c === null || $food['at'] !== "c:{$c}" || $order['worth'] === 0 || $order['by'] !== null || !$this->net[$c]['on'] || $this->pending($o)
                    || $this->row($o)->state !== 'canceled' || (int) $this->row($o)->courier_id !== $c || $this->row($o)->cash_held_by !== null || $i !== array_key_last($order['foods'])) {
                    continue;
                }
                $this->street[$o]['mistaken'] = true;
                $this->press($c, 'delivered', $o);
                $this->decided($this->issueOf($o, $c) ?? $this->fail('Nobody asks' . $this->story()), 'cash_kept');
                // They have no money of it: the staff take it off with the one button there is. And it is the food that they had lost
                $this->byTransfer($o, $c);
                if (($question = $this->issueOf($o, $c, 'lost_then_delivered')) !== null) {
                    $this->decided($question, 'dismiss');
                }
                // The order is over, so the answer is no; the food is written down as with them all the same
                $this->press($c, 'picked_up', $o);
                $this->assertSame($c, (int) $this->row($o)->cash_held_by, $this->story());
                $this->street[$o]['foods'][$i]['owed'] = null;
                $this->street[$o]['foods'][$i]['took'] = ++$this->moment;

                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed>|null the open question about a word of $c's, as the staff see it */
    private function issueOf(int $o, int $c, ?string $reason = null): ?array
    {
        foreach ($this->dispatch($this->manager, 'GET', 'issues')->assertOk()->json('data.issues') as $issue) {
            if ($this->orderBy($issue['delivery_uuid']) === $o && $issue['courier']['id'] === $c && $issue['reason'] !== 'over_limit' && ($reason === null || $issue['reason'] === $reason)) {
                return $issue;
            }
        }

        return null;
    }

    /** @param  array<string, mixed>  $issue */
    private function decided(array $issue, string $decision): void
    {
        $answer = $this->dispatch($this->manager, 'POST', "issues/{$issue['uuid']}/resolve", ['decision' => $decision]);
        $this->note("staff: {$issue['reason']}:{$issue['type']} of {$this->who($issue['courier']['id'])}: {$decision} -> {$answer->getStatusCode()}");
        $this->assertSame(200, $answer->getStatusCode(), $answer->getContent() . $this->story());
        $this->did["{$issue['reason']}: {$decision}"] = ($this->did["{$issue['reason']}: {$decision}"] ?? 0) + 1;
    }

    private function retry(): bool
    {
        return app(RetryCourierCashBookings::class)->run() > 0;
    }

    /** Whatever is in a phone's queue by now is too old to be done by itself. */
    private function daysLater(): bool
    {
        if (array_sum(array_map(fn (array $net) => count($net['queue']), $this->net)) === 0 || mt_rand(1, 4) > 1) {
            return false;
        }
        $this->travel(73)->hours();
        $this->note('three days later');

        return true;
    }

    // --- the end of an order

    /** Everybody is asked, and everything is decided: the order ends, and nobody has anything of it that is not in the books. */
    protected function finish(int $o): void
    {
        $this->note("--- #{$o} comes to its end");
        foreach (array_keys($this->crew) as $c) {
            $this->goOn($c);
        }
        for ($round = 0; $round < 40; $round++) {
            $this->travel(3)->seconds();
            app(RetryCourierCashBookings::class)->run();
            if ($this->decideOne($o)) {
                continue;
            }
            $row = $this->row($o);
            if (in_array($row->state, ['delivered', 'canceled'], true)) {
                break;
            }
            // Still going: the one it is with takes it to the customer, or it is cancelled
            $c = $row->courier_id;
            $view = $c !== null ? ($this->look((int) $c)[$o] ?? null) : null;
            $this->assertNull($this->street[$o]['by'], "The customer has the food of #{$o}, and nobody was told" . $this->story());
            if ($view === null || mt_rand(1, 4) === 1) {
                $this->cancels($o);
            } elseif ($this->inHand($o, (int) $c) !== null) {
                $this->handsOver((int) $c, $o);
            } elseif ($view['state'] !== 'accepted' && !$view['pending']) {
                // The food is off their hands: somebody is sent for it again
                $this->reassign($o);
            } else {
                $this->limitless(fn () => $this->press((int) $c, 'picked_up', $o, ok: true));
                $this->takes((int) $c, $o, $view);
            }
        }
        $this->assertContains($this->row($o)->state, ['delivered', 'canceled'], "#{$o} does not end" . $this->story());
        // The bags are emptied
        if ($this->row($o)->cash_held_by !== null) {
            $this->backOrLost($o);
        }
        foreach ($this->street[$o]['foods'] as $i => $food) {
            if (str_starts_with($food['at'], 'c:')) {
                $this->bringsBack($o, $i);
            }
        }
        $this->street[$o]['silent'] = [];
        $this->assertFalse($this->pending($o), "Something of #{$o} is still open" . $this->story());
        $this->assertNull($this->row($o)->cash_held_by, "Somebody has food of #{$o} on paper" . $this->story());
        $this->agrees($o);
        $this->cooked($o);
        $this->street[$o]['over'] = true;
    }

    /**
     * What the stock is told: the order's end takes one food, and each one before it is a line of its own (WastedDeliveries). As many as were
     * cooked; never more, and fewer only where nobody said that food was taken, or the staff settled a late word about it by hand.
     */
    private function cooked(int $o): void
    {
        $left = (int) DB::table('deliveries')->where('id', $this->street[$o]['delivery']->id)->value('food_no');
        $cooked = count($this->street[$o]['foods']);
        isset($this->street[$o]['unsaid']) ? $this->assertLessThanOrEqual($cooked, $left, "Foods of #{$o}" . $this->story()) : $this->assertSame($cooked, $left, "Foods of #{$o}" . $this->story());
        $this->assertSame($left > 1 ? range(1, $left - 1) : [], DB::table('audit_logs')->where('model_id', $o)->where('action', 'delivery.food_replaced')->orderBy('id')
            ->selectRaw("(payload_json->>'food_no')::int as no")->pluck('no')->all(), "Foods of #{$o} that another one left after" . $this->story());
    }

    /** The staff let one go over the limit (not what is looked at here). */
    private function limitless(\Closure $work): void
    {
        $limit = DB::table('courier_settings')->where('store_id', $this->store->id)->value('cash_limit');
        $this->settings(['cash_limit' => '99999999']);
        $work();
        $this->settings(['cash_limit' => (string) $limit]);
    }

    // --- the books

    /** Whether the books cannot know yet how things are with the order. */
    protected function pending(int $o): bool
    {
        return $this->untold($o) || $this->row($o)->cash_booking === 'due' || (isset($this->street[$o]['stale']) && $this->row($o)->cash_held_by === $this->street[$o]['stale'])
            || CourierSyncIssue::query()->where('delivery_id', $this->street[$o]['delivery']->id)->open()->where('reason', '!=', 'over_limit')->exists();
    }

    /** Something a courier did and has not said, or their phone has not sent. */
    private function untold(int $o): bool
    {
        foreach (array_keys($this->street[$o]['silent']) as $c) {
            if ($this->inHand($o, $c, false) !== null || $this->street[$o]['by'] === $c) {
                return true;
            }
        }
        foreach ($this->net as $net) {
            if (array_filter($net['queue'], fn (array $op) => $op['order'] === $o) !== []) {
                return true;
            }
        }

        return false;
    }

    /** What every courier owes for the order, and holds of it: the street's word against the books'. */
    protected function agrees(int $o): void
    {
        $order = $this->street[$o];
        $street = $books = [];
        $lines = DB::table('courier_cash_entries')->where('delivery_id', $order['delivery']->id)->groupBy('courier_id')->selectRaw('courier_id, sum(amount) as total')->pluck('total', 'courier_id');
        $row = $this->row($o);
        foreach (array_keys($this->crew) as $c) {
            $owes = ($order['cash'] === $c ? $order['worth'] : 0) + ($order['extra'][$c] ?? 0) + ($order['closed'][$c] ?? 0);
            $holds = 0;
            foreach ($order['foods'] as $food) {
                $owes += $food['owed'] === $c ? $order['worth'] : 0;
                $holds += $food['owed'] === null && $food['at'] === "c:{$c}" ? $order['worth'] : 0;
            }
            $street[$this->who($c)] = ['owes' => $owes, 'holds' => $holds];
            $books[$this->who($c)] = ['owes' => (int) (float) ($lines[$c] ?? 0), 'holds' => (int) $row->cash_held_by === $c ? (int) (float) $row->cash_held_amount : 0];
        }
        $this->assertSame($street, $books, "#{$o}: the street, and the books" . $this->story());
        $this->agreed++;
    }

    /** After every step: each order the books can know about. */
    protected function agreesNow(): void
    {
        foreach ($this->street as $o => $order) {
            if (!$order['over']) {
                $this->pending($o) ? $this->waited++ : $this->agrees($o);
            }
        }
    }

    /** Every order is over: the accounts are the orders and the payments, and every courier can go home with nothing owed. */
    protected function dayEnds(): void
    {
        foreach ($this->street as $o => $order) {
            if (!$order['over']) {
                $this->finish($o);
            }
        }
        foreach ($this->street as $o => $order) {
            $this->agrees($o);
        }
        foreach ($this->crew as $c => $phone) {
            $owes = ($this->byHand[$c] ?? 0) - $this->paid[$c];
            foreach ($this->street as $order) {
                $owes += ($order['cash'] === $c ? $order['worth'] : 0) + ($order['extra'][$c] ?? 0) + $order['worth'] * count(array_filter($order['foods'], fn (array $food) => $food['owed'] === $c));
            }
            $balance = (int) (float) $this->balance($phone['user']);
            $this->assertSame($owes, $balance, "{$this->who($c)}'s account" . $this->story());
            $answer = $balance > 0 ? $this->receive($phone['user'], (string) $balance) : ($balance < 0 ? $this->payout($phone['user'], (string) -$balance) : null);
            $answer?->assertOk();
            $this->assertSame('0.00', $this->balance($phone['user']));
        }
        $this->proven();
        $this->screens = [];
        // The next day starts with nothing owed and nothing out
        DB::table('personal_access_tokens')->update(['created_at' => now(), 'last_used_at' => now(), 'expires_at' => null]);
        $this->orders += count($this->street);
        $this->street = $this->byHand = [];
        $this->paid = array_fill_keys(array_keys($this->crew), 0);
    }

    // --- helpers

    /**
     * A courier and an order on their screen, by chance.
     *
     * @param  \Closure(int, int, array{state: string, pending: bool, back: bool, named: int|null}): bool  $fits
     * @return array{0: int|null, 1: int|null}
     */
    private function pick(\Closure $fits): array
    {
        $all = [];
        foreach (array_keys($this->crew) as $c) {
            foreach ($this->screens[$c] ??= $this->look($c) as $o => $view) {
                if (!$this->street[$o]['over'] && $fits($c, $o, $view)) {
                    $all[] = [$c, $o];
                }
            }
        }

        return $all === [] ? [null, null] : $all[mt_rand(0, count($all) - 1)];
    }

    /**
     * What the courier's screen shows: now, or since the network went. An offer is accepted as soon as it is seen.
     *
     * @return array<int, array{state: string, pending: bool, back: bool, named: int|null}>
     */
    private function look(int $c): array
    {
        if (!$this->net[$c]['on']) {
            return $this->net[$c]['view'];
        }
        $view = [];
        foreach ($this->api($this->crew[$c], 'GET', 'deliveries')->assertOk()->json('data.deliveries') as $one) {
            $o = $this->orderBy($one['uuid']);
            if ($one['state'] === 'offered') {
                $this->api($this->crew[$c], 'POST', "deliveries/{$one['uuid']}/accept")->assertOk();
                $one['state'] = 'accepted';
            }
            $former = $one['flags']['handover_pending'] && (int) $this->row($o)->courier_id !== $c;
            if (!$former) {
                $view[$o] = ['state' => $one['state'], 'pending' => $one['flags']['handover_pending'], 'back' => $one['flags']['return_pending'],
                    'named' => ($one['handover']['role'] ?? null) === 'from' ? $this->byPhone($one['handover']['phone']) : null];
            }
        }

        return $this->net[$c]['view'] = $view;
    }

    /** @return array<string, mixed> the answer; `queued` without the network */
    private function press(int $c, string $type, int $o, array $payload = [], bool $ok = false): array
    {
        $this->travel(2)->seconds();
        $on = $this->net[$c]['on'];
        $op = $this->op($type, $this->street[$o]['delivery'], $payload, now(), !$on);
        if (!$on) {
            $this->net[$c]['queue'][] = $op + ['order' => $o];
            $this->note("{$this->who($c)} presses {$type} #{$o}, no network");
            if ($type === 'delivered') {
                unset($this->net[$c]['view'][$o]);
            } else {
                $this->net[$c]['view'][$o] = ['state' => ['picked_up' => 'picked_up', 'arrived' => 'at_customer', 'failed' => 'failed'][$type], 'pending' => false, 'back' => false, 'named' => null];
            }
            unset($this->street[$o]['silent'][$c]);

            return ['status' => 'queued'];
        }
        $answer = $this->sync($this->crew[$c], [$op])->assertOk()->json('data.results.0');
        $this->note("{$this->who($c)} presses {$type} #{$o}: {$answer['status']}" . (isset($answer['reason']) ? ":{$answer['reason']}" : ''));
        if ($ok) {
            $this->assertSame('applied', $answer['status'], json_encode($answer) . $this->story());
        }
        // From here on the store knows that they have the food; an "arrived" of one whose food was written off asks nobody
        if ($answer['status'] === 'applied' && ($type === 'picked_up' || $type === 'delivered' || (int) $this->row($o)->cash_held_by === $c)) {
            unset($this->street[$o]['silent'][$c]);
        }

        return $answer;
    }

    /** The food of the order in $c's hands, the one taken last; $written: also one that was written off. */
    private function inHand(int $o, int $c, bool $written = true): ?int
    {
        $last = null;
        foreach ($this->street[$o]['foods'] as $i => $food) {
            if ($food['at'] === "c:{$c}" && ($written || $food['owed'] === null) && ($last === null
                || [$food['owed'] === null, $food['took']] > [$this->street[$o]['foods'][$last]['owed'] === null, $this->street[$o]['foods'][$last]['took']])) {
                $last = $i;
            }
        }

        return $last;
    }

    /** @return list<int> the couriers' orders whose cash is a line of $c already */
    private function alreadyBooked(int $c): array
    {
        return DB::table('courier_cash_entries as e')->join('deliveries as d', 'd.id', '=', 'e.delivery_id')->where('e.courier_id', $c)->where('e.type', 'collected')
            ->pluck('d.order_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> */
    private function going(): array
    {
        return array_values(array_filter(array_keys($this->street), fn (int $o) => !$this->street[$o]['over'] && !in_array($this->row($o)->state, ['delivered', 'canceled'], true)));
    }

    /** What the staff's screen shows of the order (and nothing the street is made of). */
    private function row(int $o): object
    {
        return DB::table('deliveries')->where('id', $this->street[$o]['delivery']->id)->first(['state', 'courier_id', 'cash_held_by', 'cash_held_amount', 'cash_booking']);
    }

    private function orderBy(string $uuid): int
    {
        foreach ($this->street as $o => $order) {
            if ($order['delivery']->uuid === $uuid) {
                return $o;
            }
        }
        $this->fail("Whose is {$uuid}?");
    }

    private function byPhone(string $phone): int
    {
        return (int) array_key_first(array_filter($this->crew, fn (array $one) => $one['user']->phone === $phone));
    }

    private function who(int $c): string
    {
        return chr(65 + (int) array_search($c, array_keys($this->crew), true));
    }

    private function note(string $what): void
    {
        $this->diary[] = now()->format('H:i:s') . ' ' . $what;
    }

    private function story(): string
    {
        return "\n" . implode("\n", array_slice($this->diary, -(int) (getenv("RIZQIM_CASH_DIARY") ?: 60)));
    }
}
