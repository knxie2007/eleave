<?php
require_once 'db.php';

// อนุญาตเฉพาะฝ่ายปกครอง และรองผู้อำนวยการฝ่ายกิจการนักเรียน
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['discipline', 'deputy_director'])) {
    header("Location: approver_dashboard.php");
    exit();
}

$role = $_SESSION['role'];
$role_title = ($role === 'discipline') ? 'งานฝ่ายปกครอง' : 'รองผู้อำนวยการฝ่ายกิจการนักเรียน';
$my_step = ($role === 'discipline') ? 3 : 4;

// 1. สรุปภาพรวมทั้งวิทยาลัย
$overall_sql = "SELECT 
                    COUNT(*) AS total_requests,
                    SUM(CASE WHEN current_step = 5 THEN 1 ELSE 0 END) AS approved_count,
                    SUM(CASE WHEN current_step BETWEEN 1 AND 4 THEN 1 ELSE 0 END) AS pending_count,
                    SUM(CASE WHEN current_step = 0 THEN 1 ELSE 0 END) AS rejected_count
                FROM leave_requests";
$overall = $conn->query($overall_sql)->fetch_assoc();

$total_req = max(1, intval($overall['total_requests']));
$approved_total = intval($overall['approved_count']);
$pending_total = intval($overall['pending_count']);
$rejected_total = intval($overall['rejected_count']);

// นับจำนวนคำร้องที่รอการพิจารณาในขั้นของตนเอง
$my_pending_sql = "SELECT COUNT(*) AS cnt FROM leave_requests WHERE current_step = '$my_step'";
$my_pending_cnt = intval($conn->query($my_pending_sql)->fetch_assoc()['cnt']);

// 2. สถานที่ที่นักเรียนขอออกนอกสถานศึกษามากที่สุดทั้งวิทยาลัย (Top 5)
$college_places_sql = "SELECT destination, COUNT(*) AS total_visits
                       FROM leave_requests
                       WHERE destination IS NOT NULL AND destination != '' AND destination != '-'
                       GROUP BY destination
                       ORDER BY total_visits DESC, destination ASC
                       LIMIT 5";
$college_places_res = $conn->query($college_places_sql);
$college_places = [];
$max_place_visits = 1;
while ($cp = $college_places_res->fetch_assoc()) {
    $visits = intval($cp['total_visits']);
    if ($visits > $max_place_visits) {
        $max_place_visits = $visits;
    }
    $college_places[] = [
        'destination' => $cp['destination'],
        'visits' => $visits
    ];
}

// 3. รายชื่อนักเรียนทั้งหมด พร้อมจำนวนรอบ สถานะการอนุมัติ และจำนวนครั้งที่ขั้นนี้ดำเนินการแล้ว
$students_sql = "SELECT 
                    u.id,
                    u.username,
                    u.fullname,
                    u.level,
                    u.department,
                    COUNT(lr.id) AS total_rounds,
                    SUM(CASE WHEN lr.current_step = 5 THEN 1 ELSE 0 END) AS approved_cnt,
                    SUM(CASE WHEN lr.current_step BETWEEN 1 AND 4 THEN 1 ELSE 0 END) AS pending_cnt,
                    SUM(CASE WHEN lr.current_step = 0 THEN 1 ELSE 0 END) AS rejected_cnt,
                    SUM(CASE WHEN lr.current_step = '$my_step' THEN 1 ELSE 0 END) AS waiting_my_action_cnt,
                    SUM(CASE WHEN EXISTS (
                        SELECT 1 FROM approval_logs al 
                        WHERE al.request_id = lr.id 
                          AND al.step_name = '" . $conn->real_escape_string($role_title) . "' 
                          AND al.action = 'approved'
                    ) THEN 1 ELSE 0 END) AS my_approved_cnt,
                    SUM(CASE WHEN EXISTS (
                        SELECT 1 FROM approval_logs al 
                        WHERE al.request_id = lr.id 
                          AND al.step_name = '" . $conn->real_escape_string($role_title) . "' 
                          AND al.action = 'rejected'
                    ) THEN 1 ELSE 0 END) AS my_rejected_cnt
                 FROM users u
                 LEFT JOIN leave_requests lr ON u.id = lr.student_id
                 WHERE u.role = 'student'
                 GROUP BY u.id, u.username, u.fullname, u.level, u.department
                 ORDER BY total_rounds DESC, u.fullname ASC";
$students_result = $conn->query($students_sql);

// ดึงการดำเนินการล่าสุดของขั้นนี้แยกตามนักเรียนแต่ละคน
$latest_action_map = [];
$latest_sql = "SELECT lr.student_id, al.action, al.comment, al.action_date
               FROM approval_logs al
               JOIN leave_requests lr ON al.request_id = lr.id
               WHERE al.step_name = '" . $conn->real_escape_string($role_title) . "'
               ORDER BY al.id DESC";
$latest_res = $conn->query($latest_sql);
while ($l_row = $latest_res->fetch_assoc()) {
    $sid_key = intval($l_row['student_id']);
    if (!isset($latest_action_map[$sid_key])) {
        $latest_action_map[$sid_key] = $l_row;
    }
}

// 4. ประวัติสถานที่ของนักเรียนแต่ละคน เพื่อหาว่า "ไปที่ไหนมากที่สุด"
$student_places_map = [];
$places_sql = "SELECT student_id, destination, COUNT(*) AS cnt
               FROM leave_requests
               WHERE destination IS NOT NULL AND destination != '' AND destination != '-'
               GROUP BY student_id, destination
               ORDER BY student_id ASC, cnt DESC, destination ASC";
$places_res = $conn->query($places_sql);
while ($p_row = $places_res->fetch_assoc()) {
    $student_places_map[$p_row['student_id']][] = [
        'destination' => $p_row['destination'],
        'cnt' => intval($p_row['cnt'])
    ];
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?= htmlspecialchars($role_title) ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="dash-layout">
    <!-- Sidebar ด้านซ้าย -->
    <aside class="dash-sidebar">
        <div>
            <div class="sidebar-brand">
                <span>🏫</span>
                <span>ระบบออกนอกพื้นที่</span>
            </div>
            <ul class="sidebar-menu">
                <li>
                    <a href="admin_dashboard.php" class="active">
                        <span>📊</span>
                        <span>Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="approver_dashboard.php">
                        <span>✅</span>
                        <span>อนุมัติ / ไม่อนุมัติ</span>
                        <?php if ($my_pending_cnt > 0): ?>
                            <span class="badge badge-pending" style="margin-left:auto;"><?= $my_pending_cnt ?></span>
                        <?php endif; ?>
                    </a>
                </li>
            </ul>

            <div class="sidebar-profile-box">
                <div style="font-weight: 600; color: var(--primary); font-size: 0.95rem;">
                    <?= htmlspecialchars($_SESSION['fullname']) ?>
                </div>
                <div style="color: var(--gray); font-size: 0.8rem; margin-top: 0.2rem;">
                    <?= htmlspecialchars($role_title) ?>
                </div>
                <a href="approver_dashboard.php" class="btn btn-primary btn-block" style="margin-top: 0.75rem; padding: 0.5rem 0.75rem; font-size: 0.88rem;">
                    ไปหน้าอนุมัติ / ไม่อนุมัติ
                </a>
            </div>
        </div>

        <div class="sidebar-footer">
            <a href="logout.php" class="btn btn-danger btn-block">ออกจากระบบ</a>
        </div>
    </aside>

    <!-- พื้นที่เนื้อหาหลักด้านขวา -->
    <main class="dash-main">
        <div class="dash-topbar">
            <div>
                <h1>Dashboard</h1>
                <small style="color: var(--gray);">ระดับชั้น ปวช. และ ปวส. — สิทธิ์: <?= htmlspecialchars($role_title) ?></small>
            </div>
            <div class="user-pill">
                <a href="approver_dashboard.php" class="btn btn-success">
                    ไปหน้าอนุมัติ / ไม่อนุมัติ (รอขั้นของคุณ <?= $my_pending_cnt ?>)
                </a>
            </div>
        </div>

        <!-- การ์ดสรุป 3 สีหลัก -->
        <div class="hero-stats-grid">
            <div class="hero-stat-card teal">
                <div>
                    <div class="hero-stat-label">อนุมัติแล้ว</div>
                    <div class="hero-stat-num"><?= $approved_total ?> รายการ</div>
                    <div class="hero-stat-sub">จากทั้งหมด <?= intval($overall['total_requests']) ?> รายการ</div>
                </div>
                <div class="hero-stat-icon">✓</div>
            </div>

            <div class="hero-stat-card blue">
                <div>
                    <div class="hero-stat-label">ยังไม่อนุมัติ (รอดำเนินการ)</div>
                    <div class="hero-stat-num"><?= $pending_total ?> รายการ</div>
                    <div class="hero-stat-sub">รอพิจารณาในขั้นของคุณ: <?= $my_pending_cnt ?> รายการ</div>
                </div>
                <div class="hero-stat-icon">⏳</div>
            </div>

            <div class="hero-stat-card orange">
                <div>
                    <div class="hero-stat-label">ไม่อนุมัติ</div>
                    <div class="hero-stat-num"><?= $rejected_total ?> รายการ</div>
                    <div class="hero-stat-sub">คำร้องที่ถูกปฏิเสธ</div>
                </div>
                <div class="hero-stat-icon">✕</div>
            </div>
        </div>

        <!-- สัดส่วนสถานะ & สถานที่ยอดนิยมทั้งวิทยาลัย -->
        <div class="form-row" style="margin-bottom: 1.5rem;">
            <div class="card" style="margin-bottom: 0;">
                <h2>สัดส่วนสถานะคำร้องทั้งวิทยาลัย</h2>
                <div class="place-row">
                    <div class="place-row-header">
                        <span>อนุมัติแล้ว</span>
                        <strong><?= $approved_total ?> รายการ (<?= round(($approved_total / $total_req) * 100) ?>%)</strong>
                    </div>
                    <div class="place-bar-bg">
                        <div class="place-bar-fill" style="width: <?= round(($approved_total / $total_req) * 100) ?>%;"></div>
                    </div>
                </div>
                <div class="place-row">
                    <div class="place-row-header">
                        <span>ยังไม่อนุมัติ (รอดำเนินการ)</span>
                        <strong><?= $pending_total ?> รายการ (<?= round(($pending_total / $total_req) * 100) ?>%)</strong>
                    </div>
                    <div class="place-bar-bg">
                        <div class="place-bar-fill" style="width: <?= round(($pending_total / $total_req) * 100) ?>%;"></div>
                    </div>
                </div>
                <div class="place-row" style="margin-bottom: 0;">
                    <div class="place-row-header">
                        <span>ไม่อนุมัติ</span>
                        <strong><?= $rejected_total ?> รายการ (<?= round(($rejected_total / $total_req) * 100) ?>%)</strong>
                    </div>
                    <div class="place-bar-bg">
                        <div class="place-bar-fill" style="width: <?= round(($rejected_total / $total_req) * 100) ?>%;"></div>
                    </div>
                </div>
            </div>

            <div class="card" style="margin-bottom: 0;">
                <h2>สถานที่ที่ขอออกไปมากที่สุดทั้งวิทยาลัย (Top 5)</h2>
                <?php if (!empty($college_places)): ?>
                    <?php foreach ($college_places as $idx => $cp):
                        $pct = round(($cp['visits'] / $max_place_visits) * 100);
                    ?>
                        <div class="place-row">
                            <div class="place-row-header">
                                <span>#<?= $idx + 1 ?> 📍 <?= htmlspecialchars($cp['destination']) ?></span>
                                <strong><?= $cp['visits'] ?> ครั้ง</strong>
                            </div>
                            <div class="place-bar-bg">
                                <div class="place-bar-fill" style="width: <?= $pct ?>%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="color: var(--gray);">ยังไม่มีข้อมูลสถานที่ที่ขอออกนอกสถานศึกษา</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- ตารางสรุปการขออนุญาตของนักเรียนแต่ละคน -->
        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1rem;">
                <h2 style="margin: 0; border: none; padding: 0;">สรุปการขออนุญาตของนักเรียนแต่ละคน</h2>
                <a href="approver_dashboard.php" class="btn btn-primary">ไปหน้าอนุมัติ / ไม่อนุมัติ</a>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>รหัส / ชื่อ-นามสกุล</th>
                        <th>ระดับชั้น / แผนก</th>
                        <th>ขอออกกี่รอบ</th>
                        <th>สถานที่ที่ไปมากที่สุด</th>
                        <th>อนุมัติแล้ว</th>
                        <th>ยังไม่อนุมัติ</th>
                        <th>ไม่อนุมัติ</th>
                        <th>ดำเนินการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($students_result && $students_result->num_rows > 0): ?>
                        <?php while ($st = $students_result->fetch_assoc()):
                            $sid = intval($st['id']);
                            $rounds = intval($st['total_rounds']);
                            $approved = intval($st['approved_cnt']);
                            $pending = intval($st['pending_cnt']);
                            $rejected = intval($st['rejected_cnt']);
                            $waiting_me = intval($st['waiting_my_action_cnt']);
                            $my_app_cnt = intval($st['my_approved_cnt']);
                            $my_rej_cnt = intval($st['my_rejected_cnt']);
                            $places_list = $student_places_map[$sid] ?? [];
                            $last_act = $latest_action_map[$sid] ?? null;
                        ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($st['fullname']) ?></strong><br>
                                <small style="color: var(--gray);">รหัส: <?= htmlspecialchars($st['username']) ?></small>
                            </td>
                            <td>
                                <?= htmlspecialchars($st['level'] ?? '-') ?><br>
                                <small style="color: var(--gray);"><?= htmlspecialchars($st['department'] ?? '-') ?></small>
                            </td>
                            <td><strong><?= $rounds ?></strong> รอบ</td>
                            <td>
                                <?php if (!empty($places_list)): ?>
                                    <span class="top-place-badge">
                                        🏆 <?= htmlspecialchars($places_list[0]['destination']) ?> (<?= $places_list[0]['cnt'] ?> ครั้ง)
                                    </span>
                                    <?php if (count($places_list) > 1):
                                        $others = [];
                                        for ($i = 1; $i < count($places_list); $i++) {
                                            $others[] = htmlspecialchars($places_list[$i]['destination']) . " (" . $places_list[$i]['cnt'] . ")";
                                        }
                                    ?>
                                        <span class="other-places">สถานที่อื่น: <?= implode(', ', $others) ?></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span style="color: var(--gray);">- ยังไม่เคยยื่นคำร้อง -</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge badge-approved"><?= $approved ?> รายการ</span></td>
                            <td><span class="badge badge-pending"><?= $pending ?> รายการ</span></td>
                            <td><span class="badge badge-rejected"><?= $rejected ?> รายการ</span></td>
                            <td>
                                <?php if ($waiting_me > 0): ?>
                                    <a href="approver_dashboard.php" class="btn btn-success">
                                        รออนุมัติ / ปฏิเสธ (<?= $waiting_me ?>)
                                    </a>
                                <?php elseif ($last_act !== null): ?>
                                    <?php if ($last_act['action'] === 'approved'): ?>
                                        <span class="badge badge-approved">✓ อนุมัติแล้ว (<?= $my_app_cnt ?>)</span>
                                    <?php else: ?>
                                        <span class="badge badge-rejected">✕ ปฏิเสธแล้ว (<?= $my_rej_cnt ?>)</span>
                                    <?php endif; ?>
                                    <div style="margin-top: 0.35rem;">
                                        <a href="approver_dashboard.php" style="font-size: 0.8rem; color: var(--primary); text-decoration: none;">ดูรายการคำร้อง →</a>
                                    </div>
                                <?php else: ?>
                                    <span class="badge badge-pending">ไม่มีรายการรอ</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" style="text-align: center; color: var(--gray); padding: 2rem;">ไม่พบข้อมูลนักเรียนในระบบ</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
</body>
</html>