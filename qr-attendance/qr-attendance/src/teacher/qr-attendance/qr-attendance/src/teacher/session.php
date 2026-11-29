<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_teacher();
require_once __DIR__ . '/../lib/db.php';

$teacherId = (int)$_SESSION['teacher_id'];
$sessionId = (int)($_GET['id'] ?? 0);

if ($sessionId <= 0) {
    http_response_code(400);
    die("Invalid session ID");
}

$pdo = db();

// Get session details - scoped to teacher for security
$stmt = $pdo->prepare("
    SELECT s.*, cs.class_name, cs.subject_name
    FROM attendance_session s
    JOIN class_subject cs ON cs.id = s.class_subject_id
    WHERE s.id = ? AND s.teacher_id = ?
    LIMIT 1
");
$stmt->execute([$sessionId, $teacherId]);
$session = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$session) {
    http_response_code(404);
    die("Session not found");
}

// Get attendance records
$stmt = $pdo->prepare("
    SELECT st.student_no, st.full_name, a.marked_at, a.marked_by
    FROM attendance a
    JOIN student st ON st.id = a.student_id
    WHERE a.session_id = ?
    ORDER BY a.marked_at ASC
");
$stmt->execute([$sessionId]);
$attendees = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate session status
$now = new DateTimeImmutable('now');
$expiresAt = new DateTimeImmutable($session['expires_at']);
$startsAt = new DateTimeImmutable($session['starts_at']);
$isActive = $now <= $expiresAt;
$attendanceRate = !empty($attendees) ? count($attendees) : 0;

// Get total enrolled students for this class
$stmt = $pdo->prepare("
    SELECT COUNT(DISTINCT student_id) as total_enrolled
    FROM student_enrollment
    WHERE class_subject_id = ?
");
$stmt->execute([$session['class_subject_id']]);
$classStats = $stmt->fetch(PDO::FETCH_ASSOC);
$totalEnrolled = $classStats['total_enrolled'] ?? 0;
$attendancePercentage = $totalEnrolled > 0 ? round(($attendanceRate / $totalEnrolled) * 100) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Session Details - Attendance Management</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700;800&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
<style>
:root{
  --ink:#122033; --muted:#55627a; --paper:#f4f6fa; --card:#fff; --line:#dde3ee;
  --accent:#3347d6; --accent-dark:#2638b8; --accent-soft:#e8ebff;
  --ok:#087450; --ok-soft:#def5ec; --bad:#a3231b; --bad-soft:#fde4e2;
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
.nav-links{display:flex;align-items:center;gap:.5rem}
.nl{display:inline-flex;align-items:center;min-height:40px;padding:.4rem 1rem;border-radius:10px;font:700 .92rem var(--body);text-decoration:none;color:var(--muted);transition:.15s}
.nl:hover{color:var(--accent);background:var(--accent-soft)}

/* header */
.head{padding:2rem 0 1.5rem}
.crumb{display:inline-flex;gap:.4rem;color:var(--muted);text-decoration:none;font-weight:500;font-size:.95rem}
.crumb:hover{color:var(--accent)}
.head-row{display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;flex-wrap:wrap;margin-top:.6rem}
h1{font:800 clamp(1.7rem,4vw,2.5rem)/1.12 var(--head);letter-spacing:-.02em}
.sub{color:var(--muted);margin-top:.3rem}
.badge{display:inline-flex;align-items:center;gap:.5rem;padding:.4rem 1rem;border-radius:999px;font-weight:700;font-size:.9rem;white-space:nowrap}
.badge i{width:9px;height:9px;border-radius:50%;background:currentColor}
.badge.on{background:var(--ok-soft);color:var(--ok)}
.badge.off{background:var(--bad-soft);color:var(--bad)}

/* stats */
.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:1.25rem}
.stat{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:1.3rem;display:flex;align-items:center;gap:1rem}
.stat .ic{flex:none;width:50px;height:50px;border-radius:14px;background:var(--accent-soft);display:grid;place-items:center}
.stat svg{width:25px;height:25px;stroke:var(--accent);fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.stat.off .ic{background:var(--bad-soft)} .stat.off svg{stroke:var(--bad)}
.stat.on .ic{background:var(--ok-soft)} .stat.on svg{stroke:var(--ok)}
.num{font:800 2rem/1 var(--head)}
.lbl{color:var(--muted);font-weight:500;font-size:.9rem;margin-top:.2rem}

/* details */
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:1.75rem;margin-top:1.5rem}
.card h2{font:700 1.4rem var(--head)}
.info{display:grid;grid-template-columns:repeat(3,1fr);gap:1.25rem 1.5rem;margin-top:1.25rem}
.info .k{color:var(--muted);font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em}
.info .v{font-weight:700;font-size:1.05rem;margin-top:.15rem}
.rate{grid-column:1/-1;padding-top:1.25rem;border-top:1px solid var(--line)}
.rate-top{display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;font-weight:700}
.rate-top span:last-child{color:var(--accent)}
.bar{height:12px;background:var(--paper);border-radius:999px;overflow:hidden;margin-top:.6rem}
.fill{height:100%;background:var(--accent);border-radius:999px;transition:width .4s ease}

/* attendees */
.panel-head{display:flex;justify-content:space-between;align-items:baseline;gap:1rem;flex-wrap:wrap;margin-bottom:1.1rem}
.count{background:var(--accent-soft);color:var(--accent-dark);font-weight:700;font-size:.9rem;padding:.3rem .9rem;border-radius:999px}
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse}
th{text-align:left;font-size:.78rem;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);padding:.75rem .9rem;background:var(--paper);white-space:nowrap}
th:first-child{border-radius:10px 0 0 10px} th:last-child{border-radius:0 10px 10px 0}
td{padding:.9rem;border-bottom:1px solid var(--line);vertical-align:middle}
tr:last-child td{border-bottom:0}
tbody tr:hover td{background:#fafbfd}
td.idx{color:var(--muted);font-weight:700;width:48px}
.who{display:flex;align-items:center;gap:.8rem}
.av{flex:none;width:40px;height:40px;border-radius:50%;background:var(--accent-soft);color:var(--accent-dark);display:grid;place-items:center;font:700 .95rem var(--head)}
.who strong{display:block;line-height:1.25}
.who small{color:var(--accent);font-weight:700}
td.time{color:var(--muted);font-size:.93rem;white-space:nowrap}
.method{display:inline-flex;align-items:center;gap:.4rem;padding:.25rem .75rem;border-radius:999px;font-weight:700;font-size:.82rem;white-space:nowrap}
.method i{width:7px;height:7px;border-radius:50%;background:currentColor}
.method.qr{background:var(--ok-soft);color:var(--ok)}
.method.manual{background:#eef1f7;color:var(--muted)}
.empty{text-align:center;padding:2.5rem 1rem;color:var(--muted)}
.empty .ic{width:60px;height:60px;border-radius:18px;background:var(--accent-soft);display:grid;place-items:center;margin:0 auto 1rem}
.empty svg{width:30px;height:30px;stroke:var(--accent);fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}

.actions{display:flex;gap:.75rem;flex-wrap:wrap;margin:1.5rem 0 3.5rem}
.btn{display:inline-flex;align-items:center;justify-content:center;min-height:50px;padding:.6rem 1.5rem;border-radius:12px;border:2px solid var(--line);background:#fff;color:var(--ink);font:700 .98rem var(--body);text-decoration:none;transition:.15s}
.btn:hover{border-color:var(--accent);color:var(--accent)}
.btn-primary{background:var(--accent);border-color:var(--accent);color:#fff}
.btn-primary:hover{background:var(--accent-dark);border-color:var(--accent-dark);color:#fff;transform:translateY(-2px);box-shadow:0 10px 22px rgba(51,71,214,.3)}

@media (max-width:980px){.stats{grid-template-columns:repeat(2,1fr)}.info{grid-template-columns:repeat(2,1fr)}}
@media (max-width:700px){
  .stats{grid-template-columns:1fr}
  .info{grid-template-columns:1fr}
  .card{padding:1.25rem}
  .actions .btn{width:100%}
  thead{position:absolute;left:-9999px}
  table,tbody,tr,td{display:block;width:100%}
  tr{border:1px solid var(--line);border-radius:14px;padding:.5rem .9rem;margin-bottom:.9rem}
  td{display:flex;justify-content:space-between;align-items:center;gap:1rem;padding:.55rem 0;border-bottom:1px dashed var(--line);text-align:right}
  td:last-child{border-bottom:0}
  td::before{content:attr(data-label);color:var(--muted);font-weight:500;text-align:left}
  td.idx{width:100%}
  tbody tr:hover td{background:none}
  .nl.hide-sm{display:none}
}
@media (prefers-reduced-motion:reduce){.btn,.fill{transition:none}}
</style>
</head>
<body>

<nav class="nav">
  <div class="wrap">
    <a class="brand" href="/teacher/dashboard.php">
      <span class="brand-mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" width="20" height="20"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><path d="M8 12h8"/></svg>
      </span>
      Attendance Management
    </a>
    <div class="nav-links">
      <a class="nl hide-sm" href="/teacher/reports.php">Back to Reports</a>
      <a class="nl" href="/teacher/dashboard.php">Dashboard</a>
    </div>
  </div>
</nav>

<main class="wrap">

  <header class="head">
    <a class="crumb" href="/teacher/reports.php">&larr; Back to reports</a>
    <div class="head-row">
      <div>
        <h1><?= htmlspecialchars($session['class_name'] . ' - ' . $session['subject_name']) ?></h1>
        <p class="sub">Session details &amp; attendance records</p>
      </div>
      <span class="badge <?= $isActive ? 'on' : 'off' ?>"><i></i><?= $isActive ? 'Active' : 'Expired' ?></span>
    </div>
  </header>

  <section class="stats" aria-label="Summary">
    <div class="stat">
      <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg></div>
      <div><div class="num"><?= $attendanceRate ?></div><div class="lbl">Students marked</div></div>
    </div>
    <div class="stat">
      <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg></div>
      <div><div class="num"><?= $attendancePercentage ?>%</div><div class="lbl">Attendance rate</div></div>
    </div>
    <div class="stat">
      <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M17 4.5a4 4 0 0 1 0 7M22 21a7 7 0 0 0-4-6.3"/></svg></div>
      <div><div class="num"><?= $totalEnrolled ?></div><div class="lbl">Total enrolled</div></div>
    </div>
    <div class="stat <?= $isActive ? 'on' : 'off' ?>">
      <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></div>
      <div><div class="num"><?= $isActive ? 'Active' : 'Closed' ?></div><div class="lbl">Session status</div></div>
    </div>
  </section>

  <section class="card" aria-labelledby="info-title">
    <h2 id="info-title">Session information</h2>
    <div class="info">
      <div><div class="k">Started at</div><div class="v"><?= date('M d, Y • h:i A', strtotime($session['starts_at'])) ?></div></div>
      <div><div class="k">Expires at</div><div class="v"><?= date('M d, Y • h:i A', strtotime($session['expires_at'])) ?></div></div>
      <div><div class="k">Session ID</div><div class="v"><?= (int)$session['id'] ?></div></div>
      <div class="rate">
        <div class="rate-top">
          <span><?= $attendanceRate ?> of <?= $totalEnrolled ?> students</span>
          <span><?= $attendancePercentage ?>%</span>
        </div>
        <div class="bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= min(100, (int)$attendancePercentage) ?>" aria-label="Attendance rate">
          <div class="fill" style="width: <?= min(100, (int)$attendancePercentage) ?>%"></div>
        </div>
      </div>
    </div>
  </section>

  <section class="card" aria-labelledby="rec-title">
    <div class="panel-head">
      <h2 id="rec-title">Attendance records</h2>
      <span class="count"><?= count($attendees) ?> Marked</span>
    </div>

    <?php if (empty($attendees)): ?>
      <div class="empty">
        <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M19 8v6M16 11h6"/></svg></div>
        <p>No students have marked attendance yet</p>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>#</th><th>Student</th><th>Marked at</th><th>Method</th></tr>
          </thead>
          <tbody>
            <?php foreach ($attendees as $idx => $attendee): ?>
              <tr>
                <td class="idx" data-label="No."><?= $idx + 1 ?></td>
                <td data-label="Student">
                  <div class="who">
                    <span class="av" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($attendee['full_name'], 0, 1))) ?></span>
                    <div>
                      <strong><?= htmlspecialchars($attendee['full_name']) ?></strong>
                      <small><?= htmlspecialchars($attendee['student_no']) ?></small>
                    </div>
                  </div>
                </td>
                <td class="time" data-label="Marked at"><?= date('M d, Y • h:i A', strtotime($attendee['marked_at'])) ?></td>
                <td data-label="Method">
                  <?php if ($attendee['marked_by'] === 'manual'): ?>
                    <span class="method manual"><i></i>Manually marked</span>
                  <?php else: ?>
                    <span class="method qr"><i></i>QR scan</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <div class="actions">
    <a href="/teacher/reports.php" class="btn btn-primary">Back to Reports</a>
    <a href="/teacher/dashboard.php" class="btn">Dashboard</a>
  </div>

</main>
</body>
</html>