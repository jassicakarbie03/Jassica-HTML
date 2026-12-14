<?php
session_start();

if (!isset($_SESSION["user_id"], $_SESSION["username"], $_SESSION["role"])) {
    header("Location: labalaba.html");
    exit;
}

if ($_SESSION["role"] !== "user") {
    http_response_code(403);
    exit("Akses ditolak. Halaman ini hanya untuk pengguna.");
}

if (!isset($_SESSION["scanner_csrf_token"]) ||
    !is_string($_SESSION["scanner_csrf_token"])) {
    $_SESSION["scanner_csrf_token"] = bin2hex(random_bytes(32));
}

$csrfToken = htmlspecialchars($_SESSION["scanner_csrf_token"], ENT_QUOTES, "UTF-8");
$safeUsername = htmlspecialchars($_SESSION["username"], ENT_QUOTES, "UTF-8");
$scannerStorageScope = hash("sha256", "labalabmerah:" . (string) $_SESSION["user_id"]);
$styleVersion = filemtime(__DIR__ . DIRECTORY_SEPARATOR . "mystyle.css");
$scriptVersion = filemtime(__DIR__ . DIRECTORY_SEPARATOR . "scanner.js");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#FFF1F5">
    <meta name="csrf-token" content="<?php echo $csrfToken; ?>">
    <title>Spider Food Scanner | Labalabmerah</title>
    <link rel="stylesheet" href="mystyle.css?v=<?php echo $styleVersion; ?>">
</head>
<body class="scanner-page">
    <div class="scanner-shell">
        <header class="scanner-header">
            <a class="scanner-brand" href="dashboard_user.php">
                <span class="scanner-brand-mark" aria-hidden="true">♡</span>
                <span>Labalabmerah</span>
            </a>
            <div class="scanner-user">
                <span>Hai, <?php echo $safeUsername; ?>!</span>
                <a href="dashboard_user.php">Kembali ke dashboard <span aria-hidden="true">→</span></a>
            </div>
        </header>

        <main class="scanner-main" id="scannerMain" data-storage-scope="<?php echo $scannerStorageScope; ?>">
            <div class="scanner-heading">
                <span class="scanner-eyebrow"><span aria-hidden="true">✦</span> SPIDER FOOD SCANNER</span>
                <h1>Ada apa di menu hari ini?</h1>
                <p>Yuk, kenalan dengan makananmu. Spider siap bantu membaca ceritanya! 🕷️</p>
            </div>

            <section class="scanner-card" aria-labelledby="scannerPrompt">
                <div class="scanner-guide">
                    <div class="scanner-mascot">
                        <img src="imagesss/spider.png" alt="Maskot laba-laba Labalabmerah">
                    </div>
                    <div class="scanner-guide-copy">
                        <span class="scanner-guide-label">TEMAN MAKANMU, SPIDER</span>
                        <h2 id="scannerPrompt">Mau foto langsung atau pilih dari galeri?</h2>
                        <p>Pastikan makanan terlihat jelas, ya. Biar Spider bisa mengenalinya dengan lebih baik.</p>
                    </div>
                    <span class="scanner-guide-sparkle" aria-hidden="true">✦</span>
                </div>

                <div class="scanner-choices" id="scannerChoices">
                    <button class="scanner-choice" id="takePhotoBtn" type="button">
                        <span class="scanner-choice-icon camera-icon" aria-hidden="true">
                            <svg viewBox="0 0 32 32" focusable="false">
                                <path d="M5 10.5h5l2-3h8l2 3h5a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-12a2 2 0 0 1 2-2Z"/>
                                <circle cx="16" cy="18" r="5"/>
                            </svg>
                        </span>
                        <span class="scanner-choice-copy">
                            <strong>Ambil Foto</strong>
                            <span>Buka kamera dan jepret makananmu</span>
                        </span>
                        <span class="scanner-choice-arrow" aria-hidden="true">↗</span>
                    </button>

                    <button class="scanner-choice" id="uploadPhotoBtn" type="button">
                        <span class="scanner-choice-icon gallery-icon" aria-hidden="true">
                            <svg viewBox="0 0 32 32" focusable="false">
                                <rect x="4" y="5" width="24" height="22" rx="4"/>
                                <circle cx="12" cy="12" r="2.5"/>
                                <path d="m6 24 7-7 4 4 3-3 6 6"/>
                            </svg>
                        </span>
                        <span class="scanner-choice-copy">
                            <strong>Pilih dari Galeri</strong>
                            <span>Gunakan foto yang sudah tersimpan</span>
                        </span>
                        <span class="scanner-choice-arrow" aria-hidden="true">↗</span>
                    </button>
                </div>

                <input class="scanner-file-input" id="galleryInput" type="file" accept="image/*">
                <input class="scanner-file-input" id="cameraInput" type="file" accept="image/*" capture="environment">

                <div class="scanner-camera-inventory" id="cameraInventoryPanel" aria-live="polite">
                    <span class="scanner-camera-inventory-label">KAMERA SIAP?</span>
                    <p id="cameraInventorySummary">Spider sedang mencari kamera...</p>
                    <ul id="detectedCameraList"></ul>
                    <div class="scanner-camera-picker">
                        <label for="cameraSelect">Pilih kamera yang kamu suka</label>
                        <select id="cameraSelect" aria-label="Pilih kamera yang digunakan"></select>
                    </div>
                </div>

                <div class="scanner-camera-stage" id="cameraStage" hidden>
                    <button class="scanner-secondary-btn scanner-camera-switch" id="switchCameraBtn" type="button" hidden>Ganti Kamera</button>
                    <video id="cameraVideo" autoplay playsinline muted></video>
                    <div class="scanner-camera-actions">
                        <button class="scanner-secondary-btn" id="cancelCameraBtn" type="button">Tutup Kamera</button>
                        <button class="scanner-primary-btn" id="capturePhotoBtn" type="button" disabled>Jepret Foto</button>
                    </div>
                </div>

                <div class="scanner-capture-review" id="cameraReview" hidden>
                    <div class="scanner-review-image-wrap">
                        <img id="capturedImage" alt="Foto yang baru diambil dari kamera">
                    </div>
                    <div class="scanner-camera-actions">
                        <button class="scanner-secondary-btn" id="retakePhotoBtn" type="button">Foto Ulang</button>
                        <button class="scanner-primary-btn" id="useThisPhotoBtn" type="button">Pakai Foto Ini</button>
                    </div>
                </div>

                <div class="scanner-preview" id="photoPreview" hidden>
                    <div class="scanner-preview-image-wrap">
                        <img id="previewImage" alt="Preview foto makanan yang dipilih">
                    </div>
                    <div class="scanner-preview-details">
                        <div>
                            <span class="scanner-preview-label">FOTONYA SIAP!</span>
                            <p id="previewFileName"></p>
                        </div>
                        <button class="scanner-change-btn" id="changePhotoBtn" type="button">Ganti foto</button>
                    </div>
                    <button class="scanner-primary-btn scanner-scan-btn" id="scanFoodBtn" type="button">
                        Kenali Makananku <span aria-hidden="true">♡</span>
                    </button>
                </div>

                <section class="scanner-analysis" id="analysisResults" aria-labelledby="analysisSectionTitle" hidden>
                    <div class="scanner-analysis-heading">
                        <div>
                            <h2 class="scanner-analysis-title" id="analysisSectionTitle">Hasil analisis</h2>
                        </div>
                        <span class="scanner-confidence" id="analysisConfidence"></span>
                    </div>
                    <div class="scanner-analysis-food">
                        <div class="scanner-analysis-image-wrap">
                            <img id="analysisResultImage" alt="Foto makanan yang dianalisis">
                        </div>
                        <div class="scanner-analysis-identification">
                            <h2 id="analysisFoodName"></h2>
                            <p id="analysisDescription"></p>
                        </div>
                    </div>
                    <aside class="spider-insight" aria-live="polite">
                        <img src="imagesss/spider.png" alt="" aria-hidden="true">
                        <div>
                            <h3 id="spiderInsightTitle">Spider siap menemani!</h3>
                            <p id="spiderInsightMessage"></p>
                        </div>
                        <span class="spider-reaction" id="spiderReaction" aria-hidden="true">✨</span>
                    </aside>
                    <dl class="scanner-analysis-facts">
                        <div>
                            <dt>Estimasi gula total per porsi</dt>
                            <dd id="analysisSugarRange"></dd>
                        </div>
                        <div>
                            <dt>Perkiraan porsi</dt>
                            <dd id="analysisPortion"></dd>
                        </div>
                    </dl>
                    <section class="nutrition-summary" aria-labelledby="nutritionSummaryTitle">
                        <div class="nutrition-summary-heading">
                            <h2 id="nutritionSummaryTitle">Ringkasan Nutrisi</h2>
                        </div>
                        <div class="nutrition-summary-grid" id="nutritionSummaryGrid"></div>
                        <button class="nutrition-detail-toggle" id="nutritionDetailToggle" type="button" aria-expanded="false" aria-controls="nutritionDetailContent">
                            Lihat detail nutrisi
                        </button>
                        <div class="nutrition-detail-content" id="nutritionDetailContent" hidden>
                            <div class="nutrition-detail-grid" id="nutritionDetailGrid"></div>
                            <p class="nutrition-summary-legend" id="nutritionSummaryFact"></p>
                            <p class="nutrition-sugar-note" id="nutritionSugarNote"></p>
                            <details class="scanner-disclosure nutrition-story-details">
                                <summary>Kenali arti nutrisi ini</summary>
                                <ul class="nutrition-story-list">
                                    <li><strong>Energi:</strong> bekal tubuh untuk beraktivitas.</li>
                                    <li><strong>Karbohidrat:</strong> salah satu sumber energi tubuh.</li>
                                    <li><strong>Protein:</strong> membantu membangun dan memperbaiki jaringan.</li>
                                    <li><strong>Lemak:</strong> memberi energi dan membantu penyerapan vitamin tertentu.</li>
                                    <li><strong>Serat:</strong> mendukung pencernaan.</li>
                                    <li><strong>Gula total:</strong> mencakup gula alami dan gula tambahan.</li>
                                    <li><strong>Gula tambahan:</strong> gula yang ditambahkan saat pengolahan; jika catatannya belum ada, bukan berarti nilainya nol.</li>
                                </ul>
                            </details>
                            <details class="scanner-disclosure nutrition-source-details">
                                <summary>Lihat catatan sumber dan porsi</summary>
                                <p class="analysis-nutrition-note" id="analysisNutritionNote"></p>
                            </details>
                        </div>
                        <section class="did-you-know" aria-labelledby="didYouKnowTitle">
                            <span class="scanner-preview-label">Tahukah kamu?</span>
                            <h3 id="didYouKnowTitle">Satu fakta kecil dari Spider</h3>
                            <button class="did-you-know-button" id="didYouKnowToggle" type="button" aria-expanded="false" aria-controls="didYouKnowContent">
                                Cari tahu lebih lanjut
                            </button>
                            <p class="did-you-know-content" id="didYouKnowContent" hidden></p>
                        </section>
                    </section>
                    <section class="yummy-swap" aria-labelledby="yummySwapTitle">
                        <div class="yummy-swap-heading">
                            <h2 id="yummySwapTitle">Spider’s Yummy Swap</h2>
                            <p>Alternatif makanan dengan informasi gizi.</p>
                        </div>
                        <div class="yummy-swap-grid" id="yummySwapGrid"></div>
                        <p class="favorite-save-status" id="favoriteSaveStatus" role="status" aria-live="polite"></p>
                        <p class="yummy-swap-source" id="yummySwapSource"></p>
                        <aside class="yummy-swap-assistant">
                            <img src="imagesss/spider.png" alt="" aria-hidden="true">
                            <p id="yummySwapMessage"></p>
                        </aside>
                    </section>

                    <aside class="healthy-mission" aria-live="polite">
                        <span class="healthy-mission-icon" aria-hidden="true">✨</span>
                        <div>
                            <span class="scanner-preview-label">Misi mungil kita</span>
                            <h3 id="healthyMissionTitle">Satu langkah kecil</h3>
                            <p id="healthyMissionText"></p>
                            <button class="healthy-mission-button" id="missionCompleteBtn" type="button" aria-pressed="false">Selesaikan & simpan</button>
                            <p class="mission-save-status" id="missionSaveStatus" role="status" aria-live="polite"></p>
                        </div>
                    </aside>

                    <aside class="scanner-who-guidance" aria-labelledby="whoGuidanceTitle">
                        <h3 id="whoGuidanceTitle">Panduan WHO</h3>
                        <p>WHO menyarankan gula bebas di bawah 10% energi harian, idealnya 5%. Hasil scan mencatat gula total, bukan gula bebas.</p>
                    </aside>

                    <button class="scanner-primary-btn scanner-save-btn" id="saveAnalysisBtn" type="button" hidden>
                        Simpan ke Riwayat
                    </button>
                    <p class="scanner-save-status" id="saveAnalysisStatus" role="status" aria-live="polite"></p>
                </section>

                <p class="scanner-status" id="scannerStatus" role="status" aria-live="polite"></p>
                <p class="scanner-privacy"><span aria-hidden="true">♡</span> Foto hanya dipakai untuk analisis. Favorit dan misi tersimpan di browser ini jika kamu memilih menyimpannya.</p>
            </section>

            <p class="scanner-footer">Langkah kecil, pilihan lebih sadar. Spider selalu dukung kamu! <span aria-hidden="true">♥</span></p>
        </main>
    </div>
    <script src="scanner.js?v=<?php echo $scriptVersion; ?>"></script>
</body>
</html>
