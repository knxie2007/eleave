<?php
require_once 'db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] === 'student') {
    header("Location: login.php");
    exit();
}

$role = $_SESSION['role'];
$approver_id = $_SESSION['user_id'];

// กำหนดสิทธิ์ว่า Role ปัจจุบัน ต้องตรวจคำร้องใน Step ไหน
$step_map = [
    'teacher' => ['step' => 1, 'title' => 'ครูผู้สอน'],
    'advisor' => ['step' => 2, 'title' => 'ครูที่ปรึกษา'],
    'discipline' => ['step' => 3, 'title' => 'งานฝ่ายปกครอง'],
    'deputy_director' => ['step' => 4, 'title' => 'รองผู้อำนวยการฝ่ายกิจการนักเรียน']
];

$my_step = $step_map[$role]['step'];
$role_title = $step_map[$role]['title'];

// ประมวลผลการกดอนุมัติ หรือ ไม่อนุมัติ
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['request_id'])) {
    $req_id = intval($_POST['request_id']);
    $action = $_POST['action']; // 'approve' หรือ 'reject'

    if ($action === 'approve') {
        $next_step = $my_step + 1; // ขยับไปขั้นถัดไป (ถ้าขั้น 4 อนุมัติ จะกลายเป็น 5 = สมบูรณ์)
        $conn->query("UPDATE leave_requests SET current_step = '$next_step' WHERE id = '$req_id'");
        $conn->query("INSERT INTO approval_logs (request_id, approver_id, step_name, action) 
                      VALUES ('$req_id', '$approver_id', '$role_title', 'approved')");
    } elseif ($action === 'reject') {
        $reject_reason = $conn->real_escape_string($_POST['reject_reason']);
        $conn->query("UPDATE leave_requests SET current_step = 0, rejected_by = '$role_title', reject_reason = '$reject_reason' WHERE id = '$req_id'");
        $conn->query("INSERT INTO approval_logs (request_id, approver_id, step_name, action, comment) 
                      VALUES ('$req_id', '$approver_id', '$role_title', 'rejected', '$reject_reason')");
    }
    header("Location: approver_dashboard.php");
    exit();
}

// ดึงรายการคำร้องที่รอการอนุมัติในลำดับขั้นของตนเอง
$sql = "SELECT lr.*, u.fullname, u.level, u.department 
        FROM leave_requests lr 
        JOIN users u ON lr.student_id = u.id 
        WHERE lr.current_step = '$my_step' 
        ORDER BY lr.id ASC";
$pending_requests = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>ระบบผู้อนุมัติ - <?= $role_title ?></title>
    <link rel="stylesheet" href="style.css">
    <script src="script.js"></script>
</head>
<body>
    <nav class="navbar">
        <div class="brand"><?= $_SESSION['fullname'] ?> | ตำแหน่ง: <?= $role_title ?></div>
        <div class="nav-links">
            <?php if (in_array($role, ['discipline', 'deputy_director'])): ?>
                <a href="admin_dashboard.php" class="btn-nav">Dashboard สถิตินักเรียน</a>
            <?php endif; ?>
            <a href="logout.php" class="btn-login">ออกจากระบบ</a>
        </div>
    </nav>

    <div class="container">
        <div class="card">
            <h2>รายการคำร้องที่รอการพิจารณา (ลำดับที่ <?= $my_step ?>: <?= $role_title ?>)</h2>
            
            <?php if ($pending_requests->num_rows > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th>ชื่อ-นามสกุล</th>
                        <th>ระดับชั้น / แผนก</th>
                        <th>วัน-เวลาที่ขอออก</th>
                        <th>สถานที่ที่ขอไป</th>
                        <th>เหตุผล</th>
                        <th>การดำเนินการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while($row = $pending_requests->fetch_assoc()): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($row['fullname']) ?></strong></td>
                        <td><?= $row['level'] ?> (<?= $row['department'] ?>)</td>
                        <td><?= $row['leave_date'] ?><br><?= substr($row['leave_time'],0,5) ?> - <?= substr($row['return_time'],0,5) ?> น.</td>
                        <td><span class="destination-tag">📍 <?= htmlspecialchars($row['destination']) ?></span></td>
                        <td><?= htmlspecialchars($row['reason']) ?></td>
                        <td>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="request_id" value="<?= $row['id'] ?>">
                                <input type="hidden" name="action" value="approve">
                                <button type="submit" class="btn btn-success" onclick="return confirmAction('approve')">✓ อนุมัติ</button>
                            </form>

                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="request_id" value="<?= $row['id'] ?>">
                                <input type="hidden" name="action" value="reject">
                                <input type="hidden" id="reject_reason_input" name="reject_reason" value="">
                                <button type="submit" class="btn btn-danger" onclick="return confirmAction('reject')">✕ ไม่อนุมัติ</button>
                            </form>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p style="color: #64748b; text-align: center; padding: 2rem;">ไม่มีรายการคำร้องที่รอการอนุมัติในขณะนี้</p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>