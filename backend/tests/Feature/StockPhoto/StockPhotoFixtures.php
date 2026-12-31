<?php

namespace Tests\Feature\StockPhoto;

use App\Domain\StockPhoto\StockPhoto;
use App\Features\Features;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Tests\Feature\Stock\Api\StockApiFixtures;

/** A lifecycle store that enters receipts from photos, with the fake reader and the ingredients of its two papers. */
trait StockPhotoFixtures
{
    use StockApiFixtures;

    /** @var array<string, \App\Models\Ingredient> */
    protected array $goods = [];

    protected function setUpStockPhoto(): void
    {
        $this->setUpLifecycleStore();
        config(['stock.photo.enabled' => true, 'stock.photo.reader' => StockPhoto::READER_FAKE]);
        $this->switchOn($this->store);
        Storage::fake('local');
        foreach (['meat' => ["Go'sht (mol, suyaksiz)", 'kg', '95000'], 'rice' => ['Guruch (lazer)', 'kg', '17500'], 'oil' => ["O'simlik yog'i", 'l', '16800'],
            'onion' => ['Piyoz', 'kg', '3900'], 'carrot' => ['Sabzi', 'kg', '5000'], 'flour' => ['Un (oliy nav)', 'kg', '6100']] as $key => [$name, $unit, $price]) {
            $this->goods[$key] = $this->ingredient($name, $unit, $price);
        }
    }

    protected function switchOn(Store $store): void
    {
        Feature::for($store)->activate(Features::STOCK_PHOTO);
    }

    /** Every size is another picture */
    protected function invoice(int $height = 500): UploadedFile
    {
        return $this->picture(450, $height);
    }

    protected function market(): UploadedFile
    {
        return $this->picture(450, 380);
    }

    protected function picture(int $width, int $height): UploadedFile
    {
        ob_start();
        imagejpeg(imagecreatetruecolor($width, $height));

        return UploadedFile::fake()->createWithContent('qogoz.jpg', (string) ob_get_clean());
    }

    /**
     * @param  array<string, mixed>  $files
     * @param  array<string, string>  $headers
     */
    protected function send(string $uri, array $files, ?User $by = null, array $headers = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->actingAs($by ?? $this->owner, 'sanctum')->post('/api/v1/owner/stock/imports' . $uri, $files, $headers + ['Accept' => 'application/json']);
    }

    /**
     * An import of the photos, read already (the queue is the sync one).
     *
     * @param  array<string, mixed>  $more
     */
    protected function import(UploadedFile|array|null $photos = null, ?User $by = null, array $more = []): int
    {
        $photos = is_array($photos) ? $photos : [$photos ?? $this->invoice()];

        return (int) $this->send('', $more + ['photos' => $photos, 'branch_id' => $this->branch->id], $by)->assertCreated()->json('data.id');
    }

    protected function look(int $id, ?User $by = null): TestResponse
    {
        return $this->stock('GET', "/imports/{$id}", [], $by);
    }

    /** The key of a line: the photo in the place $n now, and the line's place on it */
    protected function key(int $id, int $line = 1, int $n = 1): string
    {
        return \App\Models\StockImportPhoto::query()->where('stock_import_id', $id)->where('n', $n)->whereNull('left_at')->sole()->id . '-' . $line;
    }

    /**
     * What the panel sends when nothing on the list is touched, the warning of a paper booked before being on the screen.
     *
     * @return array{paper: array<string, mixed>, lines: list<array<string, mixed>>, seen_same_as?: string}
     */
    protected function asShown(int $id, ?User $by = null): array
    {
        $import = $this->look($id, $by)->assertOk()->json('data');
        $lines = [];
        foreach ($import['lines'] as $line) {
            if ($line['leave_out'] !== null) {
                continue;
            }
            $lines[] = array_filter([
                'key' => $line['key'], 'ingredient_id' => $line['ingredient']['id'] ?? null, 'new' => $line['new'],
                'quantity' => $line['quantity'], 'unit' => $line['unit'], 'amount' => $line['amount'], 'pack_each' => $line['pack']['each'] ?? null,
            ], fn ($value) => $value !== null);
        }

        return ['paper' => array_diff_key($import['paper'], ['total' => true]), 'lines' => $lines]
            + ($import['same_as'] === null ? [] : ['seen_same_as' => $import['same_as']['uuid']]);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function apply(int $id, array $body, ?User $by = null): TestResponse
    {
        return $this->stock('POST', "/imports/{$id}/apply", $body, $by);
    }
}
