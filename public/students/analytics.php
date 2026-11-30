<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>My Analytics — Lumos</title>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@500;700&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/base.css">
  <link rel="stylesheet" href="../assets/css/toast.css">
  <style>
    :root { --forest-green: #1F3B2C; --olive-green: #556B2F; --burnt-orange: #CC5500; --clay: #C2643F; --warm-sand: #ECE2CF; --cream: #F4EEDF; --live-green: #10b981; }
    body { background: var(--forest-green); color: var(--cream); font-family: 'Inter', sans-serif; margin: 0; padding: 0; }
    .page-title { font-family: 'Fraunces'; font-size: 32px; margin-bottom: 30px; }
    
    /* Top Summary Cards */
    .summary-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 30px; }
    .summary-card { background: rgba(244, 238, 223, 0.05); border: 1px solid var(--olive-green); border-radius: 12px; padding: 20px; text-align: center; }
    .summary-label { font-size: 12px; color: var(--warm-sand); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px; }
    .summary-value { font-size: 28px; font-weight: 700; font-family: 'Fraunces'; color: var(--burnt-orange); }

    .analytics-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; }
    .chart-card { background: rgba(244, 238, 223, 0.05); border: 1px solid var(--olive-green); border-radius: 12px; padding: 24px; }
    .chart-card h3 { margin-top: 0; font-family: 'Fraunces'; font-size: 20px; margin-bottom: 20px; }
    
    .progress-bar { width: 100%; height: 12px; background: rgba(0,0,0,0.3); border-radius: 6px; margin-bottom: 20px; overflow: hidden; }
    .progress-fill { height: 100%; background: var(--burnt-orange); border-radius: 6px; transition: width 1s ease-in-out; }
    
    .subject-row { margin-bottom: 15px; }
    .subject-header { display: flex; justify-content: space-between; font-size: 14px; margin-bottom: 8px; }
    
    .empty-state { text-align: center; padding: 40px; color: var(--warm-sand); }
  </style>
</head>
<body>
  <h1 class="page-title">📈 Performance Analytics</h1>

  <!-- Summary Cards -->
  <div class="summary-grid">
    <div class="summary-card">
      <div class="summary-label">Exams Taken</div>
      <div class="summary-value" id="totalExams">0</div>
    </div>
    <div class="summary-card">
      <div class="summary-label">Average Score</div>
      <div class="summary-value" id="avgScore">0%</div>
    </div>
    <div class="summary-card">
      <div class="summary-label">Highest Score</div>
      <div class="summary-value" id="highestScore">0%</div>
    </div>
  </div>

  <div class="analytics-grid">
    <!-- Subject Strengths -->
    <div class="chart-card">
      <h3>Subject Strengths</h3>
      <div id="subjectList">
        <p style="color: var(--warm-sand);">Loading data...</p>
      </div>
    </div>

    <!-- Time Management -->
    <div class="chart-card">
      <h3>Time Management</h3>
      <p id="timeMessage" style="color: var(--warm-sand); font-size: 14px; line-height: 1.6;">
        Loading data...
      </p>
    </div>
  </div>

  <script type="module">
    import { api } from '../assets/js/core/api.js';
    import { toast } from '../assets/js/core/toast.js';
    import '../assets/js/core/layout.js';

    async function loadAnalytics() {
      try {
        const data = await api('results', 'getMyAnalytics');
        
        // 1. Update Summary Cards
        document.getElementById('totalExams').textContent = data.overall.total_exams || 0;
        document.getElementById('avgScore').textContent = `${data.overall.avg_score}%`;
        document.getElementById('highestScore').textContent = `${data.overall.highest_score}%`;

        // 2. Render Subject Strengths
        const subjectList = document.getElementById('subjectList');
        
        if (!data.subjects || data.subjects.length === 0) {
          subjectList.innerHTML = `<p style="color: var(--warm-sand);">Take an exam to see your subject strengths.</p>`;
        } else {
          subjectList.innerHTML = data.subjects.map(s => `
            <div class="subject-row">
              <div class="subject-header">
                <span style="text-transform: capitalize;">${s.subject} <span style="font-size:11px; color:#94a3b8;">(${s.exams_taken} exam${s.exams_taken > 1 ? 's' : ''})</span></span> 
                <span style="font-weight: 600;">${s.avg_score}%</span>
              </div>
              <div class="progress-bar">
                <div class="progress-fill" style="width: ${s.avg_score}%"></div>
              </div>
            </div>
          `).join('');
        }

        // 3. Render Time Management Message
        document.getElementById('timeMessage').textContent = data.time_message;

      } catch (err) {
        toast.error('Failed to load analytics data.');
        console.error(err);
      }
    }

    loadAnalytics();
  </script>
</body>
</html>