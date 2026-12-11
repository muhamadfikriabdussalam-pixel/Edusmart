<?php

declare(strict_types=1);

/**
 * Seeds the 6 locked EcoLens Knowledge Base categories and curated initial
 * Knowledge Documents with verified licenses & source attributions.
 *
 * Usage: php database/seeds/seed_ai_knowledge.php
 */

$rootDir = dirname(__DIR__, 2);
require_once $rootDir . '/backend/vendor/autoload.php';

use EduSmart\helpers\EnvLoader;
use EduSmart\services\Database;

EnvLoader::load($rootDir . '/backend/.env');
$dbConfig = require $rootDir . '/backend/config/database.php';
$pdo = Database::connect($dbConfig);

$ecolensCategories = [
    [
        'category_key' => 'cardboard',
        'display_name' => 'Karton / Kardus (Cardboard)',
        'definition' => 'Sampah kemasan berbahan serat selulosa berlapis (corrugated board atau paperboard tebal) seperti boks pengiriman, kardus makanan kering, dan karton lipat.',
        'characteristics' => 'Kaku atau bergelombang di bagian tengah, mudah menyerap air dan minyak, serta sangat layak didaur ulang jika dalam kondisi kering dan bersih.',
        'examples' => ['Kardus paket ekspedisi', 'Boks sereal/sepatu', 'Kotak karton minuman kering', 'Karton bergelombang'],
        'environmental_impact' => 'Daur ulang kardus mengurangi penebangan pohon, menghemat energi produksi pulp baru, dan mencegah penumpukan gas metana di TPA.',
        'sorting_guide' => 'Keluarkan sisa plastik/busa pengisi, lepaskan lakban berlebih bila memungkinkan, pipihkan kardus, lalu masukkan ke wadah sampah kertas/kardus kering.',
        'management_recommendation' => 'Simpan terpisah dari sampah basah agar tidak berjamur; serahkan ke bank sampah atau pengepul daur ulang kertas.',
        'educational_tips' => 'Kardus yang terkena minyak berat (misalnya noda minyak pizza tebal) sulit didaur ulang dan perlu dipisahkan bagian bersihnya.',
        'source_reference' => 'KLHK RI — Panduan Pemilahan Sampah Rumah Tangga & Sekolah; US EPA Paper Recycling Basics',
    ],
    [
        'category_key' => 'glass',
        'display_name' => 'Kaca (Glass)',
        'definition' => 'Sampah material anorganik transparan atau berwarna berbahan dasar pasir silika yang dilebur, seperti botol minuman, toples selai, dan wadah kaca.',
        'characteristics' => 'Keras, kedap air, tidak terurai secara biologis, tajam bila pecah, dan dapat didaur ulang berulang kali tanpa penurunan kualitas material.',
        'examples' => ['Botol kaca minuman/kecap', 'Toples selai kaca', 'Botol sirup kaca', 'Wadah kosmetik kaca'],
        'environmental_impact' => 'Kaca tidak terurai selama ribuan tahun di lingkungan. Mendaur ulang pecahan kaca (cullet) menghemat suhu peleburan serta bahan baku pasir silika.',
        'sorting_guide' => 'Bilas sisa makanan/minuman, lepaskan tutup logam atau plastik secara terpisah, dan hindari mencampur dengan pecahan keramik/cermin karena titik lelehnya berbeda.',
        'management_recommendation' => 'Bungkus rapat pecahan kaca dengan kertas tebal atau kardus berlabel peringatan sebelum diserahkan ke pengelola sampah/bank sampah.',
        'educational_tips' => 'Jangan membuang bola lampu neon atau kaca jendela berpelapis ke tempat botol kaca rumah tangga karena mengandung bahan tambahan khusus.',
        'source_reference' => 'KLHK RI — Modul Bank Sampah Edukatif; Glass Packaging Institute Recycling Guidelines',
    ],
    [
        'category_key' => 'metal',
        'display_name' => 'Logam (Metal)',
        'definition' => 'Sampah kemasan berbahan aluminium, besi, atau timah (tinplate), terutama kaleng minuman, kaleng makanan, dan wadah aerosol kosong.',
        'characteristics' => 'Kuat, tahan lama, menghantarkan panas/listrik, tidak membusuk, serta memiliki nilai ekonomis tinggi di rantai daur ulang.',
        'examples' => ['Kaleng minuman aluminium', 'Kaleng susu/sarden', 'Aluminium foil bersih', 'Tutup botol logam'],
        'environmental_impact' => 'Daur ulang kaleng aluminium menghemat hingga 95% energi dibanding menambang dan memproses bijih bauksit baru.',
        'sorting_guide' => 'Kosongkan dan bilas kaleng makanan/minuman agar tidak mengundang hama atau bau, lalu tekan secukupnya jika aman dan tidak bersisi tajam.',
        'management_recommendation' => 'Kumpulkan dalam wadah sampah anorganik terpilah untuk disetorkan ke bank sampah atau fasilitas daur ulang logam.',
        'educational_tips' => 'Wadah logam bertekanan (aerosol/cat semprot) harus benar-benar kosong dan tidak boleh ditusuk atau dibakar.',
        'source_reference' => 'US EPA Aluminum & Steel Can Recycling; Panduan Bank Sampah KLHK',
    ],
    [
        'category_key' => 'paper',
        'display_name' => 'Kertas (Paper)',
        'definition' => 'Sampah berbahan serat selulosa tipis seperti kertas HVS tulis, buku catatan, koran, majalah, brosur, dan amplop kertas.',
        'characteristics' => 'Ringan, mudah terlipat dan sobek, cepat rusak bila terkena cairan atau kotoran organik, mudah didaur ulang ketika tetap kering.',
        'examples' => ['Kertas HVS bekas ujian/tugas', 'Koran dan majalah', 'Buku tulis lama', 'Brosur dan amplop kertas'],
        'environmental_impact' => 'Satu ton kertas daur ulang menyelamatkan sekitar 17 pohon dewasa, menghemat ribuan liter air, serta menekan emisi karbon pembuatan kertas.',
        'sorting_guide' => 'Pisahkan dari klip logam besar, sampul plastik laminasi, atau tisu bekas yang sudah basah/kotor; simpan rata dalam tempat sampah khusus kertas.',
        'management_recommendation' => 'Gunakan kedua sisi kertas terlebih dahulu (reuse) sebelum menyetor tumpukan kertas kering ke bank sampah sekolah.',
        'educational_tips' => 'Tisu toilet, kertas minyak gorengan, dan struk thermal berlapis bahan kimia tidak termasuk kertas daur ulang standar.',
        'source_reference' => 'KLHK RI — Gerakan Peduli dan Berbudaya Lingkungan Hidup di Sekolah (Adiwiyata)',
    ],
    [
        'category_key' => 'plastic',
        'display_name' => 'Plastik (Plastic)',
        'definition' => 'Sampah polimer sintetis seperti botol air mineral (PET), jerigen/botol sampo (HDPE), wadah makanan (PP), serta kemasan plastik sekali pakai.',
        'characteristics' => 'Ringan, lentur atau kaku tergantung jenis resin (kode 1–7), kedap air, sangat lambat terurai di alam, dan berisiko terpecah menjadi mikroplastik.',
        'examples' => ['Botol air mineral PET (#1)', 'Botol deterjen HDPE (#2)', 'Gelas/kotak makanan PP (#5)', 'Kantong plastik bersih'],
        'environmental_impact' => 'Limbah plastik yang bocor ke sungai dan laut merusak ekosistem air, menyumbat drainase, dan mencemari rantai pangan sebagai mikroplastik.',
        'sorting_guide' => 'Kosongkan cairan, bilas ringan bila ada sisa makanan, pipihkan botol untuk menghemat ruang, dan pilah berdasarkan jenis botol vs kemasan multilayer.',
        'management_recommendation' => 'Kurangi plastik sekali pakai dengan membawa tumbler dan kotak makan; setorkan botol PET/HDPE bersih ke bank sampah atau fasilitas daur ulang.',
        'educational_tips' => 'Periksa simbol segitiga kode daur ulang (#1 PET dan #2 HDPE paling mudah didaur ulang di sebagian besar bank sampah Indonesia).',
        'source_reference' => 'UNEP Single-Use Plastics Roadmap; KLHK — Panduan Pengelolaan Sampah Plastik Sekolah',
    ],
    [
        'category_key' => 'trash',
        'display_name' => 'Sampah Residu / Lainnya (Trash)',
        'definition' => 'Sampah campuran, kemasan berlapis ganda (multilayer foil/plastik), tisu kotor, popok, puntung rokok, atau material yang saat ini belum bernilai daur ulang maupun kompos.',
        'characteristics' => 'Heterogen, sering terkontaminasi sisa makanan/lemak/cairan, sulit dipisahkan antar material penyusunnya.',
        'examples' => ['Sachet kemasan kopi/mi instan berlapis', 'Tisu bekas berminyak', 'Styrofoam kotor', 'Plester atau masker sekali pakai bersih-terbungkus'],
        'environmental_impact' => 'Sampah residu berakhir di TPA sehingga mempercepat penuhnya lahan urug; membakarnya secara terbuka menghasilkan dioksin dan asap berbahaya.',
        'sorting_guide' => 'Pastikan sampah daur ulang (kertas, botol bersih, logam, kaca) dan sampah organik tidak tercampur masuk ke tempat sampah residu.',
        'management_recommendation' => 'Kurangi timbulan residu dengan memilih produk isi ulang atau minim kemasan sachet; buang residu dalam kantong tertutup ke pengangkutan sampah resmi.',
        'educational_tips' => 'Kemasan sachet bersih tertentu dapat dikelola melalui program ecobrick atau mitra pengolahan khusus jika tersedia di sekolah.',
        'source_reference' => 'UU No. 18 Tahun 2008 tentang Pengelolaan Sampah; Panduan Pemilahan 3R Sekolah KLHK',
    ],
];

$stmtEco = $pdo->prepare('
    INSERT INTO ecolens_knowledge_base (
        category_key, display_name, definition, characteristics, examples,
        environmental_impact, sorting_guide, management_recommendation,
        educational_tips, source_reference, version, status
    ) VALUES (
        :category_key, :display_name, :definition, :characteristics, :examples::jsonb,
        :environmental_impact, :sorting_guide, :management_recommendation,
        :educational_tips, :source_reference, \'1.0\', \'published\'
    )
    ON CONFLICT (category_key) DO UPDATE SET
        display_name = EXCLUDED.display_name,
        definition = EXCLUDED.definition,
        characteristics = EXCLUDED.characteristics,
        examples = EXCLUDED.examples,
        environmental_impact = EXCLUDED.environmental_impact,
        sorting_guide = EXCLUDED.sorting_guide,
        management_recommendation = EXCLUDED.management_recommendation,
        educational_tips = EXCLUDED.educational_tips,
        source_reference = EXCLUDED.source_reference,
        status = \'published\',
        updated_at = NOW()
');

foreach ($ecolensCategories as $cat) {
    $stmtEco->execute([
        'category_key' => $cat['category_key'],
        'display_name' => $cat['display_name'],
        'definition' => $cat['definition'],
        'characteristics' => $cat['characteristics'],
        'examples' => json_encode($cat['examples'], JSON_UNESCAPED_UNICODE),
        'environmental_impact' => $cat['environmental_impact'],
        'sorting_guide' => $cat['sorting_guide'],
        'management_recommendation' => $cat['management_recommendation'],
        'educational_tips' => $cat['educational_tips'],
        'source_reference' => $cat['source_reference'],
    ]);
}

// Curated initial Knowledge Documents (with clear source & license)
$knowledgeDocs = [
    [
        'title' => 'Prinsip 3R (Reduce, Reuse, Recycle) di Lingkungan Sekolah',
        'source_name' => 'Panduan Edukasi Lingkungan EduSmart (adaptasi KLHK Adiwiyata)',
        'source_url' => 'https://www.menlhk.go.id/',
        'author_publisher' => 'Tim Kurikulum EduSmart / Referensi KLHK RI',
        'license' => 'Public Domain / EduSmart Internal Educational License',
        'category' => 'Waste Management',
        'raw_content' => <<<TEXT
Pengelolaan sampah di sekolah bertumpu pada hierarki 3R: Reduce (mengurangi), Reuse (menggunakan ulang), dan Recycle (mendaur ulang).

1. Reduce (Mengurangi): Langkah paling efektif sebelum sampah tercipta. Siswa dan guru dianjurkan membawa botol minum ulang (tumbler), wadah bekal pribadi, mencetak dokumen secara dua sisi, dan menghindari kemasan sekali pakai seperti sedotan atau kantong plastik.
2. Reuse (Menggunakan Ulang): Memanfaatkan barang yang masih layak sebelum dibuang, seperti menggunakan kembali botol kaca untuk wadah alat tulis, memakai bagian belakang kertas cetak untuk catatan belajar, dan menyumbangkan buku pelajaran lama.
3. Recycle (Mendaur Ulang): Mengolah material terpilah yang bersih seperti kardus, kertas HVS, kaleng aluminium, botol PET (#1), botol HDPE (#2), dan botol kaca menjadi bahan baku baru melalui Bank Sampah Sekolah. Sampah basah atau residu harus dipisahkan agar tidak mencemari bahan daur ulang.
TEXT
    ],
    [
        'title' => 'Panduan Pemilahan Enam Kategori Sampah EcoLens AI',
        'source_name' => 'Dokumentasi EduSmart Waste Sorting & TrashNet Taxonomy',
        'source_url' => 'https://github.com/garythung/trashnet',
        'author_publisher' => 'EduSmart Curriculum Team',
        'license' => 'MIT / EduSmart Educational Material',
        'category' => 'Waste Sorting',
        'raw_content' => <<<TEXT
EcoLens AI membantu pengguna mengidentifikasi enam kategori utama sampah: Cardboard (kardus), Glass (kaca), Metal (logam), Paper (kertas), Plastic (plastik), dan Trash (residu).

- Cardboard (Kardus): Pastikan kardus tetap kering, keluarkan bantalan plastik di dalam paket, dan pipihkan sebelum disimpan di tempat sampah kertas/kardus.
- Glass (Kaca): Bilas botol atau toples kaca agar bebas sisa makanan. Bungkus pecahan kaca tajam dengan kertas koran tebal berlabel peringatan.
- Metal (Logam): Kaleng minuman aluminium bernilai daur ulang sangat tinggi karena pengolahannya menghemat hingga 95% energi dibanding produksi aluminium baru dari bauksit.
- Paper (Kertas): Kertas tulis, koran, dan buku bekas hanya dapat didaur ulang apabila tetap kering serta tidak terkontaminasi minyak berat.
- Plastic (Plastik): Periksa kode resin pada kemasan (#1 PET pada botol air mineral dan #2 HDPE pada botol detergen paling mudah didaur ulang). Kosongkan cairan terlebih dahulu.
- Trash (Residu): Kemasan sachet multilayer, tisu kotor, dan materi tercampur yang belum dapat didaur ulang dibuang ke wadah residu tertutup agar tidak mengotori sampah bersih lainnya.
TEXT
    ],
    [
        'title' => 'Dampak Lingkungan Sampah Plastik dan Pengelolaan Bank Sampah',
        'source_name' => 'Ringkasan Edukasi Lingkungan Hidup & Bank Sampah',
        'source_url' => 'https://www.unep.org/',
        'author_publisher' => 'EduSmart Environmental Literacy Series',
        'license' => 'CC BY 4.0 Adaptation / Educational Use',
        'category' => 'Environment',
        'raw_content' => <<<TEXT
Sampah plastik membutuhkan waktu ratusan tahun untuk terdegradasi dan dapat terpecah menjadi mikroplastik yang mencemari sungai, tanah, serta rantai makanan perairan. Selain mengurangi konsumsi plastik sekali pakai, partisipasi siswa dalam Bank Sampah Sekolah membantu mengubah sampah terpilah menjadi tabungan poin atau nilai ekonomi.

Langkah berpartisipasi di Bank Sampah Sekolah:
1. Pisahkan sampah dari rumah atau kelas sesuai jenis (plastik botol bersih, kertas/kardus kering, kaleng logam, dan botol kaca).
2. Pastikan kondisi sampah bersih dan kering agar tidak menimbulkan bau dan menjaga kualitas bahan daur ulang.
3. Catatkan setoran melalui petugas Bank Sampah sekolah dan pantau poin edukasi ramah lingkungan yang Anda kumpulkan di aplikasi EduSmart.
TEXT
    ],
    [
        'title' => 'Dasar Penggunaan Smart Attendance dan Etika Privasi Biometrik EduSmart',
        'source_name' => 'Dokumentasi Kebijakan Akademik & Biometrik EduSmart',
        'source_url' => null,
        'author_publisher' => 'EduSmart Governance Team',
        'license' => 'EduSmart Internal Documentation License',
        'category' => 'Basic Knowledge',
        'raw_content' => <<<TEXT
Smart Attendance di EduSmart menggunakan pencatatan kehadiran terpadu dengan 5 status resmi: present (hadir), late (terlambat), absent (tanpa keterangan), excused (izin), dan sick (sakit).

Ketentuan privasi biometrik Smart Attendance:
1. Pengenalan wajah bersifat pendukung verifikasi dan tidak pernah bersifat wajib. Siswa atau orang tua/wali wajib memberikan persetujuan biometrik secara eksplisit sebelum data wajah didaftarkan.
2. Persetujuan biometrik dapat ditarik kapan saja melalui menu Profil atau permintaan kepada Admin, yang secara otomatis mencabut template biometrik aktif siswa.
3. Hasil pemindaian wajah selalu membutuhkan verifikasi guru sebelum disimpan sebagai catatan kehadiran resmi. Jika siswa tidak mengikuti pemindaian wajah atau kondisi pencahayaan kurang baik, guru dapat menggunakan presensi manual.
TEXT
    ],
];

$findDocStmt = $pdo->prepare('SELECT id FROM knowledge_documents WHERE title = :title LIMIT 1');
$insertDocStmt = $pdo->prepare('
    INSERT INTO knowledge_documents (
        title, source_name, source_url, author_publisher, license,
        category, version, validation_status, raw_content, approved_at
    ) VALUES (
        :title, :source_name, :source_url, :author_publisher, :license,
        :category, \'1.0\', \'approved\', :raw_content, NOW()
    )
    RETURNING id
');

$docIds = [];
foreach ($knowledgeDocs as $doc) {
    $findDocStmt->execute(['title' => $doc['title']]);
    $existingId = $findDocStmt->fetchColumn();
    if ($existingId !== false) {
        $docIds[] = (string) $existingId;
        continue;
    }
    $insertDocStmt->execute([
        'title' => $doc['title'],
        'source_name' => $doc['source_name'],
        'source_url' => $doc['source_url'],
        'author_publisher' => $doc['author_publisher'],
        'license' => $doc['license'],
        'category' => $doc['category'],
        'raw_content' => $doc['raw_content'],
    ]);
    $docIds[] = (string) $insertDocStmt->fetchColumn();
}

echo json_encode([
    'ecolens_categories_seeded' => count($ecolensCategories),
    'knowledge_document_ids' => $docIds,
], JSON_PRETTY_PRINT) . PHP_EOL;
