<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/validator.php';
require_once __DIR__ . '/../lib/logger.php';

start_session();

// Already logged in? Go straight to the dashboard
if (isset($_SESSION['student_id'])) {
    header('Location: /student/dashboard.php');
    exit;
}

$error = '';
$studentNoValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $studentNo = trim($_POST['student_no'] ?? '');
    $password = $_POST['password'] ?? '';
    $studentNoValue = htmlspecialchars($studentNo);

    Validator::reset();
    Validator::validate('Student Number', $studentNo, 'required', 'minlength:3', 'maxlength:50');
    Validator::validate('Password', $password, 'required', 'minlength:6');

    if (Validator::hasErrors()) {
        $errors = Validator::getErrors();
        $error = reset($errors)[0] ?? 'Validation failed';
    } else {
        try {
            $stmt = db()->prepare("SELECT id, full_name, password_hash FROM student WHERE student_no = ? AND is_active = TRUE LIMIT 1");
            $stmt->execute([$studentNo]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($row && password_verify($password, $row['password_hash'])) {
                $_SESSION['student_id'] = (int)$row['id'];
                $_SESSION['student_name'] = htmlspecialchars($row['full_name']);
                Logger::getInstance()->activity('student', $row['id'], 'login', 'Student login successful');
                header('Location: /student/dashboard.php');
                exit;
            }

            $error = 'Invalid student number or password.';
            Logger::getInstance()->activity('student', null, 'login_failed', "Failed login attempt for: $studentNo");
        } catch (Exception $e) {
            $error = 'An error occurred. Please try again.';
            Logger::getInstance()->error('Student login error: ' . $e->getMessage());
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Student Login - Attendance System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700;800&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
<style>
:root{
  --ink:#122033; --muted:#55627a; --paper:#f4f6fa; --line:#dde3ee;
  --accent:#0b8f63; --accent-dark:#087450; --accent-soft:#def5ec; --scan:#18c58f; --danger:#b3261e;
  --head:"Bricolage Grotesque","Segoe UI",system-ui,sans-serif;
  --body:"DM Sans","Segoe UI",system-ui,sans-serif;
}
*{box-sizing:border-box;margin:0}
body{min-height:100vh;font-family:var(--body);color:var(--ink);background:var(--paper);-webkit-font-smoothing:antialiased}
:focus-visible{outline:3px solid var(--accent);outline-offset:3px;border-radius:6px}

.shell{display:grid;grid-template-columns:1fr 1fr;min-height:100vh}

/* brand panel */
.side{background:var(--accent);color:#fff;padding:2.5rem;display:flex;flex-direction:column;justify-content:space-between;position:relative;overflow:hidden}
.side::after{content:"";position:absolute;width:520px;height:520px;border-radius:50%;right:-220px;bottom:-220px;background:rgba(255,255,255,.08)}
.brand{display:inline-flex;align-items:center;gap:.65rem;font:700 1.15rem var(--head);color:#fff;text-decoration:none;position:relative;z-index:1}
.brand-mark{width:34px;height:34px;border-radius:9px;background:#fff;display:grid;place-items:center}
.brand-mark svg{width:20px;height:20px}
.side-body{position:relative;z-index:1;max-width:420px}
.side h2{font:800 clamp(1.9rem,3.2vw,2.8rem)/1.08 var(--head);letter-spacing:-.02em}
.side p{margin-top:1rem;font-size:1.05rem;color:#d6f5e8}
.qr{margin-top:2rem;width:150px;aspect-ratio:1;background:#fff;border-radius:18px;padding:14px;position:relative}
.qr svg{width:100%;height:100%;display:block}
.scan{position:absolute;left:8px;right:8px;top:14px;height:3px;border-radius:3px;background:var(--scan);box-shadow:0 0 14px 3px rgba(24,197,143,.6);animation:scan 3s ease-in-out infinite}
@keyframes scan{0%,100%{top:14px}50%{top:calc(100% - 17px)}}
.side small{position:relative;z-index:1;color:#c4efdc}

/* form panel */
.main{display:grid;place-items:center;padding:2rem 1.25rem}
.box{width:min(420px,100%)}
.pill{display:inline-block;background:var(--accent-soft);color:var(--accent);font-weight:700;font-size:.85rem;padding:.3rem .8rem;border-radius:999px}
.box h1{font:800 2rem/1.15 var(--head);letter-spacing:-.02em;margin-top:1rem}
.sub{color:var(--muted);margin-top:.4rem}
form{margin-top:1.75rem;display:grid;gap:1.1rem}
label{display:block;font-weight:700;font-size:.95rem;margin-bottom:.4rem}
.field{position:relative}
.field svg.lead{position:absolute;left:14px;top:50%;transform:translateY(-50%);width:20px;height:20px;stroke:var(--muted);fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round;pointer-events:none}
input{width:100%;min-height:50px;padding:.75rem 1rem .75rem 2.9rem;font:500 1rem var(--body);color:var(--ink);background:#fff;border:2px solid var(--line);border-radius:12px;transition:border-color .15s,box-shadow .15s}
input:hover{border-color:#b9c3d8}
input:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 4px rgba(11,143,99,.15)}
.toggle{position:absolute;right:6px;top:50%;transform:translateY(-50%);background:none;border:0;color:var(--muted);font:700 .85rem var(--body);padding:.5rem .7rem;border-radius:8px;cursor:pointer}
.toggle:hover{color:var(--ink);background:var(--paper)}
#password{padding-right:4.6rem}
.btn{min-height:52px;border:0;border-radius:12px;background:var(--accent);color:#fff;font:700 1.05rem var(--body);cursor:pointer;transition:transform .15s,box-shadow .15s,background .15s}
.btn:hover{background:var(--accent-dark);transform:translateY(-2px);box-shadow:0 10px 22px rgba(11,143,99,.3)}
.btn:active{transform:none}
.alert{background:#fdecea;color:var(--danger);border:1px solid #f4b8b3;border-radius:12px;padding:.75rem 1rem;font-weight:500;margin-top:1.25rem}
.back{display:inline-flex;align-items:center;gap:.4rem;margin-top:1.75rem;padding-top:1.25rem;border-top:1px solid var(--line);width:100%;justify-content:center;color:var(--muted);text-decoration:none;font-weight:500}
.back:hover{color:var(--accent)}

@media (max-width:860px){
  .shell{grid-template-columns:1fr}
  .side{padding:1.5rem;min-height:0;gap:1rem}
  .side-body,.side small,.qr{display:none}
  .side::after{display:none}
  .main{padding-top:2rem;align-items:start}
}
@media (prefers-reduced-motion:reduce){.scan{animation:none;top:50%}.btn{transition:none}}
</style>
</head>
<body>
<div class="shell">

  <aside class="side">
    <a class="brand" href="/">
      <span class="brand-mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="#0b8f63" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><path d="M8 12h8"/></svg>
      </span>
      QR Attendance
    </a>
    <div class="side-body">
      <h2>Scan. Verify. You are in.</h2>
      <p>Scan your class QR code, confirm with a photo and track your attendance history.</p>
      <div class="qr" aria-hidden="true"><div id="qr"></div><div class="scan"></div></div>
    </div>
    <small>Student portal</small>
  </aside>

  <main class="main">
    <div class="box">
      <span class="pill">Student Portal</span>
      <h1>Welcome back</h1>
      <p class="sub">Sign in to check in to class and view your attendance.</p>

      <?php if ($error): ?>
        <div class="alert" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <form method="post" action="">
        <div>
          <label for="student_no">Student Number</label>
          <div class="field">
            <svg class="lead" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
            <input id="student_no" name="student_no" type="text" autocomplete="username" placeholder="e.g., STD001" autofocus required
                   value="<?= $studentNoValue ?>">
          </div>
        </div>
        <div>
          <label for="password">Password</label>
          <div class="field">
            <svg class="lead" viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            <button class="toggle" type="button" id="toggle" aria-label="Show password" aria-pressed="false">Show</button>
          </div>
        </div>
        <button class="btn" type="submit">Sign in</button>
      </form>

      <a class="back" href="/">&larr; Back to Home</a>
    </div>
  </main>

</div>

<script>
// Show / hide password
(function(){
  var t=document.getElementById("toggle"), p=document.getElementById("password");
  t.addEventListener("click",function(){
    var show=p.type==="password";
    p.type=show?"text":"password";
    t.textContent=show?"Hide":"Show";
    t.setAttribute("aria-pressed",show);
    t.setAttribute("aria-label",show?"Hide password":"Show password");
  });
})();

// Decorative QR graphic (not scannable)
(function(){
  var N=21,cells="",seed=11;
  function rnd(){seed=(seed*16807)%2147483647;return seed/2147483647}
  function fin(x,y){return (x<8&&y<8)||(x>=N-8&&y<8)||(x<8&&y>=N-8)}
  for(var y=0;y<N;y++)for(var x=0;x<N;x++){
    if(fin(x,y))continue;
    if(rnd()>0.52)cells+='<rect x="'+x+'" y="'+y+'" width="1.02" height="1.02" rx=".2"/>';
  }
  function f(ox,oy){return '<rect x="'+ox+'" y="'+oy+'" width="7" height="7" rx="1.4"/><rect x="'+(ox+1)+'" y="'+(oy+1)+'" width="5" height="5" rx=".9" fill="#fff"/><rect x="'+(ox+2)+'" y="'+(oy+2)+'" width="3" height="3" rx=".6" fill="#0b8f63"/>'}
  document.getElementById("qr").innerHTML='<svg viewBox="0 0 '+N+' '+N+'" fill="#122033" aria-hidden="true">'+cells+f(0,0)+f(N-7,0)+f(0,N-7)+'</svg>';
})();
</script>
</body>
</html>