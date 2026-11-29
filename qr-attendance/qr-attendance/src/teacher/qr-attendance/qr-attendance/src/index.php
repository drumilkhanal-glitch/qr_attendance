<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/auth.php';

start_session();

// Send already-logged-in users straight to their home page
if (isset($_SESSION['teacher_id'])) {
    header('Location: /teacher/dashboard.php');
    exit;
}
if (isset($_SESSION['student_id'])) {
    header('Location: /student/dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Home - QR Attendance System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700;800&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
<style>
:root{
  --ink:#122033; --muted:#55627a; --paper:#f4f6fa; --card:#ffffff; --line:#dde3ee;
  --teacher:#3347d6; --teacher-soft:#e8ebff;
  --student:#0b8f63; --student-soft:#def5ec;
  --scan:#18c58f;
  --radius:18px;
  --head:"Bricolage Grotesque","Segoe UI",system-ui,sans-serif;
  --body:"DM Sans","Segoe UI",system-ui,sans-serif;
}
*{box-sizing:border-box;margin:0}
html{scroll-behavior:smooth}
body{font-family:var(--body);color:var(--ink);background:var(--paper);line-height:1.6;-webkit-font-smoothing:antialiased}
a{color:inherit}
:focus-visible{outline:3px solid var(--teacher);outline-offset:3px;border-radius:6px}
.wrap{width:min(1120px,100% - 2.5rem);margin-inline:auto}

/* top bar */
.top{padding:1.25rem 0}
.brand{display:inline-flex;align-items:center;gap:.65rem;font-family:var(--head);font-weight:700;font-size:1.15rem;text-decoration:none}
.brand-mark{width:34px;height:34px;border-radius:9px;background:var(--ink);display:grid;place-items:center}
.brand-mark svg{width:20px;height:20px}

/* hero */
.hero{display:grid;grid-template-columns:1.15fr .85fr;gap:3rem;align-items:center;padding:2.5rem 0 3.5rem}
h1{font-family:var(--head);font-weight:800;font-size:clamp(2.3rem,5.4vw,4rem);line-height:1.04;letter-spacing:-.025em;max-width:13ch}
.lead{margin-top:1.25rem;font-size:1.15rem;color:var(--muted);max-width:46ch}
.hero-cta{margin-top:1.75rem;display:flex;flex-wrap:wrap;gap:.75rem}

.btn{display:inline-flex;align-items:center;justify-content:center;gap:.5rem;min-height:48px;padding:.75rem 1.4rem;border-radius:12px;font:700 1rem var(--body);text-decoration:none;border:2px solid transparent;transition:transform .15s,box-shadow .15s,background .15s}
.btn:hover{transform:translateY(-2px)}
.btn-teacher{background:var(--teacher);color:#fff}
.btn-teacher:hover{box-shadow:0 8px 20px rgba(51,71,214,.3)}
.btn-student{background:var(--student);color:#fff}
.btn-student:hover{box-shadow:0 8px 20px rgba(11,143,99,.3)}
.btn-ghost{background:transparent;color:var(--ink);border-color:var(--line);background:#fff}
.btn-ghost:hover{border-color:var(--ink)}

/* QR motif: the one memorable element */
.qr-stage{justify-self:center;position:relative;width:min(100%,340px);aspect-ratio:1;background:#fff;border-radius:28px;padding:22px;box-shadow:0 24px 60px rgba(18,32,51,.14);border:1px solid var(--line)}
.qr-stage svg{width:100%;height:100%;display:block}
.scanline{position:absolute;left:12px;right:12px;height:3px;border-radius:3px;background:var(--scan);box-shadow:0 0 18px 4px rgba(24,197,143,.55);top:22px;animation:scan 3.2s ease-in-out infinite}
@keyframes scan{0%,100%{top:22px}50%{top:calc(100% - 25px)}}
.qr-chip{position:absolute;left:50%;bottom:-18px;transform:translateX(-50%);background:var(--ink);color:#fff;font-size:.9rem;font-weight:500;padding:.5rem 1rem;border-radius:999px;white-space:nowrap;display:flex;align-items:center;gap:.5rem}
.dot{width:9px;height:9px;border-radius:50%;background:var(--scan)}

/* portals */
.section-title{font-family:var(--head);font-size:1.6rem;font-weight:700;margin-bottom:1.25rem}
.portals{display:grid;grid-template-columns:repeat(2,1fr);gap:1.5rem}
.portal{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:2rem;display:flex;flex-direction:column;position:relative;overflow:hidden}
.portal::before{content:"";position:absolute;inset:0 0 auto 0;height:6px;background:var(--accent)}
.portal.t{--accent:var(--teacher);--soft:var(--teacher-soft)}
.portal.s{--accent:var(--student);--soft:var(--student-soft)}
.icon{width:52px;height:52px;border-radius:14px;background:var(--soft);display:grid;place-items:center;margin-bottom:1.1rem}
.icon svg{width:28px;height:28px;stroke:var(--accent);fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.portal h3{font-family:var(--head);font-size:1.6rem;line-height:1.2}
.portal p{color:var(--muted);margin-top:.5rem}
.feats{list-style:none;padding:0;margin:1.4rem 0 1.8rem;display:grid;gap:.7rem}
.feats li{display:flex;gap:.7rem;align-items:center;font-weight:500}
.feats svg{flex:none;width:20px;height:20px;padding:3px;border-radius:50%;background:var(--soft);stroke:var(--accent);fill:none;stroke-width:3.2;stroke-linecap:round;stroke-linejoin:round}
.portal .btn{margin-top:auto;width:100%}

/* credentials */
.demo{margin:3rem 0 4rem;background:var(--ink);color:#fff;border-radius:var(--radius);padding:2rem}
.demo-head{display:flex;flex-wrap:wrap;justify-content:space-between;gap:.5rem 1.5rem;align-items:baseline;margin-bottom:1.5rem}
.demo h2{font-family:var(--head);font-size:1.5rem}
.demo-note{color:#a9b6cc;font-size:.95rem}
.creds{display:grid;grid-template-columns:repeat(2,1fr);gap:1.25rem}
.cred{background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.12);border-radius:14px;padding:1.25rem}
.cred h4{font-family:var(--head);font-size:1.05rem;margin-bottom:.8rem}
.row{display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:.55rem 0;border-top:1px solid rgba(255,255,255,.1)}
.row:first-of-type{border-top:0}
.row span{color:#a9b6cc;font-size:.9rem}
.row code{font:500 1rem ui-monospace,"Cascadia Code",Consolas,monospace;color:#fff;margin-left:auto}
.copy{flex:none;min-width:64px;background:rgba(255,255,255,.12);color:#fff;border:0;border-radius:8px;padding:.35rem .7rem;font:500 .85rem var(--body);cursor:pointer}
.copy:hover{background:rgba(255,255,255,.22)}
.copy.done{background:var(--scan);color:#06281c}
.demo-foot{margin-top:1.25rem;color:#a9b6cc;font-size:.92rem}

footer{padding:0 0 2.5rem;color:var(--muted);font-size:.9rem;text-align:center}

/* responsive */
@media (max-width:900px){
  .hero{grid-template-columns:1fr;gap:3rem;padding-top:1rem}
  .qr-stage{order:-1;width:min(100%,260px)}
  h1{max-width:none}
}
@media (max-width:700px){
  .portals,.creds{grid-template-columns:1fr}
  .portal,.demo{padding:1.4rem}
  .hero-cta .btn{width:100%}
  .row code{font-size:.95rem}
}
@media (prefers-reduced-motion:reduce){
  .scanline{animation:none;top:50%}
  .btn{transition:none}
  html{scroll-behavior:auto}
}
</style>
</head>
<body>

<header class="top">
  <div class="wrap">
    <a class="brand" href="/">
      <span class="brand-mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><path d="M8 12h8"/></svg>
      </span>
      QR Attendance
    </a>
  </div>
</header>

<main class="wrap">

  <section class="hero" aria-labelledby="title">
    <div>
      <h1 id="title">Take attendance with one scan.</h1>
      <p class="lead">Teachers start a QR session in seconds. Students scan, verify with a photo, and are marked present. Reports build themselves.</p>
      <div class="hero-cta">
        <a class="btn btn-teacher" href="/teacher/login.php">Teacher login</a>
        <a class="btn btn-student" href="/student/login.php">Student login</a>
        <a class="btn btn-ghost" href="#demo">See demo accounts</a>
      </div>
    </div>
    <div class="qr-stage" aria-hidden="true">
      <div id="qr"></div>
      <div class="scanline"></div>
      <div class="qr-chip"><span class="dot"></span>Session live</div>
    </div>
  </section>

  <section aria-labelledby="portals-title">
    <h2 class="section-title" id="portals-title">Choose your portal</h2>
    <div class="portals">

      <article class="portal t">
        <div class="icon" aria-hidden="true">
          <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/></svg>
        </div>
        <h3>Teacher portal</h3>
        <p>Run your class sessions and keep every record in one place.</p>
        <ul class="feats">
          <li><svg viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg>Generate QR sessions</li>
          <li><svg viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg>Mark attendance manually</li>
          <li><svg viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg>View detailed reports</li>
          <li><svg viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg>Manage students and enrollments</li>
        </ul>
        <a class="btn btn-teacher" href="/teacher/login.php">Go to Teacher Portal</a>
      </article>

      <article class="portal s">
        <div class="icon" aria-hidden="true">
          <svg viewBox="0 0 24 24"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><circle cx="12" cy="12" r="3"/></svg>
        </div>
        <h3>Student portal</h3>
        <p>Check in to class fast and see how you are doing over time.</p>
        <ul class="feats">
          <li><svg viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg>Scan QR codes</li>
          <li><svg viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg>Verify with a photo</li>
          <li><svg viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg>View attendance history</li>
          <li><svg viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg>Track your performance</li>
        </ul>
        <a class="btn btn-student" href="/student/login.php">Go to Student Portal</a>
      </article>

    </div>
  </section>

  <section class="demo" id="demo" aria-labelledby="demo-title">
    <div class="demo-head">
      <h2 id="demo-title">Demo credentials</h2>
      <span class="demo-note">For testing only. Remove this section before going live.</span>
    </div>
    <div class="creds">
      <div class="cred">
        <h4>Teacher account</h4>
        <div class="row"><span>Username</span><code>teacher1</code><button class="copy" type="button" data-copy="teacher1">Copy</button></div>
        <div class="row"><span>Password</span><code>Teacher@123</code><button class="copy" type="button" data-copy="Teacher@123">Copy</button></div>
      </div>
      <div class="cred">
        <h4>Student account</h4>
        <div class="row"><span>Student ID</span><code>STD001</code><button class="copy" type="button" data-copy="STD001">Copy</button></div>
        <div class="row"><span>Password</span><code>Student#2024</code><button class="copy" type="button" data-copy="Student#2024">Copy</button></div>
      </div>
    </div>
    <p class="demo-foot">More student accounts: STD002 through STD028, same password.</p>
  </section>

</main>

<footer><div class="wrap">QR Attendance System</div></footer>

<script>
// Decorative QR graphic (not scannable): 3 finder squares + seeded random modules
(function(){
  var N=21, s=7, cells="", seed=7;
  function rnd(){seed=(seed*16807)%2147483647;return seed/2147483647}
  function inFinder(x,y){
    return (x<8&&y<8)||(x>=N-8&&y<8)||(x<8&&y>=N-8);
  }
  for(var y=0;y<N;y++){
    for(var x=0;x<N;x++){
      if(inFinder(x,y)) continue;
      if(rnd()>0.52) cells+='<rect x="'+x+'" y="'+y+'" width="1.02" height="1.02" rx=".2"/>';
    }
  }
  function finder(ox,oy){
    return '<rect x="'+ox+'" y="'+oy+'" width="7" height="7" rx="1.4"/>'+
           '<rect x="'+(ox+1)+'" y="'+(oy+1)+'" width="5" height="5" rx=".9" fill="#fff"/>'+
           '<rect x="'+(ox+2)+'" y="'+(oy+2)+'" width="3" height="3" rx=".6" fill="#3347d6"/>';
  }
  document.getElementById("qr").innerHTML=
    '<svg viewBox="0 0 '+N+' '+N+'" fill="#122033" role="img" aria-label="">'+
    cells+finder(0,0)+finder(N-7,0)+finder(0,N-7)+'</svg>';
})();

// Copy buttons
document.querySelectorAll(".copy").forEach(function(btn){
  btn.addEventListener("click",function(){
    var text=btn.getAttribute("data-copy");
    var done=function(){
      btn.textContent="Copied";btn.classList.add("done");
      setTimeout(function(){btn.textContent="Copy";btn.classList.remove("done")},1400);
    };
    if(navigator.clipboard){navigator.clipboard.writeText(text).then(done)}
    else{var t=document.createElement("textarea");t.value=text;document.body.appendChild(t);t.select();document.execCommand("copy");t.remove();done()}
  });
});
</script>
</body>
</html>