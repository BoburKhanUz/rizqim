<?php

namespace Tests\Feature\StockPhoto;

use App\Domain\Ai\PictureAnswer;
use App\Domain\StockPhoto\Reader\StockReader;
use App\Enums\MenuUnit;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Ingredient;
use App\Models\StockImport;
use App\Models\StockMovement;
use App\Models\StockPaperName;
use App\Models\StockReceipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The checked list of a paper into the stock (docs/STOCK_PHOTO.md): one receipt, all of it or nothing, once. */
class StockImportApplyTest extends TestCase
{
    use RefreshDatabase;
    use StockPhotoFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpStockPhoto();
    }

    /**
     * A paper with these lines, read already.
     *
     * @param  array<string, mixed>  ...$lines
     */
    private function paper(array ...$lines): int
    {
        return $this->headed([], ...$lines);
    }

    /**
     * @param  array<string, string>  $head  number, date, supplier, total
     * @param  array<string, mixed>  ...$lines
     */
    private function headed(array $head, array ...$lines): int
    {
        static $height = 600;
        $number = fn (string $printed) => ['state' => 'clear', 'printed' => $printed, 'seen' => []];
        $this->mock(StockReader::class)->shouldReceive('read')->andReturn(new PictureAnswer($head + ['readable' => true, 'number' => '', 'date' => '', 'supplier' => '', 'total' => '', 'lines' => array_map(
            fn (array $line) => ['count' => $number($line['count'] ?? ''), 'price' => $number($line['price'] ?? ''), 'sum' => $number($line['sum'] ?? '')] + $line
                + ['unit' => 'kg', 'pack' => '', 'ingredient_id' => 0, 'new_name' => $line['name'], 'kept' => 'kg', 'sure' => true],
            $lines,
        )], 450, 600));

        return $this->import($this->invoice(++$height), $this->reader);
    }

    /** Who photographs the next paper(); null: the owner */
    private ?User $reader = null;

    /** One line taken as shown, with what the person changed */
    private function lines(int $id, array ...$changes): array
    {
        $shown = $this->asShown($id);
        $lines = $shown['lines'];
        foreach ($changes as $i => $change) {
            $lines[$i] = array_filter($change + $lines[$i], fn ($value) => $value !== null);
        }

        return ['lines' => $lines] + array_intersect_key($shown, ['seen_same_as' => true]);
    }

    private function named(string $name): Ingredient
    {
        return Ingredient::where('store_id', $this->store->id)->where('name', $name)->sole();
    }

    public function test_the_paper_goes_into_the_stock(): void
    {
        $expense = $this->expense('other', '3426000');
        $id = $this->import(null, null, ['cash_movement_uuid' => $expense->uuid]);
        $result = $this->apply($id, $this->asShown($id))->assertOk()->json('data');

        $receipt = StockReceipt::sole();
        $this->assertSame(['receipt_uuid' => (string) $receipt->uuid, 'lines' => 7, 'created' => 1, 'total' => '3426000.00', 'already' => false], $result);
        $this->assertSame([$expense->id, $this->owner->id, $this->branch->id], [$receipt->cash_movement_id, $receipt->created_by, $receipt->branch_id]);
        foreach (['meat' => '15.000000', 'rice' => '50.000000', 'oil' => '20.000000', 'onion' => '28.000000', 'carrot' => '20.000000', 'flour' => '50.000000'] as $key => $quantity) {
            $this->assertSame($quantity, $this->held($this->goods[$key])[0], $key);
        }
        $paste = $this->named('Tomat pastasi');
        $this->assertSame(['kg', '4.800000', '30000.0000'], [$paste->base_unit?->value, ...$this->held($paste)]);

        $shown = $this->stock('GET', "/receipts/{$receipt->uuid}")->assertOk()->json('data');
        $this->assertSame(['418', '2026-12-30', 'ООО «Namuna Savdo»'], [$shown['document_number'], $shown['document_date'], $shown['supplier']]);
        $this->assertSame('418', $this->stock('GET', "/receipts?branch_id={$this->branch->id}")->json('data.receipts.0.document_number'));

        $this->look($id)->assertJsonPath('data.status', 'applied')->assertJsonPath('data.lines', []);
        $this->assertEquals(array_diff_key($result, ['already' => true]), $this->look($id)->json('data.result'));
        $audit = AuditLog::where('store_id', $this->store->id)->where('action', 'stock_import.applied')->sole();
        $this->assertSame(['Tomat pastasi'], $audit->payload_json['new_ingredients']);
        $this->assertSame(1, AuditLog::where('store_id', $this->store->id)->where('action', 'stock.received')->count());

        // Asked again, whatever is sent: the first result
        $this->assertEquals(['already' => true] + $result, $this->apply($id, ['lines' => 'junk'])->assertOk()->json('data'));
        $this->assertSame(1, StockReceipt::count());
        $this->stock('DELETE', "/imports/{$id}")->assertConflict()->assertJsonPath('data.reason', 'stock_import_closed');
    }

    public function test_a_receipt_by_hand_stays_as_it_was(): void
    {
        $receipt = $this->received($this->receive([[$this->goods['meat'], '1', 'kg', '95000']]));
        $shown = $this->stock('GET', "/receipts/{$receipt->uuid}")->json('data');
        $this->assertSame([null, null, null], [$shown['document_number'], $shown['document_date'], $shown['supplier']]);
        // The form keeps its own limit
        $lines = array_fill(0, 51, [$this->goods['meat'], '1', 'kg', '95000']);
        $this->receive($lines)->assertUnprocessable()->assertJsonValidationErrors('lines');
    }

    public function test_a_long_paper(): void
    {
        $id = $this->paper(...array_map(fn (int $i) => ['name' => "Tovar nomi {$i}", 'count' => '1', 'sum' => '5 000'], range(1, 60)));
        $this->apply($id, $this->asShown($id))->assertOk()->assertJsonPath('data.lines', 60)->assertJsonPath('data.created', 60);
        $body = ['lines' => array_map(fn (int $i) => ['key' => "9-{$i}", 'ingredient_id' => $this->goods['meat']->id, 'quantity' => '1', 'unit' => 'kg'], range(1, 101))];
        $this->apply($this->import(), $body)->assertUnprocessable()->assertJsonValidationErrors('lines');
    }

    public function test_a_void_takes_all_of_it_back(): void
    {
        $id = $this->import();
        $uuid = $this->apply($id, $this->asShown($id))->assertOk()->json('data.receipt_uuid');
        $this->stock('POST', "/receipts/{$uuid}/void", ['reason' => 'Boshqa filialniki'])->assertOk();
        $this->assertSame(['0.000000', '0.000000'], [$this->held($this->goods['meat'])[0], $this->held($this->named('Tomat pastasi'))[0]]);
        // The import stays applied: the same press again brings nothing back
        $this->apply($id, ['lines' => []])->assertOk()->assertJsonPath('data.already', true);
        $this->assertSame(['0.000000', 1], [$this->held($this->goods['meat'])[0], StockReceipt::count()]);
    }

    public function test_an_import_thrown_away_meanwhile(): void
    {
        $id = $this->import();
        $body = $this->asShown($id);
        $this->import($this->invoice(510)); // somebody else has begun another one
        $this->apply($id, $body)->assertConflict()->assertJsonPath('data.reason', 'stock_import_closed');
        $this->assertSame([0, 6], [StockReceipt::count(), Ingredient::where('store_id', $this->store->id)->count()]);
    }

    // --- New ingredients ----------------------------------------------------------------------------------------------

    /** The approved exception: stock.manage alone makes a new ingredient here, and nothing else. */
    public function test_a_cook_brings_a_new_ingredient(): void
    {
        $this->grant(UserRole::COOK, Permission::STOCK_MANAGE);
        $cook = $this->makeCook($this->branch);
        $id = $this->import(by: $cook);
        $body = $this->asShown($id, $cook);
        $body['lines'][6]['quantity'] = '50';
        $body['lines'][6]['pack_each'] = '50';
        $this->apply($id, $body, $cook)->assertOk()->assertJsonPath('data.created', 1);
        $paste = $this->named('Tomat pastasi');
        $this->assertSame(['raw', null], [$paste->kind->value, $paste->category ?? null]);
        $audit = AuditLog::where('action', 'stock_import.applied')->sole();
        $this->assertSame([$cook->id, ['Tomat pastasi']], [$audit->user_id, $audit->payload_json['new_ingredients']]);
    }

    public function test_a_name_made_meanwhile_is_that_one(): void
    {
        $id = $this->import();
        $body = $this->asShown($id);
        $made = $this->ingredient('TOMAT  pastasi', 'kg');
        $this->apply($id, $body)->assertOk()->assertJsonPath('data.created', 0);
        $this->assertSame('4.800000', $this->held($made)[0]);
    }

    public function test_one_new_name_on_two_lines_is_one_ingredient(): void
    {
        $id = $this->paper(['name' => 'Помидор', 'new_name' => 'Pomidor', 'count' => '5', 'sum' => '80 000'], ['name' => 'Помидор розовый', 'new_name' => 'pomidor', 'count' => '2', 'sum' => '40 000']);
        $this->apply($id, $this->asShown($id))->assertOk()->assertJsonPath('data.created', 1)->assertJsonPath('data.lines', 2);
        $this->assertSame('7.000000', $this->held($this->named('Pomidor'))[0]);
    }

    public function test_an_archived_one_comes_back(): void
    {
        $meat = $this->goods['meat'];
        $id = $this->import();
        $body = $this->asShown($id);
        $meat->forceFill(['archived_at' => now()])->save();
        $line = $this->look($id)->json('data.lines.0');
        $this->assertSame(["Go'sht (mol, suyaksiz)", null], [$line['ingredient']['name'], $line['new']]);
        $this->apply($id, $body)->assertOk();
        $this->assertNull($meat->refresh()->archived_at);
        $this->assertSame('15.000000', $this->held($meat)[0]);
    }

    public function test_one_without_a_unit_gets_it_and_a_prepared_one_is_left_alone(): void
    {
        $greens = $this->ingredient("Ko'kat", null);
        $mince = $this->ingredient('Qiyma', 'kg', kind: 'prepared');
        $id = $this->paper(['name' => "Ko'kat", 'unit' => 'kg', 'count' => '2', 'sum' => '30 000'], ['name' => 'Qiyma', 'count' => '3', 'sum' => '270 000']);
        $body = $this->asShown($id);
        $this->assertSame([["Ko'kat", 'kg'], ['Qiyma (sotib olingan)', 'kg']], array_map(fn (array $line) => [$line['new']['name'], $line['new']['base_unit']], $body['lines']));

        $this->apply($id, $this->lines($id, [], ['ingredient_id' => $mince->id, 'new' => null]))->assertUnprocessable();
        $this->assertNull($greens->refresh()->base_unit);
        $this->apply($id, $this->lines($id, [], ['new' => ['name' => 'qiyma', 'base_unit' => 'kg', 'unit' => 'kg']]))->assertUnprocessable()->assertJsonValidationErrors('lines.1.new.name');

        $this->apply($id, $body)->assertOk()->assertJsonPath('data.created', 1);
        $this->assertSame([MenuUnit::KG, '2.000000'], [$greens->refresh()->base_unit, $this->held($greens)[0]]);
        $this->assertSame([null, '3.000000'], [$this->held($mince)[0], $this->held($this->named('Qiyma (sotib olingan)'))[0]]);
    }

    public function test_all_or_nothing(): void
    {
        $archived = $this->goods['onion'];
        $archived->forceFill(['archived_at' => now()])->save();
        $id = $this->import();
        $body = $this->asShown($id);
        $foreign = $this->ingredient('Begona', store: $this->makeStore('Boshqa'));
        // The last line is wrong: by then the new ingredient and the archived one had been written
        $body['lines'][6] = ['ingredient_id' => $foreign->id] + $body['lines'][6];
        $this->apply($id, $body)->assertUnprocessable()->assertJsonValidationErrors('lines.6.ingredient_id');
        $this->nothingHappened($id);
        $this->assertNotNull($archived->refresh()->archived_at);

        // Refused by the receipt itself, after the new ingredient
        $body = $this->asShown($id);
        $body['lines'][0]['amount'] = '15300000';
        $this->apply($id, $body)->assertConflict()->assertJsonPath('data.reason', 'price_jump');
        $this->nothingHappened($id);
    }

    private function nothingHappened(int $id): void
    {
        $this->assertSame([0, 0, 0, 6], [StockReceipt::count(), StockMovement::count(), StockPaperName::count(), Ingredient::where('store_id', $this->store->id)->count()]);
        $this->assertNull(StockImport::findOrFail($id)->closed);
        $this->assertSame(0, AuditLog::where('store_id', $this->store->id)->whereIn('action', ['stock_import.applied', 'stock.received'])->count());
    }

    public function test_what_is_refused(): void
    {
        $id = $this->import();
        $line = $this->asShown($id)['lines'][0];
        foreach ([
            'lines.0.key' => [['key' => $this->key($id, 99)]],
            'lines.0.ingredient_id' => [['ingredient_id' => null]],
            'lines.0.quantity' => [['quantity' => '0']],
            'lines.0.unit' => [['unit' => 'sack']],
            'lines.0.amount' => [['amount' => '-1']],
            'lines.0.new.base_unit' => [['ingredient_id' => null, 'new' => ['name' => 'Yangi']]],
            'lines.1.key' => [[], []],
            'lines.0.pack_each' => [['unit' => 'bunch']], // nobody knows what one of them weighs
        ] as $field => $changes) {
            $lines = array_map(fn (array $change) => array_filter($change + $line, fn ($value) => $value !== null), $changes);
            $errors = $this->apply($id, ['lines' => $lines])->assertUnprocessable()->json('errors') ?? [];
            $this->assertNotSame([], array_filter(array_keys($errors), fn (string $key) => str_starts_with($key, $field) || ($field === 'lines.1.key' && $key === 'lines.0.key')), $field . ' => ' . json_encode($errors));
        }
        // Not a day, a day to come, and one nobody has a paper of any more
        foreach (['30.12.2026', now('Asia/Tashkent')->addDays(2)->toDateString(), now('Asia/Tashkent')->subDays(401)->toDateString()] as $date) {
            $this->apply($id, ['paper' => ['date' => $date], 'lines' => [$line]])->assertUnprocessable()->assertJsonValidationErrors('paper.date');
        }
        $this->nothingHappened($id);
    }

    /** Two people photographed one paper: whoever presses second is told once that it is booked, and may go on. */
    public function test_a_paper_booked_meanwhile(): void
    {
        $this->grant(UserRole::COOK, Permission::STOCK_MANAGE);
        [$first, $second] = [$this->makeCook($this->branch), $this->makeCook($this->branch)];
        $ids = [$this->import(by: $first), $this->import($this->invoice(510), $second)];
        $bodies = [$this->asShown($ids[0], $first), $this->asShown($ids[1], $second)];
        foreach ($bodies as &$body) {
            $body['lines'][6]['quantity'] ??= '50'; // no price known to them, so the sack is asked
        }
        unset($body);
        $this->assertArrayNotHasKey('seen_same_as', $bodies[1]);
        $uuid = $this->apply($ids[0], $bodies[0], $first)->assertOk()->json('data.receipt_uuid');

        $told = $this->apply($ids[1], $bodies[1], $second)->assertConflict()->assertJsonPath('data.reason', 'same_paper')->json();
        $this->assertSame([$uuid, $first->name], [$told['data']['same_as']['uuid'], $told['data']['same_as']['created_by']]);
        $this->assertStringContainsString((string) $first->name, $told['message']);
        $this->assertSame(1, StockReceipt::count());
        $this->look($ids[1], $second)->assertJsonPath('data.status', 'ready')->assertJsonPath('data.same_as.uuid', $uuid);
        // Seen, but another receipt: told again
        $this->apply($ids[1], ['seen_same_as' => '0d9c7b5e-6a1f-4c3b-9e2d-5f8a7b6c4d3e'] + $bodies[1], $second)->assertConflict();
        $this->apply($ids[1], ['seen_same_as' => $uuid] + $bodies[1], $second)->assertOk()->assertJsonPath('data.already', false);
        $this->assertSame(2, StockReceipt::count());
        // One's own second press is no second paper
        $this->apply($ids[0], $bodies[0], $first)->assertOk()->assertJsonPath('data.already', true);
    }

    /** A number and a date are enough: the first one may have been booked with a line left out or a sum corrected. */
    public function test_the_same_number_and_date_with_another_total(): void
    {
        $head = ['number' => '77', 'date' => '30.12.2026', 'total' => '100 000'];
        $onion = fn (string $count, string $sum) => ['name' => 'Лук', 'ingredient_id' => $this->goods['onion']->id, 'count' => $count, 'sum' => $sum];
        $rice = ['name' => 'Рис', 'ingredient_id' => $this->goods['rice']->id, 'count' => '4', 'sum' => '60 000'];
        $first = $this->headed($head, $onion('10', '40 000'), $rice);
        $body = $this->asShown($first);
        array_pop($body['lines']);
        $uuid = $this->apply($first, $body)->assertOk()->json('data.receipt_uuid');

        $second = $this->headed(['total' => '55 000'] + $head, $onion('11', '55 000'));
        $this->look($second)->assertJsonPath('data.same_as.uuid', $uuid);
        $this->apply($second, array_diff_key($this->asShown($second), ['seen_same_as' => true]))->assertConflict()->assertJsonPath('data.reason', 'same_paper');
        // Another day's № 77 is another paper, unless it comes to the same: then the date was read wrong, or not at all
        $this->look($this->headed(['date' => '29.12.2026', 'total' => '55 000'] + $head, $onion('11', '55 000')))->assertJsonPath('data.same_as', null);
        $this->look($this->headed(['date' => '29.12.2026'] + $head, $onion('10', '40 000'), $rice))->assertJsonPath('data.same_as.uuid', $uuid);
        $this->look($this->headed(['date' => ''] + $head, $onion('10', '40 000'), $rice))->assertJsonPath('data.same_as.uuid', $uuid);
        $this->look($this->headed(['date' => '', 'total' => '55 000'] + $head, $onion('11', '55 000')))->assertJsonPath('data.same_as', null);
    }

    /** Of two photos of one paper only the first had its number in it. */
    public function test_a_list_without_the_number_of_the_first(): void
    {
        $line = ['name' => 'Лук', 'ingredient_id' => $this->goods['onion']->id, 'count' => '10', 'sum' => '40 000'];
        $first = $this->headed(['number' => '77', 'date' => '30.12.2026'], $line);
        $uuid = $this->apply($first, $this->asShown($first))->assertOk()->json('data.receipt_uuid');
        $this->look($this->paper($line))->assertJsonPath('data.same_as.uuid', $uuid);
        // Two numbers are two papers, however alike
        $this->look($this->headed(['number' => '78', 'date' => '30.12.2026'], $line))->assertJsonPath('data.same_as', null);
    }

    /** And the other way round: the number was read on the second one only. */
    public function test_a_number_the_first_photo_did_not_show(): void
    {
        $line = ['name' => 'Лук', 'ingredient_id' => $this->goods['onion']->id, 'count' => '10', 'sum' => '40 000'];
        $first = $this->paper($line);
        $uuid = $this->apply($first, $this->asShown($first))->assertOk()->json('data.receipt_uuid');
        $this->look($this->headed(['number' => '77', 'date' => '30.12.2026'], $line))->assertJsonPath('data.same_as.uuid', $uuid);
        $this->look($this->headed(['number' => '77', 'date' => '30.12.2026'], ['count' => '9', 'sum' => '36 000'] + $line))->assertJsonPath('data.same_as', null);
    }

    /** A list from the market has no number: the same branch, the same day, and as much money for as many lines, or mostly the same goods. */
    public function test_a_list_without_a_number_photographed_twice(): void
    {
        $line = fn (string $goods, string $count, string $sum = '') => ['name' => $goods, 'ingredient_id' => $this->goods[$goods]->id, 'count' => $count, 'sum' => $sum];
        $list = [$line('onion', '10', '40 000'), $line('carrot', '5', '25 000'), $line('rice', '4', '70 000')];
        $first = $this->paper(...$list);
        $body = $this->asShown($first);
        $this->assertArrayNotHasKey('seen_same_as', $body);
        $uuid = $this->apply($first, $body)->assertOk()->json('data.receipt_uuid');
        $same = fn (int $id, ?User $by = null) => $this->look($id, $by)->assertOk()->json('data.same_as.uuid');

        // As much money for as many lines, whatever was read on them
        $second = $this->paper($line('onion', '12', '40 000'), $line('carrot', '6', '25 000'), $line('rice', '3', '70 000'));
        $this->assertSame($uuid, $same($second));
        $body = $this->asShown($second);
        $this->apply($second, array_diff_key($body, ['seen_same_as' => true]))->assertConflict()->assertJsonPath('data.same_as.uuid', $uuid);
        $this->assertSame(1, StockReceipt::count());
        // Mostly the same goods, no money at all
        $this->assertSame($uuid, $same($this->paper($line('onion', '10'), $line('carrot', '5'), $line('rice', '7'))));
        // The total at the foot
        $this->assertSame($uuid, $same($this->headed(['total' => '135 000'], $line('onion', '1', '1 000'), $line('carrot', '1', '1 000'), $line('rice', '1', '1 000'))));

        foreach ([
            'one of three is the same' => [$line('onion', '10'), $line('carrot', '6'), $line('rice', '7')],
            'as much money for fewer lines' => [$line('meat', '1', '95 000'), $line('onion', '9', '40 000')],
            'other money' => [$line('onion', '9', '36 000'), $line('carrot', '6', '30 000'), $line('rice', '3', '50 000')],
        ] as $why => $other) {
            $this->assertNull($same($this->paper(...$other)), $why);
        }
        // Another branch buys for itself
        $this->assertSame($uuid, $same($this->paper(...$list)));
        $there = (int) $this->send('', ['photos' => [$this->invoice(990)], 'branch_id' => $this->otherBranch->id])->assertCreated()->json('data.id');
        $this->assertNull($same($there));

        // Told once: with the receipt they were told of, it goes in
        $second = $this->paper(...$list);
        $this->apply($second, $this->asShown($second))->assertOk();
        // The next day's shopping is the next day's
        $this->travel(25)->hours();
        $this->assertNull($same($this->paper(...$list)));
    }

    /** What the person corrected counts, not what was read: two papers whose number the reader took for one and the same. */
    public function test_a_corrected_number_is_another_paper(): void
    {
        $first = $this->import();
        $this->apply($first, $this->asShown($first))->assertOk();
        $second = $this->import($this->invoice(510));
        $body = array_diff_key($this->asShown($second), ['seen_same_as' => true]);
        $this->apply($second, $body)->assertConflict()->assertJsonPath('data.reason', 'same_paper');
        $body['paper']['number'] = '419';
        $this->apply($second, $body)->assertOk();
    }

    /** The photo was taken again while a list lay open elsewhere: its rows are another photo's. */
    public function test_an_old_page_is_told_to_load_again(): void
    {
        $id = $this->import();
        $old = $this->asShown($id);
        $this->send("/{$id}/photos/1", ['photo' => $this->market()])->assertOk();
        $error = $this->apply($id, $old)->assertUnprocessable()->json('data.errors')['lines.0.key'][0] ?? '';
        $this->assertStringContainsString('Sahifani yangilang', $error);
        $this->nothingHappened($id);
        $new = $this->asShown($id);
        $new['lines'][3]['quantity'] = '10';
        $this->apply($id, $new)->assertOk()->assertJsonPath('data.lines', 5);
    }

    public function test_what_went_back_and_what_cost_nothing(): void
    {
        $id = $this->paper(['name' => 'Лук', 'ingredient_id' => $this->goods['onion']->id, 'count' => '10', 'sum' => '40 000'],
            ['name' => 'Возврат: лук', 'ingredient_id' => $this->goods['onion']->id, 'count' => '-2', 'sum' => '-8 000'],
            ['name' => 'Рис', 'ingredient_id' => $this->goods['rice']->id, 'count' => '5', 'price' => '0', 'sum' => '0']);
        $shown = $this->look($id)->json('data');
        $this->assertSame([[null, 'return', 'free'], '40000.00'], [array_column($shown['lines'], 'leave_out'), $shown['total']]);
        $body = $this->asShown($id);
        $this->assertCount(1, $body['lines']);
        // Taken in after all: for nothing only when the person says so
        $rice = ['key' => $this->key($id, 3), 'ingredient_id' => $this->goods['rice']->id, 'quantity' => '5', 'unit' => 'kg'];
        foreach ([[], ['amount' => '0']] as $more) {
            $this->apply($id, ['lines' => [...$body['lines'], $more + $rice]])->assertUnprocessable()->assertJsonValidationErrors('lines.1.amount');
        }
        $this->apply($id, ['lines' => [...$body['lines'], ['free' => true, 'amount' => '0'] + $rice]])->assertOk()->assertJsonPath('data.total', '40000.00');
        // A gift takes the average nowhere
        $this->assertSame(['5.000000', '17500.0000'], $this->held($this->goods['rice']));
        $this->assertSame('10.000000', $this->held($this->goods['onion'])[0]);
    }

    // --- Prices -------------------------------------------------------------------------------------------------------

    public function test_a_jump_of_the_price_is_seen_before_it_is_saved(): void
    {
        $this->prices()->set($this->goods['meat'], '20000');
        $this->prices()->set($this->goods['carrot'], '100');
        $id = $this->import();
        $body = $this->asShown($id);
        $answer = $this->apply($id, $body)->assertConflict()->assertJsonPath('data.reason', 'price_jump')->json('data.lines');
        $this->assertSame([$this->key($id), $this->key($id, 5)], array_column($answer, 'key'));
        $this->assertSame([$this->goods['meat']->id, "Go'sht (mol, suyaksiz)", '20000'], [$answer[0]['ingredient_id'], $answer[0]['name'], rtrim(rtrim($answer[0]['current_price'], '0'), '.')]);
        $this->nothingHappened($id);
        $this->apply($id, $body + ['seen_jumps' => [$this->key($id)]])->assertConflict()->assertJsonPath('data.lines.0.key', $this->key($id, 5));
        $this->apply($id, $body + ['seen_jumps' => [$this->key($id), $this->key($id, 5)]])->assertOk();
        $this->assertSame('102000.0000', $this->held($this->goods['meat'])[1]);
    }

    /** A jump from the owner's price is not told to a cook, with a figure or without: their receipt passes, the price is held. */
    public function test_a_jump_a_cook_must_not_learn_of(): void
    {
        $this->prices()->set($this->goods['meat'], '20000');
        $this->grant(UserRole::COOK, Permission::STOCK_MANAGE);
        $this->reader = $cook = $this->makeCook($this->branch);
        $id = $this->paper(['name' => 'Мясо', 'ingredient_id' => $this->goods['meat']->id, 'count' => '10', 'sum' => '1 020 000']);
        $this->apply($id, $this->asShown($id, $cook), $cook)->assertOk();
        $this->assertSame('20000.0000', (string) $this->prices()->current($this->goods['meat'])?->price);
        // From one they typed themselves: told, without the figures
        $id = $this->paper(['name' => 'Мясо', 'ingredient_id' => $this->goods['meat']->id, 'count' => '10', 'sum' => '10 200 000']);
        $this->assertSame(['price'], $this->look($id, $cook)->json('data.lines.0.marks'));
        $told = $this->apply($id, $this->asShown($id, $cook), $cook)->assertConflict()->json('data.lines');
        $this->assertSame([['key' => $this->key($id), 'ingredient_id' => $this->goods['meat']->id, 'name' => "Go'sht (mol, suyaksiz)"]], $told);
    }

    // --- Quantities ---------------------------------------------------------------------------------------------------

    public function test_two_by_twenty_five_and_six_decimals(): void
    {
        $id = $this->paper(['name' => 'Рис', 'ingredient_id' => $this->goods['rice']->id, 'count' => '2 × 25', 'sum' => '900 000'], ['name' => 'Zafaron', 'count' => '0,000125', 'sum' => '1 000']);
        $this->apply($id, $this->asShown($id))->assertOk();
        $this->assertSame(['50.000000', '18000.0000'], $this->held($this->goods['rice']));
        $this->assertSame('0.000125', $this->held($this->named('Zafaron'))[0]);
        // The seventh decimal of a product is rounded, not refused
        $id = $this->paper(['name' => 'Kinza', 'unit' => "bog'", 'kept' => 'kg', 'ingredient_id' => $this->ingredient('Kinza', 'kg')->id, 'count' => '3', 'sum' => '9 000']);
        $this->apply($id, $this->lines($id, ['pack_each' => '0.033333', 'quantity' => '0.5']))->assertOk();
        $this->assertSame('0.016667', $this->held($this->named('Kinza'))[0]);
    }

    public function test_a_line_without_money(): void
    {
        // The other one with a name longer than any column
        $id = $this->paper(['name' => 'Tuz', 'count' => '2'], ['name' => str_repeat('Щётка Ю ', 30), 'new_name' => 'Cho\'tka', 'unit' => 'шт', 'kept' => 'piece', 'count' => '3']);
        $this->assertNull($this->look($id)->json('data.lines.0.amount'));
        $this->apply($id, $this->asShown($id))->assertOk()->assertJsonPath('data.total', '0.00');
        $this->assertSame(['2.000000', '3.000000'], [$this->held($this->named('Tuz'))[0], $this->held($this->named("Cho'tka"))[0]]);
    }

    // --- Memory -------------------------------------------------------------------------------------------------------

    public function test_the_next_paper_knows_what_was_said(): void
    {
        $line = ['name' => 'Сахар «Навбахор»', 'unit' => 'мешок', 'count' => '2', 'sum' => '1 000 000', 'new_name' => 'Shakar'];
        $id = $this->paper($line);
        $this->assertSame('pack', $this->look($id)->json('data.lines.0.ask'));
        $sugar = $this->ingredient('Shakar oq', 'kg');
        $this->apply($id, ['lines' => [['key' => $this->key($id), 'ingredient_id' => $sugar->id, 'quantity' => '100', 'unit' => 'kg', 'amount' => '1000000', 'pack_each' => '50']]])->assertOk();

        $id = $this->paper(['count' => '3', 'sum' => '1 500 000'] + $line);
        $shown = $this->look($id)->json('data.lines.0');
        $this->assertSame([$sugar->id, '150', null, [], '50'], [$shown['ingredient']['id'], $shown['quantity'], $shown['ask'], $shown['marks'], $shown['pack']['each']]);
        // A later word takes the place of the first: another ingredient, whose sack nobody has weighed
        $brown = $this->ingredient('Shakar jigarrang', 'kg');
        $this->apply($id, ['lines' => [['key' => $this->key($id), 'ingredient_id' => $brown->id, 'quantity' => '90', 'unit' => 'kg', 'amount' => '1500000', 'pack_each' => '30']]])->assertOk();
        $shown = $this->look($this->paper($line))->json('data.lines.0');
        $this->assertSame([$brown->id, '60'], [$shown['ingredient']['id'], $shown['quantity']]);
        $this->assertSame(1, StockPaperName::where('store_id', $this->store->id)->count());
        // Another store has said nothing
        $this->assertSame(0, StockPaperName::where('store_id', '!=', $this->store->id)->count());
    }

    /** What the system made of the last price is not what this store said: only a person's word is remembered. */
    public function test_a_guess_from_the_price_is_no_lesson(): void
    {
        $line = ['name' => 'Мука в/с', 'ingredient_id' => $this->goods['flour']->id, 'unit' => 'мешок', 'count' => '2', 'sum' => '600 000'];
        $kept = function (): ?array {
            $name = StockPaperName::where('store_id', $this->store->id)->sole();

            return $name->pack_each === null ? null : [(float) $name->pack_each, $name->pack_unit?->value];
        };
        $shown = $this->look($id = $this->paper($line))->json('data.lines.0');
        $this->assertSame([['pack_from_price'], '100', '50'], [$shown['marks'], $shown['quantity'], $shown['pack']['each']]);
        $this->assertArrayNotHasKey('lesson', $shown);
        // Nobody objected; the panel sends back what it was shown, or nothing
        $this->apply($id, $this->asShown($id))->assertOk();
        $this->assertNull($kept());
        $id = $this->paper($line);
        $this->apply($id, $this->lines($id, ['pack_each' => null]))->assertOk();
        $this->assertNull($kept());
        // Another quantity of the same sacks: one was torn
        $id = $this->paper($line);
        $this->apply($id, $this->lines($id, ['quantity' => '97']))->assertOk();
        $this->assertNull($kept());
        // Confirmed
        $id = $this->paper($line);
        $this->apply($id, $this->lines($id, ['pack_confirmed' => true]))->assertOk();
        $this->assertSame([50.0, 'sack'], $kept());
        $this->assertSame([], $this->look($this->paper($line))->json('data.lines.0.marks'));
        // The price speaks of sacks of 25 now: both are offered, and the one chosen is the answer
        $shown = $this->look($id = $this->paper(['sum' => '300 000'] + $line))->json('data.lines.0');
        $this->assertSame([['pack_differs'], ['100', '50']], [$shown['marks'], array_column($shown['options'], 'quantity')]);
        $this->apply($id, $this->lines($id, ['quantity' => '50']))->assertOk();
        $this->assertSame([25.0, 'sack'], $kept());
        // Of a sack, and of nothing else
        $this->assertSame('pack', $this->look($this->paper(['unit' => 'кор', 'sum' => ''] + $line))->json('data.lines.0.ask'));
    }

    /** Eggs are kept by the piece: how many a packet holds is asked once. */
    public function test_packets_of_what_is_kept_by_the_piece(): void
    {
        $eggs = $this->ingredient('Tuxum', 'piece');
        $line = ['name' => 'Яйцо', 'ingredient_id' => $eggs->id, 'unit' => 'упак', 'count' => '3', 'sum' => '', 'kept' => 'piece'];
        $id = $this->paper($line);
        $this->assertSame(['pack', null], [$this->look($id)->json('data.lines.0.ask'), $this->look($id)->json('data.lines.0.quantity')]);
        $this->apply($id, $this->lines($id, ['quantity' => '90', 'pack_each' => '30']))->assertOk();
        $this->assertSame([null, '90'], [$this->look($id = $this->paper($line))->json('data.lines.0.ask'), $this->look($id)->json('data.lines.0.quantity')]);
        // "2 x 30 шт" is no word about a piece
        $id = $this->paper(['count' => '2 x 30 шт', 'unit' => ''] + $line);
        $this->apply($id, $this->asShown($id))->assertOk();
        $this->assertSame('150.000000', $this->held($eggs)[0]);
        $this->assertSame(['pack', 30.0], [StockPaperName::sole()->pack_unit?->value, (float) StockPaperName::sole()->pack_each]);
        $this->assertSame('5', $this->look($this->paper(['count' => '5', 'unit' => 'шт'] + $line))->json('data.lines.0.quantity'));
    }

    /** The screen and the server work the quantity out each on its own: what the person saw is what is booked, or nothing is. */
    public function test_the_quantity_the_person_saw(): void
    {
        $meat = $this->goods['meat'];
        $id = $this->paper(['name' => 'Баранина', 'ingredient_id' => $meat->id, 'unit' => 'шт', 'count' => '25', 'sum' => '3 562 500'], ['name' => 'Зира', 'count' => '1', 'sum' => '90 000']);
        $line = ['key' => $this->key($id), 'ingredient_id' => $meat->id, 'quantity' => '25', 'unit' => 'piece', 'amount' => '3562500'];
        $new = ['key' => $this->key($id, 2), 'new' => ['name' => 'Zira', 'base_unit' => 'kg', 'unit' => 'kg'], 'quantity' => '1', 'unit' => 'kg', 'amount' => '90000', 'stock_quantity' => '1'];
        $send = fn (array $more, array $second = []) => $this->apply($id, ['lines' => [$second + $new, $more + $line]]);

        // 25 pieces on the screen, 625 kg here; then a little more than rounding, both ways, and nothing at all
        foreach ([['25', '25'], ['1.5', '37.7'], ['1.5', '37.3'], ['1.5', '0']] as [$each, $seen]) {
            $error = $send(['pack_each' => $each, 'stock_quantity' => $seen])->assertUnprocessable()->json('data.errors')['lines.1.quantity'][0] ?? '';
            $this->assertStringContainsString('Sahifani yangilang', $error, $seen);
        }
        $send(['pack_each' => '1.5', 'stock_quantity' => '37.5'], ['stock_quantity' => '1000'])->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
        $send(['pack_each' => '1.5', 'stock_quantity' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('lines.1.stock_quantity');
        $this->nothingHappened($id);

        // Rounded to half a per cent
        $send(['pack_each' => '1.5', 'stock_quantity' => '37.6'])->assertOk();
        $this->assertSame(['37.500000', '1.000000'], [$this->held($meat)[0], $this->held($this->named('Zira'))[0]]);
    }

    /** "balki ko'kat kilolikdir?": the store chooses the unit once, and says once what a bunch weighs. */
    public function test_greens_by_the_kilogram_or_by_the_bunch(): void
    {
        $line = ['name' => "Ko'kat", 'unit' => '', 'count' => '3', 'sum' => '15 000', 'kept' => 'bunch'];
        $id = $this->paper($line);
        $this->assertSame('bunch', $this->look($id)->json('data.lines.0.unit'));
        $this->apply($id, ['lines' => [['key' => $this->key($id), 'new' => ['name' => "Ko'kat", 'base_unit' => 'kg', 'unit' => 'kg'], 'quantity' => '3', 'unit' => 'kg', 'amount' => '15000']]])->assertOk();
        $greens = $this->named("Ko'kat");
        $this->assertSame([MenuUnit::KG, '3.000000'], [$greens->base_unit, $this->held($greens)[0]]);

        // Now it comes by the bunch
        $id = $this->paper(['unit' => "bog'", 'sum' => '1 500'] + $line);
        $shown = $this->look($id)->json('data.lines.0');
        $this->assertSame(['3', 'bunch', 'pack', 'bunch', null], [$shown['quantity'], $shown['unit'], $shown['ask'], $shown['pack']['unit'], $shown['pack']['each']]);
        $this->apply($id, $this->lines($id, ['pack_each' => '0.1']))->assertOk();
        $this->assertSame('3.300000', $this->held($greens)[0]);
        $shown = $this->look($id = $this->paper(['unit' => "bog'", 'sum' => '1 500'] + $line))->json('data.lines.0');
        $this->assertSame([null, '0.1'], [$shown['ask'], $shown['pack']['each']]);
        $this->apply($id, $this->lines($id, ['pack_each' => null]))->assertOk();
        $this->assertSame('3.600000', $this->held($greens)[0]);
    }
}
