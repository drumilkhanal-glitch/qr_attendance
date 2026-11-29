<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_teacher();

$pdo = db();

// Get all enrollments with student and class/subject names
$stmt = $pdo->prepare("
    SELECT 
        se.id,
        se.student_id,
        s.full_name as student_name,
        se.class_subject_id,
        CONCAT(cs.class_name, ' - ', cs.subject_name) as class_subject_name,
        se.enrolled_at
    FROM student_enrollment se
    JOIN student s ON s.id = se.student_id
    JOIN class_subject cs ON cs.id = se.class_subject_id
    ORDER BY s.full_name ASC, cs.class_name ASC
");
$stmt->execute();
$enrollments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Display-only helpers (no database access)
$uniqueStudents = count(array_unique(array_column($enrollments, 'student_id')));
$uniqueClasses  = count(array_unique(array_column($enrollments, 'class_subject_id')));
$classOptions   = array_values(array_unique(array_column($enrollments, 'class_subject_name')));
sort($classOptions);

function initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = $parts[0] ?? '?';
    $last  = count($parts) > 1 ? $parts[count($parts) - 1] : '';
    $pick  = function (string $s): string {
        return function_exists('mb_substr') ? mb_strtoupper(mb_substr($s, 0, 1)) : strtoupper(substr($s, 0, 1));
    };
    return $pick($first) . ($last !== '' ? $pick($last) : '');
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Student Enrollment - Attendance Management</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700;800&family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
<style>
:root{
  --ink:#122033; --muted:#55627a; --paper:#f4f6fa; --card:#fff; --line:#dde3ee; --line-soft:#eef1f7;
  --accent:#3347d6; --accent-dark:#2638b8; --accent-soft:#e8ebff;
  --danger:#b3261e;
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
.nav-links{display:flex;align-items:center;gap:.5rem}
.nl{display:inline-flex;align-items:center;min-height:40px;padding:.4rem 1rem;border-radius:10px;font:700 .92rem var(--body);text-decoration:none;color:var(--muted);transition:.15s}
.nl:hover{color:var(--accent);background:var(--accent-soft)}
.nl.out{border:2px solid var(--line);color:var(--ink)}
.nl.out:hover{border-color:var(--danger);color:var(--danger);background:#fff}

/* header */
.page{padding:2.2rem 0 4rem}
.crumb{display:inline-flex;align-items:center;gap:.4rem;color:var(--muted);text-decoration:none;font-weight:500;font-size:.95rem}
.crumb:hover{color:var(--accent)}
.head{margin:1rem 0 1.5rem}
.head h1{font:800 clamp(1.7rem,3.5vw,2.3rem)/1.1 var(--head);letter-spacing:-.02em}
.head p{color:var(--muted);margin-top:.4rem}

/* summary strip */
.summary{display:grid;grid-template-columns:repeat(3,1fr);background:var(--accent);color:#fff;border-radius:var(--radius);position:relative;overflow:hidden;margin-bottom:1.5rem}
.summary::after{content:"";position:absolute;width:300px;height:300px;border-radius:50%;right:-110px;top:-150px;background:rgba(255,255,255,.09);pointer-events:none}
.sum{padding:1.4rem 1.75rem;position:relative;z-index:1}
.sum + .sum{border-left:1px solid rgba(255,255,255,.22)}
.sum strong{display:block;font:800 2.4rem/1.1 var(--head);font-variant-numeric:tabular-nums}
.sum span{color:#dfe4ff;font-weight:500;font-size:.95rem}

/* table card */
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);overflow:hidden}
.toolbar{display:flex;flex-wrap:wrap;gap:.75rem;padding:1.25rem 1.5rem;border-bottom:1px solid var(--line)}
.search{position:relative;flex:1 1 260px;min-width:0}
.search svg{position:absolute;left:14px;top:50%;transform:translateY(-50%);width:20px;height:20px;stroke:var(--muted);fill:none;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round;pointer-events:none}
input[type=search],select{width:100%;min-height:48px;font:500 1rem var(--body);color:var(--ink);background:#fff;border:2px solid var(--line);border-radius:12px;transition:border-color .15s,box-shadow .15s}
input[type=search]{padding:.65rem 1rem .65rem 2.8rem;-webkit-appearance:none;appearance:none}
input[type=search]::-webkit-search-cancel-button{-webkit-appearance:none}
select{appearance:none;padding:.65rem 2.8rem .65rem 1rem;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='20' height='20' viewBox='0 0 24 24' fill='none' stroke='%2355627a' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 14px center}
.filter{flex:0 1 280px;min-width:180px}
input:hover,select:hover{border-color:#b9c3d8}
input:focus,select:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 4px rgba(51,71,214,.15)}
::placeholder{color:#8a95aa}

.btn{display:inline-flex;align-items:center;justify-content:center;gap:.5rem;min-height:48px;padding:.5rem 1.1rem;border-radius:12px;font:700 .95rem var(--body);text-decoration:none;border:2px solid var(--line);background:#fff;color:var(--ink);cursor:pointer;transition:border-color .15s,color .15s,background .15s}
.btn:hover{border-color:var(--ink)}
.btn-link{min-height:36px;padding:.2rem .7rem;border-color:transparent;background:transparent;color:var(--accent);border-radius:10px}
.btn-link:hover{background:var(--accent-soft);border-color:transparent}

/* status bar: result count or selection */
.bar{display:flex;align-items:center;justify-content:space-between;gap:1rem;min-height:56px;padding:.5rem 1.5rem;border-bottom:1px solid var(--line);color:var(--muted);font-size:.95rem;transition:background .15s}
.bar strong{color:var(--ink)}
.bar.has-sel{background:var(--accent-soft);color:var(--accent-dark)}
.bar.has-sel strong{color:var(--accent-dark)}
.bar-actions{display:flex;gap:.25rem}

/* table */
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse}
th{padding:.8rem 1rem;text-align:left;font:700 .88rem var(--body);color:var(--muted);background:#fafbfe;border-bottom:1px solid var(--line);white-space:nowrap}
td{padding:.85rem 1rem;border-bottom:1px solid var(--line-soft);vertical-align:middle}
th:first-child,td:first-child{padding-left:1.5rem;width:56px}
th:last-child,td:last-child{padding-right:1.5rem}
tbody tr{transition:background .12s}
tbody tr:hover{background:#f8f9ff}
tbody tr.selected{background:var(--accent-soft)}
tbody tr:last-child td{border-bottom:0}
input[type=checkbox]{width:20px;height:20px;cursor:pointer;accent-color:var(--accent)}

.who{display:flex;align-items:center;gap:.8rem;min-width:0}
.av{flex:none;width:40px;height:40px;border-radius:50%;display:grid;place-items:center;font:700 .85rem var(--head);letter-spacing:.02em}
.av0{background:#e8ebff;color:#2638b8}.av1{background:#def5ec;color:#087450}.av2{background:#fff1d6;color:#8a5a00}
.av3{background:#fde4ec;color:#a3174f}.av4{background:#e3f4fb;color:#0b6288}.av5{background:#efe6ff;color:#5b2eb3}
.who b{font-weight:700;display:block;line-height:1.3}
.who small{color:var(--muted);font-size:.85rem;display:block;line-height:1.3}
.cls{font-weight:500}
.date{color:var(--muted);white-space:nowrap}

/* empty */
.empty{text-align:center;padding:3.5rem 1.5rem;color:var(--muted)}
.empty svg{width:52px;height:52px;stroke:#9aa6bd;fill:none;stroke-width:1.6;stroke-linecap:round;stroke-linejoin:round;margin-bottom:.8rem}
.empty h2{font:700 1.2rem var(--head);color:var(--ink);margin-bottom:.3rem}
.empty .btn{margin-top:1rem}
#noMatch{display:none}

/* mobile: rows become cards */
@media (max-width:760px){
  .summary{grid-template-columns:1fr}
  .sum + .sum{border-left:0;border-top:1px solid rgba(255,255,255,.22)}
  .sum{padding:1rem 1.25rem;display:flex;align-items:baseline;justify-content:space-between}
  .sum strong{font-size:1.8rem}
  .toolbar{padding:1rem}
  .search{flex:1 1 100%}
  .filter{flex:1 1 0;min-width:0}
  .bar{padding:.5rem .6rem .5rem 1rem;flex-wrap:wrap;row-gap:0}
  #barText{white-space:nowrap}
  .bar-actions{margin-left:auto}
  .btn-link{padding:.2rem .5rem;font-size:.9rem}
  table,thead,tbody,tr,td{display:block}
  thead{position:absolute;left:-9999px}
  tbody tr{display:grid;grid-template-columns:auto 1fr;column-gap:.9rem;padding:1rem;border-bottom:1px solid var(--line-soft)}
  tbody tr:last-child{border-bottom:0}
  td{padding:0;border:0}
  td:first-child{padding:0;width:auto;grid-row:1 / span 3;align-self:start;padding-top:.6rem}
  td:nth-child(3){margin-top:.35rem}
  td:nth-child(2){grid-column:2}
  td:nth-child(4){grid-column:2;margin-top:.2rem;color:var(--muted);font-size:.92rem}
  td:last-child{grid-column:2}
  th:first-child,td:first-child,th:last-child,td:last-child{padding-left:0;padding-right:0}
}
@media (max-width:480px){.nl:not(.out){display:none}}
@media (prefers-reduced-motion:reduce){*{transition:none!important}}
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

  <a class="crumb" href="/teacher/dashboard.php">&larr; Back to dashboard</a>

  <header class="head">
    <h1>Student enrollment</h1>
    <p>See which students are enrolled in each class and subject.</p>
  </header>

  <section class="summary" aria-label="Summary">
    <div class="sum"><strong><?= count($enrollments) ?></strong><span>Total enrollments</span></div>
    <div class="sum"><strong><?= $uniqueStudents ?></strong><span>Unique students</span></div>
    <div class="sum"><strong><?= $uniqueClasses ?></strong><span>Classes</span></div>
  </section>

  <section class="card" aria-label="All student enrollments">

    <?php if (empty($enrollments)): ?>
      <div class="empty">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.2a6.5 6.5 0 0 1 3.5 5.8"/></svg>
        <h2>No enrollments yet</h2>
        <p>Students appear here once they are enrolled in a class.</p>
        <a class="btn" href="/teacher/dashboard.php">Back to dashboard</a>
      </div>
    <?php else: ?>

      <div class="toolbar">
        <div class="search">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
          <input type="search" id="searchInput" placeholder="Search by student or class" aria-label="Search by student name or class subject" autocomplete="off">
        </div>
        <div class="filter">
          <select id="classFilter" aria-label="Filter by class">
            <option value="">All classes</option>
            <?php foreach ($classOptions as $opt): ?>
              <option value="<?= htmlspecialchars(strtolower($opt)) ?>"><?= htmlspecialchars($opt) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button class="btn" type="button" id="resetBtn">Reset</button>
      </div>

      <div class="bar" id="bar" role="status" aria-live="polite">
        <span id="barText">Showing <strong id="visibleCount"><?= count($enrollments) ?></strong> of <strong id="totalCount"><?= count($enrollments) ?></strong> enrollments</span>
        <span class="bar-actions">
          <button class="btn btn-link" type="button" id="selectVisible">Select all shown</button>
          <button class="btn btn-link" type="button" id="clearSel" hidden>Clear selection</button>
        </span>
      </div>

      <div class="table-wrap">
        <table id="enrollmentTable">
          <thead>
            <tr>
              <th scope="col"><input type="checkbox" id="selectAllCheckbox" aria-label="Select all shown enrollments"></th>
              <th scope="col">Student</th>
              <th scope="col">Class &amp; subject</th>
              <th scope="col">Enrolled</th>
              <th scope="col">ID</th>
            </tr>
          </thead>
          <tbody id="tableBody">
            <?php foreach ($enrollments as $enrollment): ?>
              <tr class="enrollment-row" data-enrollment-id="<?= (int)$enrollment['id'] ?>">
                <td>
                  <input type="checkbox" class="row-checkbox"
                         aria-label="Select <?= htmlspecialchars($enrollment['student_name']) ?>"
                         data-student-id="<?= (int)$enrollment['student_id'] ?>"
                         data-class-id="<?= (int)$enrollment['class_subject_id'] ?>">
                </td>
                <td>
                  <div class="who">
                    <span class="av av<?= (int)$enrollment['student_id'] % 6 ?>" aria-hidden="true"><?= htmlspecialchars(initials((string)$enrollment['student_name'])) ?></span>
                    <span><b><?= htmlspecialchars($enrollment['student_name']) ?></b></span>
                  </div>
                </td>
                <td class="cls"><?= htmlspecialchars($enrollment['class_subject_name']) ?></td>
                <td class="date"><?= date('M d, Y', strtotime($enrollment['enrolled_at'])) ?></td>
                <td class="date">#<?= (int)$enrollment['id'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <div class="empty" id="noMatch">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
          <h2>No matches</h2>
          <p>Try a different name or choose another class.</p>
          <button class="btn" type="button" id="noMatchReset">Reset filters</button>
        </div>
      </div>

    <?php endif; ?>
  </section>
</main>

<script>
(function () {
  var table = document.getElementById('enrollmentTable');
  if (!table) return;                      // empty state: nothing to wire up

  var search = document.getElementById('searchInput');
  var classFilter = document.getElementById('classFilter');
  var rows = Array.prototype.slice.call(document.querySelectorAll('tr.enrollment-row'));
  var headerCb = document.getElementById('selectAllCheckbox');
  var bar = document.getElementById('bar');
  var barText = document.getElementById('barText');
  var selectVisibleBtn = document.getElementById('selectVisible');
  var clearBtn = document.getElementById('clearSel');
  var noMatch = document.getElementById('noMatch');
  var total = rows.length;

  function cb(row) { return row.querySelector('input.row-checkbox'); }
  function isShown(row) { return row.style.display !== 'none'; }
  function shownRows() { return rows.filter(isShown); }

  // Filter by search text and class
  function filterTable() {
    var q = search.value.trim().toLowerCase();
    var cls = classFilter.value;
    var visible = 0;

    rows.forEach(function (row) {
      var name = row.cells[1].textContent.toLowerCase();
      var klass = row.cells[2].textContent.toLowerCase();
      var ok = (!q || name.indexOf(q) > -1 || klass.indexOf(q) > -1) && (!cls || klass === cls);
      row.style.display = ok ? '' : 'none';
      if (ok) visible++;
    });

    table.style.display = visible ? '' : 'none';
    noMatch.style.display = visible ? 'none' : 'block';
    refresh(visible);
  }

  // Update status bar, row highlight and header checkbox
  function refresh(visible) {
    if (typeof visible !== 'number') visible = shownRows().length;
    var selected = 0;

    rows.forEach(function (row) {
      var on = cb(row).checked;
      row.classList.toggle('selected', on);
      if (on) selected++;
    });

    if (selected > 0) {
      bar.classList.add('has-sel');
      barText.innerHTML = '<strong>' + selected + '</strong> selected';
    } else {
      bar.classList.remove('has-sel');
      barText.innerHTML = 'Showing <strong>' + visible + '</strong> of <strong>' + total + '</strong> enrollments';
    }
    clearBtn.hidden = selected === 0;

    var shown = shownRows();
    var shownChecked = shown.filter(function (r) { return cb(r).checked; }).length;
    headerCb.checked = shown.length > 0 && shownChecked === shown.length;
    headerCb.indeterminate = shownChecked > 0 && shownChecked < shown.length;
  }

  function selectAll()   { shownRows().forEach(function (r) { cb(r).checked = true; }); refresh(); }
  function deselectAll() { rows.forEach(function (r) { cb(r).checked = false; }); refresh(); }
  function resetFilters() {
    search.value = '';
    classFilter.value = '';
    deselectAll();
    filterTable();
  }

  search.addEventListener('input', filterTable);
  classFilter.addEventListener('change', filterTable);
  document.getElementById('resetBtn').addEventListener('click', resetFilters);
  document.getElementById('noMatchReset').addEventListener('click', resetFilters);
  selectVisibleBtn.addEventListener('click', selectAll);
  clearBtn.addEventListener('click', deselectAll);

  headerCb.addEventListener('change', function () {
    shownRows().forEach(function (r) { cb(r).checked = headerCb.checked; });
    refresh();
  });
  rows.forEach(function (r) { cb(r).addEventListener('change', function () { refresh(); }); });

  refresh(total);
})();
</script>
</body>
</html>