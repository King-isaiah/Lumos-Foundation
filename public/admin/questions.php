<?php 
require_once __DIR__ . '/../../class/Auth.php';
Auth::requireAdmin();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Question Builder — Lumos Admin</title>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/base.css">
  <link rel="stylesheet" href="../assets/css/toast.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
  <style>
    .option-row { display: flex; gap: 10px; margin-bottom: 10px; align-items: center; }
    .option-row input[type="text"] { flex: 1; }
    .btn-remove { background: #ef4444; color: white; border: none; padding: 10px 15px; border-radius: 8px; cursor: pointer; font-weight: bold; }
    .btn-remove:hover { background: #dc2626; }
    
    /* Tab Styles */
    .tabs { display: flex; gap: 10px; margin-bottom: 20px; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px; }
    .tab-btn { background: none; border: none; font-size: 16px; font-weight: 600; color: #64748b; cursor: pointer; padding: 8px 16px; border-radius: 6px; transition: 0.2s; }
    .tab-btn:hover { background: #f1f5f9; color: #0f172a; }
    .tab-btn.active { background: #0f172a; color: white; }
    .tab-content { display: none; }
    .tab-content.active { display: block; }

    /* Template Download Button */
    .btn-download { 
        display: inline-block; background: #10b981; color: white; text-decoration: none; 
        padding: 8px 15px; border-radius: 6px; font-size: 13px; font-weight: 600; 
        margin-top: 10px; cursor: pointer; border: none; transition: 0.2s;
    }
    .btn-download:hover { background: #059669; }
  </style>
</head>
<body>
  <div class="admin-card" style="max-width: 900px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
      <h2 style="margin:0;">Question Builder</h2>
      <a href="./exams.php" class="btn-action" style="text-decoration: none; font-size: 13px;">&larr; Back to Exams</a>
    </div>
    
    <!-- STATUS BANNER -->
    <div id="statusBanner" style="background: #173e2c; color: #f4f4f4; padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600;">
      Loading exam details...
    </div>

    <!-- TABS -->
    <div class="tabs">
        <button class="tab-btn active" onclick="switchTab('manual', this)">Manual Entry</button>
        <button class="tab-btn" onclick="switchTab('ai', this)">✨ AI Generator</button>
        <button class="tab-btn" onclick="switchTab('bulk', this)">Bulk Import</button>
    </div>

    <!-- TAB 1: MANUAL ENTRY -->
    <div id="tab-manual" class="tab-content active">
      <form id="qForm">
        <div class="form-grid">
          <div class="form-group">
            <label>Question Position (1, 2, 3...)</label>
            <input type="number" name="position" required min="1">
          </div>
          <div class="form-group">
            <label>Correct Answer</label>
            <select name="correct_option_key" id="correctAnswerSelect" required>
              <option value="">-- Select Correct Option --</option>
            </select>
          </div>
          <div class="form-group full">
            <label>Question Text</label>
            <textarea name="question_text" rows="3" required placeholder="What is the capital of..."></textarea>
          </div>
        </div>

        <div class="form-group">
          <label>Options</label>
          <div id="optionsContainer"></div>
          <button type="button" id="addOptionBtn" style="background: none; border: 2px dashed #cbd5e1; color: #64748b; padding: 12px; width: 100%; border-radius: 8px; cursor: pointer; font-weight: 600; margin-top: 10px;">+ Add Option</button>
        </div>

        <button type="submit" class="btn-submit" id="submitBtn">Save Question</button>
      </form>
    </div>

    <!-- TAB 2: AI GENERATOR -->
    <div id="tab-ai" class="tab-content">
        <p style="color: #475569; margin-bottom: 15px;">Paste the exam syllabus, topic, or reference text below. The AI will generate multiple-choice questions based on it.</p>
        <div class="form-group">
            <label>Exam Context / Syllabus</label>
            <textarea id="aiContext" rows="5" placeholder="Paste the text or syllabus here..."></textarea>
        </div>
        <div class="form-grid">
            <div class="form-group">
                <label>Number of Questions to Generate</label>
                <input type="number" id="aiCount" value="5" min="1" max="20">
            </div>
        </div>
        <button class="btn-submit" id="generateAiBtn" onclick="runAIGeneration()">✨ Generate Questions</button>
    </div>

    <!-- TAB 3: BULK IMPORT -->
    <div id="tab-bulk" class="tab-content">
        <p style="color: #475569; margin-bottom: 5px;">Upload a CSV file with the following headers:</p>
        <code style="background: #f1f5f9; padding: 5px; border-radius: 4px; display: inline-block; margin-bottom: 15px; color: #0f172a;">
            question_text, option_a, option_b, option_c, option_d, correct_key
        </code>
        
        <div class="form-group" style="background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0; margin-bottom: 20px;">
            <p style="margin: 0 0 10px 0; color: #334155; font-size: 14px;">Need help formatting your file?</p>
            <button class="btn-download" onclick="downloadCSVTemplate()">⬇ Download CSV Template</button>
        </div>

        <div class="form-group">
            <label>Upload CSV</label>
            <input type="file" id="csvFile" accept=".csv">
        </div>
        <button class="btn-submit" onclick="uploadBulk()">Upload & Import</button>
    </div>
  </div>

  <script type="module">
    import { api } from '../assets/js/core/api.js';
    import { toast } from '../assets/js/core/toast.js';
    import '../assets/js/core/layout.js';

    const urlParams = new URLSearchParams(window.location.search);
    const examId = urlParams.get('exam_id');
    const banner = document.getElementById('statusBanner');
    const form = document.getElementById('qForm');
    const optionsContainer = document.getElementById('optionsContainer');
    const correctSelect = document.getElementById('correctAnswerSelect');
    const addBtn = document.getElementById('addOptionBtn');
    
    let requiredQuestions = 0;
    let addedQuestions = 0;
    let optionCount = 0;

    if (!examId) {
      banner.textContent = "Error: No exam selected.";
      form.style.display = 'none';
    }

    async function init() {
      try {
        const exam = await api('exams', 'get', { id: examId });
        requiredQuestions = exam.question_count;
        const existing = await api('questions', 'getAll', { query: { exam_id: examId } });
        addedQuestions = existing.length;

        banner.textContent = `Adding questions for: ${examId} | Progress: ${addedQuestions}/${requiredQuestions} added.`;

        if (addedQuestions >= requiredQuestions) {
          toast.success('Required questions already reached. Redirecting...');
          setTimeout(() => { window.location.href = `./exams.php`; }, 2000); 
          return; 
        }

        form.elements.position.value = addedQuestions + 1;
        
      } catch (err) {
        toast.error('Failed to load exam info.');
      }
    }

    // --- TAB SWITCHER ---
    window.switchTab = (tabName, btnElement) => {
        document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
        document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
        
        btnElement.classList.add('active');
        document.getElementById(`tab-${tabName}`).classList.add('active');
    };

    // --- MANUAL ENTRY LOGIC ---
    function renderOptions() {
      optionsContainer.innerHTML = '';
      correctSelect.innerHTML = '<option value="">-- Select Correct Option --</option>';
      
      const keys = ['A', 'B', 'C', 'D', 'E', 'F'];
      
      for (let i = 0; i < optionCount; i++) {
        const key = keys[i];
        const opt = document.createElement('option');
        opt.value = key;
        opt.textContent = `Option ${key}`;
        correctSelect.appendChild(opt);

        const row = document.createElement('div');
        row.className = 'option-row';
        const removeBtnHtml = i >= 2 ? `<button type="button" class="btn-remove" onclick="removeOption(${i})">Remove</button>` : '';

        row.innerHTML = `
          <span style="font-weight: bold; width: 25px;">${key}.</span>
          <input type="text" class="opt-input" placeholder="Enter option ${key}" required>
          ${removeBtnHtml}
        `;
        optionsContainer.appendChild(row);
      }

      addBtn.style.display = optionCount >= 6 ? 'none' : 'block';
    }

    window.removeOption = (index) => {
      const currentTexts = Array.from(document.querySelectorAll('.opt-input')).map(inp => inp.value);
      currentTexts.splice(index, 1); 
      optionCount--;
      renderOptions();
      const newInputs = document.querySelectorAll('.opt-input');
      currentTexts.forEach((text, i) => {
        if (newInputs[i]) newInputs[i].value = text;
      });
    };

    addBtn.addEventListener('click', () => {
      if (optionCount >= 6) return;
      const currentTexts = Array.from(document.querySelectorAll('.opt-input')).map(inp => inp.value);
      optionCount++;
      renderOptions();
      const newInputs = document.querySelectorAll('.opt-input');
      currentTexts.forEach((text, i) => {
        if (newInputs[i]) newInputs[i].value = text;
      });
    });

    optionCount = 4;
    renderOptions();

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      
      const correctKey = form.elements.correct_option_key.value;
      if (!correctKey) return toast.error('Please select the correct answer.');

      const options = [];
      const inputTexts = Array.from(document.querySelectorAll('.opt-input')).map(inp => inp.value.trim());
      
      const uniqueTexts = new Set(inputTexts.filter(t => t !== ''));
      if (uniqueTexts.size !== inputTexts.filter(t => t !== '').length) {
        return toast.error('You cannot have two exact options.');
      }

      const keys = ['A', 'B', 'C', 'D', 'E', 'F'];
      inputTexts.forEach((text, i) => {
        if (text !== '') {
          options.push({ key: keys[i], text: text });
        }
      });

      const payload = {
        exam_id: parseInt(examId),
        position: parseInt(form.elements.position.value),
        question_text: form.elements.question_text.value.trim(),
        options_json: JSON.stringify(options),
        correct_option_key: correctKey
      };

      const btn = document.getElementById('submitBtn');
      btn.disabled = true;
      btn.textContent = 'Saving...';

      try {
        await api('questions', 'create', { method: 'POST', body: payload });
        
        if (addedQuestions + 1 >= requiredQuestions) {
          toast.success('Required questions reached! Redirecting...');
          setTimeout(() => { window.location.href = `./exams.php`; }, 2000);
        } else {
          toast.success('Question saved!');
          setTimeout(() => location.reload(), 1000);
        }
        
      } catch (err) {
        toast.error(err.message);
        btn.disabled = false;
        btn.textContent = 'Save Question';
      }
    });

    // --- AI GENERATION LOGIC ---
    window.runAIGeneration = async () => {
        const context = document.getElementById('aiContext').value.trim();
        const count = document.getElementById('aiCount').value;
        const btn = document.getElementById('generateAiBtn');

        if (context.length < 50) return toast.error('Please provide a longer context/syllabus (min 50 characters).');

        btn.disabled = true;
        btn.textContent = 'Generating (This may take a moment)...';

        try {
            const res = await api('questions', 'generate_ai', { 
                method: 'POST', 
                body: { exam_id: parseInt(examId), context: context, count: count } 
            });
            
            toast.success(res.message);
            setTimeout(() => location.reload(), 2000);

        } catch (err) {
            toast.error(err.message || 'AI Generation failed.');
            btn.disabled = false;
            btn.textContent = '✨ Generate Questions';
        }
    };

    // --- NEW: CSV TEMPLATE DOWNLOAD ---
    window.downloadCSVTemplate = () => {
        const headers = "question_text,option_a,option_b,option_c,option_d,correct_key\n";
        const example1 = '"What is the capital of France?",London,Paris,Berlin,Madrid,B\n';
        const example2 = '"Which of these is a fruit, not a vegetable?",Apple,Carrot,Potato,Onion,A\n';
        
        const csvContent = headers + example1 + example2;
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        
        const url = URL.createObjectURL(blob);
        const link = document.createElement("a");
        link.setAttribute("href", url);
        link.setAttribute("download", "lumos_question_template.csv");
        
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(url);
    };

    // --- NEW: ROBUST CSV PARSER ---
    // This handles commas inside quotes correctly.
    function parseCSV(text) {
        const result = [];
        let row = [];
        let current = '';
        let inQuotes = false;

        for (let i = 0; i < text.length; i++) {
            const char = text[i];
            const nextChar = text[i + 1];

            if (char === '"') {
                if (inQuotes && nextChar === '"') {
                    current += '"'; // Escaped quote
                    i++;
                } else {
                    inQuotes = !inQuotes; // Toggle quote state
                }
            } else if (char === ',' && !inQuotes) {
                row.push(current.trim());
                current = '';
            } else if ((char === '\n' || char === '\r') && !inQuotes) {
                if (current || row.length > 0) {
                    row.push(current.trim());
                    result.push(row);
                    row = [];
                    current = '';
                }
                if (char === '\r' && nextChar === '\n') i++;
            } else {
                current += char;
            }
        }
        
        // Push the last row if exists
        if (current || row.length > 0) {
            row.push(current.trim());
            result.push(row);
        }

        return result;
    }

    // --- BULK IMPORT LOGIC ---
    window.uploadBulk = async () => {
        const fileInput = document.getElementById('csvFile');
        if (fileInput.files.length === 0) return toast.error('Please select a CSV file.');

        const file = fileInput.files[0];
        const reader = new FileReader();

        reader.onload = async (e) => {
            const text = e.target.result;
            const parsedRows = parseCSV(text);
            
            if (parsedRows.length < 2) return toast.error('CSV is empty or missing data.');

            // Validate Headers (check first row)
            const expectedHeaders = ['question_text', 'option_a', 'option_b', 'option_c', 'option_d', 'correct_key'];
            const actualHeaders = parsedRows[0].map(h => h.toLowerCase().replace(/["']/g, ''));
            
            // Basic header check
            const hasValidHeaders = expectedHeaders.every((h, i) => actualHeaders[i] === h);
            if (!hasValidHeaders) {
                return toast.error('Invalid CSV format. Please download the template and try again.');
            }

            const questions = [];
            // Loop through rows skipping the header
            for (let i = 1; i < parsedRows.length; i++) {
                const cols = parsedRows[i];
                // Skip empty rows
                if (cols.length === 0 || (cols.length === 1 && cols[0] === '')) continue; 

                if (cols.length < 6) {
                    return toast.error(`Row ${i + 1} is missing columns. Ensure you have 6 columns.`);
                }

                questions.push({
                    question_text: cols[0],
                    option_a: cols[1],
                    option_b: cols[2],
                    option_c: cols[3],
                    option_d: cols[4],
                    correct_key: cols[5].toUpperCase()
                });
            }

            if (questions.length === 0) return toast.error('No valid questions found.');

            // Send to Backend
            try {
                const btn = event.target; // get the button that triggered this
                btn.disabled = true;
                btn.textContent = 'Importing...';

                const res = await api('questions', 'bulk_import_questions', { 
                    method: 'POST', 
                    body: { exam_id: parseInt(examId), questions: questions } 
                });
                
                toast.success(res.message);
                setTimeout(() => location.reload(), 2000);
            } catch (err) {
                toast.error(err.message || 'Bulk import failed.');
                event.target.disabled = false;
                event.target.textContent = 'Upload & Import';
            }
        };

        reader.readAsText(file);
    };

    init();
  </script>
</body>
</html>