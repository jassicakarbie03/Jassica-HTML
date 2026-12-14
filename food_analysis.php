<?php
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

function respond($status, $message, $data = [])
{
    http_response_code($status);
    echo json_encode(array_merge([
        "success" => $status >= 200 && $status < 300,
        "message" => $message
    ], $data), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function describeError($error)
{
    $name = isset($error["name"]) && is_string($error["name"])
        ? $error["name"]
        : "UnknownError";
    $message = isset($error["message"]) && is_string($error["message"])
        ? $error["message"]
        : "Detail tidak tersedia.";

    return $name . ": " . $message;
}

function isGeminiDailyQuotaExceeded($errorResponse)
{
    $error = is_array($errorResponse)
        ? ($errorResponse["error"] ?? [])
        : [];
    if (!is_array($error)) {
        return false;
    }

    $message = strtolower((string) ($error["message"] ?? ""));
    if (strpos($message, "per day") !== false ||
        strpos($message, "daily quota") !== false) {
        return true;
    }

    $details = $error["details"] ?? [];
    if (!is_array($details)) {
        return false;
    }

    foreach ($details as $detail) {
        if (!is_array($detail)) {
            continue;
        }

        $quotaId = strtolower((string) ($detail["quotaId"] ?? ""));
        $description = strtolower((string) ($detail["description"] ?? ""));
        if (strpos($quotaId, "perday") !== false ||
            strpos($description, "per day") !== false ||
            strpos($description, "daily quota") !== false) {
            return true;
        }

        $violations = $detail["violations"] ?? [];
        if (!is_array($violations)) {
            continue;
        }

        foreach ($violations as $violation) {
            if (!is_array($violation)) {
                continue;
            }

            $quotaId = strtolower((string) ($violation["quotaId"] ?? ""));
            $description = strtolower((string) ($violation["description"] ?? ""));
            if (strpos($quotaId, "perday") !== false ||
                strpos($description, "per day") !== false ||
                strpos($description, "daily quota") !== false) {
                return true;
            }
        }
    }

    return false;
}

function validText($value, $maxLength)
{
    return is_string($value) &&
        trim($value) !== "" &&
        strlen($value) <= $maxLength;
}

function validTextList($value, $maximumItems, $maximumLength, $allowEmpty)
{
    if (!is_array($value) || count($value) > $maximumItems) {
        return false;
    }

    if (!$allowEmpty && count($value) === 0) {
        return false;
    }

    foreach ($value as $item) {
        if (!validText($item, $maximumLength)) {
            return false;
        }
    }

    return true;
}

function normalizeAnalysis($analysis)
{
    if (!is_array($analysis) ||
        !validText($analysis["food_name"] ?? null, 120) ||
        !validText($analysis["description"] ?? null, 500) ||
        !validText($analysis["portion_description"] ?? null, 180) ||
        !validText($analysis["assumptions"] ?? null, 700) ||
        !validTextList($analysis["visible_ingredients"] ?? null, 8, 120, true) ||
        !validTextList($analysis["possible_ingredients"] ?? null, 8, 120, true) ||
        !validTextList($analysis["possible_sugary_ingredients"] ?? null, 8, 120, true) ||
        !validTextList($analysis["health_impacts"] ?? null, 5, 280, false) ||
        !validTextList($analysis["recommendations"] ?? null, 6, 240, false)) {
        return null;
    }

    $categories = ["beverage", "fruit", "dessert", "grain", "savory", "mixed_meal", "other"];
    $category = $analysis["food_category"] ?? "";
    $confidence = $analysis["confidence"] ?? null;
    $coverage = $analysis["component_coverage"] ?? "";
    $portionGrams = $analysis["portion_grams"] ?? null;
    $portionMinimum = $analysis["portion_min_grams"] ?? $portionGrams;
    $portionMaximum = $analysis["portion_max_grams"] ?? $portionGrams;
    $foodSearchTerm = $analysis["food_search_term"] ?? "";

    if (!in_array($category, $categories, true) ||
        !in_array($coverage, ["complete", "partial", "unknown"], true) ||
        !is_string($foodSearchTerm) ||
        strlen($foodSearchTerm) > 180) {
        return null;
    }

    foreach ([$portionGrams, $portionMinimum, $portionMaximum] as $portionValue) {
        if ($portionValue !== null &&
            (!is_numeric($portionValue) ||
                !is_finite((float) $portionValue) ||
                (float) $portionValue <= 0 ||
                (float) $portionValue > 5000)) {
            return null;
        }
    }

    if ($portionGrams === null &&
        $portionMinimum !== null &&
        $portionMaximum !== null) {
        $portionGrams = ((float) $portionMinimum + (float) $portionMaximum) / 2;
    }

    if ($portionMinimum !== null &&
        $portionMaximum !== null &&
        (float) $portionMinimum > (float) $portionMaximum) {
        return null;
    }

    if (!in_array($confidence, ["low", "medium", "high"], true)) {
        return null;
    }

    $ingredientEstimates = $analysis["ingredient_estimates"] ?? null;
    if (!is_array($ingredientEstimates) || count($ingredientEstimates) > 6) {
        return null;
    }

    $normalizedIngredients = [];
    foreach ($ingredientEstimates as $ingredient) {
        if (!is_array($ingredient)) {
            return null;
        }

        $minimumGrams = $ingredient["minimum_grams"] ?? null;
        $maximumGrams = $ingredient["maximum_grams"] ?? null;
        $presence = $ingredient["presence"] ?? "";

        if (!is_array($ingredient) ||
            !validText($ingredient["name"] ?? null, 100) ||
            !validText($ingredient["search_term"] ?? null, 180) ||
            !is_numeric($minimumGrams) ||
            !is_numeric($maximumGrams) ||
            !is_finite((float) $minimumGrams) ||
            !is_finite((float) $maximumGrams) ||
            (float) $minimumGrams < 0 ||
            (float) $maximumGrams <= 0 ||
            (float) $minimumGrams > (float) $maximumGrams ||
            (float) $maximumGrams > 5000 ||
            !in_array($presence, ["visible", "likely", "possible"], true)) {
            return null;
        }

        $normalizedIngredients[] = [
            "name" => trim($ingredient["name"]),
            "search_term" => trim($ingredient["search_term"]),
            "minimum_grams" => (float) $minimumGrams,
            "maximum_grams" => (float) $maximumGrams,
            "presence" => $presence
        ];
    }

    $candidateData = $analysis["recommendation_candidates"] ?? null;
    if (!is_array($candidateData) || count($candidateData) > 8) {
        return null;
    }

    $normalizedCandidates = [];
    foreach ($candidateData as $candidate) {
        if (!is_array($candidate)) {
            return null;
        }

        $servingGrams = $candidate["serving_grams"] ?? null;
        $tasteSimilarity = $candidate["taste_similarity"] ?? null;
        $foodFit = $candidate["food_fit"] ?? null;

        if (!is_array($candidate) ||
            !validText($candidate["name"] ?? null, 120) ||
            !validText($candidate["search_term"] ?? null, 180) ||
            !validText($candidate["taste_description"] ?? null, 240) ||
            !is_numeric($servingGrams) ||
            !is_finite((float) $servingGrams) ||
            (float) $servingGrams <= 0 ||
            (float) $servingGrams > 3000 ||
            !is_numeric($tasteSimilarity) ||
            (int) $tasteSimilarity < 1 ||
            (int) $tasteSimilarity > 5 ||
            (float) $tasteSimilarity !== (float) (int) $tasteSimilarity ||
            !is_numeric($foodFit) ||
            (int) $foodFit < 1 ||
            (int) $foodFit > 5 ||
            (float) $foodFit !== (float) (int) $foodFit) {
            return null;
        }

        $normalizedCandidates[] = [
            "name" => trim($candidate["name"]),
            "search_term" => trim($candidate["search_term"]),
            "taste_description" => trim($candidate["taste_description"]),
            "serving_grams" => (float) $servingGrams,
            "taste_similarity" => (int) $tasteSimilarity,
            "food_fit" => (int) $foodFit
        ];
    }

    return [
        "food_name" => trim($analysis["food_name"]),
        "food_category" => $category,
        "description" => trim($analysis["description"]),
        "portion_description" => trim($analysis["portion_description"]),
        "portion_grams" => $portionGrams === null ? null : (float) $portionGrams,
        "portion_min_grams" => $portionMinimum === null ? null : (float) $portionMinimum,
        "portion_max_grams" => $portionMaximum === null ? null : (float) $portionMaximum,
        "food_search_term" => trim($foodSearchTerm),
        "visible_ingredients" => array_values($analysis["visible_ingredients"]),
        "possible_ingredients" => array_values($analysis["possible_ingredients"]),
        "ingredient_estimates" => $normalizedIngredients,
        "component_coverage" => $coverage,
        "confidence" => $confidence,
        "assumptions" => trim($analysis["assumptions"]),
        "possible_sugary_ingredients" => array_values($analysis["possible_sugary_ingredients"]),
        "recommendation_candidates" => $normalizedCandidates,
        "health_impacts" => array_values($analysis["health_impacts"]),
        "recommendations" => array_values($analysis["recommendations"]),
        "sugar_min_g" => null,
        "sugar_max_g" => null,
        "nutrition" => null
    ];
}

function getAnalysisSchema()
{
    $stringList = [
        "type" => "array",
        "items" => ["type" => "string"]
    ];
    $ingredient = [
        "type" => "object",
        "properties" => [
            "name" => ["type" => "string"],
            "search_term" => ["type" => "string"],
            "minimum_grams" => ["type" => "number"],
            "maximum_grams" => ["type" => "number"],
            "presence" => [
                "type" => "string",
                "enum" => ["visible", "likely", "possible"]
            ]
        ],
        "required" => ["name", "search_term", "minimum_grams", "maximum_grams", "presence"],
        "additionalProperties" => false
    ];
    $candidate = [
        "type" => "object",
        "properties" => [
            "name" => ["type" => "string"],
            "search_term" => ["type" => "string"],
            "taste_description" => ["type" => "string"],
            "serving_grams" => ["type" => "number"],
            "taste_similarity" => ["type" => "integer"],
            "food_fit" => ["type" => "integer"]
        ],
        "required" => [
            "name",
            "search_term",
            "taste_description",
            "serving_grams",
            "taste_similarity",
            "food_fit"
        ],
        "additionalProperties" => false
    ];

    return [
        "type" => "object",
        "properties" => [
            "food_name" => ["type" => "string"],
            "food_category" => [
                "type" => "string",
                "enum" => ["beverage", "fruit", "dessert", "grain", "savory", "mixed_meal", "other"]
            ],
            "description" => ["type" => "string"],
            "portion_description" => ["type" => "string"],
            "portion_grams" => ["type" => ["number", "null"]],
            "portion_min_grams" => ["type" => ["number", "null"]],
            "portion_max_grams" => ["type" => ["number", "null"]],
            "food_search_term" => ["type" => "string"],
            "visible_ingredients" => $stringList,
            "possible_ingredients" => $stringList,
            "ingredient_estimates" => [
                "type" => "array",
                "items" => $ingredient
            ],
            "component_coverage" => [
                "type" => "string",
                "enum" => ["complete", "partial", "unknown"]
            ],
            "confidence" => [
                "type" => "string",
                "enum" => ["low", "medium", "high"]
            ],
            "assumptions" => ["type" => "string"],
            "possible_sugary_ingredients" => $stringList,
            "recommendation_candidates" => [
                "type" => "array",
                "items" => $candidate
            ],
            "health_impacts" => $stringList,
            "recommendations" => $stringList
        ],
        "required" => [
            "food_name",
            "food_category",
            "description",
            "portion_description",
            "portion_grams",
            "portion_min_grams",
            "portion_max_grams",
            "food_search_term",
            "visible_ingredients",
            "possible_ingredients",
            "ingredient_estimates",
            "component_coverage",
            "confidence",
            "assumptions",
            "possible_sugary_ingredients",
            "recommendation_candidates",
            "health_impacts",
            "recommendations"
        ],
        "additionalProperties" => false
    ];
}

function getHealthyAlternativePlan($analysis)
{
    $foodText = strtolower(
        $analysis["food_name"] . " " .
        implode(" ", $analysis["possible_sugary_ingredients"])
    );

    $beveragePattern = '/\b(minuman|drink|beverage|tea|teh|coffee|kopi|soda|juice|jus|milkshake|smoothie|boba|bubble|cola|lemonade)\b|hot chocolate|chocolate drink|chocolate milk|cocoa drink|es cokelat|cokelat (dingin|panas)/';
    $dessertPattern = '/\b(cake|kue|donut|doughnut|pastry|dessert|pudding|puding|cookie|biscuit|brownie|candy|permen|tart|wafer|chocolate|cokelat)\b|ice cream|es krim/';
    $grainPattern = '/\b(rice|nasi|noodle|mie|mi|pasta|cereal|sereal|oats?|oatmeal|porridge|bubur|bread|roti)\b/';
    $savoryPattern = '/\b(fried|goreng|chips|keripik|cracker|pizza|burger|ayam|chicken|ikan|fish|tofu|tempe|meat|daging|steak|savory|gurih)\b/';

    if (preg_match($beveragePattern, $foodText)) {
        return [
            "category" => "beverage",
            "alternatives" => [
                [
                    "name" => "Air putih",
                    "search_query" => "water tap drinking",
                    "match_terms" => ["water", "tap", "drinking"],
                    "image_query" => "glass of drinking water",
                    "serving_grams" => 250,
                    "serving_label" => "1 gelas (sekitar 250 g)",
                    "icon" => "💧",
                    "benefit" => "Membantu memenuhi kebutuhan cairan tanpa tambahan gula.",
                    "reason" => "Dapat menggantikan sebagian minuman manis. Hindari sirup atau pemanis agar tetap tanpa gula tambahan."
                ],
                [
                    "name" => "Teh hitam tawar",
                    "search_query" => "tea black brewed prepared with tap water",
                    "match_terms" => ["tea", "black", "brewed"],
                    "image_query" => "black tea cup",
                    "serving_grams" => 250,
                    "serving_label" => "1 cangkir (sekitar 250 g)",
                    "icon" => "🍵",
                    "benefit" => "Memberi pilihan minuman beraroma tanpa gula tambahan jika disajikan tawar.",
                    "reason" => "Bisa menjadi pengganti minuman bersirup; angka gizi hanya ditampilkan jika ditemukan pada data USDA."
                ]
            ],
            "assistant_message" => "Kalau sedang ingin minuman yang segar, air putih atau teh tawar bisa membantu mengurangi gula tambahan. Gula alami dalam buah utuh berbeda dari gula bebas dalam sirup atau minuman manis: buah utuh tetap membawa serat dan tidak dikategorikan sebagai gula bebas."
        ];
    }

    if (preg_match($dessertPattern, $foodText)) {
        return [
            "category" => "dessert",
            "alternatives" => [
                [
                    "name" => "Apel segar dengan kulit",
                    "search_query" => "apples fuji with skin raw",
                    "match_terms" => ["apples", "fuji", "skin", "raw"],
                    "image_query" => "fresh apple fruit",
                    "serving_grams" => 150,
                    "serving_label" => "Porsi contoh 150 g",
                    "icon" => "🍎",
                    "benefit" => "Buah utuh menyediakan serat; jumlah serat ditampilkan dari data USDA bila tersedia.",
                    "reason" => "Gula alami buah utuh bukan gula bebas. Karena itu, angka gula totalnya tidak bisa dibandingkan langsung dengan gula bebas pada makanan atau minuman manis."
                ],
                [
                    "name" => "Yogurt plain tanpa pemanis",
                    "search_query" => "yogurt plain whole milk",
                    "match_terms" => ["yogurt", "plain"],
                    "image_query" => "plain unsweetened yogurt bowl",
                    "serving_grams" => 170,
                    "serving_label" => "Porsi contoh 170 g",
                    "icon" => "🥣",
                    "benefit" => "Pilihan bercita rasa lembut; kandungan protein dan energi ditampilkan jika tersedia pada data USDA.",
                    "reason" => "Pilih yang plain tanpa pemanis tambahan. Gula total susu dapat mencakup laktosa alami, yang tidak otomatis termasuk gula bebas."
                ]
            ],
            "assistant_message" => "Untuk camilan manis, coba buah utuh atau yogurt plain tanpa pemanis. Buah utuh memang mengandung gula total alami, tetapi gula itu tidak sama dengan gula bebas dari sirup atau gula tambahan; serat buah juga tetap ikut termakan."
        ];
    }

    if (preg_match($grainPattern, $foodText)) {
        return [
            "category" => "grain",
            "alternatives" => [
                [
                    "name" => "Oat polos matang",
                    "search_query" => "oats cooked plain",
                    "match_terms" => ["oats", "cooked"],
                    "image_query" => "plain cooked oatmeal bowl",
                    "serving_grams" => 200,
                    "serving_label" => "1 mangkuk contoh (200 g)",
                    "icon" => "🥣",
                    "benefit" => "Serat dan energi dicantumkan bila tersedia pada catatan USDA yang cocok.",
                    "reason" => "Oat polos memberi opsi biji-bijian utuh; hindari varian instan dengan gula tambahan jika ingin mengurangi gula bebas."
                ],
                [
                    "name" => "Nasi merah matang",
                    "search_query" => "rice brown long grain cooked",
                    "match_terms" => ["rice", "brown", "cooked"],
                    "image_query" => "cooked brown rice bowl",
                    "serving_grams" => 150,
                    "serving_label" => "Porsi contoh 150 g",
                    "icon" => "🍚",
                    "benefit" => "Serat dan energi dicantumkan bila tersedia pada catatan USDA yang cocok.",
                    "reason" => "Bisa menjadi pilihan biji-bijian utuh untuk variasi menu; sesuaikan dengan lauk dan kebutuhan porsi."
                ]
            ],
            "assistant_message" => "Spider memilih opsi biji-bijian yang lebih sederhana. Cek takaran dan data seratnya, lalu pilih versi tanpa pemanis atau saus manis bila tujuanmu mengurangi gula tambahan."
        ];
    }

    if (preg_match($savoryPattern, $foodText)) {
        return [
            "category" => "savory",
            "alternatives" => [
                [
                    "name" => "Edamame rebus",
                    "search_query" => "edamame prepared frozen boiled",
                    "match_terms" => ["edamame", "boiled"],
                    "image_query" => "boiled edamame bowl",
                    "serving_grams" => 100,
                    "serving_label" => "Porsi contoh 100 g",
                    "icon" => "🫛",
                    "benefit" => "Protein dan serat ditampilkan jika tersedia pada data USDA.",
                    "reason" => "Bisa menjadi camilan atau lauk berbahan nabati; pilih rebus dan batasi garam atau saus tambahan."
                ],
                [
                    "name" => "Brokoli matang",
                    "search_query" => "broccoli cooked boiled drained",
                    "match_terms" => ["broccoli", "cooked"],
                    "image_query" => "steamed broccoli on plate",
                    "serving_grams" => 100,
                    "serving_label" => "Porsi contoh 100 g",
                    "icon" => "🥦",
                    "benefit" => "Serat dan energi ditampilkan bila tersedia pada catatan USDA yang cocok.",
                    "reason" => "Menambah sayuran pada piring; cara masak sederhana membantu menghindari gula dari saus manis."
                ]
            ],
            "assistant_message" => "Untuk menu gurih, Spider menyarankan pilihan pendamping yang sederhana. Ini bukan pengganti semua kebutuhan makan; cocokkan dengan lauk, cara masak, dan ukuran porsi yang sesuai."
        ];
    }

    return [
        "category" => "snack",
        "alternatives" => [
            [
                "name" => "Apel segar dengan kulit",
                "search_query" => "apples fuji with skin raw",
                "match_terms" => ["apples", "fuji", "skin", "raw"],
                "image_query" => "fresh apple fruit",
                "serving_grams" => 150,
                "serving_label" => "Porsi contoh 150 g",
                "icon" => "🍎",
                "benefit" => "Buah utuh menyediakan serat; jumlah serat ditampilkan dari data USDA bila tersedia.",
                "reason" => "Gula alami buah utuh bukan gula bebas dan dikonsumsi bersama serat buah."
            ],
            [
                "name" => "Yogurt plain tanpa pemanis",
                "search_query" => "yogurt plain whole milk",
                "match_terms" => ["yogurt", "plain"],
                "image_query" => "plain unsweetened yogurt bowl",
                "serving_grams" => 170,
                "serving_label" => "Porsi contoh 170 g",
                "icon" => "🥣",
                "benefit" => "Kandungan protein dan energi ditampilkan jika tersedia pada data USDA.",
                "reason" => "Pilih plain tanpa pemanis tambahan; gula total dapat mencakup laktosa alami."
            ]
        ],
        "assistant_message" => "Spider memilih dua ide camilan sederhana. Bandingkan angka yang bersumber dari USDA dan ingat: gula alami dalam buah utuh atau susu tidak otomatis sama dengan gula bebas."
    ];
}

function getYummySwapPlan($analysis)
{
    $category = getHealthyAlternativePlan($analysis)["category"];
    $plans = [
        "beverage" => [
            "assistant_message" => "Masih mau yang enak? Bisa banget 💗 Untuk minuman cokelat, coba pilih racikan tanpa sirup atau pemanis tambahan. Rasanya tetap menyenangkan, dan kamu bisa mengatur sendiri tingkat manisnya.",
            "recommendations" => [
                [
                    "title" => "Closest Taste",
                    "name" => "Healthy Choco Milk",
                    "description" => "Kakao murni, susu plain, es, dan sedikit kayu manis—tanpa sirup.",
                    "reason" => "Rasa cokelatnya tetap familiar. Jika dibuat tanpa pemanis tambahan, gula tambahan bisa dikurangi; susu plain tetap memiliki gula alami berupa laktosa.",
                    "badge" => "lebih rendah gula",
                    "icon" => "🍫"
                ],
                [
                    "title" => "Healthier Choice",
                    "name" => "Banana Milk Smoothie",
                    "description" => "Pisang matang diblender dengan susu plain dan es, tanpa gula atau susu kental manis.",
                    "reason" => "Pisang memberi rasa manis dan tekstur creamy; minuman ini tetap mengandung gula total alami dari pisang dan susu.",
                    "badge" => "manis alami",
                    "icon" => "🍌"
                ],
                [
                    "title" => "Spider’s Favorite",
                    "name" => "Watermelon Cooler",
                    "description" => "Semangka potong dengan air dingin dan es, tanpa sirup dan tidak disaring.",
                    "reason" => "Pilihan yang segar dengan rasa buah; semangka tetap mengandung gula alami, jadi nikmati dalam porsi wajar.",
                    "badge" => "lebih segar",
                    "icon" => "🍉"
                ]
            ]
        ],
        "dessert" => [
            "assistant_message" => "Masih ingin camilan manis? Bisa banget 💗 Pilih buah utuh atau yogurt plain, lalu tambahkan rasa dari kayu manis atau buah—bukan harus dari sirup.",
            "recommendations" => [
                [
                    "title" => "Closest Taste",
                    "name" => "Yogurt Berry Cup",
                    "description" => "Yogurt plain dengan stroberi atau beri segar dan sedikit kayu manis.",
                    "reason" => "Rasanya tetap creamy dan manis-segar; pilih yogurt tanpa pemanis dan tambahkan buah secukupnya.",
                    "badge" => "manis alami",
                    "icon" => "🍓"
                ],
                [
                    "title" => "Healthier Choice",
                    "name" => "Baked Cinnamon Apple",
                    "description" => "Apel panggang dengan kayu manis, tanpa sirup atau gula tabur.",
                    "reason" => "Buah utuh memberi rasa manis tanpa perlu topping gula tambahan; gula alami buah bukan gula bebas.",
                    "badge" => "lebih segar",
                    "icon" => "🍎"
                ],
                [
                    "title" => "Spider’s Favorite",
                    "name" => "Frozen Banana Bites",
                    "description" => "Potongan pisang dingin dengan taburan kakao murni tanpa pemanis.",
                    "reason" => "Camilan dingin yang sederhana dan tetap terasa seperti dessert; hindari lapisan cokelat manis jika ingin mengurangi gula tambahan.",
                    "badge" => "manis alami",
                    "icon" => "🍌"
                ]
            ]
        ],
        "grain" => [
            "assistant_message" => "Makanan yang mengenyangkan tetap bisa terasa nikmat 💗 Coba racikan sederhana dengan biji-bijian, buah, atau lauk, dan atur saus manis sesuai selera.",
            "recommendations" => [
                [
                    "title" => "Closest Taste",
                    "name" => "Banana Oat Bowl",
                    "description" => "Oat polos hangat dengan irisan pisang dan kayu manis, tanpa gula tambahan.",
                    "reason" => "Rasanya nyaman dan mudah dibuat; pisang memberi rasa manis sementara oat memberi tekstur lebih padat.",
                    "badge" => "lebih mengenyangkan",
                    "icon" => "🥣"
                ],
                [
                    "title" => "Healthier Choice",
                    "name" => "Brown Rice Veggie Bowl",
                    "description" => "Nasi merah dengan sayuran dan lauk pilihan; saus disajikan terpisah.",
                    "reason" => "Membantu meracik porsi yang lebih seimbang dan mengontrol saus manis sesuai selera.",
                    "badge" => "lebih segar",
                    "icon" => "🍚"
                ],
                [
                    "title" => "Spider’s Favorite",
                    "name" => "Savory Oat & Egg Bowl",
                    "description" => "Oat gurih dengan telur dan sayuran, dibumbui ringan.",
                    "reason" => "Alternatif hangat dengan rasa gurih; bumbu sederhana membantu menghindari saus manis berlebihan.",
                    "badge" => "lebih mengenyangkan",
                    "icon" => "🍳"
                ]
            ]
        ],
        "savory" => [
            "assistant_message" => "Pilihan gurih tetap bisa seru 💗 Coba variasi panggang atau rebus, tambahkan sayuran, dan minta saus manis terpisah supaya rasanya tetap sesuai selera.",
            "recommendations" => [
                [
                    "title" => "Closest Taste",
                    "name" => "Oven-Crisp Tempeh Bites",
                    "description" => "Tempe berbumbu yang dipanggang hingga renyah, dengan sambal atau saus di samping.",
                    "reason" => "Tetap punya tekstur gurih-renyah; memanggang dan mengatur saus memberi pilihan cara masak yang berbeda.",
                    "badge" => "lebih ringan",
                    "icon" => "🍢"
                ],
                [
                    "title" => "Healthier Choice",
                    "name" => "Edamame Crunch Bowl",
                    "description" => "Edamame rebus dengan mentimun dan jagung, dibumbui jeruk nipis.",
                    "reason" => "Kombinasi sederhana dengan sayuran; garam dan saus dapat ditambahkan secukupnya.",
                    "badge" => "lebih segar",
                    "icon" => "🫛"
                ],
                [
                    "title" => "Spider’s Favorite",
                    "name" => "Grilled Protein Veggie Wrap",
                    "description" => "Lauk panggang dan sayuran dalam wrap, dengan dressing terpisah.",
                    "reason" => "Mudah disesuaikan dengan lauk favorit dan membantu mengontrol dressing atau saus manis.",
                    "badge" => "lebih mengenyangkan",
                    "icon" => "🌯"
                ]
            ]
        ],
        "snack" => [
            "assistant_message" => "Ngemil enak tetap bisa 💗 Pilih kombinasi sederhana seperti buah, yogurt plain, atau oat, lalu sesuaikan topping manisnya.",
            "recommendations" => [
                [
                    "title" => "Closest Taste",
                    "name" => "Apple Yogurt Cup",
                    "description" => "Apel potong dengan yogurt plain dan sedikit kayu manis.",
                    "reason" => "Perpaduan creamy dan renyah yang mudah diracik; pilih yogurt tanpa pemanis tambahan.",
                    "badge" => "manis alami",
                    "icon" => "🍎"
                ],
                [
                    "title" => "Healthier Choice",
                    "name" => "Banana Oat Bites",
                    "description" => "Pisang dan oat polos dibentuk jadi gigitan kecil tanpa gula tambahan.",
                    "reason" => "Porsinya mudah diatur dan rasa manisnya berasal dari bahan yang digunakan.",
                    "badge" => "lebih mengenyangkan",
                    "icon" => "🍌"
                ],
                [
                    "title" => "Spider’s Favorite",
                    "name" => "Watermelon Cooler",
                    "description" => "Semangka potong dengan air dingin dan es, tanpa sirup.",
                    "reason" => "Camilan yang segar; buah tetap mengandung gula alami dan dapat dinikmati dalam porsi wajar.",
                    "badge" => "lebih segar",
                    "icon" => "🍉"
                ]
            ]
        ]
    ];

    return $plans[$category] ?? $plans["snack"];
}

function fetchExternalJson(
    $url,
    $headers,
    $serviceName,
    &$httpStatus = null,
    $postBody = null
)
{
    $httpStatus = 0;
    if (!function_exists("curl_init")) {
        error_log("Spider Food Scanner " . $serviceName . " lookup unavailable: cURL is disabled.");
        return null;
    }

    $curl = curl_init($url);
    if ($curl === false) {
        error_log("Spider Food Scanner " . $serviceName . " lookup could not start.");
        return null;
    }

    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_FOLLOWLOCATION => false
    ];
    if ($postBody !== null) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = $postBody;
    }

    curl_setopt_array($curl, $options);
    $body = curl_exec($curl);
    $httpStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if ($body === false || $httpStatus < 200 || $httpStatus >= 300) {
        error_log(
            "Spider Food Scanner " . $serviceName .
            " lookup failed; HTTP " . $httpStatus . "."
        );
        return null;
    }

    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        error_log("Spider Food Scanner " . $serviceName . " returned invalid JSON.");
        return null;
    }

    return $decoded;
}

function fetchFdcFoodSearch($apiKey, $searchTerm, $dataTypes, &$httpStatus = null)
{
    $url = "https://api.nal.usda.gov/fdc/v1/foods/search?" .
        http_build_query(
            ["api_key" => $apiKey],
            "",
            "&",
            PHP_QUERY_RFC3986
        );
    $requestBody = json_encode([
        "query" => $searchTerm,
        "dataType" => array_values($dataTypes),
        "pageSize" => 10
    ]);

    if (!is_string($requestBody)) {
        $httpStatus = 0;
        error_log("Spider Food Scanner USDA FoodData Central search request could not be encoded.");
        return null;
    }

    return fetchExternalJson(
        $url,
        ["Accept: application/json", "Content-Type: application/json"],
        "USDA FoodData Central",
        $httpStatus,
        $requestBody
    );
}

function getFdcNutrientValue($food, $nutrientIds)
{
    $nutrients = $food["foodNutrients"] ?? [];
    if (!is_array($nutrients)) {
        return null;
    }

    foreach ($nutrients as $nutrient) {
        if (!is_array($nutrient) ||
            !in_array((int) ($nutrient["nutrientId"] ?? 0), $nutrientIds, true)) {
            continue;
        }

        $value = $nutrient["value"] ?? null;
        if (is_numeric($value) && is_finite((float) $value) && (float) $value >= 0) {
            return (float) $value;
        }
    }

    return null;
}

function ensureSpiderFoodCompositionTable($conn)
{
    $conn->query(
        "CREATE TABLE IF NOT EXISTS spider_food_composition_reference (
            search_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            search_term VARCHAR(180) NOT NULL,
            fdc_id BIGINT UNSIGNED NOT NULL,
            food_name VARCHAR(255) NOT NULL,
            data_type VARCHAR(40) NOT NULL,
            total_sugars_g_per_100g DECIMAL(10,4) DEFAULT NULL,
            added_sugars_g_per_100g DECIMAL(10,4) DEFAULT NULL,
            energy_kcal_per_100g DECIMAL(10,4) DEFAULT NULL,
            carbohydrate_g_per_100g DECIMAL(10,4) DEFAULT NULL,
            protein_g_per_100g DECIMAL(10,4) DEFAULT NULL,
            fat_g_per_100g DECIMAL(10,4) DEFAULT NULL,
            fiber_g_per_100g DECIMAL(10,4) DEFAULT NULL,
            source_url VARCHAR(255) NOT NULL,
            retrieved_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (search_hash),
            KEY idx_spider_food_fdc_id (fdc_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function getSpiderSearchTokens($text)
{
    $stopWords = [
        "and", "or", "fresh", "food", "foods", "dish", "drink", "beverage",
        "serving", "style", "recipe",
        "small", "large", "medium", "healthy", "alternative"
    ];
    $parts = preg_split('/[^a-z0-9]+/', strtolower($text), -1, PREG_SPLIT_NO_EMPTY);
    $tokens = [];

    foreach ($parts as $part) {
        if (strlen($part) < 3 || in_array($part, $stopWords, true)) {
            continue;
        }

        $tokens[$part] = true;
    }

    return array_keys($tokens);
}

function countSpiderTokenMatches($tokens, $candidateTokens)
{
    $matches = 0;
    foreach ($tokens as $token) {
        $tokenStem = rtrim($token, "s");
        foreach ($candidateTokens as $candidateToken) {
            if ($token === $candidateToken ||
                $tokenStem === rtrim($candidateToken, "s")) {
                $matches++;
                break;
            }
        }
    }

    return $matches;
}

function spiderHasConflictingFoodDescriptors($searchTerm, $foodName)
{
    $searchTokens = getSpiderSearchTokens($searchTerm);
    $foodTokens = getSpiderSearchTokens($foodName);
    foreach ([
        ["with", "without"],
        ["sweetened", "unsweetened"],
        ["raw", "cooked"],
        ["fried", "steamed"],
        ["fresh", "frozen"]
    ] as $descriptorPair) {
        list($first, $second) = $descriptorPair;
        $searchHasFirst = in_array($first, $searchTokens, true);
        $searchHasSecond = in_array($second, $searchTokens, true);
        $foodHasFirst = in_array($first, $foodTokens, true);
        $foodHasSecond = in_array($second, $foodTokens, true);
        if (($searchHasFirst && !$searchHasSecond && $foodHasSecond && !$foodHasFirst) ||
            ($searchHasSecond && !$searchHasFirst && $foodHasFirst && !$foodHasSecond)) {
            return true;
        }
    }

    return false;
}

function getSpiderExpectedIngredientNames($analysis)
{
    $names = $analysis["visible_ingredients"] ?? [];
    foreach (($analysis["ingredient_estimates"] ?? []) as $ingredient) {
        if (($ingredient["presence"] ?? "") !== "possible" &&
            isset($ingredient["name"])) {
            $names[] = $ingredient["name"];
        }
    }

    return array_values(array_unique(array_filter($names, function ($name) {
        return is_string($name) && trim($name) !== "";
    })));
}

function spiderFoodReferenceMatchScore(
    $searchTerm,
    $expectedName,
    $foodName,
    $expectedIngredients = []
)
{
    if (spiderHasConflictingFoodDescriptors($searchTerm, $foodName)) {
        return null;
    }

    $expectedTokens = getSpiderSearchTokens($expectedName);
    $searchTokens = getSpiderSearchTokens($searchTerm);
    if (count($searchTokens) === 0) {
        $searchTokens = $expectedTokens;
    }
    $foodTokens = getSpiderSearchTokens($foodName);
    if (count($searchTokens) === 0 || count($foodTokens) === 0) {
        return null;
    }

    $searchMatches = countSpiderTokenMatches($searchTokens, $foodTokens);
    $minimumMatches = count($searchTokens) <= 1 ? 1 : 2;
    $searchCoverage = $searchMatches / count($searchTokens);
    if ($searchMatches < $minimumMatches || $searchCoverage < 0.6) {
        return null;
    }
    if (count($expectedTokens) > 0) {
        $expectedCoverage = countSpiderTokenMatches(
            $expectedTokens,
            $foodTokens
        ) / count($expectedTokens);
    } else {
        $expectedCoverage = $searchCoverage;
    }

    $ingredientTokens = getSpiderSearchTokens(
        implode(" ", $expectedIngredients)
    );
    $ingredientCoverage = count($ingredientTokens) > 0
        ? countSpiderTokenMatches($ingredientTokens, $foodTokens) /
            count($ingredientTokens)
        : null;
    $hasIngredientSupport = $ingredientCoverage !== null &&
        $ingredientCoverage >= 0.67;

    if ($searchCoverage < 0.8 &&
        $expectedCoverage < 0.75 &&
        !$hasIngredientSupport) {
        return null;
    }
    if ($searchCoverage < 0.8 &&
        count(array_diff($foodTokens, $searchTokens)) > 1 &&
        !$hasIngredientSupport) {
        return null;
    }

    return $ingredientCoverage === null
        ? $searchCoverage * 0.7 + $expectedCoverage * 0.3
        : $searchCoverage * 0.65 +
            $expectedCoverage * 0.25 +
            $ingredientCoverage * 0.1;
}

function normalizeSpiderCachedFoodReference($reference)
{
    foreach ([
        "total_sugars_g_per_100g",
        "added_sugars_g_per_100g",
        "energy_kcal_per_100g",
        "carbohydrate_g_per_100g",
        "protein_g_per_100g",
        "fat_g_per_100g",
        "fiber_g_per_100g"
    ] as $nutrient) {
        $reference[$nutrient] = $reference[$nutrient] === null
            ? null
            : (float) $reference[$nutrient];
    }

    $reference["fdc_id"] = (int) $reference["fdc_id"];
    return $reference;
}

function getSpiderCachedFoodReference(
    $conn,
    $searchHash,
    $searchTerm,
    $expectedName,
    $expectedIngredients = []
) {
    $statement = $conn->prepare(
        "SELECT search_term, fdc_id, food_name, data_type,
                total_sugars_g_per_100g, added_sugars_g_per_100g,
                energy_kcal_per_100g, carbohydrate_g_per_100g,
                protein_g_per_100g, fat_g_per_100g, fiber_g_per_100g,
                source_url
         FROM spider_food_composition_reference
         WHERE search_hash = ?
         LIMIT 1"
    );
    $statement->bind_param("s", $searchHash);
    $statement->execute();
    $result = $statement->get_result();
    $reference = $result->fetch_assoc();
    $statement->close();

    if (!$reference) {
        return null;
    }

    if (spiderFoodReferenceMatchScore(
        $searchTerm,
        $expectedName,
        $reference["food_name"],
        $expectedIngredients
    ) === null) {
        return null;
    }

    return normalizeSpiderCachedFoodReference($reference);
}

function findSimilarSpiderCachedFoodReference(
    $conn,
    $searchTerm,
    $expectedName,
    $expectedIngredients = []
)
{
    $searchTokens = getSpiderSearchTokens($searchTerm);
    if (count($searchTokens) === 0) {
        $searchTokens = getSpiderSearchTokens($expectedName);
    }
    if (count($searchTokens) === 0) {
        return null;
    }

    $result = $conn->query(
        "SELECT search_term, fdc_id, food_name, data_type,
                total_sugars_g_per_100g, added_sugars_g_per_100g,
                energy_kcal_per_100g, carbohydrate_g_per_100g,
                protein_g_per_100g, fat_g_per_100g, fiber_g_per_100g,
                source_url
         FROM spider_food_composition_reference"
    );
    $bestReference = null;
    $bestScore = -1;
    $ambiguousBestMatch = false;

    while ($reference = $result->fetch_assoc()) {
        $cachedSearchTokens = getSpiderSearchTokens($reference["search_term"]);
        if (count($cachedSearchTokens) === 0) {
            continue;
        }

        $searchCoverage = countSpiderTokenMatches(
            $searchTokens,
            $cachedSearchTokens
        ) / count($searchTokens);
        if ($searchCoverage < 0.6) {
            continue;
        }

        $foodMatchScore = spiderFoodReferenceMatchScore(
            $searchTerm,
            $expectedName,
            $reference["food_name"],
            $expectedIngredients
        );
        if ($foodMatchScore === null) {
            continue;
        }

        $score = $searchCoverage * 0.65 + $foodMatchScore * 0.35;
        if ($score > $bestScore + 0.03) {
            $bestReference = $reference;
            $bestScore = $score;
            $ambiguousBestMatch = false;
        } elseif (abs($score - $bestScore) <= 0.03 &&
            (int) $reference["fdc_id"] !== (int) $bestReference["fdc_id"]) {
            $ambiguousBestMatch = true;
        }
    }
    $result->free();

    if ($bestReference === null || $ambiguousBestMatch) {
        return null;
    }

    return normalizeSpiderCachedFoodReference($bestReference);
}

function findSpiderFoodReference(
    $conn,
    $searchTerm,
    $expectedName,
    &$requestCache,
    $expectedIngredients = []
)
{
    $searchTerm = trim($searchTerm);
    if ($searchTerm === "" || strlen($searchTerm) > 180) {
        return null;
    }

    $searchHash = hash("sha256", strtolower($searchTerm));
    if (array_key_exists($searchHash, $requestCache)) {
        return $requestCache[$searchHash] === false
            ? null
            : $requestCache[$searchHash];
    }

    $cached = getSpiderCachedFoodReference(
        $conn,
        $searchHash,
        $searchTerm,
        $expectedName,
        $expectedIngredients
    );
    if ($cached === null) {
        $cached = findSimilarSpiderCachedFoodReference(
            $conn,
            $searchTerm,
            $expectedName,
            $expectedIngredients
        );
    }
    if ($cached !== null) {
        $requestCache[$searchHash] = $cached;
        return $cached;
    }

    foreach ([
        "__fdc_unconfigured",
        "__fdc_rate_limited",
        "__fdc_auth_error",
        "__fdc_bad_request",
        "__fdc_unavailable"
    ] as $failureFlag) {
        if (!empty($requestCache[$failureFlag])) {
            return null;
        }
    }

    $apiKey = getenv("USDA_FDC_API_KEY");
    if (!is_string($apiKey) || trim($apiKey) === "") {
        $requestCache["__fdc_unconfigured"] = true;
        $requestCache[$searchHash] = false;
        return null;
    }
    $apiKey = trim($apiKey);

    $fdcHttpStatus = 0;
    $response = fetchFdcFoodSearch(
        $apiKey,
        $searchTerm,
        ["Foundation", "SR Legacy", "Survey (FNDDS)"],
        $fdcHttpStatus
    );
    if ($fdcHttpStatus === 429) {
        $requestCache["__fdc_rate_limited"] = true;
    } elseif (in_array($fdcHttpStatus, [401, 403], true)) {
        $requestCache["__fdc_auth_error"] = true;
    } elseif ($fdcHttpStatus === 400) {
        $requestCache["__fdc_bad_request"] = true;
    } elseif ($fdcHttpStatus === 0 || $fdcHttpStatus >= 500) {
        $requestCache["__fdc_unavailable"] = true;
    }

    $foods = $response["foods"] ?? [];
    if (!is_array($foods)) {
        $requestCache["__fdc_no_candidates"] = true;
        $requestCache[$searchHash] = false;
        return null;
    }
    if (count($foods) === 0) {
        $requestCache["__fdc_no_candidates"] = true;
    }

    $tokens = getSpiderSearchTokens($searchTerm);
    if (count($tokens) === 0) {
        $tokens = getSpiderSearchTokens($expectedName);
    }

    $bestFood = null;
    $bestScore = -1;
    $bestMatchScore = -1;
    $bestMatches = 0;
    $ambiguousBestMatch = false;
    foreach ($foods as $food) {
        if (!is_array($food) ||
            !in_array(
                $food["dataType"] ?? "",
                ["Foundation", "SR Legacy", "Survey (FNDDS)"],
                true
            ) ||
            !isset($food["fdcId"], $food["description"]) ||
            !is_string($food["description"])) {
            continue;
        }

        $descriptionTokens = getSpiderSearchTokens($food["description"]);
        $matchScore = spiderFoodReferenceMatchScore(
            $searchTerm,
            $expectedName,
            $food["description"],
            $expectedIngredients
        );
        if ($matchScore === null) {
            continue;
        }

        $matches = countSpiderTokenMatches($tokens, $descriptionTokens);
        $score = $matchScore;
        if (isset($food["score"]) && is_numeric($food["score"])) {
            $score += min(0.01, (float) $food["score"] / 1000000);
        }

        if ($matchScore > $bestMatchScore + 0.03) {
            $bestFood = $food;
            $bestScore = $score;
            $bestMatchScore = $matchScore;
            $bestMatches = $matches;
            $ambiguousBestMatch = false;
        } elseif (abs($matchScore - $bestMatchScore) <= 0.03 &&
            (int) $food["fdcId"] !== (int) ($bestFood["fdcId"] ?? 0)) {
            $ambiguousBestMatch = true;
            if ($score > $bestScore) {
                $bestFood = $food;
                $bestScore = $score;
                $bestMatches = $matches;
            }
        }
    }

    $minimumMatches = count($tokens) <= 1 ? 1 : 2;
    if ($ambiguousBestMatch) {
        $requestCache["__fdc_ambiguous_match"] = true;
        $requestCache[$searchHash] = false;
        return null;
    }
    if ($bestFood === null ||
        $bestScore < 0 ||
        ($bestScore - min(0.01, (float) ($bestFood["score"] ?? 0) / 1000000)) < 0.6 ||
        $bestMatches < $minimumMatches) {
        if (count($foods) > 0) {
            $requestCache["__fdc_no_suitable_match"] = true;
            $requestCache["__fdc_best_match_tokens"] = $bestMatches;
            $requestCache["__fdc_required_match_tokens"] = $minimumMatches;
        }
        $requestCache[$searchHash] = false;
        return null;
    }

    $nutrients = [
        "total_sugars_g_per_100g" => getFdcNutrientValue($bestFood, [2000]),
        "added_sugars_g_per_100g" => getFdcNutrientValue($bestFood, [1235]),
        "energy_kcal_per_100g" => getFdcNutrientValue($bestFood, [1008, 2048]),
        "carbohydrate_g_per_100g" => getFdcNutrientValue($bestFood, [1005]),
        "protein_g_per_100g" => getFdcNutrientValue($bestFood, [1003]),
        "fat_g_per_100g" => getFdcNutrientValue($bestFood, [1004]),
        "fiber_g_per_100g" => getFdcNutrientValue($bestFood, [1079])
    ];
    if (count(array_filter($nutrients, function ($value) {
        return $value !== null;
    })) === 0) {
        $requestCache["__fdc_missing_nutrients"] = true;
        $requestCache[$searchHash] = false;
        return null;
    }

    $fdcId = (int) $bestFood["fdcId"];
    $sourceUrl = "https://fdc.nal.usda.gov/food/" . $fdcId . "/nutrients";
    $foodName = trim($bestFood["description"]);
    $dataType = trim($bestFood["dataType"]);

    $sugar = $nutrients["total_sugars_g_per_100g"];
    $addedSugar = $nutrients["added_sugars_g_per_100g"];
    $energy = $nutrients["energy_kcal_per_100g"];
    $carbohydrate = $nutrients["carbohydrate_g_per_100g"];
    $protein = $nutrients["protein_g_per_100g"];
    $fat = $nutrients["fat_g_per_100g"];
    $fiber = $nutrients["fiber_g_per_100g"];
    $statement = $conn->prepare(
        "INSERT INTO spider_food_composition_reference (
            search_hash, search_term, fdc_id, food_name, data_type,
            total_sugars_g_per_100g, added_sugars_g_per_100g,
            energy_kcal_per_100g, carbohydrate_g_per_100g,
            protein_g_per_100g, fat_g_per_100g, fiber_g_per_100g,
            source_url
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            search_term = VALUES(search_term),
            fdc_id = VALUES(fdc_id),
            food_name = VALUES(food_name),
            data_type = VALUES(data_type),
            total_sugars_g_per_100g = VALUES(total_sugars_g_per_100g),
            added_sugars_g_per_100g = VALUES(added_sugars_g_per_100g),
            energy_kcal_per_100g = VALUES(energy_kcal_per_100g),
            carbohydrate_g_per_100g = VALUES(carbohydrate_g_per_100g),
            protein_g_per_100g = VALUES(protein_g_per_100g),
            fat_g_per_100g = VALUES(fat_g_per_100g),
            fiber_g_per_100g = VALUES(fiber_g_per_100g),
            source_url = VALUES(source_url)"
    );
    $statement->bind_param(
        "ssissssssssss",
        $searchHash,
        $searchTerm,
        $fdcId,
        $foodName,
        $dataType,
        $sugar,
        $addedSugar,
        $energy,
        $carbohydrate,
        $protein,
        $fat,
        $fiber,
        $sourceUrl
    );
    $statement->execute();
    $statement->close();

    $reference = array_merge([
        "search_term" => $searchTerm,
        "fdc_id" => $fdcId,
        "food_name" => $foodName,
        "data_type" => $dataType,
        "source_url" => $sourceUrl
    ], $nutrients);
    $requestCache[$searchHash] = $reference;
    return $reference;
}

function spiderNutritionFromReference($reference, $minimumGrams, $maximumGrams)
{
    $fields = [
        "total_sugars_g" => "total_sugars_g_per_100g",
        "added_sugars_g" => "added_sugars_g_per_100g",
        "energy_kcal" => "energy_kcal_per_100g",
        "carbohydrate_g" => "carbohydrate_g_per_100g",
        "protein_g" => "protein_g_per_100g",
        "fat_g" => "fat_g_per_100g",
        "fiber_g" => "fiber_g_per_100g"
    ];
    $nutrition = [];

    foreach ($fields as $outputName => $referenceName) {
        $value = $reference[$referenceName] ?? null;
        $nutrition[$outputName] = $value === null
            ? null
            : [
                "min" => round((float) $value * $minimumGrams / 100, 1),
                "max" => round((float) $value * $maximumGrams / 100, 1)
            ];
    }

    return $nutrition;
}

function spiderNutritionFromComponents($conn, $analysis, &$requestCache)
{
    if (count($analysis["ingredient_estimates"]) === 0) {
        $requestCache["__fdc_incomplete_components"] = true;
        return null;
    }

    $ingredients = [];
    $hasPossibleIngredients = false;
    foreach ($analysis["ingredient_estimates"] as $ingredient) {
        if ($ingredient["presence"] === "possible") {
            $hasPossibleIngredients = true;
            continue;
        }

        $ingredients[] = $ingredient;
    }
    if (count($ingredients) === 0) {
        $requestCache["__fdc_incomplete_components"] = true;
        return null;
    }

    $componentMinimumTotal = 0;
    $componentMaximumTotal = 0;
    foreach ($ingredients as $ingredient) {
        $componentMinimumTotal += $ingredient["minimum_grams"];
        $componentMaximumTotal += $ingredient["maximum_grams"];
    }

    $portionMinimum = $analysis["portion_min_grams"] ?? null;
    $portionMaximum = $analysis["portion_max_grams"] ?? null;
    if ($portionMinimum !== null &&
        $portionMaximum !== null &&
        ($componentMinimumTotal > (float) $portionMaximum * 1.25 ||
            (!$hasPossibleIngredients &&
                $analysis["component_coverage"] === "complete" &&
                $componentMaximumTotal < (float) $portionMinimum * 0.5))) {
        return null;
    }

    $components = [];
    $sources = [];
    $missingReferences = 0;
    foreach ($ingredients as $ingredient) {
        $reference = findSpiderFoodReference(
            $conn,
            $ingredient["search_term"],
            $ingredient["name"],
            $requestCache
        );
        if ($reference === null) {
            $requestCache["__fdc_component_reference_missing"] = true;
            $missingReferences++;
            continue;
        }

        $components[] = [
            "ingredient" => $ingredient,
            "reference" => $reference
        ];
        $sources[] = [
            "food_name" => $reference["food_name"],
            "source_url" => $reference["source_url"],
            "fdc_id" => $reference["fdc_id"]
        ];
    }
    if (count($components) === 0) {
        return null;
    }

    $fields = [
        "total_sugars_g" => "total_sugars_g_per_100g",
        "added_sugars_g" => "added_sugars_g_per_100g",
        "energy_kcal" => "energy_kcal_per_100g",
        "carbohydrate_g" => "carbohydrate_g_per_100g",
        "protein_g" => "protein_g_per_100g",
        "fat_g" => "fat_g_per_100g",
        "fiber_g" => "fiber_g_per_100g"
    ];
    $nutrition = [];
    $incompleteNutrients = [];

    foreach ($fields as $outputName => $referenceName) {
        $minimumTotal = 0;
        $maximumTotal = 0;
        $availableComponents = 0;
        foreach ($components as $component) {
            $value = $component["reference"][$referenceName] ?? null;
            if ($value === null) {
                continue;
            }

            $minimumTotal += (float) $value *
                $component["ingredient"]["minimum_grams"] / 100;
            $maximumTotal += (float) $value *
                $component["ingredient"]["maximum_grams"] / 100;
            $availableComponents++;
        }

        $nutrition[$outputName] = $availableComponents > 0
            ? ["min" => round($minimumTotal, 1), "max" => round($maximumTotal, 1)]
            : null;
        if ($availableComponents < count($ingredients) ||
            $missingReferences > 0 ||
            $hasPossibleIngredients ||
            $analysis["component_coverage"] !== "complete") {
            $incompleteNutrients[] = $outputName;
        }
    }

    $isPartial = $missingReferences > 0 ||
        $hasPossibleIngredients ||
        $analysis["component_coverage"] !== "complete" ||
        count($incompleteNutrients) > 0;
    $note = "Estimasi berdasarkan komposisi bahan dan catatan USDA yang cocok.";
    if ($isPartial) {
        $note .= " Hanya bahan yang berhasil dicocokkan dan dinilai visible atau likely yang dihitung; nilai ini belum mencakup seluruh hidangan.";
    } else {
        $note .= " Seluruh bahan yang diperkirakan memiliki catatan USDA yang cocok.";
    }
    if (count($incompleteNutrients) > 0) {
        $note .= " Nutrien yang tidak tercatat pada sumber bahan tidak diisi dengan angka tebakan.";
    }

    return [
        "nutrients" => $nutrition,
        "method" => $isPartial
            ? "partial_ingredient_estimates"
            : "ingredient_estimates",
        "status" => "ingredient_estimate",
        "sources" => $sources,
        "note" => $note
    ];
}

function getSpiderFdcUnavailableNote($requestCache, $forRecommendations = false)
{
    if (!empty($requestCache["__fdc_ambiguous_match"])) {
        return "USDA menemukan beberapa catatan yang sama-sama mirip, jadi Spider tidak memilih angka yang berisiko berasal dari makanan berbeda.";
    }

    if (!empty($requestCache["__fdc_unconfigured"])) {
        return "Spider belum bisa membuka catatan gizi yang cocok saat ini. Angka yang belum tersedia tidak akan ditebak.";
    }

    if (!empty($requestCache["__fdc_auth_error"])) {
        return "Catatan gizi belum berhasil dimuat kali ini. Kamu bisa mencoba lagi nanti; Spider tidak akan menebak angkanya.";
    }

    if (!empty($requestCache["__fdc_bad_request"])) {
        return "Spider belum menemukan kecocokan catatan gizi untuk pencarian ini. Angka yang belum ada tetap kami kosongkan.";
    }

    if (!empty($requestCache["__fdc_rate_limited"])) {
        return "Sumber catatan gizi sedang ramai. Coba lagi nanti, ya—Spider tidak akan mengisi angka dengan tebakan.";
    }

    if (!empty($requestCache["__fdc_unavailable"])) {
        return "Spider belum bisa terhubung ke sumber catatan gizi. Coba lagi nanti; angka yang belum ada tidak akan ditebak.";
    }

    if (!empty($requestCache["__fdc_missing_nutrients"])) {
        return "USDA menemukan catatan yang mirip, tetapi catatan itu tidak memuat nilai nutrisi yang diperlukan.";
    }

    if (!empty($requestCache["__fdc_no_suitable_match"])) {
        $matchedTokens = (int) ($requestCache["__fdc_best_match_tokens"] ?? 0);
        $requiredTokens = (int) ($requestCache["__fdc_required_match_tokens"] ?? 0);
        $note = "USDA menemukan kandidat yang mirip, tetapi kecocokan terbaik hanya " .
            $matchedTokens . " dari " . $requiredTokens . " kata kunci makanan.";
        if (!empty($requestCache["__fdc_incomplete_components"])) {
            $note .= " Perkiraan bahan dari foto juga belum lengkap, jadi Spider tidak menjumlahkan data dari bahan yang belum pasti.";
        } elseif (!empty($requestCache["__fdc_component_reference_missing"])) {
            $note .= " Satu atau lebih bahan belum memiliki catatan USDA yang cukup cocok untuk dihitung.";
        }
        return $note;
    }

    if (!empty($requestCache["__fdc_no_candidates"])) {
        $note = "USDA tidak menemukan catatan pangan untuk kata kunci makanan ini.";
        if (!empty($requestCache["__fdc_incomplete_components"])) {
            $note .= " Perkiraan bahan dari foto juga belum lengkap, jadi Spider tidak dapat menghitung nutrisi per porsi.";
        }
        return $note;
    }

    if (!empty($requestCache["__fdc_incomplete_components"])) {
        return "Data belum cukup untuk dihitung. Perkiraan bahan yang pasti terlihat atau mungkin ada belum memiliki catatan USDA yang memadai.";
    }

    if (!empty($requestCache["__fdc_component_reference_missing"])) {
        return "Data belum cukup untuk dihitung karena bahan yang berhasil dicocokkan belum mencakup nutrien utama yang diperlukan.";
    }

    return "Data belum cukup untuk dihitung. Spider belum menemukan catatan USDA yang cukup cocok untuk hidangan ini.";
}

function buildSpiderNutrition($conn, $analysis, &$requestCache)
{
    $minimumGrams = $analysis["portion_min_grams"] ?? $analysis["portion_grams"];
    $maximumGrams = $analysis["portion_max_grams"] ?? $analysis["portion_grams"];

    if ($analysis["food_search_term"] !== "" &&
        $minimumGrams !== null &&
        $maximumGrams !== null) {
        $expectedIngredients = getSpiderExpectedIngredientNames($analysis);
        $reference = findSpiderFoodReference(
            $conn,
            $analysis["food_search_term"],
            $analysis["food_name"],
            $requestCache,
            $expectedIngredients
        );
        if ($reference !== null) {
            $nutrients = spiderNutritionFromReference(
                $reference,
                $minimumGrams,
                $maximumGrams
            );
            $hasNutrient = count(array_filter($nutrients, function ($value) {
                return $value !== null;
            })) > 0;
            if ($hasNutrient) {
                $sources = [[
                    "food_name" => $reference["food_name"],
                    "source_url" => $reference["source_url"],
                    "fdc_id" => $reference["fdc_id"]
                ]];
                $componentNutrition = null;
                $componentFallbackUsed = false;
                foreach ($nutrients as $nutrient) {
                    if ($nutrient === null) {
                        $componentNutrition = spiderNutritionFromComponents(
                            $conn,
                            $analysis,
                            $requestCache
                        );
                        break;
                    }
                }

                if ($componentNutrition !== null) {
                    foreach ($nutrients as $key => $value) {
                        if ($value === null &&
                            isset($componentNutrition["nutrients"][$key])) {
                            $nutrients[$key] = $componentNutrition["nutrients"][$key];
                            $componentFallbackUsed = true;
                        }
                    }
                    if ($componentFallbackUsed) {
                        $sources = array_merge($sources, $componentNutrition["sources"]);
                    }
                }

                return [
                    "nutrients" => $nutrients,
                    "method" => $componentFallbackUsed
                        ? "matched_food_record_with_ingredient_fallback"
                        : "matched_food_record",
                    "status" => $componentFallbackUsed
                        ? "ingredient_estimate"
                        : "usda_available",
                    "sources" => array_values(array_unique($sources, SORT_REGULAR)),
                    "note" => $componentFallbackUsed
                        ? "Data USDA tersedia untuk hidangan. Nilai yang kosong dilengkapi dengan estimasi berdasarkan komposisi bahan yang memiliki catatan USDA. "
                            . $componentNutrition["note"]
                        : "Data USDA FoodData Central tersedia untuk hidangan. Nilai per porsi disesuaikan dengan perkiraan ukuran dari foto."
                ];
            }
        }
    }

    $componentNutrition = spiderNutritionFromComponents(
        $conn,
        $analysis,
        $requestCache
    );
    if ($componentNutrition !== null) {
        return $componentNutrition;
    }

    return [
        "nutrients" => [
            "total_sugars_g" => null,
            "added_sugars_g" => null,
            "energy_kcal" => null,
            "carbohydrate_g" => null,
            "protein_g" => null,
            "fat_g" => null,
            "fiber_g" => null
        ],
        "method" => "unavailable",
        "status" => "insufficient_data",
        "sources" => [],
        "note" => getSpiderFdcUnavailableNote($requestCache)
    ];
}

function spiderNutritionValue($nutrition, $key)
{
    $range = $nutrition[$key] ?? null;
    if (!is_array($range) ||
        !isset($range["min"], $range["max"]) ||
        !is_numeric($range["min"]) ||
        !is_numeric($range["max"])) {
        return null;
    }

    return ((float) $range["min"] + (float) $range["max"]) / 2;
}

function spiderNormalizedMetricScore($value, $pool, $higherIsBetter)
{
    $pool = array_values(array_filter($pool, function ($item) {
        return $item !== null && is_numeric($item);
    }));
    if ($value === null || count($pool) === 0) {
        return 0.5;
    }

    $minimum = min($pool);
    $maximum = max($pool);
    if ($maximum <= $minimum) {
        return 0.5;
    }

    $score = ((float) $value - $minimum) / ($maximum - $minimum);
    $score = max(0, min(1, $score));
    return $higherIsBetter ? $score : 1 - $score;
}

function spiderBuildComparisonReason($originalNutrition, $candidateNutrition, $role)
{
    $sentences = [];
    $originalSugar = spiderNutritionValue($originalNutrition, "total_sugars_g");
    $candidateSugar = spiderNutritionValue($candidateNutrition, "total_sugars_g");
    $originalFiber = spiderNutritionValue($originalNutrition, "fiber_g");
    $candidateFiber = spiderNutritionValue($candidateNutrition, "fiber_g");
    $originalAddedSugar = spiderNutritionValue($originalNutrition, "added_sugars_g");
    $candidateAddedSugar = spiderNutritionValue($candidateNutrition, "added_sugars_g");

    if ($originalSugar !== null && $candidateSugar !== null) {
        if ($candidateSugar < $originalSugar * 0.9) {
            $sentences[] = "Pada porsi yang dibandingkan, catatan pangan menunjukkan gula total alternatif ini lebih rendah.";
        } elseif ($candidateSugar > $originalSugar * 1.1) {
            $sentences[] = "Gula total per porsinya tidak lebih rendah; pilih ide ini untuk variasi rasa, bukan sebagai pilihan yang lebih rendah gula.";
        } else {
            $sentences[] = "Perkiraan gula total per porsinya mirip dengan makanan yang kamu pindai.";
        }
    } else {
        $sentences[] = "Angka gula untuk kedua pilihan belum cukup lengkap untuk dibandingkan.";
    }

    if ($originalAddedSugar !== null && $candidateAddedSugar !== null) {
        if ($candidateAddedSugar < $originalAddedSugar) {
            $sentences[] = "Catatan yang tersedia juga menunjukkan gula tambahan lebih rendah per porsi.";
        } else {
            $sentences[] = "Catatan yang tersedia belum menunjukkan gula tambahan lebih rendah per porsi.";
        }
    }

    if ($originalFiber !== null && $candidateFiber !== null) {
        if ($candidateFiber > $originalFiber) {
            $sentences[] = "Catatan per porsi menunjukkan seratnya lebih banyak.";
        } elseif ($candidateFiber < $originalFiber) {
            $sentences[] = "Seratnya tidak lebih banyak, tetapi kamu mendapat pilihan rasa yang berbeda.";
        } else {
            $sentences[] = "Catatan serat per porsinya mirip.";
        }
    } elseif ($candidateFiber !== null) {
        $sentences[] = "Serat tercatat untuk ide ini, tetapi belum ada angka pembanding yang cocok untuk makananmu.";
    }

    if ($role === "Closest Taste") {
        $sentences[] = "Spider memilihnya karena rasanya paling mendekati di antara pilihan yang catatan gizinya cocok.";
    } elseif ($role === "Healthier Choice") {
        $sentences[] = "Di antara ide yang tersedia, pilihan ini punya gabungan catatan gizi yang paling mendukung. Tetap sesuaikan dengan porsi dan kebutuhanmu.";
    } else {
        $sentences[] = "Ini favorit Spider karena memadukan rasa yang menarik dan cocok sebagai variasi untuk hidanganmu.";
    }

    return implode(" ", $sentences);
}

function buildSpiderYummySwap($conn, $analysis, $originalNutrition, &$requestCache)
{
    if (count($analysis["recommendation_candidates"]) < 3) {
        return [
            "items" => [],
            "note" => "Spider belum mendapat cukup ide yang cocok untuk dibandingkan kali ini. Coba foto makanan yang lebih jelas, lalu kita cari lagi, ya."
        ];
    }

    $candidates = [];
    $seen = [];
    $sugarPool = [];
    $fiberPool = [];
    $qualityPool = [];
    $addedSugarPool = [spiderNutritionValue($originalNutrition, "added_sugars_g")];
    $originalServing = $analysis["portion_grams"] ?? 100;
    $originalServing = max(1, min(5000, (float) $originalServing));
    $originalSugar = spiderNutritionValue($originalNutrition, "total_sugars_g");
    $originalFiber = spiderNutritionValue($originalNutrition, "fiber_g");
    $originalEnergy = spiderNutritionValue($originalNutrition, "energy_kcal");
    $originalProtein = spiderNutritionValue($originalNutrition, "protein_g");
    $originalQuality = null;
    if ($originalEnergy !== null && $originalEnergy > 0) {
        $qualityParts = [];
        if ($originalFiber !== null) {
            $qualityParts[] = $originalFiber / $originalEnergy * 100;
        }
        if ($originalProtein !== null) {
            $qualityParts[] = $originalProtein / $originalEnergy * 100;
        }
        if (count($qualityParts) > 0) {
            $originalQuality = array_sum($qualityParts) / count($qualityParts);
        }
    }

    foreach ($analysis["recommendation_candidates"] as $candidate) {
        $reference = findSpiderFoodReference(
            $conn,
            $candidate["search_term"],
            $candidate["name"],
            $requestCache
        );
        if ($reference === null) {
            continue;
        }

        $deduplicationKey = "fdc:" . $reference["fdc_id"];
        if (isset($seen[$deduplicationKey])) {
            continue;
        }

        $serving = $candidate["serving_grams"];
        $nutrition = spiderNutritionFromReference($reference, $serving, $serving);
        $sugar = spiderNutritionValue($nutrition, "total_sugars_g");
        $fiber = spiderNutritionValue($nutrition, "fiber_g");
        $energy = spiderNutritionValue($nutrition, "energy_kcal");
        $protein = spiderNutritionValue($nutrition, "protein_g");
        if ($sugar === null && $energy === null && $fiber === null && $protein === null) {
            continue;
        }

        $quality = null;
        if ($energy !== null && $energy > 0) {
            $qualityParts = [];
            if ($fiber !== null) {
                $qualityParts[] = $fiber / $energy * 100;
            }
            if ($protein !== null) {
                $qualityParts[] = $protein / $energy * 100;
            }
            if (count($qualityParts) > 0) {
                $quality = array_sum($qualityParts) / count($qualityParts);
            }
        }

        $seen[$deduplicationKey] = true;
        $sugarPool[] = $sugar;
        $fiberPool[] = $fiber;
        $qualityPool[] = $quality;
        $addedSugarPool[] = spiderNutritionValue($nutrition, "added_sugars_g");
        $candidates[] = [
            "candidate" => $candidate,
            "reference" => $reference,
            "nutrition" => $nutrition,
            "sugar" => $sugar,
            "fiber" => $fiber,
            "quality" => $quality,
            "added_sugar" => spiderNutritionValue($nutrition, "added_sugars_g"),
            "taste_score" => $candidate["taste_similarity"] / 5,
            "fit_score" => $candidate["food_fit"] / 5
        ];
    }

    $sugarPool[] = $originalSugar;
    $fiberPool[] = $originalFiber;
    $qualityPool[] = $originalQuality;

    foreach ($candidates as &$candidate) {
        $candidate["sugar_score"] = spiderNormalizedMetricScore(
            $candidate["sugar"],
            $sugarPool,
            false
        );
        $candidate["added_sugar_score"] = spiderNormalizedMetricScore(
            $candidate["added_sugar"],
            $addedSugarPool,
            false
        );
        $candidate["fiber_score"] = spiderNormalizedMetricScore(
            $candidate["fiber"],
            $fiberPool,
            true
        );
        $candidate["quality_score"] = spiderNormalizedMetricScore(
            $candidate["quality"],
            $qualityPool,
            true
        );
        $candidate["overall_score"] =
            0.20 * $candidate["taste_score"] +
            0.15 * $candidate["fit_score"] +
            0.20 * $candidate["added_sugar_score"] +
            0.20 * $candidate["sugar_score"] +
            0.15 * $candidate["fiber_score"] +
            0.10 * $candidate["quality_score"];
        $candidate["health_score"] =
            0.40 * $candidate["added_sugar_score"] +
            0.35 * $candidate["fiber_score"] +
            0.25 * $candidate["quality_score"];
    }
    unset($candidate);

    if (count($candidates) === 0) {
        return [
            "items" => [],
            "note" => getSpiderFdcUnavailableNote($requestCache, true)
        ];
    }

    $remaining = array_keys($candidates);
    $selections = [];
    $roles = [
        "Closest Taste" => "taste_score",
        "Healthier Choice" => "health_score",
        "Spider's Favorite" => "overall_score"
    ];
    foreach ($roles as $role => $scoreField) {
        if (count($remaining) === 0) {
            break;
        }

        $bestIndex = $remaining[0];
        foreach ($remaining as $index) {
            if ($candidates[$index][$scoreField] > $candidates[$bestIndex][$scoreField]) {
                $bestIndex = $index;
            }
        }

        $selections[] = ["index" => $bestIndex, "role" => $role];
        $remaining = array_values(array_diff($remaining, [$bestIndex]));
    }

    $items = [];
    foreach ($selections as $selection) {
        $ranked = $candidates[$selection["index"]];
        $candidate = $ranked["candidate"];
        $reference = $ranked["reference"];
        $image = fetchCommonsImage($candidate["name"] . " food");
        $role = $selection["role"];
        $items[] = [
            "title" => $role,
            "name" => $candidate["name"],
            "description" => $candidate["taste_description"],
            "serving_grams" => $candidate["serving_grams"],
            "nutrition" => $ranked["nutrition"],
            "comparison" => spiderBuildComparisonReason(
                $originalNutrition,
                $ranked["nutrition"],
                $role
            ),
            "badge" => $role === "Closest Taste"
                ? "Rasa paling mendekati"
                : ($role === "Healthier Choice"
                    ? "Pilihan gizi Spider"
                    : "Favorit Spider"),
            "image_url" => $image["url"] ?? "",
            "image_source_url" => $image["source_url"] ?? "",
            "image_credit" => $image["credit"] ?? "",
            "image_license" => $image["license"] ?? "",
            "nutrition_source_url" => $reference["source_url"],
            "nutrition_record_name" => $reference["food_name"],
            "nutrition_data_type" => $reference["data_type"]
        ];
    }

    return [
        "items" => $items,
        "note" => "Ide dipilih agar cocok dengan jenis hidangan dan selera, lalu dibandingkan memakai catatan komposisi pangan yang tersedia. Jika ada angka yang belum tercatat, Spider membiarkannya kosong daripada menebak."
    ];
}

function fetchFdcAlternative($alternative)
{
    $apiKey = getenv("USDA_FDC_API_KEY");
    if (!is_string($apiKey) || trim($apiKey) === "") {
        return null;
    }
    $apiKey = trim($apiKey);

    $response = fetchFdcFoodSearch(
        $apiKey,
        $alternative["search_query"],
        ["Foundation", "SR Legacy"]
    );

    if (!is_array($response) || !isset($response["foods"]) || !is_array($response["foods"])) {
        return null;
    }

    $bestFood = null;
    $bestScore = 0;
    foreach ($response["foods"] as $food) {
        if (!is_array($food) ||
            !in_array($food["dataType"] ?? "", ["Foundation", "SR Legacy"], true) ||
            !isset($food["fdcId"], $food["description"]) ||
            !is_string($food["description"])) {
            continue;
        }

        $description = strtolower($food["description"]);
        $score = 0;
        foreach ($alternative["match_terms"] as $term) {
            if (strpos($description, strtolower($term)) !== false) {
                $score++;
            }
        }

        if ($score > $bestScore) {
            $bestFood = $food;
            $bestScore = $score;
        }
    }

    if ($bestFood === null || $bestScore < 2) {
        return null;
    }

    $servingMultiplier = (float) $alternative["serving_grams"] / 100;
    $nutrientsPer100g = [
        "sugar_g" => getFdcNutrientValue($bestFood, [2000]),
        "fiber_g" => getFdcNutrientValue($bestFood, [1079]),
        "energy_kcal" => getFdcNutrientValue($bestFood, [1008, 2048]),
        "protein_g" => getFdcNutrientValue($bestFood, [1003])
    ];

    $perServing = [];
    foreach ($nutrientsPer100g as $name => $value) {
        $perServing[$name] = $value === null
            ? null
            : round($value * $servingMultiplier, 1);
    }

    $foodId = (int) $bestFood["fdcId"];
    return [
        "record_name" => $bestFood["description"],
        "data_type" => $bestFood["dataType"],
        "fdc_id" => $foodId,
        "source_url" => "https://fdc.nal.usda.gov/food/" . $foodId . "/nutrients",
        "per_serving" => $perServing
    ];
}

function fetchCommonsImage($searchTerm)
{
    $query = http_build_query([
        "action" => "query",
        "generator" => "search",
        "gsrsearch" => $searchTerm,
        "gsrnamespace" => 6,
        "gsrlimit" => 5,
        "prop" => "imageinfo",
        "iiprop" => "url|mime|extmetadata",
        "iiurlwidth" => 640,
        "format" => "json"
    ], "", "&", PHP_QUERY_RFC3986);
    $response = fetchExternalJson(
        "https://commons.wikimedia.org/w/api.php?" . $query,
        ["Accept: application/json", "User-Agent: LabalabmerahSpiderFoodScanner/1.0"],
        "Wikimedia Commons"
    );
    $pages = $response["query"]["pages"] ?? [];
    if (!is_array($pages)) {
        return null;
    }

    foreach ($pages as $page) {
        $imageInfo = $page["imageinfo"][0] ?? null;
        if (!is_array($imageInfo) ||
            !in_array(
                $imageInfo["mime"] ?? "",
                ["image/jpeg", "image/png", "image/webp", "image/gif"],
                true
            )) {
            continue;
        }

        $imageUrl = $imageInfo["thumburl"] ?? $imageInfo["url"] ?? "";
        $sourceUrl = $imageInfo["descriptionurl"] ?? "";
        $imageParts = is_string($imageUrl) ? parse_url($imageUrl) : false;
        $sourceParts = is_string($sourceUrl) ? parse_url($sourceUrl) : false;

        if (!is_array($imageParts) ||
            ($imageParts["scheme"] ?? "") !== "https" ||
            !in_array(
                strtolower($imageParts["host"] ?? ""),
                ["thumb.wikimedia.org", "upload.wikimedia.org"],
                true
            ) ||
            !is_array($sourceParts) ||
            ($sourceParts["scheme"] ?? "") !== "https" ||
            strtolower($sourceParts["host"] ?? "") !== "commons.wikimedia.org") {
            continue;
        }

        $metadata = $imageInfo["extmetadata"] ?? [];
        $artist = is_array($metadata)
            ? ($metadata["Artist"]["value"] ?? "")
            : "";
        $license = is_array($metadata)
            ? ($metadata["LicenseShortName"]["value"] ?? "")
            : "";

        return [
            "url" => $imageUrl,
            "source_url" => $sourceUrl,
            "credit" => is_string($artist)
                ? trim(html_entity_decode(
                    strip_tags($artist),
                    ENT_QUOTES | ENT_HTML5,
                    "UTF-8"
                ))
                : "",
            "license" => is_string($license)
                ? trim(strip_tags($license))
                : ""
        ];
    }

    return null;
}

function buildHealthyFoodComparison($analysis, $nutrition, $yummySwap)
{
    $alternatives = [];
    foreach ($yummySwap["items"] as $item) {
        $serving = (float) $item["serving_grams"];
        $sugar = spiderNutritionValue($item["nutrition"], "total_sugars_g");
        $fiber = spiderNutritionValue($item["nutrition"], "fiber_g");
        $energy = spiderNutritionValue($item["nutrition"], "energy_kcal");
        $protein = spiderNutritionValue($item["nutrition"], "protein_g");
        $alternatives[] = [
            "name" => $item["name"],
            "serving_grams" => $serving,
            "serving_label" => "Sekitar " . round($serving) . " g per porsi",
            "icon" => "🍽️",
            "benefit" => $item["description"],
            "reason" => $item["comparison"],
            "image_url" => $item["image_url"] !== "" ? $item["image_url"] : null,
            "image_source_url" => $item["image_source_url"] !== "" ? $item["image_source_url"] : null,
            "image_credit" => $item["image_credit"],
            "image_license" => $item["image_license"],
            "nutrition" => [
                "per_serving" => [
                    "sugar_g" => $sugar,
                    "fiber_g" => $fiber,
                    "energy_kcal" => $energy,
                    "protein_g" => $protein
                ],
                "source_url" => $item["nutrition_source_url"]
            ]
        ];
    }

    $sourceNames = [];
    foreach ($nutrition["sources"] as $source) {
        $sourceNames[] = $source["food_name"];
    }

    $sourceNote = "Angka gizi mengikuti catatan komposisi pangan yang paling cocok bila tersedia. "
        . $nutrition["note"]
        . " Gula total berbeda dari gula bebas. Gula alami dalam buah utuh atau susu tawar tidak otomatis termasuk gula bebas.";

    return [
        "assistant_message" => "Semua ini cuma ide, bukan aturan. Pilih yang paling cocok dengan selera dan porsimu, ya!",
        "alternatives" => $alternatives,
        "yummy_swaps" => $yummySwap["items"],
        "yummy_assistant_message" => "Spider memilih ide yang nyambung dengan makananmu. Angkanya mengikuti catatan gizi yang tersedia, bukan tebakan foto. Buah utuh punya gula alami yang berbeda dari gula bebas dalam minuman manis. Pilih yang bikin kamu penasaran, ya! 💗",
        "yummy_swap_note" => $yummySwap["note"],
        "yummy_swap_source_note" => $yummySwap["note"]
            . " Angka pada kartu disesuaikan dengan porsi yang ditampilkan. Bagian yang belum tercatat akan tetap ditandai belum tersedia.",
        "source_note" => $sourceNote,
        "original_nutrition_method" => $nutrition["method"],
        "original_nutrition_sources" => $nutrition["sources"],
        "matched_food_records" => array_values(array_unique($sourceNames))
    ];
}

function extractGeminiText($response)
{
    if (!is_array($response)) {
        return null;
    }

    $blockReason = $response["promptFeedback"]["blockReason"] ?? "";
    if (is_string($blockReason) && $blockReason !== "" &&
        $blockReason !== "BLOCK_REASON_UNSPECIFIED") {
        return ["blocked" => true, "incomplete" => false, "text" => ""];
    }

    $candidate = $response["candidates"][0] ?? null;
    if (!is_array($candidate)) {
        return null;
    }

    $finishReason = $candidate["finishReason"] ?? "";
    if (in_array($finishReason, [
        "SAFETY",
        "RECITATION",
        "BLOCKLIST",
        "PROHIBITED_CONTENT",
        "IMAGE_SAFETY",
        "SPII"
    ], true)) {
        return ["blocked" => true, "incomplete" => false, "text" => ""];
    }

    $parts = $candidate["content"]["parts"] ?? [];
    if (!is_array($parts)) {
        return null;
    }

    $text = "";
    foreach ($parts as $part) {
        if (isset($part["text"]) && is_string($part["text"])) {
            $text .= $part["text"];
        }
    }

    if ($text === "") {
        return null;
    }

    return [
        "blocked" => false,
        "incomplete" => in_array($finishReason, ["MAX_TOKENS", "CONTINUATION"], true),
        "text" => $text
    ];
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    respond(405, "Metode permintaan tidak diizinkan.");
}

session_start();

if (!isset($_SESSION["user_id"], $_SESSION["role"]) ||
    $_SESSION["role"] !== "user") {
    respond(401, "Sesi pengguna tidak valid. Silakan login kembali.");
}

$sessionToken = $_SESSION["scanner_csrf_token"] ?? "";
$requestToken = $_POST["csrf_token"] ?? "";
if (!is_string($sessionToken) ||
    $sessionToken === "" ||
    !is_string($requestToken) ||
    !hash_equals($sessionToken, $requestToken)) {
    respond(403, "Token keamanan tidak valid. Muat ulang halaman scanner.");
}

$userId = filter_var($_SESSION["user_id"], FILTER_VALIDATE_INT);
if ($userId === false || $userId <= 0) {
    respond(401, "Sesi pengguna tidak valid. Silakan login kembali.");
}

$action = isset($_POST["action"]) && is_string($_POST["action"])
    ? $_POST["action"]
    : "";

if ($action === "save") {
    $scanId = $_POST["scan_id"] ?? "";
    if (!is_string($scanId) || !preg_match('/^[a-f0-9]{32}$/D', $scanId)) {
        respond(422, "Identitas hasil analisis tidak valid.");
    }

    $pending = $_SESSION["scanner_pending_analyses"] ?? [];
    if (!is_array($pending) ||
        !isset($pending[$scanId]) ||
        !is_array($pending[$scanId]) ||
        (int) ($pending[$scanId]["user_id"] ?? 0) !== $userId) {
        respond(404, "Hasil analisis tidak ditemukan atau sudah pernah disimpan.");
    }

    $analysis = $pending[$scanId]["analysis"];
    $minimumSugar = $analysis["sugar_min_g"] ?? null;
    $maximumSugar = $analysis["sugar_max_g"] ?? null;
    if (!is_numeric($minimumSugar) ||
        !is_numeric($maximumSugar) ||
        !is_finite((float) $minimumSugar) ||
        !is_finite((float) $maximumSugar) ||
        (float) $minimumSugar < 0 ||
        (float) $maximumSugar < (float) $minimumSugar) {
        respond(422, "Spider belum menemukan catatan gula yang cocok, jadi hasil ini belum bisa disimpan sebagai angka gula. Biar tetap akurat, kami tidak menebaknya, ya.");
    }

    $minimumSugar = (float) $minimumSugar;
    $maximumSugar = (float) $maximumSugar;
    $midpointSugar = round(($minimumSugar + $maximumSugar) / 2, 2);
    $scannedAt = $pending[$scanId]["scanned_at"];
    $scanDate = date("Y-m-d", strtotime($scannedAt));

    $historyDetails = [
        "source" => "spider_food_scanner",
        "scan_id" => $scanId,
        "scanned_at" => $scannedAt,
        "food_name" => $analysis["food_name"],
        "portion_description" => $analysis["portion_description"],
        "portion_grams" => $analysis["portion_grams"],
        "sugar_estimate_g" => [
            "min" => $minimumSugar,
            "max" => $maximumSugar,
            "midpoint_saved_in_legacy_column" => $midpointSugar
        ],
        "analysis" => $analysis
    ];
    $detailsJson = json_encode(
        $historyDetails,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    if ($detailsJson === false) {
        respond(500, "Catatan belum bisa disiapkan untuk disimpan. Coba lagi sebentar, ya.");
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    try {
        require __DIR__ . "/koneksiiw/koneksi.php";
        $statement = $conn->prepare(
            "INSERT INTO catatan_gula (user_id, tanggal, jumlah_gula, keterangan)
             VALUES (?, ?, ?, ?)"
        );
        $statement->bind_param("isds", $userId, $scanDate, $midpointSugar, $detailsJson);
        $statement->execute();
        $historyId = $statement->insert_id;
        $statement->close();
    } catch (mysqli_sql_exception $error) {
        error_log("Spider Food Scanner history insert failed: " . $error->getMessage());
        respond(500, "Catatan belum tersimpan. Coba lagi sebentar, ya.");
    }

    unset($_SESSION["scanner_pending_analyses"][$scanId]);
    session_write_close();
    respond(200, "Berhasil disimpan ke riwayatmu. Spider senang bisa menemani langkah kecilmu! 💗", [
        "history_id" => $historyId,
        "date" => $scanDate,
        "sugar_midpoint_g" => $midpointSugar
    ]);
}

if ($action !== "analyze") {
    respond(400, "Aksi tidak dikenali.");
}

if (!isset($_FILES["image"]) || !is_array($_FILES["image"])) {
    respond(422, "Pilih foto makanan dulu, ya.");
}

$imageFile = $_FILES["image"];
$uploadError = $imageFile["error"] ?? UPLOAD_ERR_NO_FILE;
if ($uploadError !== UPLOAD_ERR_OK) {
    if ($uploadError === UPLOAD_ERR_INI_SIZE ||
        $uploadError === UPLOAD_ERR_FORM_SIZE) {
        respond(413, "Fotonya kebesaran untuk diunggah. Coba pilih foto yang lebih kecil, ya.");
    }

    if ($uploadError === UPLOAD_ERR_NO_FILE) {
        respond(422, "Pilih foto makanan dulu, ya.");
    }

    respond(400, "Foto belum berhasil dikirim. Coba pilih lagi, ya.");
}

$maximumImageBytes = 5 * 1024 * 1024;
$temporaryPath = $imageFile["tmp_name"] ?? "";
$uploadedSize = (int) ($imageFile["size"] ?? 0);

if (!is_string($temporaryPath) ||
    !is_uploaded_file($temporaryPath) ||
    $uploadedSize <= 0) {
    respond(400, "Foto ini belum bisa dibaca. Coba pilih gambar lain, ya.");
}

if ($uploadedSize > $maximumImageBytes) {
    respond(413, "Ukuran foto maksimal 5 MB. Pilih foto yang lebih kecil, ya.");
}

$fileInfo = new finfo(FILEINFO_MIME_TYPE);
$mimeType = $fileInfo->file($temporaryPath);
$allowedMimeTypes = [
    "image/jpeg",
    "image/png",
    "image/webp",
    "image/gif"
];

if (!is_string($mimeType) || !in_array($mimeType, $allowedMimeTypes, true)) {
    respond(415, "Format foto ini belum didukung. Coba gunakan JPEG, PNG, WebP, atau GIF.");
}

$imageInfo = getimagesize($temporaryPath);
if ($imageInfo === false ||
    !isset($imageInfo[0], $imageInfo[1]) ||
    $imageInfo[0] <= 0 ||
    $imageInfo[1] <= 0) {
    respond(415, "File ini belum terbaca sebagai gambar. Coba pilih foto lain, ya.");
}

if ($imageInfo[0] * $imageInfo[1] > 24000000) {
    respond(413, "Resolusi foto terlalu besar untuk diproses. Coba gunakan foto yang lebih kecil, ya.");
}

$imageBytes = file_get_contents($temporaryPath);
if ($imageBytes === false || strlen($imageBytes) > $maximumImageBytes) {
    respond(400, "Foto belum bisa dibaca. Coba unggah ulang, ya.");
}

$apiKey = getenv("GEMINI_API_KEY");
if (!is_string($apiKey) || trim($apiKey) === "") {
    respond(503, "Kredensial layanan analisis belum tersedia di server.", [
        "error_code" => "gemini_not_configured"
    ]);
}

if (!function_exists("curl_init")) {
    respond(503, "Komponen koneksi layanan analisis belum aktif di server.", [
        "error_code" => "gemini_transport_unavailable"
    ]);
}

$model = getenv("GEMINI_VISION_MODEL");
if (!is_string($model) || trim($model) === "") {
    $model = "gemini-3.6-flash";
}

if (!preg_match('/^[A-Za-z0-9._-]{1,100}$/D', $model)) {
    respond(500, "Spider sedang menyiapkan analisisnya. Coba lagi sebentar, ya.");
}

$apiUrl = getenv("GEMINI_API_URL");
if (!is_string($apiUrl) || trim($apiUrl) === "") {
    $apiUrl = "https://generativelanguage.googleapis.com/v1beta/models/" .
        rawurlencode($model) . ":generateContent";
}

$apiUrlParts = parse_url($apiUrl);
$isLocalTestUrl = is_array($apiUrlParts) &&
    ($apiUrlParts["scheme"] ?? "") === "http" &&
    in_array($apiUrlParts["host"] ?? "", ["localhost", "127.0.0.1", "::1"], true);
$isGoogleGeminiUrl = is_array($apiUrlParts) &&
    ($apiUrlParts["scheme"] ?? "") === "https" &&
    ($apiUrlParts["host"] ?? "") === "generativelanguage.googleapis.com";
if (!filter_var($apiUrl, FILTER_VALIDATE_URL) ||
    !is_array($apiUrlParts) ||
    (!$isGoogleGeminiUrl && !$isLocalTestUrl)) {
    respond(500, "Konfigurasi alamat layanan analisis tidak valid.", [
        "error_code" => "gemini_invalid_configuration"
    ]);
}

$systemPrompt = implode("\n", [
    "Analyze the food photo for a general wellness app. Write descriptions and guidance in Indonesian.",
    "Identify the visible food, its category, visible ingredients, and ingredients that may be present. Clearly separate directly visible evidence from uncertain ingredients.",
    "Do not estimate or output nutrition numbers, including sugar, calories, fiber, or macros. The server obtains nutrition only from USDA FoodData Central.",
    "Estimate portion weight only when visually defensible. Use a range for portion_min_grams and portion_max_grams; use null when a defensible estimate is impossible.",
    "For ingredient_estimates, include only recipe components you can reasonably infer, each with a plausible minimum_grams and maximum_grams within the pictured serving, an English USDA search_term, and presence marked visible, likely, or possible. Do not claim a recipe is complete unless all important components are reasonably accounted for.",
    "Use food_search_term as a concise English USDA FoodData Central query matching the pictured preparation. It must not be a made-up food composition or a nutrition claim.",
    "Propose six distinct, practical alternative foods or drinks that match the original food's category or eating occasion. For each, provide an English USDA search term, a realistic serving weight in grams, a short Indonesian taste description, and integer ratings from 1 to 5 for taste_similarity and food_fit. Do not provide nutrition values.",
    "Keep recommendation candidates relevant to the specific identified food and do not repeat the same candidate under different names. Prefer recognizable foods with likely USDA records.",
    "List possible added/free-sugar sources as possibilities, not facts. Do not confuse total sugars with free sugars. Sugars in whole fruit or plain milk are not automatically free sugars.",
    "Health context must be proportionate: mention long-term risks from frequent excessive free-sugar intake when relevant, without implying one serving causes disease or diagnosing the user.",
    "Return only the requested structured JSON fields. If uncertain, say so in description or assumptions and use low confidence."
]);

$userPrompt = implode("\n", [
    "Identify the main food or drink and visible ingredients in this image.",
    "Classify its category as beverage, fruit, dessert, grain, savory, mixed_meal, or other.",
    "Estimate portion weight as a range only if defensible. Mark component_coverage complete only when the important recipe components are reasonably accounted for.",
    "Return a concise English search term for the pictured food and six distinct, food-specific alternatives that can be looked up in USDA FoodData Central.",
    "Rate each alternative's taste similarity and suitability for this food or occasion from 1 (low) to 5 (high). These are qualitative candidate-selection ratings, not nutrition data.",
    "Set confidence based on what can actually be identified from the photo. Give proportionate general health context and practical recommendations in Indonesian."
]);

$apiRequest = [
    "systemInstruction" => [
        "parts" => [["text" => $systemPrompt]]
    ],
    "contents" => [[
        "role" => "user",
        "parts" => [
            ["text" => $userPrompt],
            [
                "inlineData" => [
                    "mimeType" => $mimeType,
                    "data" => base64_encode($imageBytes)
                ]
            ]
        ]
    ]],
    "generationConfig" => [
        "responseMimeType" => "application/json",
        "responseJsonSchema" => getAnalysisSchema(),
        "maxOutputTokens" => 4096
    ],
    "store" => false
];

$requestJson = json_encode(
    $apiRequest,
    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
);
if ($requestJson === false) {
    respond(500, "Spider belum bisa menyiapkan pembacaan foto ini. Coba lagi sebentar, ya.");
}

$sessionId = session_id();
session_write_close();
if (function_exists("set_time_limit")) {
    set_time_limit(300);
}

$maximumAttempts = 3;
$apiBody = false;
$curlError = "";
$curlErrorNumber = 0;
$httpStatus = 0;

for ($attempt = 1; $attempt <= $maximumAttempts; $attempt++) {
    $curl = curl_init($apiUrl);
    if ($curl === false) {
        respond(502, "Koneksi ke layanan analisis tidak dapat dimulai.", [
            "error_code" => "gemini_transport_error"
        ]);
    }

    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            "x-goog-api-key: " . trim($apiKey),
            "Content-Type: application/json"
        ],
        CURLOPT_POSTFIELDS => $requestJson,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 90
    ]);
    $apiBody = curl_exec($curl);
    $curlError = curl_error($curl);
    $curlErrorNumber = curl_errno($curl);
    $httpStatus = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    $shouldRetry = $attempt < $maximumAttempts &&
        $httpStatus === 503;
    if (!$shouldRetry) {
        break;
    }

    $backoffSeconds = (int) pow(2, $attempt - 1);
    error_log(
        "Spider Food Scanner Gemini returned HTTP " . $httpStatus .
        "; retrying attempt " . ($attempt + 1) . "/" . $maximumAttempts .
        " after " . $backoffSeconds . " second(s)."
    );
    sleep($backoffSeconds);
}

if ($apiBody === false) {
    error_log(
        "Spider Food Scanner Gemini transport failed; cURL " .
        $curlErrorNumber . ": " . $curlError
    );
    if (defined("CURLE_OPERATION_TIMEDOUT") &&
        $curlErrorNumber === CURLE_OPERATION_TIMEDOUT) {
        respond(504, "Layanan analisis melewati batas waktu. Coba lagi nanti.", [
            "error_code" => "gemini_timeout"
        ]);
    }

    respond(502, "Server tidak dapat terhubung ke layanan analisis.", [
        "error_code" => "gemini_transport_error"
    ]);
}

if ($httpStatus < 200 || $httpStatus >= 300) {
    $errorResponse = json_decode($apiBody, true);
    $apiErrorStatus = is_array($errorResponse)
        ? ($errorResponse["error"]["status"] ?? "")
        : "";
    $diagnosticBody = str_replace(
        [trim($apiKey), base64_encode($imageBytes)],
        ["[REDACTED_API_KEY]", "[REDACTED_IMAGE_BASE64]"],
        $apiBody
    );
    error_log(
        "Spider Food Scanner Gemini returned HTTP " . $httpStatus .
        "; response body: " . substr($diagnosticBody, 0, 8192)
    );

    if ($httpStatus === 401 || $apiErrorStatus === "API_KEY_INVALID") {
        respond(502, "Kredensial Gemini tidak diterima. Periksa konfigurasi server.", [
            "error_code" => "gemini_auth_error",
            "upstream_status" => $httpStatus
        ]);
    }

    if ($httpStatus === 403 || $apiErrorStatus === "PERMISSION_DENIED") {
        respond(502, "Akses ke Gemini belum diizinkan. Periksa izin API pada server.", [
            "error_code" => "gemini_permission_error",
            "upstream_status" => $httpStatus
        ]);
    }

    if ($httpStatus === 429 || $apiErrorStatus === "RESOURCE_EXHAUSTED") {
        if (isGeminiDailyQuotaExceeded($errorResponse)) {
            respond(429, "Kuota harian Gemini sudah tercapai. Coba lagi setelah kuota tersedia.", [
                "error_code" => "gemini_daily_quota",
                "upstream_status" => $httpStatus
            ]);
        }

        respond(429, "Batas permintaan Gemini tercapai. Coba lagi beberapa saat nanti.", [
            "error_code" => "gemini_rate_limited",
            "upstream_status" => $httpStatus
        ]);
    }

    if ($httpStatus === 408 || $httpStatus === 504) {
        respond(504, "Gemini melewati batas waktu untuk membaca foto ini.", [
            "error_code" => "gemini_timeout"
        ]);
    }

    if ($httpStatus === 503) {
        respond(503, "Gemini sedang tidak tersedia setelah beberapa kali mencoba.", [
            "error_code" => "gemini_unavailable",
            "upstream_status" => $httpStatus
        ]);
    }

    if ($httpStatus >= 500) {
        respond(502, "Gemini mengalami gangguan sementara. Coba lagi nanti.", [
            "error_code" => "gemini_service_error",
            "upstream_status" => $httpStatus
        ]);
    }

    if ($httpStatus === 400) {
        respond(502, "Gemini menolak format permintaan analisis foto.", [
            "error_code" => "gemini_bad_request",
            "upstream_status" => $httpStatus
        ]);
    }

    respond(502, "Gemini tidak berhasil membaca foto ini.", [
        "error_code" => "gemini_request_failed",
        "upstream_status" => $httpStatus
    ]);
}

$apiResponse = json_decode($apiBody, true);
if (!is_array($apiResponse)) {
    error_log("Spider Food Scanner Gemini returned invalid JSON.");
    respond(502, "Gemini mengirim respons yang tidak dapat dibaca.", [
        "error_code" => "gemini_invalid_response"
    ]);
}

$output = extractGeminiText($apiResponse);
if ($output === null) {
    $blockReason = $apiResponse["promptFeedback"]["blockReason"] ?? "";
    if (is_string($blockReason) && $blockReason !== "") {
        respond(422, "Foto ini belum bisa dibaca. Coba gunakan foto makanan yang lebih jelas, ya.", [
            "error_code" => "gemini_content_blocked"
        ]);
    }
    respond(502, "Gemini belum mengirim hasil analisis yang bisa ditampilkan.", [
        "error_code" => "gemini_missing_response"
    ]);
}

if ($output["blocked"]) {
    respond(422, "Spider belum bisa mengenali makanan di foto ini. Coba unggah foto yang lebih jelas, ya.", [
        "error_code" => "gemini_content_blocked"
    ]);
}

if ($output["incomplete"]) {
    $finishReason = $apiResponse["candidates"][0]["finishReason"] ?? "unknown";
    error_log("Spider Food Scanner Gemini returned incomplete output; finishReason=" . $finishReason);
    respond(502, "Bacaan Spider belum selesai. Coba lagi dengan foto yang lebih jelas, ya.", [
        "error_code" => "gemini_incomplete_response"
    ]);
}

$decodedAnalysis = json_decode($output["text"], true);
$analysis = normalizeAnalysis($decodedAnalysis);
if ($analysis === null) {
    $returnedFields = is_array($decodedAnalysis)
        ? implode(",", array_keys($decodedAnalysis))
        : "invalid_json";
    error_log(
        "Spider Food Scanner Gemini output did not match the food-analysis schema; fields=" .
        substr($returnedFields, 0, 500)
    );
    respond(502, "Hasil baca foto belum siap ditampilkan. Coba kirim ulang fotonya, ya.", [
        "error_code" => "gemini_schema_mismatch"
    ]);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    require __DIR__ . "/koneksiiw/koneksi.php";
    ensureSpiderFoodCompositionTable($conn);
    $foodReferenceCache = [];
    $originalNutrition = buildSpiderNutrition($conn, $analysis, $foodReferenceCache);
    $analysis["nutrition"] = $originalNutrition["nutrients"];
    $analysis["nutrition_source"] = [
        "method" => $originalNutrition["method"],
        "status" => $originalNutrition["status"],
        "sources" => $originalNutrition["sources"],
        "note" => $originalNutrition["note"]
    ];
    $analysis["sugar_min_g"] =
        $analysis["nutrition"]["total_sugars_g"]["min"] ?? null;
    $analysis["sugar_max_g"] =
        $analysis["nutrition"]["total_sugars_g"]["max"] ?? null;
    $yummySwap = buildSpiderYummySwap(
        $conn,
        $analysis,
        $analysis["nutrition"],
        $foodReferenceCache
    );
    $comparison = buildHealthyFoodComparison(
        $analysis,
        $originalNutrition,
        $yummySwap
    );
} catch (mysqli_sql_exception $error) {
    error_log("Spider Food Scanner food composition database failure: " . $error->getMessage());
    $nutritionUnavailableNote =
        "Identifikasi berhasil, tetapi catatan nutrisi belum dapat dimuat. Angka yang tidak tersedia tidak akan ditebak.";
    $originalNutrition = [
        "nutrients" => [
            "total_sugars_g" => null,
            "added_sugars_g" => null,
            "energy_kcal" => null,
            "carbohydrate_g" => null,
            "protein_g" => null,
            "fat_g" => null,
            "fiber_g" => null
        ],
        "method" => "unavailable",
        "status" => "insufficient_data",
        "sources" => [],
        "note" => $nutritionUnavailableNote
    ];
    $analysis["nutrition"] = $originalNutrition["nutrients"];
    $analysis["nutrition_source"] = [
        "method" => $originalNutrition["method"],
        "status" => $originalNutrition["status"],
        "sources" => $originalNutrition["sources"],
        "note" => $originalNutrition["note"]
    ];
    $analysis["sugar_min_g"] = null;
    $analysis["sugar_max_g"] = null;
    $yummySwap = [
        "items" => [],
        "note" => "Alternatif dengan perbandingan gizi belum tersedia karena catatan nutrisi tidak dapat dimuat."
    ];
    $comparison = buildHealthyFoodComparison(
        $analysis,
        $originalNutrition,
        $yummySwap
    );
}

session_id($sessionId);
if (!session_start() ||
    !isset($_SESSION["user_id"], $_SESSION["role"], $_SESSION["scanner_csrf_token"]) ||
    (int) $_SESSION["user_id"] !== $userId ||
    $_SESSION["role"] !== "user" ||
    !hash_equals($sessionToken, $_SESSION["scanner_csrf_token"])) {
    respond(401, "Sesi pengguna berakhir saat analisis berlangsung. Silakan login kembali.");
}

$scanId = bin2hex(random_bytes(16));
$scannedAt = date(DATE_ATOM);
if (!isset($_SESSION["scanner_pending_analyses"]) ||
    !is_array($_SESSION["scanner_pending_analyses"])) {
    $_SESSION["scanner_pending_analyses"] = [];
}

$_SESSION["scanner_pending_analyses"][$scanId] = [
    "user_id" => $userId,
    "scanned_at" => $scannedAt,
    "analysis" => $analysis
];

while (count($_SESSION["scanner_pending_analyses"]) > 5) {
    reset($_SESSION["scanner_pending_analyses"]);
    $oldestScanId = key($_SESSION["scanner_pending_analyses"]);
    if ($oldestScanId === null) {
        break;
    }
    unset($_SESSION["scanner_pending_analyses"][$oldestScanId]);
}

session_write_close();
respond(200, "Selesai! Spider sudah mengenali makananmu. Ingat, angka gizinya tetap perkiraan per porsi. 💗", [
    "scan_id" => $scanId,
    "analysis" => $analysis,
    "comparison" => $comparison,
    "scanned_at" => $scannedAt
]);
