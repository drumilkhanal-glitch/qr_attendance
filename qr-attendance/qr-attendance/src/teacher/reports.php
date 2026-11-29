<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_teacher();

$teacherId = (int)$_SESSION['teacher_id'];
$pdo = db();

// Check if coming from manual attendance marking
$markedCount = (int)($_GET['marked'] ?? 0);
$successMessage = '';
if ($markedCount > 0) {
    $successMessage = "✓ Successfully marked attendance for $markedCount student(s)! Scroll down to see the updated report.";
}

// Get all sessions with attendance counts
$stmt = $pdo->prepare("
    SELECT
        s.id,
        s.starts_at,
        s.expires_at,
        cs.class_name,
        cs.subject_name,
        (SELECT COUNT(*) FROM attendance a WHERE a.session_id = s.id) AS attendee_count,
        (SELECT COUNT(DISTINCT student_id) FROM student_enrollment se WHERE se.class_subject_id = cs.id) AS total_students
    FROM attendance_session s
    JOIN class_subject cs ON cs.id = s.class_subject_id
    WHERE s.teacher_id = ?
    ORDER BY s.starts_at DESC
");
$stmt->execute([$teacherId]);
$sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Attendance Reports</title>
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
.nl{display:inline-flex;align-items:center;min-height:40px;padding:.4rem 1rem;border-radius:10px;font:700 .92rem var(--body);text-decoration:none;color:var(--muted);transition:.15s}
.nl:hover{color:var(--accent);background:var(--accent-soft)}

/* header */
.head{padding:2rem 0 1.5rem}
.crumb{display:inline-flex;gap:.4rem;color:var(--muted);text-decoration:none;font-weight:500;font-size:.95rem}
.crumb:hover{color:var(--accent)}
h1{font:800 clamp(1.8rem,4vw,2.6rem)/1.1 var(--head);letter-spacing:-.02em;margin-top:.5rem}
.sub{color:var(--muted);margin-top:.3rem}

.alert{display:flex;gap:.7rem;align-items:flex-start;padding:.9rem 1.1rem;border-radius:14px;margin-bottom:1.25rem;font-weight:500;background:var(--ok-soft);color:var(--ok);border:1px solid #b5e5d0}
.alert svg{flex:none;width:22px;height:22px;margin-top:1px;stroke:currentColor;fill:none;stroke-width:2.3;stroke-linecap:round;stroke-linejoin:round}

/* stats */
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:1.25rem}
.stat{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:1.3rem;display:flex;align-items:center;gap:1rem}
.stat .ic{flex:none;width:50px;height:50px;border-radius:14px;background:var(--accent-soft);display:grid;place-items:center}
.stat svg{width:25px;height:25px;stroke:var(--accent);fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.stat.on .ic{background:var(--ok-soft)} .stat.on svg{stroke:var(--ok)}
.num{font:800 2.1rem/1 var(--head)}
.lbl{color:var(--muted);font-weight:500;font-size:.9rem;margin-top:.2rem}

/* table card */
.card{margin:1.5rem 0 3.5rem;background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:1.75rem}
.panel-head{display:flex;justify-content:space-between;align-items:baseline;gap:1rem;flex-wrap:wrap;margin-bottom:1.1rem}
.card h2{font:700 1.45rem var(--head)}
.count{color:var(--muted);font-size:.95rem}
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse}
th{text-align:left;font-size:.78rem;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);padding:.75rem .9rem;background:var(--paper);white-space:nowrap}
th:first-child{border-radius:10px 0 0 10px} th:last-child{border-radius:0 10px 10px 0}
td{padding:.95rem .9rem;border-bottom:1px solid var(--line);vertical-align:middle}
tr:last-child td{border-bottom:0}
tbody tr:hover td{background:#fafbfd}
.cs strong{display:block;line-height:1.3}
.cs span{color:var(--muted);font-size:.92rem}
td.time{color:var(--muted);font-size:.92rem;white-space:nowrap}
.att{min-width:150px}
.att-top{display:flex;justify-content:space-between;gap:.75rem;font-weight:700;font-size:.92rem;white-space:nowrap}
.att-top span:last-child{color:var(--accent)}
.bar{height:8px;background:var(--paper);border-radius:999px;overflow:hidden;margin-top:.4rem}
.fill{height:100%;background:var(--accent);border-radius:999px}
.pill{display:inline-flex;align-items:center;gap:.4rem;padding:.25rem .75rem;border-radius:999px;font-weight:700;font-size:.82rem;white-space:nowrap}
.pill i{width:7px;height:7px;border-radius:50%;background:currentColor}
.pill.active{background:var(--ok-soft);color:var(--ok)}
.pill.expired{background:var(--bad-soft);color:var(--bad)}
.view{display:inline-flex;align-items:center;min-height:38px;padding:.3rem 1rem;border-radius:10px;background:var(--accent-soft);color:var(--accent-dark);font-weight:700;font-size:.9rem;text-decoration:none;white-space:nowrap;transition:.15s}
.view:hover{background:var(--accent);color:#fff}

.empty{text-align:center;padding:3rem 1rem;color:var(--muted)}
.empty .ic{width:64px;height:64px;border-radius:18px;background:var(--accent-soft);display:grid;place-items:center;margin:0 auto 1rem}
.empty svg{width:32px;height:32px;stroke:var(--accent);fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.empty p{margin-bottom:1.1rem}
.btn{display:inline-flex;align-items:center;justify-content:center;min-height:50px;padding:.6rem 1.5rem;border-radius:12px;background:var(--accent);color:#fff;font:700 1rem var(--body);text-decoration:none;transition:.15s}
.btn:hover{background:var(--accent-dark);transform:translateY(-2px);box-shadow:0 10px 22px rgba(51,71,214,.3)}

@media (max-width:700px){.stats{grid-template-columns:1fr}.stat{padding:1.1rem}.nl.hide-sm{display:none}}
@media (max-width:900px){
  .card{padding:1.25rem}
  thead{position:absolute;left:-9999px}
  table,tbody,tr,td{display:block;width:100%}
  tr{border:1px solid var(--line);border-radius:14px;padding:.5rem .9rem;margin-bottom:.9rem}
  td{display:flex;justify-content:space-between;align-items:center;gap:1rem;padding:.55rem 0;border-bottom:1px dashed var(--line);text-align:right}
  td:last-child{border-bottom:0}
  td::before{content:attr(data-label);color:var(--muted);font-weight:500;text-align:left;flex:none}
  .att{min-width:0;width:60%}
  .cs{text-align:right}
  tbody tr:hover td{background:none}
}
@media (prefers-reduced-motion:reduce){.btn,.view{transition:none}}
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
    <a class="nl" href="/teacher/dashboard.php">Dashboard</a>
  </div>
</nav>

<main class="wrap">

  <header class="head">
    <a class="crumb" href="/teacher/dashboard.php">&larr; Back to Dashboard</a>
    <h1>Attendance reports</h1>
    <p class="sub">All your sessions and how many students attended.</p>
  </header>

  <?php if ($successMessage): ?>
    <div class="alert" role="status">
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l3 3 5-6"/></svg>
      <span><?= htmlspecialchars(preg_replace('/^✓\s*/u', '', $successMessage)) ?></span>
    </div>
  <?php endif; ?>

  <!-- Statistics -->
  <section class="stats" aria-label="Summary">
    <div class="stat">
      <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4M16 2v4M3 10h18"/></svg></div>
      <div><div class="num"><?= count($sessions) ?></div><div class="lbl">Total sessions</div></div>
    </div>
    <div class="stat">
      <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M17 4.5a4 4 0 0 1 0 7M22 21a7 7 0 0 0-4-6.3"/></svg></div>
      <div><div class="num"><?= array_reduce($sessions, fn($carry, $s) => $carry + $s['attendee_count'], 0) ?></div><div class="lbl">Total attendees</div></div>
    </div>
    <div class="stat on">
      <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></div>
      <div><div class="num"><?= count(array_filter($sessions, fn($s) => strtotime($s['expires_at']) > time())) ?></div><div class="lbl">Active sessions</div></div>
    </div>
  </section>

  <!-- Reports Table -->
  <section class="card" aria-labelledby="all-title">
    <div class="panel-head">
      <h2 id="all-title">All attendance sessions</h2>
      <span class="count"><?= count($sessions) ?> <?= count($sessions) === 1 ? 'session' : 'sessions' ?></span>
    </div>

    <?php if (empty($sessions)): ?>
      <div class="empty">
        <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4M16 2v4M3 10h18"/></svg></div>
        <p>No sessions created yet</p>
        <a class="btn" href="/teacher/create_session.php">Create First Session</a>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Class &amp; Subject</th>
              <th>Started at</th>
              <th>Expires at</th>
              <th>Attendees</th>
              <th>Status</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($sessions as $session):
                $isExpired = strtotime($session['expires_at']) < time();
                $attendanceRate = $session['total_students'] > 0
                    ? round(($session['attendee_count'] / $session['total_students']) * 100)
                    : 0;
            ?>
              <tr>
                <td data-label="Class">
                  <div class="cs">
                    <strong><?= htmlspecialchars($session['class_name']) ?></strong>
                    <span><?= htmlspecialchars($session['subject_name']) ?></span>
                  </div>
                </td>
                <td class="time" data-label="Started"><?= date('M d, Y h:i A', strtotime($session['starts_at'])) ?></td>
                <td class="time" data-label="Expires"><?= date('M d, Y h:i A', strtotime($session['expires_at'])) ?></td>
                <td class="att" data-label="Attendees">
                  <div class="att-top">
                    <span><?= (int)$session['attendee_count'] ?>/<?= (int)$session['total_students'] ?></span>
                    <span><?= $attendanceRate ?>%</span>
                  </div>
                  <div class="bar"><div class="fill" style="width: <?= min(100, (int)$attendanceRate) ?>%"></div></div>
                </td>
                <td data-label="Status">
                  <span class="pill <?= $isExpired ? 'expired' : 'active' ?>"><i></i><?= $isExpired ? 'Expired' : 'Active' ?></span>
                </td>
                <td data-label="Action">
                  <a href="/teacher/session.php?id=<?= (int)$session['id'] ?>" class="view">View Details</a>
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