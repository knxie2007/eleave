<?php
require_once 'db.php';
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: login.php");
    exit();
}

$student_id = intval($_SESSION['user_id']);
$msg = "";

// บันทึกคำร้องใหม่
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $destination = $conn->real_escape_string(trim($_POST['destination']));
    $reason = $conn->real_escape_string(trim($_POST['reason']));
    $leave_date = $conn->real_escape_string($_POST['leave_date']);
    $leave_time = $conn->real_escape_string($_POST['leave_time']);
    $return_time = $conn->real_escape_string($_POST['return_time']);

    $sql = "INSERT INTO leave_requests (student_id, destination, reason, leave_date, leave_time, return_time, current_step) 
            VALUES ('$student_id', '$destination', '$reason', '$leave_date', '$leave_time', '$return_time', 1)";
    if ($conn->query($sql)) {
        $msg = "ส่งคำร้องสำเร็จ! กำลังรอการอนุมัติจากครูผู้สอน";
    }
}

// ดึงสถิติการขออนุญาตของนักเรียนคนนี้
$stat_sql = "SELECT 
                COUNT(*) AS total_count,
                SUM(CASE WHEN current_step = 5 THEN 1 ELSE 0 END) AS approved_count,
                SUM(CASE WHEN current_step BETWEEN 1 AND 4 THEN 1 ELSE 0 END) AS pending_count,
                SUM(CASE WHEN current_step = 0 THEN 1 ELSE 0 END) AS rejected_count
             FROM leave_requests 
             WHERE student_id = '$student_id'";
$stats = $conn->query($stat_sql)->fetch_assoc();

// ดึงสรุปสถานที่ที่เคยขอไป (เรียงตามความถี่)
$places_sql = "SELECT destination, COUNT(*) AS visit_count 
               FROM leave_requests 
               WHERE student_id = '$student_id' 
               GROUP BY destination 
               ORDER BY visit_count DESC";
$places_result = $conn->query($places_sql);

// ดึงประวัติคำร้องทั้งหมดของนักเรียนคนนี้
$requests = $conn->query("SELECT * FROM leave_requests WHERE student_id = '$student_id' ORDER BY id DESC");
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ระบบนักเรียน - ขออนุญาตออกนอกสถานศึกษา</title>
    <link rel="stylesheet" href="style.css">
    <script src="script.js"></script>
</head>
<body>
    <nav class="navbar">
        <div class="brand">ยินดีต้อนรับ: <?= htmlspecialchars($_SESSION['fullname']) ?> (นักเรียน)</div>
        <div class="nav-links"><a href="logout.php" class="btn-login">ออกจากระบบ</a></div>
    </nav>

    <div class="container">
        <?php if ($msg): ?>
            <div class="card" style="background: #dcfce7; color: #166534; padding: 1rem;"><?= htmlspecialchars($msg) ?></div>
        <?php endif; ?>

        <!-- ส่วนสรุปสถิติ Dashboard -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-title">ยื่นขออนุญาตทั้งหมด</div>
                <div class="stat-value"><?= intval($stats['total_count']) ?> <span class="stat-unit">ครั้ง</span></div>
            </div>
            <div class="stat-card success">
                <div class="stat-title">อนุมัติสมบูรณ์</div>
                <div class="stat-value" style="color: var(--success);"><?= intval($stats['approved_count']) ?> <span class="stat-unit">ครั้ง</span></div>
            </div>
            <div class="stat-card warning">
                <div class="stat-title">อยู่ระหว่างรออนุมัติ</div>
                <div class="stat-value" style="color: var(--warning);"><?= intval($stats['pending_count']) ?> <span class="stat-unit">ครั้ง</span></div>
            </div>
            <div class="stat-card danger">
                <div class="stat-title">ไม่อนุมัติ</div>
                <div class="stat-value" style="color: var(--danger);"><?= intval($stats['rejected_count']) ?> <span class="stat-unit">ครั้ง</span></div>
            </div>
        </div>

        <!-- สรุปสถานที่ที่เคยขอไป -->
        <div class="card">
            <h2>สรุปสถานที่ที่เคยขออนุญาตออกนอกสถานศึกษา</h2>
            <?php if ($places_result->num_rows > 0): ?>
                <div style="display: flex; flex-wrap: wrap; gap: 0.75rem;">
                    <?php while($p = $places_result->fetch_assoc()): ?>
                        <div class="destination-tag">
                            📍 <?= htmlspecialchars($p['destination']) ?> <strong>(<?= intval($p['visit_count']) ?> ครั้ง)</strong>
                        </div>
                    <?php endwhile; ?>
                </div>
            <?php else: ?>
                <p style="color: var(--gray);">ยังไม่มีประวัติสถานที่ที่ขอออกนอกสถานศึกษา</p>
            <?php endif; ?>
        </div>

        <!-- ฟอร์มยื่นคำร้อง -->
        <div class="card">
            <h2>ยื่นคำร้องขออนุญาตออกนอกสถานศึกษา</h2>
            <form method="POST" onsubmit="return validateLeaveForm()">
                <div class="form-row">
                    <div class="form-group">
                        <label>วันที่ขอออก</label>
                        <input type="date" name="leave_date" required value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="form-group">
                        <label>เวลาที่ออก</label>
                        <input type="time" id="leave_time" name="leave_time" required>
                    </div>
                    <div class="form-group">
                        <label>เวลาที่คาดว่าจะกลับ</label>
                        <input type="time" id="return_time" name="return_time" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>สถานที่ที่ขอไป</label>
                    <input type="text" id="destination" name="destination" required placeholder="ระบุสถานที่ปลายทาง เช่น โรงพยาบาล, ที่ว่าการอำเภอ, ธนาคาร...">
                </div>
                <div class="form-group">
                    <label>เหตุผลการขอออกนอกสถานศึกษา</label>
                    <textarea id="reason" name="reason" rows="3" required placeholder="ระบุเหตุผลและความจำเป็น เช่น ไปพบแพทย์ตามนัด, ทำบัตรประชาชน..."></textarea>
                </div>
                <button type="submit" class="btn btn-primary">ส่งคำร้องขออนุญาต</button>
            </form>
        </div>

        <!-- ตารางติดตามสถานะ -->
        <div class="card">
            <h2>ประวัติและสถานะคำร้องของคุณ (ทั้งหมด <?= intval($stats['total_count']) ?> ครั้ง)</h2>
            <table>
                <thead>
                    <tr>
                        <th>ครั้งที่</th>
                        <th>วันที่ / เวลา</th>
                        <th>สถานที่ที่ขอไป</th>
                        <th>เหตุผล</th>
                        <th>ลำดับการอนุมัติ (1 ➔ 2 ➔ 3 ➔ 4)</th>
                        <th>สถานะปัจจุบัน</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $no = $requests->num_rows;
                    while($row = $requests->fetch_assoc()): 
                        $step = intval($row['current_step']);
                    ?>
                    <tr>
                        <td><strong>#<?= $no-- ?></strong></td>
                        <td><?= htmlspecialchars($row['leave_date']) ?><br><small><?= substr($row['leave_time'],0,5) ?> - <?= substr($row['return_time'],0,5) ?> น.</small></td>
                        <td><span class="destination-tag">📍 <?= htmlspecialchars($row['destination']) ?></span></td>
                        <td><?= htmlspecialchars($row['reason']) ?></td>
                        <td>
                            <div class="progress-steps">
                                <span class="p-step <?= ($step > 1 || $step == 5) ? 'done' : (($step == 1) ? 'active' : '') ?>">1.ครูผู้สอน</span>
                                <span class="p-step <?= ($step > 2 || $step == 5) ? 'done' : (($step == 2) ? 'active' : '') ?>">2.ที่ปรึกษา</span>
                                <span class="p-step <?= ($step > 3 || $step == 5) ? 'done' : (($step == 3) ? 'active' : '') ?>">3.ปกครอง</span>
                                <span class="p-step <?= ($step == 5) ? 'done' : (($step == 4) ? 'active' : '') ?>">4.รอง ผอ.</span>
                            </div>
                        </td>
                        <td>
                            <?php if ($step == 5): ?>
                                <span class="badge badge-approved">อนุมัติสมบูรณ์ (ออกนอกพื้นที่ได้)</span>
                            <?php elseif ($step == 0): ?>
                                <span class="badge badge-rejected">ไม่อนุมัติ (<?= htmlspecialchars($row['reject_reason']) ?>)</span>
                            <?php else: ?>
                                <span class="badge badge-pending">กำลังดำเนินการขั้นที่ <?= $step ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>