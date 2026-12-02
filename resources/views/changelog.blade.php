@extends('layouts.app')

@section('title', 'Changelog SIFOBI')

@section('content')
<x-sf.page-header title="Changelog" subtitle="Riwayat pembaruan sistem SIFOBI"
    back="{{ route('dashboard') }}" />

<div class="px-4 py-5 pb-28 lg:px-6 lg:py-6 max-w-3xl mx-auto w-full space-y-6">
    {{-- v2.75 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.75 &mdash; 2 Desember 2026</h3>
                <span class="badge-info text-xs">Terbaru</span>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Isi Massal Spoil versi bulanan</strong> -- template Excel 1 outlet + 1 departemen + 1 bulan, kolom tanggal 1 sampai akhir bulan (QTY, ALASAN, KET per tanggal). Isinya bahan baku departemen itu per kategori, lalu <strong>menu</strong> brand outlet di bagian bawah. Outlet, departemen &amp; bulan tertulis di dalam file, jadi saat diupload langsung masuk ke tempatnya sendiri</li>
                    <li><strong>Tidak dobel</strong> -- upload ulang file yang sama hanya memperbarui angka yang berubah dan menambah yang baru; angka yang sama dilewati. Mengosongkan sel tidak menghapus data. Template yang didownload sudah berisi spoil yang tercatat bulan itu</li>
                    <li><strong>Upload banyak file sekaligus</strong> -- pilih beberapa file (outlet/departemen berbeda), klik Cek File untuk melihat jumlah Baru/Diubah/Sama per file, lalu Simpan</li>
                    <li><strong>Download per brand (ZIP)</strong> -- role atas bisa download semua outlet dalam 1 brand sekaligus, 1 file per outlet &amp; departemen</li>
                    <li>Hasil upload staff berstatus Menunggu Approve (approver menerima 1 notifikasi ringkasan); hasil upload role atas langsung Disetujui</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Peningkatan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Import Opname Bulanan</strong> -- nama outlet, departemen &amp; bulan sekarang tertulis di template dan nama file. Kalau saat upload memilih outlet/departemen/bulan yang berbeda dari file, file ditolak supaya data tidak masuk ke outlet yang salah</li>
                    <li>Tombol <strong>Import</strong> dan <strong>Import Bulanan</strong> di halaman Spoil &amp; Waste disembunyikan -- digantikan Isi Massal (Excel)</li>
                    <li>Halaman Isi Massal Spoil tidak lagi melompat ke "Pilih Outlet Aktif" -- outlet &amp; departemen dipilih langsung di halaman</li>
                </ul>
            </div>
        </div>
    </x-sf.card>


    {{-- v2.74 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.74 &mdash; 28 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Peningkatan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Import Opname Bulanan: kolom BAL dipecah jadi BAL UTUH dan BAL ECER</strong> -- supaya tim tidak lagi salah memasukkan angka ecer ke kolom utuh (atau sebaliknya). Di template ada kolom baru "Satuan Utuh" dan "Satuan Ecer" yang menuliskan nama satuannya per item, mis. 3 pack + 250 gr ditulis BAL UTUH 3 dan BAL ECER 250. Item yang tidak punya satuan utuh ditandai "-", cukup isi BAL ECER. Kalau salah satu diisi, kolom lainnya dianggap 0; kalau keduanya kosong, tanggal itu dianggap belum dihitung. Silakan download template baru; file template lama masih tetap bisa diupload</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.73 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.73 &mdash; 28 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Bug</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Catat Spoil berputar terus ke halaman "Pilih Outlet Aktif"</strong> -- akun role atas dengan beberapa outlet dan tanpa departemen tidak pernah bisa sampai ke form Catat: setiap kali memilih outlet, kembali ke daftar, lalu menekan Catat lagi dilempar ke pemilih outlet lagi. Sudah diperbaiki; hal yang sama juga terjadi di Isi Massal dan sudah ikut diperbaiki. Setelah memilih outlet dari tombol Catat/Isi Massal, sekarang langsung masuk ke formnya</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Peningkatan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Role atas bisa mencatat spoil untuk departemen mana pun</strong> -- akun dengan izin "Lihat Spoil Semua Outlet &amp; Dept." memilih Departemen di form Catat Spoil dan Isi Massal, untuk membantu memasukkan data yang dikirim departemen outlet. Outlet tetap terbatas pada outlet yang ditugaskan ke akunnya; saran item mengikuti departemen yang dipilih. Staff biasa tetap terkunci ke departemennya sendiri, dan akun staff tanpa departemen kini mendapat pesan yang jelas, bukan berputar-putar</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.72 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.72 &mdash; 20 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Peningkatan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Halaman Menu &amp; Resep ditata ulang supaya mudah dicari</strong> -- kotak pencarian nama/kode menu, filter Status Resep (sudah disetujui / menunggu persetujuan / draft / belum ada), filter menu Aktif/Nonaktif, filter Brand (kalau lebih dari 1 brand), dan tombol cepat per kategori lengkap dengan jumlah menunya. Daftar kini berbentuk tabel berisi Kode, Kategori, Harga Jual, HPP (dari resep yang disetujui), Food Cost %, dan status resep; bisa diurutkan per nama/kode/harga. Menu nonaktif disembunyikan secara bawaan</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.71 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.71 &mdash; 20 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Bug</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Pilihan Bulan di Import Opname/Spoil Bulanan kadang muncul kadang tidak</strong> -- pemilih bulan bawaan browser hanya didukung Chrome/Edge; di Firefox dan Safari jadi kotak teks biasa yang harus diketik manual. Sekarang diganti 2 dropdown (Bulan &amp; Tahun) yang tampil sama di semua browser</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.70 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.70 &mdash; 20 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Peningkatan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Import Spoil Bulanan: alasan &amp; keterangan bisa berbeda per tanggal</strong> -- template baru: setiap tanggal punya 3 kolom QTY | ALASAN | KET. ALASAN dipilih dari dropdown (kosong = pakai "Kategori Alasan (default)" di kolom D), KET diisi bebas seperti tulisan di form kertas (Gosong, Cair, Penyet, ...) dan tersimpan sebagai keterangan spoil. Halaman preview ikut menampilkan alasan &amp; keterangan per sel. File dengan format lama tetap bisa diupload. Download template baru untuk memakai format ini</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.69 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.69 &mdash; 20 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Halaman Spoil &amp; Waste: filter Outlet &amp; Departemen untuk role di atas PIC</strong> -- Super Admin, Admin, General Finance, Manager Area, dan role Asisten Super Admin sekarang bisa melihat spoil semua outlet (yang boleh diakses akunnya) &amp; semua departemen, lalu menyaringnya per outlet/departemen. Kolom Outlet ikut ditampilkan di daftar. Hak ini bisa diberikan ke role lain lewat Settings &gt; Role, centang "Lihat Spoil Semua Outlet &amp; Dept.". Hak approve/tolak/hapus TIDAK berubah</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.68 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.68 &mdash; 20 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Spoil &amp; Waste sekarang bisa mencatat MENU, bukan cuma bahan baku</strong> -- di form Catat Spoil, saat mengetik nama, saran yang muncul mencakup bahan baku DAN menu (diberi label "Bahan Baku" / "Menu"). Menu yang muncul hanya menu milik brand outlet tersebut. Jumlah spoil menu dicatat per porsi. Menu tetap tersimpan terpisah dari master bahan baku, jadi tidak ikut muncul di Opname, PO, maupun Kartu Stok</li>
                    <li><strong>Import Master Menu dari Excel</strong> -- tombol "Import Excel" baru di halaman Menu &amp; Resep. File export "Master Menu" dari POS bisa langsung diupload apa adanya; menu dengan kode yang sama akan diperbarui (tidak dobel), kategori menu dibuat otomatis, dan kode yang dipakai 2 menu berbeda dilaporkan, bukan diam-diam ditimpa</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Bug</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Laporan &amp; export Spoil sekarang ikut menampilkan spoil menu</strong> -- sebelumnya laporan hanya mengambil baris yang punya bahan baku, sehingga catatan spoil menu akan hilang dari laporan dan totalnya</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.67 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.67 &mdash; 19 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Bug</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Menu "Opname per Outlet" &amp; "Spoil &amp; Waste per Outlet" tidak muncul di sidebar Laporan</strong> -- kedua laporan ini (format identik form kertas fisik) sebenarnya sudah ada &amp; aktif, tapi link-nya cuma ditaruh di halaman grid /laporan, sementara menu sidebar "Laporan" punya daftar link sendiri yang lupa diupdate. Sudah ditambahkan ke sidebar, sejajar dengan Kartu Stok/Mutasi/Spoil/Penerimaan</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.66 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.66 &mdash; 19 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perubahan Kebijakan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Approve Spoil &amp; Waste sekarang tidak lagi menolak karena stok 0/belum tercatat</strong> -- sebelumnya approve ditolak kalau saldo outlet belum pernah di-Opname atau kurang dari qty yang di-spoil ("stok tidak cukup"). Sesuai arahan terbaru: semua spoil wajib bisa tercatat dulu, pengurangan stoknya dihitung belakangan setelah Opname menyusul -- approve sekarang SELALU berhasil dan untuk sementara TIDAK memotong stok sistem sama sekali (stok tetap dikoreksi lewat Opname seperti biasa)</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.65 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.65 &mdash; 19 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Peningkatan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Export Excel Kartu Stok Ringkasan sekarang rincian per tanggal</strong> -- sebelumnya file Excel-nya cuma menampilkan total 1 angka untuk seluruh rentang tanggal (beda dari tampilan layarnya yang sudah per hari). Sekarang export-nya sama persis dengan layar: kolom IN/OUT/SPOIL/BAL untuk setiap tanggal dalam rentang yang difilter, plus Saldo Awal &amp; Saldo Akhir</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.64 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.64 &mdash; 19 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Penerimaan Barang: "Isi dari Foto" -- baca otomatis item dari foto surat jalan (Beta)</strong> -- tombol baru di sebelah "Foto Surat Jalan/SJ" yang membaca foto dokumen pengiriman dan mengisi baris item (nama/qty/satuan) secara otomatis sebagai SARAN yang bisa dikoreksi, bukan langsung tersimpan. Baris yang item-nya tidak bisa dikenali tetap ditampilkan (ditandai "Dibaca otomatis, cek ulang") supaya tidak ada info yang hilang. Akurasi bergantung kualitas foto &amp; belum 100% -- ini memang disengaja sebagai alat bantu percepatan input, bukan pengganti pengecekan manual</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.63 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.63 &mdash; 19 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Bug</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Penerimaan Barang: scan QR Surat Jalan Wipro tidak terbaca</strong> -- dokumen "Detail Order" yang dicetak Wipro sekarang menyertakan QR sendiri, tapi SIFOBI belum bisa mencocokkannya ke PO manapun sehingga scan selalu gagal "barcode tidak ditemukan". Sudah diperbaiki -- scan QR dari dokumen Wipro sekarang otomatis memilih PO &amp; pengiriman yang sesuai, sama seperti scan QR Box SIFOBI sendiri. Catatan: PO yang sudah dikirim Wipro SEBELUM pembaruan ini perlu dipilih manual lewat dropdown, hanya PO baru yang otomatis bisa discan</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.62 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.62 &mdash; 18 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Bug</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Import Opname Bulanan: gagal total kalau 1 item punya saldo stok negatif</strong> -- kalau 1 item di suatu departemen pernah ke-oversold (stok tercatat negatif sebelum sempat direkonsiliasi, state yang sebenarnya sah), sistem gagal membuat sesi opname untuk SELURUH item di departemen itu dengan pesan "Decimal value is invalid", bukan cuma item yang bersangkutan. Sudah diperbaiki -- saldo negatif sekarang ditangani dengan benar, tidak lagi menggagalkan proses</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.61 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.61 &mdash; 18 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Bug</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Data PO yang dikirim ke Wipro: catatan kosong sekarang dikirim sebagai teks kosong, bukan "null"</strong> -- kalau PO dibuat tanpa catatan, sistem Wipro tidak bisa menampilkan field tersebut di dokumen cetak karena menerima nilai kosong (null), bukan teks kosong (""). Sudah diperbaiki untuk catatan PO maupun catatan per-item</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.60 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.60 &mdash; 18 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Diagnostik</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Import Opname Bulanan: pesan error "Decimal value is invalid" sekarang menyebutkan item yang bermasalah</strong> -- sebelumnya kalau 1 item punya data rusak (mis. harga/rasio satuan di database tidak valid), SELURUH tanggal yang diproses gagal dengan pesan generik tanpa petunjuk item mana penyebabnya. Sekarang pesan error menyertakan SKU &amp; nama item yang gagal, supaya lebih cepat ditelusuri</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.59 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.59 &mdash; 16 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Bug</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Tombol hapus tidak merespons saat diklik</strong> -- di daftar Opname, Spoil &amp; Waste, dan Satuan (Units), tombol hapus sempat tidak berfungsi karena kesalahan teknis saat tampilan dirender (bukan masalah hak akses). Sudah diperbaiki, tombol hapus sekarang berfungsi normal di ketiga halaman tersebut</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.58 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.58 &mdash; 16 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Opname: hapus 1 sesi &amp; hapus massal</strong> -- sesi apa pun (Draft/Submitted/Processed) bisa dihapus permanen dari daftar Opname. Kalau sesinya sudah Processed, stok yang sempat disesuaikan dikembalikan dulu lewat VOID_REVERSAL sebelum sesinya dihapus</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Desain</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Checkbox "pilih" di daftar Opname &amp; Spoil/Waste disatukan jadi 1 kolom saja (sebelumnya ada 2 kolom checkbox terpisah untuk approve vs hapus) -- sekarang tinggal centang baris lalu pilih tombol aksi yang muncul (Submit/Approve/Hapus), lebih rapi dan tidak membingungkan</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.57 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.57 &mdash; 16 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Import Opname Bulanan: kolom IN/OUT/SPOIL per tanggal</strong> -- template sekarang punya 4 sub-kolom per tanggal (IN/OUT/SPOIL/BAL), persis form kertas harian yang dipakai outlet. Hanya BAL yang menentukan stok sistem (sama seperti sebelumnya); IN/OUT/SPOIL murni dicatat sebagai arsip laporan outlet dan bisa dikoreksi kapan pun lewat download-ulang-template (otomatis terisi dari data yang sudah ada) &rarr; ubah &rarr; upload lagi -- termasuk untuk tanggal yang BAL-nya sudah final (Processed)</li>
                    <li>Halaman detail sesi Opname menampilkan "Laporan Outlet: IN/OUT/SPOIL" sebagai info tambahan (read-only) kalau datanya ada</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Catatan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Makna "OUT" bisa beda tergantung konteks outlet (keluar dari gudang vs terpakai di area) -- sengaja TIDAK dibuat jadi pergerakan stok otomatis, supaya tidak bentrok dengan modul Transfer Stok/Penerimaan Barang yang sudah ada sendiri-sendiri</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.56 --}}
    <x-sf.card>
        <x-slot:header>
            <h3 class="font-heading font-bold text-gray-900">v2.56 &mdash; 16 November 2026</h3>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Spoil & Waste: hapus 1 record & hapus massal</strong> -- tombol hapus per baris (mobile & desktop) plus pilih banyak baris sekaligus untuk dihapus bersamaan. Record yang sudah Approved otomatis dikembalikan dulu saldo stoknya (VOID_REVERSAL) sebelum benar-benar dihapus, supaya stok tidak ikut salah</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.55 --}}
    <x-sf.card>
        <x-slot:header>
            <h3 class="font-heading font-bold text-gray-900">v2.55 &mdash; 16 November 2026</h3>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Template Opname & Spoil "Isi Massal" sekarang persis form kertas fisik</strong> -- kategori ditampilkan sebagai baris pemisah (bukan kolom), kolom GUDANG (saldo gudang) & SET OF (rasio konversi satuan) ditambahkan, Total & TOTAL Per Satuan berupa rumus Excel asli (otomatis terhitung ulang kalau angkanya diubah)</li>
                    <li><strong>Spoil & Waste: fitur baru "Isi Massal lewat Excel"</strong> -- padanan Opname, item sesuai outlet+departemen sudah terisi di template, staf tinggal isi TGL/STOK/Kategori Alasan dari lembar hitung fisik. Setiap baris yang berhasil tetap berstatus Pending (butuh approval manual, bukan otomatis disetujui)</li>
                    <li><strong>Laporan Opname & Spoil per Outlet</strong> (menu Laporan) -- download 1 file Excel per outlet, 1 sheet per departemen, pakai data yang sudah diinput di sistem, format identik form kertas lengkap dengan rumus</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Template "Import Bulanan" (Opname & Spoil) ikut dapat kategori sebagai baris pemisah, selaras dengan template Isi Massal</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Catatan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Kolom GUDANG Balance di Laporan Opname per Outlet menampilkan saldo gudang SAAT laporan di-download, bukan saldo historis persis tanggal laporan (belum ada mekanisme snapshot ledger "as of tanggal")</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.54 --}}
    <x-sf.card>
        <x-slot:header>
            <h3 class="font-heading font-bold text-gray-900">v2.54 &mdash; 13 November 2026</h3>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Dashboard: perbandingan periode & tren 7 hari</strong> -- kartu Open Stock/Spoil/Omzet POS sekarang menampilkan perbandingan hari ini vs kemarin (warna hijau/merah sesuai arti baik/buruknya), plus grafik tren sederhana 7 hari terakhir untuk aktivitas mutasi stok & omzet POS</li>
                    <li><strong>Opname: isi massal 1 sesi lewat template Excel</strong> -- halaman detail sesi Opname sekarang punya opsi download template berisi semua item sesi itu, isi angka hasil hitung fisik, lalu upload kembali -- alternatif cepat dari input manual satu-satu</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.53 --}}
    <x-sf.card>
        <x-slot:header>
            <h3 class="font-heading font-bold text-gray-900">v2.53 &mdash; 12 November 2026</h3>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Tampilan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Redesign tampilan gaya Spark Admin</strong> -- palet warna hijau tua/lime, tombol & badge jadi bentuk pil, topbar baru di desktop (pencarian menu, tombol "+ Buat" cepat, notifikasi, profil), halaman login dirapikan</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.52 --}}
    <x-sf.card>
        <x-slot:header>
            <h3 class="font-heading font-bold text-gray-900">v2.52 &mdash; 3 November 2026</h3>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Laporan Kartu Stok -- format grid per tanggal</strong> -- tabel Kartu Stok Ringkasan sekarang menampilkan rincian IN/OUT/SPOIL/BAL untuk SETIAP tanggal dalam rentang yang dipilih (bukan cuma total untuk seluruh rentang), mirip tampilan Rekap Mingguan. Kolom Item &amp; Saldo Awal tetap menempel saat digeser ke samping</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Catatan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Export Excel Kartu Stok untuk sementara masih format ringkasan lama (belum rincian harian) -- menyusul kalau dibutuhkan</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.51 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.51 &mdash; 3 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Penting</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Tanggal pencatatan stok Penerimaan Barang &amp; Spoil &amp; Waste</strong> -- sebelumnya kalau input tanggal mundur (misal input dokumen bulan lalu), sistem selalu mencatat ke ledger stok sebagai tanggal hari ini, bukan tanggal yang diisi di form. Sekarang sudah dicatat sesuai tanggal yang benar-benar diinput, jadi Laporan Mutasi &amp; Kartu Stok menampilkan data historis dengan akurat</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.50 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.50 &mdash; 3 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Katalog browse OCIA di form Buat PO</strong> -- tab "OCIA / Roastery" kini menampilkan grid produk lengkap dengan tombol tambah cepat dan info konversi satuan, persis seperti tampilan Central Kitchen (Wipro), jadi tidak perlu ketik manual</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Tampilan <strong>Laporan Spoil &amp; Waste</strong> dirapikan -- kolom Alasan kini pakai badge warna, kolom Foto &amp; Duplikat digabung jadi satu badge yang lebih ringkas</li>
                    <li>Tutorial aplikasi diperbarui: menambahkan panduan <strong>Data Item OCIA</strong> dan langkah <strong>Catat Pengiriman</strong> untuk PO Drygood</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.49 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.49 &mdash; 3 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Purchase Order tipe Drygood / Purchasing</strong> -- untuk pembelian Internal MKO maupun ke Supplier Luar, lengkap dengan pilihan Supplier opsional saat membuat PO</li>
                    <li><strong>Catat Pengiriman manual</strong> untuk PO Drygood -- setelah PO terkirim ke vendor, bisa dicatat nomor DO/invoice per box, lalu <strong>QR Box</strong> otomatis bisa ditampilkan dan di-scan saat Penerimaan Barang untuk auto-isi seluruh daftar item, persis seperti yang sudah berjalan untuk Wipro</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Payload QR Box (dipakai saat scan Penerimaan Barang) diperbaiki dari bug double-escaping yang berpotensi membuat hasil scan tidak valid</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.48 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.48 &mdash; 2 November 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Akses Multi-Outlet per User, lengkap di semua modul</strong> -- lanjutan dari Purchase Order/Opname/Penerimaan Barang: Laporan &amp; Dashboard (lihat gabungan data semua outlet Anda), Open Stock, Stock Balance (Stok Gudang), Stock Transfer, Spoil &amp; Waste (wajib pilih 1 outlet aktif dulu, bisa diganti kapan saja), dan POS (shift/order/layout) kini semuanya mendukung 1 akun dengan banyak outlet. Akun dengan 1 outlet tidak ada perubahan tampilan sama sekali</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.47 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.47 &mdash; 31 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Menu <strong>Master Data &rarr; Data Item OCIA</strong> baru -- item hasil sync katalog OCIA kini punya halamannya sendiri (list/grid, edit foto &amp; keterangan, aktifkan untuk Opname per departemen), persis seperti Data Item Wipro. Item OCIA tidak lagi tercampur di daftar Item umum</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.46 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.46 &mdash; 31 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Kalender rentang tanggal (dipakai di Rekap Mingguan Opname) sekarang juga dipasang di halaman filter transaksional lain: Laporan Mutasi Stok, Penerimaan Barang, Spoil &amp; Waste, Kartu Stok (Ringkasan &amp; Detail), Laporan Penjualan POS, Penerimaan Barang (daftar), dan Log Aktivitas -- memudahkan pencarian berdasarkan tanggal di semua halaman tersebut</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.45 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.45 &mdash; 31 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Integrasi Katalog OCIA (Roastery): Settings &rarr; Integrasi FBI sekarang punya tombol <strong>"Sync Katalog Produk"</strong> untuk menarik daftar produk kopi dari OCIA langsung ke Master Item</li>
                    <li>Purchase Order: saat memilih tab <strong>OCIA / Roastery</strong>, kotak cari item sekarang hanya menampilkan produk yang berasal dari katalog OCIA -- sama seperti perilaku tab Central Kitchen (Wipro)</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.44 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.44 &mdash; 30 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Sort A-Z/Z-A tambahan di: Laporan &rarr; Mutasi Stok, Penerimaan Barang, Spoil &amp; Waste; Penerimaan Barang &amp; Spoil &amp; Waste (daftar); Stock Balance. Dengan ini, permintaan sort header di semua tabel aplikasi sudah lengkap</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.43 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.43 &mdash; 29 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Header tabel bisa di-klik untuk sort A-Z/Z-A (ikon panah di sebelah nama kolom) di halaman: Master Item, Settings &rarr; Brand, Settings &rarr; Outlet, Master Data &rarr; Satuan, Master Data &rarr; Item Wipro, Settings &rarr; Pengguna, dan Laporan &rarr; Stok Menipis. Lebih banyak halaman menyusul</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.42 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.42 &mdash; 29 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Penting:</strong> CSS/JS halaman (termasuk kalender filter tanggal di Rekap Opname) sempat tidak ter-build sejak 14 Oktober, menyebabkan sebagian tampilan baru rusak/berantakan -- sudah diperbaiki, mohon di-refresh ulang halamannya</li>
                    <li>Dashboard Rekap Opname: dropdown Departemen sekarang punya opsi "Semua Departemen" -- bisa lihat gabungan semua departemen dalam 1 outlet sekaligus, bukan cuma 1 per 1</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.41 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.41 &mdash; 27 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Rekap Hasil Hitung Mingguan Opname sekarang punya filter <strong>Outlet</strong>, <strong>Departemen</strong>, dan <strong>rentang tanggal bebas</strong> (lewat kalender pop-up baru, bisa sampai 1 bulan) &mdash; tidak lagi terpaku navigasi per-minggu</li>
                    <li>Role <strong>GENERAL_FINANCE</strong> sekarang bisa membuka laporan ini lewat menu <strong>Laporan &rarr; "Rekap Hasil Hitung Opname"</strong>, bisa pilih outlet & departemen manapun seperti SUPER_ADMIN, tanpa diberi akses ke bagian lain modul Inventory Simple</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.40 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.40 &mdash; 27 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Rekap Mingguan Opname & Rekap Mingguan Inventory Simple: angka hasil hitung sekarang tampil maksimal 2 angka di belakang koma (mis. "12.5" bukan "12.500000") supaya tidak membingungkan</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.39 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.39 &mdash; 27 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Laporan "Rekap Hasil Hitung Mingguan (Data Opname)" (Opname &rarr; "Coba Inventory Simple" &rarr; "Lihat Rekap Mingguan Opname"): urutan kategori & item sekarang ikut mapping "Sesuai Form" (sama seperti Opname harian & Template Import Bulanan), bukan alfabetis lagi</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.38 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.38 &mdash; 26 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Settings &rarr; <strong>Urutan Item per Departemen</strong>: sekarang bisa atur urutan item DI DALAM 1 sub kategori (sebelumnya cuma bisa atur urutan kategori & sub kategori lewat "Mapping Departemen & Kategori Opname"). Pilih departemen, unduh template yang sudah berisi semua item departemen itu terkelompok sesuai kategori, isi kolom Urutan sesuai posisi di form fisik, upload kembali. Urutan ini otomatis dipakai di tampilan Opname harian (mode "Urutkan: Sesuai Form") maupun Template Import Opname Bulanan</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Template Import Opname Bulanan: urutan baris sekarang ikut mapping Kategori/Sub Kategori "Sesuai Form" (bukan alfabetis lagi), supaya urutannya mendekati form fisik tim saat didownload</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.37 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.37 &mdash; 26 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Penerimaan Barang: akses multi-outlet (lihat v2.35) sekarang ikut berlaku &mdash; user dengan akses ke beberapa outlet bisa memilih outlet saat membuat Penerimaan Barang baru, melihat gabungan data dari semua outlet miliknya di daftar, dan bisa buka/edit/submit penerimaan di outlet mana pun yang jadi tanggung jawabnya (sebelumnya akan ditolak kalau bukan outlet pertamanya). User dengan 1 outlet tidak melihat perubahan apa pun</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Tampilan: header halaman dengan banyak tombol aksi (mis. Opname dengan tombol "Import Bulanan"/"Input Historis"/"Mulai Opname") sekarang tidak lagi mendorong halaman keluar dari frame di layar HP/tablet &mdash; tombol yang tidak muat digeser ke samping, bukan membuat seluruh halaman melebar</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.36 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.36 &mdash; 26 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Opname: akses multi-outlet (lihat v2.35) sekarang ikut berlaku untuk Opname &mdash; user dengan akses ke beberapa outlet bisa memilih outlet saat mulai Opname baru (harian/historis), melihat gabungan sesi dari semua outlet miliknya di daftar Opname, dan bisa approve/submit sesi di outlet mana pun yang jadi tanggung jawabnya (sebelumnya akan ditolak kalau bukan outlet pertamanya). User dengan 1 outlet tidak melihat perubahan apa pun</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.35 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.35 &mdash; 24 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Manajemen User: sekarang bisa memberi 1 akun akses ke <strong>lebih dari 1 outlet sekaligus</strong> (pilih lewat grid outlet, mirip cara memilih departemen untuk bahan baku) &mdash; tidak perlu lagi bikin akun terpisah per outlet untuk 1 orang yang menangani beberapa outlet (mis. order ke Central Kitchen untuk beberapa outlet Jakarta)</li>
                    <li>Buat Purchase Order: user dengan akses ke beberapa outlet sekarang diminta memilih outlet tujuan PO dari daftar outlet miliknya sendiri saat membuat PO baru. User dengan 1 outlet (mayoritas akun) tidak melihat perubahan apa pun</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.34 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.34 &mdash; 21 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Penting</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Opname: approve gagal dengan pesan "stok tidak cukup" walau hasil hitung fisik SUDAH BENAR (termasuk menulis 0 untuk yang memang habis) &mdash; terjadi untuk item yang sebagian saldonya tercatat di Gudang (dari Penerimaan Barang) dan sebagian lagi di Harian/Outlet. "Stok Saat Ini" yang ditampilkan sekarang konsisten dengan yang benar-benar dipotong saat approve (cuma saldo Harian/Outlet), jadi tidak lagi salah hitung selisih</li>
                    <li>Laporan Stok Menipis (layar &amp; export Excel) dan metrik dashboard: item yang saldonya terbagi di Gudang &amp; Harian sekarang dibandingkan ke batas minimum berdasarkan <strong>gabungan keduanya</strong>, bukan dicek satu-satu per bagian &mdash; sebelumnya bisa salah muncul sebagai "menipis/habis" padahal gabungannya masih cukup</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.33 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.33 &mdash; 21 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Penting</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Opname: sesi yang sudah di-<strong>Submit</strong> tapi ternyata ada kesalahan input (dan belum di-approve) sekarang bisa <strong>dikembalikan ke Draft</strong> oleh atasan/PIC lewat tombol baru di halaman detail sesi, lengkap dengan alasannya &mdash; staf bisa langsung perbaiki dan submit ulang. Sebelumnya tidak ada jalan keluar sama sekali kalau sudah telanjur submit dengan data yang salah</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.32 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.32 &mdash; 21 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Manajemen User: daftar user sekarang bisa <strong>difilter per Outlet</strong>, melengkapi filter Role dan Status yang sudah ada &mdash; memudahkan mencari user di outlet tertentu tanpa scroll manual</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.31 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.31 &mdash; 20 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru (Super Admin)</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Import Opname Bulanan</strong> dan <strong>Import Spoil Bulanan</strong>: isi data rutin 1 bulan penuh lewat template Excel (grid item x tanggal), bukan form satu-satu. Ada preview per minggu sebelum benar-benar disimpan (menunjukkan mana data baru, mana yang akan menimpa data lama), dan proses penyimpanan berjalan di belakang layar dengan progress yang bisa dipantau. Dipakai berurutan: Opname dulu untuk menetapkan saldo harian yang akurat, baru Spoil yang bergantung pada saldo itu</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.30 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.30 &mdash; 20 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Catat Spoil &amp; Waste: sekarang bisa mencatat <strong>lebih dari 1 item rusak/terbuang sekaligus</strong> dalam 1 form (tombol "+ Tambah Item") &mdash; tidak perlu submit satu-satu lagi kalau ada beberapa item yang rusak bersamaan di outlet &amp; tanggal yang sama. Masing-masing item tetap tercatat sebagai laporan terpisah untuk approval</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Penting</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Lupa Password: email reset password sekarang benar-benar terkirim &mdash; sebelumnya gagal senyap (tidak masuk ke mana pun, termasuk spam) karena konfigurasi SMTP khusus tenant tidak ikut diterapkan pada proses ini, walau pengaturan SMTP-nya sendiri sudah benar dan email approval/notifikasi lain berjalan normal</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.29 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.29 &mdash; 20 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Penting</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Spoil &amp; Waste: staf sekarang bisa <strong>mencatat</strong> kejadian spoil kapan saja walau item itu belum pernah punya stok tercatat di sistem &mdash; pencatatan tidak lagi ditolak keras di depan. Pemotongan stok resminya baru terjadi belakangan saat atasan/PIC <strong>menyetujui (approve)</strong> laporan itu, persis seperti pola Opname (catat dulu, baru disetujui). Kalau saat approve stoknya memang belum cukup, sistem memberi pesan yang jelas mengarahkan untuk melakukan Opname dulu &mdash; laporan tidak hilang, tetap menunggu dan bisa di-approve lagi setelah Opname disetujui</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.28 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.28 &mdash; 20 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Rekap Mingguan Opname (di dalam Inventory Simple): checkbox baru <strong>"Tampilkan juga yang masih Draft (belum final)"</strong> &mdash; kalau diaktifkan, hasil hitung dari sesi yang belum dikirim ikut terlihat (ditandai warna kuning + label "Draft, belum final"), supaya bisa dicek dulu tanpa tertukar dengan data yang sudah pasti</li>
                    <li>Import User: email yang sudah terdaftar sekarang ditawarkan untuk <strong>diperbarui</strong> (bukan cuma dilewati) &mdash; tampil jelas field apa saja yang akan berubah (nama/role/outlet/dll, format "lama &rarr; baru"), dicentang satu-satu sendiri oleh admin. <strong>Password user yang sudah ada tidak pernah ikut diubah</strong> lewat fitur ini</li>
                    <li>Laporan Mutasi, Kartu Stok Ringkasan, dan Kartu Stok Detail (layar &amp; export Excel): angka <strong>Spoil &amp; Waste sekarang dipisah dari "Keluar"</strong> &mdash; supaya "Keluar" murni mencerminkan barang yang benar-benar keluar (jual/transfer), bukan tercampur dengan susut/kerugian. Saldo akhir/sisa barang tetap menghitung spoil seperti biasa, tidak berubah</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Penting</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Opname: sesi yang baru sempat di-approve atasan beberapa hari setelah staf mengisi (ada transaksi lain di item yang sama di antaranya) tidak lagi gagal dengan pesan error bahasa Inggris &mdash; sekarang selalu memakai data stok TERKINI saat diproses, jadi approve tidak lagi tersendat hanya karena jeda waktu. Berlaku juga untuk approve massal (banyak sesi sekaligus)</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.27 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.27 &mdash; 19 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Opname, Spoil &amp; Waste, dan Purchase Order (daftar &amp; detail) sekarang menampilkan <strong>"Diinput Oleh"</strong> / "Dicatat oleh" &mdash; nama &amp; jabatan orang yang mencatat data itu, atas permintaan pimpinan &amp; tim operasional supaya lebih mudah ditelusuri</li>
                    <li>Purchase Order: info "Dibuat oleh" yang sudah ada sebelumnya sekarang dilengkapi juga outlet asal si pembuat PO</li>
                    <li>Data PO yang dikirim ke Wipro (Central Kitchen) sekarang ikut membawa jabatan &amp; outlet asal pembuat PO, sebelumnya cuma nama</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.26 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.26 &mdash; 19 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Settings &gt; Manajemen User: centang "pilih semua" (desktop &amp; HP) dan aksi massal untuk user terpilih &mdash; Aktifkan, Nonaktifkan, Ganti Outlet, atau Hapus (khusus user yang belum pernah login, demi keamanan)</li>
                    <li>Settings &gt; Manajemen User: tombol <strong>Import User</strong> &mdash; upload file Excel berisi user baru &amp; akun trial yang perlu dinonaktifkan, bisa di-preview dulu (termasuk peringatan kalau ada password yang kelihatannya salah ketik) sebelum benar-benar disimpan</li>
                    <li><strong>Inventory Simple (Pendataan) resmi diaktifkan</strong> untuk semua departemen &mdash; modul ini sudah dikerjakan bertahap sejak 8 Oktober (lihat entri di bawah untuk rincian prosesnya), hari ini statusnya pindah dari "dalam pengembangan &amp; pengujian" ke "aktif &amp; bisa dipakai". Menunya ada di dalam Opname &gt; Inventory Simple (Pendataan)</li>
                    <li>Di dalam Inventory Simple, sekarang ada juga <strong>"Lihat data Opname (yang sudah diisi)"</strong> dan <strong>"Rekap Mingguan Opname"</strong> &mdash; menampilkan hasil Opname biasa yang sudah dicatat staf dalam bentuk tabel mingguan (item x 7 hari), murni untuk dilihat</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Dropdown "Tampilkan ... per halaman" (muncul di hampir semua halaman daftar/tabel) sekarang benar-benar berfungsi &mdash; sebelumnya bisa gagal diam-diam tanpa pesan error di sebagian browser (terutama kalau ada ekstensi Chrome tertentu terpasang)</li>
                    <li>Opname: sekarang boleh dikirim untuk disetujui meski ada 1-2 item yang belum sempat dihitung &mdash; item yang belum dihitung otomatis dilewati (stoknya TIDAK berubah/dianggap nol), tidak lagi memblokir pengiriman seluruh sesi hanya karena ada 1 item yang terlewat</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.25.7 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.25.7 &mdash; 17 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Spoil &amp; Waste: pesan error "stok tidak cukup" sekarang menjelaskan apa yang harus dilakukan (lakukan Opname dulu untuk item itu, minta atasan approve) &mdash; sebelumnya cuma pesan generik yang bikin staf buntu tidak tahu harus ngapain</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.25.6 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.25.6 &mdash; 14 Oktober 2026</h3>
                <span class="badge-draft text-xs">Inventory Simple -- pengembangan</span>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Master Data &gt; Data Item: badge <strong>"Perlu Perhatian"</strong> &mdash; otomatis menandai item yang konfigurasinya belum lengkap untuk Inventory Simple, supaya gampang ditemukan &amp; dibereskan satu per satu sebelum fitur ini diaktifkan ke staf</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.25.5 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.25.5 &mdash; 13 Oktober 2026</h3>
                <span class="badge-draft text-xs">Inventory Simple -- pengembangan</span>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan &amp; Pengujian Menyeluruh</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Hari pengujian keamanan penuh sebelum fitur ini boleh dipakai siapa pun &mdash; ditemukan &amp; ditutup celah: staf berpotensi mencatat data item departemen lain yang bukan tanggung jawabnya</li>
                    <li>Riwayat alasan revisi yang sempat hilang dari tampilan setelah diminta revisi ulang oleh atasan, diperbaiki supaya selalu terlihat</li>
                    <li>Tombol "Stok Nol" dirapikan jalurnya supaya konsisten dengan cara penyimpanan data lainnya</li>
                    <li>Tombol "Kirim" di HP yang sempat tertutup menu navigasi bawah (tidak bisa dipencet), diperbaiki</li>
                    <li>File hasil export ditandai jelas kalau ada baris dengan satuan belum valid, supaya tidak disalahartikan sebagai angka pasti</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.25.4 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.25.4 &mdash; 10 Oktober 2026</h3>
                <span class="badge-draft text-xs">Inventory Simple -- pengembangan</span>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Rekap Mingguan: tambah kotak pencarian nama item + filter Kategori</li>
                    <li>Label kategori tidak lagi ikut bergeser posisinya saat tabel di-scroll ke samping</li>
                    <li>Kolom nama item tidak lagi "tertindih" kolom lain saat tabel di-scroll ke samping</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.25.3 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.25.3 &mdash; 9 Oktober 2026</h3>
                <span class="badge-draft text-xs">Inventory Simple -- pengembangan</span>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Rekap Mingguan Inventory Simple (tahap awal)</li>
                    <li>Konfigurasi template pendataan untuk 5 departemen (Bar, Kitchen, Pastry, Service, Office)</li>
                    <li>Mode tampilan ke-3: <strong>Mode Tabel</strong> (selain Mode Kartu &amp; Mode List yang sudah ada)</li>
                    <li>Nomor urut baris + filter Lokasi/Kategori di semua mode tampilan</li>
                    <li>Urutkan item A-Z di Mode Tabel &amp; Rekap Mingguan</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>2 bug nyata ditemukan &amp; langsung diperbaiki dari hasil uji coba langsung di browser</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.25.2 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.25.2 &mdash; 8 Oktober 2026</h3>
                <span class="badge-draft text-xs">Inventory Simple -- pengembangan dimulai</span>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Mulai pembangunan <strong>Inventory Simple</strong> &mdash; cara mencatat hasil hitung fisik stok yang lebih ringkas dari Opname biasa. Tahap awal: alur Draft &rarr; Terkirim untuk semua departemen (masih tahap pengembangan &amp; pengujian internal, belum aktif untuk staf)</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.25.1 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.25.1 &mdash; 6&ndash;7 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Spoil &amp; Waste: data sekarang terisolasi rapi per outlet &amp; departemen &mdash; staf satu outlet/departemen tidak lagi bisa melihat atau memproses data Spoil &amp; Waste milik outlet/departemen lain (hanya Super Admin yang boleh lintas outlet/departemen)</li>
                    <li>Notifikasi persetujuan Spoil &amp; Waste sekarang hanya dikirim ke orang yang memang berwenang menyetujui data itu, tidak lagi "nyasar" ke akun yang sebenarnya tidak bisa membukanya</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.25 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.25 &mdash; 5 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Import Katalog Wipro sekarang mencocokkan produk lewat kode Product_Code Wipro (stabil, tidak berubah) selain SKU &mdash; supaya item yang SKU-nya di-standarisasi/diganti nama skemanya ikut ter-update di record yang sudah ada, bukan malah bikin item duplikat baru</li>
                    <li>Dibersihkan item &amp; kategori sampah ("Wipro — &lt;angka&gt;") yang sempat tersimpan dari upload sebelum perbaikan kolom header diterapkan</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.24 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.24 &mdash; 5 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Settings &gt; Katalog Wipro: upload file katalog dengan kolom baru (mis. Product_Code di depan SKU, kolom Outlet) sekarang dibaca dengan benar berdasarkan nama header, bukan posisi kolom tetap &mdash; sebelumnya pergeseran kolom bikin SKU/Nama/Satuan/Kategori/Status Aktif tertukar tanpa pesan error sama sekali</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.23 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.23 &mdash; 1 Oktober 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Daftar Opname untuk staff yang terikat 1 departemen (Staff Bar/Kitchen/Service/Gudang) sekarang cuma menampilkan sesi departemen-nya sendiri &mdash; sebelumnya ikut menampilkan sesi SEMUA departemen lain di outlet yang sama (mis. Staff Kitchen bisa melihat sesi Bar)</li>
                    <li>Aksi Submit, Submit Massal, dan Approve sekarang ikut memverifikasi kepemilikan outlet &amp; departemen sebelum diproses &mdash; sebelumnya tidak ada pengecekan sama sekali di aksi submit/approve, jadi secara teori staff departemen lain bisa ikut men-submit sesi yang bukan tanggung jawabnya</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.22 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.22 &mdash; 30 September 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Catat Spoil &amp; Waste sekarang punya 2 field terpisah: <strong>Jumlah Terbuang Utuh</strong> (satuan kemasan/inventory, mis. DUS/KARTON) dan <strong>Jumlah Terbuang Ecer</strong> (satuan dasar, mis. PCS/GRAM) &mdash; persis seperti Open Stock &amp; Opname, bisa diisi salah satu atau keduanya sekaligus (mis. 2 dus + sisa 300 gram ecer dalam 1 baris)</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Upload <strong>Mapping Departemen &amp; Kategori Opname</strong>: kalau 1 nama kategori dipakai sebagai kategori utama di satu departemen TAPI sebagai sub-kategori di departemen lain, sistem sekarang menolak baris tsb dengan pesan error jelas &mdash; sebelumnya diam-diam "mencuri" kategori itu dari departemen yang sudah lebih dulu memakainya, bikin filter Kategori di Opname jadi tidak sesuai dengan yang sudah di-setting tanpa ada tanda apa pun</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.21 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.21 &mdash; 26 September 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Form Item Master Data: dropdown "Kategori Beda per Departemen?" sekarang benar-benar menampilkan kategori yang sudah disimpan saat dibuka ulang &mdash; sebelumnya tampil kosong walau datanya sudah tersimpan di database, bikin terlihat seperti "ter-reset" padahal tidak</li>
                    <li>Halaman detail Item sekarang menampilkan ringkasan Kategori Beda per Departemen (departemen mana pakai kategori apa) &mdash; sebelumnya tidak ada konfirmasi visual sama sekali setelah simpan</li>
                    <li>Settings &gt; User: Outlet sekarang <strong>wajib diisi</strong> untuk role yang seharusnya terikat 1 outlet (PIC Outlet, Staff Bar/Kitchen/Service/Gudang) &mdash; mencegah staff outlet tertentu bisa melihat/memilih SEMUA outlet gara-gara field Outlet-nya kelupaan dikosongkan saat akun dibuat</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.20 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.20 &mdash; 25 September 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Kategori item bisa beda per departemen</strong> &mdash; untuk item yang dipakai lintas departemen dengan kebiasaan kategori berbeda (mis. Tepung Maizena = "Other" di Bar, "Rice &amp; Flour" di Pastry). Di Master Data &gt; Item, aktifkan toggle "Kategori Beda per Departemen?" (muncul otomatis kalau item dipakai 2+ departemen) untuk mengatur kategori masing-masing. Opsional &mdash; item yang tidak butuh ini tidak perlu diapa-apakan, tetap pakai 1 kategori global seperti biasa</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.19 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.19 &mdash; 24 September 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Upload <strong>Mapping Departemen & Kategori Opname</strong> sekarang bisa membaca format file resmi yang biasa dipakai (baris judul kosong di atas, kolom Departemen/Kategori cuma diisi sekali per kelompok) &mdash; sebelumnya banyak baris gagal karena format ini belum didukung</li>
                    <li>Kategori yang namanya sudah ada di Master Data tidak lagi gagal saat diimpor (dulu muncul error "Duplicate entry") &mdash; sekarang dipakai ulang otomatis</li>
                </ul>
            </div>
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Konfirmasi hasil upload mapping dibuat lebih jelas (kotak hijau/kuning/merah dengan ikon &amp; judul, bukan cuma teks kecil)</li>
                    <li>Filter <strong>Kategori</strong> di halaman Opname sekarang bisa diketik untuk mencari (searchable), tidak perlu scroll dropdown panjang lagi</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.18 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.18 &mdash; 24 September 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Item Wipro yang sudah diaktifkan untuk Opname sekarang bisa <strong>diubah departemennya</strong> atau <strong>dibatalkan aktivasinya</strong> langsung dari menu Master Data &gt; Data Item Wipro &mdash; centang item yang berlabel "Aktif Opname", lalu pilih "Ubah Departemen" atau "Nonaktifkan dari Opname" di bar bawah layar</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.17 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.17 &mdash; 21 September 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Item Wipro (Central Kitchen) sekarang bisa ikut di-Opname</strong> &mdash; menu Master Data &gt; Data Item Wipro punya aksi massal baru "Aktifkan untuk Opname": centang item yang memang dihitung fisik di outlet (mis. bumbu/sirup dipakai KITCHEN atau BAR), pilih departemen tujuannya, langsung muncul di Opname lengkap dengan kategori & urutan "Sesuai Form" &mdash; tanpa duplikasi data (tetap 1 record item yang sama dipakai PO/GR/Opname) dan tanpa mengubah alur sinkronisasi katalog Wipro yang sudah ada</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.16 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.16 &mdash; 21 September 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru &mdash; Open Stock</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Filter <strong>Brand</strong>, <strong>Outlet</strong>, dan <strong>Departemen</strong> di halaman Open Stock untuk role tinggi (SUPER_ADMIN, GENERAL_FINANCE, dll) yang mengelola banyak outlet</li>
                    <li>Fitur <strong>Export</strong> Excel yang mengikuti filter aktif (termasuk kolom HPP/nilai stok untuk yang punya akses <code class="bg-gray-100 px-1 rounded">view_stock_value</code>)</li>
                    <li>Ikon ditambahkan pada tombol "Import Excel"</li>
                </ul>
            </div>

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru &mdash; Opname</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Sesi opname sekarang per-departemen</strong> &mdash; tim BAR dan KITCHEN bisa opname bersamaan di tanggal yang sama tanpa saling memblokir dan tanpa terlihat "menumpuk"/berulang di daftar Opname. Kolom Departemen ditambahkan di daftar Opname supaya langsung jelas sesi mana milik departemen mana</li>
                    <li><strong>Outlet dan Departemen otomatis terkunci</strong> di form Mulai Opname untuk staff/PIC yang sudah punya penempatan tetap &mdash; tidak perlu pilih apa-apa lagi. Dropdown cuma muncul untuk role yang memang belum terikat departemen tertentu</li>
                    <li>Tanggal opname harian sekarang selalu hari ini (tidak bisa diubah dari form biasa); alur baru <strong>"Input Historis"</strong> disediakan terpisah untuk mencatat opname tanggal lampau yang terlewat, dengan kolom alasan wajib diisi</li>
                    <li>Filter <strong>Brand/Outlet/Departemen/Kategori</strong> ditambahkan; filter Kategori sekarang cuma menampilkan kategori yang relevan untuk departemen sesi tsb (bukan semua kategori master), diatur lewat menu baru <strong>Settings &gt; Mapping Departemen &amp; Kategori Opname</strong> (upload Excel)</li>
                    <li>Pilihan <strong>urutan tampil item "Sesuai Form"</strong> &mdash; mengikuti urutan Kategori/Sub Kategori dari file mapping, bukan abjad</li>
                    <li>4 <strong>mode tampilan</strong> baru: Card (default), List, Per Kategori, dan Zoom (khusus desktop, transisi animasi ringan pakai View Transitions bawaan browser)</li>
                    <li><strong>Aksi massal</strong>: centang beberapa sesi Draft untuk Submit sekaligus, atau beberapa sesi Submitted untuk Approve sekaligus</li>
                </ul>
            </div>

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru &mdash; Aksi Massal di Halaman Lain</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Centang beberapa baris sekaligus kini tersedia juga di: Penerimaan Barang (Submit), Transfer Stok (Submit), Spoil &amp; Waste (Approve), Purchase Order (Approve), Manajemen User (Aktifkan/Nonaktifkan), Master Data Item (Aktifkan/Nonaktifkan), Menu &amp; Resep (Hapus), Kalkulator HPP (Hapus riwayat), Kalender Event (Hapus), Konfigurasi Stok (Hapus), dan Notifikasi (Tandai dibaca)</li>
                </ul>
            </div>

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Tombol "+ Input Stok Awal" di Open Stock tidak lagi menampilkan ikon dobel (ikon plus dan tanda "+" sekaligus)</li>
                    <li>Foto item Opname sekarang tampil juga di tampilan mobile (sebelumnya cuma tampil di desktop)</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.15 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.15 &mdash; 18 September 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Dropdown <strong>"Tampilkan X per halaman"</strong> sekarang ada di semua halaman berpaginasi (Open Stock, Opname, Penerimaan Barang, Spoil &amp; Waste, Transfer Stok, Purchase Order, Manajemen User, Menu &amp; Resep, Master Data Item, Data Item Wipro, Member, Riwayat Shift POS, Notifikasi, Audit Log, Kalkulator HPP, dan laporan-laporan) &mdash; pilih 25/50/100/Semua di sebelah tombol halaman</li>
                </ul>
            </div>

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Keamanan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Ditutup celah eskalasi privilese: sebelumnya user dengan akses Manajemen User bisa membuat role custom lalu memberi role itu permission sensitif (Akses Core System, Kelola User &amp; Role, Pengaturan Umum, dll) dan memakainya sendiri untuk mendapat kekuatan setingkat Super Admin. Ketujuh permission ini sekarang cuma bisa diberikan oleh Super Admin</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.14 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.14 &mdash; 17 September 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li><strong>Post Draft Open Stock secara massal</strong> &mdash; centang beberapa baris Draft sekaligus (atau "pilih semua") di halaman Open Stock, lalu Post dalam satu klik. Sebelumnya harus satu per satu, praktis mustahil untuk onboarding ratusan item</li>
                    <li><strong>Sinkronkan ulang baseline Opname</strong> &mdash; kalau ada koreksi stok (mis. Open Stock di-void dan di-post ulang) setelah sesi Opname sudah dimulai, sekarang muncul notifikasi otomatis di item terkait dengan tombol "Sinkronkan Sekarang" untuk mengambil ulang angka "Stok Saat Ini" tanpa perlu membatalkan seluruh sesi</li>
                    <li><strong>Kartu Stok</strong>: filter kategori dan pencarian item/SKU kini bekerja instan tanpa reload halaman, tiap kolom tabel bisa diurutkan A-Z/Z-A dengan klik header, dan filter tanggal dipadatkan jadi satu tombol ikon kalender supaya semua filter muat dalam satu baris</li>
                </ul>
            </div>

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Import Excel (Open Stock, Item, Spoil &amp; Waste) tidak lagi gagal massal kalau file punya baris kosong sisa formatting &mdash; baris kosong sekarang dilewati otomatis, bukan dihitung sebagai baris gagal</li>
                    <li>Menu Kartu Stok tidak lagi salah arah ke halaman lain saat diakses tanpa memilih outlet dulu</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.13 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.13 &mdash; 14 September 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Sumber <strong>"Penyesuaian Historis"</strong> di Penerimaan Barang &mdash; dipakai khusus untuk mencatat/mengoreksi stok masa lalu yang belum sempat tercatat, tanpa perlu menyalahgunakan sumber "Supplier Luar". Catatan wajib diisi untuk menjelaskan alasan/asal data penyesuaiannya</li>
                </ul>
            </div>

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Menu "Kartu Stok" dan "HPP" sekarang muncul di dropdown sidebar Laporan &mdash; sebelumnya cuma bisa diakses lewat halaman hub Laporan, hilang dari sidebar sejak fitur Kartu Stok dibuat</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.12 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.12 &mdash; 12 September 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Nilai Rp Stok Kini Khusus Finance/Back Office</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Nilai Rupiah (HPP, nilai stok, total nilai penerimaan) di Ringkasan Stok, Kartu Stok, dan Laporan Penerimaan Barang sekarang hanya tampil untuk role Finance/back office (General Finance, Finance Staff, Finance Accounting Staff, Manager Area) &mdash; role operational outlet (PIC Outlet, Staff Bar/Kitchen/Service/Gudang) tetap lihat qty seperti biasa tapi tidak lagi lihat angka Rp-nya</li>
                </ul>
            </div>

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">HPP Kini Wajib Diisi Saat Input Stok Awal</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Form Input Stok Awal (single &amp; bulk/batch) dan Import Excel Stok Awal sekarang mewajibkan kolom HPP/harga per unit &mdash; sebelumnya opsional/tidak ada sama sekali di sebagian jalur, sehingga banyak laporan nilai stok tampil Rp 0 walau qty-nya benar</li>
                    <li>Form bulk/batch Input Stok Awal sekarang punya kolom HPP yang sebelumnya memang belum ada di layar</li>
                    <li>Template Excel Import Stok Awal bertambah kolom <code class="bg-gray-100 px-1 rounded text-xs">harga_per_unit</code> (wajib diisi)</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.11 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.11 &mdash; 11 September 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fitur Baru</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Laporan <strong>Kartu Stok</strong> baru (Laporan &rarr; Kartu Stok) &mdash; lihat Saldo Awal, Masuk, Keluar, Saldo Akhir per item, langsung kelihatan barang apa saja yang habis. Ada tampilan ringkasan semua item dan kartu detail kronologis per item</li>
                    <li>Foto item ditampilkan di halaman Opname (khusus tampilan desktop) supaya tidak salah pilih barang yang mirip</li>
                    <li>Import histori Spoil &amp; Waste dari Excel (tombol "Import" di halaman Spoil &amp; Waste) &mdash; download template, isi, upload, baris yang berhasil otomatis ter-approve</li>
                </ul>
            </div>

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Keamanan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>User yang di-nonaktifkan admin sekarang benar-benar tidak bisa login atau lanjut pakai sesi yang sudah terbuka &mdash; sebelumnya nonaktifkan user tidak mencegah akses sama sekali</li>
                    <li>Ditutup celah dimana user dengan akses kelola user bisa memberi diri sendiri/orang lain role SUPER_ADMIN tanpa batasan</li>
                    <li>Laporan Mutasi Stok, Spoil &amp; Waste, Penerimaan Barang, dan Stok Menipis sekarang benar-benar membatasi user yang terikat 1 outlet supaya cuma lihat data outlet-nya sendiri (sebelumnya bisa lihat outlet lain lewat filter)</li>
                    <li>Reset password oleh admin sekarang tercatat di Log Aktivitas</li>
                    <li>Token API di halaman Integrasi tidak lagi ditampilkan dalam bentuk plaintext saat edit</li>
                    <li>Ditambahkan pembatasan percobaan login berulang (rate limit)</li>
                </ul>
            </div>

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Modul Transfer Stok, Opname &amp; Spoil/Waste</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Transfer Stok: perbaikan menyeluruh &mdash; sebelumnya modul ini tidak bisa dipakai sama sekali (gagal saat buat baru, dan submit/approve/reject/void menampilkan halaman error meski datanya tersimpan)</li>
                    <li>Opname, Spoil &amp; Waste, Transfer Stok: pesan kesalahan sekarang tampil jelas di halaman detail saat approve/submit/reject/void gagal (sebelumnya gagal secara diam-diam tanpa keterangan)</li>
                </ul>
            </div>

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Master Data</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Edit Item tidak lagi diam-diam menghapus Kategori Bahan kalau kategorinya sudah dinonaktifkan</li>
                    <li>Import Excel Item sekarang mendukung kolom Jenis Bahan (sebelumnya wajib diisi manual satu-satu setelah import)</li>
                    <li>Edit inline di Pengaturan &gt; Kategori/Jenis Bahan tidak lagi kehilangan isian saat validasi gagal</li>
                </ul>
            </div>

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Menu &amp; Resep</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Resep sekarang ditolak saat disimpan kalau ada bahan dengan satuan yang tidak punya jalur konversi ke satuan dasarnya (mencegah salah hitung HPP dan salah potong stok POS)</li>
                    <li>Edit Menu tidak lagi diam-diam menghapus Kategori Menu kalau kategorinya sudah dinonaktifkan</li>
                </ul>
            </div>

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Integrasi Wipro</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Dropdown Item/Satuan di form Penerimaan Barang sekarang benar-benar ter-isi otomatis setelah scan QR (sebelumnya tampil kosong walau data sudah benar di belakang layar)</li>
                    <li>Penerimaan Barang dari PO sekarang tersimpan dengan link yang benar ke PO/pengiriman-nya &mdash; sebelumnya link ini hilang sehingga konfirmasi otomatis ke Wipro tidak pernah terkirim meski staf sudah approve</li>
                    <li>Kirim PO ke Wipro sekarang tetap berhasil untuk item yang valid meski ada item lain yang SKU-nya belum aktif di katalog Wipro (sebelumnya 1 item bermasalah menggagalkan seluruh PO)</li>
                    <li>PO yang sudah lanjut ke status Dikirim/Selesai sekarang bisa dikirim ulang ke Wipro kalau masih ada item yang belum berhasil sync (sebelumnya cuma bisa dikirim ulang saat masih berstatus Terkirim)</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.10 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.10 &mdash; 4 September 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Penerimaan Barang — Laporan Ketidaksesuaian ke Wipro</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Item yang ternyata sama sekali tidak ada di dalam box sekarang bisa dilaporkan langsung (qty diterima 0) lengkap dengan alasannya — sebelumnya sistem menolak kalau qty diisi 0</li>
                    <li>Bisa lampirkan foto dan video sebagai bukti untuk item yang bermasalah (opsional, tidak wajib)</li>
                    <li>Alasan ketidaksesuaian dan link foto/video ikut terkirim otomatis ke Wipro saat Penerimaan di-approve — sebelumnya cuma angka jumlah yang terkirim, tanpa keterangan</li>
                    <li>Pesan kesalahan saat gagal simpan sekarang ditampilkan jelas di halaman (sebelumnya tidak ada keterangan sama sekali kalau ada data yang belum valid)</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.9 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.9 &mdash; 28 Agustus 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Modul POS/Kasir — Denah Meja, Dapur &amp; Membership</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Denah meja interaktif — atur ulang posisi meja langsung dengan drag &amp; drop lewat mode "Atur Denah"</li>
                    <li>Kitchen Display System (KDS) — dapur pantau pesanan masuk secara real-time di layar/tablet terpisah, tandai "Siap" begitu selesai dimasak</li>
                    <li>QR Self-Order — pelanggan scan QR di meja untuk lihat menu &amp; pesan sendiri lewat HP tanpa login, pembayaran tetap di kasir</li>
                    <li>Membership &amp; Poin Loyalty — daftar member lewat kasir atau QR self-order, poin otomatis didapat tiap belanja, bisa ditukar jadi potongan harga di kasir</li>
                    <li>Katalog kasir didesain ulang: foto produk, tab kategori, dan pencarian langsung (live search)</li>
                    <li>Laporan penjualan POS sekarang bisa difilter rentang tanggal dan diekspor ke Excel</li>
                </ul>
                <p class="text-xs text-gray-400 mt-1">Panduan lengkap penggunaan ada di <a href="{{ route('tutorial') }}#pos" class="text-primary-600 hover:underline">SOP &amp; Tutorial &rarr; Modul POS/Kasir</a>.</p>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Landing Page &amp; Pendaftaran Mandiri</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Halaman depan (landing page) aktif kembali untuk pengunjung baru, menampilkan info produk &amp; paket harga</li>
                    <li>Calon klien baru bisa daftar sendiri lewat "Coba Gratis 14 Hari" tanpa perlu dibuatkan akun manual oleh admin</li>
                    <li>Verifikasi email otomatis untuk akun yang daftar sendiri, demi keamanan</li>
                    <li>Tombol "Lupa Password?" dan kirim ulang email verifikasi sekarang tersedia langsung di halaman login</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Data Item Wipro</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Menu terpisah khusus item dari katalog Wipro (Central Kitchen) — tambah foto &amp; keterangan tanpa perlu isi form lengkap seperti bahan baku biasa</li>
                    <li>Filter kategori dan mode tampilan list/grid, sama seperti halaman Item biasa</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan &amp; Peningkatan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Purchase Order sekarang memberi pesan jelas kalau akun belum ditugaskan ke outlet manapun (sebelumnya gagal tanpa keterangan)</li>
                    <li>Perbaikan alur verifikasi email supaya akun yang dibuat admin lewat Manajemen User tidak ikut kena blokir "belum diverifikasi"</li>
                    <li>Peningkatan keamanan tampilan Dashboard — data yang ditampilkan sekarang lebih akurat sesuai outlet yang menjadi tanggung jawab masing-masing pengguna</li>
                    <li>Sinkronisasi katalog Wipro diperkuat supaya tidak lagi menimpa data item yang sudah disesuaikan manual, dan mencegah tabrakan kode SKU antar item</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.8 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.8 &mdash; 17 Agustus 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Notifikasi — In-App &amp; Email</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Bell icon baru (sidebar desktop) dan menu "Notifikasi" (sheet "Lainnya" di mobile, lengkap dengan badge jumlah belum dibaca) — muncul otomatis begitu ada yang perlu Anda tindaklanjuti atau hasil dari yang Anda ajukan sudah ada keputusan</li>
                    <li>Mencakup 7 alur: Purchase Order, Resep, Penerimaan Barang, Transfer Stok, Opname, Spoil/Waste, dan Open Stock</li>
                    <li>PIC/approver dapat notifikasi begitu ada dokumen yang perlu disetujui (otomatis sesuai outlet/departemen yang jadi tanggung jawabnya); pembuat dokumen dapat notifikasi begitu hasilnya disetujui atau ditolak</li>
                    <li>Email otomatis terkirim juga (selain notifikasi di dalam aplikasi) kalau SMTP tenant sudah diisi di Pengaturan — kalau belum, cukup notifikasi in-app saja tanpa error</li>
                    <li>Halaman "Semua Notifikasi" dengan tombol tandai sudah dibaca (satu per satu atau sekaligus semua)</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.7 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.7 &mdash; 17 Agustus 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Modul Baru — Menu &amp; Resep (R&amp;D) + HPP</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>1 menu bisa punya banyak <em>versi</em> resep dari waktu ke waktu — tiap versi tercatat siapa yang buat, tanggal uji coba, siapa yang menyaksikan, dan siapa yang food panel (bisa pilih user sistem sekaligus tulis nama tamu/pihak luar)</li>
                    <li>Alur persetujuan resep: Draft → Diajukan → Disetujui/Ditolak, lengkap dengan riwayat siapa approve/reject dan kapan</li>
                    <li>Resep yang disetujui bisa diterapkan ke outlet tertentu — 1 outlet cuma pakai 1 versi resep aktif per menu di satu waktu</li>
                    <li>HPP dihitung otomatis dari bahan baku (harga diinput manual) + biaya produksi/overhead, dibagi volume produksi</li>
                    <li>Laporan HPP baru untuk finance/manajemen — breakdown biaya per resep yang sudah disetujui</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Kalkulator HPP</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Perhitungan HPP di form resep sekarang <em>real-time</em> — tiap ubah bahan/qty/harga langsung kelihatan hasilnya tanpa perlu submit dulu</li>
                    <li>Menu baru <strong>Kalkulator HPP</strong> yang berdiri sendiri (terpisah dari Menu &amp; Resep) — buat coba-coba hitung HPP dulu sebelum resmi bikin resep, lengkap dengan riwayat perhitungan tersimpan</li>
                    <li>Field "Disaksikan Oleh" dan "Food Panel Oleh" di form resep sekarang dropdown dengan pencarian langsung (live search) + centang untuk pilih, bukan daftar panjang yang harus di-scroll</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Action Hapus — Menu &amp; Resep</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Menu tanpa riwayat resep bisa dihapus permanen; menu yang sudah punya resep dinonaktifkan saja (riwayat R&amp;D dan approval tetap aman)</li>
                    <li>Draft resep yang belum diajukan bisa dihapus — resep yang sudah diajukan/disetujui/ditolak tidak bisa dihapus (tetap jadi jejak audit)</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Export Excel dengan Rumus Hidup</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Export Laporan Mutasi Stok, Penerimaan Barang, Spoil &amp; Waste, Stok Menipis, Ringkasan Stok, dan HPP sekarang pakai rumus Excel asli (bukan angka statis) — tim finance bisa telusuri/ubah asumsi langsung di Excel</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Log Aktivitas</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Halaman baru di Pengaturan: <strong>Log Aktivitas</strong> — riwayat siapa mengubah data apa dan kapan, mencakup data master (Item, Supplier, Brand, Outlet, dll), dokumen transaksi (PO, Penerimaan Barang, Opname, Spoil, Transfer Stok, Resep), login/logout, dan perubahan role/permission user</li>
                    <li>Bisa difilter per user, per modul, dan rentang tanggal; tiap entri bisa dibuka untuk lihat detail sebelum/sesudah per field yang berubah</li>
                    <li>Hanya bisa diakses role level manajemen ke atas (Admin, Manager Area, Finance)</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.6 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.6 &mdash; 14 Agustus 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">🔒 Perbaikan Keamanan — Opname Lintas Departemen</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Staff kini hanya bisa melihat dan mengisi opname untuk departemennya sendiri (sebelumnya, staff dengan role tertentu bisa melihat dan menimpa hasil hitung departemen lain)</li>
                    <li>Item yang dipakai lebih dari satu departemen (mis. Tepung Terigu dipakai Kitchen &amp; Pastry) sekarang otomatis muncul di opname setiap departemen yang memakainya</li>
                    <li>PIC Outlet / Manager Area / Admin tetap bisa melihat opname semua departemen seperti biasa</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Menu Mobile — Penerimaan Barang &amp; Gudang</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Menu "Penerimaan Barang" di mobile (sheet "Lainnya") sekarang muncul untuk semua role yang punya akses, tidak hanya yang bisa membuat PO</li>
                    <li>Menu baru "Gudang" (cek saldo stok) ditambahkan ke mobile — sebelumnya hanya tersedia di tampilan desktop</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Perbaikan Tampilan Halaman Stok (Mobile)</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Panel "Analisis Stok &amp; Saran Order" di halaman detail stok tidak lagi terpotong/tumpang tindih di layar HP sempit</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Sinkronisasi Outlet — Integrasi Wipro</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Outlet SIFOBI kini bisa disinkronkan otomatis ke sistem Wipro, mengurangi kegagalan kirim PO Central Kitchen akibat kode outlet tidak dikenali</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">PIC Bisa Edit Item &amp; Qty Sebelum PO Dikirim ke Vendor</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Selama PO masih berstatus <em>Diajukan</em> atau <em>Disetujui</em> (belum dikirim ke vendor), PIC/approver sekarang bisa menambah, mengganti, atau menghapus item, serta mengubah qty — langsung dari halaman detail PO</li>
                    <li>Staf pembuat PO tetap tidak bisa mengedit lagi setelah mengajukan — hak edit di tahap ini khusus untuk yang berwenang menyetujui PO</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Popup Konfirmasi PO — Tombol Selalu Terlihat</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Popup konfirmasi saat membuat PO dengan banyak item kini punya scroll sendiri di dalam popup — tombol "Kirim PO" tidak lagi terdorong ke luar layar</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Penerimaan Barang — Konfirmasi Selisih Qty Real-time</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Saat qty terima beda dari qty PO (baik diketik manual maupun hasil scan barcode), sistem langsung menandai "✓ Sesuai" atau "⚠ Selisih" per item — tidak perlu tunggu submit</li>
                    <li>Kalau ada selisih, wajib pilih alasan (Vendor kirim kurang/lebih, Barang rusak, Salah item, Lainnya) + catatan tambahan sebelum bisa submit</li>
                    <li>Scan barcode item yang ada di PO yang dipilih kini otomatis mengambil qty seharusnya dari PO, jadi selisihnya langsung ketahuan</li>
                    <li>Field "Qty PO" sekarang tidak bisa diedit manual — cuma menampilkan qty asli dari PO sebagai pembanding</li>
                    <li>Alasan selisih ditampilkan di halaman detail GR supaya PIC/approver tahu alasan kelebihan/kekurangan sebelum approve</li>
                    <li>Berlaku untuk penerimaan yang terhubung PO (WIP/OCIA/Drygood); Supplier Luar tetap seperti sebelumnya</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.5 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.5 &mdash; 4 Agustus 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Scan QR Box — Auto-isi Form Penerimaan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Tombol "Scan QR / Barcode" di form penerimaan barang — buka kamera langsung dari browser</li>
                    <li>Scan QR yang tertempel di box pengiriman → PO, DO, Invoice, dan semua item otomatis terisi sekaligus (seperti scan paket Shopee)</li>
                    <li>QR per box tersedia di halaman detail PO (bagian Pengiriman dari Vendor) — klik "Tampilkan QR Box"</li>
                    <li>QR berisi data lengkap: nomor PO, DO, Invoice, dan daftar item + qty — dibaca offline tanpa koneksi</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Scan Barcode Item — Verifikasi per Item</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Tombol "Scan Barcode Item" di bagian daftar item form GR</li>
                    <li>Scan barcode EAN-13, EAN-8, atau Code128 pada kemasan item → item langsung ditambah ke baris penerimaan</li>
                    <li>Scan item yang sama berulang → qty bertambah +1 per scan</li>
                    <li>Butuh field Barcode diisi di Master Data → Item terlebih dahulu</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Foto Dokumen Terpisah (SJ & Invoice)</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Form GR kini punya dua field foto: Foto Surat Jalan dan Foto Invoice (terpisah)</li>
                    <li>Tombol kamera di setiap field — buka kamera belakang langsung untuk foto dokumen</li>
                    <li>Foto tersimpan sebagai arsip digital per GR</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">SOP & Tutorial</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Halaman baru: <a href="{{ route('tutorial') }}" class="text-primary-600 underline">SOP & Tutorial</a> — panduan lengkap penggunaan semua fitur per alur dan per role</li>
                    <li>Mencakup: setup master data, alur PO, alur GR, cara scan, opname, laporan, roles, integrasi Wipro, dan troubleshooting</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.4 --}}
    <x-sf.card>
        <x-slot:header>
            <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-heading font-bold text-gray-900">v2.4 &mdash; 4 Agustus 2026</h3>
            </div>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">

            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Multi DO / Invoice per PO</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>1 PO kini bisa memiliki banyak Delivery Order (DO) dan Invoice — sesuai jumlah box pengiriman dari vendor</li>
                    <li>Setiap notifikasi pengiriman dari Wipro membuat 1 catatan shipment baru (bukan menimpa data lama)</li>
                    <li>Halaman detail PO menampilkan semua DO yang masuk beserta status konfirmasi penerimaan</li>
                    <li>Halaman detail PO juga menampilkan semua GR yang terkait dengan PO tersebut</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Penerimaan Barang — Picker Pengiriman (DO)</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Saat memilih PO di form penerimaan, muncul dropdown DO/shipment yang belum diterima</li>
                    <li>Pilih salah satu DO → nomor SJ dan invoice langsung otomatis terisi</li>
                    <li>Jika hanya ada 1 DO yang belum diterima, langsung dipilih otomatis</li>
                    <li>GR yang di-approve akan otomatis menandai shipment/DO sebagai sudah diterima</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Roles — Pembatasan Akses per Departemen</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Staf yang memiliki departemen (misal: Pastry) hanya bisa melihat PO departemennya sendiri</li>
                    <li>Staf tanpa permission <code class="bg-gray-100 px-1 rounded text-xs">view_all_po</code> tidak bisa melihat PO departemen lain</li>
                    <li>Admin dan Manager (tanpa department_id) tetap melihat semua PO</li>
                </ul>
            </div>

            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Laporan Stok Menipis</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Halaman baru: Laporan → Stok Menipis</li>
                    <li>Menampilkan semua item dengan saldo di bawah minimum stok yang dikonfigurasi</li>
                    <li>Filter per outlet dan kategori; progress bar visual per item</li>
                    <li>Minimum stok diatur di Master Data → Item (field <em>Minimum Stok</em>)</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.3 --}}
    <x-sf.card>
        <x-slot:header>
            <h3 class="font-heading font-bold text-gray-900">v2.3 &mdash; 3 Agustus 2026</h3>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Redesign Purchase Order</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Navigasi PO berbasis tab: Draft, Diajukan, Disetujui, Terkirim, Dikirim Vendor, Selesai, Ditolak</li>
                    <li>Badge hitungan per tab; icon status per baris</li>
                    <li>Status baru <strong>SHIPPED</strong> (Dikirim Vendor) — muncul saat Wipro/vendor konfirmasi pengiriman</li>
                </ul>
            </div>
            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Integrasi Wipro — Webhook Inbound</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Endpoint baru: <code class="bg-gray-100 px-1 rounded text-xs">POST /api/wipro/dispatch-notification</code></li>
                    <li>Wipro memanggil endpoint ini saat mengirim barang → status PO otomatis berubah ke SHIPPED</li>
                    <li>PO yang berstatus SHIPPED / SENT tampil di dropdown picker form Penerimaan Barang</li>
                </ul>
            </div>
            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">PO Picker di Penerimaan Barang</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Pilih PO di form GR → item otomatis terisi dari PO (jumlah dan satuan)</li>
                    <li>Berlaku untuk sumber WIP Central Kitchen dan OCIA/Roastery</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.2 --}}
    <x-sf.card>
        <x-slot:header>
            <h3 class="font-heading font-bold text-gray-900">v2.2 &mdash; 30 Juli 2026</h3>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Integrasi Wipro — Kirim PO</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>PO tipe Central Kitchen dikirim otomatis ke sistem Wipro via queue worker</li>
                    <li>Custom User-Agent agar tidak diblokir Cloudflare WAF</li>
                    <li>Konfirmasi penerimaan barang dikirim ke Wipro saat GR di-approve (<code class="bg-gray-100 px-1 rounded text-xs">confirmReceipt</code>)</li>
                </ul>
            </div>
            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Laporan</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Laporan Mutasi Stok dengan filter item, outlet, tipe mutasi, dan export Excel</li>
                    <li>Laporan Spoil & Waste per departemen dan periode</li>
                    <li>Laporan Penerimaan Barang per sumber dan outlet</li>
                    <li>Ringkasan Stok Semua Outlet (untuk Admin)</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.1 --}}
    <x-sf.card>
        <x-slot:header>
            <h3 class="font-heading font-bold text-gray-900">v2.1 &mdash; 29 Juli 2026</h3>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Purchase Order — Full Flow</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Alur lengkap: Draft → Diajukan → Disetujui → Terkirim → Selesai</li>
                    <li>Tipe PO: OCIA Roastery, Central Kitchen (Wipro), Drygood</li>
                    <li>Tambah item live search (Google-style); batch create multi-tipe sekaligus</li>
                    <li>Tagging tujuan PO per item master (export/import Excel)</li>
                </ul>
            </div>
            <div class="border-t border-gray-50 pt-3">
                <p class="font-semibold text-gray-800 mb-1.5">Penerimaan Barang (Goods Receipt)</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Multi-sumber: OCIA, Central Kitchen, Drygood, Supplier Luar</li>
                    <li>Alur approval: Draft → Submitted → Approved → Posted ke stock ledger</li>
                    <li>Tracking expiry date dan batch code per item</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

    {{-- v2.0 --}}
    <x-sf.card>
        <x-slot:header>
            <h3 class="font-heading font-bold text-gray-900">v2.0 &mdash; 28 Juni 2026</h3>
        </x-slot:header>
        <div class="px-4 pb-4 space-y-3 text-sm">
            <div>
                <p class="font-semibold text-gray-800 mb-1.5">Fondasi Sistem</p>
                <ul class="space-y-1 text-gray-600 pl-4 list-disc">
                    <li>Multi-tenant architecture dengan scope otomatis per tenant</li>
                    <li>RBAC (Role-Based Access Control) via Spatie Permission</li>
                    <li>Open Stock, Opname Harian, Spoil & Waste, Transfer Stok</li>
                    <li>Stock Ledger immutable — setiap perubahan stok tercatat permanen</li>
                    <li>Dashboard dengan widget ringkasan dan badge notifikasi</li>
                    <li>Android APK via Capacitor (WebView ke server live)</li>
                    <li>Master Data: Item, Unit, Outlet, Supplier, Kategori</li>
                </ul>
            </div>
        </div>
    </x-sf.card>

</div>
@endsection
