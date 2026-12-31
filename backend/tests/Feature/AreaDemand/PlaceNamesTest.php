<?php

namespace Tests\Feature\AreaDemand;

use App\Domain\AreaDemand\PlaceNames;
use App\Models\District;
use App\Models\Region;
use Database\Seeders\LocationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The geocoder often names a district in Russian or by its office. Both matchers (this one and the Mini App's
 * placeNames.ts) run the table in tests/Fixtures/place_name_cases.json.
 */
class PlaceNamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_shared_table_of_cases(): void
    {
        $table = json_decode((string) file_get_contents(base_path('tests/Fixtures/place_name_cases.json')), true, flags: JSON_THROW_ON_ERROR);

        $regions = [];
        foreach ($table['regions'] as $row) {
            $regions[$row['name']] = Region::create(['name_uz' => $row['name'], 'name_ru' => $row['name_ru']]);
        }
        foreach ($table['districts'] as $row) {
            District::create(['region_id' => $regions[$row['region']]->id, 'name_uz' => $row['name'], 'name_ru' => $row['name_ru']]);
        }

        $actual = array_map(function (array $case) {
            $found = PlaceNames::canonical($case[1], $case[0]);

            return [$case[0], $case[1], $found['region'], $found['district']];
        }, $table['cases']);

        $this->assertSame($table['cases'], $actual);
    }

    public function test_the_seeder_and_the_migration_give_russian_names_to_reference_rows(): void
    {
        $this->seed(LocationSeeder::class);

        $this->assertSame('Асакинский район', District::where('name_uz', 'Asaka tumani')->value('name_ru'));
        $this->assertSame('Андижанская область', Region::where('name_uz', 'Andijon viloyati')->value('name_ru'));
        $this->assertNull(District::where('name_uz', 'Do\'stlik shahri')->value('name_ru'));
        // Only that one district has no confirmed Russian name
        $this->assertSame(['Do\'stlik shahri'], District::whereNull('name_ru')->pluck('name_uz')->all());
        $this->assertSame(0, Region::whereNull('name_ru')->count());

        // Rows of a live database: filled where empty, never over a name already there or a row renamed by an admin
        District::where('name_uz', 'Asaka tumani')->update(['name_ru' => null]);
        District::where('name_uz', 'Baliqchi tumani')->update(['name_ru' => 'Своё название']);
        District::where('name_uz', 'Marhamat tumani')->update(['name_uz' => 'Yangi Marhamat tumani', 'name_ru' => null]);
        Region::where('name_uz', 'Andijon viloyati')->update(['name_ru' => null]);

        (require database_path('migrations/2027_01_08_100100_fill_russian_reference_names.php'))->up();

        $this->assertSame('Асакинский район', District::where('name_uz', 'Asaka tumani')->value('name_ru'));
        $this->assertSame('Своё название', District::where('name_uz', 'Baliqchi tumani')->value('name_ru'));
        $this->assertNull(District::where('name_uz', 'Yangi Marhamat tumani')->value('name_ru'));
        $this->assertSame('Андижанская область', Region::where('name_uz', 'Andijon viloyati')->value('name_ru'));
    }

    #[DataProvider('addressTexts')]
    public function test_an_address_text_names_its_region_and_district_in_uzbek(string $text, string $expected): void
    {
        $this->seed(LocationSeeder::class);

        $this->assertSame([$expected], PlaceNames::inUzbek([$text]));
    }

    /** @return array<string, array{string, string}> */
    public static function addressTexts(): array
    {
        return [
            'district and region' => ['Amir Temur, Асакинский район, Андижанская область', 'Amir Temur, Asaka tumani, Andijon viloyati'],
            'a city is as bare as it was' => ['улица Навои, Андижан, Андижанская область', 'улица Навои, Andijon, Andijon viloyati'],
            'a city with its kind' => ['город Андижан, Андижанская область', 'Andijon shahri, Andijon viloyati'],
            'a city in its district' => ['Асака, Асакинский район, Андижанская область', 'Asaka, Asaka tumani, Andijon viloyati'],
            'Tashkent has no region' => ['Чиланзарский район, Ташкент', 'Chilonzor tumani, Toshkent'],
            'Karakalpakstan' => ['Нукус, Республика Каракалпакстан', 'Nukus, Qoraqalpog‘iston Respublikasi'],
            'Uzbek in Cyrillic' => ['Асака тумани, Андижон вилояти', 'Asaka tumani, Andijon viloyati'],
            'a street or a cafe with the name of a city' => ['Андижан, улица Навои, Асака, Andijon viloyati', 'Андижан, улица Навои, Asaka, Andijon viloyati'],
            'a mahalla named like a city of another region' => ['Ширин, Асакинский район, Андижанская область', 'Ширин, Asaka tumani, Andijon viloyati'],
            'a cafe named like the capital' => ['Ташкент, Andijon viloyati', 'Ташкент, Andijon viloyati'],
            'an office is a building' => ['Асака тумани ҳокимияти, Asaka tumani', 'Асака тумани ҳокимияти, Asaka tumani'],
            'a district the list does not have' => ['Неизвестный район, Andijon viloyati', 'Неизвестный район, Andijon viloyati'],
            'nothing Russian' => ['Bobur ko‘chasi,Asaka Tumani', 'Bobur ko‘chasi,Asaka Tumani'],
        ];
    }
}
