<?php
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

session_start();

if (!isset($_SESSION["user_id"], $_SESSION["username"], $_SESSION["role"])) {
    header("Location: labalaba.html");
    exit;
}

if ($_SESSION["role"] !== "user") {
    http_response_code(403);
    exit("Akses ditolak. Halaman ini hanya untuk pengguna.");
}

$username = $_SESSION["username"];
$safeUsername = htmlspecialchars($username, ENT_QUOTES, "UTF-8");
$safeInitial = htmlspecialchars(strtoupper(substr($username, 0, 1)), ENT_QUOTES, "UTF-8");
$styleVersion = filemtime(__DIR__ . DIRECTORY_SEPARATOR . "mystyle.css");
$scriptVersion = filemtime(__DIR__ . DIRECTORY_SEPARATOR . "dashboard.js");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard User | Labalabmerah</title>
    <link rel="stylesheet" href="mystyle.css?v=<?php echo $styleVersion; ?>">
</head>
<body class="dashboard-page">
    <div class="dashboard-shell">
        <aside class="dashboard-sidebar" id="dashboardSidebar" aria-label="Navigasi dashboard">
            <a class="dashboard-brand" href="#dashboard">
                <span class="dashboard-logo-mark">
                    <img src="imagesss/spider.png" alt="">
                </span>
                <span>
                    <strong>Labalabmerah</strong>
                    <small>ruang sehatmu</small>
                </span>
            </a>

            <p class="sidebar-caption">MENU UTAMA</p>
            <nav class="sidebar-navigation">
                <a class="sidebar-link is-active" href="#dashboard">
                    <span class="sidebar-icon">⌂</span><span>Dashboard</span>
                </a>
                <a class="sidebar-link" href="#profile">
                    <span class="sidebar-icon">♡</span><span>Profil Saya</span>
                </a>
                <a class="sidebar-link" href="#sugar-tracker">
                    <span class="sidebar-icon">◉</span><span>Pantau Gula</span>
                </a>
                <a class="sidebar-link" href="spider_food_scanner.php">
                    <span class="sidebar-icon scanner-nav-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" focusable="false">
                            <path d="M4 7.5h3l1.5-2h7l1.5 2h3A1.5 1.5 0 0 1 21.5 9v9a1.5 1.5 0 0 1-1.5 1.5H4A1.5 1.5 0 0 1 2.5 18V9A1.5 1.5 0 0 1 4 7.5Z"/>
                            <circle cx="12" cy="13" r="3.5"/>
                        </svg>
                    </span>
                    <span>Spider Food Scanner</span>
                </a>
                <a class="sidebar-link" href="#history">
                    <span class="sidebar-icon">▤</span><span>Riwayat Konsumsi</span>
                </a>
                <a class="sidebar-link" href="#statistics">
                    <span class="sidebar-icon">▥</span><span>Statistik</span>
                </a>
                <a class="sidebar-link" href="#education">
                    <span class="sidebar-icon">▧</span><span>Edukasi</span>
                </a>
            </nav>

            <div class="sidebar-companion-note">
                <span class="note-spider">🕷️</span>
                <p>Langkah kecilmu tetap berarti. Spider selalu menyemangati!</p>
            </div>

            <form class="sidebar-logout-form" action="logout.php" method="post">
                <button class="sidebar-logout" type="submit">
                    <span class="sidebar-icon">↪</span><span>Logout</span>
                </button>
            </form>
        </aside>

        <button class="sidebar-backdrop" id="sidebarBackdrop" type="button" aria-label="Tutup menu" hidden></button>

        <div class="dashboard-main">
            <header class="mobile-dashboard-header">
                <button class="sidebar-toggle" id="sidebarToggle" type="button" aria-label="Buka menu" aria-controls="dashboardSidebar" aria-expanded="false">
                    <span></span><span></span><span></span>
                </button>
                <a class="mobile-brand" href="#dashboard">
                    <span>🕷️</span>
                    <strong>Labalabmerah</strong>
                </a>
                <span class="mobile-user-initial"><?php echo $safeInitial; ?></span>
            </header>

            <main class="dashboard-content">
                <header class="dashboard-page-header" id="dashboard">
                    <div>
                        <p class="eyebrow">RUANG SEHATMU</p>
                        <h1>Hai, <?php echo $safeUsername; ?>! <span>🍓</span></h1>
                        <p class="dashboard-subtitle">Rawat kebiasaan baikmu, satu langkah kecil setiap hari.</p>
                    </div>
                    <div class="today-chip">
                        <span class="today-chip-icon">☀</span>
                        <span id="currentDateLabel">Hari ini</span>
                    </div>
                </header>

                <section class="welcome-banner" aria-labelledby="welcomeTitle">
                    <div class="welcome-copy">
                        <span class="welcome-kicker">SMALL STEPS, SWEET PROGRESS</span>
                        <h2 id="welcomeTitle">Perjalanan sehatmu dimulai dari sini.</h2>
                        <p>Catat pilihanmu, kenali kebiasaanmu, dan rayakan setiap progres kecil.</p>
                        <a class="welcome-link" href="#sugar-tracker">Jelajahi dashboard <span aria-hidden="true">→</span></a>
                    </div>
                    <div class="welcome-art" aria-hidden="true">
                        <span class="welcome-sparkle sparkle-one">✦</span>
                        <span class="welcome-sparkle sparkle-two">✧</span>
                        <div class="welcome-spider-halo">
                            <img src="imagesss/spider.png" alt="">
                        </div>
                        <span class="welcome-bubble">Kamu hebat! ♡</span>
                    </div>
                </section>

                <section class="scanner-promo" aria-labelledby="scannerPromoTitle">
                    <div class="scanner-promo-copy">
                        <span class="scanner-promo-kicker">KENALI ISI PIRINGMU</span>
                        <h2 id="scannerPromoTitle">Spider Food Scanner</h2>
                        <p>Ambil foto atau pilih gambar makananmu untuk memulai perjalanan mengenal pilihanmu.</p>
                        <a class="scanner-promo-link" href="spider_food_scanner.php">
                            Scan Makanan Sekarang <span aria-hidden="true">→</span>
                        </a>
                    </div>
                    <div class="scanner-promo-art" aria-hidden="true">
                        <span class="scanner-promo-sparkle sparkle-a">✦</span>
                        <span class="scanner-promo-sparkle sparkle-b">✧</span>
                        <div class="scanner-promo-mascot">
                            <img src="imagesss/spider.png" alt="">
                        </div>
                        <span class="scanner-promo-heart">♡</span>
                    </div>
                </section>

                <section class="profile-strip dashboard-card" id="profile" aria-label="Profil pengguna">
                    <div class="profile-avatar"><?php echo $safeInitial; ?></div>
                    <div class="profile-copy">
                        <span>PROFIL SAYA</span>
                        <strong><?php echo $safeUsername; ?></strong>
                    </div>
                    <span class="profile-role">Sugar Fighter</span>
                </section>

                <section class="dashboard-section" aria-labelledby="summaryTitle">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow">RINGKASAN</p>
                            <h2 id="summaryTitle">Health snapshot</h2>
                        </div>
                        <span class="section-note">Data akan terisi dari catatanmu</span>
                    </div>

                    <div class="summary-grid">
                        <article class="summary-card dashboard-card">
                            <span class="summary-icon icon-pink">◉</span>
                            <p>Konsumsi hari ini</p>
                            <strong>Belum tercatat</strong>
                            <span class="summary-footnote">Mulai dengan satu catatan kecil</span>
                        </article>
                        <article class="summary-card dashboard-card">
                            <span class="summary-icon icon-rose-soft">◎</span>
                            <p>Target harian</p>
                            <strong>Belum diatur</strong>
                            <span class="summary-footnote">Target personal akan tampil di sini</span>
                        </article>
                        <article class="summary-card dashboard-card">
                            <span class="summary-icon icon-rose-muted">♧</span>
                            <p>Riwayat mingguan</p>
                            <strong>Belum tersedia</strong>
                            <span class="summary-footnote">Pola akan tampil setelah ada catatan</span>
                        </article>
                        <article class="summary-card dashboard-card">
                            <span class="summary-icon icon-rose">✦</span>
                            <p>Spider streak</p>
                            <strong>Belum tersedia</strong>
                            <span class="summary-footnote">Catatan konsistenmu akan dihitung</span>
                        </article>
                    </div>
                </section>

                <section class="dashboard-section" aria-label="Pantauan gula dan konsistensi">
                    <div class="tracker-grid">
                        <article class="tracker-card dashboard-card" id="sugar-tracker">
                            <div class="section-heading compact-heading">
                                <div>
                                    <p class="eyebrow">PANTAU GULA</p>
                                    <h2>Sugar intake tracker</h2>
                                </div>
                                <span class="card-icon-bubble">🥤</span>
                            </div>
                            <div class="tracker-empty-state">
                                <span class="empty-illustration">🍓</span>
                                <h3>Belum ada catatan hari ini</h3>
                                <p>Ringkasan konsumsi gula akan muncul di sini setelah kamu mulai mencatat.</p>
                            </div>
                            <div class="tracker-legend">
                                <span><i class="legend-dot legend-pink"></i> Konsumsi</span>
                                <span><i class="legend-dot legend-pale"></i> Sisa target</span>
                            </div>
                        </article>

                        <article class="streak-card dashboard-card" aria-labelledby="streakTitle">
                            <div class="streak-topline">
                                <span class="streak-icon">🕷️</span>
                                <span class="streak-label">KEBIASAAN BAIK</span>
                            </div>
                            <h2 id="streakTitle">Spider streak</h2>
                            <div class="streak-count">
                                <strong>—</strong>
                                <span>hari konsisten</span>
                            </div>
                            <p class="streak-message">Catat konsumsi gula untuk mulai membangun streak pertamamu.</p>
                            <div class="streak-calendar-heading">
                                <strong id="streakMonthLabel">Kalender aktivitas</strong>
                                <span>Belum ada catatan</span>
                            </div>
                            <div class="streak-calendar" id="streakCalendar" aria-label="Kalender bulan ini, belum ada aktivitas tercatat"></div>
                            <div class="streak-achievement">
                                <span>🏅</span>
                                <p><strong>Pencapaian menantimu</strong><br>Mulai dari satu hari yang konsisten.</p>
                            </div>
                        </article>
                    </div>
                </section>

                <section class="dashboard-section" id="statistics" aria-labelledby="statisticsTitle">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow">KENALI POLAMU</p>
                            <h2 id="statisticsTitle">Statistik konsumsi gula</h2>
                        </div>
                        <span class="section-note">Grafik akan tersedia setelah ada catatan</span>
                    </div>
                    <article class="chart-card dashboard-card">
                        <div class="chart-card-heading">
                            <div>
                                <h3>Perjalanan konsumsi</h3>
                                <p>Ringkasan catatan dari waktu ke waktu</p>
                            </div>
                            <span class="chart-period">Belum ada data</span>
                        </div>
                        <div class="chart-empty-state">
                            <div class="chart-grid-lines" aria-hidden="true"></div>
                            <div class="chart-empty-message">
                                <span>📈</span>
                                <strong>Grafikmu akan tumbuh di sini</strong>
                                <p>Belum ada data konsumsi untuk ditampilkan.</p>
                            </div>
                        </div>
                    </article>
                </section>

                <section class="dashboard-section" id="history" aria-labelledby="historyTitle">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow">CATATANMU</p>
                            <h2 id="historyTitle">Riwayat konsumsi</h2>
                        </div>
                        <a class="text-link" href="#sugar-tracker">Pantau gula <span aria-hidden="true">→</span></a>
                    </div>
                    <article class="history-empty dashboard-card">
                        <span class="history-empty-icon">📝</span>
                        <div>
                            <h3>Belum ada riwayat</h3>
                            <p>Catatan konsumsi yang kamu simpan akan tersusun rapi di sini.</p>
                        </div>
                    </article>
                </section>

                <section class="dashboard-section" aria-label="Edukasi dan tips sehat">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow">TEMAN PERJALANANMU</p>
                            <h2>Belajar sedikit demi sedikit</h2>
                        </div>
                    </div>
                    <div class="learning-grid">
                        <article class="learning-card education-card dashboard-card" id="education">
                            <span class="learning-icon">📚</span>
                            <p class="eyebrow">EDUKASI</p>
                            <h3>Kenali gula dengan lebih baik</h3>
                            <p>Artikel edukasi akan ditampilkan di sini setelah tersedia.</p>
                            <span class="learning-status">Konten segera hadir</span>
                        </article>
                        <article class="learning-card tips-card dashboard-card" id="tips">
                            <span class="learning-icon">🍓</span>
                            <p class="eyebrow">TIPS SEHAT</p>
                            <h3>Pilihan kecil, dampak berarti</h3>
                            <p>Tips sehat pilihanmu akan dikumpulkan di bagian ini.</p>
                            <span class="learning-status">Konten segera hadir</span>
                        </article>
                    </div>
                </section>

                <footer class="dashboard-footer">
                    <span>Made with care by Labalabmerah</span>
                    <span>Small Steps, Sweet Progress <b>♥</b></span>
                </footer>
            </main>
        </div>
    </div>

    <section class="assistant-panel" id="assistantPanel" aria-label="Spider Assistant" hidden>
        <header class="assistant-header">
            <div class="assistant-avatar">
                <img src="imagesss/spider.png" alt="">
                <span class="assistant-mood" id="assistantMood" aria-hidden="true">😊</span>
            </div>
            <div class="assistant-title">
                <strong>Spider Assistant</strong>
                <span><i></i> Siap menyemangati</span>
            </div>
            <button class="assistant-close" id="assistantClose" type="button" aria-label="Tutup Spider Assistant">×</button>
        </header>
        <div class="assistant-messages" id="assistantMessages" role="log" aria-live="polite">
            <div class="chat-message assistant-message">
                Hai, <?php echo $safeUsername; ?>! Yuk, lanjutkan perjalanan sehatmu! 🕷️
            </div>
        </div>
        <div class="assistant-quick-prompts">
            <p>Pilih obrolan</p>
            <button type="button" data-question="Beri aku motivasi" data-answer="Kamu tidak perlu sempurna. Pilihan baik yang kamu buat hari ini sudah berarti!">
                <span>✨</span> Beri aku motivasi
            </button>
            <button type="button" data-question="Tips memilih minuman" data-answer="Coba bandingkan kandungan gula pada label, lalu pilih minuman yang lebih sesuai dengan kebutuhanmu.">
                <span>🥤</span> Tips memilih minuman
            </button>
            <button type="button" data-question="Ingatkan aku untuk mencatat" data-answer="Siap! Luangkan sebentar untuk mencatat konsumsi hari ini. Langkah kecil membantumu mengenali pola.">
                <span>📝</span> Ingatkan aku mencatat
            </button>
        </div>
        <p class="assistant-disclaimer">Pesan siap pakai · bukan saran medis</p>
    </section>

    <button class="spider-fab" id="spiderAssistantToggle" type="button" aria-label="Buka Spider Assistant" aria-controls="assistantPanel" aria-expanded="false">
        <img src="imagesss/spider.png" alt="">
        <span class="floating-mood" id="floatingMood" aria-hidden="true">♡</span>
    </button>

    <script src="dashboard.js?v=<?php echo $scriptVersion; ?>"></script>
</body>
</html>
