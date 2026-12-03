<?php

/*
|--------------------------------------------------------------------------
| Data Laporan Akhir SIM-LJI
|--------------------------------------------------------------------------
| Diperbarui manual setiap ada perubahan status pekerjaan/pengujian.
| Jangan menulis "lulus" sebelum pengujian benar-benar dijalankan.
|
*/

return [
    'updated_at' => '2026-12-02',
    'teams' => [
        [
            'name' => 'Tim 1 — HR, Penggajian & Laporan Karyawan',
            'owner' => 'Tim 1',
            'status' => 'Belum selesai',
            'done' => [
                'Modul karyawan, absensi, aktivitas, dan penggajian dasar sudah tersedia.',
                'Perhitungan gaji bersih otomatis dari pokok + tunjangan − potongan.',
                'Pencegahan payroll ganda per karyawan/periode.',
            ],
            'pending' => [
                'Rincian tunjangan/insentif per baris beserta alasan.',
                'Persetujuan slip gaji oleh Direktur dan status Menunggu Persetujuan.',
                'Laporan kunjungan dengan banyak foto, koordinat GPS, dan peninjauan atasan.',
            ],
            'tests' => 'Belum ada pengujian khusus Tim 1 di repositori ini.',
        ],
        [
            'name' => 'Tim 2 — Mitra, Klien & Penagihan',
            'owner' => 'Tim 2',
            'status' => 'Belum selesai',
            'done' => [
                'Modul klien, pesanan, kontrak, dan invoice dasar sudah tersedia.',
                'Nomor pesanan/kontrak/invoice dapat dibuat otomatis oleh sistem modul.',
            ],
            'pending' => [
                'Kode klien otomatis yang aman dari duplikasi.',
                'Pesanan multi-item, durasi pengerjaan, status progres, banyak lampiran.',
                'Transaksi pembayaran invoice (DP/cicilan/pelunasan) dan menu piutang.',
                'Menu Mitra Kerja Sama beserta dokumen perjanjian dan riwayat kerja sama.',
            ],
            'tests' => 'Belum ada pengujian khusus Tim 2 di repositori ini.',
        ],
        [
            'name' => 'Tim 3 — Pengeluaran, Keuangan & Utang',
            'owner' => 'Tim 3',
            'status' => 'Selesai',
            'done' => [
                'Kategori pengeluaran yang dapat dikelola.',
                'Pengeluaran dengan penanggung jawab, penerima, metode, status kewajiban, dan bukti privat.',
                'Utang uang dan utang barang dengan nomor otomatis, cicilan terpisah, dan sisa kewajiban.',
                'Pembatalan transaksi dibayar dengan alasan dan audit trail tanpa menghapus riwayat.',
                'Integrasi ke katalog otorisasi Tim 4 untuk menu dan aksi Bayar/Cicil/Batalkan.',
            ],
            'pending' => [
                'Status Jatuh Tempo belum diperbarui otomatis oleh scheduler.',
                'Satu bukti per pembayaran utang (belum banyak file).',
            ],
            'tests' => '11 pengujian Tim 3 pada tests/Feature/Team3FinanceTest.php.',
        ],
        [
            'name' => 'Tim 4 — Rancangan Sistem, Laporan & QA',
            'owner' => 'Tim 4',
            'status' => 'Selesai (modul Tim 4)',
            'done' => [
                'Manajemen Otorisasi per akun dengan katalog menu dan tindakan terpusat.',
                'Pemeriksaan backend melalui middleware menu.access dan pemeriksaan aksi pada controller.',
                'Penyembunyian menu sidebar mengikuti hak akses akun.',
                'Audit trail perubahan hak akses (sebelum, sesudah, penambah, penghapus).',
                'Menu Rancangan Sistem yang membaca modul, skema, route, dan status aktual.',
                'Pusat Laporan Terpadu dengan filter periode dan ekspor CSV.',
                'Laporan Akhir dan dokumentasi integrasi/QA lintas tim.',
                'Integrasi Tim 3: menu, aksi bayar utang, dan pembatalan pengeluaran terdaftar di katalog otorisasi.',
            ],
            'pending' => [
                'QA end-to-end penuh menunggu modul Tim 1 dan Tim 2 selesai.',
                'Ekspor PDF/Excel belum dibuat; saat ini CSV.',
                'Menu Mitra Kerja Sama otomatis terdaftar setelah Tim 2 menambahkan config/simlji.php.',
            ],
            'tests' => 'Lihat bagian Hasil QA di bawah.',
        ],
    ],
    'qa' => [
        [
            'scope' => 'Baseline seluruh proyek sebelum perubahan Tim 4',
            'command' => 'php artisan test',
            'result' => '62 passed, 410 assertions',
            'status' => 'Lulus',
            'date' => '2026-12-02',
        ],
        [
            'scope' => 'Tim 4 — otorisasi, laporan, rancangan sistem, integrasi Tim 3',
            'command' => 'php artisan test --filter=Team4',
            'result' => '9 passed, 46 assertions (Team4AuthorizationTest)',
            'status' => 'Lulus',
            'date' => '2026-12-02',
        ],
        [
            'scope' => 'Regresi seluruh proyek setelah integrasi Tim 3 + Tim 4',
            'command' => 'php artisan test',
            'result' => '71 passed, 456 assertions',
            'status' => 'Lulus',
            'date' => '2026-12-02',
        ],
    ],
    'risks' => [
        'Hak akses per akun tidak menghapus aturan peran bisnis. Contoh: akun yang diberi menu Gaji tetap tidak dapat menyetujui slip gaji bila bukan checker payroll.',
        'Hak akses tidak dapat diubah pada akun sendiri untuk mencegah eskalasi mandiri.',
        'Perubahan peran akun mengembalikan hak menu ke default peran baru; penyesuaian khusus perlu dicentang ulang oleh Admin.',
        'Cache hak akses dibersihkan setiap penyimpanan, sehingga perubahan berlaku pada permintaan berikutnya.',
        'Laporan penerimaan dan piutang masih memakai status invoice karena tabel transaksi pembayaran invoice belum dibuat Tim 2. Angka DP/cicilan belum dapat dirinci.',
        'Laporan Mitra Kerja Sama masih kosong sampai modul Tim 2 tersedia.',
        'Menu Rancangan Sistem adalah dokumentasi hidup; wajib diperbarui saat implementasi berubah.',
        'Status Jatuh Tempo utang masih manual (risiko yang diwariskan Tim 3).',
    ],
    'integration' => [
        'Kontrak kunci modul: tabel, field, status, dan peran dibaca dari config/simlji.php serta config/otorisasi.php.',
        'Setiap modul baru cukup menambahkan definisi di config/simlji.php; menu otomatis masuk katalog otorisasi.',
        'Aksi penting didaftarkan di config/otorisasi.php (label dan peran default) lalu diperiksa melalui MenuAccess::allowsAction.',
        'Route baru wajib memakai middleware menu.access (menu) dan pemeriksaan aksi pada controller (tindakan).',
        'Audit perubahan hak akses disimpan pada audit_logs dengan modul authorization.',
    ],
];