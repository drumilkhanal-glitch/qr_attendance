<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';

require_teacher();

$teacherId = (int)$_SESSION['teacher_id'];
$pdo = db();

// Get teacher info
$stmt = $pdo->prepare("SELECT id, username FROM teacher WHERE id = ?");
$stmt->execute([$teacherId]);
$teacher = $stmt->fetch(PDO::FETCH_ASSOC);

// Get sessions managed by this teacher
$stmt = $pdo->prepare("
    SELECT
        s.id,
        s.token,
        s.session_name,
        s.starts_at,
        s.expires_at,
        s.status,
        cs.class_name,
        cs.subject_name,
        COUNT(a.id) as attendance_count,
        COUNT(DISTINCT a.student_id) as unique_students
    FROM attendance_session s
    JOIN class_subject cs ON cs.id = s.class_subject_id
    LEFT JOIN attendance a ON a.session_id = s.id
    WHERE s.teacher_id = ?
    GROUP BY s.id
    ORDER BY s.starts_at DESC
    LIMIT 20
");
$stmt->execute([$teacherId]);
$sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get stats
$totalSessions = count($sessions);
$totalAttendanceMarked = array_sum(array_column($sessions, 'attendance_count'));

// Display helpers
$username = $teacher['username'] ?? 'Teacher';
$initials = mb_strtoupper(mb_substr($username, 0, 2));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Teacher Dashboard - Attendance System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700;800&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
<style>
:root{
  --ink:#122033; --muted:#55627a; --paper:#f4f6fa; --card:#fff; --line:#dde3ee;
  --accent:#3347d6; --accent-dark:#2638b8; --accent-soft:#e8ebff; --danger:#b3261e;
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
.stats{display:grid;grid-template-columns:repeat(2,1fr);gap:1.25rem}
.stat{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:1.4rem;display:flex;align-items:center;gap:1rem}
.stat .ic{flex:none;width:52px;height:52px;border-radius:14px;background:var(--accent-soft);display:grid;place-items:center}
svg.i{width:26px;height:26px;stroke:var(--accent);fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.num{font:800 2.2rem/1 var(--head)}
.lbl{color:var(--muted);font-weight:500;margin-top:.2rem}

/* hero action */
.start{margin-top:1.5rem;background:var(--accent);color:#fff;border-radius:var(--radius);padding:2rem;display:flex;align-items:center;justify-content:space-between;gap:1.5rem;position:relative;overflow:hidden}
.start::after{content:"";position:absolute;width:380px;height:380px;border-radius:50%;right:-120px;top:-160px;background:rgba(255,255,255,.09)}
.start>*{position:relative;z-index:1}
.start h2{font:800 1.7rem/1.15 var(--head)}
.start p{margin-top:.4rem;color:#dfe4ff;max-width:48ch}
.start-btn{display:inline-flex;align-items:center;gap:.6rem;min-height:56px;padding:.8rem 1.8rem;border-radius:14px;background:#fff;color:var(--accent-dark);font:700 1.1rem var(--body);text-decoration:none;white-space:nowrap;transition:transform .15s,box-shadow .15s}
.start-btn:hover{transform:translateY(-2px);box-shadow:0 12px 26px rgba(0,0,0,.2)}
.start-btn svg{width:22px;height:22px;stroke:currentColor;fill:none;stroke-width:2.4;stroke-linecap:round;stroke-linejoin:round}

/* quick actions */
.section-title{font:700 1.5rem var(--head);margin:2rem 0 1rem}
.actions{display:grid;grid-template-columns:repeat(4,1fr);gap:1.25rem;margin-bottom:3rem}
.action{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:1.4rem;text-decoration:none;display:flex;flex-direction:column;gap:.35rem;transition:transform .15s,border-color .15s,box-shadow .15s}
.action:hover{transform:translateY(-3px);border-color:var(--accent);box-shadow:0 12px 26px rgba(51,71,214,.12)}
.action .ic{width:48px;height:48px;border-radius:13px;background:var(--accent-soft);display:grid;place-items:center;margin-bottom:.6rem;transition:background .15s}
.action:hover .ic{background:var(--accent)}
.action:hover svg.i{stroke:#fff}
.action h3{font:700 1.15rem var(--head)}
.action p{color:var(--muted);font-size:.93rem}
.go{margin-top:auto;padding-top:.6rem;color:var(--accent);font-weight:700;font-size:.92rem}

/* recent sessions */
.panel{margin:0 0 3rem;background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:1.75rem}
.panel-head{display:flex;justify-content:space-between;align-items:baseline;gap:1rem;flex-wrap:wrap;margin-bottom:1.1rem}
.panel h2{font:700 1.5rem var(--head)}
.count{color:var(--muted);font-size:.95rem}
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse}
th{text-align:left;font-size:.78rem;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);padding:.75rem .9rem;background:var(--paper);white-space:nowrap}
th:first-child{border-radius:10px 0 0 10px} th:last-child{border-radius:0 10px 10px 0}
td{padding:.95rem .9rem;border-bottom:1px solid var(--line);vertical-align:middle}
tr:last-child td{border-bottom:0}
tbody tr:hover td{background:#fafbfd}
td.cls{font-weight:700}
td.muted{color:var(--muted);font-size:.93rem;white-space:nowrap}
td code{background:var(--paper);padding:.2rem .55rem;border-radius:7px;font:500 .88rem ui-monospace,Consolas,monospace}
.pill{display:inline-flex;align-items:center;gap:.4rem;padding:.25rem .75rem;border-radius:999px;font-weight:700;font-size:.82rem;white-space:nowrap}
.pill i{width:7px;height:7px;border-radius:50%;background:currentColor}
.pill.active{background:#def5ec;color:#087450}
.pill.expired{background:#fff1d6;color:#8a5200}
.pill.closed{background:#fde4e2;color:#a3231b}
.pill.other{background:#eef1f7;color:var(--muted)}
.view{display:inline-flex;align-items:center;min-height:38px;padding:.3rem 1rem;border-radius:10px;background:var(--accent-soft);color:var(--accent-dark);font-weight:700;font-size:.9rem;text-decoration:none;transition:.15s}
.view:hover{background:var(--accent);color:#fff}
.empty{text-align:center;padding:2rem 1rem;color:var(--muted)}
.empty p{margin-bottom:1.1rem}
.start-btn.go{background:var(--accent);color:#fff}

@media (max-width:900px){
  .panel{padding:1.25rem}
  thead{position:absolute;left:-9999px}
  table,tbody,tr,td{display:block;width:100%}
  tr{border:1px solid var(--line);border-radius:14px;padding:.5rem .9rem;margin-bottom:.9rem}
  td{display:flex;justify-content:space-between;align-items:center;gap:1rem;padding:.55rem 0;border-bottom:1px dashed var(--line);text-align:right}
  td:last-child{border-bottom:0}
  td::before{content:attr(data-label);color:var(--muted);font-weight:500;text-align:left}
  tbody tr:hover td{background:none}
}
@media (max-width:980px){.actions{grid-template-columns:repeat(2,1fr)}}
@media (max-width:700px){
  .stats{grid-template-columns:1fr}
  .stat{padding:1.1rem}
  .start{flex-direction:column;align-items:flex-start;padding:1.5rem}
  .start-btn{width:100%;justify-content:center}
  .user .name{display:none}
}
@media (max-width:480px){.actions{grid-template-columns:1fr}}
@media (prefers-reduced-motion:reduce){.start-btn,.action,.action .ic{transition:none}}
</style>
</head>
<body>

<nav class="nav">
  <div class="wrap">
    <a class="brand" href="/teacher/dashboard.php">
      <span class="brand-mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" width="20" height="20"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><path d="M8 12h8"/></svg>
      </span>
      QR Attendance
    </a>
    <div class="nav-right">
      <div class="user"><span class="avatar" aria-hidden="true"><?= htmlspecialchars($initials) ?></span><span class="name"><?= htmlspecialchars($username) ?></span></div>
      <a class="logout" href="/logout.php">Logout</a>
    </div>
  </div>
</nav>

<main class="wrap">

  <header class="hello">
    <small>Teacher dashboard</small>
    <h1>Welcome, <?= htmlspecialchars($username) ?></h1>
  </header>

  <section class="stats" aria-label="Summary">
    <div class="stat">
      <div class="ic" aria-hidden="true"><svg class="i" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4M16 2v4M3 10h18"/></svg></div>
      <div><div class="num"><?= $totalSessions ?></div><div class="lbl">Sessions created</div></div>
    </div>
    <div class="stat">
      <div class="ic" aria-hidden="true"><svg class="i" viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg></div>
      <div><div class="num"><?= $totalAttendanceMarked ?></div><div class="lbl">Total attendance marked</div></div>
    </div>
  </section>

  <section class="start" aria-labelledby="start-title">
    <div>
      <h2 id="start-title">Start new session</h2>
      <p>Create a new QR code session for students to scan and mark their attendance.</p>
    </div>
    <a class="start-btn" href="/teacher/create_qr.php">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
      Create QR Session
    </a>
  </section>

  <h2 class="section-title">Quick actions</h2>
  <section class="actions">
    <a class="action" href="/teacher/session.php">
      <div class="ic" aria-hidden="true"><svg class="i" viewBox="0 0 24 24"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg></div>
      <h3>View sessions</h3><p>Browse your past and live QR sessions.</p><span class="go">Open &rarr;</span>
    </a>
    <a class="action" href="/teacher/manual_attendance.php">
      <div class="ic" aria-hidden="true"><svg class="i" viewBox="0 0 24 24"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/></svg></div>
      <h3>Mark attendance</h3><p>Add or correct attendance by hand.</p><span class="go">Open &rarr;</span>
    </a>
    <a class="action" href="/teacher/manage_students.php">
      <div class="ic" aria-hidden="true"><svg class="i" viewBox="0 0 24 24"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M17 4.5a4 4 0 0 1 0 7M22 21a7 7 0 0 0-4-6.3"/></svg></div>
      <h3>Manage students</h3><p>Enroll and update student records.</p><span class="go">Open &rarr;</span>
    </a>
    <a class="action" href="/teacher/reports.php">
      <div class="ic" aria-hidden="true"><svg class="i" viewBox="0 0 24 24"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg></div>
      <h3>View reports</h3><p>See attendance summaries and trends.</p><span class="go">Open &rarr;</span>
    </a>
    <a class="action" href="/teacher/view_enrollments.php">
      <div class="ic" aria-hidden="true"><svg class="i" viewBox="0 0 24 24"><path d="M12 2a10 10 0 0 0-10 10 10 10 0 0 0 10 10 10 10 0 0 0 10-10A10 10 0 0 0 12 2zm0 4a4 4 0 1 1 4 4h-8a4 4 0 1 1 4-4z"/></svg></div>
      <h3>View enrollments</h3><p>Check student enrollment status.</p><span class="go">Open &rarr;</span>
    </a>
  </section>

  <section class="panel" aria-labelledby="recent-title">
    <div class="panel-head">
      <h2 id="recent-title">Recent sessions</h2>
      <span class="count"><?= $totalSessions ?> <?= $totalSessions === 1 ? 'session' : 'sessions' ?></span>
    </div>
    <?php if (empty($sessions)): ?>
      <div class="empty">
        <p>No sessions created yet. Start by creating a new session.</p>
        <a class="start-btn go" href="/teacher/create_qr.php">Create QR Session</a>
      </div>
    <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Class</th><th>Subject</th><th>Session name</th><th>Date &amp; time</th>
            <th>Expires at</th><th>Status</th><th>Attendance</th><th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($sessions as $session): ?>
            <?php
              $status = (string)$session['status'];
              $statusClass = in_array($status, ['active', 'expired', 'closed'], true) ? $status : 'other';
            ?>
            <tr>
              <td class="cls" data-label="Class"><?= htmlspecialchars($session['class_name']) ?></td>
              <td data-label="Subject"><?= htmlspecialchars($session['subject_name']) ?></td>
              <td data-label="Session"><code><?= htmlspecialchars($session['session_name'] ?? 'N/A') ?></code></td>
              <td class="muted" data-label="Starts"><?= date('M d, Y h:i A', strtotime($session['starts_at'])) ?></td>
              <td class="muted" data-label="Expires"><?= date('M d, Y h:i A', strtotime($session['expires_at'])) ?></td>
              <td data-label="Status"><span class="pill <?= $statusClass ?>"><i></i><?= htmlspecialchars(ucfirst($status)) ?></span></td>
              <td data-label="Attendance"><?= (int)$session['attendance_count'] ?> / <?= (int)$session['unique_students'] ?></td>
              <td data-label="Actions"><a class="view" href="/teacher/session.php?id=<?= (int)$session['id'] ?>">View</a></td>
             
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