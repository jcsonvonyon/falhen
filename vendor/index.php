<?php
/**
 * vendor/index.php - Vendor Dashboard Portal
 * Falhen Productions Production Administration & Vendor Management
 * 
 * Core Operational Focus:
 * 1. Calendar Booking & Availability Schedule
 * 2. Gigs Assigned (Active & Upcoming Shoots with Call Times)
 * 3. Gigs Done (Completed Productions, Deliverables & Payout Archive)
 * 4. Call Sheets (Instant Download & Upload of Signed Call Sheets / Wrap Reports)
 * 
 * Design System: 100% Consistent with Falhen Staff Dashboard Layout
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

// Auth Guard
if (!isVendorLoggedIn()) {
    header('Location: /admin/login.php?view=vendor');
    exit;
}

$vendor = getLoggedInVendor();
if (!$vendor) {
    clearVendorSession();
    header('Location: /admin/login.php?view=vendor&error=' . urlencode('Session expired. Please sign in again.'));
    exit;
}

$csrfToken = generateCSRFToken();
$successMsg = '';
$errorMsg = '';

// Active Section handling (defaults to gigs_assigned or dashboard)
$activeSection = $_GET['section'] ?? ($_GET['tab'] ?? 'dashboard');
if ($activeSection === 'overview') {
    $activeSection = 'dashboard';
}

$vendorRef = $vendor['reference_code'] ?? 'FAL-VND-UNKNOWN';
$vendorEmail = $vendor['email'] ?? '';

// Handle POST Requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!validateCSRFToken($submittedToken)) {
        $errorMsg = 'Security validation failed. Please refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';

        // 1. Upload Call Sheet / Wrap Report
        if ($action === 'upload_call_sheet') {
            $gigId = trim(strip_tags($_POST['gig_id'] ?? ''));
            $gig = getVendorGigById($gigId);

            if (!$gig) {
                $errorMsg = 'Gig record not found.';
            } else if (empty($_FILES['call_sheet_file']['name']) || $_FILES['call_sheet_file']['error'] !== UPLOAD_ERR_OK) {
                $errorMsg = 'Please select a valid call sheet file (PDF, DOCX, or Image).';
            } else {
                $file = $_FILES['call_sheet_file'];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $allowed = ['pdf', 'docx', 'doc', 'jpg', 'jpeg', 'png'];

                if (!in_array($ext, $allowed, true)) {
                    $errorMsg = 'Invalid file type. Allowed formats: PDF, DOCX, JPG, PNG.';
                } else if ($file['size'] > 15 * 1024 * 1024) {
                    $errorMsg = 'File size exceeds maximum limit of 15MB.';
                } else {
                    $targetDir = __DIR__ . '/../uploads/callsheets/';
                    if (!is_dir($targetDir)) {
                        @mkdir($targetDir, 0777, true);
                    }
                    $safeName = 'CallSheet_' . preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $gigId) . '_' . time() . '.' . $ext;
                    $targetPath = $targetDir . $safeName;

                    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                        $publicUrl = '/uploads/callsheets/' . $safeName;
                        saveVendorCallSheetUpload($gigId, $publicUrl, $file['name']);
                        $successMsg = 'Signed Call Sheet for "' . htmlspecialchars($gig['title']) . '" uploaded successfully!';
                    } else {
                        $errorMsg = 'Failed to save uploaded file. Please check server permissions.';
                    }
                }
            }
        }

        // 2. Confirm Gig Assignment
        else if ($action === 'confirm_gig') {
            $gigId = trim(strip_tags($_POST['gig_id'] ?? ''));
            if (updateVendorGigStatus($gigId, 'confirmed')) {
                $successMsg = 'Gig assignment confirmed! Production supervisor has been notified.';
            } else {
                $errorMsg = 'Failed to confirm gig.';
            }
        }

        // 3. Mark Gig as Done
        else if ($action === 'mark_gig_done') {
            $gigId = trim(strip_tags($_POST['gig_id'] ?? ''));
            $notes = trim(strip_tags($_POST['wrap_notes'] ?? ''));
            if (updateVendorGigStatus($gigId, 'done', $notes)) {
                $successMsg = 'Gig marked as Done! Production wrap records and deliverables status updated.';
            } else {
                $errorMsg = 'Failed to mark gig as done.';
            }
        }

        // 3b. Log Completed Gig (with Rate Card, Date, and Call Sheet)
        else if ($action === 'log_completed_gig') {
            $gigTitle = trim(strip_tags($_POST['title'] ?? ''));
            $gigClient = trim(strip_tags($_POST['client'] ?? 'Falhen Productions'));
            $shootDate = trim(strip_tags($_POST['shoot_date'] ?? date('Y-m-d')));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $shootDate)) {
                $shootDate = date('Y-m-d');
            }
            $rateCard = trim(strip_tags($_POST['rate_card'] ?? ''));
            $gigRole = trim(strip_tags($_POST['role'] ?? ($vendor['role_label'] ?? 'Production Crew')));
            $notes = trim(strip_tags($_POST['notes'] ?? ''));

            if ($gigTitle === '') {
                $errorMsg = 'Please enter a production title.';
            } else if ($rateCard === '') {
                $errorMsg = 'Please enter the agreed rate card / compensation.';
            } else {
                $newGigId = 'GIG-' . date('Y') . '-' . str_pad((string) mt_rand(100, 9999), 4, '0', STR_PAD_LEFT);
                $uploadedSheetUrl = '';
                $uploadedSheetName = '';

                if (!empty($_FILES['call_sheet_file']['name']) && $_FILES['call_sheet_file']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['call_sheet_file'];
                    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                    $allowed = ['pdf', 'docx', 'doc', 'jpg', 'jpeg', 'png'];
                    if (!in_array($ext, $allowed, true)) {
                        $errorMsg = 'Invalid call sheet file type. Allowed formats: PDF, DOCX, JPG, PNG.';
                    } else if ($file['size'] > 15 * 1024 * 1024) {
                        $errorMsg = 'Call sheet file size exceeds maximum limit of 15MB.';
                    } else {
                        $targetDir = __DIR__ . '/../uploads/callsheets/';
                        if (!is_dir($targetDir)) {
                            @mkdir($targetDir, 0777, true);
                        }
                        $safeName = 'CallSheet_' . $newGigId . '_' . time() . '.' . $ext;
                        if (move_uploaded_file($file['tmp_name'], $targetDir . $safeName)) {
                            $uploadedSheetUrl = '/uploads/callsheets/' . $safeName;
                            $uploadedSheetName = $file['name'];
                        }
                    }
                }

                if ($errorMsg === '') {
                    $gigData = [
                        'id'                       => $newGigId,
                        'title'                    => $gigTitle,
                        'client'                   => $gigClient !== '' ? $gigClient : 'Falhen Productions',
                        'shoot_date'               => $shootDate,
                        'end_date'                 => $shootDate,
                        'call_time'                => '08:00 AM',
                        'wrap_time'                => '06:00 PM',
                        'location'                 => 'Production Set',
                        'role'                     => $gigRole,
                        'day_rate'                 => $rateCard,
                        'rate_card'                => $rateCard,
                        'status'                   => 'done',
                        'assigned_to_ref'          => $vendorRef,
                        'assigned_to_email'        => $vendorEmail,
                        'assigned_to_name'         => $vendor['full_name'] ?? '',
                        'deliverables_status'      => 'Wrapped & Logged',
                        'call_sheet_url'           => '/download_call_sheet.php?gig_id=' . urlencode($newGigId),
                        'call_sheet_name'          => 'CallSheet_' . $newGigId . '.pdf',
                        'uploaded_call_sheet'      => $uploadedSheetUrl,
                        'uploaded_call_sheet_name' => $uploadedSheetName,
                        'uploaded_call_sheet_at'   => $uploadedSheetUrl !== '' ? date('Y-m-d H:i:s') : '',
                        'notes'                    => $notes,
                    ];
                    saveVendorGig($gigData);
                    $successMsg = 'Completed gig "' . htmlspecialchars($gigTitle) . '" logged with Rate Card, Date, and Call Sheet!';
                }
            }
        }

        // 4. Save Calendar Availability
        else if ($action === 'save_availability') {
            $availableDatesStr = trim($_POST['available_dates'] ?? '');
            $availDates = array_values(array_filter(array_map('trim', explode(',', $availableDatesStr)), function ($d) {
                return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1;
            }));
            $availabilityType = trim((string)($_POST['availability_type'] ?? 'Fully'));
            $notes = trim(strip_tags($_POST['availability_notes'] ?? ''));
            saveVendorAvailability($vendorRef, $availDates, [], $notes, $availabilityType);
            $successMsg = 'Your calendar availability dates have been saved successfully.';
        }

        // 5. Update Profile Details
        else if ($action === 'update_profile') {
            $updateData = [
                'phone'                  => sanitizeInput($_POST['phone'] ?? ''),
                'street_address'         => sanitizeInput($_POST['street_address'] ?? ''),
                'city'                   => sanitizeInput($_POST['city'] ?? ''),
                'state'                  => sanitizeInput($_POST['state'] ?? ''),
                'zip'                    => sanitizeInput($_POST['zip'] ?? ''),
                'emergency_name'         => sanitizeInput($_POST['emergency_name'] ?? ''),
                'emergency_relationship' => sanitizeInput($_POST['emergency_relationship'] ?? ''),
                'emergency_phone'        => sanitizeInput($_POST['emergency_phone'] ?? ''),
                'currency'               => sanitizeInput($_POST['currency'] ?? 'USD')
            ];

            if (!empty($_FILES['vendor_avatar']['tmp_name']) && is_uploaded_file($_FILES['vendor_avatar']['tmp_name'])) {
                $avFile = $_FILES['vendor_avatar'];
                $avExt = strtolower(pathinfo((string)($avFile['name'] ?? ''), PATHINFO_EXTENSION));
                $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];
                $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
                $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : null;
                $mime = $finfo ? (string)finfo_file($finfo, $avFile['tmp_name']) : '';
                if ($finfo) finfo_close($finfo);

                if (!in_array($avExt, $allowedExts, true) || ($mime !== '' && !in_array($mime, $allowedMimes, true))) {
                    $errorMsg = 'Profile picture must be JPG, PNG, or WebP.';
                } else if ((int)($avFile['size'] ?? 0) > 5 * 1024 * 1024) {
                    $errorMsg = 'Profile picture must be under 5MB.';
                } else {
                    $avDir = __DIR__ . '/../uploads/vendor_avatars/';
                    if (!is_dir($avDir)) {
                        @mkdir($avDir, 0755, true);
                    }
                    $avName = 'avatar_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $vendorRef) . '_' . time() . '.' . $avExt;
                    if (move_uploaded_file($avFile['tmp_name'], $avDir . $avName)) {
                        $updateData['avatar'] = '/uploads/vendor_avatars/' . $avName;
                    }
                }
            }

            if (empty($errorMsg) && empty($updateData['phone'])) {
                $errorMsg = 'Phone number is required.';
            } else if (empty($errorMsg)) {
                updateVendorProfile($vendor['reference_code'], $updateData);
                $vendor = getLoggedInVendor();
                $successMsg = 'Your profile and contact details have been updated successfully.';
            }
        }

        // 6. Change Password
        else if ($action === 'change_password') {
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            if (strlen($newPassword) < 6) {
                $errorMsg = 'Password must be at least 6 characters long.';
            } else if ($newPassword !== $confirmPassword) {
                $errorMsg = 'Passwords do not match. Please verify and try again.';
            } else {
                setVendorPassword($vendor['reference_code'], $newPassword);
                $vendor = getLoggedInVendor();
                $successMsg = 'Your personal portal password has been saved successfully!';
            }
        }

        // 7. Apply for Open Gig
        else if ($action === 'apply_for_gig') {
            $gigId = trim(strip_tags($_POST['gig_id'] ?? ''));
            $gig = getVendorGigById($gigId);
            if (!$gig) {
                $errorMsg = 'Production gig not found.';
            } else {
                $applicants = is_array($gig['applicants'] ?? null) ? $gig['applicants'] : [];
                $alreadyApplied = false;
                foreach ($applicants as $app) {
                    if (strcasecmp((string)($app['ref'] ?? ''), $vendorRef) === 0) {
                        $alreadyApplied = true;
                        break;
                    }
                }
                if (!$alreadyApplied) {
                    $applicants[] = [
                        'ref'        => $vendorRef,
                        'name'       => $vendor['full_name'] ?? 'Vendor',
                        'email'      => $vendorEmail,
                        'applied_at' => date('Y-m-d H:i:s'),
                    ];
                    $gig['applicants'] = $applicants;
                    saveVendorGig($gig);
                }
                $successMsg = 'Application submitted for "' . htmlspecialchars($gig['title'] ?? 'Production Shoot') . '"!';
            }
        }
    }
}

// Fetch Gigs for current vendor
$allVendorGigs = getVendorGigs($vendorRef);
$assignedGigs = array_filter($allVendorGigs, fn($g) => in_array($g['status'] ?? 'assigned', ['assigned', 'confirmed', 'in_progress'], true));
$doneGigs = array_filter($allVendorGigs, fn($g) => ($g['status'] ?? '') === 'done');

$assignedCount = count($assignedGigs);
$doneCount = count($doneGigs);
$totalGigsCount = count($allVendorGigs);

// Next upcoming gig
$nextGig = !empty($assignedGigs) ? array_values($assignedGigs)[0] : null;

// Calendar Data
$calendarMonth = (int)($_GET['month'] ?? date('n'));
$calendarYear = (int)($_GET['year'] ?? date('Y'));
$firstDayOfMonth = mktime(0, 0, 0, $calendarMonth, 1, $calendarYear);
$daysInMonth = date('t', $firstDayOfMonth);
$startDayOfWeek = date('w', $firstDayOfMonth); // 0 = Sunday
$monthName = date('F Y', $firstDayOfMonth);

$vendorAvailability = getVendorAvailability($vendorRef);
$savedAvailDates = $vendorAvailability['available_dates'] ?? [];

// Map gigs to dates for calendar (include vendor's gigs + all open gigs)
$gigsByDate = [];
foreach ($allVendorGigs as $g) {
    if (!empty($g['shoot_date'])) {
        $gigsByDate[$g['shoot_date']][] = $g;
    }
}
$seenGigIds = array_flip(array_map(fn($g) => $g['id'] ?? '', $allVendorGigs));
foreach (getVendorGigsRepository() as $og) {
    $ogId = $og['id'] ?? '';
    $isOpenGig = (($og['status'] ?? '') === 'open') || empty($og['assigned_to_ref']);
    if ($isOpenGig && !empty($og['shoot_date']) && !isset($seenGigIds[$ogId])) {
        $gigsByDate[$og['shoot_date']][] = $og;
    }
}

// Vendor Profile Details
$fullName = $vendor['full_name'] ?? 'Vendor';
$firstName = explode(' ', trim($fullName))[0] ?? 'Vendor';
$userInitial = strtoupper(substr($firstName, 0, 1));
$vendorAvatar = trim((string)($vendor['avatar'] ?? ''));
$email = $vendor['email'] ?? '';
$phone = $vendor['phone'] ?? '';
$roleLabel = $vendor['role_label'] ?? 'Photographer / Videographer';
$refCode = $vendor['reference_code'] ?? 'N/A';
$sigDate = !empty($vendor['signature_date']) ? date('M d, Y', strtotime($vendor['signature_date'])) : date('M d, Y');
$downloadUrl = '/download_vendor_agreement.php?ref=' . urlencode($refCode);

$taxFormType = $vendor['tax_form_type'] ?? 'W-9';
$taxId = $vendor['tax_id'] ?? '';
$maskedTaxId = !empty($taxId) ? ('•••• ' . substr($taxId, -4)) : 'Not Provided';
$streetAddress = $vendor['street_address'] ?? ($vendor['address'] ?? '');
$city = $vendor['city'] ?? '';
$state = $vendor['state'] ?? '';
$zip = $vendor['zip'] ?? '';
$emergencyName = $vendor['emergency_name'] ?? 'Not Listed';
$emergencyRel = $vendor['emergency_relationship'] ?? 'N/A';
$emergencyPhone = $vendor['emergency_phone'] ?? 'N/A';

// Section title mapping
$sectionTitles = [
    'dashboard'     => 'Dashboard Overview',
    'gigs_assigned' => 'Gigs Assigned (Active Shoots)',
    'gigs_done'     => 'Gigs Done (Completed Productions)',
    'calendar'      => 'Calendar Booking & Schedule',
    'call_sheets'   => 'Call Sheets Vault',
    'profile'       => 'Contractor Profile & Contact',
    'legal'         => 'Legal Agreements & NDA',
    'payouts'       => 'Stripe Direct Deposit',
    'security'      => 'Security & Password'
];
$displayBreadcrumb = $sectionTitles[$activeSection] ?? 'Dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Falhen Productions &mdash; Vendor Portal (<?php echo htmlspecialchars($displayBreadcrumb); ?>)</title>
    <link rel="icon" type="image/png" href="/assets/img/icons/favicon.png">
    <link rel="shortcut icon" type="image/png" href="/assets/img/icons/favicon.png">

    <!-- Progressive Web App (PWA) Meta & Icons -->
    <link rel="manifest" href="/vendor/manifest.json">
    <meta name="theme-color" content="#dc2626">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Falhen Vendor">
    <link rel="apple-touch-icon" href="/assets/img/icons/pwa-192.png">

    <!-- Fonts & Icons matching Staff Admin -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=JetBrains+Mono:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/remixicon@4.2.0/fonts/remixicon.css">

    <style>
        :root {
            --bg-body: #f8fafc;
            --sidebar-bg: #ffffff;
            --sidebar-border: #e2e8f0;
            --card-bg: #ffffff;
            --card-border: #e2e8f0;
            --text-primary: #0f172a;
            --text-secondary: #475569;
            --text-muted: #94a3b8;
            --accent-red: #dc2626;
            --accent-red-hover: #b91c1c;
            --accent-red-light: rgba(220, 38, 38, 0.08);
            --accent-red-border: rgba(220, 38, 38, 0.2);
            --accent-green: #10b981;
            --accent-green-light: #ecfdf5;
            --accent-blue: #2563eb;
            --accent-blue-light: #eff6ff;
            --accent-purple: #9333ea;
            --accent-purple-light: #f3e8ff;
            --input-bg: #ffffff;
            --input-border: #cbd5e1;
            --radius-md: 12px;
            --radius-lg: 16px;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background-color: var(--bg-body);
            color: var(--text-primary);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            min-height: 100vh;
            display: flex;
            -webkit-font-smoothing: antialiased;
        }

        /* 1. SIDEBAR LAYOUT */
        .sidebar {
            width: 260px;
            background-color: var(--sidebar-bg);
            border-right: 1px solid var(--sidebar-border);
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0;
            bottom: 0;
            left: 0;
            z-index: 1000;
            overflow-y: auto;
            transition: transform 0.25s ease;
        }

        .sidebar-brand-header {
            padding: 20px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid #f1f5f9;
        }

        .sidebar-brand-link {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
        }

        .sidebar-brand-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: #0f172a;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 7px;
            box-shadow: 0 4px 10px rgba(15, 23, 42, 0.12);
            flex-shrink: 0;
        }

        .sidebar-brand-icon img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .sidebar-brand-name {
            font-size: 1.15rem;
            font-weight: 900;
            color: #0f172a;
            letter-spacing: -0.5px;
            line-height: 1.1;
        }

        .sidebar-brand-badge {
            font-size: 0.7rem;
            font-weight: 700;
            color: var(--accent-green);
            letter-spacing: 0.6px;
            text-transform: uppercase;
            margin-top: 2px;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .sidebar-close-btn {
            display: none;
            background: none;
            border: none;
            font-size: 1.2rem;
            color: var(--text-muted);
            cursor: pointer;
            padding: 6px;
        }

        /* User Profile Box */
        .sidebar-user-box {
            margin: 14px 16px;
            padding: 12px 14px;
            background-color: #f8fafc;
            border: 1px solid var(--sidebar-border);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .user-left {
            display: flex;
            align-items: center;
            gap: 10px;
            overflow: hidden;
        }

        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background-color: #10b981;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
            flex-shrink: 0;
        }

        .user-details {
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .user-title {
            font-size: 0.84rem;
            font-weight: 700;
            color: var(--text-primary);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .user-sub {
            font-size: 0.72rem;
            color: var(--text-muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .user-pill-tag {
            font-size: 0.68rem;
            font-weight: 700;
            background: #dcfce7;
            color: #15803d;
            padding: 2px 7px;
            border-radius: 6px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            flex-shrink: 0;
        }

        /* Navigation Categories */
        .nav-category {
            padding: 14px 20px 6px 20px;
            font-size: 0.72rem;
            font-weight: 700;
            color: var(--text-muted);
            letter-spacing: 0.8px;
            text-transform: uppercase;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .nav-list {
            list-style: none;
            padding: 0 10px;
            margin: 0 0 10px 0;
        }

        .nav-item a {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 9px 12px;
            color: var(--text-secondary);
            text-decoration: none;
            font-size: 0.88rem;
            font-weight: 500;
            border-radius: 8px;
            transition: all 0.15s ease;
        }

        .nav-item a:hover {
            background-color: #f1f5f9;
            color: var(--text-primary);
        }

        .nav-item.active a {
            background-color: var(--accent-red-light);
            color: var(--accent-red);
            font-weight: 700;
        }

        .nav-item.active a i {
            color: var(--accent-red);
        }

        .nav-icon {
            width: 18px;
            font-size: 0.95rem;
            color: var(--text-muted);
            text-align: center;
        }

        .nav-item.active .nav-icon {
            color: var(--accent-red);
        }

        .nav-badge-pill {
            font-size: 0.7rem;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 10px;
            background: #e2e8f0;
            color: #334155;
        }

        .nav-item.active .nav-badge-pill {
            background: var(--accent-red);
            color: #ffffff;
        }

        .sidebar-footer {
            margin-top: auto;
            padding: 16px 20px;
            border-top: 1px solid var(--sidebar-border);
            font-size: 0.75rem;
            color: var(--text-muted);
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .sidebar-footer a {
            color: var(--text-secondary);
            text-decoration: none;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: color 0.15s;
        }

        .sidebar-footer a:hover {
            color: var(--accent-red);
        }

        /* 2. MAIN CONTENT AREA */
        .main-wrapper {
            margin-left: 260px;
            flex-grow: 1;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
            padding-top: 60px;
            min-width: 0;
            overflow-x: hidden;
        }

        /* Top Header Navigation Bar */
        .top-header {
            height: 60px;
            background-color: #ffffff;
            border-bottom: 1px solid var(--sidebar-border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 32px;
            position: fixed;
            top: 0;
            left: 260px;
            right: 0;
            z-index: 999;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
        }

        .breadcrumb-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: nowrap;
            min-width: 0;
            flex: 1;
        }

        .mobile-nav-toggle {
            display: none;
            background: none;
            border: none;
            font-size: 1.15rem;
            color: #334155;
            cursor: pointer;
            padding: 6px;
            flex-shrink: 0;
        }

        .breadcrumb {
            font-size: 0.88rem;
            color: var(--text-muted);
            display: block;
            min-width: 0;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .breadcrumb strong {
            color: var(--text-primary);
            font-weight: 700;
        }


        .header-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }

        .ref-pill-btn {
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.78rem;
            font-weight: 700;
            color: #334155;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
            flex-shrink: 0;
            transition: all 0.15s;
        }

        .ref-pill-btn:hover {
            background: #e2e8f0;
            color: #0f172a;
        }

        .ref-pill-btn code {
            font-family: monospace;
            color: var(--accent-red);
            font-weight: 700;
        }

        .user-avatar-btn {
            background: none;
            border: none;
            padding: 0;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .user-avatar-circle {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background-color: var(--accent-red);
            color: #ffffff;
            font-weight: 700;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid var(--accent-red);
            flex-shrink: 0;
            transition: transform 0.15s, box-shadow 0.15s;
        }

        .avatar-dropdown-menu {
            display: none;
            position: absolute;
            right: 0;
            top: calc(100% + 10px);
            width: 270px;
            background: #ffffff;
            border-radius: 14px;
            box-shadow: 0 14px 35px -5px rgba(0, 0, 0, 0.18), 0 0 1px 1px rgba(0,0,0,0.06);
            border: 1px solid #e2e8f0;
            z-index: 10000;
            overflow: hidden;
            animation: avatarDropdownFade 0.18s ease;
        }

        @keyframes avatarDropdownFade {
            from { opacity: 0; transform: translateY(-6px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .dropdown-item-link {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 18px;
            font-size: 0.86rem;
            color: #334155;
            text-decoration: none;
            font-weight: 600;
            transition: background 0.15s, color 0.15s;
        }

        .dropdown-item-link:hover {
            background: #f8fafc;
            color: #0f172a;
        }

        .dropdown-item-link.logout {
            color: var(--accent-red);
            font-weight: 700;
        }

        .dropdown-item-link.logout:hover {
            background: #fef2f2;
        }

        /* Page Content Body */
        .content-body {
            padding: 32px;
            max-width: 1400px;
            width: 100%;
            margin: 0;
            flex-grow: 1;
        }

        .main-content-footer {
            margin-top: auto;
            padding: 18px 32px;
            border-top: 1px solid var(--card-border);
            background: #ffffff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            font-size: 0.78rem;
            color: var(--text-secondary);
        }

        .section-header-bar {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            margin-bottom: 26px;
            flex-wrap: wrap;
            gap: 16px;
        }

        .section-header-title {
            font-size: 1.85rem;
            font-weight: 700;
            color: var(--text-primary);
            letter-spacing: -0.5px;
            margin-bottom: 6px;
        }

        .section-header-desc {
            font-size: 0.92rem;
            color: var(--text-secondary);
            line-height: 1.5;
        }

        .btn-save-primary {
            background-color: var(--accent-red);
            color: #ffffff;
            border: none;
            border-radius: 8px;
            padding: 10px 18px;
            font-size: 0.88rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.25);
            text-decoration: none;
            transition: background-color 0.2s, transform 0.15s;
            white-space: nowrap;
        }

        .btn-save-primary:hover {
            background-color: var(--accent-red-hover);
            transform: translateY(-1px);
        }

        .btn-save-primary:active,
        .btn-header-action:active,
        .stat-kpi-card:active {
            transform: translateY(0) scale(0.985);
        }

        .btn-save-primary:focus-visible,
        .btn-header-action:focus-visible,
        .stat-kpi-card:focus-visible {
            outline: 2px solid var(--accent-red);
            outline-offset: 2px;
        }

        .btn-header-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 8px 14px;
            font-size: 0.84rem;
            font-weight: 600;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            background: #ffffff;
            color: #334155;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.15s ease;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
            white-space: nowrap;
        }

        .btn-header-action:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
            color: #0f172a;
            transform: translateY(-1px);
        }

        .btn-header-action.green {
            background: #10b981;
            color: #ffffff;
            border-color: #10b981;
            font-weight: 700;
        }

        .btn-header-action.green:hover {
            background: #059669;
            color: #ffffff;
        }

        /* Quick Stat Cards Grid */
        .stat-grid-four {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
            gap: 18px;
            margin-bottom: 26px;
        }

        .stat-kpi-card {
            background: #ffffff;
            border: 1px solid var(--card-border);
            border-radius: 14px;
            padding: 18px;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 14px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.03);
            transition: border-color 0.18s ease, transform 0.15s ease, box-shadow 0.18s ease;
        }

        .stat-kpi-card:hover {
            border-color: var(--accent-red);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }

        .stat-icon-box {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            flex-shrink: 0;
        }

        .stat-icon-box.green {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            color: #16a34a;
        }

        .stat-icon-box.red {
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #dc2626;
        }

        .stat-icon-box.blue {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            color: #334155;
        }

        .stat-icon-box.purple {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            color: #334155;
        }

        .stat-info-title {
            font-size: 0.95rem;
            font-weight: 700;
            color: #0f172a;
        }

        .stat-info-sub {
            font-size: 0.76rem;
            font-weight: 600;
            color: #64748b;
            margin-top: 2px;
        }

        /* Dashboard Cards */
        .dashboard-card {
            background-color: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: var(--radius-lg);
            padding: 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
            margin-bottom: 24px;
        }

        .card-header-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 12px;
        }

        .card-header-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-icon-badge {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            background-color: var(--accent-red-light);
            border: 1px solid var(--accent-red-border);
            color: var(--accent-red);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
        }

        .card-title-text {
            font-size: 1.05rem;
            font-weight: 700;
            color: var(--text-primary);
        }

        /* Spotlight Next Shoot Banner */
        .spotlight-banner {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            border-radius: var(--radius-lg);
            padding: 28px 32px;
            color: #ffffff;
            margin-bottom: 26px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.15);
            position: relative;
            overflow: hidden;
        }

        .spotlight-banner::before {
            content: '';
            position: absolute;
            top: -40px;
            right: -40px;
            width: 240px;
            height: 240px;
            background: radial-gradient(circle, rgba(220, 38, 38, 0.22) 0%, transparent 70%);
            pointer-events: none;
        }

        .spotlight-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, 0.12);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.74rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #f1f5f9;
            margin-bottom: 10px;
        }

        .spotlight-title {
            font-size: 1.45rem;
            font-weight: 700;
            letter-spacing: -0.4px;
            margin-bottom: 8px;
        }

        .spotlight-meta {
            font-size: 0.88rem;
            color: #cbd5e1;
            display: flex;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
        }

        /* Gig Item Card */
        .gig-item-card {
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 22px;
            background: #ffffff;
            margin-bottom: 18px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.03);
            transition: all 0.2s ease;
        }

        .gig-item-card:hover {
            border-color: #cbd5e1;
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
        }

        .gig-top-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            margin-bottom: 14px;
            flex-wrap: wrap;
        }

        .gig-title {
            font-size: 1.15rem;
            font-weight: 700;
            color: #0f172a;
            letter-spacing: -0.3px;
        }

        .gig-status-pill {
            font-size: 0.74rem;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 20px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .gig-status-pill.assigned {
            background: #eff6ff;
            color: #2563eb;
            border: 1px solid #bfdbfe;
        }

        .gig-status-pill.confirmed {
            background: #ecfdf5;
            color: #059669;
            border: 1px solid #a7f3d0;
        }

        .gig-status-pill.done {
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #cbd5e1;
        }

        .gig-details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 14px;
            background: #f8fafc;
            border: 1px solid #f1f5f9;
            border-radius: 10px;
            padding: 14px 16px;
            margin-bottom: 16px;
        }

        .gig-action-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            padding-top: 14px;
            border-top: 1px solid #f1f5f9;
        }

        /* Calendar Styles */
        .calendar-header-nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 8px;
        }

        .cal-day-name {
            font-size: 0.76rem;
            font-weight: 700;
            color: var(--text-muted);
            text-transform: uppercase;
            text-align: center;
            padding: 8px 4px;
        }

        .cal-cell {
            min-height: 90px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 8px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .cal-cell:hover {
            border-color: var(--accent-red);
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }

        .cal-cell.today {
            border-color: var(--accent-red);
            background: #fffafa;
        }

        .cal-cell.empty {
            background: #f8fafc;
            border-color: transparent;
            cursor: default;
        }

        .cal-day-num {
            font-size: 0.86rem;
            font-weight: 700;
            color: #334155;
        }

        .cal-event-pill {
            font-size: 0.68rem;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 4px;
            margin-top: 4px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            display: block;
        }

        .cal-event-pill.shoot {
            background: #fee2e2;
            color: #dc2626;
            border: 1px solid #fecaca;
        }

        .cal-event-pill.confirmed {
            background: #dcfce7;
            color: #15803d;
            border: 1px solid #bbf7d0;
        }

        .cal-event-pill.done {
            background: #f1f5f9;
            color: #64748b;
        }

        /* Call Sheet Vault Table */
        .cs-vault-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.88rem;
        }

        .cs-vault-table th {
            background: #f8fafc;
            padding: 12px 16px;
            text-align: left;
            font-size: 0.76rem;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 1px solid #e2e8f0;
        }

        .cs-vault-table td {
            padding: 14px 16px;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
        }

        .cs-vault-table tr:hover td {
            background: #fcfcfd;
        }

        /* Form elements */
        .form-grid-two {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .form-field {
            margin-bottom: 18px;
        }

        .form-label-title {
            display: block;
            font-size: 0.84rem;
            font-weight: 600;
            color: #334155;
            margin-bottom: 6px;
        }

        .form-input-text {
            width: 100%;
            padding: 10px 14px;
            border-radius: 8px;
            border: 1px solid var(--input-border);
            background: var(--input-bg);
            font-size: 0.9rem;
            color: var(--text-primary);
            outline: none;
            font-family: inherit;
        }

        .form-input-text:focus {
            border-color: var(--accent-red);
            box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.12);
        }

        /* Alerts */
        .alert-bar {
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 0.9rem;
            font-weight: 600;
        }

        .alert-bar.success {
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #065f46;
        }

        .alert-bar.error {
            background: #fef2f2;
            border: 1px solid #fecdd3;
            color: #991b1b;
        }

        /* Modal */
        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.6);
            backdrop-filter: blur(4px);
            z-index: 10001;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .modal-overlay.active {
            display: flex;
            animation: modalFadeIn 0.2s ease;
        }

        @keyframes modalFadeIn {
            from { opacity: 0; transform: scale(0.97); }
            to { opacity: 1; transform: scale(1); }
        }

        .modal-dialog {
            background: #ffffff;
            border-radius: var(--radius-lg);
            max-width: 580px;
            width: 100%;
            padding: 28px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
            position: relative;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal-close-btn {
            position: absolute;
            top: 20px;
            right: 20px;
            background: none;
            border: none;
            font-size: 1.25rem;
            color: var(--text-muted);
            cursor: pointer;
        }

        /* Mobile Bottom Ergonomic Navigation Bar */
        .mobile-bottom-nav {
            display: none;
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            height: 64px;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border-top: 1px solid var(--sidebar-border);
            z-index: 990;
            padding-bottom: env(safe-area-inset-bottom, 0px);
            box-shadow: 0 -4px 20px rgba(15, 23, 42, 0.08);
        }

        .mobile-bottom-nav-inner {
            display: flex;
            align-items: center;
            justify-content: space-around;
            height: 100%;
            max-width: 600px;
            margin: 0 auto;
            padding: 0 4px;
        }

        .mobile-nav-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            flex: 1;
            min-height: 48px;
            text-decoration: none;
            color: var(--text-secondary);
            font-size: 0.72rem;
            font-weight: 600;
            position: relative;
            padding: 4px 2px;
            -webkit-tap-highlight-color: transparent;
            background: none;
            border: none;
            cursor: pointer;
            transition: color 0.15s ease;
        }

        .mobile-nav-item i {
            font-size: 1.2rem;
            margin-bottom: 2px;
            transition: transform 0.15s ease;
        }

        .mobile-nav-item:active i {
            transform: scale(0.9);
        }

        .mobile-nav-item.active {
            color: var(--accent-red);
            font-weight: 700;
        }

        .mobile-nav-item.active::before {
            content: '';
            position: absolute;
            top: 0;
            width: 28px;
            height: 3px;
            background: var(--accent-red);
            border-radius: 0 0 4px 4px;
        }

        .mobile-nav-badge {
            position: absolute;
            top: 2px;
            right: 50%;
            margin-right: -18px;
            background: var(--accent-red);
            color: #ffffff;
            font-size: 0.65rem;
            font-weight: 700;
            padding: 1px 5px;
            border-radius: 10px;
            line-height: 1.2;
            min-width: 16px;
            text-align: center;
        }

        /* PWA In-App Prompt Banner */
        .pwa-banner {
            display: none;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #ffffff;
            padding: 12px 16px;
            border-radius: var(--radius-md);
            margin-bottom: 18px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.08);
            animation: modalFadeIn 0.3s ease;
        }

        /* Responsive Breakpoints & Mobile Ergonomics */
        @media (max-width: 992px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .sidebar.open {
                transform: translateX(0);
            }
            .sidebar-close-btn {
                display: flex;
                align-items: center;
                justify-content: center;
                min-width: 44px;
                min-height: 44px;
            }
            .sidebar-backdrop {
                display: none;
                position: fixed;
                inset: 0;
                background: rgba(15, 23, 42, 0.55);
                backdrop-filter: blur(3px);
                z-index: 998;
            }
            .sidebar-backdrop.open {
                display: block;
            }
            .main-wrapper {
                margin-left: 0 !important;
                width: 100% !important;
            }
            .top-header {
                left: 0 !important;
                padding: 0 16px;
            }
            .mobile-nav-toggle {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                min-width: 44px;
                min-height: 44px;
            }
            .mobile-bottom-nav {
                display: block;
            }
            .content-body {
                padding: 18px 16px calc(88px + env(safe-area-inset-bottom, 0px)) 16px;
            }
            .form-grid-two {
                grid-template-columns: 1fr;
            }
            .stat-grid-four {
                grid-template-columns: repeat(2, 1fr);
                gap: 12px;
            }
            .stat-kpi-card {
                padding: 14px;
            }
            .spotlight-banner {
                flex-direction: column;
                align-items: flex-start;
                padding: 22px 18px;
                gap: 16px;
            }
            .calendar-grid {
                gap: 4px;
            }
            .cal-cell {
                min-height: 65px;
                padding: 4px;
            }
        }

        @media (max-width: 768px) {
            .breadcrumb-prefix {
                display: none;
            }
            .ref-pill-btn {
                padding: 5px 9px;
                font-size: 0.74rem;
            }
            .ref-pill-text-full {
                display: none;
            }
            /* Prevent iOS automatic zoom on focus */
            input, select, textarea {
                font-size: 16px !important;
            }

            .section-header-title {
                font-size: 1.35rem;
            }
            .section-header-desc {
                font-size: 0.88rem;
            }

            /* Responsive Table-to-Card transformation */
            .cs-vault-table thead {
                display: none;
            }
            .cs-vault-table,
            .cs-vault-table tbody,
            .cs-vault-table tr,
            .cs-vault-table td {
                display: block;
                width: 100%;
            }
            .cs-vault-table tr {
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: var(--radius-md);
                margin-bottom: 14px;
                padding: 14px 16px;
                box-shadow: 0 1px 4px rgba(0, 0, 0, 0.03);
            }
            .cs-vault-table tr:hover {
                background: #ffffff;
            }
            .cs-vault-table td {
                border: none;
                border-bottom: 1px dashed #f1f5f9;
                padding: 10px 0;
                display: flex;
                justify-content: space-between;
                align-items: center;
                text-align: right;
            }
            .cs-vault-table td:last-child {
                border-bottom: none;
                padding-top: 12px;
                justify-content: flex-end;
            }
            .cs-vault-table td::before {
                content: attr(data-label);
                font-weight: 700;
                font-size: 0.74rem;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                color: #64748b;
                text-align: left;
                margin-right: 12px;
                flex-shrink: 0;
            }

            /* Gig Items & Detail Cards */
            .gig-details-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 12px;
            }
            .gig-action-toolbar {
                flex-direction: column;
                align-items: stretch;
                gap: 10px;
            }
            .gig-action-toolbar > div {
                width: 100%;
                justify-content: stretch;
            }
            .gig-action-toolbar a,
            .gig-action-toolbar button {
                flex: 1;
                justify-content: center;
                text-align: center;
            }
            .spotlight-banner > div:last-child {
                width: 100%;
            }
            .spotlight-banner > div:last-child a,
            .spotlight-banner > div:last-child button {
                flex: 1;
                justify-content: center;
                text-align: center;
            }
        }

        @media (max-width: 576px) {
            .breadcrumb-prefix {
                display: none;
            }
            .ref-pill-btn {
                padding: 5px 8px;
                font-size: 0.74rem;
            }
            .ref-pill-text-full {
                display: none;
            }
            .stat-grid-four {
                gap: 8px;
            }
            .stat-kpi-card {
                padding: 12px 10px;
                gap: 10px;
                border-radius: 10px;
            }
            .stat-icon-box {
                width: 38px;
                height: 38px;
                font-size: 1rem;
            }
            .stat-info-title {
                font-size: 0.88rem;
            }
            .stat-info-sub {
                font-size: 0.72rem;
            }
            .gig-item-card {
                padding: 16px 14px;
            }
            .gig-details-grid {
                grid-template-columns: 1fr;
                gap: 8px;
            }
            .modal-dialog {
                padding: 20px 16px;
                border-radius: 14px;
                margin: 12px;
            }
        }

        /* Standalone PWA adjustments for notch and home bar */
        @media all and (display-mode: standalone) {
            .top-header {
                padding-top: max(12px, env(safe-area-inset-top));
                height: calc(64px + max(12px, env(safe-area-inset-top)));
            }
            .mobile-bottom-nav {
                height: calc(64px + max(8px, env(safe-area-inset-bottom)));
                padding-bottom: max(8px, env(safe-area-inset-bottom));
            }
        }
    </style>
</head>
<body>

    <!-- 1. SIDEBAR NAVIGATION -->
    <aside class="sidebar" id="vendorSidebar">
        <!-- Sidebar Brand Header -->
        <div class="sidebar-brand-header">
            <a href="/vendor/index.php" class="sidebar-brand-link">
                <div class="sidebar-brand-icon">
                    <img src="/assets/img/icons/logo.png" alt="Falhen Logo" onerror="this.src='/assets/falhenmedia_logo.png'">
                </div>
                <div>
                    <div class="sidebar-brand-name">Falhen</div>
                    <div class="sidebar-brand-badge">
                        <i class="fa-solid fa-circle-check"></i> Vendor Portal
                    </div>
                </div>
            </a>
            <button type="button" class="sidebar-close-btn" onclick="toggleMobileSidebar()" aria-label="Close Sidebar">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <!-- Sidebar User Badge Box -->
        <div class="sidebar-user-box">
            <div class="user-left">
                <div class="status-dot" title="Authenticated Contractor"></div>
                <div class="user-details">
                    <div class="user-title"><?php echo htmlspecialchars($fullName); ?></div>
                    <div class="user-sub"><?php echo htmlspecialchars($roleLabel); ?></div>
                </div>
            </div>
            <span class="user-pill-tag">Active</span>
        </div>

        <!-- Category: DASHBOARD OVERVIEW -->
        <div class="nav-category">
            <span>Overview</span>
        </div>
        <ul class="nav-list">
            <li class="nav-item <?php echo ($activeSection === 'dashboard') ? 'active' : ''; ?>">
                <a href="/vendor/index.php?section=dashboard">
                    <span style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-solid fa-gauge-high nav-icon"></i>
                        <span>Dashboard Overview</span>
                    </span>
                </a>
            </li>
        </ul>

        <!-- Category: PRODUCTION & GIG OPERATIONS (CORE FOCUS) -->
        <div class="nav-category">
            <span>Production Gigs</span>
        </div>
        <ul class="nav-list">
            <li class="nav-item <?php echo ($activeSection === 'gigs_assigned') ? 'active' : ''; ?>">
                <a href="/vendor/index.php?section=gigs_assigned">
                    <span style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-solid fa-clapperboard nav-icon"></i>
                        <span>Gigs Assigned</span>
                    </span>
                    <span class="nav-badge-pill"><?php echo $assignedCount; ?></span>
                </a>
            </li>
            <li class="nav-item <?php echo ($activeSection === 'gigs_done') ? 'active' : ''; ?>">
                <a href="/vendor/index.php?section=gigs_done">
                    <span style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-solid fa-circle-check nav-icon"></i>
                        <span>Gigs Done</span>
                    </span>
                    <span class="nav-badge-pill"><?php echo $doneCount; ?></span>
                </a>
            </li>
            <li class="nav-item <?php echo ($activeSection === 'calendar') ? 'active' : ''; ?>">
                <a href="/vendor/index.php?section=calendar">
                    <span style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-solid fa-calendar-days nav-icon"></i>
                        <span>Calendar Booking</span>
                    </span>
                </a>
            </li>
            <li class="nav-item <?php echo ($activeSection === 'call_sheets') ? 'active' : ''; ?>">
                <a href="/vendor/index.php?section=call_sheets">
                    <span style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-solid fa-file-pdf nav-icon"></i>
                        <span>Call Sheets Vault</span>
                    </span>
                    <span class="nav-badge-pill"><?php echo $totalGigsCount; ?></span>
                </a>
            </li>
        </ul>

        <!-- Category: CONTRACTOR SETTINGS & LEGAL -->
        <div class="nav-category">
            <span>Account &amp; Legal</span>
        </div>
        <ul class="nav-list">
            <li class="nav-item <?php echo ($activeSection === 'profile') ? 'active' : ''; ?>">
                <a href="/vendor/index.php?section=profile">
                    <span style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-solid fa-circle-user nav-icon"></i>
                        <span>Profile &amp; Contact</span>
                    </span>
                </a>
            </li>
            <li class="nav-item <?php echo ($activeSection === 'legal') ? 'active' : ''; ?>">
                <a href="/vendor/index.php?section=legal">
                    <span style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-solid fa-file-contract nav-icon"></i>
                        <span>Legal Agreement &amp; NDA</span>
                    </span>
                </a>
            </li>
            <li class="nav-item <?php echo ($activeSection === 'payouts') ? 'active' : ''; ?>">
                <a href="/vendor/index.php?section=payouts">
                    <span style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-solid fa-building-columns nav-icon"></i>
                        <span>Stripe Direct Deposit</span>
                    </span>
                </a>
            </li>
            <li class="nav-item <?php echo ($activeSection === 'security') ? 'active' : ''; ?>">
                <a href="/vendor/index.php?section=security">
                    <span style="display: flex; align-items: center; gap: 10px;">
                        <i class="fa-solid fa-shield-halved nav-icon"></i>
                        <span>Security &amp; Password</span>
                    </span>
                </a>
            </li>
        </ul>

        <!-- Sidebar Footer -->
        <div class="sidebar-footer">
            <div id="pwaInstallBanner" style="display: none; background: #0f172a; border-radius: 10px; padding: 10px 12px; margin-bottom: 4px;">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                    <button type="button" id="btnPwaInstall" style="background: none; border: none; color: #ffffff; font-size: 0.78rem; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 7px; padding: 0;">
                        <i class="fa-solid fa-download" style="color: var(--accent-red);"></i> Install Vendor App
                    </button>
                    <button type="button" id="btnPwaDismiss" aria-label="Dismiss install prompt" style="background: none; border: none; color: #94a3b8; font-size: 0.85rem; cursor: pointer; padding: 2px;">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>
            <a href="/" target="_blank">
                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                <span>View Live Website</span>
            </a>
            <a href="/vendor/logout.php" style="color: var(--accent-red); font-weight: 700;">
                <i class="fa-solid fa-right-from-bracket"></i>
                <span>Sign Out of Portal</span>
            </a>
        </div>
    </aside>

    <!-- Mobile Sidebar Backdrop Overlay -->
    <div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleMobileSidebar()"></div>

    <!-- 2. MAIN CONTENT WRAPPER -->
    <main class="main-wrapper">

        <!-- Top Navigation Header Bar -->
        <header class="top-header">
            <div class="breadcrumb-wrap">
                <button type="button" class="mobile-nav-toggle" onclick="toggleMobileSidebar()" aria-label="Toggle Navigation">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <div class="breadcrumb">
                    <span class="breadcrumb-prefix">Vendor Portal &rsaquo; </span><strong><?php echo htmlspecialchars($displayBreadcrumb); ?></strong>
                </div>
            </div>

            <div class="header-actions">
                <button type="button" class="ref-pill-btn" onclick="copyRef('<?php echo htmlspecialchars($refCode); ?>')" title="Click to copy your unique reference code">
                    <i class="fa-regular fa-copy"></i>
                    <span><span class="ref-pill-text-full">Ref: </span><code><?php echo htmlspecialchars($refCode); ?></code></span>
                </button>

                <!-- Avatar Dropdown Wrapper -->
                <div style="position: relative;">
                    <button type="button" class="user-avatar-btn" id="vendorAvatarBtn" onclick="toggleAvatarDropdown(event)" aria-haspopup="true" aria-expanded="false" title="Account Menu">
                        <div class="user-avatar-circle" style="overflow: hidden;">
                            <?php if ($vendorAvatar !== ''): ?>
                                <img src="<?php echo htmlspecialchars($vendorAvatar); ?>" alt="<?php echo htmlspecialchars($fullName); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                            <?php else: ?>
                                <?php echo $userInitial; ?>
                            <?php endif; ?>
                        </div>
                    </button>

                    <!-- Avatar Dropdown Menu -->
                    <div class="avatar-dropdown-menu" id="vendorAvatarDropdown">
                        <div style="padding: 16px 18px; background: #f8fafc; border-bottom: 1px solid #f1f5f9; display: flex; align-items: center; gap: 12px;">
                            <div style="width: 40px; height: 40px; border-radius: 50%; background: var(--accent-red); color: #ffffff; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 1.05rem; flex-shrink: 0; overflow: hidden;">
                                <?php if ($vendorAvatar !== ''): ?>
                                    <img src="<?php echo htmlspecialchars($vendorAvatar); ?>" alt="<?php echo htmlspecialchars($fullName); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                                <?php else: ?>
                                    <?php echo $userInitial; ?>
                                <?php endif; ?>
                            </div>
                            <div style="overflow: hidden; flex-grow: 1; text-align: left;">
                                <div style="font-weight: 700; font-size: 0.9rem; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?php echo htmlspecialchars($fullName); ?></div>
                                <div style="font-size: 0.74rem; font-weight: 700; color: #16a34a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 1px;">
                                    <i class="fa-solid fa-shield-check"></i> <?php echo htmlspecialchars($roleLabel); ?>
                                </div>
                                <div style="font-size: 0.72rem; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 1px;"><?php echo htmlspecialchars($email); ?></div>
                            </div>
                        </div>

                        <div style="padding: 6px 0; text-align: left;">
                            <a href="/vendor/index.php?section=gigs_assigned" class="dropdown-item-link">
                                <i class="fa-solid fa-clapperboard" style="width: 18px; color: #64748b; text-align: center;"></i>
                                <span>My Assigned Gigs</span>
                            </a>
                            <a href="/vendor/index.php?section=calendar" class="dropdown-item-link">
                                <i class="fa-solid fa-calendar-days" style="width: 18px; color: #64748b; text-align: center;"></i>
                                <span>Calendar &amp; Availability</span>
                            </a>
                            <a href="/vendor/index.php?section=call_sheets" class="dropdown-item-link">
                                <i class="fa-solid fa-file-pdf" style="width: 18px; color: var(--accent-red); text-align: center;"></i>
                                <span>Call Sheets Vault</span>
                            </a>
                            <a href="/vendor/index.php?section=profile" class="dropdown-item-link">
                                <i class="fa-solid fa-user-pen" style="width: 18px; color: #64748b; text-align: center;"></i>
                                <span>Profile &amp; Contact</span>
                            </a>
                        </div>

                        <div style="border-top: 1px solid #f1f5f9; padding: 6px 0; background: #ffffff; text-align: left;">
                            <a href="/vendor/logout.php" class="dropdown-item-link logout">
                                <i class="fa-solid fa-right-from-bracket" style="width: 18px; text-align: center;"></i>
                                <span>Sign Out</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <!-- PAGE CONTENT BODY -->
        <div class="content-body">

            <!-- ALERTS -->
            <?php if ($successMsg): ?>
                <div class="alert-bar success">
                    <i class="fa-solid fa-circle-check" style="font-size: 1.1rem;"></i>
                    <div><?php echo htmlspecialchars($successMsg); ?></div>
                </div>
            <?php endif; ?>

            <?php if ($errorMsg): ?>
                <div class="alert-bar error">
                    <i class="fa-solid fa-circle-exclamation" style="font-size: 1.1rem;"></i>
                    <div><?php echo htmlspecialchars($errorMsg); ?></div>
                </div>
            <?php endif; ?>

            <!-- ========================================================= -->
            <!-- SECTION 1: DASHBOARD OVERVIEW                             -->
            <!-- ========================================================= -->
            <?php if ($activeSection === 'dashboard'): ?>

                <!-- SECTION HEADER -->
                <div style="margin-bottom: 24px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px; margin-bottom: 8px;">
                        <h1 class="section-header-title" style="margin-bottom: 0;">Vendor Production Dashboard</h1>
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <a href="/vendor/index.php?section=calendar" class="btn-header-action">
                                <i class="fa-solid fa-calendar-days"></i> Booking Calendar
                            </a>
                            <a href="/vendor/index.php?section=gigs_assigned" class="btn-save-primary">
                                <i class="fa-solid fa-clapperboard"></i> View Assigned Gigs (<?php echo $assignedCount; ?>)
                            </a>
                        </div>
                    </div>
                    <p class="section-header-desc" style="margin: 0; max-width: 960px;">
                        Welcome back, <strong><?php echo htmlspecialchars($fullName); ?></strong> &mdash; manage your assigned shoots, download official studio call sheets, submit wrap reports, and update calendar bookings.
                    </p>
                </div>

                <!-- 4 KPI QUICK STATUS METRIC CARDS -->
                <div class="stat-grid-four">
                    <a href="/vendor/index.php?section=gigs_assigned" class="stat-kpi-card">
                        <div class="stat-icon-box red">
                            <i class="fa-solid fa-clapperboard"></i>
                        </div>
                        <div>
                            <div class="stat-info-title"><?php echo $assignedCount; ?> Gigs Assigned</div>
                            <div class="stat-info-sub" style="color: var(--accent-red); font-weight: 700;">
                                Active &bull; Call Sheets Ready
                            </div>
                        </div>
                    </a>

                    <a href="/vendor/index.php?section=gigs_done" class="stat-kpi-card">
                        <div class="stat-icon-box green">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>
                        <div>
                            <div class="stat-info-title"><?php echo $doneCount; ?> Gigs Done</div>
                            <div class="stat-info-sub" style="color: #15803d; font-weight: 700;">
                                Completed &bull; Payouts Handled
                            </div>
                        </div>
                    </a>

                    <a href="/vendor/index.php?section=calendar" class="stat-kpi-card">
                        <div class="stat-icon-box blue">
                            <i class="fa-solid fa-calendar-check"></i>
                        </div>
                        <div>
                            <div class="stat-info-title">Calendar Schedule</div>
                            <div class="stat-info-sub">
                                <?php echo !empty($nextGig['shoot_date']) ? 'Next Shoot: ' . date('M d', strtotime($nextGig['shoot_date'])) : 'Open Availability'; ?>
                            </div>
                        </div>
                    </a>

                    <a href="/vendor/index.php?section=call_sheets" class="stat-kpi-card">
                        <div class="stat-icon-box purple">
                            <i class="fa-solid fa-file-pdf"></i>
                        </div>
                        <div>
                            <div class="stat-info-title">Call Sheets Vault</div>
                            <div class="stat-info-sub">
                                <?php echo $totalGigsCount; ?> Production Sheets
                            </div>
                        </div>
                    </a>
                </div>

                <?php
                $readinessChecks = [
                    ['label' => 'Portal Password Set', 'done' => !empty($vendor['password_hash']), 'href' => '/vendor/index.php?section=security'],
                    ['label' => 'Availability Dates Marked', 'done' => !empty($savedAvailDates), 'href' => '/vendor/index.php?section=calendar'],
                    ['label' => 'Direct Deposit Details', 'done' => !empty($vendor['bank_name']) && !empty($vendor['account_number']), 'href' => '/vendor/index.php?section=payouts'],
                    ['label' => 'Profile & Contact Complete', 'done' => !empty($phone) && !empty($streetAddress), 'href' => '/vendor/index.php?section=profile'],
                ];
                $readinessDone = count(array_filter($readinessChecks, fn($c) => $c['done']));
                if ($readinessDone < count($readinessChecks)):
                ?>
                    <div class="dashboard-card" style="padding: 18px 22px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px;">
                        <div>
                            <div style="font-size: 0.9rem; font-weight: 700; color: var(--text-primary);">
                                Account Readiness (<?php echo $readinessDone; ?>/<?php echo count($readinessChecks); ?> complete)
                            </div>
                            <div style="font-size: 0.78rem; color: var(--text-secondary); margin-top: 2px;">
                                Complete these steps so production can book and pay you without delay.
                            </div>
                        </div>
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <?php foreach ($readinessChecks as $rc): ?>
                                <a href="<?php echo htmlspecialchars($rc['href']); ?>" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 11px; border-radius: 9999px; font-size: 0.76rem; font-weight: 700; text-decoration: none; <?php echo $rc['done'] ? 'background: #ecfdf5; color: #15803d; border: 1px solid #bbf7d0;' : 'background: #f8fafc; color: #334155; border: 1px solid #e2e8f0;'; ?>">
                                    <i class="fa-solid <?php echo $rc['done'] ? 'fa-circle-check' : 'fa-circle-dot'; ?>"></i>
                                    <span><?php echo htmlspecialchars($rc['label']); ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- SPOTLIGHT BANNER: NEXT UPCOMING GIG -->
                <?php if ($nextGig): ?>
                    <div class="spotlight-banner">
                        <div style="position: relative; z-index: 2;">
                            <div class="spotlight-badge">
                                <i class="fa-solid fa-bell"></i> Next Scheduled Production Call
                            </div>
                            <h2 class="spotlight-title"><?php echo htmlspecialchars($nextGig['title']); ?></h2>
                            <div class="spotlight-meta">
                                <span><i class="fa-regular fa-calendar"></i> <?php echo date('l, M j, Y', strtotime($nextGig['shoot_date'])); ?></span>
                                <span>&bull;</span>
                                <span style="color: #fca5a5; font-weight: 700;"><i class="fa-solid fa-clock"></i> Call Time: <?php echo htmlspecialchars($nextGig['call_time']); ?></span>
                                <span>&bull;</span>
                                <span><i class="fa-solid fa-location-dot"></i> <?php echo htmlspecialchars($nextGig['location']); ?></span>
                            </div>
                        </div>
                        <div style="position: relative; z-index: 2; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <a href="/download_call_sheet.php?gig_id=<?php echo urlencode($nextGig['id']); ?>" target="_blank" class="btn-save-primary" style="background: #ffffff; color: var(--accent-red); font-weight: 700; box-shadow: 0 4px 14px rgba(0,0,0,0.25);">
                                <i class="fa-solid fa-file-arrow-down"></i> Download Call Sheet
                            </a>
                            <button type="button" class="btn-header-action" onclick="openUploadModal('<?php echo htmlspecialchars($nextGig['id']); ?>', '<?php echo htmlspecialchars(addslashes($nextGig['title'])); ?>')" style="background: rgba(255,255,255,0.15); color: #ffffff; border-color: rgba(255,255,255,0.25);">
                                <i class="fa-solid fa-file-arrow-up"></i> Upload Signed Sheet
                            </button>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- TWO COLUMN LAYOUT: Active Gigs List & Calendar Snapshot -->
                <div class="form-grid-two">
                    
                    <!-- LEFT COLUMN: Upcoming Assigned Shoots -->
                    <div>
                        <div class="dashboard-card">
                            <div class="card-header-row">
                                <div class="card-header-left">
                                    <div class="card-icon-badge">
                                        <i class="fa-solid fa-clapperboard"></i>
                                    </div>
                                    <h2 class="card-title-text">Active &amp; Upcoming Gigs</h2>
                                </div>
                                <a href="/vendor/index.php?section=gigs_assigned" class="btn-header-action">
                                    View All (<?php echo $assignedCount; ?>) <i class="fa-solid fa-arrow-right"></i>
                                </a>
                            </div>

                            <?php if (empty($assignedGigs)): ?>
                                <div style="text-align: center; padding: 32px 16px; color: #64748b;">
                                    <i class="fa-solid fa-film" style="font-size: 2.2rem; color: #cbd5e1; margin-bottom: 12px; display: block;"></i>
                                    No active gigs currently assigned. Update your calendar availability to receive upcoming shoot requests!
                                </div>
                            <?php else: ?>
                                <?php foreach (array_slice($assignedGigs, 0, 2) as $gig): ?>
                                    <div class="gig-item-card">
                                        <div class="gig-top-row">
                                            <div>
                                                <div class="gig-title"><?php echo htmlspecialchars($gig['title']); ?></div>
                                                <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">
                                                    Client: <?php echo htmlspecialchars($gig['client']); ?> &bull; Ref: <?php echo htmlspecialchars($gig['id']); ?>
                                                </div>
                                            </div>
                                            <span class="gig-status-pill <?php echo htmlspecialchars($gig['status']); ?>">
                                                <?php echo ucfirst($gig['status']); ?>
                                            </span>
                                        </div>

                                        <div class="gig-details-grid">
                                            <div>
                                                <div style="font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Call Time</div>
                                                <div style="font-weight: 700; color: var(--accent-red); font-size: 0.95rem; margin-top: 2px;">
                                                    <?php echo htmlspecialchars($gig['call_time']); ?>
                                                </div>
                                            </div>
                                            <div>
                                                <div style="font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Shoot Date</div>
                                                <div style="font-weight: 700; color: #0f172a; font-size: 0.9rem; margin-top: 2px;">
                                                    <?php echo date('M d, Y', strtotime($gig['shoot_date'])); ?>
                                                </div>
                                            </div>
                                            <div>
                                                <div style="font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Rate</div>
                                                <div style="font-weight: 700; color: #15803d; font-size: 0.9rem; margin-top: 2px;">
                                                    <?php echo htmlspecialchars($gig['day_rate'] ?? 'Per SOW'); ?>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="gig-action-toolbar">
                                            <a href="/download_call_sheet.php?gig_id=<?php echo urlencode($gig['id']); ?>" target="_blank" class="btn-save-primary" style="padding: 7px 12px; font-size: 0.8rem;">
                                                <i class="fa-solid fa-download"></i> Call Sheet
                                            </a>
                                            <button type="button" class="btn-header-action" onclick="openUploadModal('<?php echo htmlspecialchars($gig['id']); ?>', '<?php echo htmlspecialchars(addslashes($gig['title'])); ?>')">
                                                <i class="fa-solid fa-upload"></i> Upload Signed Sheet
                                            </button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- RIGHT COLUMN: Calendar Snapshot & Gigs Done Preview -->
                    <div>
                        <div class="dashboard-card">
                            <div class="card-header-row">
                                <div class="card-header-left">
                                    <div class="card-icon-badge" style="background-color: #eff6ff; border-color: #bfdbfe; color: #2563eb;">
                                        <i class="fa-solid fa-calendar-days"></i>
                                    </div>
                                    <h2 class="card-title-text"><?php echo $monthName; ?> Schedule</h2>
                                </div>
                                <a href="/vendor/index.php?section=calendar" class="btn-header-action">
                                    Full Calendar <i class="fa-solid fa-arrow-right"></i>
                                </a>
                            </div>

                            <p style="font-size: 0.86rem; color: #475569; margin-bottom: 16px;">
                                Dates marked in red highlight your assigned production shoots and call times.
                            </p>

                            <!-- Mini Calendar Grid -->
                            <div class="calendar-grid" style="margin-bottom: 20px;">
                                <div class="cal-day-name">Su</div>
                                <div class="cal-day-name">Mo</div>
                                <div class="cal-day-name">Tu</div>
                                <div class="cal-day-name">We</div>
                                <div class="cal-day-name">Th</div>
                                <div class="cal-day-name">Fr</div>
                                <div class="cal-day-name">Sa</div>

                                <?php for ($i = 0; $i < $startDayOfWeek; $i++): ?>
                                    <div class="cal-cell empty"></div>
                                <?php endfor; ?>

                                <?php 
                                for ($d = 1; $d <= $daysInMonth; $d++): 
                                    $cellDate = sprintf('%04d-%02d-%02d', $calendarYear, $calendarMonth, $d);
                                    $hasGigs = !empty($gigsByDate[$cellDate]);
                                    $isToday = ($cellDate === date('Y-m-d'));
                                ?>
                                    <div class="cal-cell <?php echo $isToday ? 'today' : ''; ?>" style="min-height: 52px; padding: 4px;" onclick="window.location.href='/vendor/index.php?section=calendar&selected_date=<?php echo $cellDate; ?>'">
                                        <div class="cal-day-num" style="<?php echo $isToday ? 'color: var(--accent-red); font-weight: 900;' : ''; ?>"><?php echo $d; ?></div>
                                        <?php if ($hasGigs): ?>
                                            <span style="width: 6px; height: 6px; border-radius: 50%; background: var(--accent-red); display: block; margin-top: 4px;" title="Shoot Scheduled"></span>
                                        <?php endif; ?>
                                    </div>
                                <?php endfor; ?>
                            </div>

                            <!-- Gigs Done Mini List -->
                            <div style="border-top: 1px solid #f1f5f9; padding-top: 16px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                                    <span style="font-weight: 700; font-size: 0.92rem; color: #0f172a;">
                                        <i class="fa-solid fa-circle-check" style="color: #10b981;"></i> Recent Completed Gigs (<?php echo $doneCount; ?>)
                                    </span>
                                    <a href="/vendor/index.php?section=gigs_done" style="font-size: 0.78rem; color: var(--accent-red); text-decoration: none; font-weight: 700;">View Archive</a>
                                </div>

                                <?php if (empty($doneGigs)): ?>
                                    <div style="font-size: 0.82rem; color: #64748b;">No completed gigs recorded yet.</div>
                                <?php else: ?>
                                    <?php foreach (array_slice($doneGigs, 0, 2) as $dGig): ?>
                                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 8px 10px; background: #f8fafc; border-radius: 8px; margin-bottom: 8px; border: 1px solid #e2e8f0;">
                                            <div>
                                                <div style="font-weight: 700; font-size: 0.86rem; color: #0f172a;"><?php echo htmlspecialchars($dGig['title']); ?></div>
                                                <div style="font-size: 0.74rem; color: #64748b;"><?php echo date('M d, Y', strtotime($dGig['shoot_date'])); ?> &bull; Wrapped</div>
                                            </div>
                                            <span style="font-size: 0.72rem; font-weight: 700; color: #15803d; background: #dcfce7; padding: 2px 8px; border-radius: 6px;">Done</span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                </div>

            <!-- ========================================================= -->
            <!-- SECTION 2: GIGS ASSIGNED (ACTIVE & UPCOMING)              -->
            <!-- ========================================================= -->
            <?php elseif ($activeSection === 'gigs_assigned'): ?>

                <div style="margin-bottom: 24px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px; margin-bottom: 8px;">
                        <h1 class="section-header-title" style="margin-bottom: 0;">Assigned Production Gigs</h1>
                        <a href="/vendor/index.php?section=calendar" class="btn-save-primary">
                            <i class="fa-solid fa-calendar-days"></i> Open Booking Calendar
                        </a>
                    </div>
                    <p class="section-header-desc" style="margin: 0; max-width: 960px;">
                        All active and confirmed shoot assignments for <strong><?php echo htmlspecialchars($fullName); ?></strong>. Download official call sheets, confirm call times, and upload signed sheets.
                    </p>
                </div>

                <?php if (empty($assignedGigs)): ?>
                    <div class="dashboard-card" style="text-align: center; padding: 48px 24px;">
                        <i class="fa-solid fa-clapperboard" style="font-size: 3rem; color: #cbd5e1; margin-bottom: 16px; display: block;"></i>
                        <h2 style="font-size: 1.25rem; font-weight: 700; color: #0f172a; margin-bottom: 8px;">No Gigs Currently Assigned</h2>
                        <p style="font-size: 0.92rem; color: #64748b; max-width: 480px; margin: 0 auto 20px auto;">
                            You currently have no active shoots assigned. Keep your calendar availability up to date so the production team can book you for upcoming commercial and video projects.
                        </p>
                        <a href="/vendor/index.php?section=calendar" class="btn-save-primary">
                            Set Calendar Availability
                        </a>
                    </div>
                <?php else: ?>
                    <?php foreach ($assignedGigs as $gig): ?>
                        <div class="gig-item-card">
                            <div class="gig-top-row">
                                <div>
                                    <div class="gig-title"><?php echo htmlspecialchars($gig['title']); ?></div>
                                    <div style="font-size: 0.84rem; color: #64748b; margin-top: 4px;">
                                        <strong>Client:</strong> <?php echo htmlspecialchars($gig['client']); ?> &bull; 
                                        <strong>Gig Ref:</strong> <code style="color: var(--accent-red); font-weight: 700;"><?php echo htmlspecialchars($gig['id']); ?></code>
                                    </div>
                                </div>
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <span class="gig-status-pill <?php echo htmlspecialchars($gig['status']); ?>">
                                        <i class="fa-solid fa-circle-dot"></i> <?php echo ucfirst($gig['status']); ?>
                                    </span>
                                </div>
                            </div>

                            <div class="gig-details-grid">
                                <div>
                                    <div style="font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Call Time</div>
                                    <div style="font-weight: 700; color: var(--accent-red); font-size: 1.1rem; margin-top: 2px;">
                                        <?php echo htmlspecialchars($gig['call_time']); ?>
                                    </div>
                                    <div style="font-size: 0.74rem; color: #64748b;">Wrap: <?php echo htmlspecialchars($gig['wrap_time'] ?? '06:00 PM'); ?></div>
                                </div>
                                <div>
                                    <div style="font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Shoot Date</div>
                                    <div style="font-weight: 700; color: #0f172a; font-size: 0.95rem; margin-top: 2px;">
                                        <?php echo date('l, F j, Y', strtotime($gig['shoot_date'])); ?>
                                    </div>
                                    <div style="font-size: 0.74rem; color: #64748b;">Production Day 1 of 1</div>
                                </div>
                                <div>
                                    <div style="font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Role &amp; Rate</div>
                                    <div style="font-weight: 700; color: #0f172a; font-size: 0.95rem; margin-top: 2px;">
                                        <?php echo htmlspecialchars($gig['role']); ?>
                                    </div>
                                    <div style="font-size: 0.74rem; color: #15803d; font-weight: 700;"><?php echo htmlspecialchars($gig['day_rate'] ?? 'Per SOW'); ?></div>
                                </div>
                                <div>
                                    <div style="font-size: 0.72rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Location / Stage</div>
                                    <div style="font-weight: 700; color: #0f172a; font-size: 0.9rem; margin-top: 2px; line-height: 1.4;">
                                        <?php echo htmlspecialchars($gig['location']); ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Notes if any -->
                            <?php if (!empty($gig['notes'])): ?>
                                <div style="background: #fffbeb; border: 1px solid #fef3c7; border-radius: 8px; padding: 10px 14px; font-size: 0.84rem; color: #92400e; margin-bottom: 16px;">
                                    <strong><i class="fa-solid fa-lightbulb"></i> Director Directives:</strong> <?php echo htmlspecialchars($gig['notes']); ?>
                                </div>
                            <?php endif; ?>

                            <!-- Uploaded Call Sheet Status -->
                            <?php if (!empty($gig['uploaded_call_sheet'])): ?>
                                <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 10px 14px; font-size: 0.84rem; color: #166534; margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between;">
                                    <div>
                                        <i class="fa-solid fa-circle-check"></i> <strong>Signed Call Sheet on File:</strong> <?php echo htmlspecialchars($gig['uploaded_call_sheet_name'] ?? 'Signed_CallSheet.pdf'); ?>
                                        <span style="font-size: 0.76rem; color: #15803d; margin-left: 6px;">(Uploaded <?php echo !empty($gig['uploaded_call_sheet_at']) ? date('M d, h:i A', strtotime($gig['uploaded_call_sheet_at'])) : 'Recently'; ?>)</span>
                                    </div>
                                    <a href="<?php echo htmlspecialchars($gig['uploaded_call_sheet']); ?>" target="_blank" style="color: #15803d; font-weight: 700; text-decoration: none;">View File</a>
                                </div>
                            <?php endif; ?>

                            <!-- Action Toolbar -->
                            <div class="gig-action-toolbar">
                                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                                    <!-- 1. Download Call Sheet -->
                                    <a href="/download_call_sheet.php?gig_id=<?php echo urlencode($gig['id']); ?>" target="_blank" class="btn-save-primary">
                                        <i class="fa-solid fa-file-arrow-down"></i> Download Call Sheet
                                    </a>

                                    <!-- 2. Upload Signed Call Sheet / Wrap Report -->
                                    <button type="button" class="btn-header-action" onclick="openUploadModal('<?php echo htmlspecialchars($gig['id']); ?>', '<?php echo htmlspecialchars(addslashes($gig['title'])); ?>')">
                                        <i class="fa-solid fa-file-arrow-up"></i> Upload Signed Sheet
                                    </button>
                                </div>

                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <!-- Confirm Gig (if assigned) -->
                                    <?php if ($gig['status'] === 'assigned'): ?>
                                        <form method="POST" action="/vendor/index.php?section=gigs_assigned" style="margin: 0;">
                                            <input type="hidden" name="action" value="confirm_gig">
                                            <input type="hidden" name="gig_id" value="<?php echo htmlspecialchars($gig['id']); ?>">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                                            <button type="submit" class="btn-header-action green">
                                                <i class="fa-solid fa-check"></i> Confirm Gig
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <!-- Mark as Done -->
                                    <form method="POST" action="/vendor/index.php?section=gigs_assigned" style="margin: 0;" onsubmit="return confirm('Mark this shoot as Wrapped & Done?');">
                                        <input type="hidden" name="action" value="mark_gig_done">
                                        <input type="hidden" name="gig_id" value="<?php echo htmlspecialchars($gig['id']); ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                                        <button type="submit" class="btn-header-action" title="Mark shoot as wrapped">
                                            <i class="fa-solid fa-flag-checkered"></i> Mark as Done
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

            <!-- ========================================================= -->
            <!-- SECTION 3: GIGS DONE (COMPLETED SHOOTS ARCHIVE)           -->
            <!-- ========================================================= -->
            <?php elseif ($activeSection === 'gigs_done'): ?>

                <div class="section-header-bar" style="align-items: center;">
                    <div style="flex: 1; min-width: 260px;">
                        <h1 class="section-header-title">Completed Productions (Gigs Done)</h1>
                        <p class="section-header-desc">
                            Archive of all wrapped productions with rate card, shoot date, call sheets, and direct deposit disbursement records.
                        </p>
                    </div>
                    <button type="button" class="btn-save-primary" onclick="openLogDoneGigModal()">
                        <i class="fa-solid fa-plus"></i> Log Completed Gig
                    </button>
                </div>

                <?php if (empty($doneGigs)): ?>
                    <div class="dashboard-card" style="text-align: center; padding: 48px 24px;">
                        <i class="fa-solid fa-circle-check" style="font-size: 3rem; color: #cbd5e1; margin-bottom: 16px; display: block;"></i>
                        <h2 style="font-size: 1.25rem; font-weight: 700; color: #0f172a; margin-bottom: 8px;">No Completed Gigs in Archive</h2>
                        <p style="font-size: 0.92rem; color: #64748b; max-width: 480px; margin: 0 auto;">
                            Completed productions will be catalogued here once shoot wraps are recorded and deliverables are signed off. Use <strong>Log Completed Gig</strong> above to add one manually.
                        </p>
                    </div>
                <?php else: ?>
                    <div class="dashboard-card" style="padding: 0; overflow: hidden;">
                        <table class="cs-vault-table">
                            <thead>
                                <tr>
                                    <th>Production Title &amp; Client</th>
                                    <th>Shoot Date</th>
                                    <th>Rate Card &amp; Role</th>
                                    <th>Deliverables &amp; Media</th>
                                    <th>Call Sheet</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($doneGigs as $gig):
                                    $displayRate = trim((string)($gig['rate_card'] ?? ($gig['day_rate'] ?? '')));
                                    if ($displayRate === '') {
                                        $displayRate = 'Per SOW';
                                    }
                                ?>
                                    <tr>
                                        <td data-label="Production">
                                            <div style="font-weight: 700; color: #0f172a;"><?php echo htmlspecialchars($gig['title']); ?></div>
                                            <div style="font-size: 0.78rem; color: #64748b; margin-top: 2px;">
                                                Client: <?php echo htmlspecialchars($gig['client']); ?> &bull; Ref: <?php echo htmlspecialchars($gig['id']); ?>
                                            </div>
                                        </td>
                                        <td data-label="Date">
                                            <div style="font-weight: 700; color: #0f172a;"><?php echo date('M d, Y', strtotime($gig['shoot_date'])); ?></div>
                                            <div style="font-size: 0.74rem; color: #64748b;">Wrapped at <?php echo htmlspecialchars($gig['wrap_time'] ?? '06:00 PM'); ?></div>
                                        </td>
                                        <td data-label="Rate Card">
                                            <div style="font-size: 0.86rem; color: #15803d; font-weight: 700;"><?php echo htmlspecialchars($displayRate); ?></div>
                                            <div style="font-size: 0.74rem; color: #64748b; margin-top: 2px;"><?php echo htmlspecialchars($gig['role']); ?></div>
                                        </td>
                                        <td data-label="Deliverables">
                                            <div style="font-size: 0.84rem; font-weight: 700; color: #0f172a;">
                                                <i class="fa-solid fa-cloud-arrow-up" style="color: #2563eb;"></i> <?php echo htmlspecialchars($gig['deliverables_status'] ?? 'Delivered'); ?>
                                            </div>
                                            <?php if (!empty($gig['payment_status'])): ?>
                                                <div style="font-size: 0.74rem; color: #15803d; font-weight: 600;">
                                                    <?php echo htmlspecialchars($gig['payment_status']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td data-label="Call Sheet">
                                            <div style="display: flex; flex-direction: column; gap: 6px; align-items: flex-start;">
                                                <a href="/download_call_sheet.php?gig_id=<?php echo urlencode($gig['id']); ?>" target="_blank" class="btn-header-action" style="font-size: 0.78rem; padding: 6px 10px;">
                                                    <i class="fa-solid fa-file-pdf" style="color: var(--accent-red);"></i> Call Sheet
                                                </a>
                                                <?php if (!empty($gig['uploaded_call_sheet'])): ?>
                                                    <a href="<?php echo htmlspecialchars($gig['uploaded_call_sheet']); ?>" target="_blank" style="font-size: 0.72rem; color: #15803d; font-weight: 700; text-decoration: none;">
                                                        <i class="fa-solid fa-paperclip"></i> Signed Sheet
                                                    </a>
                                                <?php else: ?>
                                                    <button type="button" onclick="openUploadModal('<?php echo htmlspecialchars($gig['id']); ?>', '<?php echo htmlspecialchars(addslashes($gig['title'])); ?>')" style="background: none; border: none; padding: 0; font-size: 0.72rem; color: #2563eb; font-weight: 700; cursor: pointer;">
                                                        <i class="fa-solid fa-file-arrow-up"></i> Attach Call Sheet
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td data-label="Status">
                                            <span style="font-size: 0.72rem; font-weight: 700; background: #dcfce7; color: #15803d; padding: 3px 9px; border-radius: 20px; display: inline-flex; align-items: center; gap: 4px;">
                                                <i class="fa-solid fa-circle-check"></i> Wrapped
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

            <!-- ========================================================= -->
            <!-- SECTION 4: CALENDAR BOOKING & AVAILABILITY                -->
            <!-- ========================================================= -->
            <?php elseif ($activeSection === 'calendar'): ?>

                <div style="margin-bottom: 24px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px; margin-bottom: 8px;">
                        <h1 class="section-header-title" style="margin-bottom: 0;">Calendar Booking &amp; Schedule</h1>
                        <button type="button" class="btn-save-primary" onclick="openAvailabilityModal()">
                            <i class="fa-solid fa-calendar-check"></i> Set Availability Dates
                        </button>
                    </div>
                    <p class="section-header-desc" style="margin: 0; max-width: 960px;">
                        View all scheduled production call dates, manage your contractor availability, and submit booking requests for upcoming commercial shoots.
                    </p>
                </div>

                <div class="dashboard-card">
                    <!-- Calendar Month Nav -->
                    <div class="calendar-header-nav">
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <h2 style="font-size: 1.35rem; font-weight: 700; color: #0f172a; letter-spacing: -0.3px;">
                                <?php echo $monthName; ?>
                            </h2>
                            <span style="font-size: 0.76rem; font-weight: 700; background: #fee2e2; color: var(--accent-red); padding: 3px 8px; border-radius: 6px;">
                                <?php echo $assignedCount; ?> Scheduled Gigs
                            </span>
                        </div>

                        <div style="display: flex; gap: 6px;">
                            <?php 
                            $prevMonth = ($calendarMonth == 1) ? 12 : ($calendarMonth - 1);
                            $prevYear = ($calendarMonth == 1) ? ($calendarYear - 1) : $calendarYear;
                            $nextMonth = ($calendarMonth == 12) ? 1 : ($calendarMonth + 1);
                            $nextYear = ($calendarMonth == 12) ? ($calendarYear + 1) : $calendarYear;
                            ?>
                            <a href="/vendor/index.php?section=calendar&month=<?php echo $prevMonth; ?>&year=<?php echo $prevYear; ?>" class="btn-header-action" title="Previous Month">
                                <i class="fa-solid fa-chevron-left"></i>
                            </a>
                            <a href="/vendor/index.php?section=calendar&month=<?php echo date('n'); ?>&year=<?php echo date('Y'); ?>" class="btn-header-action">
                                Today
                            </a>
                            <a href="/vendor/index.php?section=calendar&month=<?php echo $nextMonth; ?>&year=<?php echo $nextYear; ?>" class="btn-header-action" title="Next Month">
                                <i class="fa-solid fa-chevron-right"></i>
                            </a>
                        </div>
                    </div>

                    <!-- Calendar Grid -->
                    <div class="calendar-grid">
                        <div class="cal-day-name">Sunday</div>
                        <div class="cal-day-name">Monday</div>
                        <div class="cal-day-name">Tuesday</div>
                        <div class="cal-day-name">Wednesday</div>
                        <div class="cal-day-name">Thursday</div>
                        <div class="cal-day-name">Friday</div>
                        <div class="cal-day-name">Saturday</div>

                        <?php for ($i = 0; $i < $startDayOfWeek; $i++): ?>
                            <div class="cal-cell empty"></div>
                        <?php endfor; ?>

                        <?php 
                        for ($d = 1; $d <= $daysInMonth; $d++): 
                            $cellDate = sprintf('%04d-%02d-%02d', $calendarYear, $calendarMonth, $d);
                            $cellGigs = $gigsByDate[$cellDate] ?? [];
                            $isToday = ($cellDate === date('Y-m-d'));
                            $isAvail = in_array($cellDate, $savedAvailDates, true);
                        ?>
                            <div class="cal-cell <?php echo $isToday ? 'today' : ''; ?>" onclick="inspectDateGigs('<?php echo $cellDate; ?>')">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <span class="cal-day-num" style="<?php echo $isToday ? 'color: var(--accent-red); font-weight: 900;' : ''; ?>">
                                        <?php echo $d; ?>
                                    </span>
                                    <?php if ($isAvail): ?>
                                        <span style="font-size: 0.65rem; color: #15803d;" title="Marked Available"><i class="fa-solid fa-check"></i></span>
                                    <?php endif; ?>
                                </div>

                                <div>
                                    <?php foreach ($cellGigs as $cg): ?>
                                        <span class="cal-event-pill <?php echo htmlspecialchars($cg['status']); ?>" title="<?php echo htmlspecialchars($cg['title']); ?> (<?php echo htmlspecialchars($cg['call_time']); ?>)">
                                            <?php echo htmlspecialchars($cg['call_time']); ?> &bull; <?php echo htmlspecialchars($cg['title']); ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>

                <!-- Selected Date Quick Inspector Card (hidden until clicked or if date passed) -->
                <div id="dateInspectorCard" class="dashboard-card" style="display: none;">
                    <div class="card-header-row">
                        <div class="card-header-left">
                            <div class="card-icon-badge">
                                <i class="fa-solid fa-calendar-day"></i>
                            </div>
                            <h2 class="card-title-text" id="inspectorDateTitle">Schedule for Date</h2>
                        </div>
                        <button type="button" class="btn-header-action" onclick="closeDateInspector()">Close</button>
                    </div>
                    <div id="inspectorDateContent" style="font-size: 0.9rem; color: #334155;"></div>
                </div>

            <!-- ========================================================= -->
            <!-- SECTION 5: CALL SHEETS VAULT (CENTRAL VAULT)              -->
            <!-- ========================================================= -->
            <?php elseif ($activeSection === 'call_sheets'): ?>

                <div class="section-header-bar">
                    <div>
                        <h1 class="section-header-title">Call Sheets Repository</h1>
                        <p class="section-header-desc">
                            Direct access to all official studio call sheets, call times, location specs, and signed contractor wrap uploads across all your gigs.
                        </p>
                    </div>
                </div>

                <div class="dashboard-card" style="padding: 0; overflow: hidden;">
                    <table class="cs-vault-table">
                        <thead>
                            <tr>
                                <th>Production Shoot</th>
                                <th>Call Time &amp; Date</th>
                                <th>Director / Producer</th>
                                <th>Studio Call Sheet</th>
                                <th>Signed Vendor Copy</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allVendorGigs as $gig): ?>
                                <tr>
                                    <td data-label="Production">
                                        <div style="font-weight: 700; color: #0f172a;"><?php echo htmlspecialchars($gig['title']); ?></div>
                                        <div style="font-size: 0.76rem; color: #64748b;">Ref: <?php echo htmlspecialchars($gig['id']); ?> &bull; <?php echo htmlspecialchars($gig['location']); ?></div>
                                    </td>
                                    <td data-label="Call Time">
                                        <div style="font-weight: 700; color: var(--accent-red);"><?php echo htmlspecialchars($gig['call_time']); ?></div>
                                        <div style="font-size: 0.74rem; color: #0f172a;"><?php echo date('M d, Y', strtotime($gig['shoot_date'])); ?></div>
                                    </td>
                                    <td data-label="Director">
                                        <div style="font-weight: 700; color: #0f172a; font-size: 0.84rem;"><?php echo htmlspecialchars($gig['director'] ?? 'Oluwatosin Ligali'); ?></div>
                                        <div style="font-size: 0.74rem; color: #64748b;"><?php echo htmlspecialchars($gig['director_phone'] ?? '08027487449'); ?></div>
                                    </td>
                                    <td data-label="Call Sheet">
                                        <a href="/download_call_sheet.php?gig_id=<?php echo urlencode($gig['id']); ?>" target="_blank" class="btn-save-primary" style="padding: 6px 12px; font-size: 0.8rem;">
                                            <i class="fa-solid fa-download"></i> Download PDF
                                        </a>
                                    </td>
                                    <td data-label="Signed Copy">
                                        <?php if (!empty($gig['uploaded_call_sheet'])): ?>
                                            <a href="<?php echo htmlspecialchars($gig['uploaded_call_sheet']); ?>" target="_blank" style="color: #15803d; font-weight: 700; font-size: 0.82rem; text-decoration: none; display: inline-flex; align-items: center; gap: 4px;">
                                                <i class="fa-solid fa-file-check"></i> <?php echo htmlspecialchars($gig['uploaded_call_sheet_name'] ?? 'Signed.pdf'); ?>
                                            </a>
                                        <?php else: ?>
                                            <span style="font-size: 0.76rem; color: #94a3b8; font-style: italic;">Not yet uploaded</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Actions">
                                        <button type="button" class="btn-header-action" onclick="openUploadModal('<?php echo htmlspecialchars($gig['id']); ?>', '<?php echo htmlspecialchars(addslashes($gig['title'])); ?>')">
                                            <i class="fa-solid fa-upload"></i> Upload
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <!-- ========================================================= -->
            <!-- SECTION 6: PROFILE, LEGAL & SECURITY (PRESERVED CLEANLY)  -->
            <!-- ========================================================= -->
            <?php elseif ($activeSection === 'profile'): ?>

                <div class="section-header-bar">
                    <div>
                        <h1 class="section-header-title">Contractor Profile &amp; Contact Details</h1>
                        <p class="section-header-desc">
                            Update your personal contractor information, residential address, emergency contact, and currency preference.
                        </p>
                    </div>
                </div>

                <div class="dashboard-card" style="width: 100%;">
                    <form method="POST" action="/vendor/index.php?section=profile" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="update_profile">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">

                        <!-- Profile Picture & Identity Header -->
                        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 20px; padding: 20px 24px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; margin-bottom: 26px;">
                            <div style="display: flex; align-items: center; gap: 18px;">
                                <div id="vendorProfileAvatarPreview" style="width: 72px; height: 72px; border-radius: 50%; background: var(--accent-red); color: #ffffff; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 1.6rem; flex-shrink: 0; overflow: hidden; border: 3px solid #ffffff; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.12);">
                                    <?php if ($vendorAvatar !== ''): ?>
                                        <img src="<?php echo htmlspecialchars($vendorAvatar); ?>" alt="<?php echo htmlspecialchars($fullName); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                                    <?php else: ?>
                                        <?php echo $userInitial; ?>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <div style="font-size: 1.15rem; font-weight: 700; color: #0f172a;"><?php echo htmlspecialchars($fullName); ?></div>
                                    <div style="font-size: 0.84rem; color: #475569; margin-top: 2px;"><?php echo htmlspecialchars($roleLabel); ?> &bull; <code><?php echo htmlspecialchars($refCode); ?></code></div>
                                    <div style="font-size: 0.76rem; color: #64748b; margin-top: 4px;">JPG, PNG, or WebP (max 5MB)</div>
                                </div>
                            </div>
                            <label class="btn-header-action" style="cursor: pointer;">
                                <i class="fa-solid fa-camera"></i> Change Profile Photo
                                <input type="file" name="vendor_avatar" accept="image/jpeg,image/png,image/webp" style="display: none;" onchange="previewVendorAvatar(this)">
                            </label>
                        </div>

                        <div class="card-header-row">
                            <div class="card-header-left">
                                <div class="card-icon-badge">
                                    <i class="fa-solid fa-address-card"></i>
                                </div>
                                <h2 class="card-title-text">Personal &amp; Contact Information</h2>
                            </div>
                        </div>

                        <div class="form-grid-two">
                            <div class="form-field">
                                <label class="form-label-title">Full Legal Name</label>
                                <input type="text" class="form-input-text" value="<?php echo htmlspecialchars($fullName); ?>" disabled style="background: #f1f5f9; cursor: not-allowed;">
                            </div>
                            <div class="form-field">
                                <label class="form-label-title">Email Address</label>
                                <input type="email" class="form-input-text" value="<?php echo htmlspecialchars($email); ?>" disabled style="background: #f1f5f9; cursor: not-allowed;">
                            </div>
                            <div class="form-field">
                                <label class="form-label-title">Phone Number *</label>
                                <input type="tel" name="phone" class="form-input-text" value="<?php echo htmlspecialchars($phone); ?>" required>
                            </div>
                            <div class="form-field">
                                <label class="form-label-title">Preferred Currency</label>
                                <select name="currency" class="form-input-text">
                                    <option value="USD" <?php echo (($vendor['currency'] ?? '') === 'USD') ? 'selected' : ''; ?>>USD ($ - United States Dollar)</option>
                                    <option value="NGN" <?php echo (($vendor['currency'] ?? '') === 'NGN') ? 'selected' : ''; ?>>NGN (₦ - Nigerian Naira)</option>
                                    <option value="GBP" <?php echo (($vendor['currency'] ?? '') === 'GBP') ? 'selected' : ''; ?>>GBP (£ - British Pound)</option>
                                    <option value="EUR" <?php echo (($vendor['currency'] ?? '') === 'EUR') ? 'selected' : ''; ?>>EUR (€ - Euro)</option>
                                    <option value="CAD" <?php echo (($vendor['currency'] ?? '') === 'CAD') ? 'selected' : ''; ?>>CAD ($ - Canadian Dollar)</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-field">
                            <label class="form-label-title">Street Address *</label>
                            <input type="text" name="street_address" class="form-input-text" value="<?php echo htmlspecialchars($streetAddress); ?>" required>
                        </div>

                        <div style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 14px; margin-bottom: 24px;">
                            <div>
                                <label class="form-label-title">City</label>
                                <input type="text" name="city" class="form-input-text" value="<?php echo htmlspecialchars($city); ?>">
                            </div>
                            <div>
                                <label class="form-label-title">State</label>
                                <input type="text" name="state" class="form-input-text" value="<?php echo htmlspecialchars($state); ?>">
                            </div>
                            <div>
                                <label class="form-label-title">ZIP</label>
                                <input type="text" name="zip" class="form-input-text" value="<?php echo htmlspecialchars($zip); ?>">
                            </div>
                        </div>

                        <div class="card-header-row" style="margin-top: 24px; padding-top: 18px; border-top: 1px solid #f1f5f9;">
                            <div class="card-header-left">
                                <div class="card-icon-badge">
                                    <i class="fa-solid fa-phone-volume"></i>
                                </div>
                                <h2 class="card-title-text">Emergency Contact Information</h2>
                            </div>
                        </div>

                        <div class="form-grid-two">
                            <div class="form-field">
                                <label class="form-label-title">Contact Name</label>
                                <input type="text" name="emergency_name" class="form-input-text" value="<?php echo htmlspecialchars($emergencyName); ?>">
                            </div>
                            <div class="form-field">
                                <label class="form-label-title">Relationship</label>
                                <input type="text" name="emergency_relationship" class="form-input-text" value="<?php echo htmlspecialchars($emergencyRel); ?>">
                            </div>
                        </div>

                        <div class="form-field">
                            <label class="form-label-title">Emergency Phone Number</label>
                            <input type="tel" name="emergency_phone" class="form-input-text" value="<?php echo htmlspecialchars($emergencyPhone); ?>">
                        </div>

                        <div style="margin-top: 20px; display: flex; justify-content: flex-end; gap: 12px;">
                            <a href="/vendor/index.php" class="btn-header-action">Cancel</a>
                            <button type="submit" class="btn-save-primary">
                                <i class="fa-solid fa-floppy-disk"></i> Save Profile Details
                            </button>
                        </div>
                    </form>
                </div>

            <?php elseif ($activeSection === 'legal'): ?>

                <div class="section-header-bar">
                    <div>
                        <h1 class="section-header-title">Executed Legal Agreements &amp; NDA</h1>
                        <p class="section-header-desc">
                            Review and download your fully counter-signed Master Services Agreement, Non-Disclosure Agreement, and Workplace Policies.
                        </p>
                    </div>
                    <a href="<?php echo htmlspecialchars($downloadUrl); ?>" target="_blank" class="btn-save-primary">
                        <i class="fa-solid fa-download"></i> Download Counter-Signed PDF
                    </a>
                </div>

                <div class="dashboard-card">
                    <div class="card-header-row">
                        <div class="card-header-left">
                            <div class="card-icon-badge">
                                <i class="fa-solid fa-file-contract"></i>
                            </div>
                            <h2 class="card-title-text">Digital Document Vault</h2>
                        </div>
                        <span style="font-size: 0.8rem; font-weight: 700; background: #dcfce7; color: #15803d; padding: 4px 10px; border-radius: 8px;">
                            <i class="fa-solid fa-circle-check"></i> Legally Binding Execution
                        </span>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; margin-bottom: 20px; flex-wrap: wrap; gap: 14px;">
                        <div style="display: flex; align-items: center; gap: 14px;">
                            <div style="width: 44px; height: 44px; border-radius: 10px; background: #fee2e2; color: var(--accent-red); display: flex; align-items: center; justify-content: center; font-size: 1.3rem;">
                                <i class="fa-solid fa-file-pdf"></i>
                            </div>
                            <div>
                                <div style="font-weight: 700; font-size: 1rem; color: #0f172a;">Master Services Agreement &amp; Non-Disclosure Agreement</div>
                                <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Signed on <?php echo htmlspecialchars($sigDate); ?> &bull; Ref: <?php echo htmlspecialchars($refCode); ?></div>
                            </div>
                        </div>
                    </div>

                    <div style="display: flex; flex-direction: column; gap: 14px; font-size: 0.9rem; color: #334155; line-height: 1.6;">
                        <div><strong>1. Intellectual Property Ownership:</strong> You are engaged as an independent contractor, not an employee. All work product, including raw and edited media, is assigned to Henad Innovations and Global Services LLC DBA Falhenmedia and Productions upon creation. You retain no license or ownership rights.</div>
                        <div><strong>2. Comprehensive Non-Disclosure Agreement (NDA):</strong> Strictest confidentiality regarding unreleased client media, call-sheets, production schedules, and proprietary creative assets.</div>
                        <div><strong>3. Compensation &amp; Indemnification:</strong> Compensation is outlined in individual SOWs. You agree to indemnify Henad Innovations and Global Services LLC DBA Falhenmedia and Productions against claims arising from your negligence or breach of this Agreement.</div>
                    </div>
                </div>

            <?php elseif ($activeSection === 'payouts'): ?>

                <div class="section-header-bar">
                    <div>
                        <h1 class="section-header-title">Direct Deposit &amp; Payout Settings</h1>
                        <p class="section-header-desc">
                            Manage your contractor payment preferences and view your secure Stripe Connect direct deposit integration.
                        </p>
                    </div>
                </div>

                <div class="dashboard-card">
                    <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 12px; padding: 20px; display: flex; gap: 16px; align-items: flex-start; margin-bottom: 20px;">
                        <div style="width: 44px; height: 44px; border-radius: 10px; background: #dcfce7; color: #16a34a; display: flex; align-items: center; justify-content: center; font-size: 1.3rem; flex-shrink: 0;">
                            <i class="fa-solid fa-shield-check"></i>
                        </div>
                        <div>
                            <h2 style="font-weight: 700; color: #15803d; font-size: 1.05rem; margin-bottom: 4px;">Bank-Grade Direct Deposit via Stripe Connect</h2>
                            <p style="color: #166534; font-size: 0.88rem; line-height: 1.6;">
                                No bank account or routing numbers are stored directly on our servers. When projects and Statements of Work (SOWs) are wrapped, Falhen Productions initiates a tokenized direct deposit payout via <strong>Stripe Connect</strong> with 256-bit encryption.
                            </p>
                        </div>
                    </div>

                    <div class="form-grid-two">
                        <div>
                            <div style="font-size: 0.74rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Preferred Currency</div>
                            <div style="font-weight: 700; color: #0f172a; font-size: 1rem; margin-top: 2px;"><?php echo htmlspecialchars($vendor['currency'] ?? 'USD'); ?></div>
                        </div>
                        <div>
                            <div style="font-size: 0.74rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Direct Deposit Status</div>
                            <div style="font-weight: 700; color: #15803d; font-size: 1rem; margin-top: 2px;">
                                <i class="fa-solid fa-circle-check"></i> Stripe Connect Verified
                            </div>
                        </div>
                    </div>
                </div>

            <?php elseif ($activeSection === 'security'): ?>

                <div class="section-header-bar">
                    <div>
                        <h1 class="section-header-title">Security &amp; Portal Password</h1>
                        <p class="section-header-desc">
                            Set or change your personal vendor portal password for signing in with your email and password.
                        </p>
                    </div>
                </div>

                <div class="dashboard-card" style="max-width: 600px;">
                    <div class="card-header-row">
                        <div class="card-header-left">
                            <div class="card-icon-badge">
                                <i class="fa-solid fa-lock"></i>
                            </div>
                            <h2 class="card-title-text">Personal Portal Password</h2>
                        </div>
                    </div>

                    <p style="font-size: 0.88rem; color: #475569; margin-bottom: 20px; line-height: 1.5;">
                        You can set a personal password to sign in to the Vendor Portal using your email and password, or you can continue logging in using your assigned Reference Code (<strong><?php echo htmlspecialchars($refCode); ?></strong>).
                    </p>

                    <form method="POST" action="/vendor/index.php?section=security">
                        <input type="hidden" name="action" value="change_password">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">

                        <div class="form-field">
                            <label class="form-label-title" for="new_password">New Password</label>
                            <input type="password" name="new_password" id="new_password" class="form-input-text" placeholder="Minimum 6 characters" minlength="6" required>
                        </div>

                        <div class="form-field">
                            <label class="form-label-title" for="confirm_password">Confirm New Password</label>
                            <input type="password" name="confirm_password" id="confirm_password" class="form-input-text" placeholder="Re-enter new password" minlength="6" required>
                        </div>

                        <button type="submit" class="btn-save-primary">
                            <i class="fa-solid fa-shield-check"></i> Save Personal Password
                        </button>
                    </form>
                </div>

            <?php endif; ?>

        </div>

        <footer class="main-content-footer">
            <span>&copy; <?php echo date('Y'); ?> Henad Innovations &amp; Global Services LLC</span>
            <span style="font-weight: 600; color: var(--text-muted);">Version 1.0.0</span>
        </footer>

        <!-- MOBILE BOTTOM NAVIGATION (Ergonomic Thumb-Zone Navigation) -->
        <nav class="mobile-bottom-nav" id="mobileBottomNav" aria-label="Mobile Navigation">
            <div class="mobile-bottom-nav-inner">
                <a href="/vendor/index.php?section=dashboard" class="mobile-nav-item <?php echo ($activeSection === 'dashboard') ? 'active' : ''; ?>">
                    <i class="fa-solid fa-gauge-high"></i>
                    <span>Overview</span>
                </a>
                <a href="/vendor/index.php?section=gigs_assigned" class="mobile-nav-item <?php echo ($activeSection === 'gigs_assigned') ? 'active' : ''; ?>">
                    <i class="fa-solid fa-clapperboard"></i>
                    <span>Gigs</span>
                    <?php if ($assignedCount > 0): ?>
                        <span class="mobile-nav-badge"><?php echo $assignedCount; ?></span>
                    <?php endif; ?>
                </a>
                <a href="/vendor/index.php?section=calendar" class="mobile-nav-item <?php echo ($activeSection === 'calendar') ? 'active' : ''; ?>">
                    <i class="fa-solid fa-calendar-days"></i>
                    <span>Schedule</span>
                </a>
                <a href="/vendor/index.php?section=call_sheets" class="mobile-nav-item <?php echo ($activeSection === 'call_sheets') ? 'active' : ''; ?>">
                    <i class="fa-solid fa-file-pdf"></i>
                    <span>Sheets</span>
                    <?php if ($totalGigsCount > 0): ?>
                        <span class="mobile-nav-badge" style="background: #9333ea;"><?php echo $totalGigsCount; ?></span>
                    <?php endif; ?>
                </a>
                <button type="button" class="mobile-nav-item" onclick="toggleMobileSidebar()" aria-label="Open Sidebar Menu">
                    <i class="fa-solid fa-bars-staggered"></i>
                    <span>Menu</span>
                </button>
            </div>
        </nav>
    </main>

    <!-- MODAL 1: UPLOAD SIGNED CALL SHEET / WRAP REPORT -->
    <div id="uploadCallSheetModal" class="modal-overlay">
        <div class="modal-dialog">
            <button type="button" class="modal-close-btn" onclick="closeUploadModal()" aria-label="Close modal">
                <i class="fa-solid fa-xmark"></i>
            </button>
            <h2 style="font-size: 1.35rem; font-weight: 700; color: #0f172a; margin-bottom: 6px;">
                Upload Signed Call Sheet / Wrap Report
            </h2>
            <p id="modalGigTitleDesc" style="font-size: 0.86rem; color: #64748b; margin-bottom: 20px;">
                Attach your signed physical or electronic call sheet, crew sign-in sheet, or shoot wrap report.
            </p>

            <form method="POST" action="/vendor/index.php?section=<?php echo htmlspecialchars($activeSection); ?>" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload_call_sheet">
                <input type="hidden" name="gig_id" id="modalUploadGigId" value="">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">

                <div class="form-field">
                    <label class="form-label-title">Select Call Sheet Document (PDF, DOCX, JPG, PNG)</label>
                    <input type="file" name="call_sheet_file" class="form-input-text" accept=".pdf,.docx,.doc,.jpg,.jpeg,.png" required>
                    <div style="font-size: 0.75rem; color: #64748b; margin-top: 4px;">Max file size: 15MB. Ensure signatures or shoot wrap logs are clearly legible.</div>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 12px; margin-top: 24px;">
                    <button type="button" class="btn-header-action" onclick="closeUploadModal()">Cancel</button>
                    <button type="submit" class="btn-save-primary">
                        <i class="fa-solid fa-cloud-arrow-up"></i> Upload &amp; Submit Document
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 2: SET CALENDAR AVAILABILITY -->
    <div id="availabilityModal" class="modal-overlay">
        <div class="modal-dialog">
            <button type="button" class="modal-close-btn" onclick="closeAvailabilityModal()" aria-label="Close modal">
                <i class="fa-solid fa-xmark"></i>
            </button>
            <h2 style="font-size: 1.35rem; font-weight: 700; color: #0f172a; margin-bottom: 6px;">
                Set Calendar Availability
            </h2>
            <p style="font-size: 0.86rem; color: #64748b; margin-bottom: 20px;">
                Declare your available dates for upcoming commercial and production shoots.
            </p>

            <form method="POST" action="/vendor/index.php?section=calendar">
                <input type="hidden" name="action" value="save_availability">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">

                <div class="form-field" style="position: relative;">
                    <label class="form-label-title">Available Dates</label>
                    <input type="hidden" name="available_dates" id="availDatesHiddenInput" value="<?php echo htmlspecialchars(implode(',', $savedAvailDates)); ?>">
                    <button type="button" id="availCalTrigger" onclick="toggleAvailCalendarDropdown(event)" class="form-input-text" style="display: flex; align-items: center; justify-content: space-between; cursor: pointer; text-align: left; background: #ffffff;">
                        <span id="availCalTriggerText" style="color: #0f172a; font-weight: 500;">
                            <?php echo !empty($savedAvailDates) ? (count($savedAvailDates) . ' date(s) selected') : 'Select available dates from calendar...'; ?>
                        </span>
                        <i class="fa-regular fa-calendar-days" style="color: #dc2626;"></i>
                    </button>

                    <!-- Interactive Dropdown Calendar -->
                    <div id="availCalendarDropdown" style="display: none; margin-top: 8px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px;">
                            <button type="button" onclick="shiftAvailCalMonth(-1)" style="border: 1px solid #e2e8f0; background: #f8fafc; border-radius: 6px; width: 30px; height: 30px; cursor: pointer; color: #334155;">
                                <i class="fa-solid fa-chevron-left"></i>
                            </button>
                            <div id="availCalMonthTitle" style="font-weight: 700; font-size: 0.92rem; color: #0f172a;"></div>
                            <button type="button" onclick="shiftAvailCalMonth(1)" style="border: 1px solid #e2e8f0; background: #f8fafc; border-radius: 6px; width: 30px; height: 30px; cursor: pointer; color: #334155;">
                                <i class="fa-solid fa-chevron-right"></i>
                            </button>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px; text-align: center; font-size: 0.72rem; font-weight: 700; color: #94a3b8; margin-bottom: 6px;">
                            <span>Su</span><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span>
                        </div>
                        <div id="availCalGrid" style="display: grid; grid-template-columns: repeat(7, 1fr); gap: 4px;"></div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 10px; padding-top: 8px; border-top: 1px solid #f1f5f9;">
                            <button type="button" onclick="clearAvailSelectedDates()" style="background: none; border: none; color: #64748b; font-size: 0.78rem; font-weight: 600; cursor: pointer;">Clear All</button>
                            <button type="button" onclick="closeAvailCalendarDropdown()" style="background: #0f172a; color: #ffffff; border: none; border-radius: 6px; padding: 5px 12px; font-size: 0.78rem; font-weight: 700; cursor: pointer;">Done</button>
                        </div>
                    </div>

                    <div id="availSelectedChips" style="display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px;"></div>
                </div>

                <?php $savedAvailType = $vendorAvailability['availability_type'] ?? 'Fully'; ?>
                <div class="form-field">
                    <label class="form-label-title" for="availabilityTypeSelect">Availability Type</label>
                    <select name="availability_type" id="availabilityTypeSelect" class="form-input-text" style="cursor: pointer;">
                        <option value="Fully" <?php echo ($savedAvailType === 'Fully') ? 'selected' : ''; ?>>Fully</option>
                        <option value="Partially" <?php echo ($savedAvailType === 'Partially') ? 'selected' : ''; ?>>Partially</option>
                        <option value="Confirm with me first" <?php echo ($savedAvailType === 'Confirm with me first') ? 'selected' : ''; ?>>Confirm with me first</option>
                    </select>
                </div>

                <div class="form-field">
                    <label class="form-label-title">Schedule Notes &amp; Gear Preferences</label>
                    <textarea name="availability_notes" class="form-input-text" rows="3" placeholder="e.g. Available for weekend shoots. Operating Sony FX6 package."><?php echo htmlspecialchars($vendorAvailability['notes'] ?? ''); ?></textarea>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 12px; margin-top: 24px;">
                    <button type="button" class="btn-header-action" onclick="closeAvailabilityModal()">Cancel</button>
                    <button type="submit" class="btn-save-primary">
                        <i class="fa-solid fa-floppy-disk"></i> Save Availability
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: LOG COMPLETED GIG (RATE CARD, DATE, CALL SHEET) -->
    <div id="logCompletedGigModal" class="modal-overlay">
        <div class="modal-dialog">
            <button type="button" class="modal-close-btn" onclick="closeLogDoneGigModal()" aria-label="Close modal">
                <i class="fa-solid fa-xmark"></i>
            </button>
            <h2 style="font-size: 1.35rem; font-weight: 700; color: #0f172a; margin-bottom: 6px;">
                Log Completed Gig
            </h2>
            <p style="font-size: 0.86rem; color: #64748b; margin-bottom: 20px;">
                Record a wrapped production with your agreed rate card, shoot date, and call sheet.
            </p>

            <form method="POST" action="/vendor/index.php?section=gigs_done" enctype="multipart/form-data">
                <input type="hidden" name="action" value="log_completed_gig">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">

                <div class="form-field">
                    <label class="form-label-title">Production Title *</label>
                    <input type="text" name="title" class="form-input-text" required placeholder="e.g. Brand Commercial Shoot">
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="form-field">
                        <label class="form-label-title">Client</label>
                        <input type="text" name="client" class="form-input-text" value="Falhen Productions" placeholder="Client name">
                    </div>
                    <div class="form-field">
                        <label class="form-label-title">Shoot Date *</label>
                        <input type="date" name="shoot_date" class="form-input-text" required value="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="form-field">
                        <label class="form-label-title">Rate Card *</label>
                        <input type="text" name="rate_card" class="form-input-text" required placeholder="e.g. $500 / day or ₦150,000">
                    </div>
                    <div class="form-field">
                        <label class="form-label-title">Role</label>
                        <input type="text" name="role" class="form-input-text" value="<?php echo htmlspecialchars($roleLabel); ?>">
                    </div>
                </div>

                <div class="form-field">
                    <label class="form-label-title">Call Sheet (PDF, DOCX, JPG, PNG)</label>
                    <input type="file" name="call_sheet_file" class="form-input-text" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" style="padding: 8px; background: #f8fafc;">
                </div>

                <div class="form-field">
                    <label class="form-label-title">Wrap Notes / Deliverables</label>
                    <textarea name="notes" class="form-input-text" rows="2" placeholder="Optional wrap notes or deliverable links..."></textarea>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 12px; margin-top: 22px;">
                    <button type="button" class="btn-header-action" onclick="closeLogDoneGigModal()">Cancel</button>
                    <button type="submit" class="btn-save-primary">
                        <i class="fa-solid fa-floppy-disk"></i> Save Completed Gig
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- JAVASCRIPT LOGIC -->
    <script>
        function toggleMobileSidebar() {
            const sidebar = document.getElementById('vendorSidebar');
            const backdrop = document.getElementById('sidebarBackdrop');
            if (sidebar && backdrop) {
                sidebar.classList.toggle('open');
                backdrop.classList.toggle('open');
            }
        }

        function toggleAvatarDropdown(event) {
            event.stopPropagation();
            const menu = document.getElementById('vendorAvatarDropdown');
            if (menu) {
                menu.style.display = (menu.style.display === 'block') ? 'none' : 'block';
            }
        }

        document.addEventListener('click', function(e) {
            const menu = document.getElementById('vendorAvatarDropdown');
            if (menu && !e.target.closest('#vendorAvatarBtn')) {
                menu.style.display = 'none';
            }
        });

        function copyRef(text) {
            navigator.clipboard.writeText(text).then(() => {
                alert('Reference Code ' + text + ' copied to clipboard!');
            }).catch(() => {
                prompt('Copy reference code:', text);
            });
        }

        function previewVendorAvatar(input) {
            if (!input || !input.files || !input.files[0]) return;
            const reader = new FileReader();
            reader.onload = function(e) {
                const box = document.getElementById('vendorProfileAvatarPreview');
                if (box) {
                    box.innerHTML = '<img src="' + e.target.result + '" alt="Profile Preview" style="width:100%;height:100%;object-fit:cover;">';
                }
            };
            reader.readAsDataURL(input.files[0]);
        }

        function openUploadModal(gigId, gigTitle) {
            document.getElementById('modalUploadGigId').value = gigId;
            document.getElementById('modalGigTitleDesc').innerText = 'Attach your signed call sheet or shoot wrap report for: ' + gigTitle;
            document.getElementById('uploadCallSheetModal').classList.add('active');
        }

        function closeUploadModal() {
            document.getElementById('uploadCallSheetModal').classList.remove('active');
        }

        function openLogDoneGigModal() {
            const m = document.getElementById('logCompletedGigModal');
            if (m) m.classList.add('active');
        }

        function closeLogDoneGigModal() {
            const m = document.getElementById('logCompletedGigModal');
            if (m) m.classList.remove('active');
        }

        function openAvailabilityModal() {
            document.getElementById('availabilityModal').classList.add('active');
            renderAvailSelectedChips();
            renderAvailCalendarGrid();
        }

        function closeAvailabilityModal() {
            closeAvailCalendarDropdown();
            document.getElementById('availabilityModal').classList.remove('active');
        }

        // Interactive Dropdown Multi-Date Calendar Picker
        let availSelectedDates = <?php echo json_encode(array_values($savedAvailDates)); ?>;
        let availCalViewDate = new Date();

        function toggleAvailCalendarDropdown(e) {
            if (e) e.stopPropagation();
            const dd = document.getElementById('availCalendarDropdown');
            if (!dd) return;
            const isOpen = dd.style.display === 'block';
            dd.style.display = isOpen ? 'none' : 'block';
            if (!isOpen) renderAvailCalendarGrid();
        }

        function closeAvailCalendarDropdown() {
            const dd = document.getElementById('availCalendarDropdown');
            if (dd) dd.style.display = 'none';
        }

        function shiftAvailCalMonth(delta) {
            availCalViewDate = new Date(availCalViewDate.getFullYear(), availCalViewDate.getMonth() + delta, 1);
            renderAvailCalendarGrid();
        }

        function toggleAvailDate(isoDate) {
            const idx = availSelectedDates.indexOf(isoDate);
            if (idx >= 0) {
                availSelectedDates.splice(idx, 1);
            } else {
                availSelectedDates.push(isoDate);
                availSelectedDates.sort();
            }
            syncAvailDatesInput();
            renderAvailCalendarGrid();
            renderAvailSelectedChips();
        }

        function clearAvailSelectedDates() {
            availSelectedDates = [];
            syncAvailDatesInput();
            renderAvailCalendarGrid();
            renderAvailSelectedChips();
        }

        function syncAvailDatesInput() {
            const hidden = document.getElementById('availDatesHiddenInput');
            if (hidden) hidden.value = availSelectedDates.join(',');
            const label = document.getElementById('availCalTriggerText');
            if (label) {
                label.innerText = availSelectedDates.length > 0
                    ? availSelectedDates.length + ' date(s) selected'
                    : 'Select available dates from calendar...';
            }
        }

        function renderAvailSelectedChips() {
            const wrap = document.getElementById('availSelectedChips');
            if (!wrap) return;
            wrap.innerHTML = '';
            availSelectedDates.forEach(d => {
                const chip = document.createElement('span');
                chip.style.cssText = 'display:inline-flex;align-items:center;gap:6px;background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;border-radius:9999px;padding:3px 10px;font-size:0.76rem;font-weight:700;';
                chip.innerHTML = '<span>' + d + '</span><button type="button" onclick="toggleAvailDate(\'' + d + '\')" style="background:none;border:none;color:#b91c1c;cursor:pointer;font-weight:800;padding:0;line-height:1;">&times;</button>';
                wrap.appendChild(chip);
            });
            syncAvailDatesInput();
        }

        function renderAvailCalendarGrid() {
            const titleEl = document.getElementById('availCalMonthTitle');
            const gridEl = document.getElementById('availCalGrid');
            if (!titleEl || !gridEl) return;

            const y = availCalViewDate.getFullYear();
            const m = availCalViewDate.getMonth();
            const monthNames = ['January','February','March','April','May','June','July','August','September','October','November','December'];
            titleEl.innerText = monthNames[m] + ' ' + y;

            const firstDay = new Date(y, m, 1).getDay();
            const daysInMonth = new Date(y, m + 1, 0).getDate();
            gridEl.innerHTML = '';

            for (let i = 0; i < firstDay; i++) {
                gridEl.appendChild(document.createElement('span'));
            }
            for (let day = 1; day <= daysInMonth; day++) {
                const mm = String(m + 1).padStart(2, '0');
                const dd = String(day).padStart(2, '0');
                const iso = y + '-' + mm + '-' + dd;
                const isSelected = availSelectedDates.includes(iso);
                const bookedGigs = (typeof gigsByDateMap !== 'undefined' && gigsByDateMap[iso]) ? gigsByDateMap[iso] : [];
                const isBooked = bookedGigs.length > 0;

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.innerText = day;
                if (isBooked) {
                    btn.title = 'Booked shoot: ' + bookedGigs.map(g => g.title).join(', ');
                }
                btn.style.cssText = isSelected
                    ? 'height:32px;border-radius:8px;border:1px solid #dc2626;background:#dc2626;color:#ffffff;font-weight:700;font-size:0.8rem;cursor:pointer;'
                    : (isBooked
                        ? 'height:32px;border-radius:8px;border:1px dashed #f59e0b;background:#fffbeb;color:#92400e;font-weight:700;font-size:0.8rem;cursor:pointer;'
                        : 'height:32px;border-radius:8px;border:1px solid #e2e8f0;background:#ffffff;color:#0f172a;font-weight:600;font-size:0.8rem;cursor:pointer;');
                btn.onclick = function(ev) {
                    ev.stopPropagation();
                    if (isBooked && !isSelected && !confirm('You already have a scheduled shoot on ' + iso + '. Mark this date available anyway?')) {
                        return;
                    }
                    toggleAvailDate(iso);
                };
                gridEl.appendChild(btn);
            }
        }

        document.addEventListener('click', function(ev) {
            const dd = document.getElementById('availCalendarDropdown');
            const trig = document.getElementById('availCalTrigger');
            if (dd && dd.style.display === 'block' && !dd.contains(ev.target) && trig && !trig.contains(ev.target)) {
                closeAvailCalendarDropdown();
            }
        });

        document.addEventListener('DOMContentLoaded', renderAvailSelectedChips);

        // Calendar Inspector
        const gigsByDateMap = <?php echo json_encode($gigsByDate); ?>;
        const currentVendorRef = <?php echo json_encode($vendorRef); ?>;
        const vendorCsrfToken = <?php echo json_encode($csrfToken); ?>;
        function inspectDateGigs(dateStr) {
            const inspector = document.getElementById('dateInspectorCard');
            const titleEl = document.getElementById('inspectorDateTitle');
            const contentEl = document.getElementById('inspectorDateContent');

            if (!inspector || !contentEl) return;

            titleEl.innerText = 'Production Schedule for ' + dateStr;
            const gigs = gigsByDateMap[dateStr] || [];

            if (gigs.length === 0) {
                contentEl.innerHTML = '<div style="padding: 12px 0; color: #64748b;"><i class="fa-regular fa-calendar"></i> No shoots currently scheduled on this date. You are marked available for studio bookings.</div>';
            } else {
                let html = '<div style="display: flex; flex-direction: column; gap: 12px;">';
                gigs.forEach(g => {
                    const isOpen = (g.status === 'open' || !g.assigned_to_ref);
                    const applicants = Array.isArray(g.applicants) ? g.applicants : [];
                    const hasApplied = applicants.some(a => (a.ref || '').toLowerCase() === currentVendorRef.toLowerCase());
                    const actionHtml = isOpen
                        ? (hasApplied
                            ? '<span style="background:#ecfdf5;color:#15803d;border:1px solid #bbf7d0;padding:6px 12px;border-radius:8px;font-size:0.8rem;font-weight:700;"><i class="fa-solid fa-circle-check"></i> Applied</span>'
                            : `<form method="POST" action="/vendor/index.php?section=calendar" style="margin:0;"><input type="hidden" name="action" value="apply_for_gig"><input type="hidden" name="gig_id" value="${g.id}"><input type="hidden" name="csrf_token" value="${vendorCsrfToken}"><button type="submit" class="btn-save-primary" style="padding:7px 14px;font-size:0.8rem;"><i class="fa-solid fa-hand-pointer"></i> Apply for Gig</button></form>`)
                        : `<a href="/download_call_sheet.php?gig_id=${encodeURIComponent(g.id)}" target="_blank" class="btn-save-primary" style="padding: 6px 12px; font-size: 0.78rem;">Call Sheet</a>`;
                    html += `
                        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                            <div>
                                <div style="font-weight: 700; font-size: 0.95rem; color: #0f172a;">${g.title}</div>
                                <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Call Time: <strong style="color: #dc2626;">${g.call_time}</strong> &bull; Location: ${g.location}</div>
                            </div>
                            ${actionHtml}
                        </div>
                    `;
                });
                html += '</div>';
                contentEl.innerHTML = html;
            }

            inspector.style.display = 'block';
            inspector.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        function closeDateInspector() {
            const inspector = document.getElementById('dateInspectorCard');
            if (inspector) inspector.style.display = 'none';
        }

        // ==========================================
        // Progressive Web App (PWA) Client Logic
        // ==========================================
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function() {
                navigator.serviceWorker.register('/vendor/sw.js', { scope: '/vendor/' })
                    .then(function(reg) {
                        console.log('Falhen Vendor PWA Service Worker active:', reg.scope);
                    })
                    .catch(function(err) {
                        console.warn('Falhen Vendor PWA Service Worker registration error:', err);
                    });
            });
        }

        let deferredPwaPrompt = null;
        const pwaBanner = document.getElementById('pwaInstallBanner');
        const btnPwaInstall = document.getElementById('btnPwaInstall');
        const btnPwaDismiss = document.getElementById('btnPwaDismiss');

        window.addEventListener('beforeinstallprompt', function(e) {
            e.preventDefault();
            deferredPwaPrompt = e;
            if (!sessionStorage.getItem('pwa_banner_dismissed') && pwaBanner) {
                pwaBanner.style.display = 'flex';
            }
        });

        if (btnPwaInstall) {
            btnPwaInstall.addEventListener('click', async function() {
                if (!deferredPwaPrompt) return;
                deferredPwaPrompt.prompt();
                const choiceResult = await deferredPwaPrompt.userChoice;
                if (choiceResult.outcome === 'accepted') {
                    console.log('User installed Falhen Vendor PWA');
                }
                deferredPwaPrompt = null;
                if (pwaBanner) pwaBanner.style.display = 'none';
            });
        }

        if (btnPwaDismiss) {
            btnPwaDismiss.addEventListener('click', function() {
                if (pwaBanner) pwaBanner.style.display = 'none';
                sessionStorage.setItem('pwa_banner_dismissed', '1');
            });
        }

        window.addEventListener('appinstalled', function() {
            if (pwaBanner) pwaBanner.style.display = 'none';
            deferredPwaPrompt = null;
        });
    </script>
</body>
</html>
