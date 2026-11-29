
<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_teacher();

$pdo = db();
$subjects = $pdo->query("SELECT id, class_name, subject_name FROM class_subject ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Teacher Dashboard</title>
  <style>
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { font-family: Arial, sans-serif; background: #f5f5f5; }
    
    .container { max-width: 900px; margin: 0 auto; padding: 20px; }
    
    .header { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); margin-bottom: 20px; }
    .header h1 { color: #333; margin-bottom: 5px; }
    .header p { color: #666; }
    
    .nav-buttons { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; margin-bottom: 20px; }
    
    .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); margin-bottom: 20px; }
    .card h2 { color: #333; margin-bottom: 15px; font-size: 18px; }
    
    .btn { 
      padding: 12px 20px; 
      border: none; 
      border-radius: 6px; 
      cursor: pointer; 
      font-size: 14px; 
      font-weight: bold; 
      text-decoration: none; 
      text-align: center;
      transition: 0.3s;
      display: inline-block;
    }
    
    .btn-primary { background: #0066cc; color: white; }
    .btn-primary:hover { background: #0052a3; }
    
    .btn-secondary { background: #666; color: white; }
    .btn-secondary:hover { background: #555; }
    
    .btn-success { background: #28a745; color: white; }
    .btn-success:hover { background: #218838; }
    
    .btn-warning { background: #ffc107; color: #333; }
    .btn-warning:hover { background: #e0a800; }
    
    .form-group { margin-bottom: 15px; }
    label { display: block; margin-bottom: 5px; font-weight: bold; color: #333; }
    select { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px; font-size: 14px; }
    select:focus { outline: none; border-color: #0066cc; }
    
    .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    @media (max-width: 600px) { .grid-2 { grid-template-columns: 1fr; } }
    
    .icon { font-size: 20px; margin-right: 5px; }
    
    .logout { position: fixed; top: 20px; right: 20px; }
  </style>
</head>
<body>

<div class="logout">
  <a href="/logout.php" class="btn btn-secondary">Logout</a>
</div>

<div class="container">
  <div class="header">
    <h1> Teacher Dashboard</h1>
    <p>Welcome! Choose how you want to mark attendance today.</p>
  </div>

  <!-- Quick Action Buttons -->
  <div class="nav-buttons">
    <a href="/teacher/manual_attendance.php" class="btn btn-success" style="font-size: 16px; padding: 15px;">
      <div class="icon"></div>
      <div>Manual Attendance</div>
    </a>
    <a href="/teacher/dashboard.php#qr" class="btn btn-primary" style="font-size: 16px; padding: 15px;">
      <div class="icon"></div>
      <div>QR Code Session</div>
    </a>
    <a href="/teacher/reports.php" class="btn btn-secondary" style="font-size: 16px; padding: 15px;">
      <div class="icon"></div>
      <div>View Reports</div>
    </a>
  </div>

  <!-- QR Code Session Section -->
  <div class="card" id="qr">
    <h2>Generate QR Code Session</h2>
    <p style="margin-bottom: 15px; color: #666;">Students can scan a QR code from their phones to mark attendance.</p>
    
    <form method="get" action="/teacher/create_session.php">
      <div class="grid-2">
        <div class="form-group">
          <label for="class_subject_id">Select Class/Subject:</label>
          <select name="class_subject_id" id="class_subject_id" required>
            <option value="">-- Choose --</option>
            <?php foreach ($subjects as $s): ?>
              <option value="<?= (int)$s['id'] ?>">
                <?= htmlspecialchars($s['class_name'] . ' - ' . $s['subject_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="expire_minutes">Session Duration (minutes):</label>
          <select name="expire_minutes" id="expire_minutes">
            <option value="5">5 minutes</option>
            <option value="10">10 minutes</option>
            <option value="15">15 minutes</option>
            
          </select>
        </div>
      </div>
      <button type="submit" class="btn btn-primary">Generate QR Session</button>
    </form>
  </div>

  <!-- Manual Attendance Section -->
  <div class="card">
    <h2> Manual Attendance</h2>
    <p style="margin-bottom: 15px; color: #666;">Mark students present directly without scanning QR codes. Best for roll calls in class.</p>
    <a href="/teacher/manual_attendance.php" class="btn btn-success">Start Manual Attendance</a>
  </div>

  <!-- Reports Section -->
  <div class="card">
    <h2>Attendance Reports</h2>
    <p style="margin-bottom: 15px; color: #666;">View attendance history, student count, and session details.</p>
    <a href="/teacher/reports.php" class="btn btn-secondary">View Reports</a>
  </div>
</div>

</body>
</html>
