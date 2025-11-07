<?php
// =================================================================
// || PHP KONFİQURASİYA VƏ VERİLƏNLƏR BAZASI MƏNTİQİ ||
// =================================================================
session_start();

// ⚠️ VACİB: ZƏHMƏT OLMASA, AŞAĞIDAKI 4 SƏTRİ ÖZ DATABASE MƏLUMATLARINIZLA ƏVƏZ EDİN!
define('DB_SERVER', 'localhost');                // Adətən 'localhost' olur
define('DB_USERNAME', 'sizin_database_istifadəçiniz'); // Hostingdə yaratdığınız Database istifadəçisi
define('DB_PASSWORD', 'sizin_database_şifrəniz');     // Həmin istifadəçinin şifrəsi
define('DB_NAME', 'sizin_database_adınız');     // Yaratdığınız Database adı

// =================================================================
// ADMIN GİRİŞ MƏLUMATLARI
define('ADMIN_EMAIL', 'huquqinfo.az@gmail.com');
define('ADMIN_PASS', 'huquqiinfo.az2025');
// =================================================================

// Database əlaqəsini qurur
function db_connect() {
    $conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);
    if ($conn->connect_error) {
        die("<div style='font-family: Arial, sans-serif; padding: 20px; background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb;'>
             <b>DATABASE XƏTASI:</b> Baza ilə əlaqə qurulmadı. Zəhmət olmasa, <b>index.php</b> faylının yuxarısında 
             Database məlumatlarını (DB_USERNAME, DB_PASSWORD, DB_NAME) yoxlayın.
             <br>Xəta: " . $conn->connect_error . "
             </div></body></html>");
    }
    $conn->set_charset("utf8mb4");
    return $conn;
}

// Cədvəlləri avtomatik yaradır (Əgər mövcud deyillərsə)
function create_tables_if_not_exists($conn) {
    $sql_news = "CREATE TABLE IF NOT EXISTS news (
        id VARCHAR(50) PRIMARY KEY,
        title TEXT NOT NULL,
        content LONGTEXT NOT NULL,
        category VARCHAR(100) NOT NULL,
        date DATETIME NOT NULL,
        preview_image LONGTEXT,
        photos LONGTEXT,
        videos LONGTEXT
    )";

    $sql_ads = "CREATE TABLE IF NOT EXISTS ads (
        id VARCHAR(50) PRIMARY KEY,
        title TEXT NOT NULL,
        link TEXT NOT NULL,
        image LONGTEXT
    )";

    $sql_users = "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(100) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL
    )";

    if (!$conn->query($sql_news) || !$conn->query($sql_ads) || !$conn->query($sql_users)) {
        die("Cədvəl yaradılarkən xəta baş verdi: " . $conn->error);
    }
}

// API sorğularını idarə edən mərkəzi funksiya
function handle_api_request() {
    $conn = db_connect();
    create_tables_if_not_exists($conn);

    $action = $_GET['action'] ?? '';
    
    // Bütün məlumatları birdəfəyə yükləmək üçün
    if ($action === 'get_all_data') {
        $output = [
            'news' => [],
            'ads' => [],
            'isAdmin' => false,
            'isUser' => false
        ];
        
        // Xəbərləri çəkir
        $result_news = $conn->query("SELECT * FROM news ORDER BY date DESC");
        while ($row = $result_news->fetch_assoc()) {
            $output['news'][] = $row;
        }
        
        // Reklamları çəkir
        $result_ads = $conn->query("SELECT * FROM ads ORDER BY id DESC");
        while ($row = $result_ads->fetch_assoc()) {
            $output['ads'][] = $row;
        }
        
        // Giriş statusunu yoxlayır
        if (isset($_SESSION['isAdmin']) && $_SESSION['isAdmin'] === true) {
            $output['isAdmin'] = true;
        }
        if (isset($_SESSION['isUser']) && $_SESSION['isUser'] === true) {
            $output['isUser'] = true;
            $output['userEmail'] = $_SESSION['userEmail'] ?? null;
        }

        header('Content-Type: application/json');
        echo json_encode($output);
        $conn->close();
        exit;
    }

    // Məlumatları qəbul etmək üçün (POST sorğuları)
    $input = json_decode(file_get_contents('php://input'), true);

    header('Content-Type: application/json');
    
    switch ($action) {
        // ========== QEYDİYYAT / GİRİŞ ==========
        case 'register':
            $email = $input['email'] ?? '';
            $password = $input['password'] ?? '';
            if (empty($email) || empty($password)) {
                echo json_encode(['success' => false, 'error' => 'empty_fields']);
                break;
            }
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            $stmt = $conn->prepare("INSERT INTO users (email, password) VALUES (?, ?)");
            $stmt->bind_param("ss", $email, $hashed_password);
            if ($stmt->execute()) {
                $_SESSION['isUser'] = true;
                $_SESSION['userEmail'] = $email;
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => ($conn->errno == 1062) ? 'user_exists' : 'db_error']);
            }
            $stmt->close();
            break;

        case 'login':
            $email = $input['email'] ?? '';
            $password = $input['password'] ?? '';
            
            $stmt = $conn->prepare("SELECT password FROM users WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                if (password_verify($password, $user['password'])) {
                    $_SESSION['isUser'] = true;
                    $_SESSION['userEmail'] = $email;
                    echo json_encode(['success' => true]);
                } else {
                    echo json_encode(['success' => false, 'error' => 'wrong_password']);
                }
            } else {
                echo json_encode(['success' => false, 'error' => 'user_not_found']);
            }
            $stmt->close();
            break;

        case 'admin_login':
            $email = $input['email'] ?? '';
            $password = $input['password'] ?? '';
            if ($email === ADMIN_EMAIL && $password === ADMIN_PASS) {
                $_SESSION['isAdmin'] = true;
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => 'login_error']);
            }
            break;
            
        case 'logout':
            session_unset();
            session_destroy();
            echo json_encode(['success' => true]);
            break;

        // ========== XƏBƏR MƏNTİQİ ==========
        case 'handle_news':
            if (!isset($_SESSION['isAdmin']) || $_SESSION['isAdmin'] !== true) {
                echo json_encode(['success' => false, 'error' => 'unauthorized']);
                break;
            }
            $id = $input['id'] ?? 'news_' . uniqid() . rand(1000, 9999);
            $title = $input['title'];
            $content = $input['content'];
            $category = $input['category'];
            $date = $input['date'] ?? date('Y-m-d H:i:s');
            $previewImage = $input['previewImage'] ?? null;
            $photos = json_encode($input['photos'] ?? []); // JSON string olaraq saxlayırıq
            $videos = json_encode($input['videos'] ?? []); // JSON string olaraq saxlayırıq
            $isEditing = $input['isEditing'];

            if ($isEditing) {
                // REDAKTƏ
                $stmt = $conn->prepare("UPDATE news SET title = ?, content = ?, category = ?, preview_image = ?, photos = ?, videos = ? WHERE id = ?");
                $stmt->bind_param("sssssss", $title, $content, $category, $previewImage, $photos, $videos, $id);
            } else {
                // YENİ ƏLAVƏ ET
                $stmt = $conn->prepare("INSERT INTO news (id, title, content, category, date, preview_image, photos, videos) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssssss", $id, $title, $content, $category, $date, $previewImage, $photos, $videos);
            }
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => $stmt->error]);
            }
            $stmt->close();
            break;
            
        case 'delete_news':
            if (!isset($_SESSION['isAdmin']) || $_SESSION['isAdmin'] !== true) {
                echo json_encode(['success' => false, 'error' => 'unauthorized']);
                break;
            }
            $id = $input['id'];
            $stmt = $conn->prepare("DELETE FROM news WHERE id = ?");
            $stmt->bind_param("s", $id);
            if ($stmt->execute()) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => $stmt->error]);
            }
            $stmt->close();
            break;

        // ========== REKLAM MƏNTİQİ ==========
        case 'handle_ad':
            if (!isset($_SESSION['isAdmin']) || $_SESSION['isAdmin'] !== true) {
                echo json_encode(['success' => false, 'error' => 'unauthorized']);
                break;
            }
            $id = $input['id'] ?? 'ad_' . uniqid() . rand(1000, 9999);
            $title = $input['title'];
            $link = $input['link'];
            $image = $input['image'] ?? null;
            $isEditing = $input['isEditing'];

            if ($isEditing) {
                $stmt = $conn->prepare("UPDATE ads SET title = ?, link = ?, image = ? WHERE id = ?");
                $stmt->bind_param("ssss", $title, $link, $image, $id);
            } else {
                $stmt = $conn->prepare("INSERT INTO ads (id, title, link, image) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("ssss", $id, $title, $link, $image);
            }

            if ($stmt->execute()) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => $stmt->error]);
            }
            $stmt->close();
            break;

        case 'delete_ad':
            if (!isset($_SESSION['isAdmin']) || $_SESSION['isAdmin'] !== true) {
                echo json_encode(['success' => false, 'error' => 'unauthorized']);
                break;
            }
            $id = $input['id'];
            $stmt = $conn->prepare("DELETE FROM ads WHERE id = ?");
            $stmt->bind_param("s", $id);
            if ($stmt->execute()) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'error' => $stmt->error]);
            }
            $stmt->close();
            break;
            
        default:
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }

    $conn->close();
    exit; // API sorğusundan sonra HTML-in render olunmasının qarşısını alır
}

// =================================================================
// || GƏLƏN SORĞUNUN YOXLANILMASI ||
// =================================================================

// Əgər sorğu bir API sorğusudursa (JS-dən gəlirsə), PHP məntiqini işə salır və dayandırır.
if (!empty($_GET['action'])) {
    handle_api_request();
}

// Əgər normal səhifə yüklənməsidirsə, aşağıdakı HTML kodu render edir.
?>
<!DOCTYPE html>
<html lang="az">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hüquqinfo.az</title>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        body {
            font-family: 'Inter', sans-serif;
            transition: background-color 0.3s, color 0.3s;
        }
        .nav-link.active {
            color: #3b82f6;
            font-weight: 600;
        }
        .modal-backdrop {
            background-color: rgba(0, 0, 0, 0.5);
        }
        #admin-tabs .active, #login-tabs .active {
            border-color: #3b82f6;
            color: #3b82f6;
            font-weight: 500;
        }
    </style>
</head>
<body class="bg-white text-gray-900 min-h-screen">

    <header class="bg-white shadow-md sticky top-0 z-50 border-b border-gray-200">
        <div class="bg-gray-100 py-1 px-4 md:px-8">
            <div class="container mx-auto flex justify-between items-center text-xs text-gray-600">
                <div class="flex gap-4">
                    <span id="time-date-display">Yüklənir...</span>
                </div>
                <div class="flex items-center gap-3">
                    <select id="lang-switcher" class="bg-transparent border-none focus:outline-none p-1 rounded">
                        <option value="az">AZ</option>
                        <option value="ru">RU</option>
                        <option value="en">EN</option>
                    </select>
                </div>
            </div>
        </div>

        <nav class="container mx-auto px-4 md:px-8 py-4 flex justify-between items-center">
            <a href="#" data-navlink="home" class="text-3xl font-bold text-blue-600">
                Hüquqinfo.az
            </a>
            <button id="mobile-menu-button" class="md:hidden text-2xl">
                <i class="fas fa-bars"></i>
            </button>
            <div class="hidden md:flex items-center space-x-6">
                <a href="#" data-navlink="home" class="nav-link active hover:text-blue-500" data-lang-key="navHome">Ana Səhifə</a>
                <div class="relative group">
                    <button class="nav-link hover:text-blue-500" data-lang-key="navCategories">Kateqoriyalar <i class="fas fa-chevron-down text-xs"></i></button>
                    <div class="absolute left-0 mt-2 w-48 bg-white border rounded-md shadow-lg opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-300">
                        <a href="#" data-navlink="category" data-category="Siyasət" class="block px-4 py-2 text-sm hover:bg-gray-100" data-lang-key="catPolitics">Siyasət</a>
                        <a href="#" data-navlink="category" data-category="İqtisadiyyat" class="block px-4 py-2 text-sm hover:bg-gray-100" data-lang-key="catEconomy">İqtisadiyyat</a>
                        <a href="#" data-navlink="category" data-category="Cəmiyyət" class="block px-4 py-2 text-sm hover:bg-gray-100" data-lang-key="catSociety">Cəmiyyət</a>
                        <a href="#" data-navlink="category" data-category="Hüquq" class="block px-4 py-2 text-sm hover:bg-gray-100" data-lang-key="catLaw">Hüquq</a>
                        <a href="#" data-navlink="category" data-category="Dünya" class="block px-4 py-2 text-sm hover:bg-gray-100" data-lang-key="catWorld">Dünya</a>
                        <a href="#" data-navlink="category" data-category="İdman" class="block px-4 py-2 text-sm hover:bg-gray-100" data-lang-key="catSport">İdman</a>
                        <a href="#" data-navlink="category" data-category="Mədəniyyət" class="block px-4 py-2 text-sm hover:bg-gray-100" data-lang-key="catCulture">Mədəniyyət</a>
                        <a href="#" data-navlink="category" data-category="Texnologiya" class="block px-4 py-2 text-sm hover:bg-gray-100" data-lang-key="catTech">Texnologiya</a>
                        <a href="#" data-navlink="category" data-category="Sosial" class="block px-4 py-2 text-sm hover:bg-gray-100" data-lang-key="catSocial">Sosial</a>
                        <a href="#" data-navlink="category" data-category="Hadisə" class="block px-4 py-2 text-sm hover:bg-gray-100" data-lang-key="catEvent">Hadisə</a>
                        <a href="#" data-navlink="category" data-category="Maraqlı" class="block px-4 py-2 text-sm hover:bg-gray-100" data-lang-key="catInteresting">Maraqlı</a>
                    </div>
                </div>
                <a href="#" data-navlink="about" class="nav-link hover:text-blue-500" data-lang-key="navAbout">Haqqımızda</a>
                <a href="#" data-navlink="contact" class="nav-link hover:text-blue-500" data-lang-key="navContact">Əlaqə</a>
                
                <a href="#" id="admin-nav-link" data-navlink="admin" class="nav-link hover:text-blue-500 hidden" data-lang-key="navAdminPanel">Admin Panel</a>
                
                <button id="login-nav-button" class="bg-blue-600 text-white px-4 py-2 rounded-md hover:bg-blue-700 transition-colors" data-lang-key="navLogin">
                    Giriş
                </button>
            </div>
        </nav>

        <div id="mobile-menu" class="hidden md:hidden bg-white border-t">
            <a href="#" data-navlink="home" class="block px-4 py-3 text-sm hover:bg-gray-100" data-lang-key="navHome">Ana Səhifə</a>
            <a href="#" data-navlink="category" data-category="Siyasət" class="block px-4 py-3 text-sm hover:bg-gray-100" data-lang-key="catPolitics">Siyasət</a>
            <a href="#" data-navlink="category" data-category="İqtisadiyyat" class="block px-4 py-3 text-sm hover:bg-gray-100" data-lang-key="catEconomy">İqtisadiyyat</a>
            <a href="#" data-navlink="category" data-category="Cəmiyyət" class="block px-4 py-3 text-sm hover:bg-gray-100" data-lang-key="catSociety">Cəmiyyət</a>
            <a href="#" data-navlink="category" data-category="Hüquq" class="block px-4 py-3 text-sm hover:bg-gray-100" data-lang-key="catLaw">Hüquq</a>
            <a href="#" data-navlink="category" data-category="Dünya" class="block px-4 py-3 text-sm hover:bg-gray-100" data-lang-key="catWorld">Dünya</a>
            <a href="#" data-navlink="category" data-category="İdman" class="block px-4 py-3 text-sm hover:bg-gray-100" data-lang-key="catSport">İdman</a>
            <a href="#" data-navlink="category" data-category="Mədəniyyət" class="block px-4 py-3 text-sm hover:bg-gray-100" data-lang-key="catCulture">Mədəniyyət</a>
            <a href="#" data-navlink="category" data-category="Texnologiya" class="block px-4 py-3 text-sm hover:bg-gray-100" data-lang-key="catTech">Texnologiya</a>
            <a href="#" data-navlink="category" data-category="Sosial" class="block px-4 py-3 text-sm hover:bg-gray-100" data-lang-key="catSocial">Sosial</a>
            <a href="#" data-navlink="category" data-category="Hadisə" class="block px-4 py-3 text-sm hover:bg-gray-100" data-lang-key="catEvent">Hadisə</a>
            <a href="#" data-navlink="category" data-category="Maraqlı" class="block px-4 py-3 text-sm hover:bg-gray-100" data-lang-key="catInteresting">Maraqlı</a>
            
            <a href="#" data-navlink="about" class="block px-4 py-3 text-sm hover:bg-gray-100" data-lang-key="navAbout">Haqqımızda</a>
            <a href="#" data-navlink="contact" class="block px-4 py-3 text-sm hover:bg-gray-100" data-lang-key="navContact">Əlaqə</a>
            
            <a href="#" id="admin-nav-link-mobile" data-navlink="admin" class="block px-4 py-3 text-sm hover:bg-gray-100 hidden" data-lang-key="navAdminPanel">Admin Panel</a>
            
            <button id="login-nav-button-mobile" class="w-full text-left bg-blue-600 text-white px-4 py-3 m-2" data-lang-key="navLogin">
                Giriş
            </button>
        </div>
    </header>

    <main class="container mx-auto p-4 md:p-8">

        <div id="page-home" data-page="home">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <section class="lg:col-span-2">
                    <h2 class="text-2xl font-bold mb-4" data-lang-key="latestNews">Son Xəbərlər</h2>
                    <div id="latest-news-container" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <p id="no-news-placeholder" class="text-gray-500" data-lang-key="noNews">Hazırda heç bir xəbər mövcud deyil. Admin panel vasitəsilə xəbər əlavə edə bilərsiniz.</p>
                    </div>
                </section>
                <aside class="lg:col-span-1">
                    <h2 class="text-2xl font-bold mb-4" data-lang-key="advertisements">Reklamlar</h2>
                    <div id="ads-container" class="grid grid-cols-2 gap-4">
                        <p id="no-ads-placeholder" class="text-gray-500 col-span-2" data-lang-key="noAds">Reklam mövcud deyil.</p>
                    </div>
                </aside>
            </div>
        </div>

        <div id="page-contact" data-page="contact" class="hidden">
            <h1 class="text-3xl font-bold mb-6" data-lang-key="navContact">Əlaqə</h1>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                <div class="bg-gray-50 p-6 rounded-lg shadow-md">
                    <h2 class="text-2xl font-semibold mb-4" data-lang-key="contactInfo">Əlaqə Məlumatları</h2>
                    <ul class="space-y-4 text-lg">
                        <li class="flex items-center gap-3">
                            <i class="fas fa-phone fa-fw text-blue-500"></i>
                            <span>+994 050 264 89 88</span>
                        </li>
                        <li class="flex items-center gap-3">
                            <i class="fas fa-envelope fa-fw text-blue-500"></i>
                            <span>huquqinfoaz@yandex.com</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <i class="fas fa-map-marker-alt fa-fw text-blue-500 mt-1"></i>
                            <span data-lang-key="address">Azərbaycan, Bakı, Səbail rayonu, küçə İstiqlaliyyət 23</span>
                        </li>
                    </ul>
                    <h2 class="text-2xl font-semibold mt-8 mb-4" data-lang-key="socialMedia">Sosial Media</h2>
                    <div class="flex space-x-4">
                        <a href="https://www.youtube.com/@ValehRufullayev-j1l6i" target="_blank" class="text-gray-500 hover:text-red-600 text-3xl"><i class="fab fa-youtube"></i></a>
                        <a href="https://www.facebook.com/index.php/?lang=hu" target="_blank" class="text-gray-500 hover:text-blue-600 text-3xl"><i class="fab fa-facebook"></i></a>
                        <a href="https://www.instagram.com/pressparkaz/" target="_blank" class="text-gray-500 hover:text-pink-500 text-3xl"><i class="fab fa-instagram"></i></a>
                        <a href="https://x.com/valeh41496" target="_blank" class="text-gray-500 hover:text-black text-3xl"><i class="fab fa-twitter"></i></a>
                        <a href="https://www.tiktok.com/@valehrufullayev" target="_blank" class="text-gray-500 hover:text-black text-3xl"><i class="fab fa-tiktok"></i></a>
                    </div>
                </div>
                <div class="rounded-lg shadow-md overflow-hidden h-96 md:h-full">
                    <iframe
                        src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3039.546944829077!2d49.83236231539454!3d40.37452997937021!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x40307d07c3149615%3A0x1337c7676e1f034!2sIstiqlaliyyat%2023%2C%20Baku%2C%20Azerbaijan!5e0!3m2!1sen!2s!4v1678886043123!5m2!1sen!2s"
                        width="100%"
                        height="100%"
                        style="border:0;"
                        allowfullscreen=""
                        loading="lazy"
                        referrerpolicy="no-referrer-when-downgrade">
                    </iframe>
                </div>
            </div>
        </div>

        <div id="page-about" data-page="about" class="hidden">
            <h1 class="text-3xl font-bold mb-6" data-lang-key="navAbout">Haqqımızda</h1>
            <div class="space-y-4 text-lg leading-relaxed bg-gray-50 p-6 rounded-lg shadow-md">
                <p>
                    <strong class="font-semibold">Hüquqinfo.az</strong> müstəqil, qərəzsiz və peşəkar xəbər portalıdır. Məqsədimiz Azərbaycanda və dünyada baş verən ən son hüquqi, siyasi, iqtisadi və sosial hadisələri operativ şəkildə ictimaiyyətə çatdırmaqdır.
                </p>
                <p>
                    Bizim əsas prinsipimiz dəqiqlik, obyektivlik və çoxşaxəlilikdir. Portalımızda müxtəlif mövzularda dərin təhlillər, ekspert rəyləri və xüsusi reportajlar tapa bilərsiniz. Hüquqi maarifləndirməyə xüsusi önəm verir, vətəndaşların öz hüquqlarını bilməsi üçün mütəmadi olaraq faydalı məlumatlar dərc edirik.
                </p>
                <p>
                    Komandamız peşəkar jurnalistlər və sahə mütəxəssislərindən ibarətdir. Bizim üçün oxucu etimadı hər şeydən üstündür və bu etimadı qorumaq üçün hər gün çalışırıq.
                </p>
            </div>
        </div>

        <div id="page-privacy" data-page="privacy" class="hidden">
            <h1 class="text-3xl font-bold mb-6" data-lang-key="privacyPolicy">Məxfilik Siyasəti</h1>
            <div class="space-y-6 text-base leading-relaxed bg-gray-50 p-6 rounded-lg shadow-md">
                <section>
                    <h2 class="text-2xl font-semibold mb-2">1. Ümumi Müddəalar</h2>
                    <p>Bu Məxfilik Siyasəti "Hüquqinfo.az" (bundan sonra "Sayt") tərəfindən istifadəçi məlumatlarının necə toplanması, istifadəsi və qorunmasını tənzimləyir. Saytdan istifadə etməklə siz bu siyasətin şərtlərini qəbul etmiş olursunuz.</p>
                </section>
                <section>
                    <h2 class="text-2xl font-semibold mb-2">2. Toplanan Məlumatlar</h2>
                    <p>Biz aşağıdakı məlumatları toplaya bilərik: <br>
                        - Qeydiyyat zamanı təqdim etdiyiniz şəxsi məlumatlar (ad, e-poçt ünvanı). <br>
                        - Sayta daxil olarkən avtomatik toplanan texniki məlumatlar (IP ünvan, brauzer növü, daxil olma vaxtı). <br>
                        - "Cookie" faylları vasitəsilə toplanan məlumatlar.</p>
                </section>
                <section>
                    <h2 class="text-2xl font-semibold mb-2">3. Məlumatların İstifadəsi</h2>
                    <p>Toplanan məlumatlar aşağıdakı məqsədlər üçün istifadə olunur: <br>
                        - Saytın fəaliyyətini təmin etmək və yaxşılaşdırmaq. <br>
                        - İstifadəçi təcrübəsini fərdiləşdirmək. <br>
                        - Sizinlə əlaqə saxlamaq və bildirişlər göndərmək. <br>
                        - Statistik təhlillər aparmaq.</p>
                </section>
                <section>
                    <h2 class="text-2xl font-semibold mb-2">4. Məlumatların Qorunması</h2>
                    <p>Biz sizin şəxsi məlumatlarınızın təhlükəsizliyini təmin etmək üçün müasir texniki və təşkilati tədbirlər görürük. Məlumatlarınız icazəsiz girişdən, dəyişdirilmədən və ya yayılmadan qorunur.</p>
                </section>
                <section>
                    <h2 class="text-2xl font-semibold mb-2">5. Üçüncü Tərəflər</h2>
                    <p>Sizin şəxsi məlumatlarınız, qanunvericiliyin tələb etdiyi hallar istisna olmaqla, sizin icazəniz olmadan üçüncü tərəflərə ötürülmür.</p>
                </section>
            </div>
        </div>

        <div id="page-category" data-page="category" class="hidden">
            <h1 id="category-title" class="text-3xl font-bold mb-6">Kateqoriya</h1>
            <div id="category-news-container" class="space-y-4">
                <p id="no-category-news-placeholder" class="text-gray-500" data-lang-key="noNewsInCategory">Bu kateqoriyada hələ xəbər yoxdur.</p>
            </div>
        </div>

        <div id="page-news-detail" data-page="news-detail" class="hidden">
            <article class="max-w-4xl mx-auto">
                <h1 id="news-detail-title" class="text-4xl font-bold mb-4"></h1>
                <div class="text-gray-500 mb-4">
                    <span id="news-detail-date"></span> | <span id="news-detail-category"></span>
                </div>
                
                <div id="news-detail-preview-image" class="mb-6"></div> 
                
                <div id="news-detail-media" class="mb-6 space-y-4"></div>
                
                <div id="news-detail-content" class="text-lg leading-relaxed space-y-4">
                </div>
                
                <hr class="my-8 border-gray-300">
                <h2 class="text-2xl font-semibold mb-4" data-lang-key="additionalPhotos">Əlavə Fotolar</h2>
                <div id="news-detail-additional-photos" class="grid grid-cols-2 md:grid-cols-3 gap-4"></div>
            </article>
        </div>

        <div id="page-admin" data-page="admin" class="hidden">
            <div class="flex justify-between items-center mb-6">
                <h1 class="text-3xl font-bold" data-lang-key="adminPanel">Admin Panel</h1>
            </div>
            
            <div class="mb-4 border-b border-gray-200">
                <ul class="flex flex-wrap -mb-px text-sm font-medium text-center" id="admin-tabs">
                    <li class="mr-2">
                        <button class="inline-block p-4 border-b-2 rounded-t-lg active" data-tab-target="#admin-news-tab" data-lang-key="newsManagement">Xəbər İdarəetməsi</button>
                    </li>
                    <li class="mr-2">
                        <button class="inline-block p-4 border-b-2 rounded-t-lg" data-tab-target="#admin-ads-tab" data-lang-key="adsManagement">Reklam İdarəetməsi</button>
                    </li>
                </ul>
            </div>

            <div id="admin-news-tab" class="tab-content space-y-6">
                <form id="news-form" class="bg-gray-50 p-6 rounded-lg shadow-md space-y-4">
                    <h2 class="text-2xl font-semibold" data-lang-key="addNewNews">Yeni Xəbər Əlavə Et</h2>
                    <input type="hidden" id="news-id-input">
                    <div>
                        <label for="news-title" class="block mb-2 text-sm font-medium" data-lang-key="newsTitle">Başlıq</label>
                        <input type="text" id="news-title" class="bg-white border border-gray-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5" required>
                    </div>
                    <div>
                        <label for="news-content" class="block mb-2 text-sm font-medium" data-lang-key="newsContent">Məzmun</label>
                        <textarea id="news-content" rows="6" class="bg-white border border-gray-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5" required></textarea>
                    </div>
                    <div>
                        <label for="news-category" class="block mb-2 text-sm font-medium" data-lang-key="category">Kateqoriya</label>
                        <select id="news-category" class="bg-white border border-gray-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5">
                            <option value="Siyasət" data-lang-key="catPolitics">Siyasət</option>
                            <option value="İqtisadiyyat" data-lang-key="catEconomy">İqtisadiyyat</option>
                            <option value="Cəmiyyət" data-lang-key="catSociety">Cəmiyyət</option>
                            <option value="Hüquq" data-lang-key="catLaw">Hüquq</option>
                            <option value="Dünya" data-lang-key="catWorld">Dünya</option>
                            <option value="İdman" data-lang-key="catSport">İdman</option>
                            <option value="Mədəniyyət" data-lang-key="catCulture">Mədəniyyət</option>
                            <option value="Texnologiya" data-lang-key="catTech">Texnologiya</option>
                            <option value="Sosial" data-lang-key="catSocial">Sosial</option>
                            <option value="Hadisə" data-lang-key="catEvent">Hadisə</option>
                            <option value="Maraqlı" data-lang-key="catInteresting">Maraqlı</option>
                        </select>
                    </div>
                    
                    <div>
                        <label for="news-preview-image" class="block mb-2 text-sm font-medium" data-lang-key="previewImage">Önizləmə Şəkli (Siyahı üçün)</label>
                        <input type="file" id="news-preview-image" accept="image/*" class="block w-full text-sm border border-gray-300 rounded-lg cursor-pointer bg-white focus:outline-none">
                        <img id="news-preview-image-display" src="" alt="Önizləmə" class="hidden w-32 h-20 object-cover rounded mt-2">
                    </div>
                    
                    <div>
                        <label for="news-photos" class="block mb-2 text-sm font-medium" data-lang-key="photos">Əlavə Fotolar (Məzmunun sonunda)</label>
                        <input type="file" id="news-photos" multiple accept="image/*" class="block w-full text-sm border border-gray-300 rounded-lg cursor-pointer bg-white focus:outline-none">
                    </div>
                    
                    <div>
                        <label for="news-video-urls" class="block mb-2 text-sm font-medium" data-lang-key="videoURLs">Video URL-ləri (Hər sətrə bir URL)</label>
                        <textarea id="news-video-urls" rows="3" class="bg-white border border-gray-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5" placeholder="https://www.youtube.com/watch?v=..."></textarea>
                    </div>
                    <button type="submit" id="news-submit-button" class="text-white bg-blue-600 hover:bg-blue-700 focus:ring-4 focus:outline-none focus:ring-blue-300 font-medium rounded-lg text-sm w-full sm:w-auto px-5 py-2.5 text-center" data-lang-key="addNews">Xəbəri Əlavə Et</button>
                    <button type="button" id="news-cancel-edit-button" class="hidden text-gray-700 bg-gray-200 hover:bg-gray-300 font-medium rounded-lg text-sm w-full sm:w-auto px-5 py-2.5 text-center" data-lang-key="cancel">Ləğv Et</button>
                </form>
                
                <div>
                    <h2 class="text-2xl font-semibold mb-4" data-lang-key="existingNews">Mövcud Xəbərlər</h2>
                    <div id="admin-news-list" class="space-y-3">
                        <p id="admin-no-news" class="text-gray-500" data-lang-key="noNewsAdded">Hələ heç bir xəbər əlavə edilməyib.</p>
                    </div>
                </div>
            </div>

            <div id="admin-ads-tab" class="tab-content hidden space-y-6">
                <form id="ad-form" class="bg-gray-50 p-6 rounded-lg shadow-md space-y-4">
                    <h2 class="text-2xl font-semibold" data-lang-key="addNewAd">Yeni Reklam Əlavə Et</h2>
                    <input type="hidden" id="ad-id-input">
                    <div>
                        <label for="ad-title" class="block mb-2 text-sm font-medium" data-lang-key="adTitle">Reklam Başlığı (daxili)</label>
                        <input type="text" id="ad-title" class="bg-white border border-gray-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5" required>
                    </div>
                    <div>
                        <label for="ad-link" class="block mb-2 text-sm font-medium" data-lang-key="adLink">Link (URL)</label>
                        <input type="url" id="ad-link" class="bg-white border border-gray-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5" placeholder="https://..." required>
                    </div>
                    <div>
                        <label class="block mb-2 text-sm font-medium" data-lang-key="adImage">Reklam Şəkli</label>
                        <label for="ad-image" class="relative flex flex-col items-center justify-center w-full h-32 border-2 border-gray-300 border-dashed rounded-lg cursor-pointer bg-gray-50 hover:bg-gray-100 overflow-hidden">
                            <div id="ad-image-placeholder" class="flex flex-col items-center justify-center pt-5 pb-6">
                                <i class="fas fa-cloud-upload-alt text-4xl text-gray-400"></i>
                                <p class="mb-2 text-sm text-gray-500" data-lang-key="uploadClickOrDrag"><span class="font-semibold">Yükləmək üçün klikləyin</span> və ya sürüşdürüb buraxın</p>
                                <p class="text-xs text-gray-500">PNG, JPG, GIF</p>
                            </div>
                            <img id="ad-image-preview" src="" alt="Reklam Önizləmə" class="hidden absolute inset-0 w-full h-full object-contain p-1">
                            <input id="ad-image" type="file" class="hidden" accept="image/*" />
                        </label>
                    </div>
                    <button type="submit" id="ad-submit-button" class="text-white bg-blue-600 hover:bg-blue-700 focus:ring-4 focus:outline-none focus:ring-blue-300 font-medium rounded-lg text-sm w-full sm:w-auto px-5 py-2.5 text-center" data-lang-key="addAd">Reklamı Əlavə Et</button>
                    <button type="button" id="ad-cancel-edit-button" class="hidden text-gray-700 bg-gray-200 hover:bg-gray-300 font-medium rounded-lg text-sm w-full sm:w-auto px-5 py-2.5 text-center" data-lang-key="cancel">Ləğv Et</button>
                </form>

                <div>
                    <h2 class="text-2xl font-semibold mb-4" data-lang-key="existingAds">Mövcud Reklamlar</h2>
                    <div id="admin-ads-list" class="space-y-3">
                        <p id="admin-no-ads" class="text-gray-500" data-lang-key="noAdsAdded">Hələ heç bir reklam əlavə edilməyib.</p>
                    </div>
                </div>
            </div>
        </div>

    </main>

    <footer class="bg-gray-800 text-gray-300 pt-12 pb-8 mt-12">
        <div class="container mx-auto px-4 md:px-8">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <div>
                    <h3 class="text-2xl font-bold text-white mb-4">Hüquqinfo.az</h3>
                    <p class="text-sm" data-lang-key="footerAbout">
                        Azərbaycanın və dünyanın ən son hüquqi, siyasi və iqtisadi xəbərlərini təqdim edən müstəqil xəbər portalı.
                    </p>
                </div>
                
                <div>
                    <h3 class="text-xl font-semibold text-white mb-4" data-lang-key="usefulLinks">Faydalı Keçidlər</h3>
                    <ul class="space-y-2 text-sm">
                        <li><a href="#" data-navlink="about" class="hover:text-white" data-lang-key="navAbout">Haqqımızda</a></li>
                        <li><a href="#" data-navlink="contact" class="hover:text-white" data-lang-key="navContact">Əlaqə</a></li>
                        <li><a href="#" data-navlink="privacy" class="hover:text-white" data-lang-key="privacyPolicy">Məxfilik Siyasəti</a></li>
                        <li><a href="#" data-navlink="category" data-category="Hüquq" class="hover:text-white" data-lang-key="catLaw">Hüquq</a></li>
                        <li><a href="#" data-navlink="category" data-category="İqtisadiyyat" class="hover:text-white" data-lang-key="catEconomy">İqtisadiyyat</a></li>
                        <li><a href="#" data-navlink="category" data-category="Dünya" class="hover:text-white" data-lang-key="catWorld">Dünya</a></li>
                        <li><a href="#" data-navlink="category" data-category="Mədəniyyət" class="hover:text-white" data-lang-key="catCulture">Mədəniyyət</a></li>
                        <li><a href="#" data-navlink="category" data-category="Texnologiya" class="hover:text-white" data-lang-key="catTech">Texnologiya</a>
                        <li><a href="#" data-navlink="category" data-category="Sosial" class="hover:text-white" data-lang-key="catSocial">Sosial</a></li>
                        <li><a href="#" data-navlink="category" data-category="Hadisə" class="hover:text-white" data-lang-key="catEvent">Hadisə</a></li>
                        <li><a href="#" data-navlink="category" data-category="Maraqlı" class="hover:text-white" data-lang-key="catInteresting">Maraqlı</a></li>
                    </ul>
                </div>

                <div>
                    <h3 class="text-xl font-semibold text-white mb-4" data-lang-key="followUs">Bizi İzləyin</h3>
                    <div class="flex space-x-4">
                        <a href="https://www.youtube.com/@ValehRufullayev-j1l6i" target="_blank" class="hover:text-white text-2xl"><i class="fab fa-youtube"></i></a>
                        <a href="https://www.facebook.com/index.php/?lang=hu" target="_blank" class="hover:text-white text-2xl"><i class="fab fa-facebook"></i></a>
                        <a href="https://www.instagram.com/pressparkaz/" target="_blank" class="hover:text-white text-2xl"><i class="fab fa-instagram"></i></a>
                        <a href="https://x.com/valeh41496" target="_blank" class="hover:text-white text-2xl"><i class="fab fa-twitter"></i></a>
                        <a href="https://www.tiktok.com/@valehrufullayev" target="_blank" class="hover:text-white text-2xl"><i class="fab fa-tiktok"></i></a>
                    </div>
                </div>
            </div>
            <hr class="border-gray-700 my-8">
            <div class="text-center text-sm text-gray-500">
                &copy; <span id="current-year"></span> Hüquqinfo.az. Bütün hüquqlar qorunur.
            </div>
        </div>
    </footer>

    <div id="login-modal" class="fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50 modal-backdrop hidden">
        <div class="bg-white w-full max-w-md p-6 rounded-lg shadow-xl relative">
            <button id="close-modal-button" class="absolute top-3 right-3 text-gray-500 hover:text-gray-800 text-2xl">
                &times;
            </button>
            
            <div class="mb-4 border-b border-gray-200">
                <ul class="flex flex-wrap -mb-px text-sm font-medium text-center" id="login-tabs">
                    <li>
                        <button class="inline-block p-4 border-b-2 rounded-t-lg active" data-tab-target="#user-login-tab" data-lang-key="userLogin">Giriş</button>
                    </li>
                    <li class="ml-2">
                        <button class="inline-block p-4 border-b-2 rounded-t-lg" data-tab-target="#registration-tab" data-lang-key="navRegister">Qeydiyyat</button>
                    </li>
                    <li class="ml-2">
                        <button class="inline-block p-4 border-b-2 rounded-t-lg" data-tab-target="#admin-login-tab" data-lang-key="adminLogin">Admin Girişi</button>
                    </li>
                </ul>
            </div>

            <div id="user-login-tab" class="login-tab-content">
                <form id="user-login-form" class="space-y-4">
                    <div id="user-login-error-message" class="hidden p-3 text-sm text-red-700 bg-red-100 rounded-lg" role="alert">
                    </div>
                    <div>
                        <label for="user-email" class="block mb-2 text-sm font-medium" data-lang-key="email">Email</label>
                        <input type="email" id="user-email" class="bg-white border border-gray-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5" required>
                    </div>
                    <div>
                        <label for="user-password" class="block mb-2 text-sm font-medium" data-lang-key="password">Şifrə</label>
                        <input type="password" id="user-password" class="bg-white border border-gray-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5" required>
                    </div>
                    <button type="submit" class="w-full text-white bg-blue-600 hover:bg-blue-700 focus:ring-4 focus:outline-none focus:ring-blue-300 font-medium rounded-lg text-sm px-5 py-2.5 text-center" data-lang-key="login">Giriş</button>
                </form>
            </div>
            
            <div id="registration-tab" class="login-tab-content hidden">
                <form id="registration-form" class="space-y-4">
                    <div id="reg-error-message" class="hidden p-3 text-sm text-red-700 bg-red-100 rounded-lg" role="alert">
                    </div>
                    <div>
                        <label for="reg-email" class="block mb-2 text-sm font-medium" data-lang-key="email">Email</label>
                        <input type="email" id="reg-email" class="bg-white border border-gray-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5" required>
                    </div>
                    <div>
                        <label for="reg-password" class="block mb-2 text-sm font-medium" data-lang-key="password">Şifrə</label>
                        <input type="password" id="reg-password" class="bg-white border border-gray-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5" required>
                    </div>
                    <div>
                        <label for="reg-confirm-password" class="block mb-2 text-sm font-medium" data-lang-key="confirmPassword">Şifrəni Təsdiqlə</label>
                        <input type="password" id="reg-confirm-password" class="bg-white border border-gray-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5" required>
                    </div>
                    <button type="submit" class="w-full text-white bg-green-600 hover:bg-green-700 focus:ring-4 focus:outline-none focus:ring-green-300 font-medium rounded-lg text-sm px-5 py-2.5 text-center" data-lang-key="navRegister">Qeydiyyat</button>
                </form>
            </div>

            <div id="admin-login-tab" class="login-tab-content hidden">
                <form id="admin-login-form" class="space-y-4">
                    <div id="admin-login-error-message" class="hidden p-3 text-sm text-red-700 bg-red-100 rounded-lg" role="alert">
                    </div>
                    <div>
                        <label for="admin-email" class="block mb-2 text-sm font-medium" data-lang-key="email">Email</label>
                        <input type="email" id="admin-email" class="bg-white border border-gray-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5" required>
                    </div>
                    <div>
                        <label for="admin-password" class="block mb-2 text-sm font-medium" data-lang-key="password">Şifrə</label>
                        <input type="password" id="admin-password" class="bg-white border border-gray-300 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5" required>
                    </div>
                    <button type="submit" class="w-full text-white bg-blue-600 hover:bg-blue-700 focus:ring-4 focus:outline-none focus:ring-blue-300 font-medium rounded-lg text-sm px-5 py-2.5 text-center" data-lang-key="login">Giriş</button>
                </form>
            </div>
            
        </div>
    </div>

    <div id="image-viewer-modal" class="fixed inset-0 z-[60] flex items-center justify-center bg-black bg-opacity-80 modal-backdrop hidden p-4">
        <button id="close-image-viewer-button" class="absolute top-4 right-6 text-white hover:text-gray-300 text-5xl z-10">
            &times;
        </button>
        <div class="relative w-full max-w-5xl" style="max-height: 90vh;">
            <img id="image-viewer-img" src="" alt="Böyüdülmüş Şəkil" class="w-full h-full object-contain" style="max-height: 90vh;">
        </div>
    </div>

    <!-- ===== JAVASCRIPT ===== -->
    <script>
        // Məlumatları saxlamaq üçün global dəyişənlər (cache)
        let newsDB = [];
        let adsDB = [];
        
        // Giriş statusları
        let currentLang = 'az';
        let isAdminLoggedIn = false;
        let isUserLoggedIn = false; 
        let loggedInUserEmail = null; 
 
        // API AÇARLARI (GİZLƏDİLMİŞ)
        // const EXCHANGERATE_API_KEY = atob('YTQ5ZmFhNDAxMTZlN2I3MmJmZjM='); // Silindi

        // Tərcümə mətni
        const textContent = {
            'az': {
                navHome: "Ana Səhifə", navCategories: "Kateqoriyalar", navAbout: "Haqqımızda", navContact: "Əlaqə", navAdminPanel: "Admin Panel", navLogin: "Giriş", navLogout: "Çıxış", navRegister: "Qeydiyyat",
                catPolitics: "Siyasət", catEconomy: "İqtisadiyyat", catSociety: "Cəmiyyət", catLaw: "Hüquq", catWorld: "Dünya", catSport: "İdman", catCulture: "Mədəniyyət", catTech: "Texnologiya", catSocial: "Sosial", catEvent: "Hadisə", catInteresting: "Maraqlı",
                latestNews: "Son Xəbərlər", noNews: "Hazırda heç bir xəbər mövcud deyil. Admin panel vasitəsilə xəbər əlavə edə bilərsiniz.",
                advertisements: "Reklamlar", noAds: "Reklam mövcud deyil.",
                contactInfo: "Əlaqə Məlumatları", address: "Azərbaycan, Bakı, Səbail rayonu, küçə İstiqlaliyyət 23", socialMedia: "Sosial Media",
                footerAbout: "Azərbaycanın və dünyanın ən son hüquqi, siyasi və iqtisadi xəbərlərini təqdim edən müstəqil xəbər portalı.", usefulLinks: "Faydalı Keçidlər", followUs: "Bizi İzləyin",
                privacyPolicy: "Məxfilik Siyasəti", noNewsInCategory: "Bu kateqoriyada hələ xəbər yoxdur.",
                additionalPhotos: "Əlavə Fotolar", noAdditionalPhotos: "Əlavə şəkil yoxdur.",
                loadMoreNews: "Bütün xəbərlərə bax",
                adminPanel: "Admin Panel", newsManagement: "Xəbər İdarəetməsi", adsManagement: "Reklam İdarəetməsi",
                addNewNews: "Yeni Xəbər Əlavə Et", newsTitle: "Başlıq", newsContent: "Məzmun", category: "Kateqoriya", previewImage: "Önizləmə Şəkli (Siyahı üçün)", photos: "Əlavə Fotolar (Məzmunun sonunda)", videoURLs: "Video URL-ləri (Hər sətrə bir URL)",
                addNews: "Xəbəri Əlavə Et", updateNews: "Xəbəri Yenilə", cancel: "Ləğv Et",
                existingNews: "Mövcud Xəbərlər", noNewsAdded: "Hələ heç bir xəbər əlavə edilməyib.",
                addNewAd: "Yeni Reklam Əlavə Et", adTitle: "Reklam Başlığı (daxili)", adLink: "Link (URL)", adImage: "Reklam Şəkli", uploadClickOrDrag: "Yükləmək üçün klikləyin və ya sürüşdürüb buraxın",
                addAd: "Reklamı Əlavə Et", updateAd: "Reklamı Yenilə",
                existingAds: "Mövcud Reklamlar", noAdsAdded: "Hələ heç bir reklam əlavə edilməyib.",
                edit: "Redaktə", delete: "Sil",
                userLogin: "Giriş", adminLogin: "Admin Girişi", email: "Email", password: "Şifrə", confirmPassword: "Şifrəni Təsdiqlə", login: "Giriş",
                loginError: "Email və ya şifrə yanlışdır.", wrongPassword: "Şifrə yanlışdır.", userNotFound: "İstifadəçi tapılmadı.", passwordsDoNotMatch: "Şifrələr uyğun gəlmir.", userExists: "Bu email artıq qeydiyyatdan keçib.",
                apiError: "Serverlə əlaqə xətası. Zəhmət olmasa, yenidən cəhd edin."
            },
            'ru': {
                navHome: "Главная", navCategories: "Категории", navAbout: "О нас", navContact: "Контакты", navAdminPanel: "Админ-панель", navLogin: "Вход", navLogout: "Выход", navRegister: "Регистрация",
                catPolitics: "Политика", catEconomy: "Экономика", catSociety: "Общество", catLaw: "Право", catWorld: "Мир", catSport: "Спорт", catCulture: "Культура", catTech: "Технологии", catSocial: "Социальное", catEvent: "Событие", catInteresting: "Интересное",
                latestNews: "Последние новости", noNews: "Новостей пока нет. Вы можете добавить новости через админ-панель.",
                advertisements: "Реклама", noAds: "Рекламы нет.",
                contactInfo: "Контактная информация", address: "Азербайджан, Баку, Сабаильский район, улица Истиглалият 23", socialMedia: "Социальные сети",
                footerAbout: "Независимый новостной портал, представляющий последние юридические, политические и экономические новости Азербайджана и мира.", usefulLinks: "Полезные ссылки", followUs: "Следите за нами",
                privacyPolicy: "Политика конфиденциальности", noNewsInCategory: "В этой категории новостей пока нет.",
                additionalPhotos: "Дополнительные фото", noAdditionalPhotos: "Дополнительных фото нет.",
                loadMoreNews: "Показать все новости",
                adminPanel: "Админ-панель", newsManagement: "Управление новостями", adsManagement: "Управление рекламой",
                addNewNews: "Добавить новую новость", newsTitle: "Заголовок", newsContent: "Содержание", category: "Категория", previewImage: "Изображение для предпросмотра", photos: "Дополнительные фото", videoURLs: "URL видео (по одному на строку)",
                addNews: "Добавить новость", updateNews: "Обновить новость", cancel: "Отмена",
                existingNews: "Существующие новости", noNewsAdded: "Новости еще не добавлены.",
                addNewAd: "Добавить новую рекламу", adTitle: "Название рекламы (внутреннее)", adLink: "Ссылка (URL)", adImage: "Изображение рекламы", uploadClickOrDrag: "Нажмите для загрузки или перетащите",
                addAd: "Добавить рекламу", updateAd: "Обновить рекламу",
                existingAds: "Существующая реклама", noAdsAdded: "Реклама еще не добавлена.",
                edit: "Ред.", delete: "Удал.",
                userLogin: "Вход", adminLogin: "Вход для админа", email: "Email", password: "Пароль", confirmPassword: "Подтвердите пароль", login: "Войти",
                loginError: "Неверный email или пароль.", wrongPassword: "Неверный пароль.", userNotFound: "Пользователь не найден.", passwordsDoNotMatch: "Пароли не совпадают.", userExists: "Этот email уже зарегистрирован.",
                apiError: "Ошибка подключения к серверу. Попробуйте снова."
            },
            'en': {
                navHome: "Home", navCategories: "Categories", navAbout: "About Us", navContact: "Contact", navAdminPanel: "Admin Panel", navLogin: "Login", navLogout: "Logout", navRegister: "Register",
                catPolitics: "Politics", catEconomy: "Economy", catSociety: "Society", catLaw: "Law", catWorld: "World", catSport: "Sport", catCulture: "Culture", catTech: "Technology", catSocial: "Social", catEvent: "Event", catInteresting: "Interesting",
                latestNews: "Latest News", noNews: "No news available at the moment. You can add news via the admin panel.",
                advertisements: "Advertisements", noAds: "No advertisements available.",
                contactInfo: "Contact Information", address: "Azerbaijan, Baku, Sabail district, Istiglaliyyat street 23", socialMedia: "Social Media",
                footerAbout: "An independent news portal presenting the latest legal, political, and economic news from Azerbaijan and the world.", usefulLinks: "Useful Links", followUs: "Follow Us",
                privacyPolicy: "Privacy Policy", noNewsInCategory: "There are no news in this category yet.",
                additionalPhotos: "Additional Photos", noAdditionalPhotos: "No additional photos.",
                loadMoreNews: "Show all news",
                adminPanel: "Admin Panel", newsManagement: "News Management", adsManagement: "Ads Management",
                addNewNews: "Add New News", newsTitle: "Title", newsContent: "Content", category: "Category", previewImage: "Preview Image", photos: "Additional Photos", videoURLs: "Video URLs (One per line)",
                addNews: "Add News", updateNews: "Update News", cancel: "Cancel",
                existingNews: "Existing News", noNewsAdded: "No news added yet.",
                addNewAd: "Add New Ad", adTitle: "Ad Title (internal)", adLink: "Link (URL)", adImage: "Ad Image", uploadClickOrDrag: "Click to upload or drag and drop",
                addAd: "Add Ad", updateAd: "Update Ad",
                existingAds: "Existing Ads", noAdsAdded: "No ads added yet.",
                edit: "Edit", delete: "Delete",
                userLogin: "Login", adminLogin: "Admin Login", email: "Email", password: "Password", confirmPassword: "Confirm Password", login: "Login",
                loginError: "Incorrect email or password.", wrongPassword: "Incorrect password.", userNotFound: "User not found.", passwordsDoNotMatch: "Passwords do not match.", userExists: "This email is already registered.",
                apiError: "Server connection error. Please try again."
            }
        };

        document.addEventListener('DOMContentLoaded', () => {
            
            const pageElements = document.querySelectorAll('[data-page]');
            const navLinks = document.querySelectorAll('[data-navlink]');
            const mobileMenu = document.getElementById('mobile-menu');
            const mobileMenuButton = document.getElementById('mobile-menu-button');
            const timeDateDisplay = document.getElementById('time-date-display');
            
            const langSwitcher = document.getElementById('lang-switcher');
            const currentYearSpan = document.getElementById('current-year');
            
            const loginModal = document.getElementById('login-modal');
            const closeModalButton = document.getElementById('close-modal-button');
            const loginNavButton = document.getElementById('login-nav-button');
            const loginNavButtonMobile = document.getElementById('login-nav-button-mobile');
            
            const adminNavLink = document.getElementById('admin-nav-link');
            const adminNavLinkMobile = document.getElementById('admin-nav-link-mobile');

            const loginTabs = document.querySelectorAll('#login-tabs button');
            const loginTabContents = document.querySelectorAll('.login-tab-content');
            
            const userLoginForm = document.getElementById('user-login-form');
            const userLoginErrorMessage = document.getElementById('user-login-error-message');
            const registrationForm = document.getElementById('registration-form');
            const regErrorMessage = document.getElementById('reg-error-message');
            const adminLoginForm = document.getElementById('admin-login-form');
            const adminLoginErrorMessage = document.getElementById('admin-login-error-message');
            
            const adminTabs = document.querySelectorAll('#admin-tabs button');
            const adminTabContents = document.querySelectorAll('#admin-news-tab, #admin-ads-tab');
            
            adminTabs.forEach(tab => {
                tab.addEventListener('click', (e) => {
                    const targetId = e.currentTarget.dataset.tabTarget.substring(1); 
                    showAdminTab(targetId);
                });
            });

            const newsForm = document.getElementById('news-form');
            const newsSubmitButton = document.getElementById('news-submit-button');
            const newsCancelEditButton = document.getElementById('news-cancel-edit-button');
            const newsIdInput = document.getElementById('news-id-input');
            const newsTitleInput = document.getElementById('news-title');
            const newsContentInput = document.getElementById('news-content');
            const newsCategoryInput = document.getElementById('news-category');
            
            const newsPreviewImageInput = document.getElementById('news-preview-image');
            const newsPreviewImageDisplay = document.getElementById('news-preview-image-display');
            const newsPhotosInput = document.getElementById('news-photos');
            
            const newsVideoUrlsInput = document.getElementById('news-video-urls');
            const adminNewsList = document.getElementById('admin-news-list');
            
            const adForm = document.getElementById('ad-form');
            const adSubmitButton = document.getElementById('ad-submit-button');
            const adCancelEditButton = document.getElementById('ad-cancel-edit-button');
            const adIdInput = document.getElementById('ad-id-input');
            const adTitleInput = document.getElementById('ad-title');
            const adLinkInput = document.getElementById('ad-link');
            const adImageInput = document.getElementById('ad-image');
            const adImagePlaceholder = document.getElementById('ad-image-placeholder');
            const adImagePreview = document.getElementById('ad-image-preview');
            const adminAdsList = document.getElementById('admin-ads-list');

            const imageViewerModal = document.getElementById('image-viewer-modal');
            const closeImageViewerButton = document.getElementById('close-image-viewer-button');
            const imageViewerImg = document.getElementById('image-viewer-img');

            // API ilə əlaqə üçün mərkəzi funksiya
            async function apiRequest(action, data = {}, method = 'POST') {
                const url = `index.php?action=${action}`;
                const options = {
                    method: method,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    }
                };
                
                if (method !== 'GET') {
                    options.body = JSON.stringify(data);
                }

                try {
                    const response = await fetch(url, options);
                    if (!response.ok) {
                        throw new Error(`Network response was not ok (status: ${response.status})`);
                    }
                    return await response.json();
                } catch (error) {
                    console.error('API Xətası:', action, error);
                    alert(textContent[currentLang].apiError);
                    return { success: false, error: 'network_error' };
                }
            }

            function readFileAsBase64(file) {
                return new Promise((resolve, reject) => {
                    const reader = new FileReader();
                    reader.onload = () => resolve(reader.result);
                    reader.onerror = reject;
                    reader.readAsDataURL(file);
                });
            }

            async function initializeApp() {
                try {
                    const response = await fetch('index.php?action=get_all_data');
                    if (!response.ok) throw new Error('Failed to load initial data');
                    
                    const data = await response.json();
                    
                    newsDB = data.news.map(n => ({
                        ...n,
                        date: new Date(n.date) 
                    }));
                    adsDB = data.ads;
                    
                    isAdminLoggedIn = data.isAdmin;
                    isUserLoggedIn = data.isUser;
                    loggedInUserEmail = data.userEmail || null;
                    
                    updateNavLoginState();
                    renderHomePageNews();
                    renderHomePageAds();
                    renderAdminNewsList();
                    renderAdminAdsList();
                    updateLanguage();
                    
                } catch (error) {
                    console.error('Proqram başladılarkən xəta:', error);
                    document.body.innerHTML = `<div style="padding: 20px; background-color: #f8d7da; color: #721c24;">Sayt yüklənərkən xəta baş verdi. Serverlə əlaqəni yoxlayın.</div>`;
                }
            }
            
            function updateTimeDate() {
                const now = new Date();
                const options = {
                    weekday: 'long', year: 'numeric', month: 'long', day: 'numeric',
                    hour: '2-digit', minute: '2-digit', second: '2-digit'
                };
                const langCode = currentLang === 'az' ? 'az-AZ' : (currentLang === 'ru' ? 'ru-RU' : 'en-US');
                timeDateDisplay.textContent = now.toLocaleDateString(langCode, options);
            }
            
            /* Valyuta funksiyası silindi
            async function updateCurrency() {
                const texts = textContent[currentLang];
                try {
                    const response = await fetch(`https://v6.exchangerate-api.com/v6/${EXCHANGERATE_API_KEY}/latest/AZN`);
                    if (!response.ok) throw new Error('API xətası');
                    const data = await response.json();
                    const rates = data.conversion_rates;
                    const usd = (1 / rates.USD).toFixed(2);
                    const eur = (1 / rates.EUR).toFixed(2);
                    const rub = (1 / rates.RUB).toFixed(3);
                    currencyDisplay.textContent = `USD: ${usd} | EUR: ${eur} | RUB: ${rub}`;
                } catch (error) {
                    console.error('Valyuta yenilənərkən xəta:', error);
                    currencyDisplay.textContent = texts.currencyError;
                    currencyDisplay.classList.add('text-red-500');
                }
            }
            */
 
            function updateLanguage() {
                const texts = textContent[currentLang];
                document.querySelectorAll('[data-lang-key]').forEach(el => {
                    const key = el.dataset.langKey;
                    if (texts[key]) {
                        el.textContent = texts[key];
                    }
                });
                updateNavLoginState(); 
                updateTimeDate(); 
            }

            function switchLanguage(e) {
                currentLang = e.target.value;
                localStorage.setItem('lang', currentLang);
                updateLanguage();
            }

            currentYearSpan.textContent = new Date().getFullYear();

            
            function showPage(pageId) {
                pageElements.forEach(page => {
                    page.classList.toggle('hidden', page.dataset.page !== pageId);
                });
                window.scrollTo(0, 0); 
                
                navLinks.forEach(link => {
                    link.classList.toggle('active', link.dataset.navlink === pageId);
                });
                mobileMenu.classList.add('hidden');
            }

            function handleNavigation(e) {
                e.preventDefault();
                const navlink = e.currentTarget.dataset.navlink;
                
                if (navlink === 'category') {
                    const category = e.currentTarget.dataset.category;
                    const catKey = 'cat' + category.charAt(0).toUpperCase() + category.slice(1).toLowerCase()
                                    .replace(/ə/g,'e').replace(/ı/g,'i').replace(/ü/g,'u').replace(/ö/g,'o').replace(/ş/g,'s').replace(/ç/g,'c').replace(/ğ/g,'g');
                    document.getElementById('category-title').textContent = textContent[currentLang][catKey] || category;
                    renderCategoryPage(category);
                    showPage('category');
                } else if (navlink === 'news-detail') {
                    const newsId = e.currentTarget.dataset.newsId;
                    renderNewsDetailPage(newsId);
                    showPage('news-detail');
                } else {
                    showPage(navlink);
                }
            }
            
            mobileMenuButton.addEventListener('click', () => {
                mobileMenu.classList.toggle('hidden');
            });

            function updateNavLoginState() {
                const texts = textContent[currentLang];
                let btnText = texts.navLogin;
                
                if (isAdminLoggedIn) {
                    btnText = texts.navLogout; 
                    adminNavLink.classList.remove('hidden'); 
                    adminNavLinkMobile.classList.remove('hidden');
                } else {
                    adminNavLink.classList.add('hidden'); 
                    adminNavLinkMobile.classList.add('hidden');
                }

                if (isUserLoggedIn) {
                    btnText = texts.navLogout; 
                }
                
                if (!isAdminLoggedIn && !isUserLoggedIn) {
                    btnText = texts.navLogin; 
                }

                loginNavButton.textContent = btnText;
                loginNavButtonMobile.textContent = btnText;
            }
            
            async function handleLoginNavClick(e) {
                e.preventDefault();
                if (isAdminLoggedIn || isUserLoggedIn) {
                    await handleLogout();
                } else {
                    showLoginModal();
                }
            }
            
            async function handleLogout() {
                await apiRequest('logout');
                isAdminLoggedIn = false;
                isUserLoggedIn = false;
                loggedInUserEmail = null;
                updateNavLoginState(); 
                showPage('home');
            }

            function showLoginModal() {
                loginModal.classList.remove('hidden');
                showLoginTab('user-login-tab');
            }

            function hideLoginModal() {
                loginModal.classList.add('hidden');
                userLoginErrorMessage.classList.add('hidden');
                adminLoginErrorMessage.classList.add('hidden');
                regErrorMessage.classList.add('hidden');
                userLoginForm.reset();
                adminLoginForm.reset();
                registrationForm.reset();
            }

            function showLoginTab(targetId) {
                loginTabContents.forEach(content => {
                    content.classList.toggle('hidden', content.id !== targetId);
                });
                loginTabs.forEach(tab => {
                    tab.classList.toggle('active', tab.dataset.tabTarget === `#${targetId}`);
                    tab.classList.toggle('border-transparent', tab.dataset.tabTarget !== `#${targetId}`);
                    tab.classList.toggle('hover:border-gray-300', tab.dataset.tabTarget !== `#${targetId}`);
                });
            }
            
            async function handleUserLogin(e) {
                e.preventDefault();
                const email = document.getElementById('user-email').value;
                const password = document.getElementById('user-password').value;
                
                const result = await apiRequest('login', { email, password });
                
                if (result.success) {
                    isUserLoggedIn = true;
                    loggedInUserEmail = email;
                    updateNavLoginState();
                    hideLoginModal();
                } else {
                    const errorKey = result.error || 'loginError';
                    userLoginErrorMessage.textContent = textContent[currentLang][errorKey];
                    userLoginErrorMessage.classList.remove('hidden');
                }
            }

            async function handleRegistration(e) {
                e.preventDefault();
                const email = document.getElementById('reg-email').value;
                const password = document.getElementById('reg-password').value;
                const confirmPassword = document.getElementById('reg-confirm-password').value;
                
                if (password !== confirmPassword) {
                    regErrorMessage.textContent = textContent[currentLang].passwordsDoNotMatch;
                    regErrorMessage.classList.remove('hidden');
                    return;
                }
                
                const result = await apiRequest('register', { email, password });
                
                if (result.success) {
                    isUserLoggedIn = true;
                    loggedInUserEmail = email;
                    updateNavLoginState();
                    hideLoginModal();
                } else {
                    const errorKey = result.error || 'apiError';
                    regErrorMessage.textContent = textContent[currentLang][errorKey];
                    regErrorMessage.classList.remove('hidden');
                }
            }

            async function handleAdminLogin(e) {
                e.preventDefault();
                const email = document.getElementById('admin-email').value;
                const password = document.getElementById('admin-password').value;
                
                const result = await apiRequest('admin_login', { email, password });
                
                if (result.success) {
                    isAdminLoggedIn = true;
                    updateNavLoginState();
                    hideLoginModal();
                    showPage('admin'); 
                    showAdminTab('admin-news-tab'); 
            }
            
            function renderCategoryPage(category) {
                const container = document.getElementById('category-news-container');
                const placeholder = document.getElementById('no-category-news-placeholder');
                container.innerHTML = ''; 

                const categoryNews = newsDB.filter(news => news.category === category);

                if (categoryNews.length === 0) {
                    placeholder.classList.remove('hidden');
                    container.appendChild(placeholder);
                    return;
                }
                
                placeholder.classList.add('hidden');
                
                const newsToShow = categoryNews.slice(0, 10);
                renderCategoryNewsCards(container, newsToShow);

                if (categoryNews.length > 10) {
                    const loadMoreButton = document.createElement('button');
                    loadMoreButton.id = 'load-more-category-news';
                    loadMoreButton.className = 'w-full bg-blue-600 text-white px-4 py-3 rounded-md hover:bg-blue-700 transition-colors mt-6';
                    loadMoreButton.setAttribute('data-lang-key', 'loadMoreNews');
                    loadMoreButton.textContent = textContent[currentLang].loadMoreNews;
                    
                    loadMoreButton.addEventListener('click', () => {
                        const remainingNews = categoryNews.slice(10);
                        renderCategoryNewsCards(container, remainingNews);
                        loadMoreButton.remove();
                    });
                    
                    container.appendChild(loadMoreButton);
                }
            }

            function renderCategoryNewsCards(container, newsList) {
                newsList.forEach(news => { 
                    const newsCard = document.createElement('a');
                    newsCard.href = '#';
                    newsCard.dataset.navlink = 'news-detail';
                    newsCard.dataset.newsId = news.id;
                    newsCard.className = 'flex items-start gap-4 bg-white p-4 rounded-lg shadow-md hover:shadow-lg transition-shadow';
                    
                    newsCard.innerHTML = `
                        ${news.preview_image ? `<img src="${news.preview_image}" class="w-48 h-32 object-cover rounded-md flex-shrink-0">` : '<div class="w-48 h-32 bg-gray-200 rounded-md flex items-center justify-center flex-shrink-0"><i class="fas fa-image text-4xl text-gray-400"></i></div>'}
                        <div class="flex-grow">
                            <span class="text-sm font-semibold text-blue-500">${news.category}</span>
                            <h3 class="text-xl font-bold mb-1">${news.title}</h3>
                            <p class="text-gray-600 text-sm hidden md:block">${news.content.substring(0, 150)}...</p>
                            <span class="text-xs text-gray-500">${new Date(news.date).toLocaleString()}</span>
                        </div>
                    `;
                    container.appendChild(newsCard);
                });
                
                container.querySelectorAll('[data-navlink="news-detail"]').forEach(link => {
                    link.addEventListener('click', handleNavigation);
                });
            }

            function renderNewsDetailPage(newsId) {
                const news = newsDB.find(n => n.id === newsId);

                const titleEl = document.getElementById('news-detail-title');
                const dateEl = document.getElementById('news-detail-date');
                const categoryEl = document.getElementById('news-detail-category');
                const previewImageEl = document.getElementById('news-detail-preview-image');
                const mediaEl = document.getElementById('news-detail-media');
                const contentEl = document.getElementById('news-detail-content');
                const additionalPhotosEl = document.getElementById('news-detail-additional-photos');

                if (!news) {
                    showPage('home');
                    return;
                }

                titleEl.textContent = news.title;
                dateEl.textContent = news.date.toLocaleString();
                categoryEl.textContent = news.category;
                contentEl.innerHTML = news.content.split('\n').map(p => `<p>${p}</p>`).join('');

                previewImageEl.innerHTML = '';
                if (news.preview_image) {
                    const img = document.createElement('img');
                    img.src = news.preview_image;
                    img.className = 'w-full max-h-[500px] object-cover rounded-lg shadow-lg';
                    img.alt = news.title;
                    previewImageEl.appendChild(img);
                }

                let videos = [];
                try {
                    videos = JSON.parse(news.videos);
                } catch(e) { videos = []; }

                mediaEl.innerHTML = '';
                if (videos && videos.length > 0) {
                    videos.forEach(url => {
                        let embedUrl = url;
                        if (url.includes('youtube.com/watch?v=')) {
                            embedUrl = url.replace('watch?v=', 'embed/');
                        }
                        
                        const videoWrapper = document.createElement('div');
                        videoWrapper.className = 'aspect-w-16 aspect-h-9'; 
                        videoWrapper.innerHTML = `
                            <iframe src="${embedUrl}" 
                                class="w-full h-full rounded-lg shadow-md"
                                style="aspect-ratio: 16/9;"
                                frameborder="0" 
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" 
                                allowfullscreen>
                            </iframe>
                        `;
                        mediaEl.appendChild(videoWrapper);
                    });
                }

                let photos = [];
                try {
                    photos = JSON.parse(news.photos);
                } catch(e) { photos = []; }

                additionalPhotosEl.innerHTML = '';
                if (photos && photos.length > 0) {
                    photos.forEach(photoSrc => {
                        const img = document.createElement('img');
                        img.src = photoSrc;
                        img.className = 'w-full h-48 object-cover rounded-lg shadow-md cursor-pointer hover:opacity-80 transition-opacity';
                        img.alt = "Əlavə foto";
                        
                        img.addEventListener('click', () => {
                            showImageViewer(photoSrc);
                        });
                        
                        additionalPhotosEl.appendChild(img);
                    });
                } else {
                    additionalPhotosEl.innerHTML = `<p class="text-gray-500 col-span-full" data-lang-key="noAdditionalPhotos">${textContent[currentLang].noAdditionalPhotos}</p>`;
                }
            }
            
            function renderHomePageNews() {
                const container = document.getElementById('latest-news-container');
                const placeholder = document.getElementById('no-news-placeholder');
                container.innerHTML = ''; 

                if (newsDB.length === 0) {
                    placeholder.classList.remove('hidden');
                    container.appendChild(placeholder);
                    return;
                }

                newsDB.slice(0, 10).forEach(news => {
                    const newsCard = document.createElement('div');
                    newsCard.className = 'bg-white rounded-lg shadow-md overflow-hidden flex flex-col';
                    
                    const newsLink = document.createElement('a');
                    newsLink.href = '#';
                    newsLink.dataset.navlink = 'news-detail';
                    newsLink.dataset.newsId = news.id;
                    
                    const imageWrapper = document.createElement('div');
                    imageWrapper.className = 'relative';
                    imageWrapper.innerHTML = news.preview_image 
                        ? `<img src="${news.preview_image}" class="w-full h-48 object-cover">` 
                        : '<div class="w-full h-48 bg-gray-200 flex items-center justify-center"><i class="fas fa-image text-4xl text-gray-400"></i></div>';
                    
                    const textWrapper = document.createElement('div');
                    textWrapper.className = 'p-4 flex flex-col flex-grow';
                    textWrapper.innerHTML = `
                        <span class="text-sm font-semibold text-blue-500 mb-1">${news.category}</span>
                        <h3 class="text-xl font-bold mb-2 flex-grow">${news.title}</h3>
                        <span class="text-xs text-gray-500">${news.date.toLocaleString()}</span>
                    `;
                    
                    newsLink.appendChild(imageWrapper);
                    newsLink.appendChild(textWrapper);
                    newsCard.appendChild(newsLink);
                    container.appendChild(newsCard);
                });
                
                container.querySelectorAll('[data-navlink="news-detail"]').forEach(link => {
                    link.addEventListener('click', handleNavigation);
                });
            }

            function renderHomePageAds() {
                const container = document.getElementById('ads-container');
                const placeholder = document.getElementById('no-ads-placeholder');
                container.innerHTML = '';
                
                if (adsDB.length === 0) {
                     placeholder.classList.remove('hidden');
                     container.appendChild(placeholder);
                    return;
                }
                
                adsDB.forEach(ad => {
                    const adCard = document.createElement('a');
                    adCard.href = ad.link;
                    adCard.target = '_blank';
                    adCard.className = 'block rounded-lg shadow-md overflow-hidden';
                    adCard.innerHTML = `<img src="${ad.image}" alt="${ad.title}" class="w-full h-40 object-cover rounded-lg">`;
                    container.appendChild(adCard);
                });
            }
            
            function renderAdminNewsList() {
                adminNewsList.innerHTML = '';
                
                if (newsDB.length === 0) {
                    adminNewsList.innerHTML = `<p id="admin-no-news" class="text-gray-500" data-lang-key="noNewsAdded">${textContent[currentLang].noNewsAdded}</p>`;
                    return;
                }
                
                newsDB.forEach(news => { 
                    const newsItem = document.createElement('div');
                    newsItem.className = 'flex justify-between items-center bg-white p-3 rounded-lg shadow';
                    newsItem.innerHTML = `
                        <div class="flex items-center gap-3 overflow-hidden">
                            <img src="${news.preview_image || 'https://placehold.co/64x40/e2e8f0/94a3b8?text=N/A'}" alt="${news.title}" class="w-16 h-10 object-cover rounded-md flex-shrink-0">
                            <span class="font-semibold truncate" title="${news.title}">${news.title}</span>
                        </div>
                        <div class="flex gap-2 flex-shrink-0">
                            <button data-id="${news.id}" class="edit-news-btn text-sm text-blue-500 hover:text-blue-700" data-lang-key="edit">${textContent[currentLang].edit}</button>
                            <button data-id="${news.id}" class="delete-news-btn text-sm text-red-500 hover:text-red-700" data-lang-key="delete">${textContent[currentLang].delete}</button>
                        </div>
                    `;
                    adminNewsList.appendChild(newsItem);
                });
                
                adminNewsList.querySelectorAll('.edit-news-btn').forEach(btn => {
                    btn.addEventListener('click', (e) => handleEditNews(e.currentTarget.dataset.id));
                });
                adminNewsList.querySelectorAll('.delete-news-btn').forEach(btn => {
                    btn.addEventListener('click', (e) => handleDeleteNews(e.currentTarget.dataset.id));
                });
            }

            async function handleNewsSubmit(e) {
                e.preventDefault();
                const editingId = newsIdInput.value;
                const videoUrls = newsVideoUrlsInput.value.split('\n').filter(url => url.trim() !== '');

                const previewImageFile = newsPreviewImageInput.files[0];
                const additionalPhotoFiles = Array.from(newsPhotosInput.files);

                const previewImageBase64 = previewImageFile ? await readFileAsBase64(previewImageFile) : null;
                const additionalPhotosBase64 = await Promise.all(additionalPhotoFiles.map(file => readFileAsBase64(file)));
                
                const newsData = {
                    id: editingId || null,
                    isEditing: !!editingId,
                    title: newsTitleInput.value,
                    content: newsContentInput.value,
                    category: newsCategoryInput.value,
                    videos: videoUrls,
                    date: new Date().toISOString() 
                };

                if (previewImageBase64) {
                    newsData.previewImage = previewImageBase64;
                }
                
                if (additionalPhotosBase64.length > 0) {
                    newsData.photos = additionalPhotosBase64;
                }

                if (editingId && !previewImageBase64) {
                    const oldNews = newsDB.find(n => n.id === editingId);
                    newsData.previewImage = oldNews.preview_image;
                }
                
                if (editingId && additionalPhotosBase64.length === 0) {
                    const oldNews = newsDB.find(n => n.id === editingId);
                    newsData.photos = JSON.parse(oldNews.photos || '[]');
                }

                const result = await apiRequest('handle_news', newsData);
                
                if (result.success) {
                    await initializeApp(); 
                    resetNewsForm();
                } else {
                    alert('Xəbər saxlanarkən xəta: ' + (result.error || 'Bilinməyən xəta'));
                }
            }

            function handleEditNews(id) {
                const news = newsDB.find(n => n.id == id);
                if (news) {
                    newsIdInput.value = news.id;
                    newsTitleInput.value = news.title;
                    newsContentInput.value = news.content;
                    newsCategoryInput.value = news.category;
                    
                    let videos = [];
                    try { videos = JSON.parse(news.videos); } catch(e) {}
                    newsVideoUrlsInput.value = videos.join('\n');
                    
                    newsSubmitButton.textContent = textContent[currentLang].updateNews;
                    newsCancelEditButton.classList.remove('hidden');
                    
                    newsPreviewImageInput.value = null;
                    newsPhotosInput.value = null; 
                    
                    if(news.preview_image) {
                        newsPreviewImageDisplay.src = news.preview_image;
                        newsPreviewImageDisplay.classList.remove('hidden');
                    }
                    
                    newsForm.scrollIntoView({ behavior: 'smooth' });
                }
            }

            async function handleDeleteNews(id) {
                if (confirm("Bu xəbəri silməyə əminsiniz?")) {
                    const result = await apiRequest('delete_news', { id });
                    if (result.success) {
                        await initializeApp(); 
                    } else {
                        alert('Xəbər silinərkən xəta: ' + (result.error || 'Bilinməyən xəta'));
                    }
                }
            }

            function resetNewsForm() {
                newsForm.reset();
                newsIdInput.value = '';
                newsSubmitButton.textContent = textContent[currentLang].addNews;
                newsCancelEditButton.classList.add('hidden');
                newsPreviewImageDisplay.classList.add('hidden');
                newsPreviewImageDisplay.src = '';
            }

            async function handleAdSubmit(e) {
                e.preventDefault();
                const editingId = adIdInput.value;
                const title = adTitleInput.value;
                const link = adLinkInput.value;
                const imageFile = adImageInput.files[0];
                
                const adData = {
                    id: editingId || null,
                    isEditing: !!editingId,
                    title: title,
                    link: link,
                };

                const imageBase64 = imageFile ? await readFileAsBase64(imageFile) : null;
                
                if (imageBase64) {
                    adData.image = imageBase64;
                } else if (editingId) {
                    const oldAd = adsDB.find(a => a.id === editingId);
                    adData.image = oldAd.image; 
                } else {
                    alert("Zəhmət olmasa, reklam üçün şəkil seçin.");
                    return;
                }

                const result = await apiRequest('handle_ad', adData);
                
                if (result.success) {
                    await initializeApp(); 
                    resetAdForm();
                } else {
                    alert('Reklam saxlanarkən xəta: ' + (result.error || 'Bilinməyən xəta'));
                }
            }

            function handleEditAd(id) {
                const ad = adsDB.find(a => a.id == id);
                if (ad) {
                    adIdInput.value = ad.id;
                    adTitleInput.value = ad.title;
                    adLinkInput.value = ad.link;
                    adImageInput.value = null;
                    
                    adImagePreview.src = ad.image;
                    adImagePreview.classList.remove('hidden');
                    adImagePlaceholder.classList.add('hidden');
                    
                    adSubmitButton.textContent = textContent[currentLang].updateAd;
                    adCancelEditButton.classList.remove('hidden');
                    
                    adForm.scrollIntoView({ behavior: 'smooth' });
                }
            }

            async function handleDeleteAd(id) {
                if (confirm("Bu reklamı silməyə əminsiniz?")) {
                    const result = await apiRequest('delete_ad', { id });
                    if (result.success) {
                        await initializeApp(); 
                    } else {
                        alert('Reklam silinərkən xəta: ' + (result.error || 'Bilinməyən xəta'));
                    }
                }
            }

            function resetAdForm() {
                adForm.reset();
                adIdInput.value = '';
                adSubmitButton.textContent = textContent[currentLang].addAd;
                adCancelEditButton.classList.add('hidden');
                
                adImagePreview.src = '';
                adImagePreview.classList.add('hidden');
                adImagePlaceholder.classList.remove('hidden');
            }

            function renderAdminAdsList() {
                adminAdsList.innerHTML = '';
                
                if (adsDB.length === 0) {
                    adminAdsList.innerHTML = `<p id="admin-no-ads" class="text-gray-500" data-lang-key="noAdsAdded">${textContent[currentLang].noAdsAdded}</p>`;
                    return;
                }
                
                adsDB.forEach(ad => { 
                    const adItem = document.createElement('div');
                    adItem.className = 'flex justify-between items-center bg-white p-3 rounded-lg shadow';
                    adItem.innerHTML = `
                        <div class="flex items-center gap-3">
                            <img src="${ad.image}" alt="${ad.title}" class="w-16 h-10 object-cover rounded-md">
                            <span class="font-semibold">${ad.title}</span>
                        </div>
                        <div class="flex gap-2">
                            <button data-id="${ad.id}" class="edit-ad-btn text-sm text-blue-500 hover:text-blue-700" data-lang-key="edit">${textContent[currentLang].edit}</button>
                            <button data-id="${ad.id}" class="delete-ad-btn text-sm text-red-500 hover:text-red-700" data-lang-key="delete">${textContent[currentLang].delete}</button>
                        </div>
                    `;
                    adminAdsList.appendChild(adItem);
                });
                
                adminAdsList.querySelectorAll('.edit-ad-btn').forEach(btn => {
                    btn.addEventListener('click', (e) => handleEditAd(e.currentTarget.dataset.id));
                });
                adminAdsList.querySelectorAll('.delete-ad-btn').forEach(btn => {
                    btn.addEventListener('click', (e) => handleDeleteAd(e.currentTarget.dataset.id));
                });
            }

            function showImageViewer(src) {
                imageViewerImg.src = src;
                imageViewerModal.classList.remove('hidden');
            }

            function hideImageViewer() {
                imageViewerModal.classList.add('hidden');
                imageViewerImg.src = ''; 
            }

            closeImageViewerButton.addEventListener('click', hideImageViewer);
            imageViewerModal.addEventListener('click', (e) => {
                if (e.target === imageViewerModal) {
                    hideImageViewer();
                }
            });

            langSwitcher.addEventListener('change', switchLanguage);
            navLinks.forEach(link => {
                link.addEventListener('click', handleNavigation);
            });
            
            closeModalButton.addEventListener('click', hideLoginModal);
            loginNavButton.addEventListener('click', handleLoginNavClick);
            loginNavButtonMobile.addEventListener('click', handleLoginNavClick);

            loginTabs.forEach(tab => {
                tab.addEventListener('click', (e) => {
                    const targetId = e.currentTarget.dataset.tabTarget.substring(1); 
                    showLoginTab(targetId);
                });
            });
            
            userLoginForm.addEventListener('submit', handleUserLogin);
            registrationForm.addEventListener('submit', handleRegistration);
            adminLoginForm.addEventListener('submit', handleAdminLogin);

            newsForm.addEventListener('submit', handleNewsSubmit);
            newsCancelEditButton.addEventListener('click', resetNewsForm);
            adForm.addEventListener('submit', handleAdSubmit);
            adCancelEditButton.addEventListener('click', resetAdForm);
 
            adImageInput.addEventListener('change', (e) => {
                const file = e.target.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = (event) => {
                        adImagePreview.src = event.target.result;
                        adImagePreview.classList.remove('hidden');
                        adImagePlaceholder.classList.add('hidden');
                    };
                    reader.readAsDataURL(file);
                }
            });
            
            newsPreviewImageInput.addEventListener('change', (e) => {
                const file = e.target.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = (event) => {
                        newsPreviewImageDisplay.src = event.target.result;
                        newsPreviewImageDisplay.classList.remove('hidden');
                    };
                    reader.readAsDataURL(file);
                }
            });

            currentLang = localStorage.getItem('lang') || 'az';
            langSwitcher.value = currentLang;
 
            updateTimeDate();
            // updateCurrency(); // Silindi
            initializeApp(); 
            hideLoginModal(); 
            showPage('home'); 
            
            setInterval(updateTimeDate, 1000); 
        });

    </script>

</body>
</html>