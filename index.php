<?php
/**
 * SUPER SQLITE EDITOR v1.0 - Ziogoku - Vincenzo Ferraioli
 * Manage Unique/Normal Indexes, Drop Index, CRUD, and Download
 */
session_start();

// Load configuration
define('IN_EDITOR', true);
$config = require 'config.php';

$titolo = "Super SQLite Editor (for PHP 8.x)";
// --- HTTP BASIC AUTH PROTECTION ---

if (!isset($_SERVER['PHP_AUTH_USER']) || 
    $_SERVER['PHP_AUTH_USER'] !== $config['auth_user'] || 
    $_SERVER['PHP_AUTH_PW']   !== $config['auth_pass']
		) {
    
    header('WWW-Authenticate: Basic realm="Protected Access '.$titolo.'"');
    header('HTTP/1.0 401 Unauthorized');
    die("Access denied. Credentials required.");
}

// --- CONFIGURATION ---
$db_folder = $config['db_folder']; 
$db_folder = rtrim($db_folder, '/') . '/';
if (!is_dir($db_folder)) mkdir($db_folder, 0755, true);

// --- DATABASE DOWNLOAD LOGIC ---
if (isset($_GET['download'])) {
    $file_to_download = $db_folder . basename($_GET['download']);
    if (file_exists($file_to_download)) {
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($file_to_download) . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($file_to_download));
        readfile($file_to_download);
        exit;
    }
}

// --- LOGIC TO CREATE NEW DATABASE ---
if (isset($_POST['create_db'])) {
    $new_db = preg_replace('/[^a-zA-Z0-9_\-]/', '', $_POST['new_db_name']);
    if (!empty($new_db)) {
        $db_path = $db_folder . $new_db . ".sqlite";
        if (!file_exists($db_path)) {
            $new_conn = new PDO("sqlite:$db_path");
            $new_conn = null; // Chiudi subito, crea solo il file
            header("Location: ?db=" . basename($db_path));
            exit;
        }
    }
}

$db_name = $_GET['db'] ?? ''; 
$table_name = $_GET['table'] ?? '';
$edit_id = $_GET['edit'] ?? null;
$conn = null;
$error = null;
$full_db_path = $db_name ? $db_folder . $db_name : '';

if ($db_name) {
    try {
        $conn = new PDO("sqlite:$full_db_path");
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (Exception $e) { $error = "DB Error: " . $e->getMessage(); }
}

// --- OPERATIONS LOGIC ---
if ($conn && $_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        if (isset($_POST['create_table'])) {
            $name = preg_replace('/[^a-zA-Z0-9_]/', '', $_POST['new_table_name']);
            $conn->exec("CREATE TABLE $name (id INTEGER PRIMARY KEY AUTOINCREMENT)");
        }
        if (isset($_POST['drop_table'])) {
            $conn->exec("DROP TABLE " . $_POST['target_table']);
            header("Location: ?db=$db_name"); exit;
        }
        if (isset($_POST['add_column'])) {
            $col_name = preg_replace('/[^a-zA-Z0-9_]/', '', $_POST['col_name']);
            $conn->exec("ALTER TABLE $table_name ADD COLUMN $col_name " . $_POST['col_type']);
        }
        if (isset($_POST['drop_column'])) {
            $conn->exec("ALTER TABLE $table_name DROP COLUMN " . $_POST['target_col']);
        }
        // ADD INDEX
        if (isset($_POST['add_index'])) {
            $idx_col = $_POST['target_col'];
            $is_unique = isset($_POST['is_unique']) ? "UNIQUE " : "";
            $prefix = isset($_POST['is_unique']) ? "uidx_" : "idx_";
            $conn->exec("CREATE {$is_unique} INDEX IF NOT EXISTS {$prefix}{$table_name}_{$idx_col} ON $table_name ($idx_col)");
        }
        // DROP INDEX
        if (isset($_POST['drop_index'])) {
            $idx_name = $_POST['target_idx'];
            $conn->exec("DROP INDEX IF EXISTS $idx_name");
        }
        if (isset($_POST['update_row'])) {
            $fields = $_POST['f'];
            $sets = []; $params = [];
            foreach ($fields as $col => $val) { $sets[] = "$col = ?"; $params[] = $val; }
            $params[] = $_POST['row_id'];
            $stmt = $conn->prepare("UPDATE $table_name SET " . implode(', ', $sets) . " WHERE id = ?");
            $stmt->execute($params);
            header("Location: ?db=$db_name&table=$table_name"); exit;
        }
        if (isset($_POST['delete_row'])) {
            $stmt = $conn->prepare("DELETE FROM $table_name WHERE id = ?");
            $stmt->execute([$_POST['row_id']]);
        }
        if (isset($_POST['insert_row'])) {
            $fields = $_POST['f'];
            $cols = array_keys($fields);
            $placeholders = array_fill(0, count($cols), '?');
            $params = array_values($fields);
            $sql = "INSERT INTO $table_name (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $placeholders) . ")";
            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            header("Location: ?db=$db_name&table=$table_name"); exit;
        }
    } catch (Exception $e) { $error = "Attention: " . $e->getMessage(); }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <title><?= $titolo ?></title>
    <style>
        body { font-family: 'Segoe UI', sans-serif; margin: 0; display: flex; height: 100vh; background: #f4f7f6; font-size: 13px; color: #333; }
        sidebar { width: 280px; background: #2c3e50; color: white; padding: 20px; overflow-y: auto; }
        content { flex: 1; padding: 25px; overflow-y: auto; }
        .card { background: white; padding: 20px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); margin-bottom: 25px; border: 1px solid #e0e0e0; }
        table { width: 100%; border-collapse: collapse; margin: 15px 0; }
        th, td { border: 1px solid #eee; padding: 12px; text-align: left; }
        th { background: #f9f9f9; color: #666; }
        .btn { padding: 6px 12px; border: none; border-radius: 4px; cursor: pointer; color: white; font-size: 11px; text-decoration: none; display: inline-block; }
        .btn-green { background: #2ecc71; } .btn-red { background: #e74c3c; } .btn-blue { background: #3498db; }
        
        /* Stili per il menu DB e Download */
        .db-item { display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #34495e; }
        .db-link { flex: 1; display: block; padding: 10px; color: #bdc3c7; text-decoration: none; border: none; }
        .db-link:hover, .db-item.active .db-link { background: #34495e; color: #ccff00; }
        .db-item.active { background: #34495e; }
        .btn-dl { padding: 10px; color: #bdc3c7; text-decoration: none; font-size: 15px; transition: color 0.2s; }
        .btn-dl:hover { color: #2ecc71; }

        .badge { padding: 2px 6px; border-radius: 3px; font-size: 10px; font-weight: bold; }
        .badge-pk { background: #f1c40f; color: #000; }
        .badge-idx { background: #3498db; color: #fff; }
        .badge-uidx { background: #e67e22; color: #fff; }
        .drop-x { background: none; border: none; color: #e74c3c; cursor: pointer; font-weight: bold; padding: 0 4px; font-size: 14px; vertical-align: middle; }
        pre { background: #1e1e1e; color: #ce9178; padding: 15px; border-radius: 6px; font-size: 12px; overflow-x: auto; white-space: pre-wrap; }
        verde, nero { display: inline-block; margin-right: 5px; vertical-align: middle; font-style: normal; }
        verde { filter: sepia(1) saturate(5) hue-rotate(90deg) brightness(0.8); }
        nero  { filter: grayscale(1) brightness(0.2); }
    </style>
</head>
<body>

<sidebar>
    <div style="text-align:center; margin-bottom: 20px;">
        <a href="<?= $config['back_url'] ?>">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" fill="#ccff00" stroke="black" stroke-width="2"/><path d="M15 12H9M9 12L12 15M9 12L12 9" stroke="black" stroke-width="2" stroke-linecap="round"/></svg>
        </a>
        <h2 style="font-size: 14px; color: #ccff00;"><?= $titolo ?></h2>
    </div>
    <h3><nero>📂</nero> Database</h3>
		
		<form method="post" style="margin-bottom: 20px;">
        <input type="text" name="new_db_name" placeholder="New DB Name" style="width: 60%; padding: 5px; background:#34495e; color:white; border:none;" required>
        <button type="submit" name="create_db" class="btn btn-green">+</button>
    </form>
    <?php
    foreach (glob($db_folder . "*.{sqlite,sqlite3,db}", GLOB_BRACE) as $f) {
        $bn = basename($f);
        $activeClass = ($db_name == $bn) ? 'active' : '';
        echo "<div class='db-item $activeClass'>";
        echo "  <a class='db-link' href='?db=$bn'>$bn</a>";
        echo "  <a class='btn-dl' href='?download=$bn' title='Scarica File'>💾</a>";
        echo "</div>";
    }
    ?>
    <?php if ($conn): ?>
        <h3 style="margin-top:20px;"><verde>📊</verde> Tables</h3>
        <?php
        $tables = $conn->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $t) echo "<a class='db-link ".($table_name==$t?'active':'')."' href='?db=$db_name&table=$t'>• $t</a>";
        ?>
        <form method="post" style="margin-top:15px;"><input type="text" name="new_table_name" placeholder="Nuova tabella" style="width:70%; background:#34495e; color:white; border:none; padding:5px;"><button type="submit" name="create_table" class="btn btn-green">+</button></form>
    <?php endif; ?>
</sidebar>

<content>
    <?php if ($error) echo "<div style='background:#fdeaea; color:#c0392b; padding:15px; border-radius:8px; margin-bottom:20px;'>$error</div>"; ?>

    <?php if ($table_name): ?>
        <?php 
        $cols_info = $conn->query("PRAGMA table_info($table_name)")->fetchAll(PDO::FETCH_ASSOC); 
        $indices = $conn->query("PRAGMA index_list($table_name)")->fetchAll(PDO::FETCH_ASSOC);
        $indexed_cols = [];
        foreach ($indices as $idx) {
            $info = $conn->query("PRAGMA index_info('{$idx['name']}')")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($info as $det) $indexed_cols[$det['name']] = ['name' => $idx['name'], 'unique' => $idx['unique']];
        }
        $schema = $conn->query("SELECT sql FROM sqlite_master WHERE tbl_name = '$table_name' AND sql IS NOT NULL ORDER BY type DESC")->fetchAll(PDO::FETCH_COLUMN);
        ?>

        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:center;">
                <h2>Structure: <span style="color:#3498db;"><?= htmlspecialchars($table_name) ?></span></h2>
                <form method="post" onsubmit="return confirm('Drop table?');"><input type="hidden" name="target_table" value="<?= $table_name ?>"><button type="submit" name="drop_table" class="btn btn-red">DROP TABLE</button></form>
            </div>
            <table>
                <tr><th>Name field</th><th>Type</th><th>Actions & Indexes</th></tr>
                <?php foreach ($cols_info as $c): ?>
                <tr>
                    <td>
                        <strong><?= $c['name'] ?></strong>
                        <?php if($c['pk']) echo '<span class="badge badge-pk">PK</span>'; ?>
                        <?php if(isset($indexed_cols[$c['name']])): $idx = $indexed_cols[$c['name']]; ?>
                            <span class="badge <?= $idx['unique'] ? 'badge-uidx' : 'badge-idx' ?>"><?= $idx['unique'] ? 'U-IDX' : 'IDX' ?></span>
                            <form method="post" style="display:inline;" onsubmit="return confirm('Rimuovere indice?');">
                                <input type="hidden" name="target_idx" value="<?= $idx['name'] ?>">
                                <button type="submit" name="drop_index" class="drop-x" title="Elimina Indice">×</button>
                            </form>
                        <?php endif; ?>
                    </td>
                    <td><code><?= $c['type'] ?></code></td>
                    <td>
                        <?php if(!$c['pk']): ?>
                        <form method="post" style="display:flex; align-items:center; gap:5px;">
                            <input type="hidden" name="target_col" value="<?= $c['name'] ?>">
                            <button type="submit" name="drop_column" class="btn btn-red" onclick="return confirm('Elimina colonna?')">Elimina</button>
                            <?php if(!isset($indexed_cols[$c['name']])): ?>
                                <button type="submit" name="add_index" class="btn btn-blue">Indice</button>
                                <label style="font-size:10px;"><input type="checkbox" name="is_unique" value="1"> Unico</label>
                            <?php endif; ?>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
            <form method="post" style="margin-top:10px;">
                <input type="text" name="col_name" placeholder="Nuovo campo..." required>
                <select name="col_type"><option value="TEXT">TEXT</option><option value="INTEGER">INTEGER</option><option value="REAL">REAL</option></select>
                <button type="submit" name="add_column" class="btn btn-green">Add Column</button>
            </form>
        </div>

        <div class="card" style="background:#1e1e1e; border:none;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                <strong style="color:#4ec9b0;">📜 Schema SQL</strong>
                <button onclick="copySQL(this)" class="btn btn-blue">COPIA</button>
            </div>
            <pre id="sqlBox"><?= htmlspecialchars(implode(";\n\n", $schema) . ";") ?></pre>
        </div>

        <div class="card">
            <h3>Dati (Ultime 50)</h3>
            <form method="post" style="background:#f9f9f9; padding:15px; border-radius:8px; margin-bottom:15px; display:flex; flex-wrap:wrap; gap:10px;">
                <?php foreach ($cols_info as $c): if($c['pk']) continue; ?>
                    <div style="display:flex; flex-direction:column;"><label style="font-size:10px;"><?= $c['name'] ?></label><input type="text" name="f[<?= $c['name'] ?>]"></div>
                <?php endforeach; ?>
                <button type="submit" name="insert_row" class="btn btn-green" style="align-self:flex-end;">INSERT</button>
            </form>
            <div style="overflow-x:auto;">
                <?php 
                $rows = $conn->query("SELECT * FROM $table_name ORDER BY id DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
                if ($rows): ?>
                <table>
                    <tr><?php foreach(array_keys($rows[0]) as $h) echo "<th>$h</th>"; ?><th>Actions</th></tr>
                    <?php foreach ($rows as $r): ?>
                    <tr>
                        <?php if ($edit_id == $r['id']): ?>
                            <form method="post"><input type="hidden" name="row_id" value="<?= $r['id'] ?>">
                            <?php foreach ($r as $col => $val): ?>
                                <td><?php if($col=='id') echo $val; else echo "<input type='text' name='f[$col]' value='".htmlspecialchars($val)."'>"; ?></td>
                            <?php endforeach; ?>
                            <td><button type="submit" name="update_row" class="btn btn-green">S</button> <a href="?db=<?= $db_name ?>&table=<?= $table_name ?>" class="btn btn-red">X</a></td></form>
                        <?php else: ?>
                            <?php foreach ($r as $v) echo "<td>".htmlspecialchars($v)."</td>"; ?>
                            <td>
                                <a href="?db=<?= $db_name ?>&table=<?= $table_name ?>&edit=<?= $r['id'] ?>" class="btn btn-blue">E</a>
                                <form method="post" style="display:inline;"><input type="hidden" name="row_id" value="<?= $r['id'] ?>"><button type="submit" name="delete_row" class="btn btn-red" onclick="return confirm('Elimina riga?')">X</button></form>
                            </td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </table>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="card" style="text-align:center; padding:100px;">
            <h1>Editor SQLite v<?= $config["version"] ?></h1>
            <p>Select a database or download clicking the icon 💾</p>
        </div>
    <?php endif; ?>
</content>

<script>
function copySQL(btn) {
    const text = document.getElementById('sqlBox').innerText;
    navigator.clipboard.writeText(text).then(() => {
        const old = btn.innerText; btn.innerText = "COPIATO!";
        setTimeout(() => btn.innerText = old, 2000);
    });
}
</script>
</body>
</html>