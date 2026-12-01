<?php
/**
 * api/admin-inquiries.php
 * Falhen Productions — Admin AJAX Endpoint for Inquiries & Team Assignment
 * - Read full inquiry details + assignment audit trail
 * - Assign / reassign inquiry to a team member & dispatch Daylight/Noir email copy
 * - Update status (`new`, `in_review`, `contacted`, `quoted`, `archived`) & internal notes
 * - Delete inquiry (managers only)
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/smtp_mailer.php';

if (!function_exists('isAdminLoggedIn') || !isAdminLoggedIn()) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized: Please sign in to the Falhen Admin Portal.'
    ]);
    exit;
}

$action = trim((string)($_POST['action'] ?? $_GET['action'] ?? ''));

$mutatingActions = ['assign_inquiry', 'update_inquiry', 'delete_inquiry'];
if (in_array($action, $mutatingActions, true)) {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'POST request required.']);
        exit;
    }
    $csrfToken = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if (function_exists('validateCSRFToken') && !validateCSRFToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Security session expired. Please refresh the page and try again.']);
        exit;
    }
}

// Capture authenticated actor context before releasing PHP session lock
$actorUsername = strtolower(trim((string)($_SESSION['admin_username'] ?? 'admin')));
$actorEmail    = strtolower(trim((string)($_SESSION['admin_email'] ?? '')));
$actorRole     = trim((string)($_SESSION['admin_role'] ?? 'Staff'));
$actorFullName = trim((string)($_SESSION['admin_full_name'] ?? ''));
if ($actorFullName === '') {
    $staffAcc = function_exists('getStaffAccountByUsername') ? getStaffAccountByUsername($actorUsername) : null;
    $actorFullName = !empty($staffAcc['full_name']) ? $staffAcc['full_name'] : ucwords(str_replace(['.', '_'], ' ', $actorUsername));
}

// Release PHP session write lock immediately so SMTP/Resend calls never block concurrent admin tabs
if (session_status() === PHP_SESSION_ACTIVE) {
    @session_write_close();
}

$pdo = function_exists('getDBConnection') ? getDBConnection() : null;
if (!$pdo) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection is currently unavailable.']);
    exit;
}

// Ensure latest inquiries columns & inquiry_assignments table exist
if (function_exists('initDatabaseSchema')) {
    initDatabaseSchema($pdo, false);
}

$isFullManager = function_exists('canManageAllInquiries')
    ? canManageAllInquiries($actorRole, $actorEmail, $actorUsername)
    : (isSuperAdminUser($actorRole, $actorEmail, $actorUsername) || isITUser($actorRole, $actorEmail, $actorUsername));

$canViewInquiryRow = function (array $row) use ($isFullManager, $actorUsername, $actorEmail) {
    if ($isFullManager) {
        return true;
    }
    $rowUser  = strtolower(trim((string)($row['assigned_to_username'] ?? '')));
    $rowEmail = strtolower(trim((string)($row['assigned_to_email'] ?? '')));
    if ($actorUsername !== '' && $rowUser !== '' && $rowUser === $actorUsername) {
        return true;
    }
    if ($actorEmail !== '' && $rowEmail !== '' && $rowEmail === $actorEmail) {
        return true;
    }
    return false;
};

$fetchAssignmentHistory = function ($inqId) use ($pdo) {
    $history = [];
    try {
        $hStmt = $pdo->prepare("SELECT * FROM `inquiry_assignments` WHERE `inquiry_id` = ? ORDER BY `id` DESC LIMIT 25");
        $hStmt->execute([(int)$inqId]);
        $rows = $hStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $history[] = [
                'id'                   => (int)$r['id'],
                'assigned_to_username' => (string)$r['assigned_to_username'],
                'assigned_to_name'     => (string)$r['assigned_to_name'],
                'assigned_to_email'    => (string)$r['assigned_to_email'],
                'assigned_by_username' => (string)$r['assigned_by_username'],
                'assigned_by_name'     => (string)($r['assigned_by_name'] ?: $r['assigned_by_username']),
                'note'                 => (string)($r['note'] ?? ''),
                'email_sent'           => (int)($r['email_sent'] ?? 0) === 1,
                'created_at'           => (string)$r['created_at'],
                'created_label'        => !empty($r['created_at']) ? date('M j, Y · g:i A', strtotime($r['created_at'])) : 'Just now',
            ];
        }
    } catch (Exception $e) {
    }
    return $history;
};

$normalizeInquiryForClient = function (array $row) {
    $dec = function ($v) {
        return function_exists('decodeInquiryField') ? decodeInquiryField($v) : html_entity_decode((string)($v ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    };
    $details = trim($dec($row['project_details'] ?? ''));
    $company = trim($dec($row['company'] ?? ''));
    if ($company === '' && preg_match('/^Company:\s*(.+?)(?:\r?\n|$)/i', $details, $cm)) {
        $company = trim($cm[1]);
        $details = trim(substr($details, strlen($cm[0])));
    }
    return [
        'id'                   => (int)$row['id'],
        'full_name'            => trim($dec($row['full_name'] ?? '')),
        'email'                => trim((string)($row['email'] ?? '')),
        'phone'                => trim($dec($row['phone'] ?? '')),
        'company'              => $company,
        'service_type'         => trim($dec($row['service_type'] ?? '')),
        'budget_range'         => trim($dec($row['budget_range'] ?? '')),
        'project_details'      => $details,
        'source_page'          => trim((string)($row['source_page'] ?? '')),
        'status'               => strtolower(trim((string)($row['status'] ?? 'new'))) ?: 'new',
        'assigned_to_username' => trim((string)($row['assigned_to_username'] ?? '')),
        'assigned_to_name'     => trim($dec($row['assigned_to_name'] ?? '')),
        'assigned_to_email'    => trim((string)($row['assigned_to_email'] ?? '')),
        'assigned_by'          => trim($dec($row['assigned_by'] ?? '')),
        'assigned_at'          => (string)($row['assigned_at'] ?? ''),
        'assigned_at_label'    => !empty($row['assigned_at']) ? date('M j, Y · g:i A', strtotime($row['assigned_at'])) : '',
        'assignment_note'      => trim($dec($row['assignment_note'] ?? '')),
        'internal_notes'       => trim($dec($row['internal_notes'] ?? '')),
        'created_at'           => (string)($row['created_at'] ?? ''),
        'created_label'        => !empty($row['created_at']) ? date('M j, Y · g:i A', strtotime($row['created_at'])) : '',
    ];
};

// -------------------------------------------------------------------------
// 1. GET DETAIL + ASSIGNMENT TIMELINE
// -------------------------------------------------------------------------
if ($action === 'get_detail') {
    $inqId = (int)($_GET['inquiry_id'] ?? $_POST['inquiry_id'] ?? 0);
    if ($inqId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid inquiry ID.']);
        exit;
    }
    $stmt = $pdo->prepare("SELECT * FROM `inquiries` WHERE `id` = ? LIMIT 1");
    $stmt->execute([$inqId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || !$canViewInquiryRow($row)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Inquiry not found or access denied.']);
        exit;
    }
    echo json_encode([
        'success' => true,
        'inquiry' => $normalizeInquiryForClient($row),
        'history' => $fetchAssignmentHistory($inqId),
    ]);
    exit;
}

// -------------------------------------------------------------------------
// 2. ASSIGN / REASSIGN INQUIRY TO TEAM MEMBER + SEND EMAIL COPY
// -------------------------------------------------------------------------
if ($action === 'assign_inquiry') {
    if (!$isFullManager) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only Inquiries managers and administrators can assign inquiries.']);
        exit;
    }

    $inqId          = (int)($_POST['inquiry_id'] ?? 0);
    $assigneeKey    = strtolower(trim((string)($_POST['assignee_username'] ?? '')));
    $customEmail    = strtolower(trim((string)($_POST['custom_email'] ?? '')));
    $customName     = trim((string)($_POST['custom_name'] ?? ''));
    $handoffNote    = function_exists('cleanTextInput') ? cleanTextInput($_POST['assignment_note'] ?? '', 1500, true) : trim((string)($_POST['assignment_note'] ?? ''));
    $shouldSendMail = !isset($_POST['send_email']) || (string)$_POST['send_email'] === '1' || (string)$_POST['send_email'] === 'true';

    if ($inqId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid inquiry ID.']);
        exit;
    }

    $stmt = $pdo->prepare("SELECT * FROM `inquiries` WHERE `id` = ? LIMIT 1");
    $stmt->execute([$inqId]);
    $inqRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$inqRow) {
        echo json_encode(['success' => false, 'message' => 'Inquiry not found.']);
        exit;
    }

    // Handle unassign
    if ($assigneeKey === '__unassign__' || ($assigneeKey === '' && $customEmail === '')) {
        $uStmt = $pdo->prepare(
            "UPDATE `inquiries` SET `assigned_to_username` = NULL, `assigned_to_name` = NULL, `assigned_to_email` = NULL, `assigned_by` = NULL, `assigned_at` = NULL, `assignment_note` = NULL WHERE `id` = ?"
        );
        $uStmt->execute([$inqId]);
        if (function_exists('logDatabaseAudit')) {
            logDatabaseAudit($actorUsername, 'unassign_inquiry', 'inquiry', $inqId, "Unassigned inquiry #{$inqId}");
        }
        $stmt->execute([$inqId]);
        $updated = $stmt->fetch(PDO::FETCH_ASSOC);
        echo json_encode([
            'success'    => true,
            'message'    => 'Inquiry unassigned.',
            'email_sent' => false,
            'inquiry'    => $normalizeInquiryForClient($updated),
            'history'    => $fetchAssignmentHistory($inqId),
        ]);
        exit;
    }

    // Resolve team member from directory or explicit custom recipient
    $resolvedAssignee = null;
    $teamMembers = function_exists('getAssignableTeamMembers') ? getAssignableTeamMembers() : [];
    foreach ($teamMembers as $tm) {
        if (strtolower($tm['username']) === $assigneeKey || strtolower($tm['email']) === $assigneeKey) {
            $resolvedAssignee = $tm;
            break;
        }
    }

    if (!$resolvedAssignee && $customEmail !== '' && filter_var($customEmail, FILTER_VALIDATE_EMAIL)) {
        $derivedUser = explode('@', $customEmail)[0];
        $resolvedAssignee = [
            'username'  => $derivedUser,
            'full_name' => $customName !== '' ? $customName : ucwords(str_replace(['.', '_', '-'], ' ', $derivedUser)),
            'email'     => $customEmail,
            'role'      => 'Team Member',
        ];
    }

    if (!$resolvedAssignee || empty($resolvedAssignee['email'])) {
        echo json_encode(['success' => false, 'message' => 'Please select a valid team member to assign.']);
        exit;
    }

    $curStatus = strtolower(trim((string)($inqRow['status'] ?? 'new')));
    $nextStatus = ($curStatus === '' || $curStatus === 'new') ? 'in_review' : $curStatus;
    $nowSql = gmdate('Y-m-d H:i:s');

    $upd = $pdo->prepare(
        "UPDATE `inquiries`
         SET `assigned_to_username` = ?,
             `assigned_to_name` = ?,
             `assigned_to_email` = ?,
             `assigned_by` = ?,
             `assigned_at` = ?,
             `assignment_note` = ?,
             `status` = ?
         WHERE `id` = ?"
    );
    $upd->execute([
        $resolvedAssignee['username'],
        $resolvedAssignee['full_name'],
        $resolvedAssignee['email'],
        $actorFullName ?: $actorUsername,
        $nowSql,
        $handoffNote !== '' ? $handoffNote : null,
        $nextStatus,
        $inqId,
    ]);

    // Dispatch email copy to assigned team member
    $emailSent = false;
    if ($shouldSendMail && function_exists('sendInquiryAssignmentEmail')) {
        $emailSent = (bool)sendInquiryAssignmentEmail($inqRow, $resolvedAssignee, $actorFullName ?: $actorUsername, $handoffNote);
    }

    // Record immutable assignment audit row
    try {
        $insHist = $pdo->prepare(
            "INSERT INTO `inquiry_assignments`
             (`inquiry_id`, `assigned_to_username`, `assigned_to_name`, `assigned_to_email`, `assigned_by_username`, `assigned_by_name`, `note`, `email_sent`, `created_at`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $insHist->execute([
            $inqId,
            $resolvedAssignee['username'],
            $resolvedAssignee['full_name'],
            $resolvedAssignee['email'],
            $actorUsername,
            $actorFullName,
            $handoffNote !== '' ? $handoffNote : null,
            $emailSent ? 1 : 0,
            $nowSql,
        ]);
    } catch (Exception $e) {
        error_log("Inquiry assignment history log warning: " . $e->getMessage());
    }

    if (function_exists('logDatabaseAudit')) {
        logDatabaseAudit(
            $actorUsername,
            'assign_inquiry',
            'inquiry',
            $inqId,
            "Assigned inquiry #{$inqId} ({$inqRow['full_name']}) to {$resolvedAssignee['full_name']} <{$resolvedAssignee['email']}> · email_sent=" . ($emailSent ? '1' : '0')
        );
    }

    $stmt->execute([$inqId]);
    $updatedRow = $stmt->fetch(PDO::FETCH_ASSOC);

    $msg = $shouldSendMail
        ? ($emailSent
            ? "Assigned to {$resolvedAssignee['full_name']} — email copy sent to {$resolvedAssignee['email']}."
            : "Assigned to {$resolvedAssignee['full_name']}, but email delivery to {$resolvedAssignee['email']} could not be confirmed.")
        : "Assigned to {$resolvedAssignee['full_name']}.";

    echo json_encode([
        'success'    => true,
        'message'    => $msg,
        'email_sent' => $emailSent,
        'inquiry'    => $normalizeInquiryForClient($updatedRow),
        'history'    => $fetchAssignmentHistory($inqId),
    ]);
    exit;
}

// -------------------------------------------------------------------------
// 3. UPDATE INQUIRY STATUS & INTERNAL TEAM NOTES
// -------------------------------------------------------------------------
if ($action === 'update_inquiry') {
    $inqId = (int)($_POST['inquiry_id'] ?? 0);
    if ($inqId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid inquiry ID.']);
        exit;
    }

    $stmt = $pdo->prepare("SELECT * FROM `inquiries` WHERE `id` = ? LIMIT 1");
    $stmt->execute([$inqId]);
    $inqRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$inqRow || !$canViewInquiryRow($inqRow)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Inquiry not found or access denied.']);
        exit;
    }

    $allowedStatuses = ['new', 'in_review', 'contacted', 'quoted', 'archived'];
    $newStatus = isset($_POST['status']) ? strtolower(trim((string)$_POST['status'])) : strtolower(trim((string)($inqRow['status'] ?? 'new')));
    if (!in_array($newStatus, $allowedStatuses, true)) {
        $newStatus = 'in_review';
    }

    $hasInternalNotesParam = array_key_exists('internal_notes', $_POST);
    $internalNotes = $hasInternalNotesParam
        ? (function_exists('cleanTextInput') ? cleanTextInput($_POST['internal_notes'], 4000, true) : trim((string)$_POST['internal_notes']))
        : ($inqRow['internal_notes'] ?? null);

    $uStmt = $pdo->prepare("UPDATE `inquiries` SET `status` = ?, `internal_notes` = ? WHERE `id` = ?");
    $uStmt->execute([$newStatus, ($internalNotes !== '' ? $internalNotes : null), $inqId]);

    if (function_exists('logDatabaseAudit')) {
        logDatabaseAudit($actorUsername, 'update_inquiry', 'inquiry', $inqId, "Updated inquiry #{$inqId} status={$newStatus}");
    }

    $stmt->execute([$inqId]);
    $updatedRow = $stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'message' => 'Inquiry updated.',
        'inquiry' => $normalizeInquiryForClient($updatedRow),
    ]);
    exit;
}

// -------------------------------------------------------------------------
// 4. DELETE INQUIRY (FULL MANAGERS ONLY)
// -------------------------------------------------------------------------
if ($action === 'delete_inquiry') {
    if (!$isFullManager) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only administrators can permanently delete inquiries.']);
        exit;
    }
    $inqId = (int)($_POST['inquiry_id'] ?? 0);
    if ($inqId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid inquiry ID.']);
        exit;
    }

    $d1 = $pdo->prepare("DELETE FROM `inquiry_assignments` WHERE `inquiry_id` = ?");
    @$d1->execute([$inqId]);

    $d2 = $pdo->prepare("DELETE FROM `inquiries` WHERE `id` = ?");
    $d2->execute([$inqId]);

    if (function_exists('logDatabaseAudit')) {
        logDatabaseAudit($actorUsername, 'delete_inquiry', 'inquiry', $inqId, "Deleted inquiry #{$inqId}");
    }

    echo json_encode([
        'success' => true,
        'message' => "Inquiry #{$inqId} deleted."
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Unknown inquiry action.']);
