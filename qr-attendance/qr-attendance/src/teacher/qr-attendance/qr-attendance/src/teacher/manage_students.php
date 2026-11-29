<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_teacher();

$teacherId = (int)$_SESSION['teacher_id'];
$pdo = db();

$message = '';
$messageType = '';

// Handle add/remove student
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $classSubjectId = (int)($_POST['class_subject_id'] ?? 0);
    $studentId = (int)($_POST['student_id'] ?? 0);
    $studentIds = $_POST['student_ids'] ?? [];

    if ($action === 'add_student' && $classSubjectId > 0 && $studentId > 0) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO student_enrollment (student_id, class_subject_id)
                VALUES (?, ?)
            ");
            $stmt->execute([$studentId, $classSubjectId]);
            $message = 'Student added to class successfully';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Student already enrolled in this class';
            $messageType = 'error';
        }
    } elseif ($action === 'add_multiple' && $classSubjectId > 0 && !empty($studentIds)) {
        $addedCount = 0;
        $skippedCount = 0;
        
        foreach ($studentIds as $id) {
            $id = (int)$id;
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO student_enrollment (student_id, class_subject_id)
                    VALUES (?, ?)
                ");
                $stmt->execute([$id, $classSubjectId]);
                $addedCount++;
            } catch (Exception $e) {
                $skippedCount++;
            }
        }
        
        $message = $addedCount . ' student' . ($addedCount !== 1 ? 's' : '') . ' added successfully';
        if ($skippedCount > 0) {
            $message .= ' (' . $skippedCount . ' already enrolled)';
        }
        $messageType = 'success';
    } elseif ($action === 'remove_student' && $classSubjectId > 0 && $studentId > 0) {
        try {
            $stmt = $pdo->prepare("
                DELETE FROM student_enrollment 
                WHERE student_id = ? AND class_subject_id = ?
            ");
            $stmt->execute([$studentId, $classSubjectId]);
            $message = 'Student removed from class';
            $messageType = 'success';
        } catch (Exception $e) {
            $message = 'Error removing student';
            $messageType = 'error';
        }
    }
}

// Get all classes
$stmt = $pdo->query("SELECT id, class_name, subject_name FROM class_subject ORDER BY class_name, subject_name");
$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all students
$stmt = $pdo->query("SELECT id, student_no, full_name FROM student WHERE is_active = TRUE ORDER BY full_name");
$allStudents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected class details
$selectedClassId = (int)($_GET['class_id'] ?? ($classes[0]['id'] ?? 0));
$selectedClass = null;
$enrolledStudents = [];
$enrolledCount = 0;

if ($selectedClassId) {
    // Get class info
    $stmt = $pdo->prepare("SELECT * FROM class_subject WHERE id = ?");
    $stmt->execute([$selectedClassId]);
    $selectedClass = $stmt->fetch(PDO::FETCH_ASSOC);

    // Get enrolled students
    $stmt = $pdo->prepare("
        SELECT s.id, s.student_no, s.full_name, s.email, s.phone
        FROM student s
        JOIN student_enrollment se ON se.student_id = s.id
        WHERE se.class_subject_id = ?
        ORDER BY s.student_no
    ");
    $stmt->execute([$selectedClassId]);
    $enrolledStudents = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $enrolledCount = count($enrolledStudents);
}

// Get available students (not enrolled in this class)
$availableStudents = [];
$enrolledIds = array_column($enrolledStudents, 'id');
foreach ($allStudents as $student) {
    if (!in_array($student['id'], $enrolledIds)) {
        $availableStudents[] = $student;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Manage Student Enrollment</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700;800&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
<style>
:root{
  --ink:#122033; --muted:#55627a; --paper:#f4f6fa; --card:#fff; --line:#dde3ee;
  --accent:#3347d6; --accent-dark:#2638b8; --accent-soft:#e8ebff;
  --ok:#087450; --ok-soft:#def5ec; --ok-line:#9fdcc2;
  --bad:#a3231b; --bad-soft:#fde4e2;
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

/* alert */
.alert{display:none;gap:.7rem;align-items:flex-start;padding:.9rem 1.1rem;border-radius:14px;margin-bottom:1.25rem;font-weight:500;border:1px solid transparent}
.alert.show{display:flex}
.alert svg{flex:none;width:22px;height:22px;margin-top:1px;stroke:currentColor;fill:none;stroke-width:2.3;stroke-linecap:round;stroke-linejoin:round}
.alert-success{background:var(--ok-soft);color:var(--ok);border-color:var(--ok-line)}
.alert-error{background:var(--bad-soft);color:var(--bad);border-color:#f1b9b5}

.card{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:1.75rem}
.card h2{font:700 1.4rem var(--head)}

/* class selector */
.class-selector{margin-bottom:1.5rem}
.class-selector label{display:block;font-weight:700;margin-bottom:.5rem}
select{width:100%;min-height:54px;padding:.75rem 2.8rem .75rem 1rem;font:500 1rem var(--body);color:var(--ink);background:#fff;border:2px solid var(--line);border-radius:12px;appearance:none;cursor:pointer;transition:border-color .15s,box-shadow .15s;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='20' height='20' viewBox='0 0 24 24' fill='none' stroke='%2355627a' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center}
select:hover{border-color:#b9c3d8}
select:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 4px rgba(51,71,214,.15)}

.grid{display:grid;grid-template-columns:1.1fr .9fr;gap:1.5rem;align-items:start;margin-bottom:3rem}

/* buttons */
.btn{display:inline-flex;align-items:center;justify-content:center;gap:.5rem;min-height:46px;padding:.5rem 1.2rem;border:2px solid transparent;border-radius:12px;font:700 .93rem var(--body);cursor:pointer;text-decoration:none;transition:transform .15s,box-shadow .15s,background .15s,border-color .15s}
.btn-primary{background:var(--accent);color:#fff}
.btn-primary:hover{background:var(--accent-dark)}
.btn-success{background:var(--accent);color:#fff;min-height:54px;font-size:1rem;width:100%}
.btn-success:hover:not(:disabled){background:var(--accent-dark);transform:translateY(-2px);box-shadow:0 10px 22px rgba(51,71,214,.3)}
.btn-secondary{background:#fff;border-color:var(--line);color:var(--ink)}
.btn-secondary:hover{border-color:var(--accent);color:var(--accent)}
.btn:disabled{background:#e4e8f0;color:#8a95aa;cursor:not-allowed;transform:none;box-shadow:none}
.btn-remove{background:#fff;border-color:#f1b9b5;color:var(--bad);min-height:40px;padding:.3rem 1rem;font-size:.88rem}
.btn-remove:hover{background:var(--bad-soft);border-color:var(--bad)}

/* search + tools */
.search-section{margin:1.1rem 0 1.1rem}
.search-box{position:relative}
.search-box svg{position:absolute;left:14px;top:50%;transform:translateY(-50%);width:19px;height:19px;stroke:var(--muted);fill:none;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round}
.search-box input{width:100%;min-height:50px;padding:.6rem 1rem .6rem 2.7rem;border:2px solid var(--line);border-radius:12px;font:500 1rem var(--body);color:var(--ink)}
.search-box input:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 4px rgba(51,71,214,.15)}
.filter-buttons{display:flex;flex-wrap:wrap;gap:.6rem;margin-top:.8rem}
.selection-info{display:none;margin-top:.8rem;padding:.6rem 1rem;border-radius:12px;background:var(--accent-soft);color:var(--accent-dark);font-weight:700}
.selection-info.active{display:block}
.results-counter{margin-top:.8rem;color:var(--muted);font-size:.93rem}
.results-counter strong{color:var(--ink)}
.enroll-form{margin-bottom:1rem}

/* available list */
.student-list{max-height:560px;overflow-y:auto;display:grid;gap:.6rem;padding:2px}
.student-item{display:flex;align-items:center;gap:.9rem;padding:.75rem 1rem;border:2px solid var(--line);border-radius:14px;background:#fff;cursor:pointer;transition:border-color .15s,background .15s}
.student-item:hover{border-color:var(--accent);background:#fafbff}
.student-item.selected{border-color:var(--accent);background:var(--accent-soft)}
.student-checkbox{flex:none;width:22px;height:22px;accent-color:var(--accent);cursor:pointer}
.av{flex:none;width:42px;height:42px;border-radius:50%;background:var(--accent-soft);color:var(--accent-dark);display:grid;place-items:center;font:700 .95rem var(--head)}
.student-item.selected .av{background:#fff}
.student-info{flex:1;min-width:0}
.student-name{display:block;font-weight:700;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.student-no{color:var(--accent);font-weight:700;font-size:.85rem}

/* enrolled */
.enrolled-header{margin:1.1rem 0;padding:1.2rem;border-radius:14px;background:var(--accent);color:#fff;display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;position:relative;overflow:hidden}
.enrolled-header::after{content:"";position:absolute;width:200px;height:200px;border-radius:50%;right:-70px;top:-90px;background:rgba(255,255,255,.1)}
.enrolled-header>*{position:relative;z-index:1}
.enrolled-header span:first-child{font-weight:700}
.enrolled-count{background:rgba(255,255,255,.2);padding:.25rem .9rem;border-radius:999px;font-weight:700;font-size:.9rem}
.enrolled-list{max-height:560px;overflow-y:auto;display:grid;gap:.6rem;padding:2px}
.enrolled-item{display:flex;align-items:center;gap:.9rem;padding:.75rem 1rem;border:1px solid var(--line);border-radius:14px;background:#fff}
.enrolled-item .av{background:var(--ok-soft);color:var(--ok)}
.enrolled-info{flex:1;min-width:0}
.enrolled-name{display:block;font-weight:700;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.enrolled-no{color:var(--muted);font-weight:700;font-size:.85rem}
.enrolled-item form{margin:0}

.empty-state{text-align:center;padding:2.5rem 1rem;color:var(--muted)}
.empty-state .ic{width:60px;height:60px;border-radius:18px;background:var(--accent-soft);display:grid;place-items:center;margin:0 auto 1rem}
.empty-state svg{width:30px;height:30px;stroke:var(--accent);fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.big-empty{padding:2rem;margin-bottom:3rem}

@media (max-width:900px){.grid{grid-template-columns:1fr}}
@media (max-width:480px){
  .card{padding:1.25rem}
  .enrolled-item{flex-wrap:wrap}
  .enrolled-item form{width:100%}
  .btn-remove{width:100%}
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
    <a class="crumb" href="/teacher/dashboard.php">&larr; Back to Dashboard</a>
    <h1>Manage student enrollment</h1>
    <p class="sub">Choose a class, then add or remove the students enrolled in it.</p>
  </header>

  <!-- Alert -->
  <?php if ($message): ?>
    <div class="alert <?= $messageType === 'success' ? 'alert-success' : 'alert-error' ?> show" role="alert">
      <svg viewBox="0 0 24 24" aria-hidden="true"><?php if ($messageType === 'success'): ?><circle cx="12" cy="12" r="9"/><path d="M8 12.5l3 3 5-6"/><?php else: ?><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/><?php endif; ?></svg>
      <span><?= htmlspecialchars($message) ?></span>
    </div>
  <?php endif; ?>

  <!-- Class Selector -->
  <section class="card class-selector">
    <form method="get">
      <label for="class_id">Select a Class/Subject</label>
      <select name="class_id" id="class_id" onchange="this.form.submit()" required>
        <option value="">-- Choose Class --</option>
        <?php foreach ($classes as $class): ?>
          <option value="<?= (int)$class['id'] ?>" <?= $class['id'] == $selectedClassId ? 'selected' : '' ?>>
            <?= htmlspecialchars($class['class_name'] . ' - ' . $class['subject_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </form>
  </section>

  <?php if ($selectedClassId && $selectedClass): ?>
    <div class="grid">

      <!-- Add Students Card -->
      <section class="card">
        <h2>Add students</h2>

        <!-- Search Section -->
        <div class="search-section">
          <div class="search-box">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
            <input
                type="text"
                id="searchInput"
                placeholder="Search by name or ID..."
                aria-label="Search students"
                onkeyup="filterStudents()"
            >
          </div>

          <!-- Filter Buttons -->
          <div class="filter-buttons">
            <button type="button" class="btn btn-secondary" onclick="selectAllStudents()">Select All</button>
            <button type="button" class="btn btn-secondary" onclick="deselectAllStudents()">Deselect All</button>
            <button type="button" class="btn btn-secondary" onclick="resetSearch()">Reset</button>
          </div>

          <!-- Selection Info -->
          <div class="selection-info" id="selectionInfo">
            <span id="selectionText">0 students selected</span>
          </div>

          <!-- Results Counter -->
          <div class="results-counter">
            Showing <strong id="visibleCount"><?= count($availableStudents) ?></strong> of
            <strong id="totalCount"><?= count($availableStudents) ?></strong> available
          </div>
        </div>

        <!-- Enroll Selected Button -->
        <?php if (!empty($availableStudents)): ?>
          <form method="post" id="bulkEnrollForm" class="enroll-form">
            <input type="hidden" name="action" value="add_multiple">
            <input type="hidden" name="class_subject_id" value="<?= $selectedClassId ?>">
            <button type="submit" class="btn btn-success" id="enrollBtn" disabled>
              Enroll Selected Students
            </button>
          </form>
        <?php endif; ?>

        <!-- Student List -->
        <?php if (empty($availableStudents)): ?>
          <div class="empty-state">
            <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg></div>
            <p>All students are already enrolled in this class</p>
          </div>
        <?php else: ?>
          <div class="student-list" id="studentList">
            <?php foreach ($availableStudents as $student): ?>
              <label class="student-item" id="student-<?= (int)$student['id'] ?>">
                <input
                    type="checkbox"
                    class="student-checkbox"
                    name="student_ids[]"
                    value="<?= (int)$student['id'] ?>"
                    form="bulkEnrollForm"
                    onchange="updateSelection(); updateEnrollBtn(); updateHeaderCheckbox()"
                >
                <span class="av" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($student['full_name'], 0, 1))) ?></span>
                <div class="student-info">
                  <span class="student-name"><?= htmlspecialchars($student['full_name']) ?></span>
                  <span class="student-no"><?= htmlspecialchars($student['student_no']) ?></span>
                </div>
              </label>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <!-- Enrolled Students Card -->
      <section class="card">
        <h2>Enrolled students</h2>

        <div class="enrolled-header">
          <span><?= htmlspecialchars($selectedClass['class_name'] . ' - ' . $selectedClass['subject_name']) ?></span>
          <span class="enrolled-count"><?= $enrolledCount ?> Enrolled</span>
        </div>

        <?php if (empty($enrolledStudents)): ?>
          <div class="empty-state">
            <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M19 8v6M16 11h6"/></svg></div>
            <p>No students yet. Add students from the left panel.</p>
          </div>
        <?php else: ?>
          <div class="enrolled-list">
            <?php foreach ($enrolledStudents as $student): ?>
              <div class="enrolled-item">
                <span class="av" aria-hidden="true"><?= htmlspecialchars(mb_strtoupper(mb_substr($student['full_name'], 0, 1))) ?></span>
                <div class="enrolled-info">
                  <span class="enrolled-name"><?= htmlspecialchars($student['full_name']) ?></span>
                  <span class="enrolled-no"><?= htmlspecialchars($student['student_no']) ?></span>
                </div>
                <form method="post">
                  <input type="hidden" name="action" value="remove_student">
                  <input type="hidden" name="class_subject_id" value="<?= $selectedClassId ?>">
                  <input type="hidden" name="student_id" value="<?= (int)$student['id'] ?>">
                  <button type="submit" class="btn btn-remove"
                          onclick="return confirm('Remove this student?')">
                    Remove
                  </button>
                </form>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

    </div>
  <?php else: ?>
    <section class="card big-empty">
      <div class="empty-state">
        <div class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 9l9-5 9 5-9 5-9-5z"/><path d="M7 11.5V16c0 1.2 2.2 2.5 5 2.5s5-1.3 5-2.5v-4.5"/></svg></div>
        <p>Select a class from above to manage enrollment</p>
      </div>
    </section>
  <?php endif; ?>

</main>

<script>
    // Filter students based on search
    function filterStudents() {
        const input = document.getElementById('searchInput');
        const filter = input.value.toLowerCase();
        const list = document.getElementById('studentList');
        if (!list) return;
        const items = list.querySelectorAll('.student-item');
        let visibleCount = 0;

        items.forEach(item => {
            const studentNo = item.querySelector('.student-no').textContent.toLowerCase();
            const studentName = item.querySelector('.student-name').textContent.toLowerCase();

            if (studentNo.includes(filter) || studentName.includes(filter)) {
                item.style.display = '';
                visibleCount++;
            } else {
                item.style.display = 'none';
            }
        });

        document.getElementById('visibleCount').textContent = visibleCount;
        updateEnrollBtn();
    }

    // Select all visible students
    function selectAllStudents() {
        const list = document.getElementById('studentList');
        if (!list) return;
        const checkboxes = list.querySelectorAll('.student-checkbox');

        checkboxes.forEach(checkbox => {
            if (checkbox.closest('.student-item').style.display !== 'none') {
                checkbox.checked = true;
            }
        });

        updateSelection();
        updateEnrollBtn();
    }

    // Deselect all students
    function deselectAllStudents() {
        const checkboxes = document.querySelectorAll('.student-checkbox');
        checkboxes.forEach(checkbox => checkbox.checked = false);
        updateSelection();
        updateEnrollBtn();
    }

    // Reset search and selections
    function resetSearch() {
        document.getElementById('searchInput').value = '';
        deselectAllStudents();
        filterStudents();
    }

    // Update selection display
    function updateSelection() {
        const checkboxes = document.querySelectorAll('.student-checkbox:checked');
        const selectionInfo = document.getElementById('selectionInfo');
        const selectionText = document.getElementById('selectionText');
        const count = checkboxes.length;

        if (count > 0) {
            selectionInfo.classList.add('active');
            selectionText.textContent = count + ' student' + (count !== 1 ? 's' : '') + ' selected';
        } else {
            selectionInfo.classList.remove('active');
        }

        // Update row backgrounds
        document.querySelectorAll('.student-item').forEach(item => {
            const checkbox = item.querySelector('.student-checkbox');
            if (checkbox.checked) {
                item.classList.add('selected');
            } else {
                item.classList.remove('selected');
            }
        });
    }

    // Enable/disable enroll button
    function updateEnrollBtn() {
        const checkboxes = document.querySelectorAll('.student-checkbox:checked');
        const btn = document.getElementById('enrollBtn');
        if (btn) {
            btn.disabled = checkboxes.length === 0;
            btn.textContent = checkboxes.length > 0 
                ? 'Enroll ' + checkboxes.length + ' Student' + (checkboxes.length !== 1 ? 's' : '')
                : 'Enroll Selected Students';
        }
    }

    // Update header checkbox
    function updateHeaderCheckbox() {
        updateSelection();
    }

    // Initialize
    window.addEventListener('load', function() {
        updateEnrollBtn();
    });
</script>
</body>
</html>