<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_teacher();
require_once __DIR__ . '/../lib/db.php';

$teacherId = (int)$_SESSION['teacher_id'];
$pdo = db();
$error = '';
$success = '';

// Show all active classes; classes without an earlier session must also be selectable.
$stmt = $pdo->query("
    SELECT id, class_name, subject_name
    FROM class_subject
    WHERE is_active = TRUE
    ORDER BY class_name, subject_name
");
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
$classSubjectIds = array_map('intval', array_column($classes, 'id'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $classSubjectId = (int)($_POST['class_subject_id'] ?? 0);
    $sessionName = trim($_POST['session_name'] ?? '');
    $durationMinutes = (int)($_POST['duration_minutes'] ?? 10);

    if ($classSubjectId <= 0) {
        $error = 'Please select a class.';
    } elseif (!in_array($classSubjectId, $classSubjectIds, true)) {
        $error = 'Please select a valid active class.';
    } elseif (empty($sessionName)) {
        $error = 'Please enter a session name.';
    } elseif ($durationMinutes < 1 || $durationMinutes > 480) {
        $error = 'Duration must be between 1 and 480 minutes.';
    } else {
        try {
            // Generate unique token and QR payload
            $token = bin2hex(random_bytes(32));
            $qrPayload = $token;

            $startsAt = new DateTime('now', new DateTimeZone('UTC'));
            $expiresAt = (clone $startsAt)->add(new DateInterval("PT{$durationMinutes}M"));

            $stmt = $pdo->prepare("
                INSERT INTO attendance_session (teacher_id, class_subject_id, token, qr_payload, session_name, starts_at, expires_at, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'active')
            ");

            $stmt->execute([
                $teacherId,
                $classSubjectId,
                $token,
                $qrPayload,
                $sessionName,
                $startsAt->format('Y-m-d H:i:s'),
                $expiresAt->format('Y-m-d H:i:s')
            ]);

            $sessionId = $pdo->lastInsertId();
            $success = "QR Session created! Redirecting to display...";
            
            // Redirect to QR display
            header("Location: /teacher/qr_display.php?session_id=$sessionId");
            exit;
        } catch (Exception $e) {
            $error = 'Failed to create session: ' . $e->getMessage();
        }
    }
}

// Keep what the teacher typed if the form is shown again after an error
$postedClassId = (int)($_POST['class_subject_id'] ?? 0);
$postedName = (string)($_POST['session_name'] ?? '');
$postedDuration = (int)($_POST['duration_minutes'] ?? 10);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Create QR Session - Attendance Management</title>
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
.nav-links{display:flex;align-items:center;gap:.5rem}
.nl{display:inline-flex;align-items:center;min-height:40px;padding:.4rem 1rem;border-radius:10px;font:700 .92rem var(--body);text-decoration:none;color:var(--muted);transition:.15s}
.nl:hover{color:var(--accent);background:var(--accent-soft)}
.nl.out{border:2px solid var(--line);color:var(--ink)}
.nl.out:hover{border-color:var(--danger);color:var(--danger);background:#fff}

/* layout */
.page{display:grid;grid-template-columns:1.1fr .9fr;gap:2rem;padding:2.5rem 0 3.5rem;align-items:start}
.crumb{display:inline-flex;align-items:center;gap:.4rem;color:var(--muted);text-decoration:none;font-weight:500;font-size:.95rem}
.crumb:hover{color:var(--accent)}
.form-card{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:2rem;margin-top:1rem}
.form-card h1{font:800 clamp(1.7rem,3.5vw,2.2rem)/1.1 var(--head);letter-spacing:-.02em}
.sub{color:var(--muted);margin-top:.4rem}

form{margin-top:1.75rem;display:grid;gap:1.4rem}
label,.lab{display:block;font-weight:700;font-size:.95rem;margin-bottom:.4rem}
.hint{color:var(--muted);font-size:.88rem;margin-top:.4rem}
select,input[type=text],input[type=number]{width:100%;min-height:52px;padding:.75rem 1rem;font:500 1rem var(--body);color:var(--ink);background:#fff;border:2px solid var(--line);border-radius:12px;transition:border-color .15s,box-shadow .15s}
select{appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='20' height='20' viewBox='0 0 24 24' fill='none' stroke='%2355627a' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center;padding-right:2.8rem}
select:hover,input:hover{border-color:#b9c3d8}
select:focus,input:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 4px rgba(51,71,214,.15)}
::placeholder{color:#8a95aa}

.alert{display:flex;gap:.7rem;align-items:flex-start;padding:.9rem 1.1rem;border-radius:14px;margin-top:1.25rem;font-weight:500;border:1px solid transparent}
.alert svg{flex:none;width:22px;height:22px;margin-top:1px;stroke:currentColor;fill:none;stroke-width:2.3;stroke-linecap:round;stroke-linejoin:round}
.alert-error{background:var(--danger-soft,#fde4e2);color:#a3231b;border-color:#f1b9b5}
.alert-success{background:#def5ec;color:#087450;border-color:#9fdcc2}
.chips{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.7rem}
.chip{min-height:40px;padding:.4rem 1rem;border-radius:999px;border:2px solid var(--line);background:#fff;font:700 .9rem var(--body);color:var(--ink);cursor:pointer;transition:.15s}
.chip:hover{border-color:var(--accent);color:var(--accent)}
.chip[aria-pressed=true]{background:var(--accent);border-color:var(--accent);color:#fff}

.actions{display:grid;gap:.75rem;margin-top:.4rem}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:.6rem;min-height:54px;border-radius:12px;font:700 1.05rem var(--body);text-decoration:none;border:2px solid transparent;cursor:pointer;transition:transform .15s,box-shadow .15s,background .15s}
.btn svg{width:22px;height:22px;stroke:currentColor;fill:none;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round}
.btn-primary{background:var(--accent);color:#fff}
.btn-primary:hover{background:var(--accent-dark);transform:translateY(-2px);box-shadow:0 10px 22px rgba(51,71,214,.3)}
.btn-ghost{background:#fff;border-color:var(--line);color:var(--ink)}
.btn-ghost:hover{border-color:var(--ink)}

/* side */
.side{display:grid;gap:1.25rem;margin-top:2.6rem}
.preview{background:var(--accent);color:#fff;border-radius:var(--radius);padding:1.75rem;position:relative;overflow:hidden}
.preview::after{content:"";position:absolute;width:300px;height:300px;border-radius:50%;right:-110px;top:-130px;background:rgba(255,255,255,.09)}
.preview>*{position:relative;z-index:1}
.preview small{color:#dfe4ff;font-weight:500}
.preview .big{font:800 2.4rem/1.1 var(--head);margin-top:.3rem;font-variant-numeric:tabular-nums}
.preview p{color:#dfe4ff;margin-top:.5rem;font-size:.95rem}

/* live clock row */
.now-row{display:flex;justify-content:space-between;align-items:center;padding-bottom:.9rem;margin-bottom:.9rem;border-bottom:1px solid rgba(255,255,255,.22)}
.now-row span{color:#dfe4ff;font-weight:500}
.now-row strong{font:700 1.05rem var(--head);font-variant-numeric:tabular-nums}

.steps{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:1.5rem}
.steps h2{font:700 1.2rem var(--head);margin-bottom:1rem}
.steps ol{list-style:none;padding:0;display:grid;gap:1rem;counter-reset:s}
.steps li{display:flex;gap:.9rem;counter-increment:s}
.steps li::before{content:counter(s);flex:none;width:30px;height:30px;border-radius:50%;background:var(--accent-soft);color:var(--accent-dark);display:grid;place-items:center;font:700 .9rem var(--head)}
.steps strong{display:block}
.steps span{color:var(--muted);font-size:.93rem}

@media (max-width:900px){
  .page{grid-template-columns:1fr;gap:1.5rem}
  .side{margin-top:0;order:-1}
  .steps{display:none}
  .preview{padding:1.25rem}
  .preview .big{font-size:1.9rem}
}
@media (max-width:480px){.form-card{padding:1.35rem}.nl:not(.out){display:none}}
@media (prefers-reduced-motion:reduce){.btn,.chip{transition:none}}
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
    <div class="nav-links">
      <a class="nl" href="/teacher/dashboard.php">Dashboard</a>
      <a class="nl out" href="/logout.php">Logout</a>
    </div>
  </div>
</nav>

<main class="wrap page">

  <div>
    <a class="crumb" href="/teacher/dashboard.php">&larr; Back to dashboard</a>

    <section class="form-card" aria-labelledby="title">
      <h1 id="title">Create QR session</h1>
      <p class="sub">Generate a new QR code for students to scan.</p>

      <?php if ($error): ?>
        <div class="alert alert-error" role="alert">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>
          <span><?= htmlspecialchars($error) ?></span>
        </div>
      <?php endif; ?>

      <?php if ($success): ?>
        <div class="alert alert-success" role="status">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l3 3 5-6"/></svg>
          <span><?= htmlspecialchars($success) ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" id="f">
        <div>
          <label for="class_subject_id">Select Class</label>
          <select id="class_subject_id" name="class_subject_id" required>
            <option value="">-- Choose a class --</option>
            <?php foreach ($classes as $class): ?>
              <option value="<?= (int)$class['id'] ?>" <?= $postedClassId === (int)$class['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($class['class_name'] . ' - ' . $class['subject_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <p class="hint">Select the class for this attendance session.</p>
        </div>

        <div>
          <label for="session_name">Session Name</label>
          <input type="text" id="session_name" name="session_name" placeholder="e.g., Lecture - Topic 1" maxlength="255" required value="<?= htmlspecialchars($postedName) ?>">
          <p class="hint">Give this session a descriptive name.</p>
        </div>

        <div>
          <label for="duration_minutes">Duration (Minutes)</label>
          <input type="number" id="duration_minutes" name="duration_minutes" value="<?= $postedDuration > 0 ? $postedDuration : 10 ?>" min="1" max="480" required inputmode="numeric">
          <div class="chips" role="group" aria-label="Quick durations">
            <button type="button" class="chip" data-m="5">5 min</button>
            <button type="button" class="chip" data-m="10">10 min</button>
            <button type="button" class="chip" data-m="30">30 min</button>
            <button type="button" class="chip" data-m="60">1 hour</button>
          </div>
          <p class="hint">How long should this QR code remain valid? (1-480 minutes)</p>
        </div>

        <div class="actions">
          <button class="btn btn-primary" type="submit">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><path d="M8 12h8"/></svg>
            Generate &amp; display QR code
          </button>
          <a class="btn btn-ghost" href="/teacher/dashboard.php">Back to dashboard</a>
        </div>
      </form>
    </section>
  </div>

  <aside class="side">
    <div class="preview">
      <div class="now-row">
        <span>Current time</span>
        <strong id="now">--:--:--</strong>
      </div>
      <small>The QR code will be valid until</small>
      <div class="big" id="until">--:--</div>
      <p id="until-note">Students can scan it for 10 minutes after you generate it.</p>
    </div>
    <div class="steps">
      <h2>How it works</h2>
      <ol>
        <li><div><strong>Create the session</strong><span>Pick the class and how long the code stays valid.</span></div></li>
        <li><div><strong>Show the QR code</strong><span>Display it on the projector or share your screen.</span></div></li>
        <li><div><strong>Students scan</strong><span>Each scan is verified and marked present automatically.</span></div></li>
      </ol>
    </div>
  </aside>

</main>

<script>
(function(){
  var d=document.getElementById("duration_minutes"),
      until=document.getElementById("until"),
      note=document.getElementById("until-note"),
      now=document.getElementById("now"),
      chips=document.querySelectorAll(".chip");

  function fmt(date,withSeconds){
    var o={hour:"2-digit",minute:"2-digit"};
    if(withSeconds) o.second="2-digit";
    return date.toLocaleTimeString([],o);
  }

  function update(){
    var current=new Date();
    now.textContent=fmt(current,true);          // live clock, ticks every second

    var m=parseInt(d.value,10);
    chips.forEach(function(c){
      c.setAttribute("aria-pressed",String(parseInt(c.dataset.m,10)===m));
    });

    if(!m||m<1||m>480){
      until.textContent="--:--";
      note.textContent="Enter a duration between 1 and 480 minutes.";
      return;
    }
    until.textContent=fmt(new Date(current.getTime()+m*60000),false); // now + duration
    note.textContent="Students can scan it for "+m+" minute"+(m===1?"":"s")+" after you generate it.";
  }

  chips.forEach(function(c){
    c.addEventListener("click",function(){d.value=c.dataset.m;update();});
  });
  d.addEventListener("input",update);

  update();
  setInterval(update,1000);
})();
</script>
</body>
</html>