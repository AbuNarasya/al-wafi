<?php

/**
 * Membuat FAQ-SANAD-Wali.pdf dari docs/bantuan-wali/faq-wali.md — sumber yang sama dengan halaman Bantuan portal.
 * Dari folder proyek:  C:/php/php.exe docs/faq-wali/buat-pdf.php
 */
require __DIR__.'/../../vendor/autoload.php';

$akar = dirname(__DIR__, 2);
$chrome = getenv('CHROME') ?: 'C:/Program Files/Google/Chrome/Application/chrome.exe';
$artikel = App\Console\Commands\ImporArtikelBantuan::urai((string) file_get_contents("$akar/docs/bantuan-wali/faq-wali.md"));

// Pengelompokan menurut kata khas di judul; yang tak dikenali masuk kelompok terakhir.
$kelompok = [
    'Akun dan data keluarga' => ['Email saya', 'data anak saya'],
    'Pembayaran dan saldo' => ['kena biaya', 'terdebit', 'nominal tagihan', 'saldo Dompet Wali', 'dikembalikan'],
    'Kartu belanja, izin, dan kesehatan' => ['Kartu Wafi Mart', 'sakit', 'izin harus'],
    'Layanan dan pengaduan' => [],
];
$isi = array_fill_keys(array_keys($kelompok), []);
foreach ($artikel as $a) {
    $tujuan = array_key_last($kelompok);
    foreach ($kelompok as $nama => $kata) {
        foreach ($kata as $k) {
            if (str_contains($a['judul'], $k)) {
                $tujuan = $nama;
                break 2;
            }
        }
    }
    $isi[$tujuan][] = $a;
}

$daftar = $badan = '';
$no = 0;
foreach ($isi as $nama => $isiKelompok) {
    $daftar .= '<h3>'.e($nama).'</h3>';
    $badan .= '<h2 class="bagian">'.e($nama).'</h2>';
    foreach ($isiKelompok as $a) {
        $no++;
        $daftar .= "<a href=\"#t$no\"><b>$no.</b> ".e($a['judul']).'</a>';
        // Daftar yang menempel pada kalimat pengantar perlu baris kosong supaya dikenali sebagai daftar.
        $md = preg_replace('/^(?!\s*(?:-|\d+\.)\s)(.+)\n(?=(?:-|\d+\.)\s)/m', "$1\n\n", $a['isi']);
        $badan .= "<section id=\"t$no\"><h4><span>$no</span>".e($a['judul']).'</h4>'
            .Illuminate\Support\Str::markdown($md, ['html_input' => 'escape']).'</section>';
    }
}
$logo = base64_encode((string) file_get_contents("$akar/public/ikon/wali-logo.png"));
$tahun = date('Y');

$html = <<<HTML
<!doctype html><html lang="id"><head><meta charset="utf-8"><title>FAQ SANAD Wali</title><style>
@page { size: A4; margin: 16mm 16mm 18mm; @bottom-center { content: "FAQ SANAD Wali  ·  halaman " counter(page) " dari " counter(pages); font: 8.5pt "Segoe UI", Arial; color: #64748b; } }
* { box-sizing: border-box } body { margin: 0; font: 11pt/1.55 "Segoe UI", Arial, sans-serif; color: #1e293b }
.kepala { text-align: center } .kepala img { height: 30mm } .kepala h1 { margin: 3mm 0 0; font-size: 23pt; line-height: 1.2; color: #1e4a9b }
.kepala p { margin: 1mm 0 0; color: #475569 }
.salam { margin: 6mm 0 5mm; padding: 4mm 6mm; border: 1px solid #bfdbfe; border-radius: 3mm; background: #eff6ff }
.daftar h3 { margin: 4mm 0 1mm; font-size: 11pt; color: #1e4a9b } .daftar a { display: block; padding: .6mm 0 .6mm 8mm; text-indent: -8mm; color: #1e293b; text-decoration: none } .daftar b { display: inline-block; width: 8mm; text-indent: 0; color: #64748b }
.isi { break-before: page } .bagian { margin: 7mm 0 4mm; padding-bottom: 1.5mm; border-bottom: 2px solid #1e4a9b; font-size: 15pt; color: #1e4a9b; break-after: avoid } .isi .bagian:first-child { margin-top: 0 }
section { margin: 0 0 6mm; break-inside: avoid } h4 { display: flex; gap: 3mm; margin: 0 0 2mm; font-size: 12.5pt; line-height: 1.35; color: #0f172a; break-after: avoid }
h4 span { flex: 0 0 7.5mm; height: 7.5mm; border-radius: 50%; background: #1e4a9b; color: #fff; font-size: 10pt; line-height: 7.5mm; text-align: center }
section > :not(h4) { margin-left: 10.5mm } p { margin: 0 0 2mm } ul, ol { margin: 0 0 2mm; padding-left: 5.5mm } li { margin: .8mm 0 }
.penutup { margin-top: 8mm; padding: 4mm 6mm; border-radius: 3mm; background: #f1f5f9; break-inside: avoid }
</style></head><body>
<div class="kepala"><img src="data:image/png;base64,$logo" alt=""><h1>Pertanyaan yang Sering Diajukan</h1><p>Aplikasi SANAD Wali · Al Wafi International Islamic Boarding School</p></div>
<div class="salam">Assalamu'alaikum warahmatullahi wabarakatuh.<br>Bapak/Ibu wali santri yang kami hormati, berikut jawaban atas pertanyaan yang sering kami terima tentang SANAD Wali. Aplikasi masih dalam tahap uji coba, sehingga sebagian fitur mungkin belum bisa digunakan.</div>
<div class="daftar">$daftar</div><div class="isi">$badan
<div class="penutup">Jawaban ini juga tersedia di aplikasi, pada halaman <b>Bantuan</b>. Terima kasih atas kepercayaan dan kerja sama Bapak/Ibu. Jazakumullahu khairan.</div></div>
</body></html>
HTML;

$sementara = sys_get_temp_dir().DIRECTORY_SEPARATOR.'faq-sanad-wali.html';
file_put_contents($sementara, $html);
$pdf = __DIR__.DIRECTORY_SEPARATOR.'FAQ-SANAD-Wali.pdf';
exec('"'.$chrome.'" --headless --disable-gpu --no-pdf-header-footer --print-to-pdf="'.$pdf.'" "file:///'.str_replace('\\', '/', $sementara).'" 2>&1', $keluar, $kode);
unlink($sementara);
echo $kode === 0 && is_file($pdf) ? "$no pertanyaan → $pdf\n" : "GAGAL ($kode)\n".implode("\n", $keluar)."\n";
