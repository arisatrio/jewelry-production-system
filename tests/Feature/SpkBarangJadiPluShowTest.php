<?php

use App\Models\Production;

test('spk show exposes barang jadi plu list', function () {
    $production = Production::factory()->create([
        'plu' => 'PLU-TAB-'.fake()->numerify('######'),
        'is_deleted' => 0,
    ]);

    try {
        $this->get(route('spk.show', $production))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('spk/show')
                ->has('barangJadiPluList')
                ->has('barangJadiPluList.rows')
                ->where('barangJadiPluList.spkNo', (string) $production->spk_no)
                ->where(
                    'barangJadiPluList.rows.0.plu',
                    (string) $production->plu,
                )
                ->where('barangJadiPluList.rows.0.isCurrentSpkPlu', true)
            );
    } finally {
        $production->delete();
    }
});
