<?php

function gambarBarang($namaBarang) {
    $nama = strtolower(trim((string) $namaBarang));
    $gambar = [
        'crimping tool' => 'crimping-tool.jpg',
        'keyboard usb' => 'keyboard-usb.jpg',
        'laptop praktik' => 'laptop.jpg',
        'mouse usb' => 'mouse-usb.jpg',
        'multimeter digital' => 'multimeter.jpg',
        'proyektor' => 'proyektor.jpg',
        'router mikrotik' => 'router.jpg',
        'solder set' => 'solder-set.jpg',
        'switch 8 port' => 'switch-8-port.jpg',
    ];

    return $gambar[$nama] ?? 'barang-umum.jpg';
}
