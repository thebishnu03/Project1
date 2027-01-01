<?php
/**
 * index.php
 * Student Record Management System - single self-contained page.
 * Handles Create, Read (with search and filter), Update and Delete.
 * Only a logged-in user can open this page (see auth.php). The style sheet
 * and the JavaScript are inside the PHP files, so no asset file is needed.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();

/* ---------------------------------------------------------------- */
/* Helper functions                                                  */
/* ---------------------------------------------------------------- */
function int_param($value): int
{
    return (is_string($value) && ctype_digit($value)) ? (int)$value : 0;
}

function db_detail(Throwable $ex): string
{
    return DEBUG ? ' (' . $ex->getMessage() . ')' : '';
}

function read_input(array $src): array
{
    $fields = ['student_name', 'roll_number', 'class', 'section',
               'contact', 'address'];
    $out = [];
    foreach ($fields as $f) {
        $v = $src[$f] ?? '';
        $v = is_string($v) ? trim($v) : '';
        $out[$f] = preg_replace('/\s+/u', ' ', $v) ?? '';
    }
    return $out;
}

function check_input(array $d): array
{
    $errors = [];

    $name = $d['student_name'];
    if ($name === '') {
        $errors[] = 'Student name is required.';
    } elseif (preg_match('/\p{N}/u', $name)) {
        $errors[] = 'Student name must not contain numbers.';
    } elseif (!preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .\'\x{2019}-]*$/u',
                          $name)) {
        $errors[] = 'Student name may contain only letters, spaces, dots, '
                  . 'apostrophes and hyphens.';
    } elseif (mb_strlen($name, 'UTF-8') < 2) {
        $errors[] = 'Student name must be at least 2 characters.';
    } elseif (mb_strlen($name, 'UTF-8') > 100) {
        $errors[] = 'Student name must not exceed 100 characters.';
    }

    $roll = $d['roll_number'];
    if ($roll === '') {
        $errors[] = 'Roll number is required.';
    } elseif (!preg_match('/^[0-9]+$/', $roll)) {
        $errors[] = 'Roll number must contain digits only '
                  . '(no letters or symbols).';
    } elseif (strlen($roll) > 10) {
        $errors[] = 'Roll number must not exceed 10 digits.';
    } elseif (ltrim($roll, '0') === '') {
        $errors[] = 'Roll number must be greater than 0.';
    }

    $class = $d['class'];
    if ($class === '') {
        $errors[] = 'Class is required.';
    } elseif (!preg_match('/^[\p{L}\p{N} ]+$/u', $class)) {
        $errors[] = 'Class may contain only letters, numbers and spaces.';
    } elseif (mb_strlen($class, 'UTF-8') > 20) {
        $errors[] = 'Class must not exceed 20 characters.';
    }

    $section = $d['section'];
    if ($section === '') {
        $errors[] = 'Section is required.';
    } elseif (!preg_match('/^[\p{L}\p{N}]+$/u', $section)) {
        $errors[] = 'Section may contain only letters and numbers '
                  . '(no spaces or symbols).';
    } elseif (mb_strlen($section, 'UTF-8') > 10) {
        $errors[] = 'Section must not exceed 10 characters.';
    }

    $contact = $d['contact'];
    if ($contact === '') {
        $errors[] = 'Mobile number is required.';
    } elseif (!preg_match('/^[0-9]+$/', $contact)) {
        $errors[] = 'Mobile number must contain digits only '
                  . '(no letters or symbols).';
    } elseif (strlen($contact) !== 10) {
        $errors[] = 'Mobile number must be exactly 10 digits.';
    } elseif ($contact[0] !== '9') {
        $errors[] = 'Mobile number must start with 9.';
    }

    $address = $d['address'];
    if ($address === '') {
        $errors[] = 'Address is required.';
    } elseif (mb_strlen($address, 'UTF-8') < 3) {
        $errors[] = 'Address must be at least 3 characters.';
    } elseif (mb_strlen($address, 'UTF-8') > 255) {
        $errors[] = 'Address must not exceed 255 characters.';
    }

    return $errors;
}

// True when another record already has the same class, section and roll.
function roll_taken(mysqli $conn, array $d, int $ignoreId): bool
{
    $stmt = $conn->prepare(
        'SELECT id FROM students WHERE `class` = ? AND section = ? '
        . 'AND roll_number = ? AND id <> ? LIMIT 1'
    );
    $stmt->bind_param('sssi', $d['class'], $d['section'],
                      $d['roll_number'], $ignoreId);
    $stmt->execute();
    $stmt->store_result();
    $taken = $stmt->num_rows > 0;
    $stmt->close();
    return $taken;
}

function record_exists(mysqli $conn, int $id): bool
{
    $stmt = $conn->prepare('SELECT id FROM students WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->store_result();
    $exists = $stmt->num_rows > 0;
    $stmt->close();
    return $exists;
}

/* ---------------------------------------------------------------- */
/* Handle form submissions (Create, Update, Delete)                  */
/* ---------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        flash('error', 'The request could not be verified. '
            . 'Please try again.');
        go('index.php');
    }
    $action = $_POST['action'] ?? '';
    $id     = int_param($_POST['id'] ?? '');

    if ($action === 'add' || $action === 'update') {
        $isUpdate = ($action === 'update');
        $back     = $isUpdate ? 'index.php?edit=' . $id : 'index.php';
        $data     = read_input($_POST);
        $errors   = check_input($data);

        if ($isUpdate && ($id <= 0 || !record_exists($conn, $id))) {
            flash('error', 'The selected record was not found.');
            go('index.php');
        }
        if ($errors) {
            $_SESSION['old'] = $data;
            flash('error', implode("\n", $errors));
            go($back);
        }

        // Clean values before saving: no leading zeros, capital section.
        $data['roll_number'] = ltrim($data['roll_number'], '0');
        $data['section']     = mb_strtoupper($data['section'], 'UTF-8');

        if (roll_taken($conn, $data, $isUpdate ? $id : 0)) {
            $_SESSION['old'] = $data;
            flash('error', 'Duplicate roll number: roll number '
                . $data['roll_number'] . ' already exists in class '
                . $data['class'] . ', section ' . $data['section'] . '.');
            go($back);
        }

        try {
            if ($isUpdate) {
                $stmt = $conn->prepare(
                    'UPDATE students SET student_name = ?, roll_number = ?, '
                    . '`class` = ?, section = ?, address = ?, contact = ? '
                    . 'WHERE id = ?'
                );
                $stmt->bind_param(
                    'ssssssi',
                    $data['student_name'], $data['roll_number'],
                    $data['class'], $data['section'],
                    $data['address'], $data['contact'], $id
                );
                $message = 'Student record updated successfully.';
            } else {
                $stmt = $conn->prepare(
                    'INSERT INTO students (student_name, roll_number, '
                    . '`class`, section, address, contact) '
                    . 'VALUES (?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param(
                    'ssssss',
                    $data['student_name'], $data['roll_number'],
                    $data['class'], $data['section'],
                    $data['address'], $data['contact']
                );
                $message = 'Student record added successfully.';
            }
            $stmt->execute();
            $stmt->close();
            flash('success', $message);
            go('index.php');
        } catch (mysqli_sql_exception $ex) {
            $_SESSION['old'] = $data;
            if ((int)$ex->getCode() === 1062) {
                flash('error', 'Duplicate roll number: this roll number '
                    . 'already exists in the same class and section.');
            } else {
                flash('error', 'A database error occurred. The record '
                    . 'was not saved.' . db_detail($ex));
            }
            go($back);
        }
    }

    if ($action === 'delete') {
        if ($id <= 0) {
            flash('error', 'No record was selected for deletion.');
            go('index.php');
        }
        try {
            $stmt = $conn->prepare('DELETE FROM students WHERE id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $deleted = $stmt->affected_rows;
            $stmt->close();
            if ($deleted > 0) {
                flash('success', 'Student record deleted successfully.');
            } else {
                flash('error', 'The selected record was not found.');
            }
        } catch (mysqli_sql_exception $ex) {
            flash('error', 'A database error occurred. The record was '
                . 'not deleted.' . db_detail($ex));
        }
    }
    go('index.php');
}

/* ---------------------------------------------------------------- */
/* Prepare data for display (Read)                                   */
/* ---------------------------------------------------------------- */
$flash = $_SESSION['flash'] ?? null;
$old   = $_SESSION['old'] ?? null;
unset($_SESSION['flash'], $_SESSION['old']);

// Record selected for editing (if any)
$editRow = null;
$editId  = int_param($_GET['edit'] ?? '');
if ($editId > 0) {
    $stmt = $conn->prepare(
        'SELECT id, student_name, roll_number, `class`, section, '
        . 'address, contact FROM students WHERE id = ?'
    );
    $stmt->bind_param('i', $editId);
    $stmt->execute();
    $editRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$editRow) {
        flash('error', 'The selected record was not found.');
        go('index.php');
    }
}
$isEdit = ($editRow !== null);

// Values shown in the form
$values = ['student_name' => '', 'roll_number' => '', 'class' => '',
           'section' => '', 'contact' => '', 'address' => ''];
if ($isEdit) {
    foreach ($values as $k => $v) {
        $values[$k] = (string)$editRow[$k];
    }
}
if (is_array($old)) {
    $values = array_merge($values, $old);
}

// Search and filter criteria
$q  = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$fc = isset($_GET['class']) && is_string($_GET['class'])
      ? trim($_GET['class']) : '';
$fs = isset($_GET['section']) && is_string($_GET['section'])
      ? trim($_GET['section']) : '';

$sql    = 'SELECT id, student_name, roll_number, `class`, section, '
        . 'address, contact FROM students WHERE 1 = 1';
$types  = '';
$params = [];

if ($q !== '') {
    $safe = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
    $like = '%' . $safe . '%';
    $sql   .= ' AND (student_name LIKE ? OR roll_number LIKE ?)';
    $types .= 'ss';
    array_push($params, $like, $like);
}
if ($fc !== '') {
    $sql   .= ' AND `class` = ?';
    $types .= 's';
    $params[] = $fc;
}
if ($fs !== '') {
    $sql   .= ' AND section = ?';
    $types .= 's';
    $params[] = $fs;
}
$sql .= ' ORDER BY LENGTH(`class`), `class`, section, '
      . 'LENGTH(roll_number), roll_number';

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Values for the filter drop-down lists
$classList = $conn->query(
    'SELECT `class` AS val FROM students GROUP BY `class` '
    . 'ORDER BY LENGTH(`class`), `class`'
)->fetch_all(MYSQLI_ASSOC);
$sectionList = $conn->query(
    'SELECT section AS val FROM students GROUP BY section '
    . 'ORDER BY section'
)->fetch_all(MYSQLI_ASSOC);
$currentUser = ($_SESSION['full_name'] ?? '') !== ''
    ? $_SESSION['full_name'] : ($_SESSION['username'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Student Record Management System</title>
<style>
<?= base_css() ?>
</style>
</head>
<body>
<div class="container">
    <div class="topbar">
        <span>Logged in as <strong><?= e($currentUser) ?></strong></span>
        <span>
            <a class="btn small" href="change_password.php">Change Password</a>
            <form method="post" action="logout.php" class="inline">
                <?= csrf_field() ?>
                <button type="submit" class="btn small">Logout</button>
            </form>
        </span>
    </div>
    <h1>Student Record Management System</h1>

    <?php if ($flash): ?>
        <div class="alert <?= e($flash['type']) ?>">
            <?= nl2br(e($flash['message'])) ?>
        </div>
    <?php endif; ?>

    <section class="card">
        <h2><?= $isEdit ? 'Edit Student Record' : 'Add New Student' ?></h2>
        <form id="student-form" method="post" action="index.php" novalidate
              onsubmit="return window.validateForm
                        ? validateForm(this) : true;">
            <?= csrf_field() ?>
            <input type="hidden" name="action"
                   value="<?= $isEdit ? 'update' : 'add' ?>">
            <?php if ($isEdit): ?>
                <input type="hidden" name="id"
                       value="<?= (int)$editRow['id'] ?>">
            <?php endif; ?>

            <div class="grid">
                <label>Student Name
                    <input type="text" name="student_name" maxlength="100"
                           autocomplete="off" placeholder="e.g. Sita Sharma"
                           value="<?= e($values['student_name']) ?>">
                    <span class="field-error" id="err-student_name"></span>
                </label>
                <label>Roll Number
                    <input type="text" name="roll_number" maxlength="10"
                           inputmode="numeric" autocomplete="off"
                           placeholder="e.g. 12"
                           value="<?= e($values['roll_number']) ?>">
                    <span class="field-error" id="err-roll_number"></span>
                </label>
                <label>Class
                    <input type="text" name="class" maxlength="20"
                           autocomplete="off" placeholder="e.g. 10"
                           value="<?= e($values['class']) ?>">
                    <span class="field-error" id="err-class"></span>
                </label>
                <label>Section
                    <input type="text" name="section" maxlength="10"
                           autocomplete="off" placeholder="e.g. A"
                           value="<?= e($values['section']) ?>">
                    <span class="field-error" id="err-section"></span>
                </label>
                <label>Mobile Number
                    <input type="text" name="contact" maxlength="10"
                           inputmode="numeric" autocomplete="off"
                           placeholder="e.g. 9800000000"
                           value="<?= e($values['contact']) ?>">
                    <span class="field-error" id="err-contact"></span>
                </label>
                <label>Address
                    <input type="text" name="address" maxlength="255"
                           autocomplete="off" placeholder="e.g. Banepa-4"
                           value="<?= e($values['address']) ?>">
                    <span class="field-error" id="err-address"></span>
                </label>
            </div>

            <div class="buttons">
                <?php if ($isEdit): ?>
                    <button type="submit" class="btn primary">Update</button>
                    <a class="btn" href="index.php">Cancel</a>
                <?php else: ?>
                    <button type="submit" class="btn primary">Submit</button>
                <?php endif; ?>
                <button type="button" class="btn" id="reset-btn"
                        onclick="if (window.resetForm) { resetForm(); }">
                    Reset
                </button>
            </div>
        </form>
    </section>

    <section class="card">
        <h2>Search and Filter</h2>
        <form method="get" action="index.php" class="filter">
            <input type="text" name="q" placeholder="Name or roll number"
                   value="<?= e($q) ?>">
            <select name="class">
                <option value="">All classes</option>
                <?php foreach ($classList as $row): ?>
                    <option value="<?= e($row['val']) ?>"
                        <?= $fc === $row['val'] ? 'selected' : '' ?>>
                        <?= e($row['val']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="section">
                <option value="">All sections</option>
                <?php foreach ($sectionList as $row): ?>
                    <option value="<?= e($row['val']) ?>"
                        <?= $fs === $row['val'] ? 'selected' : '' ?>>
                        <?= e($row['val']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn primary">Search</button>
            <a class="btn" href="index.php">Clear</a>
        </form>
    </section>

    <section class="card">
        <h2>Student Records
            <span class="count">(<?= count($students) ?> found)</span>
        </h2>
        <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>S.N.</th><th>Name</th><th>Roll No.</th>
                    <th>Class</th><th>Section</th><th>Address</th>
                    <th>Mobile</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!$students): ?>
                <tr><td colspan="8" class="empty">
                    No student records found.
                </td></tr>
            <?php endif; ?>
            <?php foreach ($students as $i => $s): ?>
                <tr<?= $isEdit && (int)$s['id'] === (int)$editRow['id']
                        ? ' class="editing"' : '' ?>>
                    <td><?= $i + 1 ?></td>
                    <td><?= e($s['student_name']) ?></td>
                    <td><?= e($s['roll_number']) ?></td>
                    <td><?= e($s['class']) ?></td>
                    <td><?= e($s['section']) ?></td>
                    <td><?= e($s['address']) ?></td>
                    <td><?= e($s['contact']) ?></td>
                    <td class="actions">
                        <a class="btn small"
                           href="index.php?edit=<?= (int)$s['id'] ?>">Edit</a>
                        <form method="post" action="index.php" class="inline"
                              data-name="<?= e($s['student_name']) ?>"
                              onsubmit="return window.confirmDelete
                                  ? confirmDelete(this)
                                  : window.confirm('Delete this record?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id"
                                   value="<?= (int)$s['id'] ?>">
                            <button type="submit"
                                    class="btn small danger">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>
</div>

<?= modal_html() ?>
<script>
<?= popup_js() ?>
</script>
<script>
var FIELD_NAMES = ['student_name', 'roll_number', 'class', 'section',
                   'contact', 'address'];

function makeRegex(unicodePattern, fallbackPattern) {
    try { return new RegExp(unicodePattern, 'u'); }
    catch (e) { return new RegExp(fallbackPattern); }
}
var RE_ANY_NUMBER = makeRegex('\\p{N}', '[0-9\\u0966-\\u096F]');
var RE_NAME_OK = makeRegex(
    "^[\\p{L}\\p{M}][\\p{L}\\p{M} .'\\u2019-]*$",
    "^[A-Za-z\\u0900-\\u097F][A-Za-z\\u0900-\\u097F .'\\u2019-]*$");
var RE_CLASS_OK = makeRegex('^[\\p{L}\\p{N} ]+$',
                            '^[A-Za-z0-9\\u0900-\\u097F ]+$');
var RE_SECTION_OK = makeRegex('^[\\p{L}\\p{N}]+$',
                              '^[A-Za-z0-9\\u0900-\\u097F]+$');

function textLength(s) { return Array.from(s).length; }

/* Returns an error message, or an empty string if the value is valid.
   The same rules are written in PHP in the function check_input(). */
function validateField(name, raw) {
    var v = raw.replace(/\s+/g, ' ').trim();
    switch (name) {
    case 'student_name':
        if (v === '') { return 'Student name is required.'; }
        if (RE_ANY_NUMBER.test(v)) {
            return 'Student name must not contain numbers.';
        }
        if (!RE_NAME_OK.test(v)) {
            return 'Student name may contain only letters, spaces, dots, ' +
                   'apostrophes and hyphens.';
        }
        if (textLength(v) < 2) {
            return 'Student name must be at least 2 characters.';
        }
        if (textLength(v) > 100) {
            return 'Student name must not exceed 100 characters.';
        }
        return '';
    case 'roll_number':
        if (v === '') { return 'Roll number is required.'; }
        if (!/^[0-9]+$/.test(v)) {
            return 'Roll number must contain digits only ' +
                   '(no letters or symbols).';
        }
        if (v.length > 10) {
            return 'Roll number must not exceed 10 digits.';
        }
        if (/^0+$/.test(v)) {
            return 'Roll number must be greater than 0.';
        }
        return '';
    case 'class':
        if (v === '') { return 'Class is required.'; }
        if (!RE_CLASS_OK.test(v)) {
            return 'Class may contain only letters, numbers and spaces.';
        }
        if (textLength(v) > 20) {
            return 'Class must not exceed 20 characters.';
        }
        return '';
    case 'section':
        if (v === '') { return 'Section is required.'; }
        if (!RE_SECTION_OK.test(v)) {
            return 'Section may contain only letters and numbers ' +
                   '(no spaces or symbols).';
        }
        if (textLength(v) > 10) {
            return 'Section must not exceed 10 characters.';
        }
        return '';
    case 'contact':
        if (v === '') { return 'Mobile number is required.'; }
        if (!/^[0-9]+$/.test(v)) {
            return 'Mobile number must contain digits only ' +
                   '(no letters or symbols).';
        }
        if (v.length !== 10) {
            return 'Mobile number must be exactly 10 digits.';
        }
        if (v.charAt(0) !== '9') {
            return 'Mobile number must start with 9.';
        }
        return '';
    case 'address':
        if (v === '') { return 'Address is required.'; }
        if (textLength(v) < 3) {
            return 'Address must be at least 3 characters.';
        }
        if (textLength(v) > 255) {
            return 'Address must not exceed 255 characters.';
        }
        return '';
    }
    return '';
}

function showFieldError(name, message) {
    var form = document.getElementById('student-form');
    var span = document.getElementById('err-' + name);
    var input = form ? form.elements[name] : null;
    if (span) { span.textContent = message ? '\u26A0 ' + message : ''; }
    if (input) {
        if (message) { input.classList.add('invalid'); }
        else { input.classList.remove('invalid'); }
    }
}

function validateForm(form) {
    var problems = [];
    var first = null;
    FIELD_NAMES.forEach(function (name) {
        var message = validateField(name, form.elements[name].value);
        showFieldError(name, message);
        if (message) {
            problems.push(message);
            if (first === null) { first = name; }
        }
    });
    if (problems.length > 0) {
        showWarning(problems, form.elements[first]);
        return false;
    }
    return true;
}

function confirmDelete(form) {
    return window.confirm('Are you sure you want to delete the record of "' +
        form.getAttribute('data-name') + '"? This cannot be undone.');
}

function resetForm() {
    var form = document.getElementById('student-form');
    FIELD_NAMES.forEach(function (name) {
        form.elements[name].value = '';
        showFieldError(name, '');
    });
    form.elements['student_name'].focus();
}

/* Live hints while typing, full check when a field is left. */
(function () {
    var form = document.getElementById('student-form');
    FIELD_NAMES.forEach(function (name) {
        var input = form.elements[name];
        input.addEventListener('input', function () {
            if (input.value.trim() === '') { showFieldError(name, ''); }
            else { showFieldError(name, validateField(name, input.value)); }
        });
        input.addEventListener('blur', function (ev) {
            if (ev.relatedTarget && ev.relatedTarget.id === 'reset-btn') {
                return;
            }
            showFieldError(name, validateField(name, input.value));
        });
    });
})();
</script>
<?php if ($flash && $flash['type'] === 'error'): ?>
<script>
showWarning(<?= json_encode(
    explode("\n", $flash['message']),
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    | JSON_UNESCAPED_UNICODE
) ?>, null);
</script>
<?php endif; ?>
</body>
</html>
