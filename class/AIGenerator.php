<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/Logger.php';

class AIGenerator {
    
    public function generateQuestions(string $context, int $count): array {
        try {
            return $this->callGemini($context, $count);
        } catch (Throwable $e) {
            Logger::error('Gemini AI Failed, falling back to Groq', ['error' => $e->getMessage()]);
            
            try {
                return $this->callGroq($context, $count);
            } catch (Throwable $e2) {
                Logger::error('Groq AI Failed as well', ['error' => $e2->getMessage()]);
                throw new Exception('AI Generation failed on all providers. Please try again later.', 500);
            }
        }
    }

    private function getPrompt(string $context, int $count): string {
        // THIS IS THE MOST IMPORTANT PART. We define the role, the task, and the strict JSON format.
        return "You are an expert teacher creating a multiple-choice exam. 
        Based on the following context/syllabus, generate exactly {$count} distinct multiple-choice questions.
        
        CRITICAL INSTRUCTIONS:
        1. Return ONLY a valid JSON array. Do not add any conversational text, markdown formatting (like ```json), or explanations.
        2. Each question must have 4 options (A, B, C, D).
        3. The \"correct_key\" must be a single letter (A, B, C, or D).
        4. Ensure the questions test comprehension, not just basic recall.

        Format exactly like this:
        [
            {
                \"question_text\": \"What was the primary cause of...?\",
                \"option_a\": \"The first option\",
                \"option_b\": \"The second option\",
                \"option_c\": \"The third option\",
                \"option_d\": \"The fourth option\",
                \"correct_key\": \"A\"
            }
        ]
        
        Context: 
        {$context}";
    }

    private function callGemini(string $context, int $count): array {
        $apiKey = Config::ai()['gemini_key'];
        if (empty($apiKey)) throw new Exception('Gemini API key not set.');

        // FIX 1: Updated to the stable Gemini 1.5 Flash endpoint
        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent?key=" . $apiKey;
        $prompt = $this->getPrompt($context, $count);

        $payload = [
            "contents" => [
                ["parts" => [["text" => $prompt]]]
            ],
            "generationConfig" => [
                "responseMimeType" => "application/json", // Force JSON output
                "temperature" => 0.7 // Gives a bit of creativity but keeps it accurate
            ]
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        
        if (Config::isLocal()) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            // Let's log the actual response so we know why it failed if it does
            Logger::error('Gemini Raw Error', ['response' => $response]);
            throw new Exception("Gemini API Error: HTTP " . $httpCode);
        }

        $data = json_decode($response, true);
        $textResponse = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
        
        return $this->parseJsonResponse($textResponse);
    }

    private function callGroq(string $context, int $count): array {
        $apiKey = Config::ai()['groq_key'];
        if (empty($apiKey)) throw new Exception('Groq API key not set.');

        $url = "https://api.groq.com/openai/v1/chat/completions";
        $prompt = $this->getPrompt($context, $count);

        // FIX 2: Using a current, active model on Groq
        $payload = [
            "model" => "openai/gpt-oss-120b",
            "messages" => [
                ["role" => "system", "content" => "You are a helpful assistant that only outputs JSON."],
                ["role" => "user", "content" => $prompt]
            ],
            "response_format" => ["type" => "json_object"] // Force JSON
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey
        ]);
        
        if (Config::isLocal()) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            Logger::error('Groq Raw Error', ['response' => $response]);
            throw new Exception("Groq API Error: HTTP " . $httpCode);
        }

        $data = json_decode($response, true);
        $textResponse = $data['choices'][0]['message']['content'] ?? '';
        
        return $this->parseJsonResponse($textResponse);
    }

    private function parseJsonResponse(string $text): array {
        // Strip markdown if the AI stubbornly includes it
        $text = preg_replace('/```json/i', '', $text);
        $text = preg_replace('/```/', '', $text);
        $text = trim($text);

        $decoded = json_decode($text, true);
        
        // Groq sometimes wraps arrays inside an object if response_format is json_object
        if (isset($decoded['questions']) && is_array($decoded['questions'])) {
            $decoded = $decoded['questions'];
        }

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            Logger::error('AI JSON Parse Error', ['raw_response' => $text]);
            throw new Exception('AI returned an invalid format. Please try again.');
        }

        return $decoded;
    }
}