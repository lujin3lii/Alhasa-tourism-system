<?php
session_start();
require_once 'db.php';

$ownerID = (int) ($_SESSION['business_owner_id'] ?? 0);
$ownerName = $_SESSION['business_owner_name'] ?? 'My Account';

$errorMessage = '';
$successMessage = '';

if ($ownerID <= 0) {
    header("Location: business-owner-login.php");
    exit;
}

$business = [
    'Place_ID' => 0,
    'Name' => '',
    'Place_Type' => '',
    'Business_Size' => '',
    'Location' => '',
    'Phone' => '',
    'Opening_Hours' => '',
    'Description' => '',
    'Short_Description' => ''
];

// Get business information and phone from the correct tables
$stmt = $conn->prepare("
    SELECT p.Place_ID, p.Name, p.Place_Type, p.Business_Size,
           p.Location, bo.Phone, p.Opening_Hours, p.Description,
           p.Short_Description
    FROM places p
    INNER JOIN business_owners bo
        ON p.Business_Owner_ID = bo.Business_Owner_ID
    WHERE p.Business_Owner_ID = ?
    ORDER BY p.Place_ID ASC
    LIMIT 1
");

if (!$stmt) {
    error_log("Business Fetch Error: " . $conn->error);
    $errorMessage = 'Unable to load your business information.';
} else {
    $stmt->bind_param("i", $ownerID);

    if (!$stmt->execute()) {
        error_log("Business Fetch Error: " . $stmt->error);
        $errorMessage = 'Unable to load your business information.';
    } else {
        $stmt->bind_result(
            $placeID,
            $name,
            $type,
            $size,
            $location,
            $phone,
            $hours,
            $description,
            $shortDescription
        );

        if ($stmt->fetch()) {
            $business = [
                'Place_ID' => (int) $placeID,
                'Name' => $name ?? '',
                'Place_Type' => $type ?? '',
                'Business_Size' => $size ?? '',
                'Location' => $location ?? '',
                'Phone' => $phone ?? '',
                'Opening_Hours' => $hours ?? '',
                'Description' => $description ?? '',
                'Short_Description' => $shortDescription ?? ''
            ];
        } else {
            $errorMessage = 'No business information was found for this account.';
        }
    }

    $stmt->close();
}

// Allowed business types
$allowedTypes = [
    'entertainment',
    'restaurants',
    'cafes',
    'markets',
    'hotels'
];

// Save changes
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $business['Place_ID'] > 0) {

    $businessName = trim($_POST['business-name'] ?? '');
    $businessType = trim($_POST['business-type'] ?? '');
    $businessSize = trim($_POST['business-size'] ?? '');
    $businessLocation = trim($_POST['business-location'] ?? '');
    $businessPhone = trim($_POST['business-phone'] ?? '');
    $businessHours = trim($_POST['business-hours'] ?? '');
    $businessDescription = trim($_POST['business-description'] ?? '');
    $businessShortDescription = trim($_POST['short-description'] ?? '');

    if (
        $businessName === '' ||
        $businessType === '' ||
        $businessSize === '' ||
        $businessLocation === '' ||
        $businessPhone === ''
    ) {
        $errorMessage = 'Please fill in all required fields.';

    } elseif (!in_array($businessType, $allowedTypes, true)) {
        $errorMessage = 'Please select a valid business type.';

    } else {

        $transactionStarted = false;

        try {

            if (!$conn->begin_transaction()) {
                throw new Exception('Could not start transaction.');
            }

            $transactionStarted = true;

            // Update business information in places
            // Phone is intentionally not updated in this table
            $placeStmt = $conn->prepare("
                UPDATE places
                SET Name = ?,
                    Place_Type = ?,
                    Business_Size = ?,
                    Location = ?,
                    Opening_Hours = ?,
                    Description = ?,
                    Short_Description = ?
                WHERE Place_ID = ?
                  AND Business_Owner_ID = ?
            ");

            if (!$placeStmt) {
                throw new Exception($conn->error);
            }

            $placeStmt->bind_param(
                "sssssssii",
                $businessName,
                $businessType,
                $businessSize,
                $businessLocation,
                $businessHours,
                $businessDescription,
                $businessShortDescription,
                $business['Place_ID'],
                $ownerID
            );

            if (!$placeStmt->execute()) {
                throw new Exception($placeStmt->error);
            }

            if ($placeStmt->affected_rows === 0) {

                $verifyStmt = $conn->prepare("
                    SELECT Place_ID
                    FROM places
                    WHERE Place_ID = ?
                      AND Business_Owner_ID = ?
                    LIMIT 1
                ");

                if (!$verifyStmt) {
                    throw new Exception($conn->error);
                }

                $verifyStmt->bind_param(
                    "ii",
                    $business['Place_ID'],
                    $ownerID
                );

                if (!$verifyStmt->execute()) {
                    throw new Exception($verifyStmt->error);
                }

                $verifyStmt->store_result();
                $businessExists = ($verifyStmt->num_rows > 0);
                $verifyStmt->close();

                if (!$businessExists) {
                    throw new Exception('Business record was not found.');
                }
            }

            $placeStmt->close();

            // Update phone number in business_owners only
            $ownerStmt = $conn->prepare("
                UPDATE business_owners
                SET Phone = ?
                WHERE Business_Owner_ID = ?
            ");

            if (!$ownerStmt) {
                throw new Exception($conn->error);
            }

            $ownerStmt->bind_param(
                "si",
                $businessPhone,
                $ownerID
            );

            if (!$ownerStmt->execute()) {
                throw new Exception($ownerStmt->error);
            }

            $ownerStmt->close();

            if (!$conn->commit()) {
                throw new Exception('Could not save changes.');
            }

            $transactionStarted = false;

            $_SESSION['business_owner_phone'] = $businessPhone;

            $successMessage = 'Your business information has been updated successfully.';

            $business['Name'] = $businessName;
            $business['Place_Type'] = $businessType;
            $business['Business_Size'] = $businessSize;
            $business['Location'] = $businessLocation;
            $business['Phone'] = $businessPhone;
            $business['Opening_Hours'] = $businessHours;
            $business['Description'] = $businessDescription;
            $business['Short_Description'] = $businessShortDescription;

        } catch (Throwable $e) {

            if ($transactionStarted) {
                $conn->rollback();
            }

            error_log("Business Update Error: " . $e->getMessage());

            $errorMessage = 'Unable to save changes. Please try again.';
        }
    }
}

// Keep submitted values visible if validation or saving fails
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $errorMessage !== '') {
    $business['Name'] = $_POST['business-name'] ?? $business['Name'];
    $business['Place_Type'] = $_POST['business-type'] ?? $business['Place_Type'];
    $business['Business_Size'] = $_POST['business-size'] ?? $business['Business_Size'];
    $business['Location'] = $_POST['business-location'] ?? $business['Location'];
    $business['Phone'] = $_POST['business-phone'] ?? $business['Phone'];
    $business['Opening_Hours'] = $_POST['business-hours'] ?? $business['Opening_Hours'];
    $business['Description'] = $_POST['business-description'] ?? $business['Description'];
    $business['Short_Description'] = $_POST['short-description'] ?? $business['Short_Description'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Business Information | Al-Ahsa Vision Hub</title>
    <link rel="stylesheet" href="css/style.css">

    <style>
        .business-page {
            min-height: 100vh;
            padding: 120px 24px 50px;
            color: #263b32;
            background: linear-gradient(135deg, #ffffff, #f5f8f4, #eaf2eb);
            font-family: inherit;
        }
        .business-page * { box-sizing: border-box; }
        .business-container { width: 100%; max-width: 1100px; margin: 0 auto; }
        .business-heading { margin-bottom: 28px; }
        .business-label {
            display: inline-block; margin-bottom: 12px; padding: 7px 13px;
            border-radius: 20px; background: #e3f0e6; color: #075b45;
            font-size: 12px; font-weight: 700; letter-spacing: .5px;
        }
        .business-heading h1 { margin: 0 0 10px; color: #075b45; font-size: 30px; line-height: 1.4; }
        .business-heading p { margin: 0; color: #68796e; font-size: 15px; line-height: 1.8; }
        .business-back-link { display: inline-block; margin-bottom: 20px; color: #075b45; font-size: 14px; font-weight: 600; text-decoration: none; }
        .business-back-link:hover { color: #08775a; text-decoration: underline; }
        .business-card { overflow: hidden; margin-bottom: 25px; border: 1px solid #dfe8e1; border-radius: 20px; background: #fff; box-shadow: 0 16px 42px rgba(32,72,51,.08); }
        .business-card-header { display: flex; align-items: center; gap: 18px; padding: 28px; background: linear-gradient(135deg,#eaf3ec,#f7faf7); border-bottom: 1px solid #dfe8e1; }
        .business-icon { display: flex; flex-shrink: 0; align-items: center; justify-content: center; width: 70px; height: 70px; border-radius: 18px; background: #fff; color: #075b45; font-size: 30px; }
        .business-title h2 { margin: 0 0 7px; color: #075b45; font-size: 23px; }
        .business-title p { margin: 0; color: #68796e; font-size: 14px; line-height: 1.7; }
        .business-card-body { padding: 28px; }
        .details-heading { margin: 0 0 20px; color: #263b32; font-size: 19px; }
        .business-form-grid { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 18px; }
        .business-field { display: flex; flex-direction: column; gap: 8px; min-width: 0; }
        .business-field.full-width { grid-column: 1 / -1; }
        .business-field label { color: #68796e; font-size: 13px; font-weight: 600; }
        .business-field input,.business-field select,.business-field textarea {
            width: 100%; min-height: 46px; padding: 12px 14px; border: 1px solid #dfe8e1;
            border-radius: 10px; background: #fbfdfb; color: #263b32; font: inherit; font-size: 14px;
        }
        .business-field textarea { min-height: 120px; resize: vertical; }
        .business-field input:focus,.business-field select:focus,.business-field textarea:focus { outline: 2px solid #b9d9c2; border-color: #08775a; }
        .business-actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 26px; }
        .business-button { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 47px; padding: 12px 20px; border: 1px solid #075b45; border-radius: 10px; background: linear-gradient(135deg,#075b45,#08775a); color: #fff; font-family: inherit; font-size: 14px; font-weight: 700; text-decoration: none; transition: .2s; cursor: pointer; }
        .business-button:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(7,91,69,.17); }
        .business-button.secondary { border-color: #d7e1d9; background: #fff; color: #075b45; }
        .business-button.secondary:hover { background: #f1f7f2; }
        .business-note { display: flex; align-items: flex-start; gap: 13px; margin-top: 25px; padding: 20px; border: 1px solid #dfe8e1; border-radius: 14px; background: rgba(255,255,255,.85); }
        .business-note-icon { color: #08775a; font-size: 21px; }
        .business-note h3 { margin: 0 0 7px; color: #075b45; font-size: 15px; }
        .business-note p { margin: 0; color: #68796e; font-size: 13px; line-height: 1.8; }
        .photo-upload-box { padding: 25px; border: 1px dashed #b9cdbd; border-radius: 14px; background: #fbfdfb; }
        .photo-upload-box p { color: #68796e; font-size: 14px; line-height: 1.8; }
        .photo-preview-grid { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 15px; }
        .photo-preview { min-height: 130px; display: flex; align-items: center; justify-content: center; padding: 15px; border: 1px solid #e1e9e2; border-radius: 13px; background: #fbfdfb; color: #68796e; text-align: center; overflow-wrap: anywhere; }
        .photo-preview img { display: block; max-width: 100%; max-height: 200px; margin: 0 auto 8px; border-radius: 9px; }
        @media (max-width:600px) {
            .business-page { padding: 120px 15px 35px; }
            .business-heading h1 { font-size: 26px; }
            .business-card-header { padding: 22px 18px; }
            .business-icon { width: 56px; height: 56px; font-size: 25px; }
            .business-title h2 { font-size: 19px; }
            .business-card-body { padding: 20px 16px; }
            .business-form-grid,.photo-preview-grid { grid-template-columns: 1fr; gap: 13px; }
            .business-field.full-width { grid-column: auto; }
            .business-actions { flex-direction: column; }
            .business-button { width: 100%; }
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
            <a href="business-owner-index.php"><span>⌂</span> Home</a>
            <a href="business-owner-dashboard.php"><span>⌂</span> Dashboard</a>
            <a href="business-owner-my-business.php"><span>▣</span> My Business</a>
            <a href="business-owner-edit.php"><span>✎</span> Edit Business Information</a>
            <a href="business-owner-photos.php"><span>▧</span> Manage Photos</a>
            <a href="business-owner-account.php"><span>♙</span> My Account</a>
            <a href="index.php"><span>⌂</span> Back to Home</a>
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
            <a href="business-owner-account.php" class="home-signup" id="account-button">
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
            <header class="business-heading">
                <span class="business-label">BUSINESS OWNER PORTAL</span>
                <h1>Edit Business Information</h1>
                <p>Update your business details so visitors can find accurate information about your business.</p>
            </header>

            <section class="business-card">
                <div class="business-card-header">
                    <div class="business-icon" aria-hidden="true">✎</div>
                    <div class="business-title">
                        <h2>Business Details</h2>
                        <p>Review and update the information associated with your business.</p>
                    </div>
                </div>

                <div class="business-card-body">
                    <h3 class="details-heading">Business Information</h3>

                    <?php if ($errorMessage !== ''): ?>
                        <div class="registration-error">
                            <?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($successMessage !== ''): ?>
                        <div style="margin-bottom:20px;padding:12px 15px;border-radius:9px;background:#eaf6ed;border:1px solid #c8e5ce;color:#216b38;font-size:14px;">
                            <?php echo htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endif; ?>

                    <form id="business-edit-form" method="POST" action="business-owner-edit.php">
                        <div class="business-form-grid">

                            <div class="business-field">
                                <label for="business-name">Business Name</label>
                                <input type="text" id="business-name" name="business-name"
                                       value="<?php echo htmlspecialchars($business['Name'], ENT_QUOTES, 'UTF-8'); ?>"
                                       placeholder="Enter your business name" required>
                            </div>

                            <div class="business-field">
                                <label for="business-type">Business Type</label>
                                <select id="business-type" name="business-type" required>
                                    <option value="">Select business type</option>
                                    <?php foreach ($allowedTypes as $type): ?>
                                        <option value="<?php echo htmlspecialchars($type, ENT_QUOTES, 'UTF-8'); ?>"
                                            <?php echo ($business['Place_Type'] === $type) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($type, ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="business-field">
                                <label for="business-size">Business Size</label>
                                <select id="business-size" name="business-size" required>
                                    <option value="">Select business size</option>
                                    <?php
                                    $sizes = ['Small', 'Medium', 'Large'];

                                    if (
                                        $business['Business_Size'] !== '' &&
                                        !in_array($business['Business_Size'], $sizes, true)
                                    ) {
                                        $sizes[] = $business['Business_Size'];
                                    }

                                    foreach ($sizes as $size):
                                    ?>
                                        <option value="<?php echo htmlspecialchars($size, ENT_QUOTES, 'UTF-8'); ?>"
                                            <?php echo (strtolower($business['Business_Size']) === strtolower($size)) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($size, ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="business-field">
                                <label for="business-location">Business Location</label>
                                <input type="text" id="business-location" name="business-location"
                                       value="<?php echo htmlspecialchars($business['Location'], ENT_QUOTES, 'UTF-8'); ?>"
                                       placeholder="Enter business location" required>
                            </div>

                            <div class="business-field">
                                <label for="business-phone">Contact Number</label>
                                <input type="tel" id="business-phone" name="business-phone"
                                       value="<?php echo htmlspecialchars($business['Phone'], ENT_QUOTES, 'UTF-8'); ?>"
                                       placeholder="Enter contact number" required>
                            </div>

                            <div class="business-field">
                                <label for="business-hours">Opening Hours</label>
                                <input type="text" id="business-hours" name="business-hours"
                                       value="<?php echo htmlspecialchars($business['Opening_Hours'], ENT_QUOTES, 'UTF-8'); ?>"
                                       placeholder="Example: 9:00 AM - 11:00 PM">
                            </div>

                            <div class="business-field full-width">
                                <label for="short-description">Short Description</label>
                                <textarea id="short-description" name="short-description"
                                          placeholder="Write a short description for your business"><?php echo htmlspecialchars($business['Short_Description'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>

                            <div class="business-field full-width">
                                <label for="business-description">Business Description</label>
                                <textarea id="business-description" name="business-description"
                                          placeholder="Write a description about your business"><?php echo htmlspecialchars($business['Description'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>

                        </div>

                        <div class="business-actions">
                            <button type="submit" class="business-button">
                                ✓ Save Changes
                            </button>
                            <a href="business-owner-my-business.php" class="business-button secondary">Cancel</a>
                        </div>
                    </form>
                </div>
            </section>

            <section class="business-note">
                <div class="business-note-icon" aria-hidden="true">ⓘ</div>
                <div>
                    <h3>Keep Your Business Details Accurate</h3>
                    <p>Updated information helps visitors understand what your business offers and how to contact or find you.</p>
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
                <p><a href="https://www.instagram.com/" target="_blank" rel="noopener noreferrer">◎ Instagram</a></p>
                <p><a href="https://x.com/" target="_blank" rel="noopener noreferrer">𝕏 X (Twitter)</a></p>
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