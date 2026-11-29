<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_student();
require_once __DIR__ . '/../lib/db.php';

$studentId = (int)$_SESSION['student_id'];
$pdo = db();
$error = '';
$success = '';
$scannedData = '';

// Get student info
$stmt = $pdo->prepare("SELECT student_no, full_name FROM student WHERE id = ?");
$stmt->execute([$studentId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = trim($_POST['token'] ?? '');
    if (strpos($token, 'SESSION_TOKEN:') === 0) {
        $token = substr($token, strlen('SESSION_TOKEN:'));
    }

    if (empty($token)) {
        $error = 'Please enter or scan a QR code token.';
    } else {
        try {
            // Find the session by token
            $stmt = $pdo->prepare("
                SELECT s.id, s.teacher_id, s.starts_at, s.expires_at, s.status, cs.class_name, cs.subject_name
                FROM attendance_session s
                JOIN class_subject cs ON cs.id = s.class_subject_id
                WHERE s.token = ? AND s.status = 'active' AND s.expires_at > NOW()
                LIMIT 1
            ");
            $stmt->execute([$token]);
            $session = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$session) {
                $error = 'Invalid or expired QR code. Please try again.';
            } else {
                // Check if already marked
                $stmt = $pdo->prepare("
                    SELECT id FROM attendance 
                    WHERE session_id = ? AND student_id = ?
                    LIMIT 1
                ");
                $stmt->execute([$session['id'], $studentId]);
                $existing = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($existing) {
                    $error = 'You have already marked attendance for this session.';
                } else {
                    // Record attendance
                    $stmt = $pdo->prepare("
                        INSERT INTO attendance (session_id, student_id, marked_at, marked_by)
                        VALUES (?, ?, NOW(), 'qr_scan')
                    ");
                    $stmt->execute([$session['id'], $studentId]);

                    $success = "Attendance marked successfully for {$session['class_name']} - {$session['subject_name']}!";
                    $scannedData = $token;
                }
            }
        } catch (Exception $e) {
            $error = 'An error occurred: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Scan QR Code - Attendance</title>
<script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700;800&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
<style>
:root{
  --ink:#122033; --muted:#55627a; --paper:#f4f6fa; --card:#fff; --line:#dde3ee;
  --accent:#0b8f63; --accent-dark:#087450; --accent-soft:#def5ec; --scan:#18c58f;
  --danger:#b3261e; --danger-soft:#fde4e2; --warn-soft:#fff1d6; --warn:#8a5200;
  --head:"Bricolage Grotesque","Segoe UI",system-ui,sans-serif;
  --body:"DM Sans","Segoe UI",system-ui,sans-serif;
  --radius:18px;
}
*{box-sizing:border-box;margin:0}
body{font-family:var(--body);color:var(--ink);background:var(--paper);line-height:1.6;-webkit-font-smoothing:antialiased;min-height:100vh}
a{color:inherit}
:focus-visible{outline:3px solid var(--accent);outline-offset:3px;border-radius:6px}

/* nav */
.nav{background:#fff;border-bottom:1px solid var(--line);position:sticky;top:0;z-index:10}
.nav .in{width:min(1120px,100% - 2.5rem);margin-inline:auto;display:flex;align-items:center;justify-content:space-between;min-height:68px;gap:1rem}
.brand{display:inline-flex;align-items:center;gap:.65rem;font:700 1.15rem var(--head);text-decoration:none}
.brand-mark{width:34px;height:34px;border-radius:9px;background:var(--accent);display:grid;place-items:center}
.links{display:flex;gap:.5rem}
.nl{display:inline-flex;align-items:center;min-height:40px;padding:.4rem 1rem;border-radius:10px;font:700 .92rem var(--body);text-decoration:none;color:var(--muted);transition:.15s}
.nl:hover{color:var(--accent);background:var(--accent-soft)}
.nl.out{border:2px solid var(--line);color:var(--ink)}
.nl.out:hover{border-color:var(--danger);color:var(--danger);background:#fff}

.container{width:min(560px,100% - 2rem);margin:2rem auto 3rem}
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:2rem}
.card-header{text-align:center;margin-bottom:1.5rem}
.card-title{font:800 clamp(1.7rem,5vw,2.1rem)/1.1 var(--head);letter-spacing:-.02em}
.card-subtitle{color:var(--muted);margin-top:.4rem}

/* student chip */
.student-info{display:flex;align-items:center;gap:.9rem;padding:.9rem 1rem;border-radius:14px;background:var(--paper);margin-bottom:1.25rem}
.av{flex:none;width:44px;height:44px;border-radius:50%;background:var(--accent-soft);color:var(--accent-dark);display:grid;place-items:center;font:700 1rem var(--head)}
.student-info p{line-height:1.3;font-weight:700}
.student-info small{color:var(--muted);font-weight:500;font-size:.9rem}

/* alerts */
.alert{display:flex;gap:.7rem;align-items:flex-start;padding:.9rem 1rem;border-radius:14px;margin-bottom:1.25rem;font-weight:500}
.alert svg{flex:none;width:22px;height:22px;margin-top:1px;stroke:currentColor;fill:none;stroke-width:2.3;stroke-linecap:round;stroke-linejoin:round}
.alert-error{background:var(--danger-soft);color:#7f1d1d}
.alert-success{background:var(--accent-soft);color:var(--accent-dark)}

/* tabs */
.tabs{display:grid;grid-template-columns:1fr 1fr;gap:.3rem;padding:.3rem;background:var(--paper);border-radius:14px;margin-bottom:1.25rem}
.tab-btn{min-height:46px;border:0;border-radius:11px;background:transparent;color:var(--muted);font:700 .95rem var(--body);cursor:pointer;transition:.15s;display:flex;align-items:center;justify-content:center;gap:.5rem}
.tab-btn svg{width:18px;height:18px;stroke:currentColor;fill:none;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round}
.tab-btn:hover{color:var(--ink)}
.tab-btn.active{background:#fff;color:var(--accent-dark);box-shadow:0 2px 8px rgba(18,32,51,.1)}
.tab-content{display:none}
.tab-content.active{display:block}

/* camera */
.camera-info{display:flex;gap:.6rem;align-items:center;background:var(--warn-soft);color:var(--warn);padding:.75rem 1rem;border-radius:12px;margin-bottom:1rem;font-size:.93rem;font-weight:500}
.camera-info svg{flex:none;width:20px;height:20px;stroke:currentColor;fill:none;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round}
.camera-container{position:relative;background:#16263b;border-radius:18px;overflow:hidden;margin-bottom:1rem;aspect-ratio:1}
.cam-off{position:absolute;inset:0;display:grid;place-content:center;justify-items:center;gap:.6rem;color:#9fb0c8;text-align:center;padding:1rem}
.cam-off svg{width:46px;height:46px;stroke:currentColor;fill:none;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
#video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;background:transparent}
#canvas{display:none}
.frame{position:absolute;inset:14%;pointer-events:none}
.frame span{position:absolute;width:36px;height:36px;border:5px solid var(--scan)}
.frame .a{top:0;left:0;border-right:0;border-bottom:0;border-top-left-radius:14px}
.frame .b{top:0;right:0;border-left:0;border-bottom:0;border-top-right-radius:14px}
.frame .c{bottom:0;left:0;border-right:0;border-top:0;border-bottom-left-radius:14px}
.frame .d{bottom:0;right:0;border-left:0;border-top:0;border-bottom-right-radius:14px}
.cam-btns{display:grid;grid-template-columns:1fr 1fr;gap:.75rem}

/* form */
.form-group{margin-bottom:1.25rem}
.form-label{display:block;margin-bottom:.4rem;font-weight:700;font-size:.95rem}
.form-control{width:100%;min-height:52px;padding:.75rem 1rem;border:2px solid var(--line);border-radius:12px;font:500 1rem ui-monospace,Consolas,monospace;color:var(--ink);background:#fff;transition:border-color .15s,box-shadow .15s}
.form-control:hover{border-color:#b9c3d8}
.form-control:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 4px rgba(11,143,99,.15)}
::placeholder{color:#8a95aa;font-family:var(--body)}
.helper-text{font-size:.88rem;color:var(--muted);margin-top:.4rem}

/* buttons */
.btn{width:100%;min-height:52px;display:inline-flex;align-items:center;justify-content:center;gap:.5rem;padding:.6rem 1rem;border-radius:12px;border:2px solid transparent;font:700 1rem var(--body);text-decoration:none;cursor:pointer;transition:transform .15s,box-shadow .15s,background .15s}
.btn-primary{background:var(--accent);color:#fff}
.btn-primary:hover{background:var(--accent-dark);transform:translateY(-2px);box-shadow:0 10px 22px rgba(11,143,99,.3)}
.btn-secondary{background:#fff;border-color:var(--line);color:var(--ink)}
.btn-secondary:hover{border-color:var(--accent);color:var(--accent)}
.btn-danger{background:#fff;border-color:#f1b9b5;color:var(--danger)}
.btn-danger:hover{background:var(--danger-soft);border-color:var(--danger)}
.back{margin-top:1.5rem;padding-top:1.25rem;border-top:1px solid var(--line)}

@media (max-width:480px){.card{padding:1.25rem}.nl:not(.out){display:none}}
@media (prefers-reduced-motion:reduce){.btn,.tab-btn{transition:none}}
</style>
</head>
<body>
    <nav class="nav">
        <div class="in">
            <a class="brand" href="/student/dashboard.php">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" width="20" height="20"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><path d="M8 12h8"/></svg>
                </span>
                QR Attendance
            </a>
            <div class="links">
                <a class="nl" href="/student/dashboard.php">Dashboard</a>
                <a class="nl out" href="/logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="card">
            <div class="card-header">
                <h1 class="card-title">Mark attendance</h1>
                <p class="card-subtitle">Scan QR code or enter token manually</p>
            </div>

            <div class="student-info">
                <span class="av" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($student['full_name'], 0, 1))) ?></span>
                <div>
                    <p><?= htmlspecialchars($student['full_name']) ?></p>
                    <small>Student ID: <?= htmlspecialchars($student['student_no']) ?></small>
                </div>
            </div>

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

            <div class="tabs">
                <button type="button" class="tab-btn active" onclick="switchTab('camera')">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><circle cx="12" cy="12" r="3"/></svg>
                    Camera
                </button>
                <button type="button" class="tab-btn" onclick="switchTab('manual')">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="6" width="18" height="12" rx="2"/><path d="M7 10h.01M11 10h.01M15 10h.01M8 14h8"/></svg>
                    Manual Entry
                </button>
            </div>

            <!-- Camera Tab -->
            <div id="camera" class="tab-content active">
                <div class="camera-info">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
                    Point your camera at the QR code. It will scan automatically.
                </div>
                <div class="camera-container">
                    <div class="cam-off" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><path d="M23 7l-7 5 7 5V7z"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>
                        <span>Tap Start Camera to begin</span>
                    </div>
                    <video id="video" autoplay muted playsinline></video>
                    <canvas id="canvas"></canvas>
                    <div class="frame" aria-hidden="true"><span class="a"></span><span class="b"></span><span class="c"></span><span class="d"></span></div>
                </div>
                <div class="cam-btns">
                    <button type="button" class="btn btn-primary" onclick="startCamera()">Start Camera</button>
                    <button type="button" class="btn btn-danger" onclick="stopCamera()">Stop Camera</button>
                </div>
            </div>

            <!-- Manual Entry Tab -->
            <div id="manual" class="tab-content">
                <form method="POST">
                    <div class="form-group">
                        <label for="token" class="form-label">QR Token</label>
                        <input 
                            type="text" 
                            name="token" 
                            id="token" 
                            class="form-control" 
                            placeholder="Paste the token shown by your teacher"
                            maxlength="64">
                        <div class="helper-text">Paste the Manual Entry Token shown with your teacher's QR code.</div>
                    </div>
                    <button type="submit" class="btn btn-primary">Mark Attendance</button>
                </form>
            </div>

            <div class="back">
                <a href="/student/dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
            </div>
        </div>
    </div>

    <script>
        let stream = null;

        function switchTab(tabName) {
            // Hide all tabs
            document.querySelectorAll('.tab-content').forEach(el => el.classList.remove('active'));
            document.querySelectorAll('.tab-btn').forEach(el => el.classList.remove('active'));

            // Show selected tab
            document.getElementById(tabName).classList.add('active');
            event.currentTarget.classList.add('active');

            if (tabName === 'camera') {
                startCamera();
            } else {
                stopCamera();
            }
        }

        async function startCamera() {
            if (stream) return;

            if (typeof jsQR !== 'function') {
                alert('QR scanning could not start because its library failed to load. Check your internet connection and reload the page.');
                return;
            }

            const video = document.getElementById('video');
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                alert('Camera access requires a supported browser and a secure connection (HTTPS or localhost).');
                return;
            }

            let cameraStream = null;
            try {
                cameraStream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: 'environment' } },
                    audio: false
                });
                stream = cameraStream;
                video.srcObject = cameraStream;
                await video.play();
                if (stream !== cameraStream) return;
                scanQRCode();
            } catch (err) {
                if (cameraStream) {
                    cameraStream.getTracks().forEach(track => track.stop());
                }
                if (stream === cameraStream) {
                    stream = null;
                }
                video.srcObject = null;
                alert('Could not start camera preview: ' + err.message);
            }
        }

        function stopCamera() {
            if (stream) {
                stream.getTracks().forEach(track => track.stop());
                stream = null;
            }
            document.getElementById('video').srcObject = null;
        }

        function scanQRCode() {
            const video = document.getElementById('video');
            const canvas = document.getElementById('canvas');
            const ctx = canvas.getContext('2d');

            const scan = () => {
                if (!stream) return;

                if (!video.videoWidth || !video.videoHeight) {
                    requestAnimationFrame(scan);
                    return;
                }

                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                ctx.drawImage(video, 0, 0);

                const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
                const code = jsQR(imageData.data, canvas.width, canvas.height);

                if (code) {
                    // Send the QR data to the server
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.innerHTML = `<input type="hidden" name="token" value="${code.data}">`;
                    document.body.appendChild(form);
                    form.submit();
                }

                requestAnimationFrame(scan);
            };

            scan();
        }
    </script>
</body>
</html>