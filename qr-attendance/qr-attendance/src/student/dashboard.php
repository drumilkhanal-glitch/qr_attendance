<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';

require_student();

$studentId = (int)$_SESSION['student_id'];
$pdo = db();

// Get student info
$stmt = $pdo->prepare("SELECT student_no, full_name FROM student WHERE id = ?");
$stmt->execute([$studentId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

// Get attendance records
$stmt = $pdo->prepare("
    SELECT
        a.marked_at,
        a.marked_by,
        cs.class_name,
        cs.subject_name,
        s.starts_at
    FROM attendance a
    JOIN attendance_session s ON s.id = a.session_id
    JOIN class_subject cs ON cs.id = s.class_subject_id
    WHERE a.student_id = ?
    ORDER BY a.marked_at DESC
    LIMIT 50
");
$stmt->execute([$studentId]);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate stats
$totalAttendance = count($records);
$uniqueSubjects = count(array_unique(array_column($records, 'subject_name')));
$uniqueClasses = count(array_unique(array_column($records, 'class_name')));

// Display helpers
$fullName = $student['full_name'] ?? 'Student';
$nameParts = preg_split('/\s+/', trim($fullName));
$initials = mb_strtoupper(
    mb_substr($nameParts[0], 0, 1) . (count($nameParts) > 1 ? mb_substr(end($nameParts), 0, 1) : '')
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Student Dashboard - Attendance System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700;800&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
<style>
:root{
  --ink:#122033; --muted:#55627a; --paper:#f4f6fa; --card:#fff; --line:#dde3ee;
  --accent:#0b8f63; --accent-dark:#087450; --accent-soft:#def5ec; --scan:#18c58f; --danger:#b3261e;
  --head:"Bricolage Grotesque","Segoe UI",system-ui,sans-serif;
  --body:"DM Sans","Segoe UI",system-ui,sans-serif;
  --radius:18px;
}
*{box-sizing:border-box;margin:0}
body{font-family:var(--body);color:var(--ink);background:var(--paper);line-height:1.6;-webkit-font-smoothing:antialiased}
a{color:inherit}
:focus-visible{outline:3px solid var(--accent);outline-offset:3px;border-radius:6px}
.wrap{width:min(1120px,100% - 2.5rem);margin-inline:auto}

/* nav */
.nav{background:#fff;border-bottom:1px solid var(--line);position:sticky;top:0;z-index:10}
.nav .wrap{display:flex;align-items:center;justify-content:space-between;min-height:68px;gap:1rem}
.brand{display:inline-flex;align-items:center;gap:.65rem;font:700 1.15rem var(--head);text-decoration:none}
.brand-mark{width:34px;height:34px;border-radius:9px;background:var(--accent);display:grid;place-items:center}
.brand-mark svg{width:20px;height:20px}
.nav-right{display:flex;align-items:center;gap:.9rem}
.user{display:flex;align-items:center;gap:.6rem;font-weight:700}
.avatar{width:38px;height:38px;border-radius:50%;background:var(--accent-soft);color:var(--accent-dark);display:grid;place-items:center;font:700 .95rem var(--head)}
.logout{display:inline-flex;align-items:center;min-height:40px;padding:.4rem 1rem;border-radius:10px;border:2px solid var(--line);background:#fff;font:700 .92rem var(--body);text-decoration:none;color:var(--ink);transition:.15s}
.logout:hover{border-color:var(--danger);color:var(--danger)}

/* header */
.hello{padding:2.25rem 0 1.5rem}
.hello small{color:var(--muted);font-weight:500}
.hello h1{font:800 clamp(1.8rem,4vw,2.6rem)/1.1 var(--head);letter-spacing:-.02em}

/* stats */
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:1.25rem}
.stat{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:1.4rem;display:flex;align-items:center;gap:1rem}
.stat .ic{flex:none;width:52px;height:52px;border-radius:14px;background:var(--accent-soft);display:grid;place-items:center}
.stat svg{width:26px;height:26px;stroke:var(--accent);fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.num{font:800 2.2rem/1 var(--head)}
.lbl{color:var(--muted);font-weight:500;margin-top:.2rem}

/* scan card */
.scan{margin-top:1.5rem;background:var(--accent);color:#fff;border-radius:var(--radius);padding:2rem;display:flex;align-items:center;justify-content:space-between;gap:1.5rem;position:relative;overflow:hidden}
.scan::after{content:"";position:absolute;width:380px;height:380px;border-radius:50%;right:-120px;top:-160px;background:rgba(255,255,255,.09)}
.scan>*{position:relative;z-index:1}
.scan h2{font:800 1.7rem/1.15 var(--head)}
.scan p{margin-top:.4rem;color:#d6f5e8;max-width:46ch}
.scan-btn{display:inline-flex;align-items:center;gap:.6rem;min-height:56px;padding:.8rem 1.8rem;border-radius:14px;background:#fff;color:var(--accent-dark);font:700 1.1rem var(--body);text-decoration:none;white-space:nowrap;transition:transform .15s,box-shadow .15s}
.scan-btn:hover{transform:translateY(-2px);box-shadow:0 12px 26px rgba(0,0,0,.2)}
.scan-btn svg{width:22px;height:22px;stroke:currentColor;fill:none;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round}

/* history */
.panel{margin:1.5rem 0 3rem;background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:1.75rem}
.panel-head{display:flex;justify-content:space-between;align-items:baseline;gap:1rem;flex-wrap:wrap;margin-bottom:1.1rem}
.panel h2{font:700 1.5rem var(--head)}
.count{color:var(--muted);font-size:.95rem}
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse}
th{text-align:left;font-size:.8rem;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);padding:.75rem 1rem;background:var(--paper);white-space:nowrap}
th:first-child{border-radius:10px 0 0 10px} th:last-child{border-radius:0 10px 10px 0}
td{padding:1rem;border-bottom:1px solid var(--line)}
tr:last-child td{border-bottom:0}
tbody tr:hover td{background:#fafbfd}
td.class{font-weight:700}
td.muted{color:var(--muted)}
.badge{display:inline-flex;align-items:center;gap:.4rem;padding:.25rem .75rem;border-radius:999px;background:var(--accent-soft);color:var(--accent-dark);font-weight:700;font-size:.85rem;white-space:nowrap}
.badge i{width:7px;height:7px;border-radius:50%;background:var(--accent)}
.badge.manual{background:#eef1f7;color:var(--muted)} .badge.manual i{background:var(--muted)}

.empty{text-align:center;padding:2rem 1rem;color:var(--muted)}
.empty p{margin-bottom:1.1rem}
.scan-btn.go{background:var(--accent);color:#fff}

/* responsive */
@media (max-width:820px){
  .stats{grid-template-columns:1fr}
  .stat{padding:1.1rem}
  .scan{flex-direction:column;align-items:flex-start;padding:1.5rem}
  .scan-btn{width:100%;justify-content:center}
  .user span.name{display:none}
}
@media (max-width:700px){
  .panel{padding:1.25rem}
  thead{position:absolute;left:-9999px}
  table,tbody,tr,td{display:block;width:100%}
  tr{border:1px solid var(--line);border-radius:14px;padding:.5rem .9rem;margin-bottom:.9rem}
  td{display:flex;justify-content:space-between;gap:1rem;padding:.55rem 0;border-bottom:1px dashed var(--line);text-align:right}
  td:last-child{border-bottom:0}
  td::before{content:attr(data-label);color:var(--muted);font-weight:500;text-align:left}
  tbody tr:hover td{background:none}
}
@media (prefers-reduced-motion:reduce){.scan-btn{transition:none}}
</style>
</head>
<body>

<nav class="nav">
  <div class="wrap">
    <a class="brand" href="/student/dashboard.php">
      <span class="brand-mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><path d="M8 12h8"/></svg>
      </span>
      QR Attendance
    </a>
    <div class="nav-right">
      <div class="user"><span class="avatar" aria-hidden="true"><?= htmlspecialchars($initials) ?></span><span class="name"><?= htmlspecialchars($fullName) ?></span></div>
      <a class="logout" href="/logout.php">Logout</a>
    </div>
  </div>
</nav>

<main class="wrap">

  <header class="hello">
    <small>Student dashboard</small>
    <h1>Welcome, <?= htmlspecialchars($fullName) ?></h1>
  </header>

  <section class="stats" aria-label="Summary">
    <div class="stat">
      <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg></div>
      <div><div class="num"><?= $totalAttendance ?></div><div class="lbl">Total sessions</div></div>
    </div>
    <div class="stat">
      <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 9l9-5 9 5-9 5-9-5z"/><path d="M7 11.5V16c0 1.2 2.2 2.5 5 2.5s5-1.3 5-2.5v-4.5"/></svg></div>
      <div><div class="num"><?= $uniqueClasses ?></div><div class="lbl">Classes</div></div>
    </div>
    <div class="stat">
      <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3V4z"/><path d="M5 17a3 3 0 0 1 3-3h11"/></svg></div>
      <div><div class="num"><?= $uniqueSubjects ?></div><div class="lbl">Subjects</div></div>
    </div>
  </section>

  <section class="scan" aria-labelledby="mark-title">
    <div>
      <h2 id="mark-title">Mark attendance</h2>
      <p>Your teacher is running a session? Scan the QR code on screen to check in.</p>
    </div>
    <a class="scan-btn" href="/student/mark_attendance.php">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><path d="M8 12h8"/></svg>
      Scan QR
    </a>
  </section>

  <section class="panel" aria-labelledby="hist-title">
    <div class="panel-head">
      <h2 id="hist-title">Attendance history</h2>
      <span class="count"><?= $totalAttendance ?> <?= $totalAttendance === 1 ? 'record' : 'records' ?></span>
    </div>
    <?php if (empty($records)): ?>
      <div class="empty">
        <p>No attendance records yet. Start by scanning a QR code.</p>
        <a class="scan-btn go" href="/student/mark_attendance.php">Scan QR</a>
      </div>
    <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Class</th><th>Subject</th><th>Date</th><th>Time</th><th>Method</th></tr></thead>
        <tbody>
          <?php foreach ($records as $r): ?>
          <tr>
            <td class="class" data-label="Class"><?= htmlspecialchars($r['class_name']) ?></td>
            <td data-label="Subject"><?= htmlspecialchars($r['subject_name']) ?></td>
            <td class="muted" data-label="Date"><?= date('M d, Y', strtotime($r['marked_at'])) ?></td>
            <td class="muted" data-label="Time"><?= date('h:i A', strtotime($r['marked_at'])) ?></td>
            <td data-label="Method">
              <?php if ($r['marked_by'] === 'qr_scan'): ?>
                <span class="badge"><i></i>QR Scan</span>
              <?php else: ?>
                <span class="badge manual"><i></i>Manual</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>

</main>
</body>
</html>