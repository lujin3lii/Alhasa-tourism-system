<?php
session_start();
require_once 'db.php';

/* Check Business Owner Login */
if (empty($_SESSION['business_owner_id'])) {
    header("Location: business-owner-login.php");
    exit;
}

$ownerID = (int) $_SESSION['business_owner_id'];
$ownerName = $_SESSION['business_owner_name'] ?? 'My Account';

$businessFound = false;
$loadError = '';

$business = [
    'Name' => '',
    'Place_Type' => '',
    'Business_Size' => '',
    'Location' => '',
    'Description' => ''
];

/* Fetch Current Business Owner's Business */
try {

    $stmt = $conn->prepare("
        SELECT Name, Place_Type, Business_Size, Location, Description
        FROM places
        WHERE Business_Owner_ID = ?
        LIMIT 1
    ");

    if (!$stmt) {
        throw new RuntimeException('Unable to prepare business query.');
    }

    $stmt->bind_param("i", $ownerID);
    $stmt->execute();

    $stmt->bind_result(
        $name,
        $type,
        $size,
        $location,
        $description
    );

    if ($stmt->fetch()) {

        $businessFound = true;

        $business = [
            'Name' => $name ?? '',
            'Place_Type' => $type ?? '',
            'Business_Size' => $size ?? '',
            'Location' => $location ?? '',
            'Description' => $description ?? ''
        ];
    }

    $stmt->close();

} catch (Throwable $e) {

    error_log('My Business page error: ' . $e->getMessage());

    $loadError = 'Unable to load your business information. Please try again.';
}

/* Escape Output */
function displayBusinessValue($value, $emptyText) {

    if (trim((string) $value) === '') {

        return '<span class="empty-value">' .
            htmlspecialchars($emptyText, ENT_QUOTES, 'UTF-8') .
            '</span>';
    }

    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Business | Al-Ahsa Vision Hub</title>

    <link rel="stylesheet" href="css/style.css">

    <style>
        .business-page {
            min-height: 100vh;
            padding: 120px 24px 50px;
            color: #263b32;
            background: linear-gradient(135deg, #ffffff, #f5f8f4, #eaf2eb);
            font-family: inherit;
        }

        .business-page * {
            box-sizing: border-box;
        }

        .business-container {
            width: 100%;
            max-width: 1100px;
            margin: 0 auto;
        }

        .business-heading {
            margin-bottom: 28px;
        }

        .business-label {
            display: inline-block;
            margin-bottom: 12px;
            padding: 7px 13px;
            border-radius: 20px;
            background: #e3f0e6;
            color: #075b45;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.5px;
        }

        .business-heading h1 {
            margin: 0 0 10px;
            color: #075b45;
            font-size: 30px;
            line-height: 1.4;
        }

        .business-heading p {
            margin: 0;
            color: #68796e;
            font-size: 15px;
            line-height: 1.8;
        }

        .business-back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #075b45;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
        }

        .business-back-link:hover {
            color: #08775a;
            text-decoration: underline;
        }

        .business-card {
            overflow: hidden;
            margin-bottom: 25px;
            border: 1px solid #dfe8e1;
            border-radius: 20px;
            background: #ffffff;
            box-shadow: 0 16px 42px rgba(32, 72, 51, 0.08);
        }

        .business-card-header {
            display: flex;
            align-items: center;
            gap: 18px;
            padding: 28px;
            background: linear-gradient(135deg, #eaf3ec, #f7faf7);
            border-bottom: 1px solid #dfe8e1;
        }

        .business-icon {
            display: flex;
            flex-shrink: 0;
            align-items: center;
            justify-content: center;
            width: 70px;
            height: 70px;
            border-radius: 18px;
            background: #ffffff;
            color: #075b45;
            font-size: 30px;
        }

        .business-title h2 {
            margin: 0 0 7px;
            color: #075b45;
            font-size: 23px;
        }

        .business-title p {
            margin: 0;
            color: #68796e;
            font-size: 14px;
            line-height: 1.7;
        }

        .business-card-body {
            padding: 28px;
        }

        .details-heading {
            margin: 0 0 20px;
            color: #263b32;
            font-size: 19px;
        }

        .business-details-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .detail-item {
            min-width: 0;
            padding: 18px;
            border: 1px solid #e1e9e2;
            border-radius: 13px;
            background: #fbfdfb;
        }

        .detail-item.full-width {
            grid-column: 1 / -1;
        }

        .detail-item .detail-label {
            display: block;
            margin-bottom: 9px;
            color: #68796e;
            font-size: 13px;
            font-weight: 600;
        }

        .detail-item .detail-value {
            display: block;
            overflow-wrap: anywhere;
            color: #263b32;
            font-size: 15px;
            line-height: 1.8;
        }

        .empty-value {
            color: #89978c !important;
            font-style: italic;
        }

        .business-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 26px;
        }

        .business-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 47px;
            padding: 12px 20px;
            border: 1px solid #075b45;
            border-radius: 10px;
            background: linear-gradient(135deg, #075b45, #08775a);
            color: #ffffff;
            font-family: inherit;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            transition: 0.2s;
        }

        .business-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(7, 91, 69, 0.17);
        }

        .business-button.secondary {
            border-color: #d7e1d9;
            background: #ffffff;
            color: #075b45;
        }

        .business-button.secondary:hover {
            background: #f1f7f2;
        }

        .business-note {
            display: flex;
            align-items: flex-start;
            gap: 13px;
            margin-top: 25px;
            padding: 20px;
            border: 1px solid #dfe8e1;
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.85);
        }

        .business-note-icon {
            color: #08775a;
            font-size: 21px;
        }

        .business-note h3 {
            margin: 0 0 7px;
            color: #075b45;
            font-size: 15px;
        }

        .business-note p {
            margin: 0;
            color: #68796e;
            font-size: 13px;
            line-height: 1.8;
        }

        .account-message {
            margin-bottom: 20px;
            padding: 14px 18px;
            border-radius: 10px;
            font-size: 14px;
            line-height: 1.7;
        }

        .account-message.error {
            color: #9b2525;
            background: #fff0f0;
            border: 1px solid #edc4c4;
        }

        @media (max-width: 600px) {

            .business-page {
                padding: 105px 15px 35px;
            }

            .business-heading h1 {
                font-size: 26px;
            }

            .business-card-header {
                padding: 22px 18px;
            }

            .business-icon {
                width: 56px;
                height: 56px;
                font-size: 25px;
            }

            .business-title h2 {
                font-size: 19px;
            }

            .business-card-body {
                padding: 20px 16px;
            }

            .business-details-grid {
                grid-template-columns: 1fr;
                gap: 13px;
            }

            .detail-item.full-width {
                grid-column: auto;
            }

            .business-actions {
                flex-direction: column;
            }

            .business-button {
                width: 100%;
            }
        }
    </style>
</head>

<body>

    <!-- Menu Button -->
    <button class="menu-button"
            onclick="toggleMenu()"
            aria-label="Open menu">
        ☰
    </button>

    <!-- Sidebar Background -->
    <div class="sidebar-backdrop" onclick="toggleMenu()"></div>

    <!-- Business Owner Sidebar -->
    <nav class="sidebar" id="sidebar">

        <div class="sidebar-brand">

            <a href="business-owner-index.php">
                <img src="images/logo.png"
                     alt="Al-Ahsa Vision Hub"
                     class="sidebar-logo">
            </a>

            <h2>Al-Ahsa <span>Vision Hub</span></h2>

            <p>Business Owner Portal</p>

        </div>

        <div class="sidebar-links">

            <a href="business-owner-index.php">
                <span>⌂</span> Home
            </a>

            <a href="business-owner-dashboard.php">
                <span>⌂</span> Dashboard
            </a>

            <a href="business-owner-my-business.php">
                <span>▣</span> My Business
            </a>

            <a href="business-owner-edit.php">
                <span>✎</span> Edit Business Information
            </a>

            <a href="business-owner-photos.php">
                <span>▧</span> Manage Photos
            </a>

            <a href="business-owner-account.php">
                <span>♙</span> My Account
            </a>

            <a href="index.php">
                <span>⌂</span> Back to Home
            </a>

        </div>

        <div class="sidebar-decoration">
            <span>🌴</span>
            <p>THE HEART OF AL-AHSA</p>
        </div>

    </nav>

    <!-- Top Bar -->
    <header class="home-topbar">

        <div class="home-location">
            <span class="location-dot"></span>
            DISCOVER AL-AHSA, SAUDI ARABIA
        </div>

        <div class="home-account-links">

            <a href="business-owner-account.php"
               class="home-signup"
               id="account-button">
                <?php echo htmlspecialchars($ownerName, ENT_QUOTES, 'UTF-8'); ?>
            </a>

            <a href="business-owner-index.php" class="home-small-logo">
                <img src="images/logo.png" alt="Logo">
            </a>

        </div>

    </header>

    <!-- Main Content -->
    <main class="business-page">

        <div class="business-container">

            <a href="business-owner-dashboard.php"
               class="business-back-link">
                &larr; Back to Dashboard
            </a>

            <!-- Page Heading -->
            <header class="business-heading">

                <span class="business-label">
                    BUSINESS OWNER PORTAL
                </span>

                <h1>My Business</h1>

                <p>
                    View your business information and review
                    the details associated with your business.
                </p>

            </header>

            <!-- Business Information Card -->
            <section class="business-card">

                <div class="business-card-header">

                    <div class="business-icon" aria-hidden="true">
                        ▣
                    </div>

                    <div class="business-title">

                        <h2>Business Information</h2>

                        <p>
                            Your business details in
                            Al-Ahsa Vision Hub.
                        </p>

                    </div>

                </div>

                <div class="business-card-body">

                    <?php if ($loadError !== ''): ?>

                        <div class="account-message error">
                            <?php echo htmlspecialchars(
                                $loadError,
                                ENT_QUOTES,
                                'UTF-8'
                            ); ?>
                        </div>

                    <?php elseif ($businessFound): ?>

                        <h3 class="details-heading">
                            Business Details
                        </h3>

                        <div class="business-details-grid">

                            <div class="detail-item">

                                <span class="detail-label">
                                    Business Name
                                </span>

                                <span class="detail-value">
                                    <?php echo displayBusinessValue(
                                        $business['Name'],
                                        'Not provided'
                                    ); ?>
                                </span>

                            </div>

                            <div class="detail-item">

                                <span class="detail-label">
                                    Business Type
                                </span>

                                <span class="detail-value">
                                    <?php echo displayBusinessValue(
                                        $business['Place_Type'],
                                        'Not provided'
                                    ); ?>
                                </span>

                            </div>

                            <div class="detail-item">

                                <span class="detail-label">
                                    Business Size
                                </span>

                                <span class="detail-value">
                                    <?php echo displayBusinessValue(
                                        $business['Business_Size'],
                                        'Not provided'
                                    ); ?>
                                </span>

                            </div>

                            <div class="detail-item">

                                <span class="detail-label">
                                    Business Location
                                </span>

                                <span class="detail-value">
                                    <?php echo displayBusinessValue(
                                        $business['Location'],
                                        'Not provided'
                                    ); ?>
                                </span>

                            </div>

                            <div class="detail-item full-width">

                                <span class="detail-label">
                                    Business Description
                                </span>

                                <span class="detail-value">
                                    <?php echo displayBusinessValue(
                                        $business['Description'],
                                        'No description has been added yet.'
                                    ); ?>
                                </span>

                            </div>

                        </div>

                        <!-- Action Buttons -->
                        <div class="business-actions">

                            <a href="business-owner-edit.php"
                               class="business-button">
                                ✎ Edit Business Information
                            </a>

                            <a href="business-owner-photos.php"
                               class="business-button secondary">
                                ▧ Manage Photos
                            </a>

                        </div>

                    <?php else: ?>

                        <h3 class="details-heading">
                            No Business Found
                        </h3>

                        <p style="color: #68796e; font-size: 14px; line-height: 1.8;">
                            No business information is currently associated
                            with your account. Please contact the administrator
                            if you believe this is a mistake.
                        </p>

                    <?php endif; ?>

                </div>

            </section>

            <!-- Helpful Note -->
            <section class="business-note">

                <div class="business-note-icon"
                     aria-hidden="true">
                    ⓘ
                </div>

                <div>

                    <h3>Keep Your Information Updated</h3>

                    <p>
                        Make sure your business name, location,
                        and description are accurate so visitors
                        can learn more about your business.
                    </p>

                </div>

            </section>

        </div>

    </main>

    <!-- Al-Ahsa Vision Hub Footer -->
    <footer class="site-footer">

        <div class="site-footer-main">

            <div class="site-footer-brand">
                <h3>Al-Ahsa Vision Hub</h3>
                <p>Discover the beauty, heritage, and experiences of Al-Ahsa.</p>
            </div>

            <div class="site-footer-links">
                <h4>Explore Al-Ahsa</h4>
                <p>Discover places, restaurants, cafés, and seasonal events.</p>
            </div>

            <div class="site-footer-contact">
                <h4>Our Vision</h4>
                <p>Making your journey through Al-Ahsa memorable.</p>
            </div>

            <div class="site-footer-contact">

                <h4>Contact Us</h4>

                <p>05123546798</p>

                <p>
                    <a href="https://www.instagram.com/"
                       target="_blank"
                       rel="noopener noreferrer">
                        ◎ Instagram
                    </a>
                </p>

                <p>
                    <a href="https://x.com/"
                       target="_blank"
                       rel="noopener noreferrer">
                        𝕏 X (Twitter)
                    </a>
                </p>

            </div>

        </div>

        <div class="site-footer-bottom">

            <p>©️ 2026 Al-Ahsa Vision Hub. All rights reserved.</p>

            <p>Explore Al-Ahsa, experience its beauty.</p>

        </div>

    </footer>

    <!-- AI Assistant Button -->
    <button
        class="chat-button"
        onclick="openAI()"
        aria-label="Open AI Assistant"
        title="AI Assistant">
    </button>

    <!-- Main JavaScript -->
    <script src="script.js?v=2"></script>

</body>
</html>