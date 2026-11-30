<?php
require_once __DIR__ . '/Database.php';

class Result extends Database {
    
    /**
     * For Admin: Fetches all submitted attempts for a specific exam.
     */
    public function getExamResults(int $examId): array {
        $sql = "SELECT 
                    a.id as attempt_id,
                    a.score_percentage,
                    a.duration_seconds,
                    a.correct_count,
                    a.wrong_count,
                    a.started_at,
                    a.submitted_at,
                    u.first_name,
                    u.last_name,
                    u.unique_id,
                    u.email
                FROM exam_attempts a
                JOIN users u ON a.user_id = u.id
                WHERE a.exam_id = ? AND a.status = 'submitted'
                ORDER BY a.score_percentage DESC, a.duration_seconds ASC";
                
        $results = $this->fetchAll($sql, [$examId]);

        foreach ($results as $index => &$row) {
            $row['rank'] = $index + 1;
            $mins = floor($row['duration_seconds'] / 60);
            $secs = $row['duration_seconds'] % 60;
            $row['time_spent_formatted'] = "{$mins}m {$secs}s";
            $row['started_formatted'] = date('M j, Y g:i A', strtotime($row['started_at']));
            $row['submitted_formatted'] = date('M j, Y g:i A', strtotime($row['submitted_at']));
        }

        return $results;
    }

    /**
     * For Student: Fetches all exams the student paid for + their results + stats
     */
    public function getMyReports(int $userId): array {
        $sql = "SELECT 
                    e.id as exam_id, 
                    e.title, 
                    e.subject, 
                    e.duration_minutes, 
                    e.question_count,
                    e.status as exam_status,
                    p.paid_at,
                    a.id as attempt_id,
                    a.score_percentage,
                    a.duration_seconds as time_spent,
                    a.correct_count,
                    a.wrong_count,
                    a.submitted_at,
                    a.status as attempt_status
                FROM exams e
                JOIN payments p ON e.id = p.exam_id AND p.user_id = ? AND p.status = 'success'
                LEFT JOIN exam_attempts a ON e.id = a.exam_id AND a.user_id = ? AND a.status = 'submitted'
                ORDER BY p.paid_at DESC";
                
        $reports = $this->fetchAll($sql, [$userId, $userId]);

        foreach ($reports as &$r) {
            if ($r['attempt_id']) {
                $r['total_students'] = (int)$this->fetchValue(
                    "SELECT COUNT(*) FROM exam_attempts WHERE exam_id = ? AND status = 'submitted'",
                    [$r['exam_id']]
                );

                $rankQuery = "SELECT COUNT(*) + 1 as `rank` 
                              FROM exam_attempts 
                              WHERE exam_id = ? AND status = 'submitted' 
                              AND (score_percentage > ? OR (score_percentage = ? AND duration_seconds < ?))";
                $r['rank'] = (int)$this->fetchValue($rankQuery, [
                    $r['exam_id'], 
                    $r['score_percentage'], 
                    $r['score_percentage'], 
                    $r['time_spent']
                ]);

                $r['class_average'] = round((float)$this->fetchValue(
                    "SELECT AVG(score_percentage) FROM exam_attempts WHERE exam_id = ? AND status = 'submitted'",
                    [$r['exam_id']]
                ), 1);
                
                $mins = floor($r['time_spent'] / 60);
                $secs = $r['time_spent'] % 60;
                $r['time_spent_formatted'] = "{$mins}m {$secs}s";
            }
        }

        return $reports;
    }

    /**
     * Get a list of all exams that have at least 1 submitted attempt.
     */
    public function getLeaderboardExams(): array {
        $sql = "SELECT 
                    e.id, 
                    e.title, 
                    e.subject, 
                    COUNT(a.id) as total_participants,
                    MAX(a.score_percentage) as top_score
                FROM exams e
                JOIN exam_attempts a ON e.id = a.exam_id AND a.status = 'submitted'
                GROUP BY e.id
                ORDER BY e.created_at DESC";
                
        return $this->fetchAll($sql);
    }

    public function getStudentAnalytics(int $userId): array {
        // 1. Subject Strengths (Average score per subject)
        $subjects = $this->fetchAll(
            "SELECT e.subject, AVG(a.score_percentage) as avg_score, COUNT(a.id) as exams_taken
             FROM exam_attempts a
             JOIN exams e ON a.exam_id = e.id
             WHERE a.user_id = ? AND a.status = 'submitted'
             GROUP BY e.subject
             ORDER BY avg_score DESC",
            [$userId]
        );

        // Format subject scores to 1 decimal place
        foreach ($subjects as &$s) {
            $s['avg_score'] = round((float)$s['avg_score'], 1);
        }

        // 2. Overall Stats
        $overall = $this->fetchOne(
            "SELECT 
                COUNT(id) as total_exams,
                AVG(score_percentage) as avg_score,
                MAX(score_percentage) as highest_score,
                SUM(duration_seconds) as total_time_spent
             FROM exam_attempts 
             WHERE user_id = ? AND status = 'submitted'",
            [$userId]
        );

        $overall['avg_score'] = round((float)($overall['avg_score'] ?? 0), 1);
        $overall['highest_score'] = round((float)($overall['highest_score'] ?? 0), 1);

        // 3. Time Management Insight (Simple Logic)
        // Compare the student's average time to the exam's duration limit
        $timeStats = $this->fetchOne(
            "SELECT 
                AVG(a.duration_seconds) as avg_time_spent,
                AVG(e.duration_minutes * 60) as avg_time_allowed
             FROM exam_attempts a
             JOIN exams e ON a.exam_id = e.id
             WHERE a.user_id = ? AND a.status = 'submitted'",
            [$userId]
        );

        $timeMessage = "You haven't taken enough exams to analyze your time management yet.";
        
        if ($timeStats && $timeStats['avg_time_spent'] > 0) {
            $studentAvgMins = round($timeStats['avg_time_spent'] / 60, 1);
            $allowedAvgMins = round($timeStats['avg_time_allowed'] / 60, 1);
            
            if ($studentAvgMins < $allowedAvgMins * 0.5) {
                $timeMessage = "You tend to finish exams very quickly (avg {$studentAvgMins} mins out of {$allowedAvgMins} mins). Make sure you are double-checking your answers before submitting!";
            } elseif ($studentAvgMins > $allowedAvgMins * 0.9) {
                $timeMessage = "You tend to use almost the entire time limit (avg {$studentAvgMins} mins out of {$allowedAvgMins} mins). Try practicing with a timer to improve your speed.";
            } else {
                $timeMessage = "Your pacing is great! You finish exams in about {$studentAvgMins} minutes, well within the {$allowedAvgMins} minute limit.";
            }
        }

        return [
            'subjects' => $subjects,
            'overall' => $overall,
            'time_message' => $timeMessage,
            'avg_time_spent_mins' => isset($studentAvgMins) ? $studentAvgMins : 0
        ];
    }

    public function getExamLeaderboard(int $examId): array {
        $sql = "SELECT 
                    a.score_percentage as score,
                    a.duration_seconds,
                    u.first_name,
                    u.last_name,
                    u.avatar_url
                FROM exam_attempts a
                JOIN users u ON a.user_id = u.id
                WHERE a.exam_id = ? AND a.status = 'submitted'
                ORDER BY a.score_percentage DESC, a.duration_seconds ASC";
                
        $results = $this->fetchAll($sql, [$examId]);

        foreach ($results as $index => &$row) {
            // Format name for privacy (e.g., "John D.")
            $row['display_name'] = $row['first_name'] . ' ' . substr($row['last_name'], 0, 1) . '.';
            
            $mins = floor($row['duration_seconds'] / 60);
            $secs = $row['duration_seconds'] % 60;
            $row['time_taken'] = "{$mins}m {$secs}s";
            
            $row['rank'] = $index + 1;
        }

        return $results;
    }
}