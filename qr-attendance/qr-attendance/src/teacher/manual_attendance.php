<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_teacher();
require_once __DIR__ . '/../lib/db.php';

$teacherId = (int)$_SESSION['teacher_id'];
$pdo = db();

$message = '';
$messageType = '';

// Get recent sessions so manual marks can be added to the matching QR session.
$stmt = $pdo->prepare("
    SELECT s.id, s.session_name, s.starts_at, s.status,
           cs.class_name, cs.subject_name,
           (SELECT COUNT(*) FROM attendance a WHERE a.session_id = s.id) AS total_marked
    FROM attendance_session s
    JOIN class_subject cs ON cs.id = s.class_subject_id
    WHERE s.teacher_id = ?
    ORDER BY s.starts_at DESC
    LIMIT 20
");
$stmt->execute([$teacherId]);
$recentSessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle form submission for manual attendance
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if ($action === 'select_session') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $stmt = $pdo->prepare("
            SELECT id FROM attendance_session
            WHERE id = ? AND teacher_id = ?
        ");
        $stmt->execute([$sessionId, $teacherId]);

        if ($sessionId > 0 && $stmt->fetch(PDO::FETCH_ASSOC)) {
            $_SESSION['manual_attendance_session_id'] = $sessionId;
        } else {
            $message = 'Please select one of your recent sessions.';
            $messageType = 'error';
        }
    } elseif ($action === 'mark_attendance') {
        $sessionId = (int)($_POST['session_id'] ?? 0);
        $studentIds = $_POST['student_ids'] ?? [];

        if ($sessionId <= 0 || !is_array($studentIds)) {
            $message = 'Invalid attendance submission.';
            $messageType = 'error';
        } else {
            $studentIds = array_values(array_unique(array_filter(
                array_map('intval', $studentIds),
                static fn(int $studentId): bool => $studentId > 0
            )));

            if (empty($studentIds)) {
                $message = 'Select at least one student to mark attendance.';
                $messageType = 'error';
            } else {
                $stmt = $pdo->prepare("
                    SELECT class_subject_id
                    FROM attendance_session
                    WHERE id = ? AND teacher_id = ?
                ");
                $stmt->execute([$sessionId, $teacherId]);
                $session = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$session) {
                    http_response_code(403);
                    $message = 'This attendance session is not available to your account.';
                    $messageType = 'error';
                } else {
                    $studentPlaceholders = implode(', ', array_fill(0, count($studentIds), '?'));
                    $stmt = $pdo->prepare("
                        INSERT INTO attendance (session_id, student_id, marked_at, marked_by)
                        SELECT ?, se.student_id, NOW(), 'manual'
                        FROM student_enrollment se
                        JOIN student s ON s.id = se.student_id
                        WHERE se.class_subject_id = ?
                          AND s.is_active = TRUE
                          AND se.student_id IN ($studentPlaceholders)
                          AND NOT EXISTS (
                              SELECT 1
                              FROM attendance a
                              WHERE a.session_id = ? AND a.student_id = se.student_id
                          )
                    ");
                    $stmt->execute(array_merge(
                        [$sessionId, (int)$session['class_subject_id']],
                        $studentIds,
                        [$sessionId]
                    ));
                    header('Location: /teacher/session.php?id=' . $sessionId);
                    exit;
                }
            }
        }
    } elseif ($action === 'end_session') {
        unset($_SESSION['manual_attendance_session_id']);
        $message = 'Session selection cleared.';
        $messageType = 'info';
    }
}

// Get current session if exists
$currentSessionId = $_SESSION['manual_attendance_session_id'] ?? null;
$currentSession = null;
$sessionAttendees = [];
$enrolledStudents = [];

if ($currentSessionId) {
    $stmt = $pdo->prepare("
        SELECT s.*, cs.class_name, cs.subject_name, 
               (SELECT COUNT(*) FROM attendance WHERE session_id = s.id) as total_marked
        FROM attendance_session s
        JOIN class_subject cs ON cs.id = s.class_subject_id
        WHERE s.id = ? AND s.teacher_id = ?
    ");
    $stmt->execute([$currentSessionId, $teacherId]);
    $currentSession = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($currentSession) {
        // Get already marked students
        $stmt = $pdo->prepare("
            SELECT student_id FROM attendance WHERE session_id = ?
        ");
        $stmt->execute([$currentSessionId]);
        $sessionAttendees = array_map(fn($row) => $row['student_id'], $stmt->fetchAll(PDO::FETCH_ASSOC));
        
        // Get students enrolled in this class
        $stmt = $pdo->prepare("
            SELECT s.id, s.student_no, s.full_name
            FROM student s
            JOIN student_enrollment se ON se.student_id = s.id
            WHERE se.class_subject_id = ? AND s.is_active = TRUE
            ORDER BY s.student_no
        ");
        $stmt->execute([$currentSession['class_subject_id']]);
        $enrolledStudents = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Manual Attendance</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700;800&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
<style>
:root{
  --ink:#122033; --muted:#55627a; --paper:#f4f6fa; --card:#fff; --line:#dde3ee;
  --accent:#3347d6; --accent-dark:#2638b8; --accent-soft:#e8ebff;
  --ok:#087450; --ok-soft:#def5ec; --ok-line:#9fdcc2;
  --bad:#a3231b; --bad-soft:#fde4e2; --info-soft:#e3f1fb; --info:#0b5a85;
  --head:"Bricolage Grotesque","Segoe UI",system-ui,sans-serif;
  --body:"DM Sans","Segoe UI",system-ui,sans-serif;
  --radius:18px;
}
*{box-sizing:border-box;margin:0}
body{font-family:var(--body);color:var(--ink);background:var(--paper);line-height:1.6;-webkit-font-smoothing:antialiased}
a{color:inherit}
:focus-visible{outline:3px solid var(--accent);outline-offset:3px;border-radius:6px}
.wrap{width:min(960px,100% - 2.5rem);margin-inline:auto}

/* nav */
.nav{background:#fff;border-bottom:1px solid var(--line);position:sticky;top:0;z-index:20}
.nav .wrap{display:flex;align-items:center;justify-content:space-between;min-height:68px;gap:1rem}
.brand{display:inline-flex;align-items:center;gap:.65rem;font:700 1.15rem var(--head);text-decoration:none}
.brand-mark{width:34px;height:34px;border-radius:9px;background:var(--accent);display:grid;place-items:center}
.nl{display:inline-flex;align-items:center;min-height:40px;padding:.4rem 1rem;border-radius:10px;font:700 .92rem var(--body);text-decoration:none;color:var(--muted);transition:.15s}
.nl:hover{color:var(--accent);background:var(--accent-soft)}

/* header */
.head{padding:2rem 0 1.5rem}
.crumb{display:inline-flex;gap:.4rem;color:var(--muted);text-decoration:none;font-weight:500;font-size:.95rem}
.crumb:hover{color:var(--accent)}
h1{font:800 clamp(1.8rem,4vw,2.5rem)/1.1 var(--head);letter-spacing:-.02em;margin-top:.5rem}
.sub{color:var(--muted);margin-top:.3rem}

/* messages */
.message{display:none;gap:.7rem;align-items:flex-start;padding:.9rem 1.1rem;border-radius:14px;margin-bottom:1.25rem;font-weight:500;border:1px solid transparent}
.message.show{display:flex}
.message svg{flex:none;width:22px;height:22px;margin-top:1px;stroke:currentColor;fill:none;stroke-width:2.3;stroke-linecap:round;stroke-linejoin:round}
.message-success{background:var(--ok-soft);color:var(--ok);border-color:var(--ok-line)}
.message-error{background:var(--bad-soft);color:var(--bad);border-color:#f1b9b5}
.message-info{background:var(--info-soft);color:var(--info);border-color:#b7d9ee}

.card{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:1.75rem;margin-bottom:1.5rem}
.card h2{font:700 1.4rem var(--head)}
.card .lead{color:var(--muted);margin:.4rem 0 1.4rem}

/* select session */
.form-group{margin-bottom:1.25rem}
label.lab{display:block;margin-bottom:.4rem;font-weight:700;font-size:.95rem}
select{width:100%;min-height:54px;padding:.75rem 2.8rem .75rem 1rem;font:500 .98rem var(--body);color:var(--ink);background:#fff;border:2px solid var(--line);border-radius:12px;appearance:none;transition:border-color .15s,box-shadow .15s;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='20' height='20' viewBox='0 0 24 24' fill='none' stroke='%2355627a' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center}
select:hover{border-color:#b9c3d8}
select:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 4px rgba(51,71,214,.15)}

.btn{display:inline-flex;align-items:center;justify-content:center;gap:.5rem;min-height:52px;padding:.6rem 1.6rem;border:2px solid transparent;border-radius:12px;font:700 1rem var(--body);cursor:pointer;text-decoration:none;transition:transform .15s,box-shadow .15s,background .15s}
.btn-primary{background:var(--accent);color:#fff}
.btn-primary:hover{background:var(--accent-dark);transform:translateY(-2px);box-shadow:0 10px 22px rgba(51,71,214,.3)}
.btn-danger{background:#fff;border-color:#f1b9b5;color:var(--bad);width:100%}
.btn-danger:hover{background:var(--bad-soft);border-color:var(--bad)}

.empty-state{text-align:center;padding:2rem 1rem;color:var(--muted)}
.empty-state a{color:var(--accent);font-weight:700;text-decoration:none}
.empty-state a:hover{text-decoration:underline}

/* selected session banner */
.session-info{background:var(--accent);color:#fff;border-radius:var(--radius);padding:1.75rem;margin-bottom:1.5rem;position:relative;overflow:hidden}
.session-info::after{content:"";position:absolute;width:320px;height:320px;border-radius:50%;right:-110px;top:-140px;background:rgba(255,255,255,.09)}
.session-info>*{position:relative;z-index:1}
.session-info .tag{display:inline-flex;align-items:center;gap:.4rem;font-weight:700;font-size:.88rem;background:rgba(255,255,255,.18);padding:.25rem .8rem;border-radius:999px}
.session-info .tag svg{width:16px;height:16px;stroke:#fff;fill:none;stroke-width:3;stroke-linecap:round;stroke-linejoin:round}
.session-info h3{font:800 1.7rem/1.15 var(--head);margin-top:.8rem}
.session-info .subj{color:#dfe4ff}
.meta{display:grid;grid-template-columns:repeat(3,auto);justify-content:start;gap:.5rem 2.5rem;margin-top:1.2rem}
.meta small{display:block;color:#c9d0ff;font-size:.78rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em}
.meta b{font-size:1.05rem}
.session-status{display:inline-block;margin-top:1.1rem;background:rgba(255,255,255,.18);padding:.3rem .9rem;border-radius:999px;font-size:.88rem;font-weight:500}

/* students */
.toolbar{display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;margin:1.1rem 0}
.search{flex:1;min-width:200px;position:relative}
.search svg{position:absolute;left:14px;top:50%;transform:translateY(-50%);width:19px;height:19px;stroke:var(--muted);fill:none;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round}
.search input{width:100%;min-height:48px;padding:.6rem 1rem .6rem 2.7rem;border:2px solid var(--line);border-radius:12px;font:500 .98rem var(--body);color:var(--ink)}
.search input:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 4px rgba(51,71,214,.15)}
.select-all-box{display:flex;align-items:center;gap:.6rem;min-height:48px;padding:.4rem 1rem;border:2px solid var(--line);border-radius:12px;background:var(--paper);font-weight:700}
.select-all-box input{width:20px;height:20px;accent-color:var(--accent);cursor:pointer}
.select-all-box label{cursor:pointer;margin:0}
.student-count{color:var(--muted);font-weight:500;font-size:.95rem}

.student-list{display:grid;grid-template-columns:repeat(2,1fr);gap:.75rem;max-height:640px;overflow-y:auto;padding:2px}
.student-item{display:flex;align-items:center;gap:.9rem;padding:.8rem 1rem;border:2px solid var(--line);border-radius:14px;background:#fff;cursor:pointer;transition:border-color .15s,background .15s}
.student-item:hover{border-color:var(--accent);background:#fafbff}
.student-item input[type="checkbox"]{flex:none;width:22px;height:22px;accent-color:var(--accent);cursor:pointer}
.student-item:has(input:checked:not(:disabled)){border-color:var(--accent);background:var(--accent-soft)}
.av{flex:none;width:42px;height:42px;border-radius:50%;background:var(--accent-soft);color:var(--accent-dark);display:grid;place-items:center;font:700 .95rem var(--head)}
.student-info{flex:1;min-width:0}
.student-info strong{display:block;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.student-info small{color:var(--accent);font-weight:700;font-size:.85rem}
.student-item.marked{background:var(--ok-soft);border-color:var(--ok-line);cursor:default}
.student-item.marked:hover{background:var(--ok-soft);border-color:var(--ok-line)}
.student-item.marked input[type="checkbox"]{accent-color:var(--ok);cursor:default}
.student-item.marked .av{background:#fff;color:var(--ok)}
.student-item.marked .student-info small{color:var(--ok)}
.student-item.marked::after{content:"Marked";flex:none;font-size:.78rem;font-weight:700;color:var(--ok);background:#fff;padding:.15rem .6rem;border-radius:999px}
.no-match{display:none;text-align:center;color:var(--muted);padding:1.5rem}

/* sticky action bar */
.bar{position:sticky;bottom:0;margin:1.25rem -1.75rem -1.75rem;padding:1rem 1.75rem;background:rgba(255,255,255,.94);backdrop-filter:blur(8px);border-top:1px solid var(--line);border-radius:0 0 var(--radius) var(--radius);display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap}
.summary{display:flex;align-items:baseline;gap:.5rem}
.summary strong{font:800 2rem/1 var(--head);color:var(--accent)}
.summary p{color:var(--muted);font-weight:500}
.end-form{margin-top:1.25rem}

@media (max-width:760px){
  .student-list{grid-template-columns:1fr}
  .meta{grid-template-columns:1fr 1fr}
  .card{padding:1.25rem}
  .bar{margin:1.25rem -1.25rem -1.25rem;padding:.9rem 1.25rem}
  .bar .btn{width:100%}
}
@media (prefers-reduced-motion:reduce){.btn,.student-item{transition:none}}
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
    <a class="crumb" href="/teacher/dashboard.php">&larr; Dashboard</a>
    <h1>Manual attendance</h1>
    <p class="sub">Add students to a session by hand when they cannot scan the QR code.</p>
  </header>

  <?php if ($message): ?>
    <div class="message show message-<?= htmlspecialchars($messageType) ?>" role="alert">
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>
      <span><?= htmlspecialchars($message) ?></span>
    </div>
  <?php endif; ?>

  <?php if (!$currentSession): ?>
    <!-- STATE:SELECT -->
    <!-- Select Existing QR Session -->
    <section class="card">
      <h2>Select a recent QR session</h2>
      <p class="lead">Manual attendance will be added to the selected session and labeled as manually marked.</p>
      <?php if (empty($recentSessions)): ?>
        <div class="empty-state">
          <p>No sessions found. Create a QR session before marking attendance manually.</p>
        </div>
      <?php else: ?>
        <form method="post">
          <input type="hidden" name="action" value="select_session">
          <div class="form-group">
            <label class="lab" for="session_id">QR Session</label>
            <select name="session_id" id="session_id" required>
              <option value="">-- Choose a session --</option>
              <?php foreach ($recentSessions as $recentSession): ?>
                <option value="<?= (int)$recentSession['id'] ?>">
                  <?= htmlspecialchars(
                      $recentSession['class_name'] . ' • ' .
                      $recentSession['subject_name'] . ' • ' .
                      ($recentSession['session_name'] ?: 'QR Session') . ' • ' .
                      date('M d, Y h:i A', strtotime($recentSession['starts_at'])) .
                      ' • ' . ucfirst($recentSession['status']) .
                      ' • ' . (int)$recentSession['total_marked'] . ' marked'
                  ) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <button type="submit" class="btn btn-primary">Continue to Mark Attendance</button>
        </form>
      <?php endif; ?>
    </section>

  <?php else: ?>
    <!-- STATE:MARK -->
    <!-- Selected Session -->
    <section class="session-info">
      <span class="tag"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>Selected QR session</span>
      <h3><?= htmlspecialchars($currentSession['class_name']) ?></h3>
      <div class="subj"><?= htmlspecialchars($currentSession['subject_name']) ?></div>
      <div class="meta">
        <div><small>Session</small><b><?= htmlspecialchars($currentSession['session_name'] ?: 'QR Session') ?></b></div>
        <div><small>Total marked</small><b><?= (int)$currentSession['total_marked'] ?></b></div>
        <div><small>Session ID</small><b><?= (int)$currentSession['id'] ?></b></div>
      </div>
      <div class="session-status"><?= htmlspecialchars(ucfirst($currentSession['status'])) ?> • Session ID: <?= (int)$currentSession['id'] ?></div>
    </section>

    <!-- Mark Attendance -->
    <section class="card">
      <h2>Select students (<?= count($enrolledStudents) ?> enrolled)</h2>
      <p class="student-count"><?= count($enrolledStudents) ?> Students in this class</p>

      <div class="toolbar">
        <div class="search">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
          <input type="search" id="student-search" placeholder="Search by name or number" aria-label="Search students">
        </div>
        <div class="select-all-box">
          <input type="checkbox" id="select-all-checkbox" onchange="toggleSelectAll(this)">
          <label for="select-all-checkbox">Select All / Deselect All</label>
        </div>
      </div>

      <form method="post" id="attendance-form">
        <input type="hidden" name="action" value="mark_attendance">
        <input type="hidden" name="session_id" value="<?= (int)$currentSessionId ?>">

        <?php if (empty($enrolledStudents)): ?>
          <div class="empty-state">
            <p>No students enrolled in this class yet.</p>
            <p><a href="/teacher/manage_students.php">Add students &rarr;</a></p>
          </div>
        <?php else: ?>
          <div class="student-list" id="student-list">
            <?php foreach ($enrolledStudents as $student): ?>
              <?php $isMarked = in_array($student['id'], $sessionAttendees); ?>
              <label class="student-item <?= $isMarked ? 'marked' : '' ?>" data-search="<?= htmlspecialchars(strtolower($student['student_no'] . ' ' . $student['full_name'])) ?>">
                <input
                    type="checkbox"
                    name="student_ids[]"
                    value="<?= (int)$student['id'] ?>"
                    class="student-checkbox"
                    <?= $isMarked ? 'checked disabled' : '' ?>>
                <span class="av" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($student['full_name'], 0, 1))) ?></span>
                <span class="student-info">
                  <strong><?= htmlspecialchars($student['full_name']) ?></strong>
                  <small><?= htmlspecialchars($student['student_no']) ?></small>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
          <div class="no-match" id="no-match">No students match your search.</div>

          <div class="bar">
            <div class="summary">
              <strong id="marked-count">0</strong>
              <p>out of <?= count($enrolledStudents) ?> students selected</p>
            </div>
            <button type="submit" class="btn btn-primary">&#10003; Mark Selected</button>
          </div>
        <?php endif; ?>
      </form>

      <form method="post" class="end-form">
        <input type="hidden" name="action" value="end_session">
        <button type="submit" class="btn btn-danger">Choose Another Session</button>
      </form>
    </section>
  <?php endif; ?>

</main>

<script>
    function toggleSelectAll(checkbox) {
        const checkboxes = document.querySelectorAll('.student-checkbox:not(:disabled)');
        checkboxes.forEach(cb => cb.checked = checkbox.checked);
        updateMarkedCount();
    }

    function updateMarkedCount() {
        const checked = document.querySelectorAll('.student-checkbox:checked:not(:disabled)').length;
        const counter = document.getElementById('marked-count');
        if (counter) counter.textContent = checked;
    }

    document.querySelectorAll('.student-checkbox').forEach(cb => {
        cb.addEventListener('change', updateMarkedCount);
    });

    updateMarkedCount();

    // Search filter (display only; does not change what gets submitted)
    (function () {
        const input = document.getElementById('student-search');
        if (!input) return;
        const items = document.querySelectorAll('.student-item');
        const none = document.getElementById('no-match');
        input.addEventListener('input', () => {
            const q = input.value.trim().toLowerCase();
            let shown = 0;
            items.forEach(el => {
                const hit = !q || el.dataset.search.includes(q);
                el.style.display = hit ? '' : 'none';
                if (hit) shown++;
            });
            none.style.display = shown === 0 ? 'block' : 'none';
        });
    })();
</script>
</body>
</html>