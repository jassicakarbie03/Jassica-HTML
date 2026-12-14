const takePhotoBtn = document.getElementById("takePhotoBtn");
const uploadPhotoBtn = document.getElementById("uploadPhotoBtn");
const galleryInput = document.getElementById("galleryInput");
const cameraInput = document.getElementById("cameraInput");
const cameraInventorySummary = document.getElementById("cameraInventorySummary");
const detectedCameraList = document.getElementById("detectedCameraList");
const cameraSelect = document.getElementById("cameraSelect");
const switchCameraBtn = document.getElementById("switchCameraBtn");
const cameraStage = document.getElementById("cameraStage");
const cameraVideo = document.getElementById("cameraVideo");
const capturePhotoBtn = document.getElementById("capturePhotoBtn");
const cancelCameraBtn = document.getElementById("cancelCameraBtn");
const cameraReview = document.getElementById("cameraReview");
const capturedImage = document.getElementById("capturedImage");
const retakePhotoBtn = document.getElementById("retakePhotoBtn");
const useThisPhotoBtn = document.getElementById("useThisPhotoBtn");
const scannerChoices = document.getElementById("scannerChoices");
const photoPreview = document.getElementById("photoPreview");
const previewImage = document.getElementById("previewImage");
const previewFileName = document.getElementById("previewFileName");
const changePhotoBtn = document.getElementById("changePhotoBtn");
const scanFoodBtn = document.getElementById("scanFoodBtn");
const scannerStatus = document.getElementById("scannerStatus");
const analysisResults = document.getElementById("analysisResults");
const analysisResultImage = document.getElementById("analysisResultImage");
const analysisFoodName = document.getElementById("analysisFoodName");
const analysisDescription = document.getElementById("analysisDescription");
const analysisConfidence = document.getElementById("analysisConfidence");
const spiderInsightTitle = document.getElementById("spiderInsightTitle");
const spiderInsightMessage = document.getElementById("spiderInsightMessage");
const spiderReaction = document.getElementById("spiderReaction");
const analysisSugarRange = document.getElementById("analysisSugarRange");
const analysisPortion = document.getElementById("analysisPortion");
const nutritionSummaryGrid = document.getElementById("nutritionSummaryGrid");
const nutritionDetailToggle = document.getElementById("nutritionDetailToggle");
const nutritionDetailContent = document.getElementById("nutritionDetailContent");
const nutritionDetailGrid = document.getElementById("nutritionDetailGrid");
const nutritionSummaryFact = document.getElementById("nutritionSummaryFact");
const analysisNutritionNote = document.getElementById("analysisNutritionNote");
const nutritionSugarNote = document.getElementById("nutritionSugarNote");
const didYouKnowToggle = document.getElementById("didYouKnowToggle");
const didYouKnowContent = document.getElementById("didYouKnowContent");
const healthyComparisonGrid = document.getElementById("healthyComparisonGrid");
const healthyComparisonMessage = document.getElementById("healthyComparisonMessage");
const healthyComparisonSource = document.getElementById("healthyComparisonSource");
const yummySwapGrid = document.getElementById("yummySwapGrid");
const yummySwapMessage = document.getElementById("yummySwapMessage");
const yummySwapSource = document.getElementById("yummySwapSource");
const healthyMissionTitle = document.getElementById("healthyMissionTitle");
const healthyMissionText = document.getElementById("healthyMissionText");
const missionCompleteBtn = document.getElementById("missionCompleteBtn");
const missionSaveStatus = document.getElementById("missionSaveStatus");
const favoriteSaveStatus = document.getElementById("favoriteSaveStatus");
const saveAnalysisBtn = document.getElementById("saveAnalysisBtn");
const saveAnalysisStatus = document.getElementById("saveAnalysisStatus");
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
const storageScope = document.querySelector("#scannerMain").dataset.storageScope;
const favoritesStorageKey = `labalabmerah:spider-favorites:${storageScope}`;
const missionsStorageKey = `labalabmerah:spider-missions:${storageScope}`;

let cameraStream = null;
let availableCameras = [];
let activeCameraId = "";
let activeCameraIndex = -1;
let cameraOpening = false;
let cameraRequestId = 0;
let previewUrl = null;
let cameraReviewUrl = null;
let capturedBlob = null;
let selectedFoodFile = null;
let currentScanId = "";
let currentFoodName = "";
let analysisSaving = false;

function getFacingMode(label) {
    const normalizedLabel = label.toLowerCase();

    if (/\b(front|user|selfie|facetime)\b/.test(normalizedLabel)) {
        return "user";
    }

    if (/\b(back|rear|environment)\b/.test(normalizedLabel)) {
        return "environment";
    }

    return "";
}

function getCameraLabel(camera, index) {
    const label = camera.label || `Camera ${index + 1}`;

    if (camera.facingMode === "user" && !/\bfront\b/i.test(label)) {
        return `Front Camera — ${label}`;
    }

    if (camera.facingMode === "environment" && !/\b(back|rear)\b/i.test(label)) {
        return `Back Camera — ${label}`;
    }

    return label;
}

function renderCameraList() {
    const selectedValue = cameraSelect.value;
    const selectedCamera =
        activeCameraId && availableCameras.find((camera) => camera.deviceId === activeCameraId);

    cameraSelect.replaceChildren();
    detectedCameraList.replaceChildren();

    availableCameras.forEach((camera, index) => {
        const label = getCameraLabel(camera, index);
        const option = document.createElement("option");
        option.value = String(index);
        option.textContent = label;
        cameraSelect.appendChild(option);

        const item = document.createElement("li");
        item.textContent = label;
        detectedCameraList.appendChild(item);
    });

    if (availableCameras.length === 0) {
        cameraInventorySummary.textContent = "Spider belum menemukan kamera.";
        const emptyItem = document.createElement("li");
        emptyItem.textContent = "Coba sambungkan kamera, atau pilih foto dari galeri.";
        detectedCameraList.appendChild(emptyItem);
        cameraSelect.hidden = true;
    } else {
        cameraInventorySummary.textContent =
            `${availableCameras.length} kamera siap dipakai.`;
        cameraSelect.hidden = false;

        if (selectedCamera) {
            activeCameraIndex = availableCameras.indexOf(selectedCamera);
        } else if (activeCameraIndex < 0 || activeCameraIndex >= availableCameras.length) {
            const previousIndex = Number.parseInt(selectedValue, 10);
            activeCameraIndex = Number.isInteger(previousIndex) &&
                previousIndex < availableCameras.length
                ? previousIndex
                : 0;
        }

        cameraSelect.value = String(activeCameraIndex);
    }

    switchCameraBtn.hidden = availableCameras.length <= 1;
}

async function refreshCameraList() {
    if (!navigator.mediaDevices ||
        typeof navigator.mediaDevices.enumerateDevices !== "function") {
        availableCameras = [];
        renderCameraList();
        return availableCameras;
    }

    try {
        const devices = await navigator.mediaDevices.enumerateDevices();
        availableCameras = devices
            .filter((device) => device.kind === "videoinput")
            .map((device) => ({
                deviceId: device.deviceId,
                label: device.label,
                facingMode: getFacingMode(device.label)
            }));
        renderCameraList();
    } catch (error) {
        scannerStatus.textContent =
            `Spider belum bisa memuat daftar kamera (${describeCameraError(error)}).`;
    }

    return availableCameras;
}

function describeCameraError(error) {
    const name = error && error.name ? error.name : "UnknownError";
    const message = error && error.message ? error.message : "keterangan tambahan tidak tersedia";
    return `${name} — ${message}`;
}

function waitForVideoReady() {
    if (cameraVideo.videoWidth && cameraVideo.videoHeight) {
        return Promise.resolve();
    }

    return new Promise((resolve, reject) => {
        let timeoutId;

        function cleanup() {
            clearTimeout(timeoutId);
            cameraVideo.removeEventListener("loadedmetadata", checkReady);
            cameraVideo.removeEventListener("resize", checkReady);
            cameraVideo.removeEventListener("playing", checkReady);
        }

        function checkReady() {
            if (cameraVideo.videoWidth && cameraVideo.videoHeight) {
                cleanup();
                resolve();
            }
        }

        timeoutId = setTimeout(() => {
            cleanup();
            reject(new Error("Live preview tidak menghasilkan dimensi video."));
        }, 8000);

        cameraVideo.addEventListener("loadedmetadata", checkReady);
        cameraVideo.addEventListener("resize", checkReady);
        cameraVideo.addEventListener("playing", checkReady);
    });
}

function getCameraFailureMessage(error, camera, fallbackError) {
    const cameraIndex = availableCameras.indexOf(camera);
    const cameraName = camera
        ? getCameraLabel(camera, cameraIndex < 0 ? 0 : cameraIndex)
        : "kamera pilihanmu";

    if (fallbackError) {
        return `Spider belum berhasil membuka ${cameraName} (${describeCameraError(error)}). Kamera lain juga belum bisa dipakai (${describeCameraError(fallbackError)}).`;
    }

    if (error && error.name === "NotReadableError") {
        return `${cameraName} terdeteksi, tetapi belum bisa dibuka (${describeCameraError(error)}). Coba tutup aplikasi lain yang mungkin sedang memakai kamera.`;
    }

    if (error && error.name === "NotFoundError") {
        return `${cameraName} belum ditemukan (${describeCameraError(error)}). Coba segarkan daftar atau pilih kamera lain.`;
    }

    if (error && error.name === "NotAllowedError") {
        return `Izin untuk ${cameraName} belum aktif (${describeCameraError(error)}). Cek izin kamera di browser dan perangkatmu, ya.`;
    }

    return `Spider belum bisa membuka ${cameraName} (${describeCameraError(error)}).`;
}

function getCameraConstraints(camera) {
    let videoConstraints;

    if (camera && camera.deviceId) {
        videoConstraints = {
            deviceId: { exact: camera.deviceId }
        };

        if (camera.facingMode) {
            videoConstraints.facingMode = { ideal: camera.facingMode };
        }
    } else {
        const facingMode = camera && camera.facingMode
            ? camera.facingMode
            : "environment";
        videoConstraints = {
            facingMode: { ideal: facingMode }
        };
    }

    return { audio: false, video: videoConstraints };
}

function releaseCameraStream() {
    if (cameraStream) {
        cameraStream.getTracks().forEach((track) => track.stop());
        cameraStream = null;
    }

    cameraVideo.srcObject = null;
}

function stopCamera() {
    cameraRequestId += 1;
    cameraOpening = false;
    releaseCameraStream();
    cameraStage.hidden = true;
    cameraReview.hidden = true;
    scannerChoices.hidden = false;
    capturePhotoBtn.disabled = true;
    cameraSelect.disabled = false;
    switchCameraBtn.disabled = false;

    if (cameraReviewUrl) {
        URL.revokeObjectURL(cameraReviewUrl);
        cameraReviewUrl = null;
    }

    capturedBlob = null;
}

function showCameraFailure(message) {
    releaseCameraStream();
    cameraStage.hidden = true;
    cameraReview.hidden = true;
    scannerChoices.hidden = false;
    capturePhotoBtn.disabled = true;
    scannerStatus.textContent = message;
}

function showPhoto(file) {
    if (!file || !file.type.startsWith("image/")) {
        selectedFoodFile = null;
        resetAnalysis();
        photoPreview.hidden = true;
        scannerStatus.classList.add("is-error");
        scannerStatus.textContent = "Pilih foto makanan dulu, ya.";
        return;
    }

    if (file.size > 5 * 1024 * 1024) {
        selectedFoodFile = null;
        resetAnalysis();
        photoPreview.hidden = true;
        scannerStatus.classList.add("is-error");
        scannerStatus.textContent = "Fotonya kebesaran—pilih foto maksimal 5 MB, ya.";
        return;
    }

    stopCamera();
    selectedFoodFile = file;
    resetAnalysis();

    if (previewUrl) {
        URL.revokeObjectURL(previewUrl);
    }

    previewUrl = URL.createObjectURL(file);
    previewImage.src = previewUrl;
    previewFileName.textContent = file.name || "Jepretan dari kamera";
    photoPreview.hidden = false;
    cameraReview.hidden = true;
    scannerChoices.hidden = true;
    scannerStatus.classList.remove("is-error");
    scannerStatus.textContent = "";
}

function resetAnalysis() {
    currentScanId = "";
    analysisResults.hidden = true;
    analysisResultImage.removeAttribute("src");
    saveAnalysisBtn.hidden = true;
    saveAnalysisBtn.disabled = false;
    saveAnalysisBtn.textContent = "Simpan ke Riwayat";
    saveAnalysisStatus.classList.remove("is-error");
    saveAnalysisStatus.textContent = "";
}

function formatSugar(value) {
    return Number(value).toLocaleString("id-ID", {
        maximumFractionDigits: 1
    });
}

function formatNutrient(value, unit) {
    if (typeof value !== "number" || !Number.isFinite(value)) {
        return "Belum tersedia";
    }

    return `${value.toLocaleString("id-ID", {
        maximumFractionDigits: 1
    })} ${unit}`;
}

function formatNutrientRange(range, unit) {
    if (!range ||
        typeof range.min !== "number" ||
        !Number.isFinite(range.min) ||
        typeof range.max !== "number" ||
        !Number.isFinite(range.max)) {
        return "Belum tersedia";
    }

    const minimum = Number(range.min).toLocaleString("id-ID", { maximumFractionDigits: 1 });
    const maximum = Number(range.max).toLocaleString("id-ID", { maximumFractionDigits: 1 });
    const amount = range.min === range.max ? minimum : `${minimum}–${maximum}`;
    return `${amount} ${unit}`;
}

function getRangePoint(range) {
    return range &&
        typeof range.min === "number" &&
        Number.isFinite(range.min) &&
        typeof range.max === "number" &&
        Number.isFinite(range.max)
        ? (range.min + range.max) / 2
        : null;
}

function getRangeMaximum(range) {
    return range &&
        typeof range.max === "number" &&
        Number.isFinite(range.max)
        ? range.max
        : null;
}

function hasNutrientRange(range) {
    return Boolean(
        range &&
        typeof range.min === "number" &&
        Number.isFinite(range.min) &&
        typeof range.max === "number" &&
        Number.isFinite(range.max)
    );
}

function renderSpiderInsight(analysis) {
    const categoryMessages = {
        beverage: "Yuk, lihat catatan gula pada minuman ini.",
        fruit: "Pada buah utuh, gula alami berbeda dari gula bebas dalam jus atau sirup.",
        dessert: "Camilan manis boleh dinikmati; bahan dari foto belum bisa dipastikan.",
        grain: "Yuk, lihat karbohidrat dan serat yang tercatat.",
        savory: "Kita lihat catatan gizi yang tersedia untuk menu ini.",
        mixed_meal: "Bahan dan ukuran porsi bisa memengaruhi perkiraan.",
        other: "Spider hanya menampilkan angka dengan catatan pendukung."
    };
    const reactions = {
        beverage: "🥤",
        fruit: "🍓",
        dessert: "🤩",
        grain: "🍞",
        savory: "🍽️",
        mixed_meal: "🕷️",
        other: "✨"
    };

    spiderInsightTitle.textContent = "Wah, ketemu juga! 🕷️";
    spiderInsightMessage.textContent =
        categoryMessages[analysis.food_category] || categoryMessages.other;
    spiderReaction.textContent = reactions[analysis.food_category] || reactions.other;
}

function renderDidYouKnow(analysis) {
    const nutrition = analysis.nutrition || {};
    const totalSugar = hasNutrientRange(nutrition.total_sugars_g)
        ? `Gula total tercatat ${formatNutrientRange(nutrition.total_sugars_g, "g")} per porsi.`
        : "Catatan gula total untuk sajian ini belum tersedia.";
    const addedSugar = hasNutrientRange(nutrition.added_sugars_g)
        ? `Gula tambahan tercatat ${formatNutrientRange(nutrition.added_sugars_g, "g")} dan termasuk dalam gula total.`
        : "Data gula tambahan untuk sajian ini belum tersedia—bukan berarti nilainya nol.";
    const categoryFacts = {
        beverage: "Resep minuman dapat memengaruhi kandungan gulanya; foto saja tidak memastikan semua bahan.",
        fruit: "Pada buah utuh, gula alami berbeda dari gula bebas dalam jus atau sirup.",
        dessert: "Bahan yang memberi rasa manis belum tentu bisa dipastikan hanya dari foto.",
        grain: "Karbohidrat merupakan salah satu sumber energi; serat dicatat terpisah bila datanya tersedia.",
        savory: "Rasa gurih tidak otomatis memberi tahu berapa banyak gula atau bahan lain di dalam resep.",
        mixed_meal: "Campuran bahan dan ukuran porsi dapat memengaruhi angka setiap nutrisi.",
        other: "Catatan nutrisi bergantung pada kecocokan makanan dan ukuran sajian."
    };

    didYouKnowContent.textContent = [
        categoryFacts[analysis.food_category] || categoryFacts.other,
        totalSugar,
        addedSugar
    ].join(" ");
    didYouKnowContent.hidden = true;
    didYouKnowToggle.setAttribute("aria-expanded", "false");
    didYouKnowToggle.textContent = "Cari tahu lebih lanjut";
}

function readStoredJson(key) {
    const serialized = window.localStorage.getItem(key);
    return serialized === null ? null : JSON.parse(serialized);
}

function readSavedFavorites() {
    const favorites = readStoredJson(favoritesStorageKey);
    if (favorites === null) {
        return [];
    }

    if (!Array.isArray(favorites) || !favorites.every((favorite) =>
        favorite &&
        typeof favorite.id === "string" &&
        typeof favorite.name === "string" &&
        typeof favorite.role === "string"
    )) {
        throw new Error("Saved Spider favorites have an invalid format.");
    }

    return favorites;
}

function readSavedMissions() {
    const missions = readStoredJson(missionsStorageKey);
    if (missions === null) {
        return null;
    }

    if (!Array.isArray(missions) || !missions.every((mission) =>
        mission &&
        typeof mission.foodName === "string" &&
        typeof mission.challenge === "string" &&
        typeof mission.completedAt === "string"
    )) {
        throw new Error("Saved Spider missions have an invalid format.");
    }

    return missions;
}

function renderNutritionFact(analysis) {
    const sugaryIngredients = Array.isArray(analysis.possible_sugary_ingredients)
        ? analysis.possible_sugary_ingredients
        : [];
    let fact;

    switch (analysis.food_category) {
        case "beverage":
            fact = "Resep minuman dapat memengaruhi kandungan gula; foto tidak memastikan semua bahan.";
            break;
        case "fruit":
            fact = "Pada buah utuh, gula alami berbeda dari gula bebas dalam jus atau sirup.";
            break;
        case "dessert":
            fact = sugaryIngredients.length > 0
                ? `Bahan yang mungkin memberi rasa manis: ${sugaryIngredients.join(", ")}. Belum bisa dipastikan dari foto.`
                : "Bahan yang memberi rasa manis belum bisa dipastikan dari foto.";
            break;
        case "grain":
            fact = "Serat dicatat terpisah dari karbohidrat.";
            break;
        case "savory":
            fact = "Rasa gurih tidak memastikan kandungan gula dalam resep.";
            break;
        case "mixed_meal":
            fact = "Resep dan ukuran porsi memengaruhi perkiraan hidangan campuran.";
            break;
        default:
            fact = "Angka hanya ditampilkan jika ada catatan pangan yang cocok.";
    }

    nutritionSummaryFact.textContent = fact;
}

function renderHealthyMission(analysis) {
    const missions = {
        beverage: "Misi mungil: saat memilih minuman lagi, coba sesuaikan tingkat manis atau minta sirup terpisah jika cocok.",
        fruit: "Misi mungil: kalau cocok dengan sajianmu, nikmati buah dalam bentuk utuh agar seratnya ikut dinikmati.",
        dessert: "Misi mungil: nikmati rasa favoritmu pelan-pelan. Kalau ada topping manis, coba minta di samping supaya porsinya bisa kamu atur.",
        grain: "Misi mungil: coba padukan hidangan ini dengan sayur atau lauk favoritmu.",
        savory: "Misi mungil: coba minta saus di samping supaya kamu bisa menakar sesuai selera.",
        mixed_meal: "Misi mungil: kenali satu bahan dalam hidangan ini dan pilih porsi yang terasa pas buatmu.",
        other: "Misi mungil: pilih satu ide Spider yang terasa paling mudah dicoba hari ini."
    };

    healthyMissionTitle.textContent = "Satu misi kecil dari Spider";
    healthyMissionText.textContent =
        missions[analysis.food_category] || missions.other;
    missionSaveStatus.textContent = "";
    missionCompleteBtn.disabled = false;
    missionCompleteBtn.textContent = "Selesaikan & simpan";
    missionCompleteBtn.setAttribute("aria-pressed", "false");
    missionCompleteBtn.classList.remove("is-complete");

    try {
        const savedMissions = readSavedMissions() || [];
        const hasSavedMission = savedMissions.some((mission) =>
            mission.foodName === analysis.food_name &&
            mission.challenge === healthyMissionText.textContent
        );
        if (hasSavedMission) {
            missionCompleteBtn.disabled = true;
            missionCompleteBtn.textContent = "Tantangan tersimpan 💗";
            missionCompleteBtn.setAttribute("aria-pressed", "true");
            missionCompleteBtn.classList.add("is-complete");
            missionSaveStatus.textContent = "Tantangan ini tersimpan di browser ini.";
        }
    } catch (error) {
        console.error("Could not read the saved Spider mission from this browser.", error);
        missionSaveStatus.textContent = "Penyimpanan lokal belum dapat dibaca di browser ini.";
    }
}

function renderNutritionSummary(analysis) {
    const nutrition = analysis.nutrition || {};
    const summaryDefinitions = [
        ["energy_kcal", "Energy In", "kcal", "⚡", "Bekal tubuh untuk beraktivitas."],
        ["total_sugars_g", "Total Sugar", "g", "🍯", "Mencakup gula alami dan gula tambahan."],
        ["fat_g", "Total Fat", "g", "🥑", "Punya peran dalam asupan harian."],
        ["carbohydrate_g", "Total Carb", "g", "🍞", "Salah satu sumber energi tubuh."],
        ["protein_g", "Total Protein", "g", "🥚", "Bagian dari nutrisi untuk jaringan tubuh."]
    ];
    const detailDefinitions = [
        ["added_sugars_g", "Gula tambahan", "g", "🍯", "Gula yang ditambahkan saat pengolahan; jika belum tercatat, bukan berarti nol."],
        ["fiber_g", "Serat", "g", "🌿", "Mendukung pencernaan."]
    ];

    const renderMetricCards = (definitions, container, useAvailabilityRing) => {
        container.replaceChildren();
        definitions.forEach(([key, label, unit, iconText, explanation]) => {
            const range = nutrition[key];
            const hasData = hasNutrientRange(range);
            const card = document.createElement("article");
            card.className = hasData
                ? "nutrition-summary-card has-verified-data"
                : "nutrition-summary-card is-data-unavailable";
            card.setAttribute(
                "aria-label",
                `${label}: ${formatNutrientRange(range, unit)}`
            );

            const heading = document.createElement("div");
            heading.className = "nutrition-metric-heading";
            const title = document.createElement("h3");
            title.textContent = label;
            const icon = document.createElement("span");
            icon.className = "nutrition-card-icon";
            icon.setAttribute("aria-hidden", "true");
            icon.textContent = iconText;

            if (useAvailabilityRing) {
                const ring = document.createElement("div");
                ring.className = "nutrition-summary-ring";
                ring.setAttribute(
                    "aria-label",
                    hasData ? "Catatan nutrisi tersedia" : "Catatan nutrisi belum tersedia"
                );

                const svg = document.createElementNS("http://www.w3.org/2000/svg", "svg");
                svg.setAttribute("viewBox", "0 0 100 100");
                svg.setAttribute("aria-hidden", "true");
                const track = document.createElementNS("http://www.w3.org/2000/svg", "circle");
                track.setAttribute("class", "nutrition-ring-track");
                track.setAttribute("cx", "50");
                track.setAttribute("cy", "50");
                track.setAttribute("r", "42");
                const progress = document.createElementNS("http://www.w3.org/2000/svg", "circle");
                progress.setAttribute("class", "nutrition-ring-progress");
                progress.setAttribute("cx", "50");
                progress.setAttribute("cy", "50");
                progress.setAttribute("r", "42");
                progress.setAttribute("transform", "rotate(-90 50 50)");
                progress.setAttribute("stroke-dasharray", String(2 * Math.PI * 42));
                progress.setAttribute("stroke-dashoffset", hasData ? "0" : String(2 * Math.PI * 42));
                svg.append(track, progress);

                const value = document.createElement("span");
                value.className = "nutrition-ring-value";
                value.textContent = formatNutrientRange(range, unit);
                ring.append(svg, value);

                const status = document.createElement("span");
                status.className = "nutrition-ring-status";
                status.textContent = hasData ? "Catatan tersedia" : "Belum ditemukan";
                const description = document.createElement("p");
                description.className = "nutrition-card-explanation";
                description.textContent = explanation;
                card.append(icon, ring, title, status, description);
            } else {
                heading.append(icon, title);

                const value = document.createElement("strong");
                value.className = "nutrition-summary-value";
                value.textContent = formatNutrientRange(range, unit);

                const status = document.createElement("span");
                status.className = "nutrition-ring-status";
                status.textContent = hasData ? "Catatan tersedia" : "Belum ditemukan";
                const description = document.createElement("p");
                description.className = "nutrition-card-explanation";
                description.textContent = explanation;
                card.append(heading, value, description, status);
            }
            container.appendChild(card);
        });
    };

    renderMetricCards(summaryDefinitions, nutritionSummaryGrid, true);
    renderMetricCards(detailDefinitions, nutritionDetailGrid, false);
    nutritionDetailContent.hidden = true;
    nutritionDetailToggle.setAttribute("aria-expanded", "false");
    nutritionDetailToggle.textContent = "Lihat detail nutrisi";
    renderNutritionFact(analysis);

    const source = analysis.nutrition_source || {};
    const addedSugar = nutrition.added_sugars_g;
    const hasAddedSugar = hasNutrientRange(addedSugar);
    nutritionSugarNote.textContent = hasAddedSugar
        ? `Gula tambahan yang tercatat: ${formatNutrientRange(addedSugar, "g")} per porsi. Angka ini sudah termasuk dalam gula total, jadi jangan dijumlahkan lagi.`
        : "Catatan yang cocok belum memuat gula tambahan. Bukan berarti kadarnya nol—Spider hanya belum menemukan angkanya.";

    analysisNutritionNote.textContent = source.note ||
        "Spider belum menemukan catatan pangan yang cukup cocok. Angka nutrisi tidak ditampilkan daripada ditebak.";

    if (Array.isArray(source.sources) && source.sources.length > 0) {
        const links = document.createElement("span");
        links.className = "analysis-nutrition-sources";
        source.sources.forEach((item, index) => {
            if (!item || typeof item.source_url !== "string") {
                return;
            }

            if (index > 0) {
                links.appendChild(document.createTextNode(" · "));
            }
            const link = document.createElement("a");
            link.href = item.source_url;
            link.target = "_blank";
            link.rel = "noopener noreferrer";
            link.textContent = item.food_name || "Catatan komposisi pangan";
            links.appendChild(link);
        });
        analysisNutritionNote.appendChild(document.createTextNode(" Sumber: "));
        analysisNutritionNote.appendChild(links);
    }
}

function createComparisonCard(item, maximums) {
    const card = document.createElement("article");
    card.className = item.kind === "scanned"
        ? "comparison-food-card comparison-scanned-card"
        : "comparison-food-card";

    const badge = document.createElement("span");
    badge.className = "comparison-card-badge";
    badge.textContent = item.kind === "scanned"
        ? "Pilihanmu"
        : `Alternatif ${item.index}`;
    card.appendChild(badge);

    const imageWrap = document.createElement("div");
    imageWrap.className = "comparison-food-image";
    if (item.imageUrl) {
        const image = document.createElement("img");
        image.src = item.imageUrl;
        image.alt = item.name;
        image.loading = "lazy";
        image.addEventListener("error", () => {
            const fallback = document.createElement("span");
            fallback.className = "comparison-food-icon";
            fallback.textContent = item.icon || "🍽️";
            imageWrap.replaceChildren(fallback);
        }, { once: true });
        imageWrap.appendChild(image);
    } else {
        const fallback = document.createElement("span");
        fallback.className = "comparison-food-icon";
        fallback.textContent = item.icon || "🍽️";
        imageWrap.appendChild(fallback);
    }
    card.appendChild(imageWrap);

    const title = document.createElement("h3");
    title.className = "comparison-food-name";
    title.textContent = item.name;
    card.appendChild(title);

    const serving = document.createElement("p");
    serving.className = "comparison-serving";
    serving.textContent = item.serving;
    card.appendChild(serving);

    const metrics = document.createElement("div");
    metrics.className = "comparison-metrics";
    item.metrics.forEach((metric) => {
        const row = document.createElement("div");
        row.className = "comparison-metric";

        const detail = document.createElement("div");
        detail.className = "comparison-metric-detail";
        const label = document.createElement("span");
        label.textContent = metric.label;
        const value = document.createElement("strong");
        value.textContent = metric.value === null
            ? "Belum ada datanya"
            : metric.displayValue;
        detail.append(label, value);

        const track = document.createElement("div");
        track.className = "comparison-metric-track";
        track.setAttribute("aria-hidden", "true");
        const fill = document.createElement("span");
        fill.className = `comparison-metric-fill comparison-metric-${metric.key}`;
        if (metric.value !== null) {
            const max = maximums[metric.key] || 1;
            fill.style.width = `${Math.max(0, Math.min(100, (metric.value / max) * 100))}%`;
        } else {
            fill.hidden = true;
        }
        track.appendChild(fill);
        row.append(detail, track);
        metrics.appendChild(row);
    });
    card.appendChild(metrics);

    if (item.description) {
        const description = document.createElement("p");
        description.className = "comparison-food-description";
        description.textContent = item.description;
        card.appendChild(description);
    }

    if (item.reason) {
        const reason = document.createElement("p");
        reason.className = "comparison-food-reason";
        reason.textContent = item.reason;
        card.appendChild(reason);
    }

    if (item.nutritionSourceUrl || item.imageSourceUrl) {
        const sources = document.createElement("div");
        sources.className = "comparison-food-sources";

        if (item.nutritionSourceUrl) {
            const nutritionLink = document.createElement("a");
            nutritionLink.href = item.nutritionSourceUrl;
            nutritionLink.target = "_blank";
            nutritionLink.rel = "noopener noreferrer";
            nutritionLink.textContent = "Lihat catatan gizi";
            sources.appendChild(nutritionLink);
        }

        if (item.imageSourceUrl) {
            const imageLink = document.createElement("a");
            imageLink.href = item.imageSourceUrl;
            imageLink.target = "_blank";
            imageLink.rel = "noopener noreferrer";
            imageLink.textContent = item.imageCredit
                ? `Foto: ${item.imageCredit}${item.imageLicense ? ` · ${item.imageLicense}` : ""}`
                : "Lihat sumber foto";
            sources.appendChild(imageLink);
        }

        card.appendChild(sources);
    }

    return card;
}

function renderHealthyComparison(comparison, analysis) {
    healthyComparisonGrid.replaceChildren();

    const alternatives = comparison && Array.isArray(comparison.alternatives)
        ? comparison.alternatives.slice(0, 2)
        : [];
    const nutrition = analysis.nutrition || {};
    const sugarRange = nutrition.total_sugars_g;
    const originalSugar = getRangeMaximum(sugarRange);
    const scannedItem = {
        kind: "scanned",
        name: analysis.food_name,
        serving: analysis.portion_grams
            ? `${analysis.portion_description} (sekitar ${formatSugar(analysis.portion_grams)} g)`
            : analysis.portion_description,
        imageUrl: previewUrl,
        icon: "🍽️",
        description: analysis.nutrition_source
            ? analysis.nutrition_source.note
            : "Spider belum menemukan catatan gizi yang cukup cocok untuk makanan ini.",
        metrics: [
            {
                key: "sugar",
                label: "Gula total",
                value: originalSugar,
                displayValue: sugarRange
                    ? `${formatNutrientRange(sugarRange, "g")} · USDA`
                    : null
            },
            {
                key: "fiber",
                label: "Serat",
                value: getRangeMaximum(nutrition.fiber_g),
                displayValue: nutrition.fiber_g
                    ? `${formatNutrientRange(nutrition.fiber_g, "g")} · USDA`
                    : null
            },
            {
                key: "energy",
                label: "Energi",
                value: getRangeMaximum(nutrition.energy_kcal),
                displayValue: nutrition.energy_kcal
                    ? `${formatNutrientRange(nutrition.energy_kcal, "kkal")} · USDA`
                    : null
            },
            {
                key: "protein",
                label: "Protein",
                value: getRangeMaximum(nutrition.protein_g),
                displayValue: nutrition.protein_g
                    ? `${formatNutrientRange(nutrition.protein_g, "g")} · USDA`
                    : null
            }
        ]
    };

    const alternativeItems = alternatives.map((alternative, index) => {
        const nutrition = alternative.nutrition;
        const perServing = nutrition && nutrition.per_serving
            ? nutrition.per_serving
            : {};
        const nutrientValue = (key) =>
            typeof perServing[key] === "number" && Number.isFinite(perServing[key])
                ? perServing[key]
                : null;
        const sugar = nutrientValue("sugar_g");
        const fiber = nutrientValue("fiber_g");
        const energy = nutrientValue("energy_kcal");
        const protein = nutrientValue("protein_g");

        return {
            kind: "alternative",
            index: index + 1,
            name: alternative.name,
            serving: alternative.serving_label,
            imageUrl: alternative.image_url,
            imageSourceUrl: alternative.image_source_url,
            imageCredit: alternative.image_credit,
            imageLicense: alternative.image_license,
            icon: alternative.icon,
            description: alternative.benefit,
            reason: alternative.reason,
            nutritionSourceUrl: nutrition ? nutrition.source_url : null,
            metrics: [
                {
                    key: "sugar",
                    label: "Gula total",
                    value: sugar,
                    displayValue: sugar === null ? null : `${formatNutrient(sugar, "g")} · USDA`
                },
                {
                    key: "fiber",
                    label: "Serat",
                    value: fiber,
                    displayValue: fiber === null ? null : `${formatNutrient(fiber, "g")} · USDA`
                },
                {
                    key: "energy",
                    label: "Energi",
                    value: energy,
                    displayValue: energy === null ? null : `${formatNutrient(energy, "kkal")} · USDA`
                },
                {
                    key: "protein",
                    label: "Protein",
                    value: protein,
                    displayValue: protein === null ? null : `${formatNutrient(protein, "g")} · USDA`
                }
            ]
        };
    });

    const allItems = [scannedItem, ...alternativeItems];
    const maximums = {
        sugar: 0,
        fiber: 0,
        energy: 0,
        protein: 0
    };
    allItems.forEach((item) => {
        item.metrics.forEach((metric) => {
            if (metric.value !== null) {
                maximums[metric.key] = Math.max(maximums[metric.key], metric.value);
            }
        });
    });

    allItems.forEach((item) => {
        healthyComparisonGrid.appendChild(createComparisonCard(item, maximums));
    });

    healthyComparisonMessage.textContent = comparison && comparison.assistant_message
        ? comparison.assistant_message
        : "Belum ada ide yang cocok kali ini. Tidak apa-apa—kita bisa coba lagi setelah memilih foto lain.";
    healthyComparisonSource.textContent = comparison && comparison.source_note
        ? `${comparison.source_note} Bar hanya membantu membandingkan pilihan pada skala yang sama.`
        : "Catatan gizi untuk perbandingan ini belum tersedia. Spider tidak akan menebak angkanya.";
}

function updateFavoriteButton(button, saved) {
    button.textContent = saved ? "Tersimpan 💗" : "Simpan favorit ♡";
    button.setAttribute("aria-pressed", String(saved));
}

function toggleSavedFavorite(recommendation, button) {
    const id = recommendation.name.trim().toLocaleLowerCase("id-ID");

    try {
        const favorites = readSavedFavorites();
        const savedIndex = favorites.findIndex((favorite) => favorite.id === id);
        const isSaved = savedIndex !== -1;

        if (isSaved) {
            favorites.splice(savedIndex, 1);
        } else {
            favorites.push({
                id,
                name: recommendation.name,
                role: recommendation.title
            });
        }

        window.localStorage.setItem(favoritesStorageKey, JSON.stringify(favorites));
        updateFavoriteButton(button, !isSaved);
        favoriteSaveStatus.classList.remove("is-error");
        favoriteSaveStatus.textContent = isSaved
            ? "Favorit dihapus dari penyimpanan browser ini."
            : "Favorit tersimpan di browser ini. Foto dan data nutrisi tidak ikut disimpan.";
    } catch (error) {
        console.error("Could not save this Spider favorite in the browser.", error);
        favoriteSaveStatus.classList.add("is-error");
        favoriteSaveStatus.textContent = "Browser ini belum bisa menyimpan favorit. Coba periksa pengaturan penyimpanannya.";
    }
}

function renderYummySwap(comparison, analysis) {
    yummySwapGrid.replaceChildren();
    const recommendations = comparison && Array.isArray(comparison.yummy_swaps)
        ? comparison.yummy_swaps.slice(0, 3)
        : [];
    const scannedNutrition = analysis.nutrition || {};
    let savedFavorites = [];

    favoriteSaveStatus.classList.remove("is-error");
    favoriteSaveStatus.textContent = "";
    try {
        savedFavorites = readSavedFavorites();
    } catch (error) {
        console.error("Could not read Spider favorites from this browser.", error);
        favoriteSaveStatus.classList.add("is-error");
        favoriteSaveStatus.textContent = "Penyimpanan favorit lokal belum dapat dibaca di browser ini.";
    }

    recommendations.forEach((recommendation) => {
        const card = document.createElement("article");
        card.className = "yummy-swap-card";
        const content = document.createElement("div");
        content.className = "yummy-swap-content";

        const top = document.createElement("div");
        top.className = "yummy-swap-card-top";

        const icon = document.createElement("span");
        icon.className = "yummy-swap-icon";
        icon.setAttribute("aria-hidden", "true");
        icon.textContent = recommendation.icon || "♡";

        const title = document.createElement("span");
        title.className = "yummy-swap-type";
        const roleLabels = {
            "Closest Taste": "Rasa Serupa",
            "Healthier Choice": "Ide Alternatif",
            "Spider's Favorite": "Favorit Spider"
        };
        title.textContent = roleLabels[recommendation.title] || recommendation.title;
        top.append(icon, title);

        const name = document.createElement("h3");
        name.className = "yummy-swap-name";
        name.textContent = recommendation.name;

        const description = document.createElement("p");
        description.className = "yummy-swap-description";
        description.textContent = `Rasa & sajian: ${recommendation.description}`;

        const imageWrap = document.createElement("div");
        imageWrap.className = "yummy-swap-image";
        const showImagePlaceholder = () => {
            const placeholder = document.createElement("span");
            placeholder.className = "yummy-swap-image-placeholder";
            placeholder.textContent = "♡ Foto belum tersedia";
            imageWrap.replaceChildren(placeholder);
        };

        if (recommendation.image_url) {
            const image = document.createElement("img");
            image.src = recommendation.image_url;
            image.alt = recommendation.name;
            image.loading = "lazy";
            image.addEventListener("error", showImagePlaceholder, { once: true });
            imageWrap.appendChild(image);
        } else {
            showImagePlaceholder();
        }

        const serving = document.createElement("p");
        serving.className = "yummy-swap-serving";
        serving.textContent = `Porsi pilihan: ${formatNutrient(recommendation.serving_grams, "g")}`;

        const nutrition = recommendation.nutrition || {};
        const nutrientLabels = [
            ["total_sugars_g", "Gula total", "g"],
            ["added_sugars_g", "Gula tambahan", "g"],
            ["energy_kcal", "Energi", "kkal"],
            ["fiber_g", "Serat", "g"]
        ];
        const nutritionList = document.createElement("dl");
        nutritionList.className = "yummy-swap-nutrition";
        nutrientLabels.forEach(([key, label, unit]) => {
            const row = document.createElement("div");
            const term = document.createElement("dt");
            term.textContent = label;
            const value = document.createElement("dd");
            value.textContent = formatNutrientRange(nutrition[key], unit);
            row.append(term, value);
            nutritionList.appendChild(row);
        });

        const comparisonBlock = document.createElement("div");
        comparisonBlock.className = "yummy-swap-comparison";
        const comparisonTitle = document.createElement("h4");
        comparisonTitle.textContent = "Sekilas per porsi";
        comparisonBlock.appendChild(comparisonTitle);

        const comparisonTable = document.createElement("div");
        comparisonTable.className = "yummy-swap-comparison-table";
        const comparisonHeader = document.createElement("div");
        comparisonHeader.className = "yummy-swap-comparison-row is-header";
        ["Yang dibandingkan", "Makananmu", "Ide Spider"].forEach((text) => {
            const cell = document.createElement("span");
            cell.textContent = text;
            comparisonHeader.appendChild(cell);
        });
        comparisonTable.appendChild(comparisonHeader);

        [
            ["energy_kcal", "Energi", "kkal"],
            ["total_sugars_g", "Gula total", "g"],
            ["fiber_g", "Serat", "g"]
        ].forEach(([key, label, unit]) => {
            const row = document.createElement("div");
            row.className = "yummy-swap-comparison-row";
            const nutrientLabel = document.createElement("span");
            nutrientLabel.textContent = label;
            const scannedValue = document.createElement("span");
            scannedValue.textContent = formatNutrientRange(scannedNutrition[key], unit);
            const alternativeValue = document.createElement("span");
            alternativeValue.textContent = formatNutrientRange(nutrition[key], unit);
            row.append(nutrientLabel, scannedValue, alternativeValue);
            comparisonTable.appendChild(row);
        });
        comparisonBlock.appendChild(comparisonTable);
        const comparisonDetails = document.createElement("details");
        comparisonDetails.className = "yummy-swap-comparison-details";
        const comparisonSummary = document.createElement("summary");
        comparisonSummary.textContent = "Lihat perbandingan nutrisi";
        comparisonDetails.append(comparisonSummary, comparisonBlock);

        const reason = document.createElement("p");
        reason.className = "yummy-swap-reason";
        reason.textContent = `Kenapa Spider memilihnya: ${recommendation.comparison}`;

        const badge = document.createElement("span");
        badge.className = "yummy-swap-badge";
        badge.textContent = recommendation.badge || "Ide dari Spider";

        const favoriteButton = document.createElement("button");
        favoriteButton.className = "yummy-swap-favorite";
        favoriteButton.type = "button";
        const favoriteId = recommendation.name.trim().toLocaleLowerCase("id-ID");
        updateFavoriteButton(
            favoriteButton,
            savedFavorites.some((favorite) => favorite.id === favoriteId)
        );
        favoriteButton.addEventListener("click", () =>
            toggleSavedFavorite(recommendation, favoriteButton)
        );

        content.append(
            top,
            name,
            description,
            serving,
            nutritionList,
            comparisonDetails,
            reason,
            badge,
            favoriteButton
        );

        const sources = document.createElement("div");
        sources.className = "yummy-swap-sources";
        if (recommendation.nutrition_source_url) {
            const source = document.createElement("a");
            source.className = "yummy-swap-source-link";
            source.href = recommendation.nutrition_source_url;
            source.target = "_blank";
            source.rel = "noopener noreferrer";
            source.textContent = "Lihat catatan gizi sumber";
            sources.appendChild(source);
        }

        if (recommendation.image_source_url) {
            const imageSource = document.createElement("a");
            imageSource.className = "yummy-swap-source-link";
            imageSource.href = recommendation.image_source_url;
            imageSource.target = "_blank";
            imageSource.rel = "noopener noreferrer";
            imageSource.textContent = recommendation.image_credit
                ? `Foto: ${recommendation.image_credit}${recommendation.image_license ? ` · ${recommendation.image_license}` : ""}`
                : "Lihat sumber foto";
            sources.appendChild(imageSource);
        }
        if (sources.childElementCount > 0) {
            content.appendChild(sources);
        }
        card.append(imageWrap, content);
        yummySwapGrid.appendChild(card);
    });

    if (recommendations.length === 0) {
        const unavailable = document.createElement("p");
        unavailable.className = "yummy-swap-unavailable";
        unavailable.textContent = comparison && comparison.yummy_swap_note
            ? comparison.yummy_swap_note
            : "Belum ada ide yang cocok dengan catatan gizi yang tersedia kali ini. Coba foto lain nanti, ya.";
        yummySwapGrid.appendChild(unavailable);
    }

    yummySwapMessage.textContent = comparison && comparison.yummy_assistant_message
        ? comparison.yummy_assistant_message
        : "Spider masih mencari ide yang pas dengan makananmu. Kita coba lagi nanti, ya!";
    yummySwapSource.textContent = comparison && comparison.yummy_swap_source_note
        ? comparison.yummy_swap_source_note
        : "";
}

function renderAnalysis(data) {
    const analysis = data.analysis;
    currentScanId = data.scan_id;
    currentFoodName = analysis.food_name;
    analysisResultImage.src = previewUrl;
    analysisFoodName.textContent = analysis.food_name;
    analysisDescription.textContent = analysis.description;
    renderSpiderInsight(analysis);
    renderDidYouKnow(analysis);
    analysisConfidence.textContent = {
        low: "Spider masih menebak",
        medium: "Spider cukup yakin",
        high: "Spider yakin"
    }[analysis.confidence];
    analysisSugarRange.textContent = formatNutrientRange(
        analysis.nutrition && analysis.nutrition.total_sugars_g,
        "g"
    );
    const portionRange = analysis.portion_min_grams !== null &&
        analysis.portion_min_grams !== undefined &&
        analysis.portion_max_grams !== null &&
        analysis.portion_max_grams !== undefined
        ? formatNutrientRange({
            min: Number(analysis.portion_min_grams),
            max: Number(analysis.portion_max_grams)
        }, "g")
        : analysis.portion_grams
            ? `sekitar ${formatSugar(analysis.portion_grams)} g`
            : "";
    analysisPortion.textContent = portionRange
        ? portionRange
        : analysis.portion_description || "Estimasi porsi belum tersedia.";
    renderNutritionSummary(analysis);
    renderHealthyMission(analysis);
    renderYummySwap(data.comparison, analysis);
    saveAnalysisStatus.textContent = "";
    saveAnalysisBtn.hidden = false;
    const sugarRange = analysis.nutrition && analysis.nutrition.total_sugars_g;
    const canSaveSugar = sugarRange &&
        typeof sugarRange.min === "number" &&
        Number.isFinite(sugarRange.min) &&
        typeof sugarRange.max === "number" &&
        Number.isFinite(sugarRange.max);
    saveAnalysisBtn.disabled = !canSaveSugar;
    if (!canSaveSugar) {
        saveAnalysisBtn.textContent = "Catatan gula belum siap";
        saveAnalysisStatus.textContent =
            "Spider belum menemukan angka gula dari catatan pangan yang cocok, jadi hasil ini belum bisa disimpan sebagai catatan gula.";
    }
    analysisResults.hidden = false;
}

async function analyzeFood() {
    if (!selectedFoodFile) {
        scannerStatus.textContent = "Pilih atau jepret foto makanan dulu, ya.";
        return;
    }

    resetAnalysis();
    scanFoodBtn.disabled = true;
    scannerStatus.classList.remove("is-error");
    scannerStatus.textContent = "Spider sedang mengenali makananmu. Sebentar, ya! 🕷️";

    const formData = new FormData();
    formData.append("action", "analyze");
    formData.append("csrf_token", csrfToken);
    formData.append("image", selectedFoodFile, selectedFoodFile.name || "food-photo.jpg");

    try {
        let response;
        try {
            response = await fetch("food_analysis.php", {
                method: "POST",
                body: formData,
                credentials: "same-origin"
            });
        } catch (requestError) {
            console.error("Spider Food Scanner did not receive an HTTP response.", requestError);
            throw new Error("Server Spider tidak merespons. Periksa koneksi Apache, lalu coba lagi.");
        }

        const responseText = await response.text();
        let result;
        try {
            result = JSON.parse(responseText);
        } catch {
            if (!response.ok && response.status >= 500) {
                throw new Error(
                    `Server scanner mengembalikan HTTP ${response.status} tanpa respons JSON. Periksa log PHP/Apache.`
                );
            }
            throw new Error(
                `Respons scanner tidak valid (HTTP ${response.status}). Coba lagi nanti.`
            );
        }

        if (!response.ok || !result || result.success !== true) {
            const message = result && typeof result.message === "string"
                ? result.message
                : `Analisis gagal (HTTP ${response.status}).`;
            throw new Error(message);
        }

        if (!result.analysis || !result.scan_id) {
            throw new Error("Hasilnya belum lengkap. Coba kirim fotonya sekali lagi, ya.");
        }

        renderAnalysis(result);
        const primaryNutrients = [
            "energy_kcal",
            "total_sugars_g",
            "fat_g",
            "carbohydrate_g",
            "protein_g"
        ];
        const availableNutrients = primaryNutrients.filter((key) =>
            hasNutrientRange(result.analysis.nutrition && result.analysis.nutrition[key])
        ).length;
        const nutritionSource = result.analysis.nutrition_source || {};
        const nutritionStatusLabels = {
            usda_available: "Data USDA tersedia.",
            ingredient_estimate: "Estimasi berdasarkan komposisi bahan.",
            insufficient_data: "Data belum cukup untuk dihitung."
        };
        const nutritionStatusLabel = nutritionStatusLabels[nutritionSource.status];

        if (availableNutrients === 0) {
            const sourceNote = nutritionSource.note;
            scannerStatus.textContent = nutritionStatusLabel
                ? `${nutritionStatusLabel} ${sourceNote || ""}`.trim()
                : sourceNote ||
                    "Data nutrisi belum ditemukan untuk makanan ini. Spider tidak akan menebak angkanya.";
        } else if (nutritionStatusLabel) {
            const availabilityNote = availableNutrients < primaryNutrients.length
                ? `${availableNutrients} dari 5 indikator nutrisi utama tersedia.`
                : "Kelima indikator nutrisi utama tersedia.";
            const estimateNote = nutritionSource.status === "ingredient_estimate"
                ? nutritionSource.note || ""
                : "";
            scannerStatus.textContent =
                `${nutritionStatusLabel} ${availabilityNote} ${estimateNote}`.trim();
        } else if (availableNutrients < primaryNutrients.length) {
            scannerStatus.textContent =
                `${availableNutrients} dari 5 nutrisi utama tersedia. Nilai lainnya belum ditemukan.`;
        } else {
            scannerStatus.textContent = "Selesai! Ini perkiraan dari foto, jadi porsinya bisa sedikit berbeda. 💗";
        }
    } catch (error) {
        scannerStatus.classList.add("is-error");
        scannerStatus.textContent = error.message ||
            "Spider belum berhasil membaca foto ini. Pastikan gambarnya jelas, lalu coba lagi.";
    } finally {
        scanFoodBtn.disabled = false;
    }
}

async function saveAnalysis() {
    if (!currentScanId || analysisSaving) {
        return;
    }

    analysisSaving = true;
    saveAnalysisBtn.disabled = true;
    saveAnalysisStatus.classList.remove("is-error");
    saveAnalysisStatus.textContent = "Spider sedang menyimpan catatanmu...";

    const formData = new FormData();
    formData.append("action", "save");
    formData.append("csrf_token", csrfToken);
    formData.append("scan_id", currentScanId);

    try {
        const response = await fetch("food_analysis.php", {
            method: "POST",
            body: formData,
            credentials: "same-origin"
        });
        const result = await response.json();

        if (!response.ok || !result.success) {
            throw new Error(result.message || "Catatan belum tersimpan. Coba lagi sebentar, ya.");
        }

        currentScanId = "";
        saveAnalysisBtn.textContent = "Tersimpan ke Catatan";
        saveAnalysisStatus.textContent = result.message;
    } catch (error) {
        saveAnalysisBtn.disabled = false;
        saveAnalysisStatus.classList.add("is-error");
        saveAnalysisStatus.textContent = error.message ||
            "Catatan belum tersimpan. Coba lagi sebentar, ya.";
    } finally {
        analysisSaving = false;
    }
}

async function openCamera(camera) {
    if (cameraOpening) {
        return;
    }

    if (!navigator.mediaDevices ||
        typeof navigator.mediaDevices.getUserMedia !== "function") {
        scannerStatus.textContent = window.isSecureContext
            ? "Browser ini belum bisa membuka kamera. Kamu tetap bisa memilih foto dari galeri."
            : "Kamera perlu dibuka lewat localhost atau koneksi aman. Untuk sekarang, pilih foto dari galeri, ya.";
        cameraInput.click();
        return;
    }

    cameraOpening = true;
    const requestId = ++cameraRequestId;
    releaseCameraStream();
    cameraStage.hidden = true;
    cameraReview.hidden = true;
    photoPreview.hidden = true;
    scannerChoices.hidden = true;
    scannerStatus.textContent = "Spider sedang menyiapkan kamera...";
    cameraSelect.disabled = true;
    switchCameraBtn.disabled = true;
    takePhotoBtn.disabled = true;
    capturePhotoBtn.disabled = true;

    try {
        let stream;

        try {
            stream = await navigator.mediaDevices.getUserMedia(
                getCameraConstraints(camera)
            );
        } catch (error) {
            if (requestId !== cameraRequestId) {
                return;
            }

            const canTryDefaultCamera = !camera &&
                error.name !== "NotReadableError" &&
                (error.name === "NotFoundError" ||
                    error.name === "OverconstrainedError");

            if (!canTryDefaultCamera) {
                showCameraFailure(getCameraFailureMessage(error, camera));
                return;
            }

            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    audio: false,
                    video: true
                });
            } catch (fallbackError) {
                showCameraFailure(
                    getCameraFailureMessage(error, camera, fallbackError)
                );
                return;
            }
        }

        if (requestId !== cameraRequestId) {
            stream.getTracks().forEach((track) => track.stop());
            return;
        }

        cameraStream = stream;
        cameraVideo.srcObject = cameraStream;
        cameraStage.hidden = false;

        try {
            await cameraVideo.play();
            await waitForVideoReady();
        } catch (error) {
            showCameraFailure(
                `Kamera berhasil terhubung, tetapi live preview gagal (${describeCameraError(error)}).`
            );
            return;
        }

        capturePhotoBtn.disabled = false;

        const videoTrack = cameraStream.getVideoTracks()[0];
        const settings = videoTrack && videoTrack.getSettings
            ? videoTrack.getSettings()
            : {};

        activeCameraId = settings.deviceId || (camera && camera.deviceId) || "";
        const requestedIndex = availableCameras.indexOf(camera);
        if (requestedIndex >= 0) {
            activeCameraIndex = requestedIndex;
        }

        await refreshCameraList();

        if (activeCameraId) {
            const activeIndex = availableCameras.findIndex(
                (device) => device.deviceId === activeCameraId
            );
            if (activeIndex >= 0) {
                activeCameraIndex = activeIndex;
                cameraSelect.value = String(activeIndex);
            }
        }

        scannerStatus.textContent = "";
    } finally {
        if (requestId === cameraRequestId) {
            cameraOpening = false;
            cameraSelect.disabled = false;
            switchCameraBtn.disabled = false;
            takePhotoBtn.disabled = false;
        }
    }
}

async function startPreferredCamera() {
    scannerStatus.textContent = "";
    await refreshCameraList();

    const camera = availableCameras.find(
        (device) => device.facingMode === "environment"
    ) || availableCameras[0] || null;

    if (camera) {
        activeCameraIndex = availableCameras.indexOf(camera);
        cameraSelect.value = String(activeCameraIndex);
    }

    await openCamera(camera);
}

async function switchToSelectedCamera() {
    const selectedIndex = Number.parseInt(cameraSelect.value, 10);
    const camera = availableCameras[selectedIndex];

    if (camera) {
        activeCameraIndex = selectedIndex;
        await openCamera(camera);
    }
}

takePhotoBtn.addEventListener("click", startPreferredCamera);

uploadPhotoBtn.addEventListener("click", () => {
    galleryInput.click();
});

cameraSelect.addEventListener("change", switchToSelectedCamera);

switchCameraBtn.addEventListener("click", async () => {
    if (availableCameras.length <= 1 || cameraOpening) {
        return;
    }

    const currentIndex = activeCameraIndex >= 0
        ? activeCameraIndex
        : Number.parseInt(cameraSelect.value, 10);
    const nextIndex = (currentIndex + 1) % availableCameras.length;
    cameraSelect.value = String(nextIndex);
    activeCameraIndex = nextIndex;
    await switchToSelectedCamera();
});

galleryInput.addEventListener("change", () => {
    showPhoto(galleryInput.files[0]);
    galleryInput.value = "";
});

cameraInput.addEventListener("change", () => {
    showPhoto(cameraInput.files[0]);
    cameraInput.value = "";
});

capturePhotoBtn.addEventListener("click", () => {
    if (!cameraVideo.videoWidth || !cameraVideo.videoHeight) {
        scannerStatus.textContent = "Kameranya belum siap. Tunggu sebentar, lalu jepret lagi, ya.";
        return;
    }

    const canvas = document.createElement("canvas");
    canvas.width = cameraVideo.videoWidth;
    canvas.height = cameraVideo.videoHeight;
    const context = canvas.getContext("2d");

    if (!context) {
        scannerStatus.textContent = "Foto belum bisa disiapkan oleh perangkat ini. Coba lagi, ya.";
        return;
    }

    context.drawImage(cameraVideo, 0, 0);
    canvas.toBlob((blob) => {
        if (!blob) {
            scannerStatus.textContent = "Jepretannya belum jadi. Yuk, coba sekali lagi!";
            return;
        }

        if (cameraReviewUrl) {
            URL.revokeObjectURL(cameraReviewUrl);
        }

        capturedBlob = blob;
        cameraReviewUrl = URL.createObjectURL(blob);
        capturedImage.src = cameraReviewUrl;
        cameraStage.hidden = true;
        cameraReview.hidden = false;
        scannerStatus.textContent = "";
    }, "image/jpeg", 0.92);
});

retakePhotoBtn.addEventListener("click", async () => {
    cameraReview.hidden = true;
    cameraStage.hidden = false;
    scannerStatus.textContent = "";
    capturePhotoBtn.disabled = true;

    try {
        await cameraVideo.play();
        await waitForVideoReady();
        capturePhotoBtn.disabled = false;
    } catch (error) {
        stopCamera();
        scannerStatus.textContent =
            `Kamera belum bisa dilanjutkan (${describeCameraError(error)}). Coba ambil foto lagi, ya.`;
    }
});

useThisPhotoBtn.addEventListener("click", () => {
    if (!capturedBlob) {
        scannerStatus.textContent = "Jepret foto dulu sebelum memilihnya, ya.";
        return;
    }

    showPhoto(new File([capturedBlob], "food-photo.jpg", { type: "image/jpeg" }));
});

cancelCameraBtn.addEventListener("click", () => {
    stopCamera();
});

changePhotoBtn.addEventListener("click", () => {
    selectedFoodFile = null;
    resetAnalysis();
    photoPreview.hidden = true;
    scannerChoices.hidden = false;
    if (previewUrl) {
        URL.revokeObjectURL(previewUrl);
        previewUrl = null;
    }
    previewImage.removeAttribute("src");
    scannerStatus.classList.remove("is-error");
    scannerStatus.textContent = "";
});

scanFoodBtn.addEventListener("click", analyzeFood);
saveAnalysisBtn.addEventListener("click", saveAnalysis);

missionCompleteBtn.addEventListener("click", () => {
    if (missionCompleteBtn.getAttribute("aria-pressed") === "true") {
        return;
    }

    try {
        const savedMissions = readSavedMissions() || [];
        const hasSavedMission = savedMissions.some((mission) =>
            mission.foodName === currentFoodName &&
            mission.challenge === healthyMissionText.textContent
        );
        if (!hasSavedMission) {
            savedMissions.push({
                foodName: currentFoodName,
                challenge: healthyMissionText.textContent,
                completedAt: new Date().toISOString()
            });
        }
        window.localStorage.setItem(missionsStorageKey, JSON.stringify(savedMissions));
        missionCompleteBtn.disabled = true;
        missionCompleteBtn.setAttribute("aria-pressed", "true");
        missionCompleteBtn.classList.add("is-complete");
        missionCompleteBtn.textContent = "Tantangan tersimpan 💗";
        missionSaveStatus.classList.remove("is-error");
        missionSaveStatus.textContent = "Tantangan selesai dan tersimpan di browser ini.";
    } catch (error) {
        console.error("Could not save the completed Spider mission in the browser.", error);
        missionSaveStatus.classList.add("is-error");
        missionSaveStatus.textContent = "Browser ini belum bisa menyimpan misi. Kamu tetap bisa mencobanya tanpa menyimpan.";
    }
});

didYouKnowToggle.addEventListener("click", () => {
    const isExpanded = didYouKnowToggle.getAttribute("aria-expanded") === "true";
    didYouKnowToggle.setAttribute("aria-expanded", String(!isExpanded));
    didYouKnowContent.hidden = isExpanded;
    didYouKnowToggle.textContent = isExpanded
        ? "Cari tahu lebih lanjut"
        : "Sembunyikan fakta ↑";
});

nutritionDetailToggle.addEventListener("click", () => {
    const isExpanded = nutritionDetailToggle.getAttribute("aria-expanded") === "true";
    nutritionDetailToggle.setAttribute("aria-expanded", String(!isExpanded));
    nutritionDetailContent.hidden = isExpanded;
    nutritionDetailToggle.textContent = isExpanded
        ? "Lihat detail nutrisi"
        : "Tutup detail nutrisi";
});

if (navigator.mediaDevices &&
    typeof navigator.mediaDevices.addEventListener === "function") {
    navigator.mediaDevices.addEventListener("devicechange", refreshCameraList);
}

refreshCameraList();

window.addEventListener("pagehide", () => {
    stopCamera();

    if (previewUrl) {
        URL.revokeObjectURL(previewUrl);
    }
});
