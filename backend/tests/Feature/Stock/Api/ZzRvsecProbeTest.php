<?php

namespace Tests\Feature\Stock\Api;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\StockCount;
use App\Models\StockCountLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** TEMPORARY reviewer probe (rvsec). Delete after the review. */
class ZzRvsecProbeTest extends TestCase
{
    use RefreshDatabase;
    use StockControlApiFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    private function out(string $label, mixed $value): void
    {
        fwrite(STDERR, "\n[RVSEC] {$label}: " . (is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE)) . "\n");
    }

    public function test_p1a_manager_types_into_counters_draft_then_approves(): void
    {
        $rice = $this->ingredient('Guruch', 'kg');
        $this->received($this->receive([[$rice, '40', 'kg', '400000']]));
        $cook = $this->counter();
        $uuid = (string) $this->openCount($cook)->assertCreated()->json('data.count.uuid');
        $this->typeLines($uuid, [[$rice, '40', 'kg']], $cook)->assertOk();
        // The manager (approver) overwrites the cook's honest figure in the draft
        $r = $this->typeLines($uuid, [[$rice, '25', 'kg']], $this->manager);
        $this->out('P1a manager PUT lines on cook draft', $r->getStatusCode());
        $this->stock('POST', "/counts/{$uuid}/submit", [], $cook)->assertOk();
        $post = $this->stock('POST', "/counts/{$uuid}/post", [], $this->manager);
        $this->out('P1a manager post', [$post->getStatusCode(), $post->json('data.reason'), $post->json('data.already')]);
        $count = StockCount::where('uuid', $uuid)->firstOrFail();
        $this->out('P1a header', ['status' => $count->status->value, 'created_by' => $count->created_by, 'submitted_by' => $count->submitted_by, 'posted_by' => $count->posted_by, 'cook' => $cook->id, 'manager' => $this->manager->id]);
        $this->out('P1a line entered_by', StockCountLine::where('count_id', $count->id)->pluck('entered_by')->all());
        $this->out('P1a balance now', $this->held($rice));
        $review = $this->stock('GET', "/counts/{$uuid}/review", [], $this->owner);
        $this->out('P1a review keys of a line', array_keys($review->json('data.lines.0') ?? []));
        $this->out('P1a audit actions', AuditLog::where('store_id', $this->store->id)->where('action', 'like', 'stock.%')->pluck('action')->all());
        $this->assertTrue(true);
    }

    public function test_p1b_reopen_rewrite_resubmit(): void
    {
        $rice = $this->ingredient('Guruch', 'kg');
        $this->received($this->receive([[$rice, '40', 'kg', '400000']]));
        $cook = $this->counter();
        $count = $this->submittedCount([[$rice, '40', 'kg']], $cook);
        $this->stock('POST', "/counts/{$count->uuid}/reopen", ['reason' => 'Qayta yuboring'], $this->manager)->assertOk();
        $this->typeLines((string) $count->uuid, [[$rice, '10', 'kg']], $this->manager)->assertOk();
        $this->stock('POST', "/counts/{$count->uuid}/submit", [], $cook)->assertOk();
        $post = $this->stock('POST', "/counts/{$count->uuid}/post", [], $this->manager);
        $this->out('P1b post after reopen+rewrite+cook resubmit', [$post->getStatusCode(), $post->json('data.reason'), $this->held($rice)]);
        $this->assertTrue(true);
    }

    public function test_p1c_opener_manager_other_submitter(): void
    {
        $rice = $this->ingredient('Guruch', 'kg');
        $this->received($this->receive([[$rice, '40', 'kg', '400000']]));
        $m2 = $this->makeStaff(UserRole::MANAGER, $this->branch);
        $uuid = (string) $this->openCount($this->manager)->assertCreated()->json('data.count.uuid');
        $this->typeLines($uuid, [[$rice, '5', 'kg']], $this->manager)->assertOk();
        // own submit, own post
        $this->stock('POST', "/counts/{$uuid}/submit", [], $this->manager)->assertOk();
        $own = $this->stock('POST', "/counts/{$uuid}/post", [], $this->manager);
        $this->out('P1c own post', [$own->getStatusCode(), $own->json('data.reason')]);
        // reopen own, then another manager submits, opener posts
        $this->stock('POST', "/counts/{$uuid}/reopen", ['reason' => 'x2'], $this->manager)->assertOk();
        $this->stock('POST', "/counts/{$uuid}/submit", [], $m2)->assertOk();
        $post = $this->stock('POST', "/counts/{$uuid}/post", [], $this->manager);
        $this->out('P1c opener+typer posts after m2 submit', [$post->getStatusCode(), $post->json('data.reason'), $this->held($rice)]);
        // replay
        $again = $this->stock('POST', "/counts/{$uuid}/post", [], $m2);
        $this->out('P1c replay by m2', [$again->getStatusCode(), $again->json('data.already')]);
        $this->assertTrue(true);
    }

    public function test_p2_blind_extras(): void
    {
        $rice = $this->ingredient('Guruch', 'kg');
        $this->received($this->receive([[$rice, '40', 'kg', '400000']]));
        $cook = $this->counter();
        $key = (string) Str::uuid();
        // manager's open count, cook replays manager's key
        $this->openCount($this->manager, null, $key)->assertCreated();
        $r = $this->openCount($cook, null, $key);
        $this->out('P2 cook replays manager key', [$r->getStatusCode(), $r->json('data.replayed'), array_keys($r->json('data.count') ?? []), $r->json('data.count.created_by')]);
        $r = $this->openCount($cook);
        $this->out('P2 cook open while manager count open', [$r->getStatusCode(), $r->json()]);
        // cancel twice own draft
        $mine = StockCount::where('store_id', $this->store->id)->firstOrFail();
        $this->stock('POST', "/counts/{$mine->uuid}/cancel", ['reason' => 'boshqa'], $this->manager)->assertOk();
        $uuid = (string) $this->openCount($cook)->assertCreated()->json('data.count.uuid');
        $this->stock('POST', "/counts/{$uuid}/cancel", ['reason' => 'xato'], $cook)->assertOk();
        $again = $this->stock('POST', "/counts/{$uuid}/cancel", ['reason' => 'xato'], $cook);
        $this->out('P2 cook cancels own draft twice', [$again->getStatusCode(), $again->json('data.reason')]);
        foreach (['/balances', '/movements', '/writeoffs', '/waste', '/no-recipe'] as $path) {
            $this->out("P2 cook GET {$path}", $this->stock('GET', "{$path}?branch_id={$this->branch->id}", [], $cook)->getStatusCode());
        }
        $this->out('P2 cook POST writeoff', $this->writeOff([[$rice, '500', 'kg']], 'spoiled', $cook)->getStatusCode());
        $this->out('P2 cook PUT thresholds', $this->stock('PUT', '/thresholds', ['branch_id' => $this->branch->id, 'items' => [['ingredient_id' => $rice->id, 'min_quantity' => '1', 'unit' => 'kg']]], $cook)->getStatusCode());
        $this->assertTrue(true);
    }

    public function test_p5_cross_branch(): void
    {
        $rice = $this->ingredient('Guruch', 'kg');
        $this->received($this->receive([[$rice, '40', 'kg', '400000']], null, [], null, $this->otherBranch));
        $w = $this->writtenOff($this->writeOff([[$rice, '1', 'kg']], 'spoiled', $this->owner, [], null, $this->otherBranch));
        $count = $this->submittedCount([[$rice, '39', 'kg']], $this->owner, $this->otherBranch);
        $m = $this->manager; // bound to $this->branch
        $o = $this->otherBranch->id;
        $res = [
            'void other-branch writeoff' => $this->stock('POST', "/writeoffs/{$w->uuid}/void", ['reason' => 'xato'], $m)->getStatusCode(),
            'review' => $this->stock('GET', "/counts/{$count->uuid}/review", [], $m)->getStatusCode(),
            'post' => $this->stock('POST', "/counts/{$count->uuid}/post", [], $m)->getStatusCode(),
            'reopen' => $this->stock('POST', "/counts/{$count->uuid}/reopen", ['reason' => 'xx'], $m)->getStatusCode(),
            'cancel' => $this->stock('POST', "/counts/{$count->uuid}/cancel", ['reason' => 'xx'], $m)->getStatusCode(),
            'show' => $this->stock('GET', "/counts/{$count->uuid}", [], $m)->getStatusCode(),
            'lines' => $this->typeLines((string) $count->uuid, [[$rice, '1', 'kg']], $m)->getStatusCode(),
            'variance' => $this->stock('GET', "/counts/{$count->uuid}/variance", [], $m)->getStatusCode(),
            'list' => $this->stock('GET', "/counts?branch_id={$o}", [], $m)->getStatusCode(),
            'open' => $this->openCount($m, $this->otherBranch)->getStatusCode(),
            'thresholds' => $this->stock('PUT', '/thresholds', ['branch_id' => $o, 'items' => [['ingredient_id' => $rice->id, 'min_quantity' => '1', 'unit' => 'kg']]], $m)->getStatusCode(),
            'writeoff' => $this->writeOff([[$rice, '1', 'kg']], 'spoiled', $m, [], null, $this->otherBranch)->getStatusCode(),
            'writeoffs list' => $this->stock('GET', "/writeoffs?branch_id={$o}", [], $m)->getStatusCode(),
            'waste' => $this->stock('GET', "/waste?branch_id={$o}", [], $m)->getStatusCode(),
            'no-recipe' => $this->stock('GET', "/no-recipe?branch_id={$o}", [], $m)->getStatusCode(),
            'balances low' => $this->stock('GET', "/balances?branch_id={$o}&low=1", [], $m)->getStatusCode(),
            'movements' => $this->stock('GET', "/movements?branch_id={$o}", [], $m)->getStatusCode(),
        ];
        $this->out('P5 branch-bound manager on the other branch', $res);
        // key reuse across branches by the owner, and across kinds
        $key = (string) Str::uuid();
        $a = $this->writeOff([[$rice, '1', 'kg']], 'spoiled', $this->owner, ['confirm' => true], $key);
        $b = $this->writeOff([[$rice, '1', 'kg']], 'spoiled', $this->owner, ['confirm' => true], $key, $this->otherBranch);
        $c = $this->openCount($this->owner, $this->branch, $key);
        $this->out('P5 key reuse: writeoff, other branch, count', [$a->getStatusCode(), $b->getStatusCode(), $b->json('data.reason'), $c->getStatusCode()]);
        // movement cursor from another branch
        $this->out('P5 movements with foreign cursor', $this->stock('GET', "/movements?branch_id={$this->branch->id}&cursor=999999", [], $m)->json('data.movements.0.branch_id'));
        $this->assertTrue(true);
    }

    public function test_p9_input_abuse(): void
    {
        $rice = $this->ingredient('Guruch', 'kg');
        $egg = $this->ingredient('Tuxum', 'piece');
        $this->received($this->receive([[$rice, '40', 'kg', '400000']]));
        $uuid = (string) $this->openCount()->assertCreated()->json('data.count.uuid');
        $try = function (mixed $q, string $unit = 'kg', $ing = null) use ($uuid, $rice) {
            $r = $this->stock('PUT', "/counts/{$uuid}/lines", ['lines' => [['ingredient_id' => ($ing ?? $rice)->id, 'quantity' => $q, 'unit' => $unit]]]);

            return $r->getStatusCode() . ($r->getStatusCode() === 200 ? ':' . $r->json('data.lines.0.quantity') : '');
        };
        $this->out('P9 count qty', [
            '-1' => $try('-1'), '0' => $try('0'), '1e5' => $try('1e5'), '0.0000001' => $try('0.0000001'), '0.0005 g' => $try('0.0005', 'g'),
            '100001' => $try('100001'), '100000' => $try('100000'), '999999999 piece' => $try('999999999', 'piece', $egg), 'kg for piece' => $try('1', 'kg', $egg),
            'float 1.5' => $try(1.5), 'int 7' => $try(7), 'array' => $try(['1']), 'newline' => $try("5\n"), 'NaN' => $try('NaN'), ' 5' => $try(' 5'), '0x10' => $try('0x10'),
            'float 1e-7' => $try(1e-7), 'bool' => $try(true),
        ]);
        $many = [];
        for ($i = 0; $i < 501; $i++) {
            $many[] = ['ingredient_id' => $rice->id, 'quantity' => '1', 'unit' => 'kg'];
        }
        $this->out('P9 501 lines', $this->stock('PUT', "/counts/{$uuid}/lines", ['lines' => $many])->getStatusCode());
        $this->out('P9 dup lines', $this->stock('PUT', "/counts/{$uuid}/lines", ['lines' => array_slice($many, 0, 2)])->getStatusCode());
        $w = fn (mixed $q, string $unit = 'kg') => $this->writeOff([[$rice, $q, $unit]], 'spoiled', null, ['confirm' => true])->getStatusCode();
        $this->out('P9 writeoff qty', ['0' => $w('0'), '-1' => $w('-1'), '0.0000001' => $w('0.0000001'), '100001' => $w('100001'), 'l' => $w('1', 'l')]);
        $this->out('P9 writeoff voided_cooked', $this->writeOff([[$rice, '1', 'kg']], 'voided_cooked')->getStatusCode());
        $this->out('P9 writeoff other w/o note', $this->writeOff([[$rice, '1', 'kg']], 'other')->getStatusCode());
        $lines51 = array_fill(0, 51, [$rice, '0.001', 'kg']);
        $this->out('P9 writeoff 51 lines', $this->writeOff($lines51, 'spoiled', null, ['confirm' => true])->getStatusCode());
        $t = fn (mixed $q) => $this->stock('PUT', '/thresholds', ['branch_id' => $this->branch->id, 'items' => [['ingredient_id' => $rice->id, 'min_quantity' => $q, 'unit' => 'kg']]])->getStatusCode();
        $this->out('P9 threshold', ['0' => $t('0'), '-1' => $t('-1'), '100001' => $t('100001'), '5' => $t('5'), 'null' => $t(null)]);
        $this->out('P9 threshold foreign ingredient', $this->stock('PUT', '/thresholds', ['branch_id' => $this->branch->id, 'items' => [['ingredient_id' => 99999999, 'min_quantity' => '1', 'unit' => 'kg']]])->json());
        $this->out('P9 key not uuid', $this->stock('POST', '/counts', ['branch_id' => $this->branch->id], null, ['Idempotency-Key' => "abc"])->getStatusCode());
        $this->out('P9 audit', AuditLog::where('store_id', $this->store->id)->where('action', 'like', 'stock.%')->get(['action', 'metadata'])->map(fn ($a) => [$a->action, array_keys((array) $a->metadata)])->all());
        $this->assertTrue(true);
    }
}
