<?php
require_once 'db.php';

$error = "";
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $conn->real_escape_string($_POST['username']);
    $password = $_POST['password'];

    $sql = "SELECT * FROM users WHERE username = '$username' AND password = '$password'";
    $result = $conn->query($sql);

    if ($result->num_rows == 1) {
        $user = $result->fetch_assoc();
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['fullname'] = $user['fullname'];
        $_SESSION['role'] = $user['role'];

        if ($user['role'] == 'student') {
            header("Location: student_dashboard.php");
        } elseif (in_array($user['role'], ['discipline', 'deputy_director'])) {
            header("Location: admin_dashboard.php");
        } else {
            header("Location: approver_dashboard.php");
        }
        exit();
    } else {
        $error = "ชื่อผู้ใช้งานหรือรหัสผ่านไม่ถูกต้อง!";
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>เข้าสู่ระบบ - ระบบขออนุญาตออกนอกสถานศึกษา</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <nav class="navbar">
        <div class="brand">ระบบขออนุญาตออกนอกสถานศึกษา (ปวช. / ปวส.)</div>
        <div class="nav-links"><a href="index.php">กลับหน้าหลัก</a></div>
    </nav>

    <div class="container">
        <div class="card login-box">
            <h2>เข้าสู่ระบบ</h2>
            <?php if ($error): ?>
                <p style="color: var(--danger); margin-bottom: 1rem;"><?= htmlspecialchars($error) ?></p>
            <?php endif; ?>
            <form method="POST">
                <div class="form-group">
                    <label>รหัสนักศึกษา / ชื่อผู้ใช้งาน</label>
                    <input type="text" name="username" required placeholder="เช่น std01 หรือ teacher01">
                </div>
                <div class="form-group">
                    <label>รหัสผ่าน</label>
                    <input type="password" name="password" required placeholder="กรอกรหัสผ่าน (ทดสอบ: 1234)">
                </div>
                <button type="submit" class="btn btn-primary btn-block">เข้าสู่ระบบ</button>
            </form>
            <div style="margin-top: 1.5rem; font-size: 0.85rem; color: #64748b;">
                <strong>บัญชีทดสอบ (รหัสผ่าน 1234):</strong><br>
                - นักเรียน: <code>std01</code>, <code>std02</code><br>
                - ครูผู้สอน: <code>teacher01</code><br>
                - ครูที่ปรึกษา: <code>advisor01</code><br>
                - ฝ่ายปกครอง: <code>admin_disc</code><br>
                - รอง ผอ.กิจการฯ: <code>deputy01</code>
            </div>
        </div>
    </div>
</body>
</html>