<?php

namespace Tests\Feature\StockPhoto;

use App\Domain\Ai\Picture;
use App\Domain\Ai\PictureAnswer;
use App\Domain\Ai\PictureUnanswered;
use App\Domain\StockPhoto\Reader\FakeStockReader;
use App\Domain\StockPhoto\Reader\StockReader;
use App\Domain\StockPhoto\StockImports;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Features\Features;
use App\Jobs\ReadStockPhoto;
use App\Models\Branch;
use App\Models\StockImport;
use App\Models\StockImportPhoto;
use App\Models\StockReceipt;
use App\Models\User;
use App\Services\Finance\Billing\Entitlements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Tests\TestCase;

/** Entering a stock receipt from a photo (docs/STOCK_PHOTO.md): who may, the life of its photos, and the one list. */
class StockImportTest extends TestCase
{
    use RefreshDatabase;
    use StockPhotoFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpStockPhoto();
    }

    // --- Who and when -------------------------------------------------------------------------------------------------

    public function test_all_three_switches_must_be_on(): void
    {
        $off = fn () => $this->stock('GET', "/imports/open?branch_id={$this->branch->id}")->assertForbidden()->assertJsonPath('data.reason', 'stock_photo_off');
        $features = fn () => Features::forStore($this->store);
        $this->stock('GET', "/imports/open?branch_id={$this->branch->id}")->assertOk()->assertJsonPath('data', null);
        $this->assertTrue($features()['stock_photo']);

        config(['stock.photo.enabled' => false]);
        $off();
        $this->assertArrayNotHasKey('stock_photo', $features());
        config(['stock.photo.enabled' => true, 'stock.photo.reader' => 'claude', 'ai.api_key' => '', 'ai.model' => '']);
        $off();
        config(['stock.photo.reader' => 'fake']);
        Feature::for($this->store)->deactivate(Features::STOCK_PHOTO);
        $off();
        $this->assertArrayNotHasKey('stock_photo', $features());
        // A receipt by hand goes on
        $this->receive([[$this->goods['meat'], '1', 'kg', '95000']])->assertCreated();
    }

    public function test_it_is_off_out_of_the_box(): void
    {
        $config = require config_path('stock.php');
        $this->assertFalse($config['photo']['enabled']);
        $this->assertSame(['claude', 30, 10, 100, 12], [$config['photo']['reader'], $config['photo']['keep_days'], $config['photo']['store_per_day'], $config['photo']['platform_per_day'], $config['photo']['readings_per_import']]);
        $this->assertGreaterThan($config['photo']['timeout'], (new ReadStockPhoto(1, 1))->timeout);
    }

    public function test_only_who_receives_goods_and_only_their_own(): void
    {
        $there = $this->import($this->invoice(510), null, ['branch_id' => $this->otherBranch->id]);
        $cook = $this->makeCook($this->branch);
        $this->grant(UserRole::COOK, Permission::STOCK_MANAGE);
        $id = $this->import(by: $cook);
        $this->grant(UserRole::COOK, Permission::STOCK_MANAGE, false);
        $this->look($id, $cook)->assertForbidden();
        $this->grant(UserRole::COOK, Permission::STOCK_VIEW);
        foreach ([['GET', '/open'], ['GET', "/{$id}"], ['DELETE', "/{$id}"], ['POST', "/{$id}/apply"], ['GET', "/{$id}/photos/1"], ['POST', "/{$id}/photos/1"], ['DELETE', "/{$id}/photos/1"], ['POST', '']] as [$method, $uri]) {
            $this->stock($method, "/imports{$uri}", [], $cook)->assertForbidden();
        }
        $this->grant(UserRole::COOK, Permission::STOCK_MANAGE);

        // Bound to a branch: their own alone, and another branch's import is not there
        $this->look($id, $cook)->assertOk();
        foreach ([['GET', ''], ['GET', '/photos/1'], ['DELETE', '/photos/1'], ['DELETE', '']] as [$method, $uri]) {
            $this->stock($method, "/imports/{$there}{$uri}", [], $cook)->assertNotFound();
        }
        $this->apply($there, ['lines' => []], $cook)->assertNotFound();
        $this->send("/{$there}/photos/1", ['photo' => $this->invoice()], $cook)->assertNotFound();
        $this->send('', ['photos' => [$this->invoice()], 'branch_id' => $this->otherBranch->id], $cook)->assertForbidden();
        $this->assertSame($this->branch->id, $this->send('', ['photos' => [$this->invoice()]], $cook)->assertCreated()->json('data.branch_id'));

        // Another store's import, and another store's branch
        $store = $this->makeStore('Boshqa');
        $this->makeBranch($store, 'Boshqa filial');
        $this->switchOn($store);
        $stranger = $this->makeStaff(UserRole::OWNER, null, $store);
        $this->look($there, $stranger)->assertNotFound();
        $this->apply($there, ['lines' => []], $stranger)->assertNotFound();
        $this->send('', ['photos' => [$this->invoice()], 'branch_id' => $this->branch->id], $stranger)->assertNotFound();
        $this->assertNull(StockImport::findOrFail($there)->closed);
    }

    /** Each reading costs RIZQIM money; what is read already, and a receipt by hand, are the store's own work. */
    public function test_a_locked_subscription_has_no_photo_read(): void
    {
        $id = $this->import();
        $this->partialMock(Entitlements::class, fn ($mock) => $mock->shouldReceive('settingsLocked')->andReturn(true));
        $this->send('', ['photos' => [$this->market()], 'branch_id' => $this->branch->id])->assertForbidden()->assertJsonPath('data.reason', 'subscription_locked');
        $this->send("/{$id}/photos/1", ['photo' => $this->market()])->assertForbidden()->assertJsonPath('data.reason', 'subscription_locked');
        $this->look($id)->assertJsonPath('data.status', 'ready');
        $this->apply($id, $this->asShown($id))->assertOk();
        $this->receive([[$this->goods['meat'], '1', 'kg', '102000']])->assertCreated();
    }

    // --- The list -----------------------------------------------------------------------------------------------------

    public function test_a_paper_becomes_one_list(): void
    {
        $id = $this->import();
        $data = $this->look($id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data');
        $this->assertSame(['id', 'status', 'branch_id', 'created_at', 'sees_money', 'photos', 'paper', 'total', 'same_as', 'lines', 'lines_max', 'lines_cut', 'result'], array_keys($data));
        $this->assertSame(['ready', $this->branch->id, true, '3426000.00', null, null], [$data['status'], $data['branch_id'], $data['sees_money'], $data['total'], $data['same_as'], $data['result']]);
        $this->assertSame([100, 0], [$data['lines_max'], $data['lines_cut']]);
        $this->assertSame([['n' => 1, 'status' => 'done', 'reason' => null, 'lines' => 7, 'width' => 450, 'height' => 500]], $data['photos']);
        $this->assertSame(['418', 'ООО «Namuna Savdo»', '3434000.00'], [$data['paper']['number'], $data['paper']['supplier'], $data['paper']['total']]);

        $this->assertSame([
            'key' => $this->key($id, 4), 'photo' => 1, 'box' => ['h' => 0.05, 'w' => 0.8889, 'x' => 0.0556, 'y' => 0.504], 'printed' => 'Лук репчатый',
            'ingredient' => ['id' => $this->goods['onion']->id, 'name' => 'Piyoz'], 'new' => null,
            'printed_pack' => null, 'quantity' => '28', 'unit' => 'kg', 'unit_label' => 'kg',
            'units' => [['unit' => 'kg', 'label' => 'kg', 'each' => '1'], ['unit' => 'piece', 'label' => 'dona', 'each' => null]],
            'amount' => '112000.00', 'unit_price' => '4000', 'last_price' => '3900', 'marks' => ['corrected'],
            'options' => [['quantity' => '28', 'amount' => '112000.00'], ['quantity' => '30', 'amount' => '120000.00']], 'ask' => null, 'pack' => null, 'leave_out' => null,
        ], $data['lines'][3]);
        $this->assertSame([null, ['name' => 'Tomat pastasi', 'base_unit' => 'kg', 'unit' => 'kg'], '6 × 0,8 кг', '4.8', []],
            [$data['lines'][5]['ingredient'], $data['lines'][5]['new'], $data['lines'][5]['printed_pack'], $data['lines'][5]['quantity'], $data['lines'][5]['marks']]);
        $this->assertSame(['50', ['pack_from_price'], ['count' => '1', 'unit' => 'sack', 'label' => 'qop', 'each' => '50']],
            [$data['lines'][6]['quantity'], $data['lines'][6]['marks'], $data['lines'][6]['pack']]);
        $this->assertSame($id, $this->stock('GET', "/imports/open?branch_id={$this->branch->id}")->assertOk()->json('data.id'));
        $this->assertNull($this->stock('GET', "/imports/open?branch_id={$this->otherBranch->id}")->assertOk()->json('data'));
        // Nothing reaches the stock before the last press
        $this->assertSame([0, 6], [StockReceipt::count(), $this->store->hasMany(\App\Models\Ingredient::class)->count()]);
    }

    public function test_a_list_from_the_market_asks_how_many_greens(): void
    {
        $greens = $this->look($this->import($this->market()))->json('data.lines.3');
        $this->assertSame(['quantity', null, 'bunch', [['unit' => 'bunch', 'label' => "bog'lam", 'each' => '1'], ['unit' => 'kg', 'label' => 'kg', 'each' => '1']], ['name' => "Ko'kat", 'base_unit' => 'piece', 'unit' => 'bunch'], '15000.00'],
            [$greens['ask'], $greens['quantity'], $greens['unit'], $greens['units'], $greens['new'], $greens['amount']]);
    }

    /** Whoever may not see prices sees the papers they brought themselves: another's are full of prices. */
    public function test_without_money_only_their_own_imports(): void
    {
        $this->grant(UserRole::COOK, Permission::STOCK_MANAGE);
        [$cook, $other] = [$this->makeCook($this->branch), $this->makeCook($this->branch)];
        $id = $this->import(by: $cook);
        $body = $this->asShown($id, $cook);
        $body['lines'][6]['quantity'] = '50';
        foreach ([['GET', ''], ['GET', '/photos/1'], ['DELETE', '/photos/1'], ['DELETE', '']] as [$method, $uri]) {
            $this->stock($method, "/imports/{$id}{$uri}", [], $other)->assertNotFound();
        }
        $this->send("/{$id}/photos/1", ['photo' => $this->market()], $other)->assertNotFound();
        $this->apply($id, $body, $other)->assertNotFound();
        $this->stock('GET', '/imports/open', [], $other)->assertOk()->assertJsonPath('data', null);
        $this->stock('GET', '/imports/open', [], $cook)->assertOk()->assertJsonPath('data.id', $id);
        // With the right to see costs: every import of their branches, and their totals
        $this->look($id)->assertOk()->assertJsonPath('data.total', '3426000.00');

        $this->apply($id, $body, $cook)->assertOk();
        $this->look($id, $cook)->assertOk()->assertJsonPath('data.result.total', '3426000.00');
        foreach (['', '/photos/1'] as $uri) {
            $this->stock('GET', "/imports/{$id}{$uri}", [], $other)->assertNotFound();
        }
        $this->apply($id, $body, $other)->assertNotFound(); // "already", with its total
    }

    /** Somebody photographed a paper and went home: the next one receives goods all the same, and finds nothing thrown away. */
    public function test_an_open_list_is_a_persons_own(): void
    {
        $this->grant(UserRole::COOK, Permission::STOCK_MANAGE);
        [$cook, $other] = [$this->makeCook($this->branch), $this->makeCook($this->branch)];
        $open = fn (User $by) => $this->stock('GET', "/imports/open?branch_id={$this->branch->id}", [], $by)->assertOk()->json('data.id');
        $left = $this->import(by: $cook);
        $next = $this->import($this->invoice(510), $other);
        $this->assertNull($open($this->owner)); // who sees costs is not handed another's either
        $owners = $this->import($this->market());
        $this->assertSame([$left, $next, $owners], [$open($cook), $open($other), $open($this->owner)]);

        // By its number a colleague's is there for who sees costs: to look at, to finish, not to throw away
        $this->look($left)->assertOk()->assertJsonPath('data.status', 'ready');
        $this->stock('DELETE', "/imports/{$left}")->assertForbidden()->assertJsonPath('data.reason', 'stock_import_not_yours');
        $this->look($left, $cook)->assertJsonPath('data.status', 'ready');

        // Whoever started it is gone: somebody has to be able to
        $gone = $this->makeCook($this->branch);
        $theirs = $this->import($this->invoice(530), $gone);
        $this->stock('DELETE', "/imports/{$theirs}")->assertForbidden();
        $gone->retireFromStore();
        $this->stock('DELETE', "/imports/{$theirs}")->assertOk()->assertJsonPath('data.status', 'discarded');
        $nobodys = $this->import($this->invoice(540), $cook2 = $this->makeCook($this->branch));
        StockImport::whereKey($nobodys)->update(['created_by' => null]);
        $this->look($nobodys, $cook2)->assertNotFound();
        $this->stock('DELETE', "/imports/{$nobodys}")->assertOk();

        // A new one takes the place of one's own alone
        $again = $this->import($this->invoice(520), $cook);
        $this->assertSame([$again, $next, $owners], [$open($cook), $open($other), $open($this->owner)]);
        $this->look($left, $cook)->assertJsonPath('data.status', 'discarded');
    }

    /** The day's limit is the store's, whoever starts. */
    public function test_the_limit_counts_every_persons_imports(): void
    {
        config(['stock.photo.store_per_day' => 2]);
        $this->grant(UserRole::COOK, Permission::STOCK_MANAGE);
        $this->import(by: $this->makeCook($this->branch));
        $this->import($this->invoice(510));
        $this->send('', ['photos' => [$this->invoice(520)]], $this->makeCook($this->branch))->assertStatus(429)->assertJsonPath('data.reason', 'stock_photo_limit');
    }

    /** A cook who may not see prices: what the paper says they see, what the store paid before they never do. */
    public function test_what_somebody_without_money_sees(): void
    {
        $this->grant(UserRole::COOK, Permission::STOCK_MANAGE);
        $cook = $this->makeCook($this->branch);
        $id = $this->import(by: $cook);
        $data = $this->look($id, $cook)->json('data');
        $this->assertSame([false, '3426000.00'], [$data['sees_money'], $data['total']]);
        $this->assertSame([null], array_values(array_unique(array_column($data['lines'], 'last_price'))));
        // The weight of a sack from the owner's price would tell it
        $flour = $data['lines'][6];
        $this->assertSame([null, 'pack', [], ['count' => '1', 'unit' => 'sack', 'label' => 'qop', 'each' => null]], [$flour['quantity'], $flour['ask'], $flour['marks'], $flour['pack']]);
        // Nor does a jump from it show
        $this->prices()->set($this->goods['meat'], '1000');
        $this->assertSame([], $this->look($id, $cook)->json('data.lines.0.marks'));
        $this->assertSame(['price'], $this->look($id)->json('data.lines.0.marks'));

        // What they typed themselves they may be compared with
        $this->receive([[$this->goods['flour'], '10', 'kg', '61000']], $cook)->assertCreated();
        $flour = $this->look($id, $cook)->json('data.lines.6');
        $this->assertSame(['50', ['pack_from_price'], null], [$flour['quantity'], $flour['marks'], $flour['last_price']]);
        // ...while that receipt lives
        $this->stock('POST', '/receipts/' . StockReceipt::sole()->uuid . '/void', ['reason' => 'Xato'])->assertOk();
        $this->assertSame('pack', $this->look($id, $cook)->json('data.lines.6.ask'));
    }

    public function test_the_same_paper_twice_is_a_warning(): void
    {
        $id = $this->import();
        $this->apply($id, $this->asShown($id))->assertOk();
        $receipt = StockReceipt::sole();

        $again = $this->import($this->invoice(510));
        $same = $this->look($again)->json('data.same_as');
        $this->assertSame([(string) $receipt->uuid, $this->owner->name], [$same['uuid'], $same['created_by']]);
        // Another branch's person is not told of it, whoever sees both is
        $there = $this->import($this->invoice(520), null, ['branch_id' => $this->otherBranch->id]);
        $this->assertNotNull($this->look($there)->json('data.same_as'));

        $this->stock('DELETE', "/imports/{$there}")->assertOk();
        $this->grant(UserRole::COOK, Permission::STOCK_MANAGE);
        $cook = $this->makeCook($this->otherBranch);
        $this->assertNull($this->look($this->import($this->invoice(520), $cook, ['branch_id' => $this->otherBranch->id]), $cook)->assertOk()->json('data.same_as'));

        // The very same picture, whatever is read off it: the list from the market has no number
        $first = $this->import($this->market());
        $this->assertNull($this->look($first)->json('data.same_as'));
        $body = $this->asShown($first);
        $body['lines'][3]['quantity'] = '10';
        $this->apply($first, $body)->assertOk();
        $second = $this->import($this->market());
        $this->assertNotNull($this->look($second)->json('data.same_as'));
        // A voided receipt was a mistake: entering it again is right
        StockReceipt::query()->latest('id')->firstOrFail()->forceFill(['voided_at' => now(), 'voided_by' => $this->owner->id, 'void_reason' => 'Xato'])->save();
        $this->assertNull($this->look($second)->json('data.same_as'));
    }

    public function test_one_picture_twice_and_a_paper_longer_than_a_receipt(): void
    {
        $this->send('', ['photos' => [$this->invoice(), $this->market(), $this->invoice()], 'branch_id' => $this->branch->id])->assertUnprocessable()->assertJsonValidationErrors('photos.2');
        $this->assertSame(0, StockImport::count());
        $this->assertSame([], Storage::disk('local')->allFiles('stock-imports'));
        $id = $this->import([$this->invoice(), $this->market()]);
        $this->send("/{$id}/photos/2", ['photo' => $this->invoice()])->assertUnprocessable()->assertJsonValidationErrors('photo');
        // The very same one in its own place: read again
        $this->send("/{$id}/photos/1", ['photo' => $this->invoice()])->assertOk();

        $row = fn (int $i) => ['name' => "Tovar {$i}", 'unit' => 'kg', 'count' => ['state' => 'clear', 'printed' => '1'], 'sum' => ['state' => 'clear', 'printed' => '5 000'], 'kept' => 'kg', 'sure' => true];
        $this->mock(StockReader::class)->shouldReceive('read')->andReturn(new PictureAnswer(['readable' => true, 'lines' => array_map($row, range(1, 130))], 450, 500));
        $data = $this->look($this->import($this->invoice(530)))->json('data');
        $this->assertSame([100, 100, 30], [count($data['lines']), $data['lines_max'], $data['lines_cut']]);
    }

    // --- Photos -------------------------------------------------------------------------------------------------------

    public function test_what_the_reader_gets(): void
    {
        $archived = $this->ingredient('Zira');
        $archived->forceFill(['archived_at' => now()])->save();
        $this->ingredient('Qiyma', kind: 'prepared');
        $this->ingredient("Ko'kat", null);
        $this->ingredient('Begona', store: $this->makeStore('Boshqa'));
        $seen = null;
        $this->mock(StockReader::class)->shouldReceive('read')->once()->andReturnUsing(function (Picture $picture, array $ingredients) use (&$seen) {
            $seen = $ingredients;

            return (new FakeStockReader)->read($picture, $ingredients);
        });
        $this->import();
        $this->assertNotNull($seen);
        $names = array_values($seen);
        sort($names);
        $this->assertSame(["Go'sht (mol, suyaksiz)", 'Guruch (lazer)', "Ko'kat", "O'simlik yog'i", 'Piyoz', 'Sabzi', 'Un (oliy nav)'], $names);
    }

    public function test_a_new_import_takes_the_place_of_ones_open_one_in_the_branch(): void
    {
        $first = $this->import();
        $there = $this->import($this->invoice(510), null, ['branch_id' => $this->otherBranch->id]);
        $second = $this->import($this->invoice(520));
        $this->look($first)->assertOk()->assertJsonPath('data.status', 'discarded')->assertJsonPath('data.lines', [])->assertJsonPath('data.total', '0.00');
        $this->look($there)->assertJsonPath('data.status', 'ready');
        $this->stock('GET', "/imports/open?branch_id={$this->branch->id}")->assertJsonPath('data.id', $second);
        $this->stock('GET', "/imports/{$first}/photos/1")->assertNotFound();
        $this->assertCount(2, Storage::disk('local')->allFiles('stock-imports'));
    }

    public function test_a_photo_is_shown_taken_again_and_left_out(): void
    {
        $id = $this->import([$this->invoice(), $this->picture(200, 300)]);
        $this->look($id)->assertJsonPath('data.photos.1.reason', 'unreadable')->assertJsonPath('data.status', 'ready');
        $this->assertSame('image/jpeg', $this->stock('GET', "/imports/{$id}/photos/1")->assertOk()->headers->get('Content-Type'));
        $this->stock('GET', "/imports/{$id}/photos/3")->assertNotFound();
        $this->stock('GET', "/imports/{$id}/photos/5")->assertNotFound();

        $this->send("/{$id}/photos/2", ['photo' => $this->market()])->assertOk();
        $lines = $this->look($id)->json('data.lines');
        $this->assertSame([$this->key($id, 7), $this->key($id, 1, 2)], [$lines[6]['key'], $lines[7]['key']]);
        $this->assertCount(12, $lines);
        $this->assertCount(5, $this->stock('DELETE', "/imports/{$id}/photos/1")->assertOk()->json('data.lines'));
        $this->stock('DELETE', "/imports/{$id}/photos/2")->assertConflict()->assertJsonPath('data.reason', 'stock_import_last_photo');
        $this->stock('DELETE', "/imports/{$id}")->assertOk()->assertJsonPath('data.status', 'discarded');
        $this->send("/{$id}/photos/2", ['photo' => $this->market()])->assertConflict()->assertJsonPath('data.reason', 'stock_import_closed');
        $this->assertSame([], Storage::disk('local')->allFiles('stock-imports'));
    }

    public function test_photos_that_are_refused(): void
    {
        $this->send('', ['branch_id' => $this->branch->id])->assertUnprocessable()->assertJsonValidationErrors('photos');
        $this->send('', ['branch_id' => $this->branch->id, 'photos' => array_fill(0, 5, $this->invoice())])->assertUnprocessable()->assertJsonValidationErrors('photos');
        $junk = \Illuminate\Http\UploadedFile::fake()->createWithContent('qogoz.jpg', 'not a picture');
        $this->send('', ['branch_id' => $this->branch->id, 'photos' => [$junk]])->assertUnprocessable();
        $this->send('', ['photos' => [$this->invoice()]])->assertUnprocessable()->assertJsonPath('data.errors.branch_id.0', 'Filialni tanlang.');
        // An expense of another branch, and of another store
        foreach ([$this->otherBranch, $this->makeBranch($this->makeStore('Boshqa'), 'Boshqa filial')] as $elsewhere) {
            $foreign = $this->expense('meat', '10000', $elsewhere);
            $this->send('', ['photos' => [$this->invoice()], 'branch_id' => $this->branch->id, 'cash_movement_uuid' => $foreign->uuid])->assertUnprocessable()->assertJsonValidationErrors('cash_movement_uuid');
        }
        $this->assertSame(0, StockImport::count());
    }

    public function test_the_limits_are_asked_before_a_picture_is_opened(): void
    {
        config(['stock.photo.store_per_day' => 2]);
        $this->import();
        $id = $this->import($this->invoice(510));
        $junk = fn () => \Illuminate\Http\UploadedFile::fake()->createWithContent('qogoz.jpg', 'not a picture');
        $this->send('', ['photos' => [$junk()], 'branch_id' => $this->branch->id])->assertTooManyRequests()->assertJsonPath('data.reason', 'stock_photo_limit');
        $this->look($id)->assertJsonPath('data.status', 'ready');
        config(['stock.photo.store_per_day' => 10, 'stock.photo.platform_per_day' => 2]);
        $this->send('', ['photos' => [$junk()], 'branch_id' => $this->branch->id])->assertTooManyRequests()->assertJsonPath('data.reason', 'stock_photo_limit');
        config(['stock.photo.readings_per_import' => 2]);
        $this->send("/{$id}/photos/1", ['photo' => $this->invoice()])->assertOk();
        $this->send("/{$id}/photos/1", ['photo' => $junk()])->assertTooManyRequests()->assertJsonPath('data.reason', 'stock_photo_limit');
        $this->travel(1)->days();
        $this->import($this->invoice(530));
    }

    public function test_the_same_request_twice_is_one_import(): void
    {
        $key = ['Idempotency-Key' => (string) Str::uuid()];
        $files = fn () => ['photos' => [$this->invoice()], 'branch_id' => $this->branch->id];
        $first = $this->send('', $files(), null, $key)->assertCreated()->json('data.id');
        $this->assertSame($first, $this->send('', $files(), null, $key)->json('data.id'));
        $this->assertSame(1, StockImport::count());
    }

    public function test_failures_of_reading_and_a_switch_turned_off_meanwhile(): void
    {
        Bus::fake([ReadStockPhoto::class]);
        $id = $this->import();
        Bus::assertDispatched(fn (ReadStockPhoto $job) => $job->queue === 'photos' && $job->connection === 'photos' && $job->tries === 1);
        $this->look($id)->assertJsonPath('data.status', 'reading')->assertJsonPath('data.lines', []);
        $this->apply($id, ['lines' => [['key' => $this->key($id), 'ingredient_id' => $this->goods['meat']->id, 'quantity' => '1', 'unit' => 'kg']]])->assertConflict()->assertJsonPath('data.reason', 'stock_import_reading');

        // Switched off while the photo waited: it is sent nowhere
        Feature::for($this->store)->deactivate(Features::STOCK_PHOTO);
        $this->mock(StockReader::class)->shouldNotReceive('read');
        (new ReadStockPhoto((int) StockImportPhoto::sole()->id, $this->store->id))->handle();
        $this->switchOn($this->store);
        $this->look($id)->assertJsonPath('data.photos.0.reason', 'unavailable')->assertJsonPath('data.status', 'failed');

        // The reader does not answer; the log has numbers alone
        Log::spy();
        $this->mock(StockReader::class)->shouldReceive('read')->andThrow(new PictureUnanswered('busy', ['input_tokens' => 5]));
        $this->send("/{$id}/photos/1", ['photo' => $this->invoice()])->assertOk();
        (new ReadStockPhoto((int) StockImportPhoto::query()->whereNull('left_at')->sole()->id, $this->store->id))->handle();
        $this->look($id)->assertJsonPath('data.photos.0.reason', 'unavailable');
        Log::shouldHaveReceived('log')->withArgs(fn (string $level, string $message, array $context) => $level === 'warning' && ($context['input_tokens'] ?? null) === 5);
    }

    public function test_what_was_written_on_the_paper_never_reaches_the_log(): void
    {
        Log::spy();
        $this->import();
        Log::shouldHaveReceived('log')->once()->withArgs(fn (string $level, string $message, array $context) => $context['lines'] === 7 && !str_contains((string) json_encode($context, JSON_UNESCAPED_UNICODE), 'Говядина'));
    }

    // --- Afterwards ---------------------------------------------------------------------------------------------------

    public function test_pictures_go_after_thirty_days(): void
    {
        $applied = $this->import();
        $this->apply($applied, $this->asShown($applied))->assertOk();
        $this->stock('GET', "/imports/{$applied}/photos/1")->assertOk();
        $open = $this->import($this->invoice(510));
        $this->travel(29)->days();
        $this->artisan('stock-photo:sweep')->assertSuccessful();
        $this->look($open)->assertJsonPath('data.status', 'ready');
        $this->travel(2)->days();
        $this->artisan('stock-photo:sweep')->assertSuccessful();
        $this->look($open)->assertJsonPath('data.status', 'discarded');
        $this->stock('GET', "/imports/{$applied}/photos/1")->assertNotFound();
        $this->look($applied)->assertJsonPath('data.result.lines', 7);
        $this->assertSame([], Storage::disk('local')->allFiles('stock-imports'));
        $this->assertContains('stock-photo-sweep', array_map(fn ($event) => $event->description, app(\Illuminate\Console\Scheduling\Schedule::class)->events()));
    }

    public function test_a_branch_goes_with_what_never_became_a_receipt(): void
    {
        $doomed = $this->makeBranch($this->store, 'Yopiladi');
        $this->import($this->invoice(), null, ['branch_id' => $doomed->id]);
        $this->assertCount(1, Storage::disk('local')->allFiles('stock-imports'));
        $this->assertNull(app(\App\Services\Store\BranchService::class)->delete($doomed));
        $this->assertSame([null, 0, 0], [Branch::find($doomed->id), StockImport::count(), StockImportPhoto::count()]);
        $this->assertSame([], Storage::disk('local')->allFiles('stock-imports'));
    }

    public function test_the_check_command(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'stock');
        file_put_contents($file, $this->invoice()->getContent());
        $this->artisan('stock-photo:check', ['file' => $file])->expectsOutputToContain('Говядина б/к')->expectsOutputToContain('7 lines')->assertSuccessful();
        $this->artisan('stock-photo:check', ['file' => '/nowhere.jpg'])->assertFailed();
        config(['stock.photo.reader' => 'claude', 'ai.api_key' => '']);
        $this->artisan('stock-photo:check', ['file' => $file])->assertFailed();
        unlink($file);
        $this->assertSame(0, StockImport::count());
    }

    public function test_a_switch_without_a_key_is_told_before_production(): void
    {
        $said = function (): bool {
            \Illuminate\Support\Facades\Artisan::call('app:check-production');

            return str_contains(\Illuminate\Support\Facades\Artisan::output(), 'STOCK_PHOTO_ENABLED=1');
        };
        $this->assertFalse($said());
        config(['stock.photo.reader' => 'claude', 'ai.model' => 'x', 'ai.api_key' => null]);
        $this->assertTrue($said());
        config(['stock.photo.enabled' => false]);
        $this->assertFalse($said());
    }

    public function test_ten_uploads_a_minute(): void
    {
        config(['stock.photo.store_per_day' => 1]);
        $id = $this->import();
        for ($i = 0; $i < 9; $i++) {
            $this->send("/{$id}/photos/1", ['photo' => $this->market()])->assertOk();
        }
        $this->assertNull($this->send("/{$id}/photos/1", ['photo' => $this->market()])->assertTooManyRequests()->json('data.reason'));
        $this->look($id)->assertOk();
    }

    public function test_a_long_paper_costs_as_many_queries_as_a_short_one(): void
    {
        $queries = function (int $lines): int {
            $this->mock(StockReader::class)->shouldReceive('read')->andReturn(new PictureAnswer(['readable' => true, 'number' => '', 'date' => '', 'supplier' => '', 'total' => '', 'lines' => array_map(fn (int $i) => [
                'name' => "Tovar {$i}", 'unit' => 'kg', 'count' => ['state' => 'clear', 'printed' => '1'], 'sum' => ['state' => 'clear', 'printed' => '5 000'], 'ingredient_id' => $this->ingredient("Masalliq {$lines} {$i}", 'kg', '5000')->id, 'kept' => 'kg', 'sure' => true,
            ], range(1, $lines))], 450, 500));
            $id = $this->import($this->invoice(500 + $lines));
            $viewer = new \App\Domain\StockPhoto\Viewer($this->owner, true, null);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertCount($lines, app(StockImports::class)->present(StockImport::findOrFail($id), $viewer)['lines']);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->assertSame($queries(2), $queries(40));
    }
}
