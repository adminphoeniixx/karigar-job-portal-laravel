<?php

use App\Support\IndiaAreas;

/**
 * areas:localities adds OpenStreetMap mohallas and villages to a city's
 * areas, taking the nearest post office's district and PIN code. The test
 * writes Goa's real localities file, so it keeps and restores it.
 */
function forgetAreaCache(): void
{
    (new ReflectionProperty(IndiaAreas::class, 'states'))->setValue(null, []);
}

beforeEach(function () {
    $this->goa = IndiaAreas::localitiesPath('Goa');
    $this->kept = is_file($this->goa) ? file_get_contents($this->goa) : null;
    forgetAreaCache();
});

afterEach(function () {
    $this->kept === null ? @unlink($this->goa) : file_put_contents($this->goa, $this->kept);
    forgetAreaCache();
});

test('osm localities join the nearest post office and show up in the city', function () {
    // A post office of Panaji (the real localities file is already merged in).
    $offices = collect(json_decode(gzdecode(file_get_contents(IndiaAreas::path('Goa'))), true))->pluck(0)->map(fn ($n) => mb_strtolower($n))->flip();
    $panaji = collect(IndiaAreas::for('Goa', 'Panaji'))->first(fn ($a) => $a['latitude'] !== null && $offices->has(mb_strtolower($a['name'])));
    expect($panaji)->not->toBeNull();

    $tsv = tempnam(sys_get_temp_dir(), 'osm');
    file_put_contents($tsv, implode("\n", [
        "Test Mohalla Xyz\tneighbourhood\t".($panaji['latitude'] + 0.002)."\t".($panaji['longitude'] + 0.002),
        // A post office of the same name in that district is not repeated.
        "{$panaji['name']}\tsuburb\t{$panaji['latitude']}\t{$panaji['longitude']}",
        // Out at sea, far from every office.
        "Lost Village\tvillage\t15.0\t70.0",
    ]));

    $this->artisan('areas:localities', ['tsv' => $tsv])->assertSuccessful();
    unlink($tsv);
    forgetAreaCache();

    $rows = json_decode(gzdecode(file_get_contents($this->goa)), true);
    expect($rows)->toHaveCount(1)
        ->and($rows[0][0])->toBe('Test Mohalla Xyz');

    $area = collect(IndiaAreas::for('Goa', 'Panaji'))->firstWhere('name', 'Test Mohalla Xyz');
    expect($area)->not->toBeNull()
        ->and($area['pincode'])->toMatch('/^\d{6}$/')
        ->and(IndiaAreas::find('test mohalla xyz', 'Panaji', 'Goa'))->not->toBeNull();
});
