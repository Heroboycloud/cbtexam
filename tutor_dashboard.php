<?php
session_start();

// Tutor Authentication
$valid_username = "tutor";
$valid_password = "tutor123";

if(!isset($_SESSION['tutor_logged_in'])) {
    if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['login'])) {
        if($_POST['username'] == $valid_username && $_POST['password'] == $valid_password) {
            $_SESSION['tutor_logged_in'] = true;
        } else {
            $error = "Invalid credentials!";
        }
    }
    
    if(!isset($_SESSION['tutor_logged_in'])) {
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <title>Tutor Login - CBT System</title>
            <style>
                body { font-family: Arial; display: flex; justify-content: center; align-items: center; height: 100vh; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); margin: 0; }
                .login-box { background: white; padding: 40px; border-radius: 10px; box-shadow: 0 0 20px rgba(0,0,0,0.2); width: 350px; }
                h2 { margin-top: 0; color: #333; }
                input { width: 100%; padding: 12px; margin: 10px 0; border: 1px solid #ddd; border-radius: 5px; box-sizing: border-box; }
                button { width: 100%; padding: 12px; background: #667eea; color: white; border: none; border-radius: 5px; cursor: pointer; font-size: 16px; }
                button:hover { background: #5a67d8; }
                .error { color: red; margin-bottom: 10px; }
            </style>
        </head>
        <body>
            <div class="login-box">
                <h2>🔐 Tutor Login</h2>
                <?php if(isset($error)) echo "<div class='error'>$error</div>"; ?>
                <form method="POST">
                    <input type="text" name="username" placeholder="Username" required>
                    <input type="password" name="password" placeholder="Password" required>
                    <button type="submit" name="login">Login</button>
                </form>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}

// Create necessary directories
if(!is_dir('files')) mkdir('files', 0777, true);
if(!is_dir('files/questions')) mkdir('files/questions', 0777, true);
if(!is_dir('files/images')) mkdir('files/images', 0777, true);

// Handle single question addition
$message = '';
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_single_question'])) {
    $subject = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['subject']);
    $subject = empty($subject) ? 'general' : strtolower($subject);
    
    $question_data = [
        'id' => time() . '_' . rand(1000, 9999),
        'question_number' => $_POST['question_number'],
        'question' => $_POST['question'],
        'options' => [
            'A' => $_POST['option_a'],
            'B' => $_POST['option_b'],
            'C' => $_POST['option_c'],
            'D' => $_POST['option_d']
        ],
        'correct_answer' => $_POST['correct_option'],
        'explanation' => $_POST['explanation'],
        'image' => $_POST['image'] ?? '',
        'date_added' => date('Y-m-d H:i:s')
    ];
    
    $filename = "files/questions/{$subject}_questions.json";
    
    // Load existing questions
    $questions = [];
    if(file_exists($filename)) {
        $content = file_get_contents($filename);
        $questions = json_decode($content, true);
        if(!is_array($questions)) $questions = [];
    }
    
    // Add new question
    $questions[] = $question_data;
    
    // Save to JSON file
    if(file_put_contents($filename, json_encode($questions, JSON_PRETTY_PRINT))) {
        $message = "<div class='success'>✓ Question added successfully to {$subject}!</div>";
        
        // Also save to database if available
        saveToDatabase($question_data, $subject);
    } else {
        $message = "<div class='error'>✗ Error saving question!</div>";
    }
}

// Handle bulk upload from text file (your chemistry.txt format)
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_upload'])) {
    if(isset($_FILES['question_file']) && $_FILES['question_file']['error'] == 0) {
        $subject = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['bulk_subject']);
        $subject = empty($subject) ? 'general' : strtolower($subject);
        
        $file_content = file_get_contents($_FILES['question_file']['tmp_name']);
        $questions = parseTextFile($file_content);
        
        if($questions) {
            $filename = "files/questions/{$subject}_questions.json";
            $existing = [];
            if(file_exists($filename)) {
                $existing = json_decode(file_get_contents($filename), true);
                if(!is_array($existing)) $existing = [];
            }
            
            $all_questions = array_merge($existing, $questions);
            if(file_put_contents($filename, json_encode($all_questions, JSON_PRETTY_PRINT))) {
                $message = "<div class='success'>✓ Successfully uploaded " . count($questions) . " questions to {$subject}!</div>";
                
                // Save each to database
                foreach($questions as $q) {
                    saveToDatabase($q, $subject);
                }
            } else {
                $message = "<div class='error'>✗ Error saving questions!</div>";
            }
        } else {
            $message = "<div class='error'>✗ Invalid file format!</div>";
        }
    }
}

// Function to parse your text file format
function parseTextFile($content) {
    $lines = explode("\n", $content);
    $questions = [];
    $current_q = null;
    
    foreach($lines as $line) {
        $line = trim($line);
        if(empty($line)) continue;
        
        // Match pattern: "1. Question text|{options}|{answer}"
        if(preg_match('/^(\d+)\.\s+(.+?)\|\{([^}]+)\}\|\{([^}]+)\}$/', $line, $matches)) {
            if($current_q) $questions[] = $current_q;
            
            $options_text = $matches[3];
            $options_array = explode("'_'", trim($options_text, "'"));
            
            $options = [];
            foreach($options_array as $index => $opt) {
                $letter = chr(65 + $index); // A, B, C, D
                $options[$letter] = trim($opt, "'");
            }
            
            $current_q = [
                'id' => time() . '_' . rand(1000, 9999),
                'question_number' => $matches[1],
                'question' => strip_tags($matches[2]),
                'options' => $options,
                'correct_answer' => $matches[4],
                'explanation' => '',
                'image' => '',
                'date_added' => date('Y-m-d H:i:s')
            ];
        }
        // Handle HTML tags in question (like <sub>)
        elseif(preg_match('/^(\d+)\.\s+(.+)$/', $line, $matches) && !$current_q) {
            $current_q = [
                'id' => time() . '_' . rand(1000, 9999),
                'question_number' => $matches[1],
                'question' => $matches[2],
                'options' => [],
                'correct_answer' => '',
                'explanation' => '',
                'image' => '',
                'date_added' => date('Y-m-d H:i:s')
            ];
        }
        elseif($current_q && preg_match('/^\{\'(.+)\'\}$/', $line, $opt_matches)) {
            $options_array = explode("'_'", $opt_matches[1]);
            foreach($options_array as $index => $opt) {
                $letter = chr(65 + $index);
                $current_q['options'][$letter] = trim($opt, "'");
            }
        }
        elseif($current_q && preg_match('/^\{([A-D])\}$/', $line, $ans_matches)) {
            $current_q['correct_answer'] = $ans_matches[1];
        }
    }
    
    if($current_q) $questions[] = $current_q;
    return $questions;
}

// Database integration function
function saveToDatabase($question_data, $subject) {
    // Database configuration - adjust as needed
    $db_host = 'localhost';
    $db_user = 'root';
    $db_pass = '';
    $db_name = 'cbt';
    
    $conn = @new mysqli($db_host, $db_user, $db_pass, $db_name);
    
    if($conn->connect_error) {
        return false; // Database not available, files only
    }
    
    // Ensure subjects table exists
    $conn->query("CREATE TABLE IF NOT EXISTS subjects (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) UNIQUE NOT NULL
    )");
    
    // Ensure questions table exists
    $conn->query("CREATE TABLE IF NOT EXISTS questions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        subject_id INT,
        question_number VARCHAR(10),
        question_text TEXT,
        option_a TEXT,
        option_b TEXT,
        option_c TEXT,
        option_d TEXT,
        correct_answer CHAR(1),
        explanation TEXT,
        image_url VARCHAR(255),
        date_added TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
    )");
    
    // Get or create subject
    $stmt = $conn->prepare("SELECT id FROM subjects WHERE name = ?");
    $stmt->bind_param("s", $subject);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if($row = $result->fetch_assoc()) {
        $subject_id = $row['id'];
    } else {
        $stmt = $conn->prepare("INSERT INTO subjects (name) VALUES (?)");
        $stmt->bind_param("s", $subject);
        $stmt->execute();
        $subject_id = $conn->insert_id;
    }
    
    // Insert question
    $stmt = $conn->prepare("INSERT INTO questions (subject_id, question_number, question_text, option_a, option_b, option_c, option_d, correct_answer, explanation, image_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("isssssssss", 
        $subject_id,
        $question_data['question_number'],
        $question_data['question'],
        $question_data['options']['A'],
        $question_data['options']['B'],
        $question_data['options']['C'],
        $question_data['options']['D'],
        $question_data['correct_answer'],
        $question_data['explanation'],
        $question_data['image']
    );
    $stmt->execute();
    
    $conn->close();
    return true;
}

// Get list of existing question files
$question_files = glob('files/questions/*.json');
?>

<!DOCTYPE html>
<html>
<head>
    <title>Tutor Dashboard - CBT Question Manager</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f5f5f5; }
        
        .header { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; padding: 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .header h1 { margin-bottom: 5px; }
        .logout-btn { float: right; background: rgba(255,255,255,0.2); padding: 8px 15px; border-radius: 5px; text-decoration: none; color: white; }
        
        .container { max-width: 1400px; margin: 30px auto; padding: 0 20px; display: grid; grid-template-columns: 1fr 1fr; gap: 30px; }
        
        .card { background: white; border-radius: 10px; padding: 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); margin-bottom: 30px; }
        .card h2 { margin-bottom: 20px; color: #333; border-bottom: 2px solid #667eea; padding-bottom: 10px; }
        
        .form-group { margin-bottom: 20px; }
        label { display: block; margin-bottom: 8px; font-weight: bold; color: #555; }
        input[type="text"], input[type="number"], textarea, select, input[type="file"] { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px; font-size: 14px; }
        textarea { resize: vertical; min-height: 80px; }
        
        .options-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        
        .btn { background: #667eea; color: white; padding: 12px 25px; border: none; border-radius: 5px; cursor: pointer; font-size: 16px; }
        .btn:hover { background: #5a67d8; }
        .btn-danger { background: #e74c3c; }
        .btn-danger:hover { background: #c0392b; }
        
        .success { background: #d4edda; color: #155724; padding: 12px; border-radius: 5px; margin-bottom: 20px; border-left: 4px solid #28a745; }
        .error { background: #f8d7da; color: #721c24; padding: 12px; border-radius: 5px; margin-bottom: 20px; border-left: 4px solid #dc3545; }
        
        .file-list { margin-top: 20px; }
        .file-item { background: #f9f9f9; padding: 12px; margin: 8px 0; border-radius: 5px; display: flex; justify-content: space-between; align-items: center; border-left: 3px solid #667eea; }
        .file-name { font-weight: bold; }
        .question-count { color: #666; font-size: 12px; margin-left: 10px; }
        .view-link { background: #667eea; color: white; padding: 5px 10px; border-radius: 3px; text-decoration: none; font-size: 12px; }
        
        .full-width { grid-column: span 2; }
        
        @media (max-width: 768px) {
            .container { grid-template-columns: 1fr; }
            .options-grid { grid-template-columns: 1fr; }
            .full-width { grid-column: span 1; }
        }
        
        .batch-preview { background: #f0f0f0; padding: 15px; border-radius: 5px; margin-top: 15px; max-height: 300px; overflow-y: auto; font-family: monospace; font-size: 12px; }
    </style>
</head>
<body>
    <div class="header">
        <a href="?logout=1" class="logout-btn">Logout</a>
        <h1>📚 CBT Question Bank Manager</h1>
        <p>Manage questions for all subjects - Save to files & database</p>
    </div>
    
    <div class="container">
        <!-- Single Question Addition -->
        <div class="card">
            <h2>➕ Add Single Question</h2>
            <?php echo $message; ?>
            <form method="POST">
                <div class="form-group">
                    <label>Subject Name:</label>
                    <input type="text" name="subject" placeholder="e.g., Chemistry, Physics, Mathematics" required>
                </div>
                
                <div class="form-group">
                    <label>Question Number:</label>
                    <input type="number" name="question_number" placeholder="1, 2, 3..." required>
                </div>
                
                <div class="form-group">
                    <label>Question Text:</label>
                    <textarea name="question" placeholder="Enter the question here..." required rows="3"></textarea>
                </div>
                
                <div class="options-grid">
                    <div class="form-group">
                        <label>Option A:</label>
                        <input type="text" name="option_a" required>
                    </div>
                    <div class="form-group">
                        <label>Option B:</label>
                        <input type="text" name="option_b" required>
                    </div>
                    <div class="form-group">
                        <label>Option C:</label>
                        <input type="text" name="option_c" required>
                    </div>
                    <div class="form-group">
                        <label>Option D:</label>
                        <input type="text" name="option_d" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Correct Answer:</label>
                    <select name="correct_option" required>
                        <option value="">Select</option>
                        <option value="A">A</option>
                        <option value="B">B</option>
                        <option value="C">C</option>
                        <option value="D">D</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Explanation (Optional):</label>
                    <textarea name="explanation" placeholder="Explain why this answer is correct..." rows="2"></textarea>
                </div>
                
                <div class="form-group">
                    <label>Image URL (Optional):</label>
                    <input type="text" name="image" placeholder="files/images/chemistry30.jpg">
                </div>
                
                <button type="submit" name="add_single_question" class="btn">💾 Save Question</button>
            </form>
        </div>
        
        <!-- Bulk Upload Section -->
        <div class="card">
            <h2>📤 Bulk Upload Questions</h2>
            <p style="margin-bottom: 15px; color: #666;">Upload a text file in the format of your chemistry.txt example</p>
            
            <form method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <label>Subject Name:</label>
                    <input type="text" name="bulk_subject" placeholder="e.g., Chemistry" required>
                </div>
                
                <div class="form-group">
                    <label>Choose Text File:</label>
                    <input type="file" name="question_file" accept=".txt" required>
                </div>
                
                <button type="submit" name="bulk_upload" class="btn">🚀 Upload & Parse Questions</button>
            </form>
            
            <div style="margin-top: 20px; background: #f0f7ff; padding: 15px; border-radius: 5px;">
                <strong>📋 Expected Format:</strong>
                <pre style="margin-top: 10px; font-size: 11px; overflow-x: auto;">
1. Question text here?|{'Option A'_'Option B'_'Option C'_'Option D'}|{B}
2. Another question?|{'Opt1'_'Opt2'_'Opt3'_'Opt4'}|{C}
                </pre>
                <small>HTML tags like &lt;sub&gt; are preserved automatically.</small>
            </div>
        </div>
        
        <!-- Existing Questions Files -->
        <div class="card full-width">
            <h2>📁 Question Banks (JSON Files)</h2>
            <div class="file-list">
                <?php if(count($question_files) > 0): ?>
                    <?php foreach($question_files as $file): ?>
                        <?php
                        $filename = basename($file);
                        $subject_name = str_replace('_questions.json', '', $filename);
                        $content = file_get_contents($file);
                        $questions = json_decode($content, true);
                        $count = is_array($questions) ? count($questions) : 0;
                        ?>
                        <div class="file-item">
                            <div>
                                <span class="file-name">📄 <?php echo htmlspecialchars($filename); ?></span>
                                <span class="question-count">(<?php echo $count; ?> questions)</span>
                            </div>
                            <div>
                                <a href="view_questions.php?subject=<?php echo urlencode($subject_name); ?>" class="view-link" target="_blank">View & Edit →</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="color: #666;">No question files created yet. Add your first question above!</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
        // Preview uploaded file
        document.querySelector('input[name="question_file"]').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if(file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const preview = document.createElement('div');
                    preview.className = 'batch-preview';
                    preview.innerHTML = '<strong>Preview (first 500 chars):</strong><br>' + e.target.result.substring(0, 500);
                    
                    const oldPreview = document.querySelector('.batch-preview');
                    if(oldPreview) oldPreview.remove();
                    
                    document.querySelector('form[enctype]').appendChild(preview);
                };
                reader.readAsText(file);
            }
        });
    </script>
</body>
</html>
