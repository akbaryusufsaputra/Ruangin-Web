<?php

/*
 * AHSP (Analisa Harga Satuan Pekerjaan) contract shared with the SketYuk! app.
 * See GET /api/v1/ahsp. Work keys are owned by the app: they name the volumes it
 * measures from the floor plan, so this list only changes together with the app.
 */

return [
    /* work_key => [satuan, arti] */
    'work_keys' => [
        'wall.red_brick' => ['m2', 'Pasangan dinding bata merah 1:4 (½ bata)'],
        'wall.hebel_10' => ['m2', 'Pasangan bata ringan/AAC t=10 cm'],
        'wall.hebel_75' => ['m2', 'Pasangan bata ringan/AAC t=7,5 cm'],
        'wall.batako' => ['m2', 'Pasangan dinding batako'],
        'wall.plaster' => ['m2', 'Plesteran 1:4 tebal 15 mm'],
        'wall.skim' => ['m2', 'Acian'],
        'paint.interior' => ['m2', 'Pengecatan tembok baru interior (plamir, 1 lapis dasar, 2 lapis penutup)'],
        'paint.exterior' => ['m2', 'Pengecatan tembok baru eksterior (weathershield)'],
        'tile.wall' => ['m2', 'Pasang keramik dinding (25×40 / 20×25)'],
        'tile.floor.size30x30' => ['m2', 'Pasang keramik lantai 30×30'],
        'tile.floor.size40x40' => ['m2', 'Pasang keramik lantai 40×40'],
        'tile.floor.size50x50' => ['m2', 'Pasang keramik lantai 50×50'],
        'tile.floor.size30x60' => ['m2', 'Pasang keramik/granit 30×60'],
        'tile.floor.size60x60' => ['m2', 'Pasang granit lantai 60×60'],
        'tile.floor.size80x80' => ['m2', 'Pasang granit lantai 80×80'],
        'tile.floor.size60x120' => ['m2', 'Pasang granit lantai 60×120'],
        'tile.floor.custom' => ['m2', 'Pasang lantai keramik ukuran lain'],
        'ceiling.gypsum' => ['m2', 'Plafon gypsum 9 mm + rangka hollow galvalum'],
        'ceiling.grc' => ['m2', 'Plafon GRC 4 mm + rangka hollow galvalum'],
        'ceiling.pvc' => ['m2', 'Plafon PVC + rangka hollow'],
        'ceiling.paint' => ['m2', 'Pengecatan plafon'],
        'roof.frame' => ['m2', 'Rangka atap baja ringan (luas bidang atap)'],
        'roof.cover.spandek' => ['m2', 'Penutup atap spandek'],
        'roof.cover.alderon' => ['m2', 'Penutup atap uPVC'],
        'roof.cover.polycarbonate' => ['m2', 'Penutup polycarbonate'],
        'roof.cover.gentengMetal' => ['m2', 'Penutup genteng metal'],
        'roof.cover.gentengKeramik' => ['m2', 'Penutup genteng keramik'],
        'roof.cover.gentengBeton' => ['m2', 'Penutup genteng beton'],
        'concrete.k225' => ['m3', "Beton mutu f'c 19,3 MPa (K-225)"],
        'concrete.formwork' => ['m2', 'Bekisting (multiplek 9 mm)'],
        'concrete.rebar' => ['kg', 'Pembesian besi polos/ulir'],
    ],

    /* Component kind => label. CSV import also accepts the Indonesian aliases. */
    'component_kinds' => [
        'material' => 'Bahan',
        'labor' => 'Upah / Tenaga',
        'equipment' => 'Alat',
    ],

    'kind_aliases' => [
        'bahan' => 'material',
        'material' => 'material',
        'upah' => 'labor',
        'tenaga' => 'labor',
        'labor' => 'labor',
        'alat' => 'equipment',
        'peralatan' => 'equipment',
        'equipment' => 'equipment',
    ],
];
